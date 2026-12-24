<?php

namespace App\Controller;

use App\Migration\LegacyRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The last resort: a screen Symfony does not own yet.
 *
 * The rail is CodeIgniter's rail, so during the migration it links to screens that
 * still live there. Rather than dead-end a cashier on a 404, a GET for a path the
 * legacy app DOES serve is handed to the legacy app — and anything else is a plain
 * 404, because inventing a page that pretends to exist is worse.
 *
 * Deliberately narrow:
 *   • GET only. A write must never be silently moved to another application.
 *   • Only paths listed in `config/parity.yml` (the file the parity gate keeps
 *     true), so a typo is still a 404 rather than a redirect loop.
 *   • Off when `SP_LEGACY_URL` is empty — in production there is one host and it
 *     owns every route, which is the whole point of the migration.
 */
final class LegacyFallbackController extends AbstractController
{
    public function __construct(
        private readonly LegacyRoutes $legacyRoutes,
        private readonly ?string $legacyUrl,
    ) {
    }

    #[Route('/{path}', name: 'legacy_fallback', requirements: ['path' => '.+'], priority: -100, methods: ['GET'])]
    public function fallback(Request $request, string $path): Response
    {
        $base = rtrim((string) $this->legacyUrl, '/');

        if ($base === '' || !$this->legacyRoutes->owns($path)) {
            throw $this->createNotFoundException('That screen does not exist yet.');
        }

        $query = $request->getQueryString();

        $target = $base . '/' . ltrim($path, '/') . ($query !== null ? '?' . $query : '');

        return $this->redirect($target);
    }
}
