<?php

declare(strict_types=1);

namespace App\Controller;

use App\Branch\ApiBranchSource;
use App\Branch\Branch;
use App\Branch\BranchLinkRepository;
use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Tenancy\PlanFeatures;
use App\Tenancy\TenantContext;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * B2 — Settings → Branches and the free supply links.
 *
 * Two relationships live on one screen because they share one registry table and
 * one operator question:
 *
 *   • **Branches** (plan feature `branches`): create a child tenant, watch it
 *     provision, test/rotate/pause the API link. The parent never provisions
 *     inline; it queues the existing worker.
 *   • **Supply links** (free, no feature gate): request a link with any business,
 *     the other accepts. Documents come later (B3/B4); this screen only manages the
 *     relationship.
 *
 * Access: `settings.branches` (role 1 bypasses). All writes are AJAX + JSON.
 */
final class BranchAdminController extends AbstractController
{
    private const STRINGS = [
        'branches', 'branch', 'branch_add', 'branch_key', 'branch_key_hint',
        'branch_owner', 'branch_owner_email', 'branch_owner_password',
        'branch_url', 'branch_url_hint', 'branch_created', 'branch_create_failed',
        'branch_not_on_plan', 'branch_test', 'branch_rotate', 'branch_pause',
        'branch_activate', 'branch_revoke', 'branch_test_ok', 'branch_test_failed',
        'last_check', 'never', 'manage', 'supply_links', 'supply_incoming',
        'supply_outgoing', 'supply_active', 'supply_request', 'supply_target',
        'supply_accept', 'supply_reject', 'supply_requested', 'supply_none',
        'supply_hint', 'name', 'email', 'password', 'url', 'status', 'action',
        'save', 'cancel', 'close', 'loading', 'no_match_found', 'unavailable',
        'branches_unreachable', 'updated', 'read_only_reason', 'branch_preparing',
        'pending', 'paused', 'revoked', 'rejected', 'active',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly BranchLinkRepository $links,
        private readonly ApiBranchSource $branchSource,
        private readonly PlanFeatures $features,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly TenantContext $tenant,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
    ) {
    }

    /* ------------------------------------------------------------------ screen */

    #[Route('/setting/branches', name: 'setting_branches', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'settings.branches')) {
            return $this->forbidden();
        }

        $canBranch = $this->features->has('branches');
        $token = $this->csrf->token($request);

        $data = $this->payload->shell($user, $this->translator->t('branches', $user->locale), 'branches', self::STRINGS);
        $data += [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/branches.js',
        ];

        $response = $this->render('setting/branches.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'can_branch' => $canBranch,
            'group_rows' => $canBranch ? $this->links->groupLinks() : [],
            'supply' => $this->links->supplyLinks(),
            'parent_business_type' => (string) $this->setting->get('business_type', 'general_merchant'),
            'parent_language' => (string) $this->setting->get('default_language', 'english'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* -------------------------------------------------------------------- JSON */

    #[Route('/api/branches', name: 'api_branches', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.branches')) {
            return Json::fail($this->translator->t('perm_denied', 'english'), [], Json::FORBIDDEN);
        }

        $canBranch = $this->features->has('branches');

        return Json::ok([
            'can_branch' => $canBranch,
            'group' => $canBranch ? $this->links->groupLinks() : [],
            'supply' => $this->links->supplyLinks(),
        ]);
    }

    #[Route('/api/branches', name: 'api_branches_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.branches')) {
            return Json::fail($this->translator->t('perm_denied', 'english'), [], Json::FORBIDDEN);
        }

        if (!$this->features->has('branches')) {
            return Json::fail($this->translator->t('branch_not_on_plan', $user->locale), [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail($this->translator->t('read_only_reason', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $input['business_type'] = (string) $this->setting->get('business_type', 'general_merchant');
        $input['language'] = (string) $this->setting->get('default_language', 'english');

        try {
            $created = $this->links->createBranch($input, (int) $user->id);
        } catch (\InvalidArgumentException $e) {
            return Json::fail($e->getMessage(), [], Json::INVALID);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('branch_create_failed', $user->locale), [], Json::SERVER_ERROR);
        }

        return Json::ok($created, $this->translator->t('branch_created', $user->locale), [], null, Json::CREATED);
    }

    #[Route('/api/branches/{id}/actions', name: 'api_branches_action', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function action(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.branches')) {
            return Json::fail($this->translator->t('perm_denied', 'english'), [], Json::FORBIDDEN);
        }

        if (!$this->features->has('branches')) {
            return Json::fail($this->translator->t('branch_not_on_plan', $user->locale), [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail($this->translator->t('read_only_reason', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);
        $action = (string) ($input['action'] ?? '');

        if ($action === 'test') {
            $link = $this->links->ownedGroupLink($id);

            if ($link === null) {
                return Json::fail($this->translator->t('branch_test_failed', $user->locale), [], Json::NOT_FOUND);
            }

            $branch = new Branch(
                (string) $link['tenant_key'],
                (string) $link['name'],
                $link['api_base_url'] !== null ? (string) $link['api_base_url'] : null,
                $this->links->tokenFor($link)
            );

            $ping = $this->branchSource->ping($branch);
            $this->links->recordTest($id, (bool) $ping['ok'], $ping['ok'] ? null : (string) ($ping['reason'] ?? ''));

            return Json::ok($ping, $this->translator->t($ping['ok'] ? 'branch_test_ok' : 'branch_test_failed', $user->locale));
        }

        try {
            $result = $this->links->groupAction($id, $action);
        } catch (\InvalidArgumentException $e) {
            return Json::fail($e->getMessage(), [], Json::INVALID);
        }

        return Json::ok($result, $this->translator->t('updated', $user->locale));
    }

    #[Route('/api/supply-links', name: 'api_supply_links_request', methods: ['POST'])]
    public function requestSupply(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.branches')) {
            return Json::fail($this->translator->t('perm_denied', 'english'), [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail($this->translator->t('read_only_reason', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        try {
            $result = $this->links->requestSupply((string) ($input['target'] ?? ''));
        } catch (\InvalidArgumentException $e) {
            return Json::fail($e->getMessage(), [], Json::INVALID);
        }

        return Json::ok($result, $this->translator->t('supply_requested', $user->locale), [], null, Json::CREATED);
    }

    #[Route('/api/supply-links/{id}/actions', name: 'api_supply_links_action', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function supplyAction(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.branches')) {
            return Json::fail($this->translator->t('perm_denied', 'english'), [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail($this->translator->t('read_only_reason', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        try {
            $result = $this->links->supplyAction($id, (string) ($input['action'] ?? ''), (int) $user->id);
        } catch (\InvalidArgumentException $e) {
            return Json::fail($e->getMessage(), [], Json::INVALID);
        }

        return Json::ok($result, $this->translator->t('updated', $user->locale));
    }

    /* ------------------------------------------------------------------ internals */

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
}
