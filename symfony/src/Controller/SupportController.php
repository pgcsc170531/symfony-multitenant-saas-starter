<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\LandlordTenantRepository;
use App\Repository\SupportTicketRepository;
use App\Security\Ci3SessionBridge;
use App\Security\SessionUser;
use App\Tenancy\TenantContext;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F7.2 — the shop's side of the support desk · /support
 *
 * The business writes, the console answers, in one thread both sides can read.
 * Deliberately not email: an email gets lost in an inbox, cannot show state,
 * and gives the operator no queue. The console's half is /landlord/tickets.
 */
final class SupportController extends AbstractController
{
    private const STRINGS = [
        'support', 'support_lead', 'support_new', 'support_subject', 'support_message',
        'support_send', 'support_no_tickets', 'support_open', 'support_answered',
        'support_closed', 'support_reply', 'support_reply_send', 'support_back',
        'support_you', 'support_platform', 'support_msg_empty', 'support_msg_created',
        'support_msg_replied', 'support_msg_missing', 'support_msg_closed',
        'support_status', 'support_updated', 'support_empty_hint',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly LocaleOverride $locale,
        private readonly Csrf $csrf,
        private readonly Translator $translator,
        private readonly SupportTicketRepository $tickets,
        private readonly LandlordTenantRepository $tenants,
        private readonly TenantContext $tenant,
    ) {
    }

    #[Route('/support', name: 'support', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $tenantRow = $this->tenants->byKey($this->tenant->key());
        $tenantId = (int) ($tenantRow['id'] ?? 0);

        return $this->page($request, $user, 'support/index.html.twig', [
            'tickets' => $tenantId > 0 ? $this->tickets->forTenant($tenantId) : [],
        ]);
    }

    #[Route('/support/ticket/{id}', name: 'support_ticket', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function thread(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $ticket = $this->ownedTicket($id);

        if ($ticket === null) {
            return $this->redirect('/support');
        }

        return $this->page($request, $user, 'support/ticket.html.twig', [
            'ticket' => $ticket,
            'messages' => $this->tickets->messages($id),
        ]);
    }

    #[Route('/support/new', name: 'support_new', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $subject = trim(strip_tags((string) ($input['subject'] ?? '')));
        $body = trim(strip_tags((string) ($input['body'] ?? '')));

        if ($subject === '' || $body === '') {
            return Json::fail($this->translator->t('support_msg_empty', $user->locale), [], Json::BAD_REQUEST);
        }

        $tenantRow = $this->tenants->byKey($this->tenant->key());

        if ($tenantRow === null) {
            return Json::fail($this->translator->t('support_msg_missing', $user->locale), [], Json::NOT_FOUND);
        }

        $id = $this->tickets->open(
            (int) $tenantRow['id'],
            (string) $tenantRow['tenant_key'],
            $subject,
            $body,
            (string) $user->email
        );

        return Json::ok(
            ['ticket_id' => $id],
            $this->translator->t('support_msg_created', $user->locale),
            [],
            '/support/ticket/' . $id
        );
    }

    #[Route('/support/reply', name: 'support_reply', methods: ['POST'])]
    public function reply(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $ticket = $this->ownedTicket((int) ($input['ticket_id'] ?? 0));

        if ($ticket === null) {
            return Json::fail($this->translator->t('support_msg_missing', $user->locale), [], Json::NOT_FOUND);
        }

        $body = trim(strip_tags((string) ($input['body'] ?? '')));

        if ($body === '') {
            return Json::fail($this->translator->t('support_msg_empty', $user->locale), [], Json::BAD_REQUEST);
        }

        $this->tickets->reply((int) $ticket['id'], 'tenant', $body, (string) $user->email);

        return Json::ok(
            ['ticket_id' => (int) $ticket['id']],
            $this->translator->t('support_msg_replied', $user->locale),
            [],
            '/support/ticket/' . (int) $ticket['id']
        );
    }

    /* ---------------------------------------------------------------- helpers */

    /** @return array<string,mixed>|null the ticket, only if it belongs to this shop */
    private function ownedTicket(int $id): ?array
    {
        $ticket = $this->tickets->get($id);

        if ($ticket === null) {
            return null;
        }

        $tenantRow = $this->tenants->byKey($this->tenant->key());

        if ($tenantRow === null || (int) $tenantRow['id'] !== (int) $ticket['tenant_id']) {
            return null;
        }

        return $ticket;
    }

    /** @param array<string,mixed> $extra */
    private function page(Request $request, SessionUser $user, string $template, array $extra): Response
    {
        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('support', $user->locale), 'support', self::STRINGS);
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/support.js';

        $response = $this->render($template, $extra + $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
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

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }
}
