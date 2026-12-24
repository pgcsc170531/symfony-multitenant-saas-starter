<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Csrf;
use App\Http\Json;
use App\Repository\SupportTicketRepository;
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
use Symfony\Component\Routing\Attribute\Route;

/**
 * F7.2 — console: support tickets · /landlord/tickets
 *
 * The platform's half of the support desk. A business writes from /support, the
 * operator answers here, and the state follows who spoke last — so the list
 * opens on what is waiting for us, not on everything ever said.
 */
final class LandlordTicketController extends AbstractController
{
    private const STRINGS = [
        'landlord_support', 'landlord_support_lead', 'landlord_support_none',
        'landlord_support_reply', 'landlord_support_send', 'landlord_support_close',
        'landlord_support_closed', 'landlord_support_status', 'landlord_support_you',
        'landlord_support_shop', 'landlord_support_msg_empty', 'landlord_support_msg_sent',
        'landlord_support_msg_missing', 'landlord_support_back', 'support_open',
        'support_answered', 'support_closed', 'landlord_support_updated',
    ];

    public function __construct(
        private readonly LandlordGate $gate,
        private readonly LandlordSession $consoleSession,
        private readonly ConsolePermissions $permissions,
        private readonly SupportTicketRepository $tickets,
        private readonly LandlordConsole $console,
        private readonly Translator $translator,
        private readonly Csrf $csrf,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
        private readonly string $platformCurrency,
        private readonly string $assetDir,
    ) {
    }

    #[Route('/landlord/tickets', name: 'landlord_tickets', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $guard = $this->guard($request);

        if ($guard instanceof Response) {
            return $guard;
        }

        $status = trim((string) $request->query->get('status', ''));

        if (!\in_array($status, SupportTicketRepository::STATUSES, true)) {
            $status = '';
        }

        return $this->renderConsole($request, $guard, 'tickets', 'landlord/tickets.html.twig', [
            'rows' => $this->tickets->forConsole($status),
            'status' => $status,
            'statuses' => SupportTicketRepository::STATUSES,
            'waiting' => $this->tickets->waitingCount(),
        ]);
    }

    #[Route('/landlord/ticket/{id}', name: 'landlord_ticket', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function thread(Request $request, int $id): Response
    {
        $guard = $this->guard($request);

        if ($guard instanceof Response) {
            return $guard;
        }

        $ticket = $this->tickets->get($id);

        if ($ticket === null) {
            throw $this->createNotFoundException('That ticket does not exist.');
        }

        return $this->renderConsole($request, $guard, 'tickets', 'landlord/ticket.html.twig', [
            'ticket' => $ticket,
            'messages' => $this->tickets->messages($id),
        ]);
    }

    #[Route('/landlord/ticket/reply', name: 'landlord_ticket_reply', methods: ['POST'])]
    public function reply(Request $request): JsonResponse
    {
        $guard = $this->guard($request, true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $input = $this->body($request);
        $ticket = $this->tickets->get((int) ($input['ticket_id'] ?? 0));

        if ($ticket === null) {
            return Json::fail($this->line('landlord_support_msg_missing'), [], Json::NOT_FOUND);
        }

        if ((string) $ticket['status'] === 'closed') {
            return Json::fail($this->line('landlord_support_closed'), [], Json::CONFLICT);
        }

        $body = trim(strip_tags((string) ($input['body'] ?? '')));

        if ($body === '') {
            return Json::fail($this->line('landlord_support_msg_empty'), [], Json::BAD_REQUEST);
        }

        $this->tickets->reply((int) $ticket['id'], 'console', $body, (string) ($guard['email'] ?? ''));

        return Json::ok(
            ['ticket_id' => (int) $ticket['id']],
            $this->line('landlord_support_msg_sent'),
            [],
            '/landlord/ticket/' . (int) $ticket['id']
        );
    }

    #[Route('/landlord/ticket/close', name: 'landlord_ticket_close', methods: ['POST'])]
    public function close(Request $request): JsonResponse
    {
        $guard = $this->guard($request, true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $input = $this->body($request);
        $ticket = $this->tickets->get((int) ($input['ticket_id'] ?? 0));

        if ($ticket === null) {
            return Json::fail($this->line('landlord_support_msg_missing'), [], Json::NOT_FOUND);
        }

        $this->tickets->close((int) $ticket['id']);

        return Json::ok(
            ['ticket_id' => (int) $ticket['id']],
            $this->line('landlord_support_closed'),
            [],
            '/landlord/ticket/' . (int) $ticket['id']
        );
    }

    /* ---------------------------------------------------------------- helpers */

    /** @return array<string,mixed>|Response */
    private function guard(Request $request, bool $json = false): array|Response
    {
        if (!$this->gate->isConsoleHost($request->getHost())) {
            throw $this->createNotFoundException('Unknown host.');
        }

        $operator = $this->consoleSession->operator($request);

        if ($operator === null) {
            return $json
                ? Json::fail($this->line('landlord_msg_signed_out'), [], Json::UNAUTHENTICATED)
                : $this->redirect('/landlord/login');
        }

        if (!$this->permissions->allows($operator, 'console.view')) {
            if ($json) {
                return Json::fail($this->line('landlord_msg_forbidden'), [], Json::FORBIDDEN);
            }

            $response = $this->renderConsole($request, $operator, 'forbidden', 'landlord/forbidden.html.twig', []);
            $response->setStatusCode(Response::HTTP_FORBIDDEN);

            return $response;
        }

        return $operator;
    }

    private function line(string $key): string
    {
        return $this->translator->t($key, 'english');
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }

    /** @param array<string,mixed> $operator @param array<string,mixed> $vars */
    private function renderConsole(Request $request, array $operator, string $page, string $template, array $vars): Response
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

    private function version(string $relative): string
    {
        $path = $this->assetDir . '/' . ltrim($relative, '/');
        $mtime = @filemtime($path);

        return $mtime === false ? '0' : (string) $mtime;
    }
}
