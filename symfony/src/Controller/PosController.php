<?php

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\HoldRepository;
use App\Repository\LedgerRepository;
use App\Repository\PaymentMethodRepository;
use App\Repository\PosRepository;
use App\Repository\SaleRepository;
use App\Repository\SetRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Ui\LocaleOverride;
use App\Ui\LogoStore;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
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
        // Held bills (P3c).
        'hold', 'opened_hold', 'hold_ref_number', 'order_bill', 'bill_number',
        'sales_person', 'note', 'resume_bill', 'discard', 'today_sales',
        'add_new_customer', 'collection_sets', 'set', 'sets', 'not_sellable',
        'print_sales_report', 'summary_only', 'with_items',
        'remove_set', 'set_out_of_stock',
        'linked_business', 'supply_sale_hint',
        // Receipt and A4 invoice (print_invoice.php / print_invoice_a4.php).
        'payment_receipt', 'sale_invoice', 'sales_person', 'generated_by',
        'authorized_sign_stamp', 'outstanding_balance', 'account_balance',
        'outstanding_amount_due', 'deposit_credit_note', 'sale_adjusted_note',
        'difference_collected', 'credited_to_account', 'refunded_to_customer',
        'added_to_account', 'amount_to_pay', 'net_paid', 'print_a4', 'share',
        'back_to_pos', 'print_small_receipt', 'email', 'unpaid_amount', 'sub_total',
        'grand_total', 'sale_id', 'mobile', 'description', 'walk_in_customer_name',
        'pos_amount', 'transfer_amount', 'available_deposit', 'use_deposit',
        'gift_card_number', 'walk_in_no_debit', 'edit', 'pos_card_not_valid',
        // Debit sales: on-credit figure and the deposit-first round trip.
        'on_credit', 'complete_credit_sale', 'take_deposit_first', 'deposit_auto_applied',
        // Cash deposit slip (`print_deposit.php`).
        'cash_deposit_slip', 'sign_company_stamp', 'received_by',
        // Offline till (F4.3): the pill in the top bar and what blocks a payment
        // while the line is down.
        'offline_pos', 'offline_not_synced', 'offline_sale_saved',
        'offline_credit_blocked_title', 'offline_deposit_blocked',
        'offline_giftcard_blocked', 'offline_hold_blocked',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly PosRepository $pos,
        private readonly SettingRepository $setting,
        private readonly SaleRepository $sales,
        private readonly HoldRepository $holds,
        private readonly SetRepository $sets,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly PaymentMethodRepository $methods,
        private readonly LedgerRepository $ledger,
        private readonly LogoStore $logo,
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
        $queryOutlet = $request->query->get('outlet');
        $outletId = 0;
        $rememberOutlet = false;

        if ($user->role === 1) {
            // Same rule as Pos::index(): a head-office operator remembers the
            // selected outlet in the `outlet` cookie (three hours) and goes
            // straight to that till on the next visit.
            if ($queryOutlet !== null) {
                $outletId = (int) $queryOutlet;
                if ($outletId > 0) { $rememberOutlet = true; }
            }

            if ($outletId <= 0 && $queryOutlet === null) {
                $cookieOutlet = (int) $request->cookies->get('outlet', 0);
                if ($cookieOutlet > 0 && $this->pos->outlet($cookieOutlet) !== null) {
                    $outletId = $cookieOutlet;
                }
            }

            if ($outletId <= 0) {
                $data = $this->payload->shell($user, 'choose_outlet', 'pos', self::STRINGS);
                $data += [
                    'csrf' => $this->csrf->token($request),
                    'outlets' => $outlets,
                    'pageJs' => '',
                ];
                $data['app_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                return $this->render('pos/choose_outlet.html.twig', $data);
            }
        } else {
            $outletId = $user->outlet;
        }

        $outlet = $this->pos->outlet($outletId) ?? ['id' => $outletId, 'name' => ''];

        if ($user->role !== 1 && $outletId !== $user->outlet) {
            return new Response('That outlet is not yours.', Response::HTTP_FORBIDDEN);
        }

        $token = $this->csrf->token($request);
        $collectionOn = $this->sets->enabled();
        $data = $this->payload->shell($user, 'pos', 'pos', self::STRINGS);
        $data += [
            'csrf' => $token,
            'outlet' => ['id' => (int) $outlet['id'], 'name' => (string) $outlet['name']],
            'products' => $this->pos->products($outletId),
            'tax_percent' => $this->pos->taxPercent(),
            'walk_in_id' => $this->setting->defaultCustomerId(),
            'currency' => $this->setting->currencySymbol(),
            'allow_hold' => $this->permissions->can($user, 'pos.hold'),
            // Collection sets ride along with the page, like the legacy till's
            // window.POS.sets: the tiles and the cart both read one list.
            'collection_sale' => $collectionOn,
            'sets' => array_values($collectionOn ? $this->sets->forOutlet($outletId) : []),
            'allow_add_customer' => $this->permissions->can($user, 'customers.add'),
            'payment_methods' => array_values(array_map(
                static fn (array $m): array => ['id' => (string) $m['id'], 'name' => (string) $m['name']],
                array_filter($this->methods->all(), static fn (array $m): bool => (string) $m['status'] === '1')
            )),
            'pageJs' => '/assets/js/pages/pos.js',
        ];
        $data['app_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $response = $this->csrf->attach($this->render('pos/till.html.twig', $data), $token);

        if ($rememberOutlet) {
            $this->rememberOutlet($response, $outletId);
        }

        return $response;
    }

    /** Legacy `Pos::updateOwnerOutlet`: remember the outlet cookie, then go to the till. */
    #[Route('/pos/updateOwnerOutlet', name: 'pos_update_owner_outlet', methods: ['GET'])]
    public function updateOwnerOutlet(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        if ($user->role !== 1) {
            return $this->redirect('/pos');
        }

        $outletId = (int) $request->query->get('outlet_id', '0');

        if ($outletId <= 0 || $this->pos->outlet($outletId) === null) {
            return $this->redirect('/pos');
        }

        $response = new RedirectResponse('/pos');

        return $this->rememberOutlet($response, $outletId);
    }

    private function rememberOutlet(Response $response, int $outletId): Response
    {
        $response->headers->setCookie(
            Cookie::create('outlet', (string) $outletId, time() + 10800, '/', null, false, false)
        );

        return $response;
    }

    /**
     * The 80 mm receipt for a sale just rung up.
     *
     * Deliberately reads the order's own stored figures (including the frozen
     * `current_balance`), never a recomputation: a reprinted receipt must show the
     * balance as of that sale, not today's. The markup, print CSS and terms are a
     * direct port of the CodeIgniter `print_invoice.php`.
     */
    #[Route('/pos/view_invoice', name: 'pos_view_invoice', methods: ['GET'])]
    public function receipt(Request $request): Response
    {
        return $this->invoiceView($request, 'pos/receipt.html.twig', $this->translator->t('receipt', $this->localeFromRequest($request)));
    }

    /** A4 sale document — port of the legacy `print_invoice_a4.php`. */
    #[Route('/pos/view_invoice_a4', name: 'pos_view_invoice_a4', methods: ['GET'])]
    public function invoiceA4(Request $request): Response
    {
        return $this->invoiceView($request, 'pos/print_invoice_a4.html.twig', $this->translator->t('print_a4', $this->localeFromRequest($request)));
    }

    /**
     * The 80 mm cash deposit slip — port of the legacy `print_deposit.php`,
     * reached from the ledger lists as `/pos/deposit?id=<order>`.
     *
     * It reprints the LAST payment recorded on the order and the balance frozen
     * on that sale (falling back to the as-of balance for older rows), so a
     * reprint answers the same question the original slip answered.
     */
    #[Route('/pos/deposit', name: 'pos_deposit', methods: ['GET'])]
    #[Route('/pos/print_deposit', name: 'pos_print_deposit', methods: ['GET'])]
    public function depositSlip(Request $request): Response
    {
        $id = (int) $request->query->get('id', '0');
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $order = $id > 0 ? $this->sales->order($id) : null;

        if ($order === null) {
            throw $this->createNotFoundException('That sale does not exist.');
        }

        $user = $this->locale->apply($user, $request);
        $token = $this->csrf->token($request);
        $locale = $user->locale;
        $dateFormat = (string) $this->setting->get('datetime_format', 'd-m-Y') ?: 'd-m-Y';

        // Legacy: the newest payment row on the order (ORDER BY id DESC LIMIT 1).
        $payments = $this->sales->orderPayments($id);
        $last = $payments === [] ? null : $payments[\count($payments) - 1];
        $payment = null;

        if ($last !== null) {
            $methodId = (string) ($last['payment_method_id'] ?? '');
            $number = (string) ($last['number'] ?? '');
            $displayNumber = '';

            if (\in_array($methodId, ['3', '4'], true)) {
                $displayNumber = 'Card Number : ' . $number;
            } elseif ($methodId === '5') {
                $displayNumber = 'Cheque Number : ' . $number;
            } elseif ($methodId === '7') {
                $displayNumber = 'Gift Card Number : ' . $number;
            }

            $created = (string) ($last['created_datetime'] ?? '');
            $payment = [
                'method_name' => (string) ($last['payment_method_name'] ?? ''),
                'amount' => (float) ($last['payment_amount'] ?? 0),
                'display_number' => $displayNumber,
                'date' => $created !== '' ? date($dateFormat, (int) strtotime($created)) : '',
            ];
        }

        $storedBalance = trim((string) ($order['current_balance'] ?? ''));
        $totalUnpaidAmt = $storedBalance !== ''
            ? (float) $storedBalance
            : $this->ledger->balanceAsOf(
                (int) ($order['customer_id'] ?? 0),
                (string) ($order['ordered_datetime'] ?? '')
            );

        $title = $this->translator->t('cash_deposit_slip', $locale);
        $data = $this->payload->shell($user, $title, 'pos', self::STRINGS);
        $data += [
            'order' => $order,
            'payment' => $payment,
            'total_unpaid_amt' => $totalUnpaidAmt,
            'receipt_lang' => $locale,
            'logo_url' => $this->logo->url((string) $this->setting->get('site_logo', '')),
            'staff_name' => $this->sales->userName((int) ($order['created_user_id'] ?? 0)),
            'pageJs' => '',
            'csrf' => $token,
        ];
        $data['app_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $this->render('pos/deposit.html.twig', $data);
    }

    private function localeFromRequest(Request $request): string
    {
        $lang = $request->query->get('lang');

        return \is_string($lang) && \in_array($lang, Translator::SUPPORTED, true) ? $lang : 'english';
    }

    private function invoiceView(Request $request, string $template, string $title): Response
    {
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
        $locale = $user->locale;
        $dateFormat = (string) $this->setting->get('datetime_format', 'd-m-Y') ?: 'd-m-Y';
        $currency = $this->setting->currencySymbol();

        $items = $this->sales->orderItems($id);
        $payments = $this->sales->orderPayments($id);

        // The 80 mm receipt groups duplicate product codes (as the legacy slip does).
        $grouped = [];
        foreach ($items as $item) {
            $code = (string) $item['product_code'];
            if (isset($grouped[$code])) {
                $grouped[$code]['qty'] += (float) $item['qty'];
            } else {
                $grouped[$code] = [
                    'product_code' => $code,
                    'product_name' => (string) $item['product_name'],
                    'price' => (float) $item['price'],
                    'qty' => (float) $item['qty'],
                ];
            }
        }
        ksort($grouped);

        $totalItemAmt = 0.0;
        $totalItemQty = 0.0;
        foreach ($grouped as &$g) {
            $g['qty_display'] = self::qtyToFraction((float) $g['qty']);
            $g['line_total'] = (float) $g['qty'] * (float) $g['price'];
            $totalItemAmt += $g['line_total'];
            $totalItemQty += (float) $g['qty'];
        }
        unset($g);

        foreach ($items as &$it) {
            $it['qty_display'] = self::qtyToFraction((float) $it['qty']);
            $it['line_total'] = (float) $it['qty'] * (float) $it['price'];
        }
        unset($it);

        $totalPaidAmt = 0.0;
        $paymentRows = [];
        foreach ($payments as $payment) {
            $amount = (float) $payment['payment_amount'];
            $totalPaidAmt += $amount;

            if ($amount <= 0) {
                continue;
            }

            $number = (string) ($payment['number'] ?? '');
            $methodId = (string) ($payment['payment_method_id'] ?? '');
            $displayNumber = '';

            if (\in_array($methodId, ['3', '4'], true)) {
                $displayNumber = 'Card Number : ' . $number;
            } elseif ($methodId === '5') {
                $displayNumber = 'Cheque Number : ' . $number;
            } elseif ($methodId === '7') {
                $displayNumber = 'Gift Card Number : ' . $number;
            }

            $created = (string) ($payment['created_datetime'] ?? '');
            $paymentRows[] = [
                'method_name' => (string) ($payment['payment_method_name'] ?? ''),
                'amount' => $amount,
                'number' => $number,
                'display_number' => $displayNumber,
                'date' => $created !== '' ? date($dateFormat, (int) strtotime($created)) : '',
            ];
        }

        $grandTotal = (float) $order['grandtotal'];
        $subTotal = (float) $order['subtotal'];
        $discountTotal = (float) ($order['discount_total'] ?? 0);
        $tax = (float) ($order['tax'] ?? 0);
        $returnChange = (float) ($order['return_change'] ?? 0);
        $discountPercentage = (string) ($order['discount_percentage'] ?? '');
        $payMethodId = (string) ($order['payment_method'] ?? '');
        $payMethodName = (string) ($order['payment_method_name'] ?? '');
        $customerId = (int) ($order['customer_id'] ?? 0);

        $edit = $this->sales->latestEdit($id);
        $editDiff = 0.0;
        $editSettleMode = '';
        if ($edit !== null) {
            $editDiff = round((float) ($edit['new_grandtotal'] ?? 0) - (float) ($edit['old_grandtotal'] ?? 0), 2);
            $editSettleMode = (string) ($edit['settle_mode'] ?? '');
            if ($editSettleMode === '') {
                $note = strtolower((string) ($edit['note'] ?? ''));
                if (strpos($note, 'refunded') !== false) {
                    $editSettleMode = 'refund';
                } elseif (strpos($note, 'credit') !== false) {
                    $editSettleMode = 'credit';
                } elseif (strpos($note, 'collected') !== false) {
                    $editSettleMode = 'collect';
                } elseif (strpos($note, 'balance') !== false) {
                    $editSettleMode = 'account';
                }
            }
        }

        $refundAmt = ($editSettleMode === 'refund' && $editDiff < 0) ? abs($editDiff) : 0.0;
        $netPaidAmt = round($totalPaidAmt - $refundAmt, 2);
        $unpaidAmt = $netPaidAmt - $grandTotal;
        $saleBalance = round($grandTotal - $netPaidAmt, 2);

        $storedBalance = trim((string) ($order['current_balance'] ?? ''));
        $totalUnpaidAmt = $storedBalance !== ''
            ? (float) $storedBalance
            : $this->ledger->balanceAsOf($customerId, (string) ($order['ordered_datetime'] ?? ''));

        $settleLabel = '';
        $settleAmount = 0.0;
        $settleCaption = '';
        $tr = fn (string $key): string => $this->translator->t($key, $locale);

        if ($editSettleMode === 'collect' && $editDiff > 0) {
            $settleLabel = $tr('difference_collected');
            $settleAmount = $editDiff;
        } elseif ($editSettleMode === 'credit' && $editDiff < 0) {
            $settleLabel = $tr('credited_to_account');
            $settleAmount = abs($editDiff);
        } elseif ($editSettleMode === 'refund' && $editDiff < 0) {
            $settleLabel = $tr('refunded_to_customer');
            $settleAmount = abs($editDiff);
        } elseif ($saleBalance > 0) {
            $settleLabel = $tr('amount_to_pay');
            $settleAmount = $saleBalance;
            if ($editSettleMode === 'account') {
                $settleCaption = $tr('added_to_account');
            }
        }

        $staffName = $this->sales->userName((int) ($order['created_user_id'] ?? 0));
        $orderedDtm = date($dateFormat . ' H:i A', (int) strtotime((string) $order['ordered_datetime']));
        $docTitle = $payMethodId === '6' ? $tr('sale_invoice') : $tr('payment_receipt');

        $data = $this->payload->shell($user, $title, 'pos', self::STRINGS);
        $data += [
            'order' => $order,
            'items' => $items,
            'grouped_items' => $grouped,
            'payment_rows' => $paymentRows,
            'currency' => $currency,
            'receipt_lang' => $locale,
            'logo_url' => $this->logo->url((string) $this->setting->get('site_logo', '')),
            'ordered_dtm' => $orderedDtm,
            'staff_name' => $staffName,
            'doc_title' => $docTitle,
            'pay_method_name' => $payMethodName,
            'grand_total' => $grandTotal,
            'sub_total' => $subTotal,
            'discount_total' => $discountTotal,
            'discount_percentage' => $discountPercentage,
            'tax_amt' => $tax,
            'return_change' => $returnChange,
            'total_paid_amt' => $totalPaidAmt,
            'refund_amt' => $refundAmt,
            'net_paid_amt' => $netPaidAmt,
            'unpaid_amt' => $unpaidAmt,
            'sale_balance' => $saleBalance,
            'total_unpaid_amt' => $totalUnpaidAmt,
            'total_item_amt' => $totalItemAmt,
            'total_item_qty_display' => self::qtyToFraction($totalItemQty),
            'edit_settle_mode' => $editSettleMode,
            'settle_label' => $settleLabel,
            'settle_amount' => $settleAmount,
            'settle_caption' => $settleCaption,
            'shop' => [
                'name' => (string) $this->setting->get('site_name', ''),
                'logo' => (string) $this->setting->get('site_logo', ''),
                'tax_number' => (string) $this->setting->get('tax_number', ''),
            ],
            'pageJs' => '',
            'csrf' => $token,
        ];
        $data['app_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $this->render($template, $data);
    }

    /** Quantity as a shop writes it: 0.5 -> 1/2, 1.5 -> 1 1/2 (port of qty_to_fraction). */
    private static function qtyToFraction(float $qty): string
    {
        $sign = $qty < 0 ? '-' : '';
        $value = abs($qty);

        if ($value < 0.0001) {
            return '0';
        }

        if (abs($value - round($value)) < 0.0001) {
            return $sign . (string) (int) round($value);
        }

        $whole = (int) floor($value);
        $frac = $value - $whole;

        foreach ([2, 3, 4, 5, 6, 8] as $den) {
            $num = (int) round($frac * $den);
            if ($num < 1 || $num >= $den) {
                continue;
            }
            if (abs($frac - ($num / $den)) > 0.01) {
                continue;
            }
            $a = $num;
            $b = $den;
            while ($b !== 0) {
                $t = $a % $b;
                $a = $b;
                $b = $t;
            }
            $gcd = $a ?: 1;

            return $sign . ($whole > 0 ? $whole . ' ' : '') . ($num / $gcd) . '/' . ($den / $gcd);
        }

        return $sign . rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }

    /**
     * The hold slip (`/pos/view_hold?id=`) — the SAME URL the legacy till opens
     * after "Save to Opened Bills", so a bookmark or a reprint still resolves.
     *
     * It prints the frozen figures written when the bill was held, never today's
     * prices: an open bill is a promise made to a customer at a moment in time.
     */
    #[Route('/pos/view_hold', name: 'pos_view_hold', methods: ['GET'])]
    public function holdSlip(Request $request): Response
    {
        $id = (int) $request->query->get('id', '0');

        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $bill = $this->holds->find($id);

        if ($bill === null) {
            throw $this->createNotFoundException('That held bill does not exist, or it has already been completed.');
        }

        $user = $this->locale->apply($user, $request);
        $token = $this->csrf->token($request);
        $dateFormat = (string) $this->setting->get('datetime_format', 'd-m-Y') ?: 'd-m-Y';

        // Same lookups as print_hold.php: the outlet header/footer, the live
        // customer (falling back to the name frozen on the hold), the person who
        // held the bill, and the legacy product_cat map read with the product code.
        $outlet = $this->pos->outlet((int) ($bill['outlet_id'] ?? 0)) ?? [];
        $customer = $this->holds->customer((int) ($bill['customer_id'] ?? 0));
        $categoryMap = $this->holds->categoryNames();

        $items = $this->holds->items($id);
        $totalItemAmt = 0.0;
        $totalItemQty = 0.0;
        foreach ($items as &$item) {
            $item['qty_display'] = self::qtyToFraction((float) $item['qty']);
            $item['line_total'] = (float) $item['qty'] * (float) $item['price'];
            $item['category_name'] = $categoryMap[(string) $item['code']] ?? '';
            $totalItemAmt += $item['line_total'];
            $totalItemQty += (float) $item['qty'];
        }
        unset($item);

        $grandTotal = (float) ($bill['grandtotal'] ?? 0);
        $title = ($this->translator->t('bill_number', $user->locale) ?: 'Bill No') . ' : ' . (string) ($bill['ref_number'] ?? '');

        $data = $this->payload->shell($user, $title, 'pos', self::STRINGS);
        $data += [
            'bill' => $bill,
            'items' => $items,
            'outlet' => [
                'name' => (string) ($outlet['name'] ?? ''),
                'address' => (string) ($outlet['address'] ?? ''),
                'contact_number' => (string) ($outlet['contact_number'] ?? ''),
                'receipt_footer' => (string) ($outlet['receipt_footer'] ?? ''),
            ],
            'customer_name' => (string) ($customer['fullname'] ?? $bill['fullname'] ?? ''),
            'customer_mobile' => (string) ($customer['mobile'] ?? $bill['mobile'] ?? ''),
            'staff_name' => $this->sales->userName((int) ($bill['created_user_id'] ?? 0)),
            'ordered_dtm' => date($dateFormat . ' H:i A', (int) strtotime((string) $bill['created_datetime'])),
            'logo_url' => $this->logo->url((string) $this->setting->get('site_logo', '')),
            'total_item_qty_display' => self::qtyToFraction($totalItemQty),
            'total_item_amt' => $totalItemAmt,
            'discount_total' => (float) ($bill['discount_total'] ?? 0),
            'sub_total' => (float) ($bill['subtotal'] ?? 0),
            'tax_amt' => (float) ($bill['tax'] ?? 0),
            'grand_total' => $grandTotal,
            'total_paid_amt' => 0.0,
            'return_change' => 0.0,
            'unpaid_amt' => 0.0 - $grandTotal,
            'pageJs' => '',
            'csrf' => $token,
        ];

        return $this->render('pos/hold_slip.html.twig', $data);
    }
}
