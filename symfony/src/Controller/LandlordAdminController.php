<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domains\DomainErrorText;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\LandlordAuditRepository;
use App\Repository\LandlordPlanRepository;
use App\Repository\LandlordProvisioningRepository;
use App\Repository\LandlordSubscriptionRepository;
use App\Repository\LandlordTenantRepository;
use App\Repository\TenantGroupRepository;
use App\Security\ConsolePermissions;
use App\Security\LandlordSession;
use App\Tenancy\CompanyGroup;
use App\Tenancy\GroupRefusedException;
use App\Tenancy\LandlordGate;
use App\Tenancy\TenantHealth;
use App\Tenancy\TenantProvisioner;
use App\Ui\LandlordConsole;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F7.2 — Landlord console: the businesses, the plan catalogue and the audit
 * trail.
 *
 * Port of `application/controllers/landlord/Tenants.php`, `Plans.php` and
 * `Audit.php`. Same URLs, same words on the refusals, same rows.
 *
 * The console never opens a business database to manage it: registering,
 * suspending and closing are registry rows that the tenant gate reads on the
 * business's next request. The one exception is the read-only health probe.
 *
 * Invoices, claims, billing and the provisioning queue are the rest of F7.2 and
 * stay CI3-owned until they land; their rail entries are still muted.
 */
final class LandlordAdminController extends AbstractController
{
    /** Audit rows per page. */
    private const AUDIT_PAGE_SIZE = 50;

    /** Strings these screens print (the chrome comes from LandlordConsole). */
    private const STRINGS = [
        'landlord_tenants_lead', 'landlord_search_businesses', 'landlord_business', 'landlord_key',
        'landlord_plan', 'landlord_period_end', 'landlord_unpaid', 'landlord_status', 'landlord_manage',
        'landlord_no_businesses', 'landlord_register', 'landlord_register_lead', 'landlord_name',
        'landlord_address_key', 'landlord_address_key_hint', 'landlord_contact_name',
        'landlord_contact_email', 'landlord_contact_phone', 'landlord_notes', 'landlord_all_statuses',
        'landlord_filter', 'landlord_database', 'landlord_created', 'landlord_provisioning',
        'landlord_job_queue', 'landlord_story', 'landlord_no_story', 'landlord_health', 'landlord_health_check',
        'landlord_health_products', 'landlord_health_customers', 'landlord_health_orders', 'landlord_health_last_sale',
        'landlord_domains', 'landlord_domain_add', 'landlord_domain_hint', 'landlord_no_domains',
        'landlord_agreements', 'landlord_no_agreements', 'landlord_contact', 'landlord_save',
        'landlord_sell_period', 'landlord_sell_period_cta', 'landlord_cycle',
        'landlord_tab_contact', 'landlord_tab_billing', 'landlord_tab_activity', 'landlord_contact_hint',
        'landlord_tab_register', 'landlord_trial', 'landlord_trial_hint', 'landlord_tab_businesses',
        'landlord_domains_hint', 'landlord_domain_primary', 'landlord_agreements_hint',
        'landlord_msg_agency_no_domain',
        // 08 §6 (D2) — the certificate of a custom domain.
        'landlord_domain_ssl_none', 'landlord_domain_ssl_pending',
        'landlord_domain_ssl_issued', 'landlord_domain_ssl_failed',
        'landlord_domain_ssl_retry', 'landlord_msg_ssl_retry',
        // 08 §7 (D3) — the operator's star on a business's domain.
        'landlord_domain_make_primary', 'landlord_msg_domain_primary', 'landlord_msg_domain_unknown',
        'domain_msg_points_to', 'domain_msg_other_ip', 'domain_msg_not_found_dns',
        'landlord_sell_period_hint',
        'landlord_suspend', 'landlord_resume', 'landlord_close', 'landlord_close_confirm',
        'landlord_close_hint', 'landlord_audit_tab', 'landlord_plans_lead', 'landlord_code',
        'landlord_price_monthly', 'landlord_price_yearly', 'landlord_max_users', 'landlord_max_outlets',
        'landlord_max_products', 'landlord_features', 'landlord_active', 'landlord_inactive',
        'landlord_new_plan', 'landlord_edit', 'landlord_businesses_on_plan', 'landlord_audit_lead',
        'landlord_action', 'landlord_operator', 'landlord_when', 'landlord_detail', 'landlord_device',
        'landlord_no_audit', 'landlord_previous', 'landlord_next', 'landlord_page_x_of_y',
        'landlord_msg_bad_key', 'landlord_msg_name_required', 'landlord_msg_bad_email',
        'landlord_msg_key_taken', 'landlord_msg_registered', 'landlord_msg_not_found',
        'landlord_msg_saved', 'landlord_msg_closed_no_suspend', 'landlord_msg_suspended',
        'landlord_msg_not_suspended', 'landlord_msg_resumed', 'landlord_msg_already_closed',
        'landlord_msg_close_confirm', 'landlord_msg_closed', 'landlord_msg_bad_host',
        'landlord_msg_host_taken', 'landlord_msg_host_added', 'landlord_msg_plan_code',
        'landlord_msg_plan_name', 'landlord_msg_plan_price', 'landlord_msg_plan_code_taken',
        'landlord_msg_plan_missing', 'landlord_msg_plan_saved', 'landlord_msg_plan_created',
        'landlord_no_plans', 'landlord_all_actions', 'landlord_msg_signed_out', 'landlord_no_activity',
        'landlord_plan_name', 'landlord_cancel',
        'landlord_msg_forbidden', 'landlord_forbidden_title', 'landlord_forbidden_lead',
        // F7.3 — the "Provision now" action on a queued business.
        'landlord_provision_now', 'landlord_msg_provisioned', 'landlord_temp_password_hint',
        'landlord_refresh',
        // 07 — the group band on the tenant page: parent, branches, attach/detach.
        'landlord_group', 'landlord_group_hint', 'landlord_group_hq', 'landlord_group_branch',
        'landlord_group_solo', 'landlord_group_of', 'landlord_group_parent', 'landlord_group_open',
        'landlord_group_attach', 'landlord_group_attach_hint', 'landlord_group_attach_choose',
        'landlord_group_detach', 'landlord_group_msg_attached', 'landlord_group_msg_detached',
        'landlord_group_msg_self', 'landlord_group_msg_not_a_parent', 'landlord_group_msg_already_in_group',
        'landlord_group_msg_has_children', 'landlord_group_msg_closed', 'landlord_group_msg_choose',
        'landlord_group_msg_not_branch', 'landlord_group_msg_failed',
        'landlord_group_invoice', 'landlord_group_invoice_none',
    ];

