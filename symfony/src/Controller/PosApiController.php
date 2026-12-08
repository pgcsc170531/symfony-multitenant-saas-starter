<?php

namespace App\Controller;

use App\Domain\Sale;
use App\Domain\SaleRefused;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\PosRepository;
use App\Repository\SaleRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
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

            $orderId = $this->sales->store($sale, [
                'customer_id' => (string) ($in['customer_id'] ?? '0'),
                'paid_by' => (string) ($in['paid_by'] ?? ''),
                'outlet' => (int) ($in['outlet'] ?? $user->outlet),
                'suspend_id' => (string) ($in['suspend_id'] ?? '0'),
                'card_number' => (string) ($in['gift_card'] ?? ''),
                'cheque' => (string) ($in['cheque'] ?? ''),
                'addi_card_number' => (string) ($in['card_number'] ?? ''),
                'user_id' => $user->id,
                'datetime' => date('Y-m-d H:i:s'),
            ]);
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

    /** The product grid, filtered by name or code (a scanner types into the same box). */
    #[Route('/api/pos/products', name: 'api_pos_products', methods: ['GET'])]
    public function products(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        $outlet = (int) $request->query->get('outlet', (string) $user->outlet);
        $q = (string) $request->query->get('q', '');

        return Json::ok([
            'products' => $this->pos->products($outlet, $q),
            'tax_percent' => $this->pos->taxPercent(),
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
