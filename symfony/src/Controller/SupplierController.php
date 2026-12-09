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
