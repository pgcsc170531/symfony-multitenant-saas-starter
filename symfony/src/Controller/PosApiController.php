<?php

namespace App\Controller;

use App\Branch\SupplyRepository;
use App\Domain\Sale;
use App\Domain\SaleRefused;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\HoldRepository;
use App\Repository\PosRepository;
use App\Repository\SaleRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Tenancy\TenantContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The till's write path — P3, first slice.
 *
 * `POST /api/pos/sale` is the only way a sale is created from now on. It replaces
 * `Pos::insertSale()`'s sale branch, with the same rules in the same order:
 *
 *   1. price floor  → 2. discount floor  → 3. credit needs an account
 *   4. clamp the deposit to the credit actually available and to the sale's value
 *   5. write orders, tenders, deposit ledger row, items, stock, hold, gift card
 *
 * The numbers are NOT taken on trust from the client any more: the basket must add
 * up (sub total − discount + tax = total), which the real till always satisfies. If
 * it ever refuses a true sale, the till's own arithmetic is wrong and we want to know.
 */
final class PosApiController extends AbstractController
{
    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly SaleRepository $sales,
        private readonly SettingRepository $setting,
        private readonly PosRepository $pos,
        private readonly HoldRepository $holds,
        private readonly SupplyRepository $supply,
        private readonly TenantContext $tenant,
    ) {
    }

    #[Route('/api/pos/sale', name: 'api_pos_sale', methods: ['POST'])]
    public function sale(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'pos.use')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $in = $this->body($request);

        try {
            $sale = new Sale(
                lines: \is_array($in['lines'] ?? null) ? $in['lines'] : [],
                discountRaw: (string) ($in['discount'] ?? ''),
                grandTotal: (float) ($in['total'] ?? 0),
                tax: (float) ($in['tax'] ?? 0),
                customerId: (string) ($in['customer_id'] ?? '0'),
                paidBy: (string) ($in['paid_by'] ?? ''),
                paidCash: (float) ($in['paid'] ?? 0),
                paidPos: (float) ($in['paid_pos'] ?? 0),
                paidBank: (float) ($in['paid_bank'] ?? 0),
                depositUsed: (float) ($in['deposit_used'] ?? 0),
                returnChange: (string) ($in['return_change'] ?? ''),
                cardNumber: (string) ($in['gift_card'] ?? ''),
                cheque: (string) ($in['cheque'] ?? ''),
                walkInName: (string) ($in['walk_in_name'] ?? ''),
                suspendId: (string) ($in['suspend_id'] ?? '0'),
            );

            $outletId = (int) ($in['outlet'] ?? $user->outlet);

            $orderId = $this->sales->store($sale, [
                'customer_id' => (string) ($in['customer_id'] ?? '0'),
                'paid_by' => (string) ($in['paid_by'] ?? ''),
                'outlet' => $outletId,
                'suspend_id' => (string) ($in['suspend_id'] ?? '0'),
                'card_number' => (string) ($in['gift_card'] ?? ''),
                'cheque' => (string) ($in['cheque'] ?? ''),
                'addi_card_number' => (string) ($in['card_number'] ?? ''),
                'user_id' => $user->id,
                'datetime' => date('Y-m-d H:i:s'),
            ]);

            // A sale to a linked business also queues the supply document the
            // buyer pulls into its purchase order. A failed queue must not undo
            // a completed sale; the operator can still see the receipt.
            try {
                $this->supply->queueSale($orderId, $outletId, (int) $user->id);
            } catch (\Throwable $e) {
                error_log('Supply queue failed for order ' . $orderId . ': ' . $e->getMessage());
            }
        } catch (SaleRefused $e) {
            return Json::fail($e->getMessage(), [$e->field => $e->getMessage()], $e->status);
        }

        return Json::ok(
            ['order_id' => $orderId, 'receipt_url' => '/pos/view_invoice?id=' . $orderId],
            'Saved',
            [],
            null,
            Json::CREATED
        );
    }

    /**
     * Hold the cart as an OPEN BILL.
     *
     * Same rules as `Pos::insertSale()`'s `hold_bill_submit` branch: a hold writes
     * only `suspend` + `suspend_items`, so it can never be counted as a sale. The
     * figures are the till's own (sub total, discount, tax, total, qty), and the
     * answer carries the slip URL the cashier is sent to.
     */
    #[Route('/api/pos/hold', name: 'api_pos_hold', methods: ['POST'])]
    public function hold(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'pos.hold')) {
            return Json::fail('You do not have permission to hold a bill.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $in = $this->body($request);

        $outlet = (int) ($in['outlet'] ?? $user->outlet);

        // A branch operator may only hold a bill in the outlet they are standing in.
        if ($user->role !== 1 && $outlet !== $user->outlet) {
            return Json::fail('That outlet is not yours.', [], Json::FORBIDDEN);
        }

        try {
            $suspendId = $this->holds->store([
                'ref' => (string) ($in['ref'] ?? ''),
                'note' => (string) ($in['note'] ?? ''),
                'customer_id' => (string) ($in['customer_id'] ?? '0'),
                'outlet' => $outlet,
                'subtotal' => (float) ($in['subtotal'] ?? 0),
                'discount' => (float) ($in['discount_amount'] ?? 0),
                'tax' => (float) ($in['tax'] ?? 0),
                'grandtotal' => (float) ($in['total'] ?? 0),
                'total_items' => (float) ($in['qty'] ?? 0),
            ], \is_array($in['lines'] ?? null) ? $in['lines'] : [], $user->id);
        } catch (SaleRefused $e) {
            return Json::fail($e->getMessage(), [$e->field => $e->getMessage()], $e->status);
        }

        return Json::ok(
            ['suspend_id' => $suspendId, 'hold_url' => '/pos/view_hold?id=' . $suspendId],
            'Bill held.',
            [],
            '/pos/view_hold?id=' . $suspendId,
            Json::CREATED
        );
    }

    /** The open bills the "Opened Hold" button lists. */
    #[Route('/api/pos/holds', name: 'api_pos_holds', methods: ['GET'])]
    public function holds(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        $outlet = (int) $request->query->get('outlet', (string) $user->outlet);
        $bills = $this->holds->open($outlet, $user->role === 1, (string) $request->query->get('q', ''));

        return Json::ok([
            'holds' => array_map(static fn (array $b): array => [
                'id' => (int) $b['id'],
                'ref' => (string) $b['ref_number'],
                'customer' => (string) $b['fullname'],
                'mobile' => (string) $b['mobile'],
                'note' => (string) $b['des_text'],
                'total' => (float) $b['grandtotal'],
                'items' => (float) $b['total_items'],
                'outlet_id' => (int) $b['outlet_id'],
                'created' => (string) $b['created_datetime'],
            ], $bills),
            'currency' => $this->setting->currencySymbol(),
        ]);
    }

    /** One open bill, with its lines, for resuming it into the cart. */
    #[Route('/api/pos/hold', name: 'api_pos_hold_get', methods: ['GET'])]
    public function holdGet(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        $id = (int) $request->query->get('id', '0');
        $bill = $this->holds->find($id);

        if ($bill === null) {
            return Json::fail('That bill is no longer open.', [], Json::NOT_FOUND);
        }

        // A branch operator may only resume a bill from their own outlet.
        if ($user->role !== 1 && (int) $bill['outlet_id'] !== $user->outlet) {
            return Json::fail('That bill belongs to another outlet.', [], Json::FORBIDDEN);
        }

        return Json::ok([
            'hold' => [
                'id' => (int) $bill['id'],
                'ref' => (string) $bill['ref_number'],
                'customer_id' => (int) $bill['customer_id'],
                'customer' => (string) $bill['fullname'],
                'note' => (string) $bill['des_text'],
                'discount_total' => (float) $bill['discount_total'],
                'grandtotal' => (float) $bill['grandtotal'],
            ],
            'items' => $this->holds->items($id),
        ]);
    }

    /** Throw an open bill away (status 1, kept for the reference trail). */
    #[Route('/api/pos/hold/discard', name: 'api_pos_hold_discard', methods: ['POST'])]
    public function discardHold(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'pos.hold')) {
            return Json::fail('You do not have permission to change a held bill.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $in = $this->body($request);
        $id = (int) ($in['id'] ?? 0);

        if (!$this->holds->discard($id, $user->id)) {
            return Json::fail('That bill is no longer open.', [], Json::NOT_FOUND);
        }

        return Json::ok(['id' => $id], 'Bill discarded.');
    }

    /** The till's "Today's Sales" panel: today's takings by method, for one outlet. */
    #[Route('/api/pos/today', name: 'api_pos_today', methods: ['GET'])]
    public function today(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        $outlet = (int) $request->query->get('outlet', (string) $user->outlet);

        // A branch operator only ever sees their own outlet's takings.
        if ($user->role !== 1) {
            $outlet = $user->outlet;
        }

        $format = (string) $this->setting->get('datetime_format', 'd-m-Y');

        return Json::ok($this->pos->todayTakings($outlet) + [
            'todaydate' => date($format === '' ? 'd-m-Y' : $format),
            'currency' => $this->setting->currencySymbol(),
        ]);
    }

    /** The product grid, filtered by name or code (a scanner types into the same box). */
    #[Route('/api/pos/products', name: 'api_pos_products', methods: ['GET'])]

    /** Gift card balance lookup for the till (legacy `Pos::loadGiftCardValue`). */
    #[Route('/api/pos/gift-card', name: 'api_pos_gift_card', methods: ['GET'])]
    public function giftCard(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        $number = trim((string) $request->query->get('number', ''));

        if ($number === '') {
            return Json::fail('Enter a gift card number.', [], Json::INVALID);
        }

        try {
            $card = $this->tenant->db()->fetchAssociative(
                'SELECT value, expiry_date, status FROM gift_card WHERE card_number = ? LIMIT 1',
                [$number]
            );
        } catch (\Throwable) {
            $card = false;
        }

        if ($card === false) {
            return Json::fail('Gift card not found.', [], Json::NOT_FOUND);
        }

        if ((string) $card['status'] === '1') {
            return Json::fail('This gift card has already been used.', [], Json::CONFLICT);
        }

        $today = date('Y-m-d');
        if (!empty($card['expiry_date']) && (string) $card['expiry_date'] < $today) {
            return Json::fail('This gift card has expired.', [], Json::INVALID);
        }

        return Json::ok([
            'value' => round((float) $card['value'], 2),
            'expiry' => (string) ($card['expiry_date'] ?? ''),
        ]);
    }

    /** The customer picker behind "Change customer". */
    #[Route('/api/pos/customers', name: 'api_pos_customers', methods: ['GET'])]
    public function customers(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        return Json::ok(['customers' => $this->pos->customers((string) $request->query->get('q', ''))]);
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        if (\is_array($data)) {
            return $data;
        }

        return $request->request->all();
    }
}
