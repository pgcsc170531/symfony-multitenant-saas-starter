<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Export\ExcelWriter;
use App\Repository\CustomerRepository;
use App\Repository\CustomerStatementRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F2.2 — one customer's statement, and the three tabs behind it.
 *
 * Port of `Customers::customer_history / history_sales_ajax / history_ledger_ajax
 * / history_payments_ajax`, plus the two legacy redirects (`debit_history`,
 * `payment_history`) and `/customers/report`.
 *
 * The arithmetic lives in `CustomerStatementRepository`; the balance itself is
 * `LedgerRepository::balance()` — the same call the Receive Payment screen and the
 * deposit lists use, so three screens can never disagree about what is owed.
 *
 * The tab bodies are Alpine-rendered from these four endpoints (the legacy did the
 * same with its `*_ajax` methods); the page itself — customer, balance, tabs — is
 * server-rendered, so it is useful before any JavaScript runs.
 */
final class CustomerHistoryController extends AbstractController
{
    private const TABS = ['sales', 'ledger', 'payments'];

    private const STRINGS = [
        'customers', 'sale_id', 'type', 'products', 'quantity', 'total_quantity',
        'sub_total', 'paid_amt', 'unpaid_amount', 'date_time', 'description',
        'debit', 'credit', 'balance', 'outstanding_balance', 'account_balance',
        'deposit', 'sales', 'ledger', 'payments', 'received_by', 'payment_method',
        'amount', 'action', 'receipt', 'total', 'no_match_found', 'back',
        'please_wait', 'page', 'of', 'previous', 'next', 'showing', 'entries',
        'receive_payment', 'customer', 'mobile', 'print', 'customer_name',
        'grand_total', 'account_settled', 'balance_owes', 'balance_in_credit',
        'outstanding_amount_due', 'deposit_credit_note', 'ch_how_balance',
        'ch_carry', 'ch_customer_not_found', 'ch_invoice_payment', 'payment',
        'deposit', 'export', 'breakdown', 'walk_in_no_balance',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly CustomerRepository $customers,
        private readonly CustomerStatementRepository $statement,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly ExcelWriter $excel,
        private readonly string $assetDir = '',
    ) {
    }

    /* ------------------------------------------------------------------ screens */