    public function __construct(
        private readonly LandlordGate $gate,
        private readonly LandlordSession $consoleSession,
        private readonly ConsolePermissions $permissions,
        private readonly LandlordTenantRepository $tenants,
        private readonly LandlordPlanRepository $plans,
        private readonly LandlordSubscriptionRepository $subscriptions,
        private readonly \App\Repository\LandlordInvoiceRepository $invoices,
        private readonly LandlordProvisioningRepository $provisioning,
        private readonly LandlordAuditRepository $audit,
        private readonly TenantHealth $health,
        private readonly TenantProvisioner $provisioner,
        private readonly TenantGroupRepository $groups,
        private readonly LandlordConsole $console,
        private readonly Translator $translator,
        private readonly Csrf $csrf,
        private readonly string $assetDir,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
        private readonly string $platformCurrency,
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
    ) {
    }

    /* --------------------------------------------------------------- businesses */

    #[Route('/landlord/tenants', name: 'landlord_tenants', methods: ['GET'])]
    public function tenants(Request $request): Response
    {
        $guard = $this->guard($request, 'console.tenant.view');

        if ($guard instanceof Response) {
            return $guard;
        }

        $q = trim((string) $request->query->get('q', ''));
        $status = trim((string) $request->query->get('status', ''));

        if (!\in_array($status, LandlordTenantRepository::STATUSES, true)) {
            $status = '';
        }

        return $this->renderConsole($request, $guard, 'tenants', 'landlord/tenants.html.twig', [
            'rowset' => $this->tenants->search($q, $status),
            'plans' => $this->plans->all(true),
            'statuses' => LandlordTenantRepository::STATUSES,
            'q' => $q,
            'status' => $status,
            // The list first: managing the businesses already on the platform is
            // the everyday job (new ones arrive through the website). Register is
            // a tab away and `?tab=register` opens it — never lost on a refresh.
            'tab' => $request->query->get('tab') === 'register' ? 'register' : 'businesses',
        ]);
    }

