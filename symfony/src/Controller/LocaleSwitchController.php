<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\LegacySessionWriter;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F0.2 — Language switch URL.
 *
 * Port of `LangSwitch::switchLanguage()`. Same URL, same three languages, same
 * default to English for anything else, same "go back where you came from".
 *
 * The language lives in the CI3 session (`site_lang`), so the switch goes
 * through `LegacySessionWriter` like login does — one writer, no second session
 * store. It also works before sign-in, which is what makes the toggle on the
 * login screen independent of the legacy app.
 */
final class LocaleSwitchController extends AbstractController
{
    public function __construct(private readonly LegacySessionWriter $sessions)
    {
    }

    #[Route('/langSwitch/switchLanguage/{language}', name: 'lang_switch', methods: ['GET'])]
    public function switchLanguage(Request $request, string $language): Response
    {
        // CI3 accepted any string and fell back to English; a 404 here would be
        // a behaviour change on a URL that is linked from every screen.
        $language = \in_array($language, Translator::SUPPORTED, true) ? $language : 'english';

        $newId = $this->sessions->setLocale($request, $language);

        $response = $this->redirect($this->returnTo($request));

        if ($newId !== null) {
            $response->headers->setCookie($this->sessions->cookie($newId, $request));
        }

        return $response;
    }

    /**
     * The referrer, but only when it is this host.
     *
     * CI3 redirected to `HTTP_REFERER` unconditionally; an external referrer
     * would turn this into an open redirect. Same-site only, else the front door.
     */
    private function returnTo(Request $request): string
    {
        $referer = (string) $request->headers->get('referer', '');

        if ($referer === '') {
            return '/';
        }

        $host = $request->getSchemeAndHttpHost();

        return str_starts_with($referer, $host . '/') ? $referer : '/';
    }
}