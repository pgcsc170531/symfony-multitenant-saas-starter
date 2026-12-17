<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\GiftCardRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Tenancy\TenantContext;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Gift cards — F5.1, port of `application/controllers/Gift_card.php`.
 *
 * A card is created unused, redeemed at the POS (which marks it used and records
 * it on the sale), and may only be deleted while unused. Screens keep the legacy
 * URLs: `/gift_card/list_gift_card` and `/gift_card/add_gift_card`.
 */
final class GiftCardController extends AbstractController
{
    private const STRINGS = [
        'gift_card', 'add_gift_card', 'list_gift_card', 'gift_card_number',
        'value', 'expiry_date', 'generate', 'used', 'not_in_use', 'please_fillup',
        'status', 'action', 'delete', 'submit', 'back', 'loading', 'cancel',
        'showing', 'entries', 'previous', 'next', 'page', 'of', 'no_match_found',
        'required_field', 'enter_valid_amount', 'close',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly GiftCardRepository $giftCards,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly TenantContext $tenant,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
    ) {
    }

    #[Route('/gift_card', name: 'gift_card', methods: ['GET'])]
    #[Route('/gift_card/list_gift_card', name: 'gift_card_list', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'gift_card.view')) {
            return $this->forbidden();
        }

        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $rows = $this->giftCards->page($perPage, ($page - 1) * $perPage);
        $total = $this->giftCards->count();
        $dateformat = (string) $this->setting->get('datetime_format', 'Y-m-d') ?: 'Y-m-d';

        foreach ($rows as &$row) {
            $row['shown_expiry'] = $this->formatDate((string) ($row['expiry_date'] ?? ''), $dateformat);
        }
        unset($row);

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'gift_card', $token);

        $response = $this->render('gift_card/index.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $rows,
            'page' => $page,
            'page_count' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
            'currency' => $this->setting->currencySymbol(),
            'can_add' => $this->permissions->can($user, 'gift_card.add'),
            'can_delete' => (int) $user->role === 1,
            'dateformat' => $dateformat,
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/gift_card/add_gift_card', name: 'gift_card_add', methods: ['GET'])]
    public function add(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'gift_card.add')) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'add_gift_card', $token);

        $response = $this->render('gift_card/form.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'currency' => $this->setting->currencySymbol(),
            'today' => date('Y-m-d'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/api/gift-cards', name: 'api_gift_cards_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'gift_card.add')) {
            return Json::fail('You do not have permission to add gift cards.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $cardNumber = trim((string) ($input['gift_card_number'] ?? $input['card_number'] ?? ''));
        $valueRaw = trim((string) ($input['value'] ?? ''));
        $expiryRaw = trim((string) ($input['expiry_date'] ?? ''));

        if ($cardNumber === '') {
            return Json::fail($this->t($user, 'gift_card_enter_number', 'Please enter Gift Card Number!'), ['gift_card_number' => 'Required'], Json::INVALID);
        }

        if ($valueRaw === '' || !is_numeric($valueRaw) || (float) $valueRaw <= 0) {
            return Json::fail($this->t($user, 'gift_card_enter_value', 'Please enter a valid Gift Card Value!'), ['value' => 'Required'], Json::INVALID);
        }

        $expiry = $this->parseDate($expiryRaw);

        if ($expiry === '') {
            return Json::fail($this->t($user, 'gift_card_enter_expiry', 'Please enter Gift Card Expiry!'), ['expiry_date' => 'Required'], Json::INVALID);
        }

        if ($this->giftCards->numberTaken($cardNumber)) {
            return Json::fail(
                $this->t($user, 'gift_card_exists', 'That Gift Card Number already exists!') . ' ' . $cardNumber,
                ['gift_card_number' => 'Taken'],
                Json::CONFLICT
            );
        }

        $now = date('Y-m-d H:i:s');
        $id = $this->giftCards->create([
            'card_number' => $cardNumber,
            'value' => round((float) $valueRaw, 2),
            'expiry_date' => $expiry,
            'created_user_id' => (int) $user->id,
            'created_datetime' => $now,
            'updated_user_id' => 0,
            'updated_datetime' => '0000-00-00 00:00:00',
            'status' => '0',
        ]);

        $message = $this->t($user, 'gift_card_added', 'Gift card added:') . ' ' . $cardNumber;

        return Json::ok(
            ['gift_card' => ['id' => $id, 'card_number' => $cardNumber, 'value' => round((float) $valueRaw, 2), 'expiry_date' => $expiry, 'status' => '0']],
            $message,
            [],
            '/gift_card/list_gift_card'
        );
    }

    #[Route('/api/gift-cards/{id}', name: 'api_gift_cards_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if ((int) $user->role !== 1 || !$this->permissions->can($user, 'gift_card.add')) {
            return Json::fail('Only the owner may delete a gift card.', [], Json::FORBIDDEN);
        }

        $card = $this->giftCards->find($id);

        if ($card === null) {
            return Json::fail('That gift card no longer exists.', [], Json::NOT_FOUND);
        }

        if ((string) $card['status'] !== '0') {
            return Json::fail(
                $this->t($user, 'gift_card_delete_used', 'A used gift card cannot be deleted.'),
                ['gift_card' => 'Used'],
                Json::CONFLICT
            );
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        if (!$this->giftCards->deleteUnused($id)) {
            return Json::fail('Could not delete that gift card.', [], Json::INVALID);
        }

        return Json::ok(
            null,
            $this->t($user, 'gift_card_deleted', 'Gift card deleted:') . ' ' . (string) $card['card_number'],
            [],
            '/gift_card/list_gift_card'
        );
    }

    /* ------------------------------------------------------------------ internals */

    private function t(SessionUser $user, string $key, string $fallback): string
    {
        return $this->translator->t($key, $user->locale, $fallback);
    }

    private function formatDate(string $raw, string $format): string
    {
        if ($raw === '' || $raw === '0000-00-00') {
            return '';
        }

        $ts = strtotime($raw);

        return $ts === false ? $raw : date($format, $ts);
    }

    /** Accept the native `Y-m-d` value, or a value typed in the shop's date format. */
    private function parseDate(string $raw): string
    {
        if ($raw === '') {
            return '';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
            $ts = strtotime($raw);

            return $ts === false ? '' : date('Y-m-d', $ts);
        }

        $format = (string) $this->setting->get('datetime_format', 'Y-m-d') ?: 'Y-m-d';
        $date = \DateTimeImmutable::createFromFormat($format, $raw);

        if ($date instanceof \DateTimeImmutable) {
            return $date->format('Y-m-d');
        }

        $ts = strtotime($raw);

        return $ts === false ? '' : date('Y-m-d', $ts);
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
        $data = $this->payload->shell($user, $this->translator->t($titleKey, $user->locale), 'gift_card', self::STRINGS);
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/gift-cards.js';

        return $data;
    }

    private function forbidden(): Response
    {
        return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
    }
}