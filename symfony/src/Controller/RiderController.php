<?php

declare(strict_types=1);

namespace App\Controller;

use App\Agency\ShopDeliveryClient;
use App\Http\Json;
use App\Http\RateLimiter;
use App\Repository\AgencyRepository;
use App\Tenancy\TenantContext;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * 10 §7 A3 — the rider's phone page (`/r/{token}` on the agency's host).
 *
 * A rider has no login on the platform (A-Q7). The agency issues ONE magic link
 * for ONE job, with a six-digit code the dispatcher reads out: the link alone
 * opens nothing, the code alone opens nothing. After the code the page shows the
 * job and the three moves the rider can make — picked up, delivered, failed —
 * and each move goes through the same `moveJob()` + partner push the portal
 * uses, so the shop sees exactly what it would have seen from the desk.
 *
 * No session, no CSRF token: there is no signed-in user whose authority could be
 * borrowed, and the token in the URL plus the typed code are the whole gate. A
 * shop host answers 404 here (TenantSubscriber §6).
 */
final class RiderController extends AbstractController
{
    private const STRINGS = [
        'rider_page_title', 'rider_code_title', 'rider_code_hint', 'rider_code_label',
        'rider_code_submit', 'rider_code_wrong', 'rider_expired_title', 'rider_expired_hint',
        'rider_job_title', 'rider_job_pickup', 'rider_job_drop', 'rider_job_fee',
        'rider_job_cash', 'rider_pick', 'rider_deliver', 'rider_fail',
        'rider_status_accepted', 'rider_status_picked', 'rider_status_delivered',
        'rider_status_failed', 'rider_done_delivered', 'rider_done_failed',
        'rider_msg_bad_code', 'rider_msg_status_bad', 'rider_msg_expired',
        'rider_msg_done', 'rider_brand', 'rider_sign_out_hint', 'err_too_many',
    ];

    public function __construct(
        private readonly AgencyRepository $agency,
        private readonly RateLimiter $limiter,
        private readonly ShopDeliveryClient $shopApi,
        private readonly TenantContext $tenant,
        private readonly Translator $translator,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
        #[Autowire('%kernel.project_dir%/public/assets')] private readonly string $assetDir,
    ) {
    }

    #[Route('/r/{token}', name: 'rider_job', methods: ['GET'], requirements: ['token' => '[a-f0-9]{32,64}'])]
    public function job(Request $request, string $token): Response
    {
        $this->agencyHost();

        $delivery = $this->agency->byRiderToken($token);

        if ($delivery === null) {
            return $this->page($request, 'rider/job.html.twig', [
                'token' => $token,
                'expired' => true,
                'delivery' => null,
                'verified' => false,
                'locale' => $this->locale($request),
            ]);
        }

        return $this->page($request, 'rider/job.html.twig', [
            'token' => $token,
            'expired' => false,
            'delivery' => $delivery,
            'verified' => !empty($delivery['rider_verified_at']),
            'locale' => $this->locale($request),
        ]);
    }

    /** The six-digit code the dispatcher read out. */
    #[Route('/api/rider/{token}/verify', name: 'api_rider_verify', methods: ['POST'], requirements: ['token' => '[a-f0-9]{32,64}'])]
    public function verify(Request $request, string $token): JsonResponse
    {
        $this->agencyHost();
        $locale = $this->locale($request);

        // A4 — a six-digit code is a million guesses, which is a script, not a
        // person. Ten tries per link per quarter hour, and a looser cap on the
        // address the tries come from.
        $throttle = $this->throttled($request, 'rider-otp:' . $token, 10, 900, 'rider-otp-ip:');

        if ($throttle !== null) {
            return $throttle;
        }

        $delivery = $this->agency->byRiderToken($token);

        if ($delivery === null) {
            return Json::fail($this->translator->t('rider_msg_expired', $locale), [], Json::NOT_FOUND);
        }

        $otp = (string) ($this->body($request)['otp'] ?? '');

        if (!$this->agency->verifyRiderOtp($delivery, $token, $otp)) {
            return Json::fail($this->translator->t('rider_msg_bad_code', $locale), [], Json::BAD_REQUEST);
        }

        return Json::ok(['verified' => true], $this->translator->t('rider_job_title', $locale));
    }

