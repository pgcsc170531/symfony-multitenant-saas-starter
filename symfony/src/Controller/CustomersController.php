<?php

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\CustomerRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Domain\CustomerBalance;
use App\Export\ExcelWriter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Customers — P2.
 *
 * The list paints its first page server-side (D10) and `/api/customers` serves
 * page 2+ and every search afterwards, swapping only the table body.
 *
 * The three delete guards are ported verbatim from `Customers::_customer_delete_reason()`
 * because they protect real money: a customer whose account is not settled must not
 * disappear, and neither must one whose orders would be left pointing at nothing.
 *
 * F2.3 closed the screens out: the legacy entry points (`addCustomer`,
 * `edit_customer`, `searchcustomer`, the `view/<offset>` pager) redirect into the
 * one list screen, and the export is a real workbook (`ExcelWriter`) instead of a
 * page of the table.
 */
final class CustomersController extends AbstractController
{
    private const STRINGS = [
        'customers', 'add_customer', 'edit_customer', 'customer_name', 'email',
        'mobile', 'action', 'edit', 'history', 'debit', 'delete', 'search',
        'no_match_found', 'no_records', 'save', 'cancel', 'close', 'name',
        'walk_in_account', 'balance', 'outstanding', 'settled', 'in_credit',
        'customer_delete_is_default', 'customer_delete_outstanding',
        'customer_delete_in_credit', 'customer_delete_has_history',
        'delete_customer', 'update_customer', 'showing', 'entries', 'previous', 'next',
        'page', 'of', 'required_field', 'invalid_email', 'export', 'loading',
        'total_order', 'total_amount_spent', 'customer_report', 'export_to_excel',
        'err_session', 'err_forbidden',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly CustomerRepository $customers,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly \App\Ui\LocaleOverride $locale,
        private readonly ExcelWriter $excel,
        private readonly \App\Ui\Translator $translator,
    ) {
    }

    /* ------------------------------------------------------------------- screens */

    #[Route('/customers/view', name: 'customers_view', methods: ['GET'])]
    public function view(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);

        if (!$this->permissions->can($user, 'customers.view')) {
            return $this->forbidden();
        }

