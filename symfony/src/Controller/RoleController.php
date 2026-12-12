<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\RoleRepository;
use App\Security\Ci3SessionBridge;
use App\Security\PermissionCatalogue;
use App\Security\SessionUser;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F1.3 — roles and permissions.
 *
 * Port of `Setting::roles()`, `Setting::save_role()` and
 * `Setting::delete_role()`. Same matrix, same `roles` + `role_permissions`
 * tables, same keys, same "system roles cannot be deleted" rule.
 *
 * Super Admin only, exactly as the legacy: it redirected everyone below role 1
 * to the dashboard even when the permission table granted them `settings.roles`.
 *
 * One deliberate hardening (recorded on the feature page): a role that still
 * has users on it can no longer be deleted. The legacy deleted it and left those
 * accounts pointing at a role that no longer existed, which silently unlocked
 * them — `Permissions` treats an unmapped role as permissive.
 */
final class RoleController extends AbstractController
{
    private const STRINGS = [
        'roles', 'add_role', 'edit_role', 'delete_role', 'name', 'description',
        'permissions', 'permission_matrix', 'permission_matrix_hint', 'perm_view',
        'perm_add', 'perm_edit', 'perm_delete', 'perm_special', 'users_using_role',
        'action', 'save', 'cancel', 'please_wait', 'no_match_found', 'close',
        'role_enter_name', 'role_saved', 'role_deleted', 'role_in_use',
        'role_not_found', 'role_save_failed', 'role_delete_failed',
        'role_system_locked', 'err_forbidden', 'err_session',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly RoleRepository $roles,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
    ) {
    }

    /* ------------------------------------------------------------------ screen */

