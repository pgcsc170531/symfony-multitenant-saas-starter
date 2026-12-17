<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\RestaurantRepository;
use App\Repository\SettingRepository;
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
 * F5.5 — Restaurant running cost.
 *
 * Port of `application/controllers/Restaurant.php`: "Cost the day, not the
 * plate." One sheet per outlet/day, each line a category (the category is the
 * item), unique for the day; the report shows what the period cost to cook, what
 * came back and what was left. Every figure comes from
 * `RestaurantRepository`, the mirror of the `Constant_model` restaurant section.
 */
final class RestaurantController extends AbstractController
{
    private const STRINGS = [
        'restaurant', 'running_cost', 'running_cost_hint', 'running_cost_item',
        'running_cost_unitemised', 'running_cost_today', 'running_cost_month',
        'running_cost_report', 'amount', 'date', 'save', 'clear', 'total',
        'sales', 'margin', 'margin_percent', 'running_cost_not_entered',
        'running_cost_entered', 'outlet', 'category',
        'running_cost_days_entered', 'view_report', 'running_cost_confirm_clear',
        'cancel', 'delete', 'running_cost_no_categories',
        'running_cost_expense_warning', 'expenses', 'today_sales',
        'no_match_found', 'running_cost_find', 'running_cost_search_placeholder',
        'running_cost_empty_hint', 'running_cost_saved', 'running_cost_cleared',
        'running_cost_failed', 'restaurant_no_outlet', 'running_cost_no_outlet',
        'running_cost_no_data', 'running_cost_by_category',
        'running_cost_by_day', 'running_cost_days_missing', 'restaurant_food',
        'return_order', 'net_sales', 'overheads', 'net_profit', 'from', 'to',
        'share', 'apply', 'open_sheet', 'loading', 'close',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly RestaurantRepository $restaurant,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
    ) {
    }