    #[Route('/customers/customer_history', name: 'customers_customer_history', methods: ['GET'])]
    public function history(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'customers.history')) {
            return $this->forbidden();
        }

        $customer = $this->customers->find((int) $request->query->get('cust_id', 0));

        if ($customer === null) {
            return $this->redirect('/customers/view');
        }

        $tab = (string) $request->query->get('tab', 'sales');

        if (!\in_array($tab, self::TABS, true)) {
            $tab = 'sales';
        }

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, 'customer_history', 'customers', self::STRINGS);
        $app = $data + [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/customer-history.js',
        ];

        $response = $this->render('customers/history.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'customer' => $customer,
            'tab' => $tab,
            'currency' => $this->setting->currencySymbol(),
            'summary' => $this->statement->statement((int) $customer['id']),
            'per_page' => $this->setting->perPage(),
            'can_receive' => $this->permissions->can($user, 'debit.receive_payment')
                && !$this->setting->isWalkIn((int) $customer['id']),
            'is_walk_in' => $this->setting->isWalkIn((int) $customer['id']),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * The printable statement — the sheet you hand over when a customer says
     * "I already paid". The journal is the whole account (the same rows as the
     * ledger tab, unpaged) and the closing balance is the balance above the tabs.
     */
    #[Route('/customers/print_statement', name: 'customers_print_statement', methods: ['GET'])]
    public function printStatement(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'customers.history')) {
            return $this->forbidden();
        }

        $customer = $this->customers->find((int) $request->query->get('cust_id', 0));

        if ($customer === null) {
            return $this->redirect('/customers/view');
        }

        $keys = [
            'customer_statement', 'customer', 'mobile', 'date', 'description',
            'debit', 'credit', 'balance', 'outstanding_balance', 'sales',
            'account_settled', 'balance_owes', 'balance_in_credit', 'print', 'back',
            'ch_carry', 'printed_on',
        ];
        $strings = [];

        foreach ($keys as $key) {
            $strings[$key] = $this->translator->t($key, $user->locale);
        }

        // Unpaged: the sheet must show every movement, oldest first.
        $journal = $this->statement->ledger((int) $customer['id'], 100000, 0);

        foreach ($journal['rows'] as $index => $row) {
            $journal['rows'][$index]['datetime'] = $this->display((string) $row['datetime']);
        }

        return $this->render('customers/print_statement.html.twig', [
            'brand' => 'Salepoint',
            'locale' => $user->locale,
            'dir' => $user->locale === 'arabic' ? 'rtl' : 'ltr',
            'strings' => $strings,
            'customer' => $customer,
            'rows' => $journal['rows'],
            'balance' => $journal['balance'],
            'summary' => $this->statement->statement((int) $customer['id']),
            'site' => $this->setting->row(),
            'currency' => $this->setting->currencySymbol(),
            'printed_at' => date('Y-m-d H:i'),
            'css_ver' => $this->cssVersion(),
        ]);
    }

    /** The legacy `debit_history` was only ever a redirect to the ledger tab. */
    #[Route('/customers/debit_history', name: 'customers_debit_history', methods: ['GET'])]
    public function debitHistory(Request $request): Response
    {
        return $this->tabRedirect($request, 'ledger');
    }

    /** …and `payment_history` to the payments tab. */
    #[Route('/customers/payment_history', name: 'customers_payment_history', methods: ['GET'])]
    public function paymentHistory(Request $request): Response
    {
        return $this->tabRedirect($request, 'payments');
    }

    /**
     * `/customers/report` was the customers-with-balances list; the Symfony list at
     * `/customers/view` already shows that column, so the URL points there.
     */
    #[Route('/customers/report', name: 'customers_report', methods: ['GET'])]
    public function report(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'customers.view')) {
            return $this->forbidden();
        }

        return $this->redirect('/customers/view');
    }

    /* --------------------------------------------------------------------- JSON */

    #[Route('/api/customers/{id}/history', name: 'api_customer_history', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function sales(int $id, Request $request): JsonResponse
    {
        $refusal = $this->guard($request, $id);

        if ($refusal instanceof JsonResponse) {
            return $refusal;
        }

        [$limit, $offset, $page] = $this->page($request);
        $total = $this->statement->salesCount($id);

        return Json::ok([
            'rows' => $this->formatSales($this->statement->sales($id, $limit, $offset)),
            'totals' => $this->statement->salesTotals($id),
            'pagination' => $this->pagination($page, $limit, $total),
        ]);
    }

    #[Route('/api/customers/{id}/ledger', name: 'api_customer_ledger', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function ledger(int $id, Request $request): JsonResponse
    {
        $refusal = $this->guard($request, $id);

        if ($refusal instanceof JsonResponse) {
            return $refusal;
        }

        [$limit, $offset, $page] = $this->page($request);
        $found = $this->statement->ledger($id, $limit, $offset);

        return Json::ok([
            'rows' => $this->formatLedger($found['rows']),
            'balance' => $found['balance'],
            'pagination' => $this->pagination($page, $limit, $found['total']),
        ]);
    }

    #[Route('/api/customers/{id}/payments', name: 'api_customer_payments', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function payments(int $id, Request $request): JsonResponse
    {
        $refusal = $this->guard($request, $id);

        if ($refusal instanceof JsonResponse) {
            return $refusal;
        }

        [$limit, $offset, $page] = $this->page($request);
        $found = $this->statement->payments($id, $limit, $offset);

        return Json::ok([
            'rows' => $this->formatPayments($found['rows']),
            'total_paid' => $found['paid'],
            'pagination' => $this->pagination($page, $limit, $found['total']),
        ]);
    }

    #[Route('/api/customers/{id}/statement', name: 'api_customer_statement', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function summary(int $id, Request $request): JsonResponse
    {
        $refusal = $this->guard($request, $id);

        if ($refusal instanceof JsonResponse) {
            return $refusal;
        }

        return Json::ok($this->statement->statement($id));
    }

    /**
     * The visible tab as a workbook — EVERY row of it, not the page on screen.
     *
     * The legacy `Customers::exportCustomerHistory` exported the sales list only;
     * this one follows the tab (`?tab=`, default `sales`, exactly what the screen
     * defaults to), so "export" means "what I am looking at" on all three.
     *
     * A file is not JSON: this route answers with the workbook bytes, and its
     * refusals still use the envelope.
     */
    #[Route('/api/customers/{id}/history/export', name: 'api_customer_history_export', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function exportHistory(int $id, Request $request): Response
    {
        $user = $this->guard($request, $id);

        if ($user instanceof JsonResponse) {
            return $user;
        }

        $customer = $this->customers->find($id);

        if ($customer === null) {
            return Json::fail($this->translator->t('ch_customer_not_found', $user->locale), [], Json::NOT_FOUND);
        }

        $tab = (string) $request->query->get('tab', 'sales');

        if (!\in_array($tab, self::TABS, true)) {
            $tab = 'sales';
        }

        $t = fn (string $key): string => $this->translator->t($key, $user->locale);
        $name = (string) ($customer['fullname'] ?? '');
        $stamp = $t('export') . ' ' . date('Y-m-d H:i');

        // The shop's own name leads the sheet (its receipts already do); the
        // software's brand never appears on a subscriber's document.
        $business = trim((string) ($this->setting->row()['site_name'] ?? ''));

        // Unpaged on purpose: the point of an export is the whole set.
        $all = 100000;

        if ($tab === 'sales') {
            $rows = $this->statement->sales($id, $all, 0);
            $totals = $this->statement->salesTotals($id);

            $data = [];
            $qty = 0.0;

            foreach ($rows as $row) {
                $items = [];

                foreach (($row['items'] ?? []) as $item) {
                    $items[] = ((string) $item['name'] !== '' ? (string) $item['name'] : (string) $item['code'])
                        . ' × ' . (0 + (float) $item['qty']);
                }

                $qty += (float) $row['total_items'];

                $data[] = [
                    (int) $row['id'],
                    (string) $row['status'] === '1' ? $t('sales') : $t('return_order'),
                    $this->display((string) $row['ordered_datetime']),
                    implode('; ', $items),
                    (float) $row['total_items'],
                    (float) $row['subtotal'],
                    (float) $row['paid_amt'],
                    (float) $row['grandtotal'] - (float) $row['paid_amt'],
                    (float) $row['grandtotal'],
                ];
            }

            return $this->excel->download(
                'statement-sales-' . $id . '-' . date('Y-m-d') . '.xlsx',
                [
                    $t('sale_id'), $t('type'), $t('date_time'), $t('products'),
                    $t('total_quantity'), $t('sub_total'), $t('paid_amt'),
                    $t('unpaid_amount'), $t('grand_total'),
                ],
                $data,
                [
                    'title' => $business,
                    'sheet' => $t('sales_history') . ' — ' . $name,
                    'subtitle' => $t('sales_history') . ' — ' . $name . ' · ' . $stamp,
                    'money' => [5, 6, 7, 8],
                    'quantity' => [4],
                    'widths' => [10, 12, 20, 46, 14, 14, 14, 14, 14],
                    'total' => [
                        $t('total'), null, null, null,
                        $qty > 0 ? $qty : '',
                        $totals['subtotal'],
                        $totals['paid'],
                        $totals['grandtotal'] - $totals['paid'],
                        $totals['grandtotal'],
                    ],
                ]
            );
        }

        if ($tab === 'ledger') {
            $journal = $this->statement->ledger($id, $all, 0);

            $data = [];

            foreach ($journal['rows'] as $row) {
                $isDebit = (string) $row['type'] === 'debit';
                $data[] = [
                    $this->display((string) $row['datetime']),
                    (string) $row['desc'],
                    $isDebit ? (float) $row['amount'] : '',
                    $isDebit ? '' : (float) $row['amount'],
                    (float) $row['balance'],
                ];
            }

            return $this->excel->download(
                'statement-ledger-' . $id . '-' . date('Y-m-d') . '.xlsx',
                [$t('date_time'), $t('description'), $t('debit'), $t('credit'), $t('balance')],
                $data,
                [
                    'title' => $business,
                    'sheet' => $t('ledger') . ' — ' . $name,
                    'subtitle' => $t('ledger') . ' — ' . $name . ' · ' . $stamp,
                    'money' => [2, 3, 4],
                    'widths' => [20, 52, 16, 16, 16],
                    'total' => [$t('outstanding_balance'), null, null, null, $journal['balance']],
                ]
            );
        }

        $found = $this->statement->payments($id, $all, 0);
        $data = [];

        foreach ($found['rows'] as $row) {
            $type = (string) $row['type'];

            $label = match ($type) {
                'ledger' => $t('payment'),
                'ledger_deduction' => $t('deposit'),
                default => $t('ch_invoice_payment'),
            };

            $data[] = [
                $this->display((string) $row['dt']),
                $label,
                (string) ($row['method'] ?? ''),
                (string) ($row['ref'] ?? ''),
                (string) ($row['received_by'] ?? ''),
                (float) $row['amount'],
            ];
        }

        return $this->excel->download(
            'statement-payments-' . $id . '-' . date('Y-m-d') . '.xlsx',
            [$t('date_time'), $t('type'), $t('payment_method'), $t('reference'), $t('received_by'), $t('amount')],
            $data,
            [
                'title' => $business,
                'sheet' => $t('payments') . ' — ' . $name,
                'subtitle' => $t('payments') . ' — ' . $name . ' · ' . $stamp,
                'money' => [5],
                'widths' => [20, 18, 18, 18, 24, 16],
                'total' => [$t('total'), null, null, null, null, $found['paid']],
            ]
        );
    }

    /* ------------------------------------------------------------------ helpers */

    private function requireUser(Request $request): SessionUser|Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        return $this->locale->apply($user, $request);
    }

    private function forbidden(): Response
    {
        return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
    }

    /**
     * The shared gate for the four endpoints: signed in, allowed, customer exists.
     */
    private function guard(Request $request, int $customerId): SessionUser|JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'customers.history')) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        if ($this->customers->find($customerId) === null) {
            return Json::fail($this->translator->t('ch_customer_not_found', $user->locale), [], Json::NOT_FOUND);
        }

        return $user;
    }

    /**
     * The page size is the business's `pagination` setting (the legacy rule) and
     * the page number is 1-based, as everywhere else in this application.
     *
     * @return array{0:int,1:int,2:int}
     */
    private function page(Request $request): array
    {
        $limit = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));

        return [$limit, ($page - 1) * $limit, $page];
    }

    /** @return array{page:int,per_page:int,total:int,pages:int} */
    private function pagination(int $page, int $limit, int $total): array
    {
        return [
            'page' => $page,
            'per_page' => $limit,
            'total' => $total,
            'pages' => max(1, (int) ceil($total / max(1, $limit))),
        ];
    }

    /** Dates travel as ISO and as the shop's own format; the table shows the latter. */
    private function display(?string $datetime): string
    {
        $format = (string) $this->setting->get('datetime_format', 'Y-m-d');
        $stamp = $datetime !== null && $datetime !== '' ? strtotime($datetime) : false;

        // The time is 24-hour (`H`), so the legacy's trailing `A` printed
        // "13:37 PM" — the same oddity on every history row. Dropped here.
        return $stamp === false ? '' : date($format . ' H:i', $stamp);
    }

    /**
     * @param  array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private function formatSales(array $rows): array
    {
        foreach ($rows as $index => $row) {
            $rows[$index]['datetime'] = $this->display((string) $row['ordered_datetime']);
            $rows[$index]['type'] = (string) $row['status'] === '1' ? 'sale' : 'return';
            $rows[$index]['subtotal'] = (float) $row['subtotal'];
            $rows[$index]['grandtotal'] = (float) $row['grandtotal'];
            $rows[$index]['paid'] = (float) $row['paid_amt'];
            $rows[$index]['unpaid'] = (float) $row['grandtotal'] - (float) $row['paid_amt'];
            $rows[$index]['total_items'] = (int) $row['total_items'];

            unset($rows[$index]['ordered_datetime'], $rows[$index]['paid_amt'], $rows[$index]['status']);
        }

        return $rows;
    }

    /**
     * @param  array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private function formatLedger(array $rows): array
    {
        foreach ($rows as $index => $row) {
            $rows[$index]['datetime'] = $this->display((string) $row['datetime']);
        }

        return $rows;
    }

    /**
     * @param  array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private function formatPayments(array $rows): array
    {
        foreach ($rows as $index => $row) {
            $rows[$index]['datetime'] = $this->display((string) $row['dt']);

            unset($rows[$index]['dt']);
        }

        return $rows;
    }

    private function tabRedirect(Request $request, string $tab): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'customers.history')) {
            return $this->forbidden();
        }

        $customerId = (int) $request->query->get('cust_id', 0);

        return $this->redirect(
            $customerId > 0
                ? '/customers/customer_history?cust_id=' . $customerId . '&tab=' . $tab
                : '/customers/view'
        );
    }

    /** The stylesheet's mtime, so a print window never shows yesterday's CSS. */
    private function cssVersion(): string
    {
        $path = rtrim($this->assetDir, '/') . '/css/app.css';
        $mtime = @filemtime($path);

        return $mtime === false ? '0' : (string) $mtime;
    }
}