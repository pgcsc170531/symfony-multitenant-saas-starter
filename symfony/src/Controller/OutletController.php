<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\OutletRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Tenancy\PlanLimits;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F1.1 — outlets.
 *
 * Port of `Setting::outlets/addoutlet/editoutlet/insertOutlet/updateOutlet/
 * deleteOutlet` and the three views. Same fields, same required rules, same
 * scoping (role > 1 sees only their own outlet), same messages.
 *
 * The legacy delete had no guard; this port has none either. Do not add one
 * here: a guard that refuses to delete an outlet with sales is a feature, and
 * features wait until the migration is finished (00-PLAN.md §6).
 */
final class OutletController extends AbstractController
{
    private const STRINGS = [
        'outlets', 'add_new_outlet', 'outlet_name', 'address', 'contact_number',
        'receipt_footer', 'status', 'action', 'edit', 'delete', 'active', 'inactive',
        'no_match_found', 'add', 'update', 'back', 'edit_outlet', 'delete_outlet',
        'please_wait', 'showing', 'entries', 'previous', 'next', 'page', 'of', 'save',
        'outlet_enter_name', 'outlet_enter_address', 'outlet_enter_contact',
        'outlet_added', 'outlet_updated', 'outlet_deleted',
        'outlet_add_failed', 'outlet_update_failed', 'outlet_delete_failed',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly OutletRepository $outlets,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly PlanLimits $limits,
    ) {
    }

    /* ------------------------------------------------------------------ screens */

    #[Route('/setting/outlets', name: 'setting_outlets', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'settings.outlets')) {
            return $this->forbidden();
        }

        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $rows = $this->outlets->page($user, $perPage, ($page - 1) * $perPage);
        $total = $this->outlets->count($user);

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, 'outlets', 'outlets', self::STRINGS);
        $app = $data + [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/outlets.js',
        ];

        $response = $this->render('setting/outlets.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $rows,
            'page' => $page,
            'page_count' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
            'per_page' => $perPage,
            // The legacy shows Add/Delete to the super admin only.
            'can_add' => $user->role === 1,
            'can_delete' => $user->role === 1,
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/setting/addoutlet', name: 'setting_addoutlet', methods: ['GET'])]
    public function add(Request $request): Response
    {
        return $this->form($request, null);
    }

    #[Route('/setting/editoutlet', name: 'setting_editoutlet', methods: ['GET'])]
    public function edit(Request $request): Response
    {
        $outlet = $this->outlets->find((int) $request->query->get('id', 0));

        if ($outlet === null) {
            return $this->redirect('/setting/outlets');
        }

        return $this->form($request, $outlet);
    }

    /* -------------------------------------------------------------------- writes */

    #[Route('/api/outlets', name: 'api_outlets_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.outlets')) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        // Plan limit (S9): max_outlets is a real limit, checked where the row is made.
        $check = $this->limits->checkCurrent('outlets');

        if (!$check['allowed']) {
            return Json::fail($this->limits->message($check), [], Json::INVALID);
        }

        [$values, $errors] = $this->validate($this->body($request), $user->locale);

        if ($errors !== []) {
            return Json::fail((string) reset($errors), $errors, Json::BAD_REQUEST);
        }

        try {
            $this->outlets->create([
                'name' => $values['name'],
                'address' => $values['address'],
                'contact_number' => $values['contact_number'],
                'receipt_header' => '',
                'receipt_footer' => $values['receipt_footer'],
                'created_user_id' => $user->id,
                'created_datetime' => date('Y-m-d H:i:s'),
                'updated_user_id' => 0,
                'updated_datetime' => '0000-00-00 00:00:00',
                'status' => '1',
            ]);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('outlet_add_failed', $user->locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            null,
            $this->message('outlet_added', $values['name'], $user->locale),
            [],
            '/setting/outlets'
        );
    }

    #[Route('/api/outlets/{id}', name: 'api_outlets_update', methods: ['PUT', 'POST'], requirements: ['id' => '\d+'])]
    public function update(Request $request, int $id): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.outlets')) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        if ($this->outlets->find($id) === null) {
            return Json::fail($this->translator->t('err_notfound', $user->locale), [], Json::NOT_FOUND);
        }

        [$values, $errors] = $this->validate($this->body($request), $user->locale);

        if ($errors !== []) {
            return Json::fail((string) reset($errors), $errors, Json::BAD_REQUEST);
        }

        try {
            $this->outlets->update($id, [
                'name' => $values['name'],
                'address' => $values['address'],
                'contact_number' => $values['contact_number'],
                'receipt_footer' => $values['receipt_footer'],
                'updated_user_id' => $user->id,
                'updated_datetime' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('outlet_update_failed', $user->locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            null,
            $this->message('outlet_updated', $values['name'], $user->locale),
            [],
            '/setting/outlets'
        );
    }

    #[Route('/api/outlets/{id}', name: 'api_outlets_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, int $id): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.outlets')) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $outlet = $this->outlets->find($id);

        if ($outlet === null) {
            return Json::fail($this->translator->t('err_notfound', $user->locale), [], Json::NOT_FOUND);
        }

        try {
            $this->outlets->delete($id);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('outlet_delete_failed', $user->locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            null,
            $this->message('outlet_deleted', (string) $outlet['name'], $user->locale),
            [],
            '/setting/outlets'
        );
    }

    /* ------------------------------------------------------------------- helpers */

    /** @param array<string,mixed> $outlet */
    private function form(Request $request, ?array $outlet): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'settings.outlets')) {
            return $this->forbidden();
        }

        $mode = $outlet === null ? 'add' : 'edit';
        $token = $this->csrf->token($request);

        $data = $this->payload->shell($user, 'outlets', 'outlets', self::STRINGS);
        $data['title'] = $this->translator->t($mode === 'add' ? 'add_new_outlet' : 'edit_outlet', $user->locale);

        $app = $data + [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/outlets.js',
        ];

        $response = $this->render('setting/outlet_form.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'outlet' => $outlet,
            'mode' => $mode,
            'can_delete' => $outlet !== null && $user->role === 1,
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

    /**
     * @param array<string,mixed> $input
     * @return array{0:array{name:string,address:string,contact_number:string,receipt_footer:string},1:array<string,string>}
     */
    private function validate(array $input, string $locale): array
    {
        $values = [
            'name' => trim(strip_tags((string) ($input['outlet_name'] ?? ''))),
            'address' => trim(strip_tags((string) ($input['outlet_address'] ?? ''))),
            'contact_number' => trim(strip_tags((string) ($input['outlet_contact'] ?? ''))),
            // The footer is printed as the client typed it; the legacy stored it raw.
            'receipt_footer' => (string) ($input['receipt_footer'] ?? ''),
        ];

        $errors = [];

        // Same order as the legacy if/elseif chain: name, address, contact.
        if ($values['name'] === '') {
            $errors['outlet_name'] = $this->translator->t('outlet_enter_name', $locale);
        }
        if ($values['address'] === '') {
            $errors['outlet_address'] = $this->translator->t('outlet_enter_address', $locale);
        }
        if ($values['contact_number'] === '') {
            $errors['outlet_contact'] = $this->translator->t('outlet_enter_contact', $locale);
        }

        return [$values, $errors];
    }

    /** Replace `:name` in a message template. */
    private function message(string $key, string $name, string $locale): string
    {
        return str_replace(':name', $name, $this->translator->t($key, $locale));
    }
}