    #[Route('/landlord/tenant/{id}', name: 'landlord_tenant', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function tenant(Request $request, int $id): Response
    {
        $guard = $this->guard($request, 'console.tenant.view');

        if ($guard instanceof Response) {
            return $guard;
        }

        $tenant = $this->tenants->get($id);

        if ($tenant === null) {
            throw new NotFoundHttpException('That business does not exist.');
        }

        $children = $this->groups->children($id);
        $base = strtolower(trim($this->baseDomain, '.'));
        $domains = $this->tenants->domains($id);

        // 08 §6 (D2) — the platform subdomain is covered by the wildcard
        // certificate, so "no certificate of its own" is not a defect there and
        // must not read like one.
        foreach ($domains as &$domain) {
            $domain['is_platform'] = $base !== '' && str_ends_with(strtolower((string) $domain['host']), '.' . $base);

            // 08 §5 (D3) — the verifier's code as the operator's sentence.
            $error = DomainErrorText::fromCode((string) ($domain['last_error'] ?? ''));
            $domain['error_text'] = (string) ($domain['last_error'] ?? '') === ''
                ? ''
                : strtr($this->line($error['key']), $error['vars']);
        }
        unset($domain);

        return $this->renderConsole($request, $guard, 'tenants', 'landlord/tenant.html.twig', [
            // The top bar names the page the operator is actually looking at.
            'page_title' => (string) $tenant['name'],
            'tenant' => $tenant,
            'domains' => $domains,
            'plans' => $this->plans->all(true),
            'subscriptions' => $this->subscriptions->history($id),
            'current' => $this->subscriptions->current($id),
            'audit_rows' => $this->audit->forTenant($id, 15),
            'queue' => $this->provisioning->queueFor($id),
            'story' => $this->provisioning->logFor($id),
            'health' => $this->health->probe((string) $tenant['db_name']),
            // 07 — the group this tenant belongs to, or the one it leads.
            'group_role' => CompanyGroup::role($tenant, \count($children)),
            'group_parent' => $this->groups->parent($id),
            'group_children' => $children,
            'group_candidates' => $this->canAttach($tenant, $children) ? $this->groups->candidateParents($id) : [],
            // 07 — what the group will be asked to pay next (one invoice, N lines).
            'group_invoice' => $children !== [] ? $this->invoices->openOrDraftFor($id) : null,
        ]);
    }

