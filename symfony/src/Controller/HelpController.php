<?php

declare(strict_types=1);

namespace App\Controller;

use App\Help\Manual;
use App\Help\MarkdownLite;
use App\Http\AppPayload;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F0.3 — the in-app manual.
 *
 * Port of `application/controllers/Help.php`. Same two URLs, same Markdown
 * source, same front-matter rules, same 403 for a page the role may not read.
 *
 * One deliberate difference: the legacy app remembered `?from=` in the session
 * so "Back to the app" survived several manual pages. This port carries `from`
 * in the links instead. A read-only manual has no business writing session data,
 * and the URL is now shareable/printable with its return target intact.
 */
final class HelpController extends AbstractController
{
    /** Strings the manual chrome prints. */
    private const STRINGS = [
        'help_centre', 'help_playbooks', 'help_screens', 'help_back_to_app',
        'help_print', 'help_search_placeholder', 'help_empty_index',
        'help_results_for', 'help_no_results', 'help_footer_hint',
        'help_fallback_note', 'help_not_allowed',
        // the one-entry rail an agency host keeps on the manual
        'agency_title',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly Manual $manual,
        private readonly MarkdownLite $markdown,
        private readonly Permissions $permissions,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly \App\Tenancy\TenantContext $tenant,
    ) {
    }

    /* ------------------------------------------------------------------ screens */

    #[Route('/help', name: 'help_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);
        $from = $this->returnTo($request);
        $q = trim((string) $request->query->get('q', ''));

        // The ? icon passes the current screen; land on its guide, not the index.
        if ($q === '' && $from !== '') {
            $slug = $this->manual->slugForRoute($from, $user->locale);

            if ($slug !== 'index') {
                return $this->redirect($this->helpUrl($slug, $from));
            }
        }

        $html = '';

        if ($q === '') {
            foreach ($this->manual->index($user->locale) as $page) {
                if ($page['kind'] === 'home') {
                    $html = $this->renderMarkdown($this->manual->read((string) $page['file']), $from);
                    break;
                }
            }
        }

        return $this->renderHelp('help/index.html.twig', $user, null, [
            'html' => $html,
            'q' => $q,
            'hits' => $q === '' ? [] : $this->manual->search($q, $user->locale, $user, $this->permissions),
            'from' => $from,
        ]);
    }

    #[Route('/help/{slug}', name: 'help_page', methods: ['GET'], requirements: ['slug' => '[a-z0-9\-]+'])]
    public function page(Request $request, string $slug): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);
        $from = $this->returnTo($request);
        $pages = $this->manual->index($user->locale);

        if (!isset($pages[$slug])) {
            // Unknown page: the icon must always land somewhere useful.
            return $this->redirect($this->helpUrl('', $from));
        }

        $page = $pages[$slug];

        if (!$this->manual->can($page, $user, $this->permissions)) {
            return $this->renderHelp('help/page.html.twig', $user, null, [
                'html' => '',
                'q' => '',
                'hits' => [],
                'from' => $from,
                'notAllowed' => true,
            ], 403);
        }

        $html = $this->renderMarkdown($this->manual->read((string) $page['file']), $from);

        return $this->renderHelp('help/page.html.twig', $user, $page, [
            'html' => $html,
            'q' => '',
            'hits' => [],
            'from' => $from,
        ]);
    }

    /* -------------------------------------------------------------------- helpers */

    /**
     * @param array<string,mixed> $page
     * @param array<string,mixed> $extra
     */
    private function renderHelp(string $template, SessionUser $user, ?array $page, array $extra, int $status = 200): Response
    {
        $title = $page !== null
            ? (string) $page['title']
            : $this->translator->t(!empty($extra['notAllowed']) ? 'help_not_allowed' : 'help_centre', $user->locale);

        $data = $this->payload->shell($user, 'help', 'help', self::STRINGS);
        $data['title'] = $title;

        // 10 §6 — an agency has ONE screen: the shop's rail would be a list of
        // doors that answer 404 on its host, so the manual keeps the same
        // one-entry rail the portal has.
        if ($this->tenant->isResolved() && $this->tenant->tenant()->isAgency()) {
            $data['nav'] = [[
                'type' => 'link',
                'key' => 'agency_home',
                'href' => '/agency',
                'labelKey' => 'agency_title',
                'visible' => true,
            ]];
        }

        // What the Alpine shell needs: the rail nav, strings and direction.
        // Encoded BEFORE the manual variables, so no server path or article body
        // is shipped to the browser (the article is already in the markup).
        $appJson = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $data += [
            'page' => $page,
            'html' => $extra['html'],
            'q' => $extra['q'],
            'hits' => $extra['hits'],
            // `nav` is the shell's rail. The manual has its own contents.
            'manual_nav' => $this->manual->nav($user->locale, $user, $this->permissions),
            'from' => $extra['from'],
            'back' => $extra['from'] !== '' ? $extra['from'] : '/dashboard',
            'manual_title' => $title,
            'not_allowed' => !empty($extra['notAllowed']),
            'app_json' => $appJson,
        ];

        $response = $this->render($template, $data);

        if ($status !== 200) {
            $response->setStatusCode($status);
        }

        return $response;
    }

    /** Markdown → HTML, with manual cross-links made absolute and `from` kept. */
    private function renderMarkdown(string $raw, string $from): string
    {
        [, $body] = MarkdownLite::splitFrontMatter($raw);

        $html = $this->markdown->toHtml($body);

        // A relative href would resolve against /help/ in the browser.
        $html = str_replace('href="help/', 'href="/help/', $html);

        if ($from !== '') {
            $html = (string) preg_replace_callback(
                '~href="/help/([a-z0-9\-]+)"~i',
                static fn (array $m): string => 'href="/help/' . $m[1] . '?from=' . rawurlencode($from),
                $html
            );
        }

        return $html;
    }

    private function helpUrl(string $slug, string $from): string
    {
        $url = $slug === '' ? '/help' : '/help/' . rawurlencode($slug);

        return $from === '' ? $url : $url . '?from=' . rawurlencode($from);
    }

    /**
     * Where "back to the app" points: `?from=`, the screen the ? icon passed.
     *
     * Only the path is kept, and never a /help path — the button must leave the
     * manual. This is also the open-redirect guard the legacy code applied.
     *
     * Deliberately no Referer fallback: a direct visit to /help must show the
     * Help Centre, not whichever screen the browser happened to come from.
     */
    private function returnTo(Request $request): string
    {
        $from = trim((string) $request->query->get('from', ''));

        if ($from === '') {
            return '';
        }

        $path = parse_url($from, PHP_URL_PATH);

        if (!\is_string($path) || $path === '' || str_starts_with($path, '/help')) {
            return '';
        }

        $host = parse_url($from, PHP_URL_HOST);

        if (\is_string($host) && $host !== '' && strcasecmp($host, $request->getHost()) !== 0) {
            return '';
        }

        return $path;
    }
}