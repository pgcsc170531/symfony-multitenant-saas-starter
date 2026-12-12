<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\SettingRepository;
use App\Repository\UserRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Tenancy\PlanLimits;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F1.2 — users and staff.
 *
 * Port of `Setting::users/adduser/edituser/insertUser/updateUser/deleteUser`.
 * Same fields, same required sentences, same list scoping, same password scheme
 * (`md5`, unchanged).
 *
 * Two deliberate hardenings, both server-side and both recorded in the feature
 * page:
 *   1. an operator below Super Admin cannot assign role 1, nor open/edit a
 *      Super Admin account (the legacy UI offered the role and the URL worked);
 *   2. only a Super Admin may delete an account, matching the only button the
 *      legacy ever showed (role 1 on the edit screen).
 */
final class UserController extends AbstractController
{
    private const STRINGS = [
        'users', 'add_new_user', 'full_name', 'email', 'password', 'confirm_password',
        'role', 'outlets', 'status', 'action', 'edit', 'delete', 'active', 'inactive',
        'change_password', 'edit_user', 'delete_user', 'add', 'update', 'back',
        'please_wait', 'showing', 'entries', 'previous', 'next', 'page', 'of',
        'no_match_found', 'choose_role', 'choose_outlet', 'role_unknown',
        'user_add_failed', 'user_added', 'user_choose_outlet', 'user_choose_role',
        'user_delete_failed', 'user_deleted', 'user_email_taken',
        'user_email_taken_update', 'user_enter_confirm', 'user_enter_email',
        'user_enter_fullname', 'user_enter_password', 'user_invalid_email',
        'user_password_mismatch', 'user_role_forbidden', 'user_role_restricted',
        'user_update_failed', 'user_updated',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly UserRepository $users,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly PlanLimits $limits,
    ) {
    }

    /* ------------------------------------------------------------------ screens */

