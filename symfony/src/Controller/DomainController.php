<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domains\DomainErrorText;
use App\Domains\DomainVerifier;
use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\TenantDomainRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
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
 * 08 — the business's own hostnames (Settings → Domains).
 *
 * A shop always has its platform address (`<key>.<base>`). This screen is how
 * it puts its **own** domain on top of it, without an operator: type the
 * domain, read the one DNS record to create, press **Check now**, and pick
 * which address is the main one.
 *
 * A domain is `pending` until it answers — and a pending host is a 404, never a
 * half-working shop (`Registry::byHost` only resolves `active` rows).
 */
final class DomainController extends AbstractController
{
    private const STRINGS = [
        'domains', 'domains_hint', 'domain_add', 'domain_add_hint', 'domain_address',
        'domain_platform', 'domain_platform_hint', 'domain_custom', 'domain_status',
        'domain_primary', 'domain_make_primary', 'domain_check', 'domain_checking',
        'domain_checked', 'domain_pending', 'domain_verified', 'domain_active',
        'domain_failed', 'domain_dns', 'domain_dns_hint', 'domain_record_type',
        'domain_record_name', 'domain_record_value', 'domain_copy', 'domain_copied',
        'domain_empty', 'domain_last_checked', 'domain_error',
        'domain_msg_added', 'domain_msg_exists', 'domain_msg_invalid', 'domain_msg_platform',
        'domain_msg_taken', 'domain_msg_primary', 'domain_msg_not_found',
        'domain_msg_ok', 'domain_msg_not_yet', 'domain_msg_points_to', 'domain_msg_other_ip',
        'domain_msg_agency',
        // 08 §6 (D2) — the certificate that is issued for them.
        'domain_ssl_issued', 'domain_ssl_pending', 'domain_ssl_failed', 'domain_ssl_none',
        'domain_ssl_hint',
        'domain_msg_not_found_dns', 'err_forbidden', 'err_session', 'save',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly TenantDomainRepository $domains,
        private readonly DomainVerifier $verifier,
        private readonly TenantContext $tenant,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
    ) {
    }

    /* ------------------------------------------------------------------ screen */

