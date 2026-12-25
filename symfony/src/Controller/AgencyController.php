<?php

declare(strict_types=1);

namespace App\Controller;

use App\Agency\AgencyDocuments;
use App\Agency\ShopDeliveryClient;
use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\AgencyRepository;
use App\Security\Ci3SessionBridge;
use App\Security\SessionUser;
use App\Tenancy\TenantContext;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * 10 — the delivery agency's portal.
 *
 * An agency is a tenant of a second kind (`tenants.kind = 'agency'`): it has its
 * own database, its own logins and its own subscription, and its surface is
 * `/agency/…` only. A shop host answers 404 here, an agency host answers 404 for
 * the shop's `/dashboard`.
 *
 * A0 shows the board shell and the trust gate: an agency the shops have not
 * endorsed yet sees no order at all (10 §4.1).
 */
final class AgencyController extends AbstractController
{
    private const STRINGS = [
        'agency_title', 'agency_board', 'agency_board_hint', 'agency_empty',
        'agency_verifying', 'agency_verifying_hint', 'agency_jobs', 'agency_jobs_empty',
        'agency_documents', 'agency_documents_hint', 'agency_endorsements',
        'agency_endorsements_hint', 'agency_sign_out', 'agency_account',
        'agency_doc_cac', 'agency_doc_id', 'agency_doc_address_proof', 'agency_doc_vehicle_list',
        'agency_doc_upload', 'agency_doc_choose', 'agency_doc_file',
        'agency_doc_uploaded', 'agency_doc_accepted', 'agency_doc_rejected',
        'agency_job_accept', 'agency_job_rider', 'agency_job_pick',
        'agency_job_deliver', 'agency_job_fail', 'agency_job_fee',
        'agency_msg_uploaded', 'agency_msg_doc_kind', 'agency_msg_doc_file',
        'agency_msg_not_approved', 'agency_msg_job_missing', 'agency_msg_job_taken',
        'agency_msg_job_accepted', 'agency_msg_rider_set', 'agency_msg_rider_required',
        'agency_msg_status_set', 'agency_msg_status_bad', 'err_session',
        'agency_riders', 'agency_riders_none', 'agency_rider_name', 'agency_rider_phone', 'agency_rider_add',
        'agency_msg_rider_added', 'agency_job_picked', 'agency_job_delivered', 'agency_job_failed',
        'agency_rider_art',
        'agency_job_link', 'agency_job_link_hint', 'agency_job_link_code', 'agency_msg_link_ok',
        'agency_statement', 'agency_statement_hint', 'agency_statement_month', 'agency_statement_jobs',
        'agency_statement_delivered', 'agency_statement_failed', 'agency_statement_fees',
        // the portal head and the status labels a job card prints
        'agency_portal_lead', 'agency_verifying_ok',
        'rider_status_accepted', 'rider_status_picked', 'rider_status_delivered', 'rider_status_failed',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly AgencyRepository $agency,
        private readonly AgencyDocuments $documents,
        private readonly ShopDeliveryClient $shopApi,
        private readonly TenantContext $tenant,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
    ) {
    }