        $term = trim((string) $request->query->get('q', ''));
        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $rows = $this->customers->page($term, $perPage, ($page - 1) * $perPage);
        $total = $this->customers->count($term);

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, 'customers', 'customers', self::STRINGS);
        $data += [
            'csrf' => $token,
            'currency' => $this->setting->currencySymbol(),
            'pageJs' => '/assets/js/pages/customers.js',
        ];

        $response = $this->render('customers/view.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $rows,
            'term' => $term,
            'page' => $page,
            'page_count' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
            'per_page' => $perPage,
            'default_customer_id' => $this->setting->defaultCustomerId(),
            'currency' => $this->setting->currencySymbol(),
            'can_add' => $this->permissions->can($user, 'customers.add'),
            'can_edit' => $this->permissions->can($user, 'customers.edit'),
            'can_delete' => $this->permissions->can($user, 'delete_customer'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* ------------------------------------------------- legacy entry points (F2.3) */

    /**
     * `Customers::addCustomer` was a page of its own. There is one customer screen
     * now, and its editor is a dialog on it — so the old URL opens that dialog
     * instead of 404ing in a menu somewhere.
     */
    #[Route('/customers/addcustomer', name: 'customers_addcustomer', methods: ['GET'])]
    public function addScreen(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        if (!$this->permissions->can($user, 'customers.add')) {
            return $this->forbidden();
        }

        return $this->redirect('/customers/view?open=add');
    }

    /**
     * `Customers::edit_customer?cust_id=` — same story. The query parameter is
     * carried over, and `id` is accepted too because the newer links use it.
     */
    #[Route('/customers/edit_customer', name: 'customers_edit_customer', methods: ['GET'])]
    #[Route('/customers/editcustomer', name: 'customers_editcustomer', methods: ['GET'])]
    public function editScreen(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        if (!$this->permissions->can($user, 'customers.edit')) {
            return $this->forbidden();
        }

        $id = (int) ($request->query->get('cust_id') ?? $request->query->get('id') ?? 0);

        if ($id <= 0) {
            return $this->redirect('/customers/view');
        }

        return $this->redirect('/customers/view?open=edit&id=' . $id);
    }

    /**
     * `Customers::searchcustomer` searched three separate fields (name, email,
     * mobile). The list has one box that matches all three, so the old form's
     * term — whichever field it was typed into — becomes that box.
     */
    #[Route('/customers/searchcustomer', name: 'customers_searchcustomer', methods: ['GET'])]
    public function searchScreen(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        if (!$this->permissions->can($user, 'customers.view')) {
            return $this->forbidden();
        }

        foreach (['name', 'email', 'mobile', 'q'] as $field) {
            $term = trim((string) $request->query->get($field, ''));

            if ($term !== '') {
                return $this->redirect('/customers/view?q=' . rawurlencode($term));
            }
        }

        return $this->redirect('/customers/view');
    }

    /**
     * The legacy pager put the OFFSET in the URL (`/customers/view/20`), which old
     * bookmarks and any link written before the port still use. Convert it to the
     * page number the screen actually pages by.
     */
    #[Route('/customers/view/{offset}', name: 'customers_view_offset', methods: ['GET'], requirements: ['offset' => '\d+'])]
    public function viewOffset(Request $request, int $offset): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $perPage = max(1, $this->setting->perPage());
        $page = max(1, intdiv(max(0, $offset), $perPage) + 1);

        $query = $request->query->all();
        unset($query['page']);
        $query['page'] = $page;

        return $this->redirect('/customers/view?' . http_build_query($query));
    }

    /* ---------------------------------------------------------------------- JSON */

    #[Route('/api/customers', name: 'api_customers', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'customers.view')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $term = trim((string) $request->query->get('q', ''));
        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $rows = $this->customers->page($term, $perPage, ($page - 1) * $perPage);
        $total = $this->customers->count($term);

        return Json::ok(
            ['customers' => array_map(fn (array $r): array => $this->present($r, $user), $rows)],
            '',
            ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'pages' => max(1, (int) ceil($total / $perPage))]
        );
    }

    /**
     * One customer — what the list needs to reopen the editor from a link such as
     * `/customers/edit_customer?cust_id=7`.
     */
    #[Route('/api/customers/{id}', name: 'api_customers_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'customers.view')) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $customer = $this->customers->find($id);

        if ($customer === null) {
            return Json::fail($this->translator->t('ch_customer_not_found', $user->locale), [], Json::NOT_FOUND);
        }

        return Json::ok(['customer' => $this->present($customer + ['balance' => $this->customers->totalsOne($id)['balance']], $user)]);
    }

    /**
     * Every matching customer as an .xlsx — not the current page.
     *
     * The columns are the legacy report's (`Customers::exportCustomer`): name,
     * email, mobile, number of sales, total spent. The query term is honoured, so
     * "export" means "export what I am looking at", which is what the shop
     * actually asks for; an empty term exports everybody.
     *
     * A file is not JSON, so this is the one route that answers with a binary body.
     * Its refusals still use the envelope.
     */
    #[Route('/api/customers/export', name: 'api_customers_export', methods: ['GET'])]
    public function export(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'customers.view')) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $term = trim((string) $request->query->get('q', ''));
        $rows = $this->customers->all($term);

        $headings = [
            $this->translator->t('customer_name', $user->locale),
            $this->translator->t('email', $user->locale),
            $this->translator->t('mobile', $user->locale),
            $this->translator->t('total_order', $user->locale),
            $this->translator->t('total_amount_spent', $user->locale) . ' (' . $this->setting->currencySymbol() . ')',
        ];

        $data = array_map(static fn (array $row): array => [
            $row['fullname'],
            $row['email'],
            $row['mobile'],
            $row['orders'],
            $row['spent'],
        ], $rows);

        $report = $this->translator->t('customer_report', $user->locale);

        return $this->excel->download(
            'customers-' . date('Y-m-d') . '.xlsx',
            $headings,
            $data,
            [
                // The workbook is the shop's own document: their name leads it,
                // exactly like the printed statement does.
                'title' => $this->businessName(),
                'subtitle' => $report . ' · ' . $this->translator->t('export', $user->locale) . ' '
                    . date('Y-m-d H:i') . ($term !== '' ? ' · ' . $term : ''),
                'money' => [4],
                'quantity' => [3],
                'widths' => [32, 30, 18, 12, 18],
                'total' => [
                    \count($rows) . ' ' . $this->translator->t('customers', $user->locale),
                    null,
                    null,
                    array_sum(array_column($data, 3)),
                    array_sum(array_column($data, 4)),
                ],
            ]
        );
    }

    #[Route('/api/customers', name: 'api_customers_create', methods: ['POST'])]
    public function create(Request $request): Response
    {        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'customers.add')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $input = $this->body($request);
        $name = trim((string) ($input['fullname'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));
        $mobile = trim((string) ($input['mobile'] ?? ''));

        if ($name === '') {
            return Json::fail('Enter the customer’s name.', ['fullname' => 'Required'], Json::INVALID);
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return Json::fail('That email address is not valid.', ['email' => 'Invalid email'], Json::INVALID);
        }

        if ($this->customers->emailTaken($email)) {
            return Json::fail("Email address $email is already used by another customer.", ['email' => 'Taken'], Json::CONFLICT);
        }

        $id = $this->customers->insert([
            'fullname' => $name,
            'email' => $email,
            'mobile' => $mobile,
            'created_user_id' => $user->id,
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        return Json::ok(
            ['customer' => $this->present($this->customers->find($id) ?? [], $user)],
            "Customer $name added.",
            [],
            null,
            Json::CREATED
        );
    }

    #[Route('/api/customers/{id}', name: 'api_customers_update', methods: ['PUT', 'POST'], requirements: ['id' => '\d+'])]
    public function update(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'customers.edit')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $existing = $this->customers->find($id);

        if ($existing === null) {
            return Json::fail('That customer no longer exists.', [], Json::NOT_FOUND);
        }

        $input = $this->body($request);
        $name = trim((string) ($input['fullname'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));
        $mobile = trim((string) ($input['mobile'] ?? ''));

        if ($name === '') {
            return Json::fail('Enter the customer’s name.', ['fullname' => 'Required'], Json::INVALID);
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return Json::fail('That email address is not valid.', ['email' => 'Invalid email'], Json::INVALID);
        }

        if ($this->customers->emailTaken($email, $id)) {
            return Json::fail("Email address $email is already used by another customer.", ['email' => 'Taken'], Json::CONFLICT);
        }

        $this->customers->update($id, ['fullname' => $name, 'email' => $email, 'mobile' => $mobile]);

        return Json::ok(
            ['customer' => $this->present($this->customers->find($id) ?? [], $user)],
            'Customer updated.'
        );
    }

    #[Route('/api/customers/{id}', name: 'api_customers_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'delete_customer')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $customer = $this->customers->find($id);

        if ($customer === null) {
            return Json::fail('That customer no longer exists.', [], Json::NOT_FOUND);
        }

        $blocked = $this->deleteBlockedReason($id);

        if ($blocked !== null) {
            return Json::fail($blocked, ['customer' => $blocked], Json::CONFLICT);
        }

        $name = (string) ($customer['fullname'] ?? '');
        $this->customers->delete($id);

        return Json::ok(null, "Deleted customer: $name.");
    }

    /* ------------------------------------------------------------------ internals */

    /** The subscriber's own name — the export is their document, not ours. */
    private function businessName(): string
    {
        // Empty (never the software's brand) when the business has not filled its
        // profile in: the header line is then simply left out.
        return trim((string) ($this->setting->row()['site_name'] ?? ''));
    }

    /**
     * Why this customer must NOT be deleted — or null when it is safe.
     *
     * Three separate protections, each with its own sentence so the operator knows
     * what to do (ported from `Customers::_customer_delete_reason()`):
     *
     *   1. the account is not settled — the unpaid orders/ledger rows would survive
     *      the delete, so the money would silently vanish from the balance report;
     *   2. it is settled but has records — those rows would be orphaned;
     *   3. it is the POS walk-in account — losing it makes the next customer the
     *      default, so sales start being filed against the wrong person.
     */
    private function deleteBlockedReason(int $id): ?string
    {
        $defaultId = $this->setting->defaultCustomerId();

        if ($defaultId > 0 && $defaultId === $id) {
            return 'This is the walk-in account the till uses. Choose another walk-in customer in Settings first.';
        }

        $t = $this->customers->totalsOne($id);
        $symbol = $this->setting->currencySymbol();

        if (!CustomerBalance::isSettled((float) $t['balance'])) {
            $amount = trim($symbol . ' ' . number_format(abs((float) $t['balance']), 2));

            return (float) $t['balance'] > 0
                ? "This customer still owes $amount. Settle the account before deleting it."
                : "This customer is in credit by $amount. Refund or adjust the account before deleting it.";
        }

        if ((int) $t['orders'] > 0 || (int) $t['ledger_rows'] > 0) {
            return sprintf(
                'This customer has %d sale(s) and %d ledger entr(ies). Deleting would orphan those records.',
                (int) $t['orders'],
                (int) $t['ledger_rows']
            );
        }

        return null;
    }

    /**
     * The row as the table and the JSON both want it — so a row can never look
     * different after a filter than it did on first paint.
     *
     * @param  array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function present(array $row, SessionUser $user): array
    {
        $id = (int) ($row['id'] ?? 0);
        $defaultId = $this->setting->defaultCustomerId();
        $balance = (float) ($row['balance'] ?? 0.0);

        return [
            'id' => $id,
            'fullname' => (string) ($row['fullname'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'mobile' => (string) ($row['mobile'] ?? ''),
            'is_walk_in' => $defaultId > 0 && $id === $defaultId,
            'balance' => $balance,
            'settled' => CustomerBalance::isSettled($balance),
            'can_edit' => $this->permissions->can($user, 'customers.edit'),
            'can_delete' => $this->permissions->can($user, 'delete_customer'),
            'delete_blocked' => $this->deleteBlockedReason($id),
        ];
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

    private function forbidden(): Response
    {
        return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
    }
}
