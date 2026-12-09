<?php

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\SettingRepository;
use App\Repository\SupplierRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Tenancy\TenantContext;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Suppliers — P5.
 *
 * The list is the register the shop actually reads: what it owes each supplier,
 * how many accounts are open, the largest one, and the last payment made. Every
 * figure comes from `supplier_ledger`, so a purchase order received (debit) and a
 * payment made (credit) are the only things that move it.
 *
 * Same URLs as `Setting::suppliers()`; the writes are JSON.
 */
final class SupplierController extends AbstractController
{
    private const STRINGS = [
        'suppliers', 'supplier', 'add_supplier', 'supplier_name', 'supplier_email',
        'supplier_address', 'supplier_tax', 'telephone', 'fax', 'email', 'name',
        'status', 'active', 'inactive', 'action', 'edit', 'delete', 'payable',
        'outstanding_balance', 'ledger', 'pay_supplier', 'settled', 'we_owe',
        'paid_ahead', 'supplier_no_account', 'payable_total', 'payable_settled',
        'supplier_highest_balance', 'supplier_highest_none', 'supplier_last_payment',
        'supplier_last_payment_none', 'suppliers_page_hint',
        'suppliers_search_placeholder', 'search', 'reset', 'back', 'add', 'update',
        'delete_supplier', 'edit_supplier', 'cancel', 'loading', 'please_wait', 'showing', 'entries',
        'previous', 'next', 'page', 'of', 'no_match_found', 'save', 'close',

        // the statement + the settle form
        'supplier_ledger', 'outstanding_balance', 'payment_method', 'amount', 'note',
        'date', 'debit', 'credit', 'balance', 'reference', 'pay_full_balance',
        'payment_date', 'payment_date_help', 'ledger_help', 'print_small_receipt',
        'supplier_ledger_not_ready', 'supplier_payment_saved', 'enter_valid_amount',
        'enter_valid_payment_date', 'select_supplier', 'share', 'prepared_by',
        'supplier_payment_failed', 'not_allowed',

        // the printed slip
        'print',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly SupplierRepository $suppliers,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly TenantContext $tenant,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly string $assetDir,
    ) {
    }

    /* ------------------------------------------------------------------- screens */

