<?php

namespace App\Ui;

use App\Security\SessionUser;
use Symfony\Component\HttpFoundation\Request;

/**
 * `?lang=french` on any screen — one implementation, every screen.
 *
 * The authoritative language is the CI3 session (`site_lang`), switched from the
 * header dropdown. This override exists because the migration needs to *check* all
 * three languages (and Arabic's RTL) on a screen that the Symfony app has taken
 * over before login has moved across.
 *
 * It changes nothing that is stored: the next request without the parameter is back
 * on the session's language.
 */
final class LocaleOverride
{
    public function apply(SessionUser $user, Request $request): SessionUser
    {
        $lang = $request->query->get('lang');

        if (!\is_string($lang) || !\in_array($lang, Translator::SUPPORTED, true) || $lang === $user->locale) {
            return $user;
        }

        return new SessionUser(
            $user->id,
            $user->email,
            $user->role,
            $user->outlet,
            $user->name,
            $lang,
            $user->sessionId,
        );
    }
}