    #[Route('/setting/domains', name: 'setting_domains', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'settings.business_profile')) {
            return $this->forbidden();
        }

        $tenantId = $this->tenantId();
        $key = $this->tenant->key();
        $platformIps = $this->domains->platformAddresses();
        $token = $this->csrf->token($request);

        $data = $this->payload->shell($user, 'domains', 'domains', self::STRINGS);
        $app = $data + ['csrf' => $token, 'pageJs' => '/assets/js/pages/domains.js'];

        $rows = [];

        foreach ($this->domains->forTenant($tenantId) as $row) {
            $row['instructions'] = $this->domains->instructions($row, $key, $platformIps);
            $row['is_platform'] = (string) $row['host'] === $this->verifier->platformHost($key);

            // 08 §5 (D3) — what the verifier saw, in the owner's language. The
            // column holds a code; a code on the screen is a support ticket.
            $row['error_text'] = $row['last_error'] === null
                ? ''
                : $this->verifierMessage((string) $row['last_error'], $user->locale);

            // The platform address is shown once, at the top of the screen, as a
            // fact — this list is the owner's OWN hostnames.
            if (!$row['is_platform']) {
                $rows[] = $row;
            }
        }

        $response = $this->render('setting/domains.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'domains' => $rows,
            'platform_host' => $this->verifier->platformHost($key),
            'locale' => $user->locale,
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* ------------------------------------------------------------------- write */

    #[Route('/api/domains', name: 'api_domains_add', methods: ['POST'])]
    public function add(Request $request): JsonResponse
    {
        $gate = $this->writeGate($request);

        if ($gate instanceof JsonResponse) {
            return $gate;
        }

        $this->csrf->assert($request);

        $host = (string) ($this->body($request)['host'] ?? '');
        $result = $this->domains->add($this->tenantId(), $host);

        if (!$result['ok']) {
            $key = match ($result['reason']) {
                'invalid' => 'domain_msg_invalid',
                'platform' => 'domain_msg_platform',
                'taken' => 'domain_msg_taken',
                'agency' => 'domain_msg_agency',
                default => 'domain_msg_invalid',
            };

            return Json::fail(
                $this->translator->t($key, $gate->locale),
                [],
                $result['reason'] === 'taken' ? Json::CONFLICT : Json::BAD_REQUEST
            );
        }

        $domain = $result['domain'];

        return Json::ok(
            [
                'id' => (int) $domain['id'],
                'host' => (string) $domain['host'],
                'status' => (string) $domain['status'],
                'instructions' => $this->domains->instructions($domain, $this->tenant->key(), $this->domains->platformAddresses()),
            ],
            $this->translator->t($result['reason'] === 'exists' ? 'domain_msg_exists' : 'domain_msg_added', $gate->locale)
        );
    }

    /**
     * Check the DNS right now, instead of waiting for `app:domains:verify`.
     *
     * The answer carries what the verifier saw in plain words: "points to
     * …, not …" is the sentence that turns a support call into a fix.
     */
    #[Route('/api/domains/{id}/check', name: 'api_domains_check', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function check(Request $request, int $id): JsonResponse
    {
        $gate = $this->writeGate($request);

        if ($gate instanceof JsonResponse) {
            return $gate;
        }

        $this->csrf->assert($request);
        $domain = $this->ownedDomain($id);

        if ($domain === null) {
            return Json::fail($this->translator->t('domain_msg_not_found', $gate->locale), [], Json::NOT_FOUND);
        }

        $result = $this->verifier->verify($domain, $this->tenant->key());

        $message = $result['ok']
            ? $this->translator->t('domain_msg_ok', $gate->locale)
            : $this->verifierMessage((string) $result['error'], $gate->locale);

        return Json::ok(
            [
                'id' => $id,
                'status' => $result['status'],
                'ok' => $result['ok'],
                'message' => $message,
            ],
            $message
        );
    }

    /**
     * 08 §6 — the on-demand TLS ask.
     *
     * Caddy calls this *before* it asks Let's Encrypt for a certificate:
     *   200 → issue for this hostname
     *   404 → never issue
     *
     * It is the only public door on the domains surface, so it is answered
     * without a session and with no more information than a yes/no: a hostname
     * is already public the moment it resolves, and a "no" says nothing about
     * who owns what. The rule lives in `isAllowedForCertificate()` — verified or
     * active, never a platform subdomain, never an agency.
     */
    #[Route('/api/domains/allowed', name: 'api_domains_allowed', methods: ['GET'])]
    public function allowed(Request $request): JsonResponse
    {
        $host = (string) $request->query->get('domain', '');

        if (!$this->domains->isAllowedForCertificate($host)) {
            return Json::fail('No certificate is issued for that hostname.', [], Json::NOT_FOUND);
        }

        return Json::ok(['domain' => TenantDomainRepository::normalise($host)]);
    }

    #[Route('/api/domains/{id}/primary', name: 'api_domains_primary', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function primary(Request $request, int $id): JsonResponse
    {
        $gate = $this->writeGate($request);

        if ($gate instanceof JsonResponse) {
            return $gate;
        }

        $this->csrf->assert($request);

        if (!$this->domains->makePrimary($this->tenantId(), $id)) {
            return Json::fail($this->translator->t('domain_msg_not_found', $gate->locale), [], Json::NOT_FOUND);
        }

        return Json::ok(['id' => $id], $this->translator->t('domain_msg_primary', $gate->locale));
    }

    /* ------------------------------------------------------------------ helpers */

    private function tenantId(): int
    {
        $registry = $this->domains->tenantIdByKey($this->tenant->key());

        return $registry;
    }

    /** @return array<string,mixed>|null */
    private function ownedDomain(int $id): ?array
    {
        $domain = $this->domains->byId($id);

        if ($domain === null || (int) $domain['tenant_id'] !== $this->tenantId()) {
            return null;
        }

        return $domain;
    }

    /** The verifier's code as the sentence the owner reads (08 §5, D3). */
    private function verifierMessage(string $error, string $locale): string
    {
        $text = DomainErrorText::fromCode($error);

        return strtr($this->translator->t($text['key'], $locale), $text['vars']);
    }

    private function writeGate(Request $request): SessionUser|JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.business_profile')) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        return $this->locale->apply($user, $request);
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
}
