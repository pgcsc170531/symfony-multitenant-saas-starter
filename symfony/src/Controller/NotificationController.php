<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\DailyReportRepository;
use App\Repository\NotificationRepository;
use App\Security\Ci3SessionBridge;
use App\Security\SessionUser;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F5.3 — Notifications (notification centre + bell feed).
 *
 * Port of `application/controllers/Notification.php`. The list and the bell
 * read the same `notifications` table; the first activity of a new day lazily
 * compiles yesterday's end-of-day summary and raises the low-stock and
 * high-expense alerts, exactly as the legacy `ensure_eod()` did. No cron is
 * required.
 */
final class NotificationController extends AbstractController
{
    private const STRINGS = [
        'business_notifications', 'mark_all_read', 'notifications', 'view',
        'no_records', 'loading',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly NotificationRepository $notifications,
        private readonly DailyReportRepository $reports,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
    ) {
    }

    #[Route('/notification', name: 'notification', methods: ['GET'])]
    #[Route('/notification/index', name: 'notification_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $this->ensureEod();

        $rows = $this->notifications->feed((int) $user->id, 100);

        foreach ($rows as &$row) {
            $raw = (string) ($row['created_datetime'] ?? '');
            $ts = $raw === '' ? false : strtotime($raw);
            $row['shown_date'] = $ts === false ? '' : date('d M Y, h:i A', $ts);
            $row['is_read'] = (int) ($row['is_read'] ?? 0);
        }
        unset($row);

        $token = $this->csrf->token($request);
        $data = $this->shell($user, $token);

        $response = $this->render('notification/index.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $rows,
            'unread' => $this->notifications->unreadCount((int) $user->id),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /** Chronological feed for the bell dropdown. */
    #[Route('/api/notifications', name: 'api_notifications_feed', methods: ['GET'])]
    public function feed(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $this->unauthJson();
        }

        $this->ensureEod();

        $rows = $this->notifications->feed((int) $user->id, 20);
        $out = [];

        foreach ($rows as $r) {
            $out[] = [
                'id' => (int) $r['id'],
                'type' => (string) $r['type'],
                'title' => (string) $r['title'],
                'message' => (string) ($r['message'] ?? ''),
                'link' => (string) ($r['link'] ?? ''),
                'is_read' => (int) ($r['is_read'] ?? 0),
                'created_datetime' => (string) ($r['created_datetime'] ?? ''),
            ];
        }

        return Json::ok([
            'notifications' => $out,
            'unread' => $this->notifications->unreadCount((int) $user->id),
        ], 'ok');
    }

    /** Unread counter for the bell badge. */
    #[Route('/api/notifications/unread', name: 'api_notifications_unread', methods: ['GET'])]
    public function count(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $this->unauthJson();
        }

        $compiled = $this->ensureEod();

        return Json::ok([
            'unread' => $this->notifications->unreadCount((int) $user->id),
            'compiled' => $compiled,
        ], 'ok');
    }

    /** Mark one notification as read. */
    #[Route(
        '/api/notifications/{id}/read',
        name: 'api_notifications_read',
        methods: ['POST'],
        requirements: ['id' => '\d+']
    )]
    public function read(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $this->unauthJson();
        }

        $this->csrf->assert($request);
        $this->notifications->markRead($id, (int) $user->id);

        return Json::ok([
            'unread' => $this->notifications->unreadCount((int) $user->id),
        ], 'ok');
    }

    /** Mark every visible notification as read. */
    #[Route('/api/notifications/read-all', name: 'api_notifications_read_all', methods: ['POST'])]
    public function readAll(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $this->unauthJson();
        }

        $this->csrf->assert($request);
        $this->notifications->markAllRead((int) $user->id);

        return Json::ok([
            'unread' => $this->notifications->unreadCount((int) $user->id),
        ], 'ok');
    }

    /**
     * Legacy anchor destination: `/notification/mark_all_read` redirects back
     * to the list, or answers JSON when called with the AJAX header.
     */
    #[Route('/notification/mark_all_read', name: 'notification_mark_all_read', methods: ['GET', 'POST'])]
    public function legacyMarkAllRead(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $request->isXmlHttpRequest() ? $this->unauthJson() : $user;
        }

        $this->notifications->markAllRead((int) $user->id);

        if ($request->isXmlHttpRequest()) {
            return Json::ok([
                'unread' => $this->notifications->unreadCount((int) $user->id),
            ], 'ok');
        }

        return $this->redirect('/notification');
    }

    /** System endpoint: generate today's alerts + end-of-day wrap-up. */
    #[Route('/api/notifications/generate', name: 'api_notifications_generate', methods: ['GET', 'POST'])]
    public function generate(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $this->unauthJson();
        }

        $date = date('Y-m-d');
        $report = $this->reports->ensure($date, 0);

        $this->notifications->generateLowStockAlerts();
        $this->notifications->generateHighExpenseAlerts();

        if ($report !== null && !$this->notifications->eodExistsToday()) {
            $this->notifications->add(
                null,
                'eod',
                'End of day: ' . $date,
                $this->reportMessage($report),
                '/dailyreport/view?date=' . $date . '&outlet_id=0'
            );
        }

        return Json::ok(['generated' => true], 'ok');
    }

    /* ------------------------------------------------------------------ internals */

    /**
     * Lazy end-of-day: compile yesterday's report once and queue the EOD
     * notification plus threshold alerts. Returns true when this call did the
     * wrap-up, false when it was already queued.
     */
    private function ensureEod(): bool
    {
        $yesterday = date('Y-m-d', strtotime('-1 day'));

        if ($this->notifications->eodExistsFor($yesterday)) {
            return false;
        }

        $report = $this->reports->ensure($yesterday, 0);

        $this->notifications->generateLowStockAlerts();
        $this->notifications->generateHighExpenseAlerts();

        if ($report !== null && !$this->notifications->eodExistsFor($yesterday)) {
            $this->notifications->add(
                null,
                'eod',
                'End of day: ' . $yesterday,
                $this->reportMessage($report),
                '/dailyreport/view?date=' . $yesterday . '&outlet_id=0'
            );
        }

        return true;
    }

    /** @param array<string,mixed> $report */
    private function reportMessage(array $report): string
    {
        return 'Sales ' . number_format((float) ($report['total_sales'] ?? 0), 2)
            . ', Stock-in ' . number_format((float) ($report['total_stock_in'] ?? 0), 2)
            . ', Expenses ' . number_format((float) ($report['total_expenses'] ?? 0), 2) . '.';
    }

    private function requireUser(Request $request): SessionUser|Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        return $this->locale->apply($user, $request);
    }

    private function unauthJson(): Response
    {
        return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
    }

    /** @return array<string,mixed> */
    private function shell(SessionUser $user, string $token): array
    {
        $data = $this->payload->shell(
            $user,
            $this->translator->t('business_notifications', $user->locale),
            'notification',
            self::STRINGS
        );
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/notifications.js';

        return $data;
    }
}