<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Repository\AgencyRepository;
use App\Security\Ci3SessionBridge;
use App\Tenancy\TenantContext;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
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
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly AgencyRepository $agency,
        private readonly TenantContext $tenant,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
    ) {
    }

    #[Route('/agency', name: 'agency_home', methods: ['GET'])]
    public function home(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/auth');
        }

        // Only an agency tenant has this surface; a shop host 404s (10 §6).
        if (!$this->tenant->isResolved() || !$this->tenant->tenant()->isAgency()) {
            throw new NotFoundHttpException('This host serves no agency portal.');
        }

        $user = $this->locale->apply($user, $request);
        $tenantId = $this->agency->tenantId($this->tenant->key());
        $state = $this->agency->trustState($tenantId);

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, 'agency_title', 'agency_home', self::STRINGS);
        $app = $data + ['csrf' => $token, 'pageJs' => ''];

        $response = $this->render('agency/home.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'agency' => $this->tenant->tenant(),
            'state' => $state,
            'board' => $state['approved'] ? $this->agency->openBoard($tenantId) : [],
            'jobs' => $this->agency->jobsFor($this->tenant->dbName()),
        ]);

        return $this->csrf->attach($response, $token);
    }
}
