<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\SaleRefused;
use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\PaymentMethodRepository;
use App\Repository\SaleRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Tenancy\TenantContext;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F4.2 — POS edit sale and audit.
 *
 * Legacy: `Pos::edit_sale`, `Pos::updateSale`, `Pos::sale_edits` (and the
 * `Sales::sale_edits_list` spelling the backlog named).
 *
 * Only the owner (role 1) may edit a completed sale — the same rule the legacy
 * controller enforced with a redirect. The write keeps the legacy settlement
 * table exactly: a paid sale's difference is either collected / refunded at the
 * counter or left as customer balance / credit; an unpaid sale's balance simply
 * follows the new total. Every edit writes one `sale_edits` row (before/after
 * items + how the difference was settled) and the receipt's frozen balance then
 * shows the new outstanding.
 */
final class PosEditSaleController extends AbstractController
{
    private const STRINGS = [
        'edit_sale', 'sale_id', 'products', 'price', 'qty', 'total', 'delete',
        'add_product', 'search_product_by_namecode', 'cancel', 'save_changes', 'loading',
        'sale_already_paid_note', 'balance_impact', 'old_total', 'already_paid',
        'new_total', 'difference', 'no_change', 'balance_auto_adjust',
        'customer_owes_this', 'customer_owed_this',
        'settle_question_up', 'settle_collect', 'settle_collect_hint',
        'settle_account', 'settle_account_hint', 'settle_question_down',
        'settle_credit', 'settle_credit_hint', 'settle_refund', 'settle_refund_hint',
        'unpaid_edit_note', 'edit_min_qty', 'sale_updated_ok', 'edit_failed',
        'sale_edit_audit', 'sale_edit_audit_hint', 'sale', 'date', 'customer', 'outlet',
        'edited_by', 'before', 'after', 'settlement', 'no_sale_edits', 'view', 'back',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly SaleRepository $sales,
        private readonly PaymentMethodRepository $methods,
        private readonly SettingRepository $setting,
        private readonly TenantContext $tenant,
    ) {
    }

    /** The edit form for one completed sale. Owner only, as the legacy screen was. */
    #[Route('/pos/edit_sale', name: 'pos_edit_sale', methods: ['GET'])]
    public function editSale(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        if ((int) $user->role !== 1) {
            return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
        }

        $id = (int) $request->query->get('id', '0');
        $order = $id > 0 ? $this->sales->order($id) : null;

        if ($order === null) {
            return $this->redirect('/pos');
        }

        $user = $this->locale->apply($user, $request);
        $token = $this->csrf->token($request);
        $locale = $user->locale;

        $items = [];
        foreach ($this->sales->editItems($id) as $it) {
            $items[] = [
                'pcode' => (string) $it['product_code'],
                'name' => (string) $it['product_name'],
                'price' => (float) $it['price'],
                'qty' => (float) $it['qty'],
            ];
        }

        $methods = [];
        foreach ($this->methods->all() as $method) {
            if ((string) $method['status'] === '1') {
                $methods[] = ['id' => (int) $method['id'], 'name' => (string) $method['name']];
            }
        }

        $title = $this->translator->t('edit_sale', $locale) . ' #' . $id;
        $data = $this->payload->shell($user, $title, 'sales', self::STRINGS);
        $data += [
            'order' => $order,
            'items' => $items,
            'products' => $this->sales->productsForEdit(),
            'payment_methods' => $methods,
            'allow_price_adjust' => (string) $this->setting->get('price_model', 'purchase_retail') === 'purchase_retail_adjust',
            'tax_percent' => (float) $this->setting->get('tax', 0),
            'discount_pct' => (float) ($order['discount_percentage'] ?? 0),
            'discount_total' => (float) ($order['discount_total'] ?? 0),
            'old_grandtotal' => (float) ($order['grandtotal'] ?? 0),
            'paid_amt' => (float) ($order['paid_amt'] ?? 0),
            'was_paid' => (string) ($order['vt_status'] ?? '') === '1',
            'currency' => $this->setting->currencySymbol(),
            'pageJs' => '/assets/js/pages/pos-edit-sale.js',
            'csrf' => $token,
        ];
        $data['app_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $response = $this->render('pos/edit_sale.html.twig', $data);

        return $this->csrf->attach($response, $token);
    }

    /** Save an edited sale. PUT /api/sales/{id}. */
    #[Route('/api/sales/{id}', name: 'api_sales_update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function update(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if ((int) $user->role !== 1) {
            return Json::fail('Only the owner may edit a sale.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $in = $this->body($request);

        try {
            $result = $this->sales->updateSale(
                $id,
                \is_array($in['items'] ?? null) ? $in['items'] : [],
                (string) ($in['settle_mode'] ?? ''),
                (int) ($in['settle_payment_method'] ?? 0),
                (int) $user->id
            );
        } catch (SaleRefused $e) {
            return Json::fail($e->getMessage(), [$e->field => $e->getMessage()], $e->status);
        } catch (\Throwable $e) {
            error_log('Sale edit failed for order ' . $id . ': ' . $e->getMessage());

            return Json::fail('The sale could not be updated. Please try again.', [], Json::SERVER_ERROR);
        }

        return Json::ok(
            $result,
            $this->translator->t('sale_updated_ok', $user->locale),
            [],
            '/pos/view_invoice?id=' . $id
        );
    }

    /** The audit rows for one sale (read-only). */
    #[Route('/api/sales/{id}/edits', name: 'api_sales_edits', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function edits(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if ((int) $user->role !== 1) {
            return Json::fail('Only the owner may view the sale edit audit.', [], Json::FORBIDDEN);
        }

        return Json::ok(['order_id' => $id, 'edits' => $this->sales->orderEdits($id)]);
    }

    /** The audit landing page — every edited sale, newest first. */
    #[Route('/pos/sale_edits', name: 'pos_sale_edits', methods: ['GET'])]
    #[Route('/sales/sale_edits_list', name: 'sales_sale_edits_list', methods: ['GET'])]
    public function saleEdits(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        if ((int) $user->role !== 1) {
            return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
        }

        $user = $this->locale->apply($user, $request);
        $token = $this->csrf->token($request);

        $edits = $this->sales->saleEdits();
        foreach ($edits as &$edit) {
            $before = json_decode((string) ($edit['before_json'] ?? ''), true);
            $after = json_decode((string) ($edit['after_json'] ?? ''), true);
            $edit['before'] = \is_array($before) ? $before : [];
            $edit['after'] = \is_array($after) ? $after : [];
            $edit['difference'] = (float) ($edit['new_grandtotal'] ?? 0) - (float) ($edit['old_grandtotal'] ?? 0);
        }
        unset($edit);

        $title = $this->translator->t('sale_edit_audit', $user->locale);
        $data = $this->payload->shell($user, $title, 'sale_edit_audit', self::STRINGS);
        $data += [
            'edits' => $edits,
            'currency' => $this->setting->currencySymbol(),
            'pageJs' => '',
            'csrf' => $token,
        ];
        $data['app_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $response = $this->render('sales/sale_edits.html.twig', $data);

        return $this->csrf->attach($response, $token);
    }

    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }
}