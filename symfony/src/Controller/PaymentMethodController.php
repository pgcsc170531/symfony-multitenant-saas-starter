<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\PaymentMethodRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F1.4 — payment methods.
 *
 * Port of `Setting::payment_methods/addpaymentmethod/editpaymentmethod/
 * insertPaymentMethod/updatePaymentMethod/deletePaymentMethod` and the three
 * views: the same four columns, the same "name required" rule, the same
 * `id DESC` list, the same role gates (Add below role 3, Delete role 1).
 *
 * Two deliberate differences, both recorded on the feature page:
 *   • a duplicate name is refused (`Cash` twice is indistinguishable on a
 *     receipt, where only the name is printed);
 *   • a method that any sale, payment or ledger row already references cannot
 *     be deleted — the screen offers Deactivate instead. The legacy deleted it
 *     and left those rows pointing at a method the settings screen no longer
 *     listed.
 */
final class PaymentMethodController extends AbstractController
{
    private const STRINGS = [
        'payment_methods', 'add_payment_method', 'edit_payment_method',
        'delete_payment_method', 'payment_method_name', 'status', 'action', 'edit',
        'active', 'inactive', 'no_match_found', 'add', 'update', 'back', 'save',
        'please_wait', 'showing', 'entries', 'previous', 'next', 'page', 'of',
        'pm_enter_name', 'pm_name_taken', 'pm_added', 'pm_updated', 'pm_deleted',
        'pm_add_failed', 'pm_update_failed', 'pm_delete_failed', 'pm_in_use',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly PaymentMethodRepository $methods,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
    ) {
    }

    /* ------------------------------------------------------------------ screens */

    #[Route('/setting/payment_methods', name: 'setting_payment_methods', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'settings.payment_methods')) {
            return $this->forbidden();
        }

        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $rows = $this->methods->page($perPage, ($page - 1) * $perPage);
        $total = $this->methods->count();

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, 'payment_methods', 'payment_methods', self::STRINGS);
        $app = $data + [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/payment-methods.js',
        ];

        $response = $this->render('setting/payment_methods.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $rows,
            'page' => $page,
            'page_count' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
            'per_page' => $perPage,
            // The legacy showed Add to anyone below role 3, Delete to role 1 only.
            'can_add' => $user->role < 3,
            'can_delete' => $user->role === 1,
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/setting/addpaymentmethod', name: 'setting_addpaymentmethod', methods: ['GET'])]
    public function add(Request $request): Response
    {
        return $this->form($request, null);
    }

    #[Route('/setting/editpaymentmethod', name: 'setting_editpaymentmethod', methods: ['GET'])]
    public function edit(Request $request): Response
    {
        $method = $this->methods->find((int) $request->query->get('id', 0));

        if ($method === null) {
            return $this->redirect('/setting/payment_methods');
        }

        return $this->form($request, $method);
    }

    /* -------------------------------------------------------------------- writes */

    #[Route('/api/payment-methods', name: 'api_payment_methods_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.payment_methods')) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $locale = $user->locale;
        $name = trim(strip_tags((string) ($this->body($request)['name'] ?? '')));

        if ($name === '') {
            return Json::fail($this->translator->t('pm_enter_name', $locale), [], Json::BAD_REQUEST);
        }

        if ($this->methods->nameTaken($name)) {
            return Json::fail($this->taken($name, $locale), [], Json::CONFLICT);
        }

        try {
            $id = $this->methods->create([
                'name' => $name,
                'created_user_id' => $user->id,
                'created_datetime' => date('Y-m-d H:i:s'),
                'updated_user_id' => 0,
                'updated_datetime' => '0000-00-00 00:00:00',
                'status' => 1,
            ]);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('pm_add_failed', $locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            ['id' => $id],
            str_replace(':name', $name, $this->translator->t('pm_added', $locale)),
            [],
            '/setting/payment_methods'
        );
    }

    #[Route('/api/payment-methods/{id}', name: 'api_payment_methods_update', methods: ['PUT', 'POST'], requirements: ['id' => '\d+'])]
    public function update(Request $request, int $id): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.payment_methods')) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $locale = $user->locale;
        $method = $this->methods->find($id);

        if ($method === null) {
            return Json::fail($this->translator->t('err_notfound', $locale), [], Json::NOT_FOUND);
        }

        $input = $this->body($request);
        $name = trim(strip_tags((string) ($input['name'] ?? '')));

        if ($name === '') {
            return Json::fail($this->translator->t('pm_enter_name', $locale), [], Json::BAD_REQUEST);
        }

        if ($this->methods->nameTaken($name, $id)) {
            return Json::fail($this->taken($name, $locale), [], Json::CONFLICT);
        }

        // The add form has no status field; if it is absent, keep the stored one
        // instead of writing a zero and silently deactivating the method.
        $status = \array_key_exists('status', $input)
            ? ((int) $input['status'] === 1 ? 1 : 0)
            : (int) $method['status'];

        try {
            $this->methods->update($id, [
                'name' => $name,
                'status' => $status,
                'updated_user_id' => $user->id,
                'updated_datetime' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('pm_update_failed', $locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            null,
            str_replace(':name', $name, $this->translator->t('pm_updated', $locale)),
            [],
            '/setting/payment_methods'
        );
    }

    #[Route('/api/payment-methods/{id}', name: 'api_payment_methods_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, int $id): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        // The legacy showed Delete only to role 1; enforce it on the server too.
        if ($user->role !== 1) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $locale = $user->locale;
        $method = $this->methods->find($id);

        if ($method === null) {
            return Json::fail($this->translator->t('err_notfound', $locale), [], Json::NOT_FOUND);
        }

        $used = $this->methods->usageTotal($id);

        if ($used > 0) {
            return Json::fail(
                str_replace(':count', (string) $used, $this->translator->t('pm_in_use', $locale)),
                [],
                Json::CONFLICT
            );
        }

        try {
            $this->methods->delete($id);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('pm_delete_failed', $locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            null,
            str_replace(':name', (string) $method['name'], $this->translator->t('pm_deleted', $locale)),
            [],
            '/setting/payment_methods'
        );
    }

    /* ------------------------------------------------------------------- helpers */

    /** @param array<string,mixed>|null $method */
    private function form(Request $request, ?array $method): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'settings.payment_methods')) {
            return $this->forbidden();
        }

        $mode = $method === null ? 'add' : 'edit';
        $token = $this->csrf->token($request);

        $data = $this->payload->shell($user, 'payment_methods', 'payment_methods', self::STRINGS);
        $data['title'] = $this->translator->t(
            $mode === 'add' ? 'add_payment_method' : 'edit_payment_method',
            $user->locale
        );

        $app = $data + [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/payment-methods.js',
        ];

        $response = $this->render('setting/payment_method_form.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'method' => $method,
            'mode' => $mode,
            'can_delete' => $method !== null && $user->role === 1,
            // Counted so the edit screen can say why Delete is not offered.
            'usage' => $method === null ? 0 : $this->methods->usageTotal((int) $method['id']),
        ]);

        return $this->csrf->attach($response, $token);
    }

    private function requireUser(Request $request): SessionUser|Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        return $this->locale->apply($user, $request);
    }

    private function forbidden(): Response
    {
        return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }

    private function taken(string $name, string $locale): string
    {
        return str_replace(':name', $name, $this->translator->t('pm_name_taken', $locale));
    }
}