    #[Route('/restaurant', name: 'restaurant_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->allowed($user)) {
            return $this->redirect('/dashboard');
        }

        return $this->redirect('/restaurant/running_cost');
    }

    #[Route('/restaurant/running_cost', name: 'restaurant_running_cost', methods: ['GET'])]
    public function runningCost(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->allowed($user)) {
            return $this->redirect('/dashboard');
        }

        $outletId = $this->restaurant->outletFor($user, (int) $request->query->get('outlet', '0'));
        $date = $this->day((string) $request->query->get('date', ''));
        $sheet = $outletId > 0 ? $this->restaurant->sheet($outletId, $date) : null;
        $monthFrom = date('Y-m-01', strtotime($date));
        $monthTo = date('Y-m-t', strtotime($date));
        $lines = [];

        if ($sheet !== null) {
            foreach ($sheet['items'] as $item) {
                $lines[] = [
                    'category_id' => $item['category_id'],
                    'amount' => $item['amount'],
                    'note' => $item['note'],
                ];
            }
        }

        $dupes = $outletId > 0
            ? $this->restaurant->runningCategoriesInExpenses($outletId, $monthFrom, $date)
            : ['count' => 0, 'total' => 0.0];
        $monthTotal = $outletId > 0 ? $this->restaurant->total($outletId, $monthFrom, $monthTo) : 0.0;
        $monthEntered = $outletId > 0 ? $this->restaurant->daysEntered($outletId, $monthFrom, $date) : 0;
        $day = $outletId > 0
            ? $this->restaurant->dayMargin($outletId, $date)
            : ['net_sales' => 0.0, 'running_cost' => 0.0, 'margin' => 0.0, 'margin_pct' => 0.0, 'entered' => false];
        $categories = $outletId > 0 ? $this->restaurant->categories('running', $outletId) : [];

        $boot = [
            'outlet_id' => $outletId,
            'date' => $date,
            'today' => date('Y-m-d'),
            'entered' => $sheet !== null,
            'note' => $sheet !== null ? (string) $sheet['note'] : '',
            'lines' => $lines,
            'total' => $sheet !== null ? (float) $sheet['total'] : 0.0,
            'month_total' => $monthTotal,
            'month_entered' => $monthEntered,
            'day_sales' => (float) ($day['net_sales'] ?? 0),
            'categories' => $categories,
            't' => [
                'saved' => $this->translator->t('running_cost_saved', $user->locale),
                'cleared' => $this->translator->t('running_cost_cleared', $user->locale),
                'failed' => $this->translator->t('running_cost_failed', $user->locale),
                'confirm' => $this->translator->t('running_cost_confirm_clear', $user->locale),
                'unitemised' => $this->translator->t('running_cost_unitemised', $user->locale),
            ],
        ];

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'running_cost', $token);

        $response = $this->render('restaurant/running_cost.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'boot' => $boot,
            'boot_json' => json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'outlets' => $this->restaurant->activeOutlets(),
            'outlet_id' => $outletId,
            'view_date' => $date,
            'today' => date('Y-m-d'),
            'currency' => $this->setting->currencySymbol(),
            'entered' => $sheet !== null,
            'sheet_note' => $sheet !== null ? (string) $sheet['note'] : '',
            'day_total' => $sheet !== null ? (float) $sheet['total'] : 0.0,
            'month_total' => $monthTotal,
            'month_entered' => $monthEntered,
            'month_from' => $monthFrom,
            'day' => $day,
            'lines' => $lines,
            'categories' => $categories,
            'dupe_count' => (int) $dupes['count'],
            'dupe_total' => (float) $dupes['total'],
            'can_manage' => $this->canManage($user),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/restaurant/report', name: 'restaurant_report', methods: ['GET'])]
    public function report(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->allowed($user)) {
            return $this->redirect('/dashboard');
        }

        $outletId = $this->restaurant->outletFor($user, (int) $request->query->get('outlet', '0'));
        $from = $this->day((string) $request->query->get('from', ''));
        $to = $this->day((string) $request->query->get('to', ''));

        if (strtotime($from) > strtotime($to)) {
            [$from, $to] = [$to, $from];
        }

        $report = $this->restaurant->report($outletId, $from, $to);
        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'running_cost_report', $token);

        $response = $this->render('restaurant/report.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'report' => $report,
            'outlets' => $this->restaurant->activeOutlets(),
            'outlet_id' => $outletId,
            'from' => $from,
            'to' => $to,
            'currency' => $this->setting->currencySymbol(),
            'has_data' => $report['by_category'] !== [] || $report['days'] !== [],
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* --------------------------------------------------------------------- JSON */

    #[Route('/api/restaurant/sheet', name: 'api_restaurant_sheet', methods: ['GET'])]
    public function sheet(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->allowed($user)) {
            return Json::fail($this->translator->t('restaurant_disabled', $user->locale), [], Json::FORBIDDEN);
        }

        $outletId = $this->restaurant->outletFor($user, (int) $request->query->get('outlet_id', '0'));
        $date = $this->day((string) $request->query->get('date', ''));

        if ($outletId <= 0) {
            return Json::fail($this->translator->t('restaurant_no_outlet', $user->locale), [], Json::INVALID);
        }

        return Json::ok($this->sheetPayload($outletId, $date));
    }

    #[Route('/api/restaurant/sheet', name: 'api_restaurant_sheet_save', methods: ['POST'])]
    public function save(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->allowed($user)) {
            return Json::fail($this->translator->t('restaurant_disabled', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);
        $outletId = $this->restaurant->outletFor($user, (int) ($input['outlet_id'] ?? $input['outlet'] ?? 0));
        $date = $this->day((string) ($input['date'] ?? ''));

        if ($outletId <= 0) {
            return Json::fail($this->translator->t('restaurant_no_outlet', $user->locale), [], Json::INVALID);
        }

        $raw = $input['lines'] ?? [];

        if (\is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = \is_array($decoded) ? $decoded : [];
        }

        $lines = [];

        if (\is_array($raw)) {
            foreach ($raw as $line) {
                if (!\is_array($line)) {
                    continue;
                }

                $lines[] = [
                    'category_id' => $line['category_id'] ?? null,
                    'amount' => $line['amount'] ?? 0,
                    'note' => $line['note'] ?? '',
                ];
            }
        }

        $note = trim((string) ($input['note'] ?? ''));
        $sheetId = $this->restaurant->save($outletId, $date, $lines, $note, (int) $user->id);
        $sheet = $this->restaurant->sheet($outletId, $date);
        $monthFrom = date('Y-m-01', strtotime($date));
        $monthTo = date('Y-m-t', strtotime($date));
        $message = $sheetId === null
            ? $this->translator->t('running_cost_cleared', $user->locale)
            : $this->translator->t('running_cost_saved', $user->locale);

        return Json::ok([
            'sheet_id' => $sheetId,
            'entered' => $sheet !== null,
            'total' => $sheet !== null ? (float) $sheet['total'] : 0.0,
            'month_total' => $this->restaurant->total($outletId, $monthFrom, $monthTo),
            'month_entered' => $this->restaurant->daysEntered($outletId, $monthFrom, $date),
        ], $message);
    }

    /* ------------------------------------------------------------------ internals */

    /** @return array<string,mixed> */
    private function sheetPayload(int $outletId, string $date): array
    {
        $sheet = $this->restaurant->sheet($outletId, $date);
        $day = $this->restaurant->dayMargin($outletId, $date);
        $lines = [];

        if ($sheet !== null) {
            foreach ($sheet['items'] as $item) {
                $lines[] = [
                    'category_id' => $item['category_id'],
                    'amount' => $item['amount'],
                    'note' => $item['note'],
                ];
            }
        }

        $monthFrom = date('Y-m-01', strtotime($date));
        $monthTo = date('Y-m-t', strtotime($date));

        return [
            'outlet_id' => $outletId,
            'date' => $date,
            'entered' => $sheet !== null,
            'note' => $sheet !== null ? (string) $sheet['note'] : '',
            'lines' => $lines,
            'total' => $sheet !== null ? (float) $sheet['total'] : 0.0,
            'day_sales' => (float) ($day['net_sales'] ?? 0),
            'month_total' => $this->restaurant->total($outletId, $monthFrom, $monthTo),
            'month_entered' => $this->restaurant->daysEntered($outletId, $monthFrom, $date),
            'categories' => $this->restaurant->categories('running', $outletId),
        ];
    }

    private function allowed(SessionUser $user): bool
    {
        if (!$this->restaurant->isRestaurantMode()) {
            return false;
        }

        return $this->permissions->can($user, 'restaurant.view')
            || $this->permissions->can($user, 'running_cost');
    }

    private function canManage(SessionUser $user): bool
    {
        return $this->permissions->can($user, 'restaurant.manage')
            || $this->permissions->can($user, 'running_cost_manage');
    }

    /** Anything that is not a real date falls back to today. */
    private function day(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return date('Y-m-d');
        }

        $ts = strtotime($value);

        return $ts === false ? date('Y-m-d') : date('Y-m-d', $ts);
    }

    private function requireUser(Request $request): SessionUser|Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        return $this->locale->apply($user, $request);
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }

    /** @return array<string,mixed> */
    private function shell(SessionUser $user, string $titleKey, string $token): array
    {
        $data = $this->payload->shell(
            $user,
            $this->translator->t($titleKey, $user->locale),
            'restaurant',
            self::STRINGS
        );
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/restaurant.js';

        return $data;
    }
}