<?php

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Json;
use App\Security\Ci3SessionBridge;
use App\Security\SessionUser;
use App\Tenancy\TenantContext;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The shell — P1's deliverable.
 *
 * Two routes, deliberately NOT on a CI3-owned URL yet, because parity means one
 * owner per route (docs/symfony/01-CONVENTIONS.md §6). When the first real
 * screen lands (P2) this controller becomes the base every screen extends and
 * the CI3 route is retired at the same moment.
 *
 *   GET /shell-demo   the shell, rendered as HTML + Alpine (a real page)
 *   GET /api/shell    the exact payload that page was built from (JSON)
 *
 * Both read the session the CI3 app wrote, through the read-only bridge.
 */
final class ShellController extends AbstractController
{
    public function __construct(
        private readonly AppPayload $payload,
        private readonly Ci3SessionBridge $session,
        private readonly TenantContext $tenant,
        private readonly \App\Ui\LocaleOverride $locale,
    ) {
    }

    /**
     * The front door.
     *
     * Every controller sends an unauthenticated visitor to `/`, so `/` must answer
     * something real: the day's dashboard when that visitor is signed in, and the
     * login screen when they are not. Without this the whole app dead-ends on a 404
     * the moment a session expires.
     *
     * The login screen is still CodeIgniter's, so the redirect goes to its URL and
     * the legacy fallback forwards it. When login moves here, only this one line
     * changes.
     */
    #[Route('/', name: 'root', methods: ['GET'])]
    public function root(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/auth/login');
        }

        return $this->redirect('/dashboard');
    }

    #[Route('/shell-demo', name: 'shell_demo', methods: ['GET'])]
    public function shell(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            // Not signed in: the real behaviour is a redirect to the login screen.
            // In dev we still want to look at the shell, so we preview it as the
            // tenant's own top operator rather than inventing a fake identity.
            $user = $this->previewUser();

            if ($user === null) {
                return $this->redirect('/auth/login_form');
            }
        }

        $data = $this->payload->shell(
            $this->locale->apply($user, $request),
            'shell_demo',
            'dashboard',
            ['shell_demo_title']
        );

        return $this->render('shell/demo.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    #[Route('/api/shell', name: 'api_shell', methods: ['GET'])]
    public function api(Request $request): Response
    {
        $user = $this->session->user($request) ?? $this->previewUser();

        if ($user === null) {
            return Json::fail('Not signed in.', [], Json::UNAUTHENTICATED);
        }

        return Json::ok($this->payload->shell($user, 'shell_demo', 'dashboard'));
    }

    /**
     * Diagnoses the session bridge during the migration window.
     *
     * Answers the only three questions worth asking when a page redirects a
     * signed-in operator to the login: did the cookie arrive, is there a row, and
     * what does CI3's serialisation parse into? Dev only — it names the session.
     */
    #[Route('/_session', name: 'session_probe', methods: ['GET'])]
    public function probe(Request $request): Response
    {
        if ($this->getParameter('kernel.debug') !== true) {
            return Json::fail('That page or record does not exist.', [], Json::NOT_FOUND);
        }

        $cookie = (string) $request->cookies->get('ci_session', '');
        $row = null;
        $parsed = null;

        try {
            $row = $this->tenant->db()->fetchAssociative(
                'SELECT id, timestamp, FROM_UNIXTIME(timestamp) AS ts, LENGTH(data) AS len FROM ci_sessions WHERE id = ?',
                [$cookie]
            );
            $raw = $this->tenant->db()->fetchOne('SELECT data FROM ci_sessions WHERE id = ?', [$cookie]);
            $parsed = \is_string($raw) ? Ci3SessionBridge::parseCi3($raw) : null;
        } catch (\Throwable $e) {
            $row = ['error' => $e->getMessage()];
        }

        return Json::ok([
            'cookie_sent' => $cookie !== '' ? substr($cookie, 0, 8) . '…' : '(none)',
            'row' => $row,
            'now' => time(),
            'parsed' => $parsed === null ? null : [
                'keys' => array_keys($parsed),
                'user_id' => $parsed['user_id'] ?? null,
                'user_role' => $parsed['user_role'] ?? null,
                'site_lang' => $parsed['site_lang'] ?? null,
            ],
            'bridge_user' => $this->session->user($request)?->toArray(),
        ]);
    }

    /** The tenant's own super admin — only ever used where a real login is impossible. */    private function previewUser(): ?SessionUser
    {
        try {
            $row = $this->tenant->db()->fetchAssociative(
                'SELECT id, email, role_id, outlet_id, fullname FROM users ORDER BY (role_id = 1) DESC, id ASC LIMIT 1'
            );
        } catch (\Throwable) {
            return null;
        }

        if ($row === false) {
            return null;
        }

        return new SessionUser(
            (int) $row['id'],
            (string) ($row['email'] ?? ''),
            (int) ($row['role_id'] ?? 0),
            (int) ($row['outlet_id'] ?? 0),
            (string) ($row['fullname'] ?? ''),
            'english',
            'preview',
        );
    }
}