    #[Route('/setting/suppliers', name: 'setting_suppliers', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'settings.suppliers')) {
            return $this->forbidden();
        }

        $search = trim((string) $request->query->get('q', ''));
        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $rows = $this->suppliers->page($search, $perPage, ($page - 1) * $perPage);
        $total = $this->suppliers->count($search);
        $balances = $this->suppliers->balances();

        $presented = array_map(function (array $row) use ($balances): array {
            $id = (int) $row['id'];

            return $row + [
                'has_account' => \array_key_exists($id, $balances),
                'balance' => $balances[$id] ?? 0.0,
                'blocked' => $this->suppliers->deleteBlockedReason($id),
            ];
        }, $rows);

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'suppliers', $token);

        $response = $this->render('suppliers/list.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $presented,
            'search' => $search,
            'page' => $page,
            'page_count' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
            'overview' => $this->suppliers->overview(),
            'currency' => $this->setting->currencySymbol(),
            'can_add' => (int) $user->role === 1,
            'can_delete' => (int) $user->role === 1,
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/setting/addsupplier', name: 'setting_supplier_add', methods: ['GET'])]
    public function add(Request $request): Response
    {
        return $this->form($request, null);
    }

    #[Route('/setting/editsupplier', name: 'setting_supplier_edit', methods: ['GET'])]
    public function edit(Request $request): Response
    {
        $supplier = $this->suppliers->find((int) $request->query->get('id', 0));

        if ($supplier === null) {
            return $this->redirect('/setting/suppliers');
        }

        return $this->form($request, $supplier);
    }

    /** @param array<string,mixed>|null $supplier */
    private function form(Request $request, ?array $supplier): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'settings.suppliers')) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->shell($user, $supplier === null ? 'add_supplier' : 'edit_supplier', $token);

        $response = $this->render('suppliers/form.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'mode' => $supplier === null ? 'add' : 'edit',
            'supplier' => $supplier,
            'can_delete' => $supplier !== null
                && (int) $user->role === 1
                && $this->suppliers->deleteBlockedReason((int) $supplier['id']) === null,
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * One supplier's statement, plus the form that settles it.
     *
     * debit  = goods arrived and were not paid for -> we owe more
     * credit = money paid to the supplier         -> we owe less
     *
     * The balance printed after each row is the figure FROZEN on that row when it
     * was written (`supplier_ledger.balance_after`), so an old statement never
     * changes because something happened later.
     */
    #[Route('/setting/supplier_ledger', name: 'setting_supplier_ledger', methods: ['GET'])]
    public function ledger(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'settings.suppliers')) {
            return $this->forbidden();
        }

        $id = (int) $request->query->get('id', '0');
        $supplier = $id > 0 ? $this->suppliers->find($id) : null;

        if ($supplier === null) {
            // The list's rows link here directly, so a stale link must land
            // somewhere useful rather than on an error page.
            return $this->redirect('/setting/suppliers');
        }

        $dateFormat = (string) $this->setting->get('datetime_format', 'Y-m-d');

        $entries = array_map(function (array $row) use ($dateFormat): array {
            $shown = $this->suppliers->rowDate($row);
            $row['shown_date'] = $shown;
            $ts = strtotime($shown);
            $row['shown_label'] = $ts === false ? $shown : date($dateFormat . ' H:i', $ts);

            return $row;
        }, $this->suppliers->entries($id));

        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($entries as $entry) {
            if ((string) $entry['entry_type'] === 'debit') {
                $totalDebit += (float) $entry['amount'];
            } else {
                $totalCredit += (float) $entry['amount'];
            }
        }

        $balance = $this->suppliers->balance($id);
        $ledgerReady = $this->suppliers->ledgerReady();
        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'supplier_ledger', $token);

        $response = $this->render('suppliers/ledger.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'supplier' => $supplier,
            'entries' => $entries,
            'balance' => $balance,
            'total_debit' => round($totalDebit, 2),
            'total_credit' => round($totalCredit, 2),
            'ledger_ready' => $ledgerReady,
            'payment_methods' => $this->suppliers->paymentMethods(),
            'currency' => $this->setting->currencySymbol(),
            'today' => date('Y-m-d'),
            'dateformat' => $dateFormat,
            'payment_date_ready' => $this->suppliers->paymentDateReady(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * The printable supplier payment receipt (80 mm slip, same family as the sale
     * receipt). The balance on it is `supplier_ledger.balance_after` — the figure
     * frozen on THAT row — so a reprint can never show today's balance.
     */
    #[Route('/setting/print_supplier_receipt', name: 'setting_print_supplier_receipt', methods: ['GET'])]
    public function printReceipt(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'settings.suppliers')) {
            return $this->forbidden();
        }

        $id = (int) $request->query->get('id', '0');
        $entry = $id > 0 ? $this->suppliers->entry($id) : null;

        if ($entry === null) {
            return $this->redirect('/setting/suppliers');
        }

        $locale = $user->locale;
        $keys = [
            'pay_supplier', 'suppliers', 'amount', 'payment_method', 'note', 'date',
            'reference', 'outstanding_balance', 'back', 'print_small_receipt', 'share',
            'prepared_by', 'telephone', 'print',
        ];
        $strings = [];

        foreach ($keys as $key) {
            $strings[$key] = $this->translator->t($key, $locale);
        }

        return $this->render('suppliers/receipt.html.twig', [
            'brand' => 'Salepoint',
            'locale' => $locale,
            'dir' => $locale === 'arabic' ? 'rtl' : 'ltr',
            'strings' => $strings,
            'entry' => $entry,
            'supplier' => $this->suppliers->find((int) $entry['supplier_id']),
            'paid_by' => (string) ($entry['created_by_name'] ?? ''),
            'shown_date' => $this->suppliers->rowDate($entry),
            'shop' => [
                'name' => (string) $this->setting->get('site_name', ''),
                'logo' => (string) $this->setting->get('site_logo', ''),
            ],
            'currency' => $this->setting->currencySymbol(),
            'dateformat' => (string) $this->setting->get('datetime_format', 'Y-m-d'),
            'css_ver' => $this->cssVersion(),
        ]);
    }

    /* ---------------------------------------------------------------------- JSON */

    #[Route('/api/suppliers', name: 'api_suppliers_create', methods: ['POST'])]
    public function jsonCreate(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.suppliers')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);
        $error = $this->validate($input);

        if ($error !== null) {
            return $error;
        }

        $id = $this->suppliers->insert([
            'name' => trim((string) $input['name']),
            'tax' => $this->decimal($input['tax'] ?? ''),
            'email' => trim((string) ($input['email'] ?? '')),
            'address' => trim((string) $input['address']),
            'tel' => trim((string) $input['tel']),
            'fax' => trim((string) ($input['fax'] ?? '')),
            'created_user_id' => $user->id,
            'created_datetime' => date('Y-m-d H:i:s'),
            'updated_user_id' => '0',
            'updated_datetime' => '0000-00-00 00:00:00',
            'status' => '1',
        ]);

        return Json::ok(
            ['id' => $id, 'supplier' => $this->suppliers->find($id)],
            'Successfully Added Supplier : ' . trim((string) $input['name']),
            [],
            '/setting/suppliers',
            Json::CREATED
        );
    }

    /**
     * Record a supplier payment, partial or full. A payment is a CREDIT: it reduces
     * what we owe. The row freezes the balance it produced, so the receipt can be
     * reprinted years later and still show that day's figure.
     *
     * `created_datetime` is when the row was written (audit, always now);
     * `payment_date` is when the money actually moved (an operator may be recording
     * yesterday's payment today).
     */
    #[Route('/api/supplier-payments', name: 'api_supplier_payments_create', methods: ['POST'])]
    public function jsonPayment(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.suppliers')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if (!$this->suppliers->ledgerReady()) {
            return Json::fail('This shop has no supplier ledger yet.', [], Json::CONFLICT);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $supplierId = (int) ($input['supplier_id'] ?? 0);
        $amount = trim((string) ($input['amount'] ?? ''));
        $paymentDate = $this->paymentDate($input['payment_date'] ?? '');
        $methodId = trim((string) ($input['payment_method_id'] ?? ''));
        $note = trim((string) ($input['note'] ?? ''));

        if ($supplierId <= 0) {
            return Json::fail('Please select a supplier.', ['supplier_id' => 'Required'], Json::INVALID);
        }

        if (!is_numeric($amount) || (float) $amount <= 0) {
            return Json::fail('Please enter a valid amount.', ['amount' => 'Invalid'], Json::INVALID);
        }

        if ($paymentDate === '') {
            return Json::fail('Please enter a valid payment date.', ['payment_date' => 'Invalid'], Json::INVALID);
        }

        $supplier = $this->suppliers->find($supplierId);

        if ($supplier === null) {
            return Json::fail('That supplier no longer exists.', [], Json::NOT_FOUND);
        }

        $methodName = '';

        if ($methodId !== '') {
            foreach ($this->suppliers->paymentMethods() as $method) {
                if ((string) $method['id'] === $methodId) {
                    $methodName = (string) $method['name'];

                    break;
                }
            }
        }

        $ledgerId = $this->suppliers->postEntry([
            'supplier_id' => $supplierId,
            'entry_type' => 'credit',
            'amount' => round((float) $amount, 2),
            'payment_method_id' => $methodId === '' ? null : (int) $methodId,
            'payment_method_name' => $methodName,
            'reference_id' => null,
            'note' => $note,
            'payment_date' => $paymentDate,
            'created_user_id' => $user->id,
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        if ($ledgerId <= 0) {
            return Json::fail('The payment could not be saved. Please try again.', [], Json::SERVER_ERROR);
        }

        // A receipt number the shop can quote back to the supplier.
        $reference = 'SPY' . str_pad((string) $ledgerId, 6, '0', STR_PAD_LEFT);
        $this->suppliers->updateLedgerReference($ledgerId, $reference);

        return Json::ok(
            ['receipt' => $this->suppliers->paymentReceipt($ledgerId)],
            'Supplier payment saved.',
            [],
            null,
            Json::CREATED
        );
    }

    #[Route('/api/suppliers/{id}', name: 'api_suppliers_update', methods: ['POST', 'PUT'], requirements: ['id' => '\d+'])]
    public function jsonUpdate(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.suppliers')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        if ($this->suppliers->find($id) === null) {
            return Json::fail('That supplier no longer exists.', [], Json::NOT_FOUND);
        }

        $input = $this->body($request);
        $error = $this->validate($input);

        if ($error !== null) {
            return $error;
        }

        $this->suppliers->update($id, [
            'name' => trim((string) $input['name']),
            'tax' => $this->decimal($input['tax'] ?? ''),
            'email' => trim((string) ($input['email'] ?? '')),
            'address' => trim((string) $input['address']),
            'tel' => trim((string) $input['tel']),
            'fax' => trim((string) ($input['fax'] ?? '')),
            'status' => (string) ($input['status'] ?? '1') === '0' ? '0' : '1',
            'updated_user_id' => $user->id,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ]);

        return Json::ok(
            ['id' => $id, 'supplier' => $this->suppliers->find($id)],
            'Successfully Updated Supplier : ' . trim((string) $input['name']),
            [],
            '/setting/suppliers'
        );
    }

    #[Route('/api/suppliers/{id}', name: 'api_suppliers_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function jsonDelete(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if ((int) $user->role !== 1) {
            return Json::fail('Only the owner may delete a supplier.', [], Json::FORBIDDEN);
        }

        $supplier = $this->suppliers->find($id);

        if ($supplier === null) {
            return Json::fail('That supplier no longer exists.', [], Json::NOT_FOUND);
        }

        $blocked = $this->suppliers->deleteBlockedReason($id);

        if ($blocked !== null) {
            return Json::fail($blocked, ['supplier' => $blocked], Json::CONFLICT);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $this->suppliers->delete($id);

        return Json::ok(null, 'Successfully Deleted Supplier : ' . (string) $supplier['name'], [], '/setting/suppliers');
    }

    /* ------------------------------------------------------------------ internals */

    /** @param array<string,mixed> $input */
    private function validate(array $input): ?Response
    {
        if (trim((string) ($input['name'] ?? '')) === '') {
            return Json::fail('Please enter Supplier Name!', ['name' => 'Required'], Json::INVALID);
        }

        if (trim((string) ($input['tel'] ?? '')) === '') {
            return Json::fail('Please enter Supplier Telephone Number!', ['tel' => 'Required'], Json::INVALID);
        }

        if (trim((string) ($input['address'] ?? '')) === '') {
            return Json::fail('Please enter Supplier Address!', ['address' => 'Required'], Json::INVALID);
        }

        $email = trim((string) ($input['email'] ?? ''));

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return Json::fail('That email address is not valid.', ['email' => 'Invalid'], Json::INVALID);
        }

        return null;
    }

    /**
     * The business date of a payment as Y-m-d — today when the field was left blank.
     * A future date is not a payment, it is a typo, so it comes back as `''` for the
     * caller to reject rather than polluting the statement.
     */
    private function paymentDate(mixed $value): string
    {
        $raw = trim((string) $value);

        if ($raw === '') {
            return date('Y-m-d');
        }

        $ts = strtotime($raw);

        if ($ts === false) {
            return '';
        }

        $date = date('Y-m-d', $ts);

        return $date > date('Y-m-d') ? '' : $date;
    }

    private function cssVersion(): string
    {
        $path = $this->assetDir . '/css/app.css';
        $mtime = @filemtime($path);

        return $mtime === false ? '0' : (string) $mtime;
    }

    /** `suppliers.tax` is a DOUBLE: a blank box is 0, never `''` (1366 otherwise). */
    private function decimal(mixed $value): string
    {
        $raw = trim((string) $value);

        return ($raw === '' || !is_numeric($raw)) ? '0' : $raw;
    }

    private function requireUser(Request $request): SessionUser|Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        return $this->locale->apply($user, $request);
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }

    /** @return array<string,mixed> */
    private function shell(SessionUser $user, string $titleKey, string $token): array
    {
        $data = $this->payload->shell($user, $this->translator->t($titleKey, $user->locale), 'suppliers', self::STRINGS);
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/suppliers.js';

        return $data;
    }

    private function forbidden(): Response
    {
        return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
    }
}
