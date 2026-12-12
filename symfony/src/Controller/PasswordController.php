<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\UserRepository;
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
 * F1.6 — change password.
 *
 * Port of `Setting::changePassword()` / `Setting::updatePassword()`. Same URL,
 * same three fields, same `md5()` hash, same "New Password & Confirm Password
 * must be the same!" refusal.
 *
 * The legacy had **no authorisation at all**: any signed-in user could post
 * `?id=<anybody>` and set that person's password, and it never asked for the
 * current one. Two rules are enforced here instead, and recorded on the feature
 * page:
 *
 *   1. your OWN password needs the current one typed correctly;
 *   2. somebody ELSE's needs `settings.users` plus the same reach as the Users
 *      screen (role 1 anywhere, role 2 inside its own outlet and never a Super
 *      Admin, role 3 only itself).
 *
 * `/setting/change_password` (the top bar's link) is served here too, defaulting
 * to the signed-in operator; `/setting/changepassword?id=` is the legacy URL the
 * Users screen links to.
 */
final class PasswordController extends AbstractController
{
    private const STRINGS = [
        'change_password', 'new_password', 'confirm_password', 'current_password',
        'update', 'back', 'full_name', 'email', 'please_wait', 'err_forbidden',
        'err_session', 'pw_enter_new', 'pw_enter_confirm', 'pw_mismatch',
        'pw_wrong_current', 'pw_enter_current', 'pw_updated', 'pw_update_failed',
        'pw_who',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly UserRepository $users,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
    ) {
    }

    /* ------------------------------------------------------------------ screen */

    #[Route('/setting/changepassword', name: 'setting_changepassword', methods: ['GET'])]
    #[Route('/setting/change_password', name: 'setting_change_password', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $id = (int) $request->query->get('id', 0);

        // No id: the top bar's link, meaning "my own password".
        if ($id <= 0) {
            $id = $user->id;
        }

        $target = $this->users->find($id);

        if ($target === null) {
            return $this->redirect('/setting/users');
        }

        if (!$this->canChange($user, $target)) {
            return $this->forbidden();
        }

        $isSelf = (int) $target['id'] === $user->id;
        $token = $this->csrf->token($request);

        $data = $this->payload->shell($user, 'change_password', 'users', self::STRINGS);
        $data['title'] = $this->translator->t('change_password', $user->locale);

        $app = $data + [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/change-password.js',
        ];

        $response = $this->render('setting/change_password.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'target' => $target,
            'is_self' => $isSelf,
            // Only your own password needs the current one; an admin resetting a
            // cashier's password cannot know theirs.
            'needs_current' => $isSelf,
            'back_url' => $isSelf ? '/dashboard' : '/setting/users',
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* -------------------------------------------------------------------- write */

    #[Route('/api/password', name: 'api_password_update', methods: ['POST'])]
    public function update(Request $request): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        $this->csrf->assert($request);

        $locale = $user->locale;
        $input = $this->body($request);

        $id = (int) ($input['id'] ?? 0);

        if ($id <= 0) {
            $id = $user->id;
        }

        $target = $this->users->find($id);

        if ($target === null) {
            return Json::fail($this->translator->t('err_notfound', $locale), [], Json::NOT_FOUND);
        }

        if (!$this->canChange($user, $target)) {
            return Json::fail($this->translator->t('err_forbidden', $locale), [], Json::FORBIDDEN);
        }

        $isSelf = (int) $target['id'] === $user->id;
        $password = (string) ($input['pass'] ?? '');
        $confirm = (string) ($input['conpass'] ?? '');
        $current = (string) ($input['current'] ?? '');

        // The legacy order, with the current-password check in front of it on
        // your own account.
        if ($isSelf && $current === '') {
            return Json::fail($this->translator->t('pw_enter_current', $locale), [], Json::BAD_REQUEST);
        }

        if ($isSelf && !$this->currentIsRight($id, $current)) {
            return Json::fail($this->translator->t('pw_wrong_current', $locale), [], Json::BAD_REQUEST);
        }

        if ($password === '') {
            return Json::fail($this->translator->t('pw_enter_new', $locale), [], Json::BAD_REQUEST);
        }

        if ($confirm === '') {
            return Json::fail($this->translator->t('pw_enter_confirm', $locale), [], Json::BAD_REQUEST);
        }

        if ($password !== $confirm) {
            return Json::fail($this->translator->t('pw_mismatch', $locale), [], Json::BAD_REQUEST);
        }

        try {
            // The hash scheme is the legacy one on purpose: 200+ installs hold
            // md5 hashes and the login checks md5. Do not "upgrade" it here.
            $this->users->update($id, [
                'password' => md5($password),
                'updated_user_id' => $user->id,
                'updated_datetime' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('pw_update_failed', $locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            null,
            str_replace(':name', (string) $target['fullname'], $this->translator->t('pw_updated', $locale)),
            [],
            $isSelf ? '/dashboard' : '/setting/users'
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

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }

    /**
     * Your own password: always. Someone else's: the Users screen's reach.
     *
     * @param array<string,mixed> $target
     */
    private function canChange(SessionUser $operator, array $target): bool
    {
        if ((int) $target['id'] === $operator->id) {
            return true;
        }

        if (!$this->permissions->can($operator, 'settings.users')) {
            return false;
        }

        if ($operator->role === 1) {
            return true;
        }

        // Same rule as F1.2: a Super Admin account is only reachable by a Super
        // Admin, and role 2 stays inside its own outlet.
        if ((int) $target['role_id'] === 1) {
            return false;
        }

        if ($operator->role === 2) {
            return (int) $target['outlet_id'] === $operator->outlet;
        }

        return false;
    }

    private function currentIsRight(int $userId, string $current): bool
    {
        if ($current === '') {
            return false;
        }

        $stored = $this->users->passwordHash($userId);

        return $stored !== null && hash_equals($stored, md5($current));
    }
}
