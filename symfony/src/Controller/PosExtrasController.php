<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Json;
use App\Http\Csrf;
use App\Mail\Mailer;
use App\Repository\CustomerRepository;
use App\Repository\PosRepository;
use App\Repository\SaleRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Tenancy\TenantContext;
use App\Ui\LogoStore;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F5.2 — POS customer, gift card and invoice actions.
 *
 * Four small actions the till reaches for around a sale:
 *
 *   • add a customer without leaving the till (legacy `Pos::addNewCustomer`);
 *   • read one gift card's value (legacy `Pos::loadGiftCardValue`) — the lookup
 *     only ever answers about the card that was asked for;
 *   • email the invoice for a sale (legacy `Pos::send_invoice`) — the recipient
 *     is the customer stored on that sale, never an arbitrary address;
 *   • remember which outlet the owner chose (legacy `Pos::updateOwnerOutlet`).
 *
 * Every write answers the standard JSON envelope and refuses a read-only shop.
 */
final class PosExtrasController extends AbstractController
{
    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly TenantContext $tenant,
        private readonly PosRepository $pos,
        private readonly CustomerRepository $customers,
        private readonly SaleRepository $sales,
        private readonly SettingRepository $setting,
        private readonly Translator $translator,
        private readonly LogoStore $logo,
        private readonly Mailer $mailer,
    ) {
    }

    /**
     * Add a customer from the till. Same fields as the legacy action (`fn`, `em`,
     * `mb`) plus the long names the newer forms use.
     */
    #[Route('/api/pos/customers', name: 'api_pos_customers_create', methods: ['POST'])]
    public function addCustomer(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'customers.add')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $name = trim(strip_tags((string) ($input['fn'] ?? $input['fullname'] ?? '')));
        $email = trim(strip_tags((string) ($input['em'] ?? $input['email'] ?? '')));
        $mobile = trim(strip_tags((string) ($input['mb'] ?? $input['mobile'] ?? '')));

        if ($name === '') {
            return Json::fail(
                $this->translator->t('enter_customer_name', $user->locale),
                ['fn' => 'Required'],
                Json::INVALID
            );
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return Json::fail('That email address is not valid.', ['em' => 'Invalid'], Json::INVALID);
        }

        if ($email !== '' && $this->customers->emailTaken($email)) {
            return Json::fail(
                "Email address $email is already used by another customer.",
                ['em' => 'Taken'],
                Json::CONFLICT
            );
        }

        $id = $this->customers->insert([
            'fullname' => $name,
            'email' => $email,
            'mobile' => $mobile,
            'created_user_id' => $user->id,
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        return Json::ok(
            [
                'cust_id' => $id,
                'cust_name' => $name,
                'customer' => [
                    'id' => $id,
                    'fullname' => $name,
                    'email' => $email,
                    'mobile' => $mobile,
                ],
            ],
            $this->translator->t('successfully_add_new_cust', $user->locale),
            [],
            null,
            Json::CREATED
        );
    }

    /**
     * Gift card value at the till. `{number}` is the path form; the query form
     * stays because the till's payment dialog already calls it.
     */
    #[Route('/api/pos/gift-cards/{number}', name: 'api_pos_gift_card_value', methods: ['GET'])]
    #[Route('/api/pos/gift-card', name: 'api_pos_gift_card', methods: ['GET'])]
    public function value(Request $request, ?string $number = null): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        $number = $number !== null ? trim($number) : trim((string) $request->query->get('number', ''));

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

        // Only this card's value travels back: a lookup must never list the shop's
        // other cards.
        return Json::ok([
            'value' => round((float) $card['value'], 2),
            'expiry' => (string) ($card['expiry_date'] ?? ''),
        ]);
    }

    /**
     * Email the invoice for one sale.
     *
     * The recipient is the e-mail stored on that sale (`orders.customer_email`,
     * written from the customer when the sale was rung up). An address typed in
     * the request cannot redirect it: a different address is refused, and only
     * a walk-in sale with no stored address may supply one.
     */
    #[Route('/api/pos/send-invoice', name: 'api_pos_send_invoice', methods: ['POST'])]
    public function send(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'pos.use')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $id = (int) ($input['id'] ?? 0);
        $posted = trim(strip_tags((string) ($input['email'] ?? '')));

        $order = $id > 0 ? $this->sales->order($id) : null;

        if ($order === null) {
            return Json::fail('That sale no longer exists.', [], Json::NOT_FOUND);
        }

        $stored = trim((string) ($order['customer_email'] ?? ''));

        if ($stored === '' && (int) ($order['customer_id'] ?? 0) > 0) {
            try {
                $stored = trim((string) $this->tenant->db()->fetchOne(
                    'SELECT email FROM customers WHERE id = ? LIMIT 1',
                    [(int) $order['customer_id']]
                ));
            } catch (\Throwable) {
                $stored = '';
            }
        }

        if ($posted !== '' && !filter_var($posted, FILTER_VALIDATE_EMAIL)) {
            return Json::fail('Enter a valid email address.', ['email' => 'Invalid'], Json::INVALID);
        }

        if ($stored !== '' && $posted !== '' && strcasecmp($stored, $posted) !== 0) {
            return Json::fail(
                'This invoice can only be sent to the customer on the sale (' . $stored . ').',
                ['email' => 'Mismatch'],
                Json::INVALID
            );
        }

        $to = $stored !== '' ? $stored : $posted;

        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return Json::fail('This sale has no customer email address.', ['email' => 'Required'], Json::INVALID);
        }

        $html = $this->composeEmail($order, $request);
        $siteName = trim((string) ($this->setting->row()['site_name'] ?? ''));
        $host = preg_replace('/:\d+$/', '', (string) ($request->getHost() ?: 'salepoint.ng')) ?: 'salepoint.ng';
        $accepted = $this->mailer->send(
            $to,
            'Receipt from ' . ($siteName !== '' ? $siteName : 'Salepoint'),
            $html,
            $siteName !== '' ? $siteName : 'Salepoint',
            'noreply@' . $host
        );

        return Json::ok(
            ['order_id' => $id, 'recipient' => $to, 'accepted' => $accepted],
            $accepted
                ? 'Invoice sent to ' . $to . '.'
                : 'Invoice for sale #' . $id . ' is addressed to ' . $to . ' (no mail transport is configured on this server).'
        );
    }

    /**
     * Remember the outlet the owner picked. Same three-hour `outlet` cookie the
     * legacy action set; the till reads it on the next visit.
     */
    #[Route('/api/pos/owner-outlet', name: 'api_pos_owner_outlet', methods: ['PUT'])]
    public function ownerOutlet(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if ((int) $user->role !== 1) {
            return Json::fail('Only the owner may choose an outlet.', [], Json::FORBIDDEN);
        }

        $input = $this->body($request);
        $outletId = (int) ($input['outlet_id'] ?? $request->query->get('outlet_id', 0));

        if ($outletId <= 0 || $this->pos->outlet($outletId) === null) {
            return Json::fail('Choose an outlet.', ['outlet_id' => 'Required'], Json::INVALID);
        }

        $response = Json::ok(
            ['outlet_id' => $outletId],
            'Outlet selected.',
            [],
            '/pos'
        );

        $response->headers->setCookie(
            Cookie::create('outlet', (string) $outletId, time() + 10800, '/', null, false, false)
        );

        return $response;
    }

    /* ------------------------------------------------------------------ internals */

    /**
     * The e-mailed document is the CI3 `send_invoice` receipt, copied field for
     * field: same items (in id order, code under the name), same totals, same
     * payment lines and footer.
     *
     * @param array<string,mixed> $order
     */
    private function composeEmail(array $order, Request $request): string
    {
        $dateFormat = (string) $this->setting->get('datetime_format', 'Y-m-d');
        $id = (int) $order['id'];

        $items = [];
        $totalItemAmt = 0.0;
        $totalItemQty = 0.0;

        foreach ($this->sales->orderItems($id) as $index => $item) {
            $qty = (float) $item['qty'];
            $price = (float) $item['price'];
            $line = $qty * $price;
            $totalItemAmt += $line;
            $totalItemQty += $qty;
            $items[] = [
                'n' => $index + 1,
                'name' => (string) $item['product_name'],
                'code' => (string) $item['product_code'],
                'qty' => $qty,
                'price' => $price,
                'line' => $line,
            ];
        }

        $payments = [];
        $totalPaidAmt = 0.0;

        foreach ($this->sales->orderPayments($id) as $payment) {
            $amount = (float) $payment['payment_amount'];
            $totalPaidAmt += $amount;
            $methodId = (string) ($payment['payment_method_id'] ?? '');
            $number = (string) ($payment['number'] ?? '');
            $display = '';

            if (\in_array($methodId, ['3', '4'], true)) {
                $display = 'Card Number : ' . $number;
            } elseif ($methodId === '5') {
                $display = 'Cheque Number : ' . $number;
            } elseif ($methodId === '7') {
                $display = 'Gift Card Number : ' . $number;
            }

            $created = strtotime((string) $payment['created_datetime']);
            $payments[] = [
                'method' => (string) $payment['payment_method_name'],
                'date' => $created === false ? '' : date($dateFormat, $created),
                'display' => $display,
                'amount' => $amount,
            ];
        }

        $grandTotal = (float) $order['grandtotal'];
        $stamp = strtotime((string) $order['ordered_datetime']);
        $mobile = trim((string) ($order['customer_mobile'] ?? ''));
        $logoUrl = $this->logo->url((string) $this->setting->get('site_logo', ''));

        if (str_starts_with($logoUrl, '/')) {
            $logoUrl = $request->getSchemeAndHttpHost() . $logoUrl;
        }

        return $this->renderView('pos/invoice_email.html.twig', [
            'order_id' => $id,
            'ordered_dtm' => $stamp === false ? (string) $order['ordered_datetime'] : date($dateFormat . ' H:i A', $stamp),
            'customer_name' => (string) ($order['customer_name'] ?? ''),
            'customer_mobile' => $mobile !== '' ? $mobile : '-',
            'outlet_name' => (string) ($order['outlet_name'] ?? ''),
            'outlet_address' => (string) ($order['outlet_address'] ?? ''),
            'outlet_contact' => (string) ($order['outlet_contact'] ?? ''),
            'receipt_footer' => (string) ($order['outlet_receipt_footer'] ?? ''),
            'logo_url' => $logoUrl,
            'site_name' => trim((string) ($this->setting->row()['site_name'] ?? '')),
            'items' => $items,
            'payments' => $payments,
            'total_item_qty' => $totalItemQty,
            'total_item_amt' => $totalItemAmt,
            'discount_total' => (float) ($order['discount_total'] ?? 0),
            'discount_percentage' => (string) ($order['discount_percentage'] ?? ''),
            'sub_total' => (float) $order['subtotal'],
            'tax_amt' => (float) $order['tax'],
            'grand_total' => $grandTotal,
            'total_paid_amt' => $totalPaidAmt,
            'return_change' => (float) ($order['return_change'] ?? 0),
            'unpaid_amt' => $totalPaidAmt - $grandTotal,
        ]);
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }
}