    #[Route('/setting/users', name: 'setting_users', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'settings.users')) {
            return $this->forbidden();
        }

        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $rows = $this->users->page($user, $perPage, ($page - 1) * $perPage);
        $total = $this->users->count($user);

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, 'users', 'users', self::STRINGS);
        $app = $data + [
            'csrf' => $token,
        ];

        $response = $this->render('setting/users.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $rows,
            'page' => $page,
            'page_count' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
            'per_page' => $perPage,
            // Add is offered to roles 1 and 2, as the legacy header did.
            'can_add' => $user->role < 3,
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/setting/adduser', name: 'setting_adduser', methods: ['GET'])]
    public function add(Request $request): Response
    {
        return $this->form($request, null);
    }

    #[Route('/setting/edituser', name: 'setting_edituser', methods: ['GET'])]
    public function edit(Request $request): Response
    {
        $target = $this->users->find((int) $request->query->get('id', 0));

        if ($target === null) {
            return $this->redirect('/setting/users');
        }

        return $this->form($request, $target);
    }

    /* -------------------------------------------------------------------- writes */

    #[Route('/api/users', name: 'api_users_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.users')) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $check = $this->limits->checkCurrent('users');

        if (!$check['allowed']) {
            return Json::fail($this->limits->message($check), [], Json::INVALID);
        }

        $input = $this->body($request);
        $locale = $user->locale;

        $fullname = trim(strip_tags((string) ($input['fullname'] ?? '')));
        $email = trim(strip_tags((string) ($input['email'] ?? '')));
        $password = strip_tags((string) ($input['password'] ?? ''));
        $confirm = strip_tags((string) ($input['conpassword'] ?? ''));
        $role = (int) ($input['role'] ?? 0);
        $outlet = (int) ($input['outlet'] ?? 0);

        $error = $this->validateBasics($fullname, $email, $role, $locale);

        if ($error === null && $password === '') {
            $error = $this->translator->t('user_enter_password', $locale);
        }

        if ($error === null && $confirm === '') {
            $error = $this->translator->t('user_enter_confirm', $locale);
        }

        if ($error === null && $password !== $confirm) {
            $error = $this->translator->t('user_password_mismatch', $locale);
        }

        if ($error === null && !$this->canAssignRole($user, $role)) {
            $error = $this->translator->t('user_role_restricted', $locale);
        }

        if ($error === null && !$this->users->roleExists($role)) {
            $error = $this->translator->t('user_choose_role', $locale);
        }

        if ($error === null && $role !== 1 && $outlet <= 0) {
            $error = $this->translator->t('user_choose_outlet', $locale);
        }

        if ($error === null && $this->users->emailTaken($email)) {
            $error = str_replace(':email', $email, $this->translator->t('user_email_taken', $locale));
        }

        if ($error !== null) {
            return Json::fail($error, [], Json::BAD_REQUEST);
        }

        try {
            $this->users->create([
                'fullname' => $fullname,
                'email' => $email,
                'password' => md5($password),
                'role_id' => $role,
                // A Super Admin has no outlet; the legacy form hid the field.
                'outlet_id' => $role === 1 ? 0 : $outlet,
                'created_user_id' => $user->id,
                'created_datetime' => date('Y-m-d H:i:s'),
                'updated_user_id' => 0,
                'updated_datetime' => '0000-00-00 00:00:00',
                'status' => '1',
            ]);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('user_add_failed', $locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            null,
            str_replace(':email', $email, $this->translator->t('user_added', $locale)),
            [],
            '/setting/users'
        );
    }

    #[Route('/api/users/{id}', name: 'api_users_update', methods: ['PUT', 'POST'], requirements: ['id' => '\d+'])]
    public function update(Request $request, int $id): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.users')) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $target = $this->users->find($id);

        if ($target === null) {
            return Json::fail($this->translator->t('err_notfound', $user->locale), [], Json::NOT_FOUND);
        }

        if (!$this->canManage($user, $target)) {
            return Json::fail($this->translator->t('user_role_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $input = $this->body($request);
        $locale = $user->locale;

        $fullname = trim(strip_tags((string) ($input['fullname'] ?? '')));
        $email = trim(strip_tags((string) ($input['email'] ?? '')));
        $role = (int) ($input['role'] ?? 0);
        $outlet = (int) ($input['outlet'] ?? 0);

        $error = $this->validateBasics($fullname, $email, $role, $locale);

        if ($error === null && !$this->canAssignRole($user, $role)) {
            $error = $this->translator->t('user_role_restricted', $locale);
        }

        if ($error === null && !$this->users->roleExists($role)) {
            $error = $this->translator->t('user_choose_role', $locale);
        }

        if ($error === null && $role !== 1 && $outlet <= 0) {
            $error = $this->translator->t('user_choose_outlet', $locale);
        }

        if ($error === null && $this->users->emailTaken($email, $id)) {
            $error = $this->translator->t('user_email_taken_update', $locale);
        }

        if ($error !== null) {
            return Json::fail($error, [], Json::BAD_REQUEST);
        }

        // The status field is only rendered for a role 1/2 operator; if it is
        // absent, keep the stored value instead of writing an empty string.
        $status = $user->role <= 2
            ? ((int) ($input['status'] ?? 0) === 1 ? 1 : 0)
            : (int) $target['status'];

        try {
            $this->users->update($id, [
                'fullname' => $fullname,
                'email' => $email,
                'role_id' => $role,
                'outlet_id' => $role === 1 ? 0 : $outlet,
                'updated_user_id' => $user->id,
                'updated_datetime' => date('Y-m-d H:i:s'),
                'status' => $status,
            ]);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('user_update_failed', $locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            null,
            $this->translator->t('user_updated', $locale),
            [],
            '/setting/users'
        );
    }

    #[Route('/api/users/{id}', name: 'api_users_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, int $id): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        // The legacy showed Delete only to role 1; enforce that on the server too.
        if ($user->role !== 1) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $target = $this->users->find($id);

        if ($target === null) {
            return Json::fail($this->translator->t('err_notfound', $user->locale), [], Json::NOT_FOUND);
        }

        try {
            $this->users->delete($id);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('user_delete_failed', $user->locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            null,
            str_replace(':name', (string) $target['fullname'], $this->translator->t('user_deleted', $user->locale)),
            [],
            '/setting/users'
        );
    }

    /* ------------------------------------------------------------------- helpers */

    /** @param array<string,mixed>|null $target */
    private function form(Request $request, ?array $target): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'settings.users')) {
            return $this->forbidden();
        }

        if ($target !== null && !$this->canManage($user, $target)) {
            return $this->forbidden();
        }

        $mode = $target === null ? 'add' : 'edit';
        $token = $this->csrf->token($request);

        // A role below Super Admin never sees (or may assign) role 1.
        $roles = $this->users->roles();

        if ($user->role !== 1) {
            $roles = array_values(array_filter(
                $roles,
                static fn (array $role): bool => (int) $role['id'] !== 1
            ));
        }

        $data = $this->payload->shell($user, 'users', 'users', self::STRINGS);
        $data['title'] = $this->translator->t($mode === 'add' ? 'add_new_user' : 'edit_user', $user->locale);

        $app = $data + [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/users.js',
        ];

        $response = $this->render('setting/user_form.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'target' => $target,
            'mode' => $mode,
            'roles' => $roles,
            'outlets' => $this->users->outletsFor($user),
            // Status is editable only for a role 1/2 operator (legacy rule).
            'show_status' => $user->role <= 2,
            'can_delete' => $target !== null && $user->role === 1,
        ]);

        return $this->csrf->attach($response, $token);
    }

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

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }

    /** The three shared checks, in the legacy order: name, email, role. */
    private function validateBasics(string $fullname, string $email, int $role, string $locale): ?string
    {
        if ($fullname === '') {
            return $this->translator->t('user_enter_fullname', $locale);
        }

        if ($email === '') {
            return $this->translator->t('user_enter_email', $locale);
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return $this->translator->t('user_invalid_email', $locale);
        }

        if ($role <= 0) {
            return $this->translator->t('user_choose_role', $locale);
        }

        return null;
    }

    /** Only a Super Admin may hand out (or keep) role 1. */
    private function canAssignRole(SessionUser $operator, int $role): bool
    {
        return $operator->role === 1 || $role !== 1;
    }

    /**
     * May this operator see/change this account?
     *
     * role 1: everyone. role 2: their outlet's users, and never a Super Admin.
     * role 3: themselves only. Anything else: no.
     *
     * @param array<string,mixed> $target
     */
    private function canManage(SessionUser $operator, array $target): bool
    {
        if ($operator->role === 1) {
            return true;
        }

        if ((int) $target['role_id'] === 1) {
            return false;
        }

        if ($operator->role === 2) {
            return (int) $target['outlet_id'] === $operator->outlet;
        }

        if ($operator->role === 3) {
            return (int) $target['id'] === $operator->id;
        }

        return false;
    }
}