<?php

namespace App\Controller;

use App\Export\ExcelWriter;
use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\ExpenseRepository;
use App\Repository\ReturnRepository;
use App\Repository\SettingRepository;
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
 * Expenses — P6.
 *
 * The screen answers three questions a shopkeeper actually asks: what did I spend
 * today, what did I spend this month, and on what. The three figures and the category
 * cards come from the same filters as the table, so they can never disagree.
 *
 * Same URLs as `Expenses.php`. The writes are JSON; deleting sets the row aside
 * (`status = 0`) instead of erasing it, so the dashboard's expense card keeps its
 * audit trail.
 */
final class ExpensesController extends AbstractController
{
    private const STRINGS = [
        'expenses', 'expenses_category', 'expenses_number', 'expenses_description',
        'expenses_delete_confirm', 'add_new_expenses', 'edit_expenses', 'amount',
        'date', 'date_from', 'date_to', 'outlets', 'all_outlets', 'all_category',
        'search', 'reset', 'action', 'edit', 'delete', 'total', 'no_match_found',
        'loading', 'back', 'save', 'close', 'reason', 'choose_outlet', 'file',
        'less_than', 'expenses_save_another', 'save',
        'expenses_need_category', 'expenses_need_amount', 'expenses_need_outlet',
        'expenses_need_date', 'expenses_change', 'expenses_category_placeholder',
        'add_expenses_category', 'edit_expenses_category', 'expenses_category_name',
        'expenses_kind', 'expenses_kind_hint', 'expenses_kind_running',
        'expenses_kind_overhead', 'active', 'inactive', 'this_month',
        'start_date', 'end_date', 'get_report', 'all', 'view',
        'status', 'update', 'cancel', 'name', 'add', 'export_to_excel',
        'today',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly ExpenseRepository $expenses,
        private readonly ReturnRepository $returns,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly TenantContext $tenant,
        private readonly ExcelWriter $excel,
        private readonly string $assetDir,
    ) {
    }

    /* ------------------------------------------------------------------- screens */

