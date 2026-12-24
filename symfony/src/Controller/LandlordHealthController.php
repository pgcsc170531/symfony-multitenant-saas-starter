<?php

declare(strict_types=1);

namespace App\Controller;

use App\Health\ErrorLog;
use App\Http\Csrf;
use App\Security\ConsolePermissions;
use App\Security\LandlordSession;
use App\Tenancy\LandlordGate;
use App\Tenancy\Registry;
use App\Ui\LandlordConsole;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F7.2 — console: system health · /landlord/health
 *
 * The one screen that answers "what is breaking, for whom, since when". Every
 * 5xx the application raised is one row, grouped by fingerprint with a hit
 * counter — so a loop cannot bury the other problems, and an operator can decide
 * whether it needs a fix, a deploy or nothing at all.
 *
 * Read-only on purpose: the console diagnoses, it never edits a business's books.
 */
final class LandlordHealthController extends AbstractController
{
    private const STRINGS = [
        'landlord_health_nav', 'landlord_health_lead', 'landlord_health_problems',
        'landlord_health_hits', 'landlord_health_clean', 'landlord_health_when',
        'landlord_health_route', 'landlord_health_kind', 'landlord_health_what',
        'landlord_health_hits_col', 'landlord_health_how',
        'health_hint_not_found', 'health_hint_refused', 'health_hint_database',
        'health_hint_template', 'health_hint_generic',
        'landlord_health_label', 'landlord_health_registry', 'landlord_health_first',
        'landlord_health_up', 'landlord_health_down',
    ];

    public function __construct(
        private readonly LandlordGate $gate,
        private readonly LandlordSession $consoleSession,
        private readonly ConsolePermissions $permissions,
        private readonly ErrorLog $errors,
        private readonly Registry $registry,
        private readonly LandlordConsole $console,
        private readonly Translator $translator,
        private readonly Csrf $csrf,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
        private readonly string $platformCurrency,
        private readonly string $assetDir,
    ) {
    }

    #[Route('/landlord/health', name: 'landlord_health', methods: ['GET'])]
    public function index(Request $request): Response
    {
        if (!$this->gate->isConsoleHost($request->getHost())) {
            throw $this->createNotFoundException('Unknown host.');
        }

        $operator = $this->consoleSession->operator($request);

        if ($operator === null) {
            return $this->redirect('/landlord/login');
        }

        if (!$this->permissions->allows($operator, 'console.view')) {
            $response = $this->renderConsole($request, $operator, 'forbidden', 'landlord/forbidden.html.twig', []);
            $response->setStatusCode(Response::HTTP_FORBIDDEN);

            return $response;
        }

        $rows = $this->errors->recent(80);

        foreach ($rows as &$row) {
            $row['hint'] = $this->errors->hint((string) $row['kind'], (int) $row['status']);
        }
        unset($row);

        $registryUp = true;

        try {
            $this->registry->landlordConnection()->fetchOne('SELECT 1');
        } catch (\Throwable) {
            $registryUp = false;
        }

        return $this->renderConsole($request, $operator, 'health', 'landlord/health.html.twig', [
            'rows' => $rows,
            'summary' => $this->errors->summary(24),
            'registry_up' => $registryUp,
        ]);
    }

    /** @param array<string,mixed> $vars */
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
