<?php

declare(strict_types=1);

namespace App\Controller;

use App\Agency\AgencyDocuments;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\AgencyRepository;
use App\Repository\LandlordAuditRepository;
use App\Security\ConsolePermissions;
use App\Security\LandlordSession;
use App\Tenancy\LandlordGate;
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
 * 10 §4.2 — the console's view of the delivery agencies.
 *
 * An agency may not take a single delivery until the platform has seen its
 * papers and two shops have endorsed it. This screen is the first half of that
 * gate: one row per agency, its documents, its endorsements, and the verdict on
 * each document.
 */
final class LandlordAgencyController extends AbstractController
{
    private const STRINGS = [
        'landlord_agencies', 'landlord_agencies_lead', 'landlord_agency',
        'landlord_agency_documents', 'landlord_agency_endorsements', 'landlord_agency_state',
        'landlord_agency_ready', 'landlord_agency_waiting', 'landlord_agency_none', 'landlord_agency_trial_until',
        'landlord_agency_open', 'landlord_agency_accept', 'landlord_agency_reject',
        'landlord_agency_doc_pending', 'landlord_agency_doc_accepted', 'landlord_agency_doc_rejected',
        'landlord_msg_doc_missing', 'landlord_msg_doc_accepted', 'landlord_msg_doc_rejected',
        'landlord_msg_forbidden', 'landlord_msg_signed_out',
        'landlord_board_health', 'landlord_board_open', 'landlord_board_expired',
        'landlord_board_stale', 'landlord_board_stale_none', 'landlord_board_clean',
    ];

    public function __construct(
        private readonly LandlordGate $gate,
        private readonly LandlordSession $consoleSession,
        private readonly ConsolePermissions $permissions,
        private readonly AgencyRepository $agencies,
        private readonly AgencyDocuments $documents,
        private readonly LandlordAuditRepository $audit,
        private readonly LandlordConsole $console,
        private readonly Translator $translator,
        private readonly Csrf $csrf,
        private readonly string $assetDir,
        private readonly string $platformCurrency,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
    ) {
    }

    #[Route('/landlord/agencies', name: 'landlord_agencies', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $this->assertConsole($request);
        $operator = $this->consoleSession->operator($request);

        if ($operator === null) {
            return $this->redirect('/landlord/login');
        }

        if (!$this->permissions->allows($operator, 'console.tenant.view')) {
            return $this->forbidden($request, $operator);
        }

        $agencies = $this->agencies->agencies();

        foreach ($agencies as $index => $agency) {
            $agencies[$index]['documents_list'] = $this->agencies->documents((int) $agency['id']);
            $agencies[$index]['ready'] = (int) $agency['documents_accepted'] > 0
                && (int) $agency['endorsements'] >= AgencyRepository::ENDORSEMENTS_REQUIRED;
        }

        return $this->renderConsole($request, $operator, 'agencies', 'landlord/agencies.html.twig', [
            'agencies' => $agencies,
            'required' => AgencyRepository::ENDORSEMENTS_REQUIRED,
            'health' => $this->agencies->boardHealth(),
        ]);
    }

    /** Accept or reject one document. The verdict is what the trust gate reads. */
    #[Route('/landlord/agencies/document/{id}/{verdict}', name: 'landlord_agency_document', methods: ['POST'], requirements: ['id' => '\d+', 'verdict' => 'accept|reject'])]
    public function document(Request $request, int $id, string $verdict): JsonResponse
    {
        $this->assertConsole($request);
        $operator = $this->consoleSession->operator($request);

        if ($operator === null) {
            return Json::fail($this->line('landlord_msg_signed_out'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->allows($operator, 'console.tenant.manage')) {
            return Json::fail($this->line('landlord_msg_forbidden'), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $document = $this->agencies->document($id);

        if ($document === null) {
            return Json::fail($this->line('landlord_msg_doc_missing'), [], Json::NOT_FOUND);
        }

        $note = trim(strip_tags((string) (json_decode((string) $request->getContent(), true)['note'] ?? '')));
        $status = $verdict === 'accept' ? 'accepted' : 'rejected';

        $this->agencies->setDocumentStatus($id, $status, $note);

        // 10 §5 — accepting the last paper can complete the trust gate: the
        // agency is endorsed and its 14 days start now, not at the signup.
        $approved = $verdict === 'accept'
            ? $this->agencies->approveIfReady((int) $document['tenant_id'])
            : ['approved' => false, 'until' => null];

        if ($approved['approved']) {
            $this->audit->log(
                'agency.approved',
                'tenant',
                (int) $document['tenant_id'],
                'Agency endorsed by ' . AgencyRepository::ENDORSEMENTS_REQUIRED . ' shops; trial until ' . $approved['until'],
                (int) $operator['id'],
                (string) $operator['email'],
                (string) ($request->getClientIp() ?? ''),
                (string) $request->headers->get('User-Agent', '')
            );
        }

        $this->audit->log(
            'agency.document_' . $status,
            'tenant',
            (int) $document['tenant_id'],
            'Document #' . $id . ' (' . $document['kind'] . ') ' . $status . ($note !== '' ? ': ' . $note : ''),
            (int) $operator['id'],
            (string) $operator['email'],
            (string) ($request->getClientIp() ?? ''),
            (string) $request->headers->get('User-Agent', '')
        );

        return Json::ok(
            ['id' => $id, 'status' => $status, 'approved' => $approved['approved'], 'trial_until' => $approved['until']],
            $this->line($verdict === 'accept' ? 'landlord_msg_doc_accepted' : 'landlord_msg_doc_rejected')
        );
    }

    /* -------------------------------------------------------------------- helpers */

    private function assertConsole(Request $request): void
    {
        if (!$this->gate->isConsoleHost($request->getHost())) {
            throw new NotFoundHttpException('This host does not serve the platform console.');
        }
    }

    /** @param array<string,mixed> $operator */
    private function forbidden(Request $request, array $operator): Response
    {
        $response = $this->renderConsole($request, $operator, 'forbidden', 'landlord/forbidden.html.twig');
        $response->setStatusCode(Response::HTTP_FORBIDDEN);

        return $response;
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

    private function line(string $key): string
    {
        return $this->translator->t($key, 'english');
    }

    private function version(string $relative): string
    {
        $mtime = @filemtime($this->assetDir . '/' . ltrim($relative, '/'));

        return $mtime === false ? '0' : (string) $mtime;
    }
}