    /**
     * The legacy `/expenses` renders the dashboard, so this does the same thing.
     */
    #[Route('/expenses', name: 'expenses_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->redirect('/dashboard');
    }

    #[Route('/expenses/view', name: 'expenses_view', methods: ['GET'])]
    public function view(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'expenses.view')) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('expenses', $user->locale), 'expenses', self::STRINGS);
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/expenses.js';

        $response = $this->render('expenses/list.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'currency' => $this->setting->currencySymbol(),
            'outlets_list' => $this->expenses->outlets(),
            'categories' => $this->expenses->categories(),
            'own_outlet' => (int) $user->outlet,
            'is_owner' => (int) $user->role === 1,
            'can_add' => $this->permissions->can($user, 'expenses.add'),
            'can_edit' => $this->permissions->can($user, 'expenses.edit'),
            'can_delete' => $this->permissions->can($user, 'expenses.delete'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/expenses/addNewExpenses', name: 'expenses_add', methods: ['GET'])]
    public function add(Request $request): Response
    {
        return $this->form($request, null);
    }

    #[Route('/expenses/editExpenses', name: 'expenses_edit', methods: ['GET'])]
    public function edit(Request $request): Response
    {
        $id = (int) $request->query->get('id', '0');
        $expense = $id > 0 ? $this->expenses->find($id) : null;

        if ($expense === null) {
            return $this->redirect('/expenses/view');
        }

        return $this->form($request, $expense);
    }

    /** @param array<string,mixed>|null $expense */
    private function form(Request $request, ?array $expense): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'expenses.add')) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->payload->shell(
            $user,
            $this->translator->t($expense === null ? 'add_new_expenses' : 'edit_expenses', $user->locale),
            'expenses',
            self::STRINGS
        );
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/expenses.js';

        $response = $this->render('expenses/form.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'mode' => $expense === null ? 'add' : 'edit',
            'expense' => $expense,
            'currency' => $this->setting->currencySymbol(),
            'outlets_list' => $this->expenses->outlets(),
            'categories' => $this->expenses->categories(),
            'next_number' => $this->expenses->nextNumber(),
            'today' => date('Y-m-d'),
            'own_outlet' => (int) $user->outlet,
            'can_delete' => $expense !== null && $this->permissions->can($user, 'expenses.delete'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* ---------------------------------------------------------------- categories */

    #[Route('/expenses/expense_category', name: 'expenses_category_list', methods: ['GET'])]
    public function categories(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'expenses.view')) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('expenses_category', $user->locale), 'expenses', self::STRINGS);

        $rows = array_map(function (array $row): array {
            $row['usage'] = $this->expenses->categoryUsage((int) $row['id']);

            return $row;
        }, $this->expenses->allCategories());

        $response = $this->render('expenses/categories.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $rows,
            'can_add' => $this->permissions->can($user, 'expenses.add'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/expenses/expense_category_add', name: 'expenses_category_add', methods: ['GET'])]
    public function addCategory(Request $request): Response
    {
        return $this->categoryForm($request, null);
    }

    #[Route('/expenses/expense_category_edit', name: 'expenses_category_edit', methods: ['GET'])]
    public function editCategory(Request $request): Response
    {
        $id = (int) $request->query->get('id', '0');
        $category = $id > 0 ? $this->expenses->findCategory($id) : null;

        if ($category === null) {
            return $this->redirect('/expenses/expense_category');
        }

        return $this->categoryForm($request, $category);
    }

    /** @param array<string,mixed>|null $category */
    private function categoryForm(Request $request, ?array $category): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'expenses.add')) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->payload->shell(
            $user,
            $this->translator->t($category === null ? 'add_expense_category' : 'edit_expense_category', $user->locale),
            'expenses',
            self::STRINGS
        );
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/expenses.js';

        $response = $this->render('expenses/category_form.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'mode' => $category === null ? 'add' : 'edit',
            'category' => $category,
            'usage' => $category === null ? 0 : $this->expenses->categoryUsage((int) $category['id']),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * The refund report the legacy app files under `/expenseorder/expense_report`.
     *
     * Despite the name it lists REFUNDS (orders with `status = 2`), one row per
     * return with the cashier's remark. The URL and the columns are kept exactly as
     * the shop knows them.
     */
    #[Route('/expenseorder/expense_report', name: 'expenseorder_expense_report', methods: ['GET'])]
    public function refundReport(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'expenses.view')) {
            return $this->forbidden();
        }

        $start = $this->day((string) $request->query->get('start_date', ''));
        $end = $this->day((string) $request->query->get('end_date', ''));
        $outlet = (string) $request->query->get('outlet', '-');
        $searched = $start !== null && $end !== null;

        // A branch operator may only report on their own outlet.
        $outletId = (int) $user->role === 1
            ? ($outlet === '-' || $outlet === '' ? 0 : (int) $outlet)
            : (int) $user->outlet;

        $report = $searched
            ? $this->returns->refundReport($start, $end, $outletId, (string) $this->setting->get('datetime_format', 'Y-m-d'))
            : ['rows' => [], 'total' => 0.0];

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('expenses', $user->locale), 'expenses', self::STRINGS);

        $response = $this->render('expenses/report.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $report['rows'],
            'total' => $report['total'],
            'currency' => $this->setting->currencySymbol(),
            'outlets_list' => $this->expenses->outlets(),
            'is_owner' => (int) $user->role === 1,
            'searched' => $searched,
            'start' => $start ?? '',
            'end' => $end ?? '',
            'outlet' => $outlet,
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* ---------------------------------------------------------------------- JSON */

    #[Route('/expenses/view_json', name: 'expenses_view_json', methods: ['GET'])]
    public function jsonView(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'expenses.view')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        return Json::ok($this->expenses->screen(
            (int) $user->role,
            (int) $user->outlet,
            trim((string) $request->query->get('expenses_numb', '')),
            (string) $request->query->get('search_category', ''),
            (string) $request->query->get('outlet', ''),
            $this->day((string) $request->query->get('start_date', '')) ?? '',
            $this->day((string) $request->query->get('end_date', '')) ?? '',
            (string) $this->setting->get('datetime_format', 'Y-m-d')
        ));
    }

    /**
     * F5.6 — the legacy `searchExpenses` screen. It reads the same filters as
     * the list (number, category, outlet, date range) and pins a cashier to
     * their own outlet; the rows, the figures and the cards come from one
     * `screen()` call so they cannot disagree.
     */
    #[Route('/api/expenses/search', name: 'api_expenses_search', methods: ['GET'])]
    public function jsonSearch(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'expenses.view')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        return Json::ok($this->expenses->screen(
            (int) $user->role,
            (int) $user->outlet,
            trim((string) $request->query->get('expenses_numb', '')),
            (string) $request->query->get('search_category', ''),
            (string) $request->query->get('outlet', ''),
            $this->day((string) $request->query->get('start_date', '')) ?? '',
            $this->day((string) $request->query->get('end_date', '')) ?? '',
            (string) $this->setting->get('datetime_format', 'Y-m-d')
        ));
    }

    /**
     * F5.6 — one workbook for both legacy exports (`exportExpenses` and
     * `exportSearchExpenses`): the filters decide the rows, so the sheet is
     * whatever the screen shows. An empty range exports the column titles only.
     */
    #[Route('/api/expenses/export', name: 'api_expenses_export', methods: ['GET'])]
    public function export(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'expenses.view')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $from = $this->day((string) $request->query->get('start_date', '')) ?? '';
        $to = $this->day((string) $request->query->get('end_date', '')) ?? '';

        $report = $this->expenses->screen(
            (int) $user->role,
            (int) $user->outlet,
            trim((string) $request->query->get('expenses_numb', '')),
            (string) $request->query->get('search_category', ''),
            (string) $request->query->get('outlet', ''),
            $from,
            $to,
            (string) $this->setting->get('datetime_format', 'Y-m-d')
        );

        $t = fn (string $key): string => $this->translator->t($key, $user->locale);
        $total = 0.0;
        $rows = [];

        foreach ($report['rows'] as $row) {
            $amount = (float) $row['amount'];
            $total += $amount;
            $rows[] = [
                (string) $row['number'],
                (string) $row['category'],
                (string) $row['outlet'],
                (string) $row['date'],
                (string) $row['reason'],
                $amount,
            ];
        }

        $options = [
            'title' => trim((string) ($this->setting->row()['site_name'] ?? '')),
            'sheet' => $t('expenses_report'),
            'subtitle' => $t('export') . ' ' . date('Y-m-d H:i')
                . ($from !== '' && $to !== '' ? ' · ' . $from . ' → ' . $to : ''),
            'money' => [5],
            'widths' => [24, 24, 22, 16, 38, 14],
        ];

        if ($rows !== []) {
            $options['total'] = [$t('total'), null, null, null, null, round($total, 2)];
        }

        $period = $from !== '' && $to !== '' ? $from . '_' . $to : date('Y-m-d');

        return $this->excel->download(
            'expenses-report-' . $period . '.xlsx',
            [$t('expenses_number'), $t('expenses_category'), $t('outlet'), $t('date'),
                $t('reason'), $t('amount')],
            $rows,
            $options
        );
    }

    #[Route('/api/expenses', name: 'api_expenses_create', methods: ['POST'])]
    public function jsonCreate(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'expenses.add')) {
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

        $outletId = (int) $input['outlet'];
        $outlet = $this->outlet($outletId);

        $id = $this->expenses->insert([
            'expenses_number' => trim((string) $input['number']) !== ''
                ? trim((string) $input['number'])
                : $this->expenses->nextNumber(),
            'expense_category' => (int) $input['category'],
            'outlet_id' => $outletId,
            'outlet_name' => (string) ($outlet['name'] ?? ''),
            'date' => $this->day((string) $input['date']) ?? date('Y-m-d'),
            'amount' => round((float) $input['amount'], 2),
            'reason' => trim((string) ($input['reason'] ?? '')),
            'file_name' => '',
            'created_user_id' => $user->id,
            'created_datetime' => date('Y-m-d H:i:s'),
            'updated_user_id' => '0',
            'updated_datetime' => '0000-00-00 00:00:00',
            'status' => '1',
        ]);

        return Json::ok(
            ['id' => $id, 'expense' => $this->expenses->find($id)],
            'Successfully Added New Expenses!',
            [],
            '/expenses/view',
            Json::CREATED
        );
    }

    #[Route('/api/expenses/{id}', name: 'api_expenses_update', methods: ['POST', 'PUT'], requirements: ['id' => '\d+'])]
    public function jsonUpdate(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'expenses.edit')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        if ($this->expenses->find($id) === null) {
            return Json::fail('That expense no longer exists.', [], Json::NOT_FOUND);
        }

        $input = $this->body($request);
        $error = $this->validate($input);

        if ($error !== null) {
            return $error;
        }

        $outletId = (int) $input['outlet'];
        $outlet = $this->outlet($outletId);

        $this->expenses->update($id, [
            'expenses_number' => trim((string) $input['number']),
            'expense_category' => (int) $input['category'],
            'outlet_id' => $outletId,
            'outlet_name' => (string) ($outlet['name'] ?? ''),
            'date' => $this->day((string) $input['date']) ?? date('Y-m-d'),
            'amount' => round((float) $input['amount'], 2),
            'reason' => trim((string) ($input['reason'] ?? '')),
            'updated_user_id' => $user->id,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ]);

        return Json::ok(
            ['id' => $id, 'expense' => $this->expenses->find($id)],
            'Successfully Updated Expenses!',
            [],
            '/expenses/view'
        );
    }

    #[Route('/api/expenses/{id}', name: 'api_expenses_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function jsonDelete(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'expenses.delete')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $expense = $this->expenses->find($id);

        if ($expense === null) {
            return Json::fail('That expense no longer exists.', [], Json::NOT_FOUND);
        }

        $this->expenses->delete($id, $user->id);

        return Json::ok(
            ['id' => $id],
            'Successfully Deleted Expenses!',
            [],
            '/expenses/view'
        );
    }

    #[Route('/api/expense-categories', name: 'api_expense_categories_create', methods: ['POST'])]
    public function jsonCategoryCreate(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'expenses.add')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);
        $name = trim((string) ($input['name'] ?? ''));

        if ($name === '') {
            return Json::fail('Please enter the category name.', ['name' => 'Required'], Json::INVALID);
        }

        if ($this->expenses->categoryNameTaken($name)) {
            return Json::fail('That category already exists.', ['name' => 'Duplicate'], Json::CONFLICT);
        }

        $id = $this->expenses->insertCategory([
            'name' => $name,
            'kind' => (string) ($input['kind'] ?? '') === 'running' ? 'running' : 'overhead',
            'created_user_id' => $user->id,
            'created_datetime' => date('Y-m-d H:i:s'),
            'updated_user_id' => '0',
            'updated_datetime' => '0000-00-00 00:00:00',
            'status' => '1',
        ]);

        return Json::ok(
            ['id' => $id, 'category' => $this->expenses->findCategory($id)],
            'Successfully Added Expense Category!',
            [],
            '/expenses/expense_category',
            Json::CREATED
        );
    }

    #[Route('/api/expense-categories/{id}', name: 'api_expense_categories_update', methods: ['POST', 'PUT'], requirements: ['id' => '\d+'])]
    public function jsonCategoryUpdate(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'expenses.add')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        if ($this->expenses->findCategory($id) === null) {
            return Json::fail('That category no longer exists.', [], Json::NOT_FOUND);
        }

        $input = $this->body($request);
        $name = trim((string) ($input['name'] ?? ''));

        if ($name === '') {
            return Json::fail('Please enter the category name.', ['name' => 'Required'], Json::INVALID);
        }

        if ($this->expenses->categoryNameTaken($name, $id)) {
            return Json::fail('Another category already has that name.', ['name' => 'Duplicate'], Json::CONFLICT);
        }

        $this->expenses->updateCategory($id, [
            'name' => $name,
            'kind' => (string) ($input['kind'] ?? '') === 'running' ? 'running' : 'overhead',
            'status' => (string) ($input['status'] ?? '1') === '0' ? '0' : '1',
            'updated_user_id' => $user->id,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ]);

        return Json::ok(
            ['id' => $id, 'category' => $this->expenses->findCategory($id)],
            'Successfully Updated Expense Category!',
            [],
            '/expenses/expense_category'
        );
    }

    /* ------------------------------------------------------------------ internals */

    /** @param array<string,mixed> $input */
    private function validate(array $input): ?Response
    {
        if (trim((string) ($input['number'] ?? '')) === '' && (int) ($input['category'] ?? 0) <= 0) {
            return Json::fail('Please select Expenses Category!', ['category' => 'Required'], Json::INVALID);
        }

        if ((int) ($input['category'] ?? 0) <= 0) {
            return Json::fail('Please select Expenses Category!', ['category' => 'Required'], Json::INVALID);
        }

        if ((int) ($input['outlet'] ?? 0) <= 0) {
            return Json::fail('Please Choose Expenses for Outlet!', ['outlet' => 'Required'], Json::INVALID);
        }

        if ($this->day((string) ($input['date'] ?? '')) === null) {
            return Json::fail('Please enter a valid Expenses Date!', ['date' => 'Required'], Json::INVALID);
        }

        $amount = trim((string) ($input['amount'] ?? ''));

        if ($amount === '' || !is_numeric($amount) || (float) $amount <= 0) {
            return Json::fail('Please enter Expenses Amount!', ['amount' => 'Required'], Json::INVALID);
        }

        return null;
    }

    /** @return array<string,mixed> */
    private function outlet(int $id): array
    {
        $row = $this->tenant->db()->fetchAssociative('SELECT id, name FROM outlets WHERE id = ? LIMIT 1', [$id]);

        return $row === false ? [] : $row;
    }

    private function day(string $value): ?string
    {
        if (trim($value) === '') {
            return null;
        }

        $stamp = strtotime($value);

        return $stamp === false ? null : date('Y-m-d', $stamp);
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

    private function forbidden(): Response
    {
        return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
    }
}