    #[Route('/agency', name: 'agency_home', methods: ['GET'])]
    public function home(Request $request): Response
    {
        $user = $this->portalUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $tenantId = $this->agency->tenantId($this->tenant->key());
        $state = $this->agency->trustState($tenantId);

        $token = $this->csrf->token($request);
        $data = $this->payload->shell(
            $user,
            $this->translator->t('agency_title', $user->locale),
            'agency_home',
            self::STRINGS
        );

        // The rail is the application's own, with ONE entry: an agency has no
        // till, no stock and no ledger, so the shop's menu would be a list of
        // doors that answer 404 for it.
        $data['nav'] = [[
            'type' => 'link',
            'key' => 'agency_home',
            'href' => '/agency',
            'labelKey' => 'agency_title',
            'visible' => true,
        ]];

        $app = $data + ['csrf' => $token, 'pageJs' => '/assets/js/pages/agency.js'];

        $response = $this->render('agency/home.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'agency' => $this->tenant->tenant(),
            'state' => $state,
            'documents' => $this->agency->documents($tenantId),
            'riders' => $this->riders(),
            'board' => $state['approved'] ? $this->agency->openBoard($tenantId) : [],
            'jobs' => $this->agency->jobsFor($this->tenant->dbName()),
            'statement' => $this->statement(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* ------------------------------------------------------------- A1 documents */

    #[Route('/api/agency/documents', name: 'api_agency_documents', methods: ['POST'])]
    public function upload(Request $request): JsonResponse
    {
        $user = $this->portalUser($request, true);

        if ($user instanceof JsonResponse) {
            return $user;
        }

        $this->csrf->assert($request);
        $locale = $user->locale;
        $kind = trim((string) $request->request->get('kind', ''));

        if (!\in_array($kind, AgencyDocuments::KINDS, true)) {
            return Json::fail($this->translator->t('agency_msg_doc_kind', $locale), [], Json::BAD_REQUEST);
        }

        $file = $request->files->get('file');

        if ($file === null) {
            return Json::fail($this->translator->t('agency_msg_doc_file', $locale), [], Json::BAD_REQUEST);
        }

        try {
            $path = $this->documents->store($file, $this->tenant->key(), $kind);
        } catch (\RuntimeException $e) {
            return Json::fail($e->getMessage(), [], Json::BAD_REQUEST);
        }

        $id = $this->agency->addDocument($this->agency->tenantId($this->tenant->key()), $kind, $path);

        return Json::ok(['id' => $id, 'kind' => $kind, 'status' => 'uploaded'], $this->translator->t('agency_msg_uploaded', $locale));
    }

    /* --------------------------------------------------------------- A2 the board */

    /** The agency's riders: a job is dispatched to one of them, by name. */
    #[Route('/api/agency/riders', name: 'api_agency_riders', methods: ['POST'])]
    public function addRider(Request $request): JsonResponse
    {
        $user = $this->portalUser($request, true);

        if ($user instanceof JsonResponse) {
            return $user;
        }

        $this->csrf->assert($request);
        $locale = $user->locale;
        $body = $this->body($request);
        $name = trim(strip_tags((string) ($body['fullname'] ?? '')));
        $phone = trim(strip_tags((string) ($body['phone'] ?? '')));

        if (mb_strlen($name) < 2) {
            return Json::fail($this->translator->t('agency_msg_rider_required', $locale), [], Json::BAD_REQUEST);
        }

        $id = $this->agency->addRider($this->tenant->dbName(), $name, $phone);

        return Json::ok(['id' => $id, 'fullname' => $name], $this->translator->t('agency_msg_rider_added', $locale));
    }

    #[Route('/api/agency/jobs/{id}/accept', name: 'api_agency_job_accept', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function accept(Request $request, int $id): JsonResponse
    {
        $user = $this->portalUser($request, true);

        if ($user instanceof JsonResponse) {
            return $user;
        }

        $this->csrf->assert($request);
        $locale = $user->locale;
        $tenantId = $this->agency->tenantId($this->tenant->key());
        $state = $this->agency->trustState($tenantId);

        // The trust gate guards the ACTION, not just the screen: an unapproved
        // agency that guessed a request id still gets nothing.
        if (!$state['approved']) {
            return Json::fail($this->translator->t('agency_msg_not_approved', $locale), [], Json::FORBIDDEN);
        }

        $delivery = $this->agency->request($id);

        if ($delivery === null) {
            return Json::fail($this->translator->t('agency_msg_job_missing', $locale), [], Json::NOT_FOUND);
        }

        if (!$this->agency->claim($id, $tenantId)) {
            return Json::fail($this->translator->t('agency_msg_job_taken', $locale), [], Json::CONFLICT);
        }

        $this->agency->openJob($this->tenant->dbName(), $delivery, $this->tenant->key());
        $this->agency->linkDelivery($tenantId, (int) $delivery['shop_tenant_id']);

        return Json::ok(['id' => $id, 'status' => 'accepted'], $this->translator->t('agency_msg_job_accepted', $locale));
    }

    #[Route('/api/agency/jobs/{id}/rider', name: 'api_agency_job_rider', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function rider(Request $request, int $id): JsonResponse
    {
        $user = $this->portalUser($request, true);

        if ($user instanceof JsonResponse) {
            return $user;
        }

        $this->csrf->assert($request);
        $locale = $user->locale;
        $tenantId = $this->agency->tenantId($this->tenant->key());
        $riderId = (int) ($this->body($request)['rider_id'] ?? 0);
        $rider = $riderId > 0 ? $this->agency->rider($this->tenant->dbName(), $riderId) : null;

        if ($rider === null) {
            return Json::fail($this->translator->t('agency_msg_rider_required', $locale), [], Json::BAD_REQUEST);
        }

        if (!$this->agency->ownedJob($tenantId, $id)) {
            return Json::fail($this->translator->t('agency_msg_job_missing', $locale), [], Json::NOT_FOUND);
        }

        $this->agency->setRider($this->tenant->dbName(), $id, $riderId, (string) $rider['fullname'], (string) ($rider['phone'] ?? ''));

        return Json::ok(['id' => $id, 'rider' => (string) $rider['fullname']], $this->translator->t('agency_msg_rider_set', $locale));
    }

    /**
     * picked / delivered / failed. The registry row moves first, then the shop
     * is told: the shop's order is the source of truth for whether a customer
     * has their parcel, and the agency only reports what its rider did.
     */
    #[Route('/api/agency/jobs/{id}/status', name: 'api_agency_job_status', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function status(Request $request, int $id): JsonResponse
    {
        $user = $this->portalUser($request, true);

        if ($user instanceof JsonResponse) {
            return $user;
        }

        $this->csrf->assert($request);
        $locale = $user->locale;
        $tenantId = $this->agency->tenantId($this->tenant->key());
        $body = $this->body($request);
        $status = (string) ($body['status'] ?? '');

        if (!\in_array($status, ['picked', 'delivered', 'failed'], true)) {
            return Json::fail($this->translator->t('agency_msg_status_bad', $locale), [], Json::BAD_REQUEST);
        }

        if (!$this->agency->ownedJob($tenantId, $id)) {
            return Json::fail($this->translator->t('agency_msg_job_missing', $locale), [], Json::NOT_FOUND);
        }

        $this->agency->moveJob($this->tenant->dbName(), $id, $status, (string) ($body['note'] ?? ''));
        $delivery = $this->agency->request($id);
        $pushed = $delivery !== null ? $this->shopApi->pushStatus($tenantId, $delivery, $status) : false;

        return Json::ok(
            ['id' => $id, 'status' => $status, 'shop_notified' => $pushed],
            $this->translator->t('agency_msg_status_set', $locale)
        );
    }

    /**
     * 10 §7 A3 — a magic link for ONE job, and the six-digit code the
     * dispatcher reads to the rider. The link opens the rider page on this
     * agency's own host; a new link replaces the old one.
     */
    #[Route('/api/agency/jobs/{id}/rider-link', name: 'api_agency_job_rider_link', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function riderLink(Request $request, int $id): JsonResponse
    {
        $user = $this->portalUser($request, true);

        if ($user instanceof JsonResponse) {
            return $user;
        }

        $this->csrf->assert($request);
        $locale = $user->locale;
        $tenantId = $this->agency->tenantId($this->tenant->key());
        $state = $this->agency->trustState($tenantId);

        if (!$state['approved']) {
            return Json::fail($this->translator->t('agency_msg_not_approved', $locale), [], Json::FORBIDDEN);
        }

        $link = $this->agency->issueRiderLink($id, $tenantId);

        if ($link === null) {
            return Json::fail($this->translator->t('agency_msg_job_missing', $locale), [], Json::NOT_FOUND);
        }

        return Json::ok(
            [
                'url' => $request->getSchemeAndHttpHost() . '/r/' . $link['token'],
                'otp' => $link['otp'],
                'expires' => $link['expires'],
            ],
            $this->translator->t('agency_msg_link_ok', $locale)
        );
    }

    /* -------------------------------------------------------------------- helpers */

    /** Signed-in user on an agency host; 404 for a shop host (10 §6). */
    private function portalUser(Request $request, bool $json = false): SessionUser|Response
    {
        if (!$this->tenant->isResolved() || !$this->tenant->tenant()->isAgency()) {
            throw new NotFoundHttpException('This host serves no agency portal.');
        }

        $user = $this->session->user($request);

        if ($user === null) {
            return $json
                ? Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED)
                : $this->redirect('/auth');
        }

        return $this->locale->apply($user, $request);
    }

    /** @return list<array<string,mixed>> the agency's monthly statement (10 §7) */
    private function statement(): array
    {
        try {
            return $this->agency->statement($this->tenant->dbName());
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return list<array<string,mixed>> the agency's riders (its own database) */
    private function riders(): array
    {
        try {
            return $this->agency->ridersFor($this->tenant->dbName());
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }
}