    /** picked / delivered / failed — the same two writes the portal makes. */
    #[Route('/api/rider/{token}/status', name: 'api_rider_status', methods: ['POST'], requirements: ['token' => '[a-f0-9]{32,64}'])]
    public function status(Request $request, string $token): JsonResponse
    {
        $this->agencyHost();
        $locale = $this->locale($request);

        // A4 — the status endpoint is idempotent, but not free: forty moves per
        // link per ten minutes is a courier's day, the forty-first is a loop.
        $throttle = $this->throttled($request, 'rider-status:' . $token, 40, 600);

        if ($throttle !== null) {
            return $throttle;
        }

        $delivery = $this->agency->byRiderToken($token);

        if ($delivery === null) {
            return Json::fail($this->translator->t('rider_msg_expired', $locale), [], Json::NOT_FOUND);
        }

        if (empty($delivery['rider_verified_at'])) {
            return Json::fail($this->translator->t('rider_msg_bad_code', $locale), [], Json::FORBIDDEN);
        }

        $body = $this->body($request);
        $status = (string) ($body['status'] ?? '');

        if (!\in_array($status, ['picked', 'delivered', 'failed'], true)) {
            return Json::fail($this->translator->t('rider_msg_status_bad', $locale), [], Json::BAD_REQUEST);
        }

        $agencyId = (int) $delivery['agency_tenant_id'];
        $note = (string) ($body['note'] ?? '');

        // The agency's own copy of the job first, then the registry row the shop
        // reads: a missing agency database does not stop the report.
        $this->agency->moveJob($this->agency->tenantDbName($agencyId), (int) $delivery['id'], $status, $note);

        $pushed = $this->shopApi->pushStatus($agencyId, $delivery, $status, $note);

        return Json::ok(
            ['status' => $status, 'shop_notified' => $pushed],
            $this->translator->t('rider_msg_done', $locale)
        );
    }

    /* -------------------------------------------------------------------- helpers */

    /**
     * Count one hit for this door; null means "go on", a 429 means stop.
     *
     * @param string $bucket    what is counted (one link, one address)
     * @param string $ipPrefix  when given, the caller's address is counted too
     */
    private function throttled(Request $request, string $bucket, int $max, int $seconds, string $ipPrefix = ''): ?JsonResponse
    {
        $limit = $this->limiter->hit($bucket, $max, $seconds);

        if ($ipPrefix !== '') {
            // The per-link cap is the guard; this one only stops one address
            // from being a nuisance. A whole crew shares one mobile network, so it
            // gets thirty times the per-link allowance.
            $byIp = $this->limiter->hit($ipPrefix . (string) ($request->getClientIp() ?? ''), $max * 30, $seconds);

            if ($byIp['retry_after'] > $limit['retry_after']) {
                $limit = $byIp;
            }
        }

        if ($limit['allowed']) {
            return null;
        }

        return Json::fail(
            $this->translator->t('err_too_many', $this->locale($request)),
            [],
            Json::TOO_MANY,
            ['retry_after' => $limit['retry_after']]
        );
    }

    /** A rider link lives on the agency's own host and nowhere else. */
    private function agencyHost(): void
    {
        if (!$this->tenant->isResolved() || !$this->tenant->tenant()->isAgency()) {
            throw new NotFoundHttpException('This host serves no rider page.');
        }
    }

    private function locale(Request $request): string
    {
        $lang = (string) $request->query->get('lang', '');

        return \in_array($lang, Translator::SUPPORTED, true) ? $lang : 'english';
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }

    /** @param array<string,mixed> $vars */
    private function page(Request $request, string $template, array $vars): Response
    {
        $locale = (string) $vars['locale'];
        $strings = [];

        foreach (self::STRINGS as $key) {
            $strings[$key] = $this->translator->t($key, $locale);
        }

        $app = ['strings' => $strings];

        return $this->render($template, $vars + [
            't' => $strings,
            'brand' => $this->brand,
            'csrf' => '',
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'css_ver' => $this->version('css/app.css'),
            'js_ver' => $this->version('js/pages/rider.js'),
            'alpine_ver' => $this->version('js/alpine.min.js'),
        ]);
    }

    private function version(string $relative): string
    {
        $mtime = @filemtime($this->assetDir . '/' . ltrim($relative, '/'));

        return $mtime === false ? '0' : (string) $mtime;
    }
}