    #[Route('/setting/roles', name: 'setting_roles', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if ($user->role !== 1) {
            return $this->redirect('/dashboard');
        }

        $token = $this->csrf->token($request);
        $locale = $user->locale;

        $roles = $this->roles->all();
        $matrix = array_map(
            fn (array $row): array => $this->translateRow($row, $locale),
            PermissionCatalogue::matrix()
        );

        $data = $this->payload->shell($user, 'roles', 'roles', self::STRINGS);
        $app = $data + [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/roles.js',
        ];

        $response = $this->render('setting/roles.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'roles' => $roles,
            'matrix' => $matrix,
            'column_labels' => [
                'view' => $this->translator->t('perm_view', $locale),
                'add' => $this->translator->t('perm_add', $locale),
                'edit' => $this->translator->t('perm_edit', $locale),
                'delete' => $this->translator->t('perm_delete', $locale),
                'special' => $this->translator->t('perm_special', $locale),
            ],
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* ------------------------------------------------------------------ writes */

    #[Route('/api/roles', name: 'api_roles_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->session->user($request);
        $refusal = $this->refuseUnlessSuperAdmin($user);

        if ($refusal !== null) {
            return $refusal;
        }

        $this->csrf->assert($request);

        $input = $this->body($request);
        $locale = $user->locale;

        $name = trim(strip_tags((string) ($input['name'] ?? '')));
        $description = trim(strip_tags((string) ($input['description'] ?? '')));

        if ($name === '') {
            return Json::fail($this->translator->t('role_enter_name', $locale), [], Json::BAD_REQUEST);
        }

        $permissions = $this->checkedPermissions($input['permissions'] ?? []);

        try {
            $id = $this->roles->create($name, $description, $user->id);
            $this->roles->savePermissions($id, $permissions);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('role_save_failed', $locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            ['id' => $id],
            str_replace(':name', $name, $this->translator->t('role_saved', $locale)),
            [],
            '/setting/roles'
        );
    }

    #[Route('/api/roles/{id}', name: 'api_roles_update', methods: ['PUT', 'POST'], requirements: ['id' => '\d+'])]
    public function update(Request $request, int $id): JsonResponse
    {
        $user = $this->session->user($request);
        $refusal = $this->refuseUnlessSuperAdmin($user);

        if ($refusal !== null) {
            return $refusal;
        }

        $this->csrf->assert($request);

        $locale = $user->locale;
        $target = $this->roles->find($id);

        if ($target === null) {
            return Json::fail($this->translator->t('role_not_found', $locale), [], Json::NOT_FOUND);
        }

        $input = $this->body($request);

        $name = trim(strip_tags((string) ($input['name'] ?? '')));
        $description = trim(strip_tags((string) ($input['description'] ?? '')));

        if ($name === '') {
            return Json::fail($this->translator->t('role_enter_name', $locale), [], Json::BAD_REQUEST);
        }

        $permissions = $this->checkedPermissions($input['permissions'] ?? []);

        try {
            $this->roles->update($id, $name, $description);
            $this->roles->savePermissions($id, $permissions);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('role_save_failed', $locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            ['id' => $id],
            str_replace(':name', $name, $this->translator->t('role_saved', $locale)),
            [],
            '/setting/roles'
        );
    }

    #[Route('/api/roles/{id}', name: 'api_roles_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, int $id): JsonResponse
    {
        $user = $this->session->user($request);
        $refusal = $this->refuseUnlessSuperAdmin($user);

        if ($refusal !== null) {
            return $refusal;
        }

        $this->csrf->assert($request);

        $locale = $user->locale;
        $target = $this->roles->find($id);

        if ($target === null) {
            return Json::fail($this->translator->t('role_not_found', $locale), [], Json::NOT_FOUND);
        }

        // Built-in roles are referenced by the code itself (role 1 bypasses every
        // check, role 2/3 drive the list scoping), so they stay.
        if ($target['is_system'] === 1) {
            return Json::fail($this->translator->t('role_system_locked', $locale), [], Json::BAD_REQUEST);
        }

        $users = $this->roles->usersUsing($id);

        if ($users > 0) {
            return Json::fail(
                str_replace(':count', (string) $users, $this->translator->t('role_in_use', $locale)),
                [],
                Json::CONFLICT
            );
        }

        try {
            $this->roles->delete($id);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('role_delete_failed', $locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            ['id' => $id],
            str_replace(':name', $target['name'], $this->translator->t('role_deleted', $locale)),
            [],
            '/setting/roles'
        );
    }

    /* ----------------------------------------------------------------- helpers */

    private function requireUser(Request $request): SessionUser|Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        return $this->locale->apply($user, $request);
    }

    /** Every write on this screen is a Super Admin action, as in the legacy. */
    private function refuseUnlessSuperAdmin(?SessionUser $user): ?JsonResponse
    {
        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if ($user->role !== 1) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        return null;
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }

    /**
     * The ticked boxes, folded to canonical keys and limited to the catalogue —
     * a hand-written POST cannot grant a key the matrix does not draw.
     *
     * @param  mixed $raw
     * @return array<int,string>
     */
    private function checkedPermissions(mixed $raw): array
    {
        if (!\is_array($raw)) {
            return [];
        }

        $clean = [];

        foreach ($raw as $permission) {
            if (\is_array($permission)) {
                continue;
            }

            $permission = trim(strip_tags((string) $permission));

            if ($permission !== '') {
                $clean[] = $permission;
            }
        }

        return PermissionCatalogue::split($clean)['known'];
    }

    /**
     * Resolve the translation keys the catalogue carries, so the matrix reads in
     * the operator's language like every other label on the screen.
     *
     * @param  array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function translateRow(array $row, string $locale): array
    {
        $row['label'] = $this->translator->t((string) $row['label'], $locale);

        foreach (['view', 'add', 'edit', 'delete', 'special'] as $column) {
            $row[$column] = array_map(
                fn (array $action): array => [
                    'key' => $action['key'],
                    'label' => $this->translator->t((string) $action['label'], $locale),
                ],
                $row[$column]
            );
        }

        return $row;
    }
}