    /**
     * Register a business: a `requested` row plus the provisioning queue row,
     * so the console's "queued" sentence is true before it is said.
     */
    #[Route('/landlord/tenants/create', name: 'landlord_tenants_create', methods: ['POST'])]
    #[Route('/api/landlord/tenants', name: 'api_landlord_tenants_create', methods: ['POST'])]
    public function createTenant(Request $request): JsonResponse
    {
        $guard = $this->guard($request, 'console.tenant.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $key = strtolower(trim(strip_tags((string) ($input['tenant_key'] ?? ''))));
        $name = trim(strip_tags((string) ($input['name'] ?? '')));
        $planId = (int) ($input['plan_id'] ?? 0);
        $contact = trim(strip_tags((string) ($input['contact_name'] ?? '')));
        $email = strtolower(trim(strip_tags((string) ($input['contact_email'] ?? ''))));
        $phone = trim(strip_tags((string) ($input['contact_phone'] ?? '')));
        $notes = trim(strip_tags((string) ($input['notes'] ?? '')));

        if (preg_match('/^[a-z0-9][a-z0-9-]{1,29}$/', $key) !== 1) {
            return Json::fail($this->line('landlord_msg_bad_key'), [], Json::BAD_REQUEST);
        }

        if ($name === '') {
            return Json::fail($this->line('landlord_msg_name_required'), [], Json::BAD_REQUEST);
        }

        if ($email !== '' && filter_var($email, \FILTER_VALIDATE_EMAIL) === false) {
            return Json::fail($this->line('landlord_msg_bad_email'), [], Json::BAD_REQUEST);
        }

        $dbName = 'sp_' . str_replace('-', '_', $key);

        if ($this->tenants->keyExists($key) || $this->tenants->dbExists($dbName)) {
            return Json::fail($this->line('landlord_msg_key_taken'), [], Json::CONFLICT);
        }

        if ($planId > 0 && $this->plans->get($planId) === null) {
            $planId = 0;
        }

        // The 14-day trial is the default; the register form can withhold it,
        // which lands the business in `pending_activation` (it can sign in and
        // read, and starts selling when the first period is paid).
        $trial = !\array_key_exists('trial', $input)
            || filter_var($input['trial'], \FILTER_VALIDATE_BOOLEAN);

        $id = $this->tenants->create([
            'tenant_key' => $key,
            'name' => $name,
            'db_name' => $dbName,
            'plan_id' => $planId,
            'trial_days' => $trial ? null : 0,
            'contact_name' => $contact,
            'contact_email' => $email,
            'contact_phone' => $phone,
            'notes' => $notes,
        ]);

        $queueId = $this->provisioning->enqueue($id);

        $this->audit->log(
            'tenant.created',
            'tenant',
            $id,
            'Registered ' . $name . ' (' . $key . ', ' . $dbName . '); provisioning job #' . $queueId . ' queued',
            (int) $guard['id'],
            (string) $guard['email'],
            $this->ip($request),
            $this->userAgent($request)
        );

        return Json::ok(
            ['id' => $id, 'status' => 'requested', 'queue_id' => $queueId],
            $this->line('landlord_msg_registered'),
            [],
            '/landlord/tenant/' . $id
        );
    }

    /**
     * F7.3 — run provisioning for one business now, without waiting for cron.
     *
     * The same provisioner the worker calls (`app:tenant:work`), so the console
     * and the cron can never disagree about what provisioning means. A business
     * that is already live is refused by the provisioner itself; the answer
     * carries the one-time password when one was generated, and that password
     * is never stored anywhere.
     */
    #[Route('/landlord/tenants/provision/{id}', name: 'landlord_tenants_provision', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function provisionTenant(Request $request, int $id): JsonResponse
    {
        $guard = $this->guard($request, 'console.tenant.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);

        if ($this->tenants->get($id) === null) {
            return Json::fail($this->line('landlord_msg_not_found'), [], Json::NOT_FOUND);
        }

        $result = $this->provisioner->run($id, 'console:' . (int) $guard['id']);

        if (!$result['ok']) {
            return Json::fail(
                $result['message'],
                ['id' => $id, 'state' => $result['state'], 'steps' => $result['steps']],
                Json::SERVER_ERROR
            );
        }

        return Json::ok(
            [
                'id' => $id,
                'state' => $result['state'],
                'host' => $result['host'],
                'temp_password' => $result['temp_password'],
                'steps' => $result['steps'],
            ],
            $this->say('landlord_msg_provisioned', ['{host}' => (string) $result['host']])
        );
    }

    /** Name, contact details and notes. Key and database name never change. */
    #[Route('/landlord/tenants/update/{id}', name: 'landlord_tenants_update', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function updateTenant(Request $request, int $id): JsonResponse
    {
        $guard = $this->guard($request, 'console.tenant.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $tenant = $this->tenants->get($id);

        if ($tenant === null) {
            return Json::fail($this->line('landlord_msg_not_found'), [], Json::NOT_FOUND);
        }

        $input = $this->body($request);
        $name = trim(strip_tags((string) ($input['name'] ?? '')));
        $email = strtolower(trim(strip_tags((string) ($input['contact_email'] ?? ''))));

        if ($name === '') {
            return Json::fail($this->line('landlord_msg_name_required'), [], Json::BAD_REQUEST);
        }

        if ($email !== '' && filter_var($email, \FILTER_VALIDATE_EMAIL) === false) {
            return Json::fail($this->line('landlord_msg_bad_email'), [], Json::BAD_REQUEST);
        }

        $this->tenants->updateContact($id, [
            'name' => $name,
            'contact_name' => trim(strip_tags((string) ($input['contact_name'] ?? ''))),
            'contact_email' => $email,
            'contact_phone' => trim(strip_tags((string) ($input['contact_phone'] ?? ''))),
            'notes' => trim(strip_tags((string) ($input['notes'] ?? ''))),
        ]);

        $this->audit($request, $guard, 'tenant.updated', 'tenant', $id, 'Contact details updated for ' . $name);

        return Json::ok(['id' => $id], $this->line('landlord_msg_saved'));
    }

    /** Read-only for the business: it can sign in, read and print; writes 402. */
    #[Route('/landlord/tenants/suspend/{id}', name: 'landlord_tenants_suspend', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function suspendTenant(Request $request, int $id): JsonResponse
    {
        $guard = $this->guard($request, 'console.tenant.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $tenant = $this->tenants->get($id);

        if ($tenant === null) {
            return Json::fail($this->line('landlord_msg_not_found'), [], Json::NOT_FOUND);
        }

        if ((string) $tenant['status'] === 'closed') {
            return Json::fail($this->line('landlord_msg_closed_no_suspend'), [], Json::CONFLICT);
        }

        $this->tenants->setStatus($id, 'suspended');
        $this->audit(
            $request,
            $guard,
            'tenant.suspended',
            'tenant',
            $id,
            'Suspended ' . $tenant['name'] . ' (was ' . $tenant['status'] . ')'
        );

        return Json::ok(['status' => 'suspended'], $this->line('landlord_msg_suspended'));
    }

    #[Route('/landlord/tenants/resume/{id}', name: 'landlord_tenants_resume', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function resumeTenant(Request $request, int $id): JsonResponse
    {
        $guard = $this->guard($request, 'console.tenant.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $tenant = $this->tenants->get($id);

        if ($tenant === null) {
            return Json::fail($this->line('landlord_msg_not_found'), [], Json::NOT_FOUND);
        }

        if (!\in_array((string) $tenant['status'], ['suspended', 'failed'], true)) {
            return Json::fail($this->line('landlord_msg_not_suspended'), [], Json::CONFLICT);
        }

        $this->tenants->setStatus($id, 'active');
        $this->audit(
            $request,
            $guard,
            'tenant.resumed',
            'tenant',
            $id,
            'Resumed ' . $tenant['name'] . ' (was ' . $tenant['status'] . ')'
        );

        return Json::ok(['status' => 'active'], $this->line('landlord_msg_resumed'));
    }

    /** Closing keeps the data and the invoices — so the operator repeats the key. */
    #[Route('/landlord/tenants/close/{id}', name: 'landlord_tenants_close', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function closeTenant(Request $request, int $id): JsonResponse
    {
        $guard = $this->guard($request, 'console.tenant.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $tenant = $this->tenants->get($id);

        if ($tenant === null) {
            return Json::fail($this->line('landlord_msg_not_found'), [], Json::NOT_FOUND);
        }

        if ((string) $tenant['status'] === 'closed') {
            return Json::fail($this->line('landlord_msg_already_closed'), [], Json::CONFLICT);
        }

        $confirm = trim(strip_tags((string) ($this->body($request)['confirm'] ?? '')));

        if ($confirm !== (string) $tenant['tenant_key']) {
            return Json::fail($this->line('landlord_msg_close_confirm'), [], Json::BAD_REQUEST);
        }

        $this->tenants->setStatus($id, 'closed');
        $this->audit($request, $guard, 'tenant.closed', 'tenant', $id, 'Closed ' . $tenant['name'] . '; data and invoices kept.');

        return Json::ok(['status' => 'closed'], $this->line('landlord_msg_closed'));
    }

    #[Route('/landlord/tenants/add_domain/{id}', name: 'landlord_tenants_add_domain', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function addDomain(Request $request, int $id): JsonResponse
    {
        $guard = $this->guard($request, 'console.domain.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $tenant = $this->tenants->get($id);

        if ($tenant === null) {
            return Json::fail($this->line('landlord_msg_not_found'), [], Json::NOT_FOUND);
        }

        $host = strtolower(trim(strip_tags((string) ($this->body($request)['host'] ?? ''))));

        if (preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $host) !== 1 || !str_contains($host, '.')) {
            return Json::fail($this->line('landlord_msg_bad_host'), [], Json::BAD_REQUEST);
        }

        // 10 §1 — an agency never gets a domain: it stays on its platform address.
        if ((string) ($tenant['kind'] ?? 'business') === 'agency') {
            return Json::fail($this->line('landlord_msg_agency_no_domain'), [], Json::BAD_REQUEST);
        }

        if (!$this->tenants->addDomain($id, $host, true)) {
            return Json::fail($this->line('landlord_msg_host_taken'), [], Json::CONFLICT);
        }

        $this->audit($request, $guard, 'tenant.domain_added', 'tenant', $id, 'Domain ' . $host . ' attached to ' . $tenant['name']);

        return Json::ok(['host' => $host], $this->line('landlord_msg_host_added'));
    }

    /**
     * 08 §6 (D2) — ask for the certificate again.
     *
     * The console cannot issue one; it can put the domain back in the queue so
     * the next `app:domains:verify` looks at it with fresh eyes. That is the
     * repair for "the first attempt failed while DNS was still propagating".
     */
    #[Route('/landlord/domains/ssl/{id}', name: 'landlord_domains_ssl', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function retrySsl(Request $request, int $id): JsonResponse
    {
        $guard = $this->guard($request, 'console.domain.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);

        if (!$this->tenants->retrySsl($id)) {
            return Json::fail($this->line('landlord_msg_not_found'), [], Json::NOT_FOUND);
        }

        $this->audit($request, $guard, 'tenant.domain_ssl_retry', 'domain', $id, 'Certificate requested again for domain #' . $id);

        return Json::ok(['id' => $id, 'ssl_status' => 'pending'], $this->line('landlord_msg_ssl_retry'));
    }

    /**
     * 07 — make this tenant a branch of an HQ (a tenant that already trades).
     *
     * The console action is the same code path `app:tenant:adopt --parent=` will
     * use (09 §3): the parent pointer, `billing_mode='group'` and the group link
     * with a fresh token, in one transaction. Depth is 1 — a branch is never a
     * parent and a tenant never gets a second parent (E11).
     */
    #[Route('/landlord/tenants/{id}/attach', name: 'landlord_tenants_attach', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function attachToGroup(Request $request, int $id): JsonResponse
    {
        $guard = $this->guard($request, 'console.tenant.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $tenant = $this->tenants->get($id);

        if ($tenant === null) {
            return Json::fail($this->line('landlord_msg_not_found'), [], Json::NOT_FOUND);
        }

        $input = $this->body($request);
        $hqId = (int) ($input['parent_tenant_id'] ?? 0);

        if ($hqId <= 0) {
            return Json::fail($this->line('landlord_group_msg_choose'), [], Json::BAD_REQUEST);
        }

        try {
            $result = $this->groups->attach($id, $hqId, (int) $guard['id']);
        } catch (GroupRefusedException $e) {
            return Json::fail($this->line($this->groupRefusal($e->reason)), [], Json::CONFLICT);
        } catch (\Throwable) {
            return Json::fail($this->line('landlord_group_msg_failed'), [], Json::SERVER_ERROR);
        }

        $hq = $this->tenants->get($hqId);
        $hqName = (string) ($hq['name'] ?? '#' . $hqId);

        $this->audit(
            $request,
            $guard,
            'tenant.attached',
            'tenant',
            $id,
            'Attached ' . $tenant['name'] . ' to the group of ' . $hqName . ' (link #' . $result['link_id'] . ')'
        );

        return Json::ok(
            ['id' => $id, 'parent_tenant_id' => $hqId, 'link_id' => $result['link_id']],
            $this->say('landlord_group_msg_attached', ['{hq}' => $hqName])
        );
    }

    /**
     * 07 — take a branch out of its group. The period already paid runs to its
     * end; the next invoice is the branch's own again (`billing_mode='self'`).
     */
    #[Route('/landlord/tenants/{id}/detach', name: 'landlord_tenants_detach', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function detachFromGroup(Request $request, int $id): JsonResponse
    {
        $guard = $this->guard($request, 'console.tenant.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $tenant = $this->tenants->get($id);

        if ($tenant === null) {
            return Json::fail($this->line('landlord_msg_not_found'), [], Json::NOT_FOUND);
        }

        $parent = $this->groups->parent($id);

        if ($parent === null) {
            return Json::fail($this->line('landlord_group_msg_not_branch'), [], Json::CONFLICT);
        }

        try {
            $this->groups->detach($id, 'Detached from ' . $parent['name'] . ' by console operator #' . (int) $guard['id']);
        } catch (GroupRefusedException) {
            return Json::fail($this->line('landlord_group_msg_not_branch'), [], Json::CONFLICT);
        }

        $this->audit(
            $request,
            $guard,
            'tenant.detached',
            'tenant',
            $id,
            'Detached ' . $tenant['name'] . ' from the group of ' . $parent['name']
        );

        return Json::ok(['id' => $id, 'parent_tenant_id' => null], $this->line('landlord_group_msg_detached'));
    }

    /**
     * May this tenant be attached to a group at all? A tenant that is already a
     * branch, or already a parent, is not offered the picker — the rule itself
     * still refuses it (attaching is not a way to build a tree of depth 2).
     *
     * @param array<string,mixed>       $tenant
     * @param list<array<string,mixed>> $children
     */
    private function canAttach(array $tenant, array $children): bool
    {
        return ($tenant['parent_tenant_id'] ?? null) === null
            && $children === []
            && (string) ($tenant['status'] ?? '') !== 'closed'
            && (string) ($tenant['kind'] ?? 'business') === 'business';
    }

    /** The sentence for a refused attach (`CompanyGroup` code → language key). */
    private function groupRefusal(string $reason): string
    {
        return match ($reason) {
            CompanyGroup::SELF => 'landlord_group_msg_self',
            CompanyGroup::NOT_A_PARENT => 'landlord_group_msg_not_a_parent',
            CompanyGroup::ALREADY_IN_GROUP => 'landlord_group_msg_already_in_group',
            CompanyGroup::HAS_CHILDREN => 'landlord_group_msg_has_children',
            CompanyGroup::CLOSED => 'landlord_group_msg_closed',
            default => 'landlord_group_msg_not_a_parent',
        };
    }

    /* ------------------------------------------------------------------- plans */

    #[Route('/landlord/plans', name: 'landlord_plans', methods: ['GET'])]
    public function plans(Request $request): Response
    {
        $guard = $this->guard($request, 'console.plan.manage');

        if ($guard instanceof Response) {
            return $guard;
        }

        $plans = $this->plans->all(false);

        foreach ($plans as $index => $plan) {
            $plans[$index]['tenants_on_plan'] = $this->plans->tenantCount((int) $plan['id']);
        }

        return $this->renderConsole($request, $guard, 'plans', 'landlord/plans.html.twig', [
            'rowset' => $plans,
        ]);
    }

    /** Create (id 0) or update a plan. */
    #[Route('/landlord/plans/save', name: 'landlord_plans_save', methods: ['POST'])]
    public function savePlan(Request $request): JsonResponse
    {
        $guard = $this->guard($request, 'console.plan.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $id = (int) ($input['id'] ?? 0);
        $code = strtolower(trim(strip_tags((string) ($input['code'] ?? ''))));
        $name = trim(strip_tags((string) ($input['name'] ?? '')));

        if (preg_match('/^[a-z0-9_]{2,40}$/', $code) !== 1) {
            return Json::fail($this->line('landlord_msg_plan_code'), [], Json::BAD_REQUEST);
        }

        if ($name === '') {
            return Json::fail($this->line('landlord_msg_plan_name'), [], Json::BAD_REQUEST);
        }

        $monthly = $this->money($input['price_monthly'] ?? 0);
        $yearly = $this->money($input['price_yearly'] ?? 0);

        if ($monthly === null || $yearly === null) {
            return Json::fail($this->line('landlord_msg_plan_price'), [], Json::BAD_REQUEST);
        }

        $existing = $this->plans->byCode($code);

        if ($existing !== null && (int) $existing['id'] !== $id) {
            return Json::fail($this->line('landlord_msg_plan_code_taken'), [], Json::CONFLICT);
        }

        if ($id > 0 && $this->plans->get($id) === null) {
            return Json::fail($this->line('landlord_msg_plan_missing'), [], Json::NOT_FOUND);
        }

        $savedId = $this->plans->save([
            'code' => $code,
            'name' => $name,
            'price_monthly' => $monthly,
            'price_yearly' => $yearly,
            'max_users' => max(0, (int) ($input['max_users'] ?? 0)),
            'max_outlets' => max(0, (int) ($input['max_outlets'] ?? 0)),
            'max_products' => max(0, (int) ($input['max_products'] ?? 0)),
            'features' => trim(strip_tags((string) ($input['features'] ?? ''))),
            'status' => ((int) ($input['status'] ?? 0) === 1) ? 1 : 0,
        ], $id > 0 ? $id : null);

        $this->audit(
            $request,
            $guard,
            $id > 0 ? 'plan.updated' : 'plan.created',
            'plan',
            $savedId,
            ($id > 0 ? 'Updated ' : 'Created ') . 'plan ' . $name . ' (' . $code . ')'
        );

        return Json::ok(
            ['id' => $savedId],
            $this->line($id > 0 ? 'landlord_msg_plan_saved' : 'landlord_msg_plan_created'),
            [],
            '/landlord/plans'
        );
    }

    /* ------------------------------------------------------------------- audit */

    #[Route('/landlord/audit', name: 'landlord_audit', methods: ['GET'])]
    public function auditTrail(Request $request): Response
    {
        $guard = $this->guard($request, 'console.audit.view');

        if ($guard instanceof Response) {
            return $guard;
        }

        $q = trim((string) $request->query->get('q', ''));
        $action = trim((string) $request->query->get('action', ''));
        $page = max(1, (int) $request->query->get('page', 1));

        $total = $this->audit->count($q, $action);

        return $this->renderConsole($request, $guard, 'audit', 'landlord/audit.html.twig', [
            'rows' => $this->audit->search($q, $action, self::AUDIT_PAGE_SIZE, ($page - 1) * self::AUDIT_PAGE_SIZE),
            'total' => $total,
            'page_no' => $page,
            'pages' => max(1, (int) ceil($total / self::AUDIT_PAGE_SIZE)),
            'actions' => $this->audit->actions(),
            'q' => $q,
            'action' => $action,
        ]);
    }

    /* ----------------------------------------------------------------- helpers */

    /**
     * Console host + signed-in operator + the permission the route needs.
     *
     * Three refusals, three different answers on purpose:
     *   • not a console host      → 404 (the host does not serve the console);
     *   • no operator session     → redirect to sign-in, or a 401 envelope;
     *   • operator without the key → a 403 screen, or a 403 envelope, and an
     *     `auth.forbidden` audit row — a refused action is evidence too.
     *
     * @return array<string,mixed>|Response|JsonResponse
     */
    private function guard(Request $request, string $permission, bool $json = false): array|Response
    {
        $this->assertConsole($request);

        $operator = $this->consoleSession->operator($request);

        if ($operator === null) {
            if ($json) {
                return Json::fail($this->line('landlord_msg_signed_out'), [], Json::UNAUTHENTICATED);
            }

            return $this->redirect('/landlord/login');
        }

        if (!$this->permissions->allows($operator, $permission)) {
            $this->audit->log(
                'auth.forbidden',
                'auth',
                (int) $operator['id'],
                'Refused ' . $permission . ' for ' . $request->getPathInfo() . ' (' . (string) $operator['role'] . ')',
                (int) $operator['id'],
                (string) $operator['email'],
                $this->ip($request),
                $this->userAgent($request)
            );

            if ($json) {
                return Json::fail($this->line('landlord_msg_forbidden'), [], Json::FORBIDDEN);
            }

            return $this->forbidden($request, $operator);
        }

        return $operator;
    }

    /**
     * The 403 screen: console chrome, one sentence, a way back.
     *
     * @param array<string,mixed> $operator
     */
    private function forbidden(Request $request, array $operator): Response
    {
        $response = $this->renderConsole($request, $operator, 'forbidden', 'landlord/forbidden.html.twig');
        $response->setStatusCode(Response::HTTP_FORBIDDEN);

        return $response;
    }

    /** Console routes exist on a console host only. */
    private function assertConsole(Request $request): void
    {
        if (!$this->gate->isConsoleHost($request->getHost())) {
            throw new NotFoundHttpException('This host does not serve the platform console.');
        }
    }

    /**
     * @param array<string,mixed> $operator
     * @param array<string,mixed> $vars
     */
    private function renderConsole(Request $request, array $operator, string $page, string $template, array $vars = []): Response
    {
        $token = $this->csrf->token($request);
        $strings = $this->console->strings(self::STRINGS);
        $app = ['brand' => $this->brand, 'csrf' => $token, 'page' => $page];

        $response = $this->render($template, $vars + [
            'brand' => $this->brand,
            'page' => $page,
            'page_title' => $this->console->title($page, $strings),
            'operator' => $operator,
            'nav' => $this->console->nav($strings, $this->permissions->forOperator($operator)),
            'strings' => $strings,
            'platform_currency' => $this->platformCurrency,
            'css_ver' => $this->version('css/app.css'),
            'api_ver' => $this->version('js/api.js'),
            'js_ver' => $this->version('js/pages/landlord-auth.js'),
            'mod_js_ver' => $this->version('js/pages/landlord.js'),
            'alpine_ver' => $this->version('js/alpine.min.js'),
            'csrf' => $token,
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /** One audit row for the operator who acted. */
    private function audit(Request $request, array $operator, string $action, string $targetType, int $targetId, string $detail): void
    {
        $this->audit->log(
            $action,
            $targetType,
            $targetId,
            $detail,
            (int) $operator['id'],
            (string) $operator['email'],
            $this->ip($request),
            $this->userAgent($request)
        );
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $input = json_decode((string) $request->getContent(), true);

        return \is_array($input) ? $input : $request->request->all();
    }

    /** A money string ("10000", "10,000.00") to a decimal string, or null. */
    private function money(mixed $value): ?string
    {
        $clean = str_replace([',', ' '], '', trim((string) $value));

        if ($clean === '') {
            return '0.00';
        }

        if (!is_numeric($clean)) {
            return null;
        }

        return number_format(max(0.0, (float) $clean), 2, '.', '');
    }

    private function line(string $key): string
    {
        return $this->translator->t($key, 'english');
    }

    /** @param array<string,string> $vars */
    private function say(string $key, array $vars = []): string
    {
        return strtr($this->line($key), $vars);
    }

    private function ip(Request $request): string
    {
        return (string) ($request->getClientIp() ?? '');
    }

    private function userAgent(Request $request): string
    {
        return (string) $request->headers->get('User-Agent', '');
    }

    private function version(string $relative): string
    {
        $mtime = @filemtime($this->assetDir . '/' . ltrim($relative, '/'));

        return $mtime === false ? '0' : (string) $mtime;
    }
}
