<?php

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\PosRepository;
use App\Repository\SaleRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Ui\LocaleOverride;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The till screen — P3b.
 *
 * Same shape as `Pos::index()`: a head-office operator (role 1) chooses an outlet
 * once, a branch operator sells from their own. The screen paints the product grid
 * and the walk-in customer server-side (D10) and everything after that is Alpine
 * against `/api/pos/...`.
 *
 * WHAT THIS TILL DOES NOT DO YET (still CI3's job, and why /pos is not "moved" in
 * config/parity.moves.yml): held bills, offline queue/replay, gift cards, collection
 * sets, editing a sale, and the eight print windows. A sale rung up here is a real
 * sale; the rest of the till's furniture is not here, so the legacy screen remains
 * the owner of the URL.
 */
final class PosController extends AbstractController
{
    private const STRINGS = [
        'pos', 'point_of_sales', 'choose_outlet', 'address', 'telephone', 'logout',
        'customers', 'add_customer', 'customer_name', 'customer_mobile', 'customer_email',
        'products', 'qty', 'per_item', 'total_items', 'total', 'discount', 'dis_amt',
        'tax', 'total_payable', 'payment', 'submit', 'cancel', 'close', 'save',
        'paid_by', 'paid_amt', 'return_change', 'cheque_number', 'card_number',
        'scan_barcode', 'search_product_by_namecode', 'please_add_product',
        'out_of_stock', 'no_records', 'no_match_found', 'search', 'debit', 'loading',
        'walk_in_account', 'balance', 'change_customer', 'retail_price', 'wholesale_price',
        'amount', 'cash', 'transfer', 'deposit', 'credit_available', 'receipt',
        'print', 'back', 'total_payable_amt', 'total_purchase_items', 'product_not_found',
        'price_below_cost', 'discount_below_cost', 'discount_max_allowed',
        'walk_in_credit_needs_account', 'invoice', 'date', 'outlet', 'thank_you',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly PosRepository $pos,
        private readonly SettingRepository $setting,
        private readonly SaleRepository $sales,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
    ) {
    }

    #[Route('/pos', name: 'pos', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        if (!$this->permissions->can($user, 'pos.use')) {
            return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
        }

        $user = $this->locale->apply($user, $request);

        $outlets = $this->pos->outlets();
        $outletId = (int) $request->query->get('outlet', '0');

        // Head office must CHOOSE a branch; a branch operator sells from their own
        // and never sees the chooser (same rule as Pos::index()).
        if ($user->role === 1 && $outletId === 0) {
            $data = $this->payload->shell($user, 'choose_outlet', 'pos', self::STRINGS);
            $data += [
                'csrf' => $this->csrf->token($request),
                'outlets' => $outlets,
                'pageJs' => '',
            ];
            $data['app_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return $this->render('pos/choose_outlet.html.twig', $data);
        }

        if ($outletId === 0) {
            $outletId = $user->outlet;
        }

        $outlet = $this->pos->outlet($outletId) ?? ['id' => $outletId, 'name' => ''];

        if ($user->role !== 1 && $outletId !== $user->outlet) {
            return new Response('That outlet is not yours.', Response::HTTP_FORBIDDEN);
        }

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, 'pos', 'pos', self::STRINGS);
        $data += [
            'csrf' => $token,
            'outlet' => ['id' => (int) $outlet['id'], 'name' => (string) $outlet['name']],
            'products' => $this->pos->products($outletId),
            'tax_percent' => $this->pos->taxPercent(),
            'walk_in_id' => $this->setting->defaultCustomerId(),
            'currency' => $this->setting->currencySymbol(),
            'pageJs' => '/assets/js/pages/pos.js',
        ];
        $data['app_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $this->csrf->attach($this->render('pos/till.html.twig', $data), $token);
    }

    /**
     * The receipt for a sale just rung up.
     *
     * Deliberately reads the order's own stored figures (including the frozen
     * `current_balance`), never a recomputation: a reprinted receipt must show the
     * balance as of that sale, not today's.
     */
    #[Route('/pos/view_invoice', name: 'pos_view_invoice', methods: ['GET'])]
    public function receipt(Request $request): Response
    {
        // The SAME URL the legacy till prints (D5: routes are never renamed). When the
        // till switches over, a bookmark to a receipt still resolves.
        $id = (int) $request->query->get('id', '0');

        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $order = $id > 0 ? $this->sales->order($id) : null;

        if ($order === null) {
            throw $this->createNotFoundException('That receipt does not exist.');
        }

        $user = $this->locale->apply($user, $request);
        $token = $this->csrf->token($request);

        $data = $this->payload->shell($user, 'receipt', 'pos', self::STRINGS);
        $data += [
            'order' => $order,
            'items' => $this->sales->orderItems($id),
            'payments' => $this->sales->orderPayments($id),
            'currency' => $this->setting->currencySymbol(),
            'shop' => [
                'name' => (string) $this->setting->get('site_name', ''),
                'logo' => (string) $this->setting->get('site_logo', ''),
                'tax_number' => (string) $this->setting->get('tax_number', ''),
            ],
            'pageJs' => '',
            'csrf' => $token,
        ];
        $data['app_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $this->render('pos/receipt.html.twig', $data);
    }
}
