<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * KYA-HI POS — Online Store (Customer Self-Service Portal) helpers.
 * -----------------------------------------------------------------------
 * Small shared helpers used by the Shop / Shopadmin controllers and the
 * login routing switch. Runtime never calls any external service.
 *
 * PHP 5.x / 7.x compatible.
 */

if (!function_exists('normalize_phone')) {
    /**
     * Normalize a phone number so lookups and dedup are reliable.
     * - strip every non-digit
     * - 234XXXXXXXXXX (13 digits, leading 234) -> 0XXXXXXXXXX
     * - compare on the LAST 10 digits
     *
     * @param mixed $mobile
     * @return string
     */
    function normalize_phone($mobile)
    {
        if (!is_string($mobile)) {
            $mobile = (string) $mobile;
        }

        $digits = preg_replace('/\D+/', '', $mobile);

        if (strlen($digits) === 13 && substr($digits, 0, 3) === '234') {
            $digits = '0' . substr($digits, 3);
        }

        if (strlen($digits) > 10) {
            $digits = substr($digits, -10);
        }

        return $digits;
    }
}

if (!function_exists('shop_settings')) {
    /**
     * Return the site_setting row (or NULL). Cached per request.
     *
     * @return object|null
     */
    function shop_settings()
    {
        $CI = &get_instance();

        if (isset($CI->shop_settings_row)) {
            return $CI->shop_settings_row;
        }

        if (!isset($CI->db)) {
            return null;
        }

        if (!$CI->db->table_exists('site_setting')) {
            return null;
        }

        $row = $CI->db->get_where('site_setting', array('id' => '1'))->row();
        $CI->shop_settings_row = $row;
        $CI->db->save_queries = false;

        return $row;
    }
}

if (!function_exists('shop_enabled')) {
    /**
     * Is the Online Store toggle switched ON?
     *
     * @return bool
     */
    function shop_enabled()
    {
        $CI = &get_instance();

        if (!isset($CI->db) || !$CI->db->table_exists('site_setting') || !$CI->db->field_exists('ecommerce_enabled', 'site_setting')) {
            return false;
        }

        $row = shop_settings();

        return ($row && (int) $row->ecommerce_enabled === 1);
    }
}

if (!function_exists('shop_online_outlet_id')) {
    /**
     * The single outlet that fulfils online orders.
     * Falls back to the first active outlet.
     *
     * @return int
     */
    function shop_online_outlet_id()
    {
        $CI = &get_instance();
        $row = shop_settings();

        $id = ($row && isset($row->ecommerce_outlet_id) && (int) $row->ecommerce_outlet_id > 0)
            ? (int) $row->ecommerce_outlet_id
            : 0;

        if ($id === 0 && isset($CI->db)) {
            $outlet = $CI->db->order_by('id', 'ASC')->get_where('outlets', array('status' => '1'))->row();
            if ($outlet) {
                $id = (int) $outlet->id;
            }
            $CI->db->save_queries = false;
        }

        return $id;
    }
}

if (!function_exists('shop_low_stock_threshold')) {
    /**
     * Configurable low-stock threshold (default 5).
     *
     * @return int
     */
    function shop_low_stock_threshold()
    {
        $row = shop_settings();
        $threshold = ($row && isset($row->ecommerce_low_stock_threshold)) ? (int) $row->ecommerce_low_stock_threshold : 5;

        return ($threshold > 0) ? $threshold : 5;
    }
}

if (!function_exists('shop_checkout_policy')) {
    /**
     * Checkout stock re-check policy: 'block' (default) or 'allow_backorder'.
     *
     * @return string
     */
    function shop_checkout_policy()
    {
        $row = shop_settings();
        $policy = ($row && isset($row->ecommerce_checkout_stock_policy)) ? $row->ecommerce_checkout_stock_policy : 'block';

        return ($policy === 'allow_backorder') ? 'allow_backorder' : 'block';
    }
}

if (!function_exists('shop_landing_page')) {
    /**
     * What the base URL shows when the store is enabled:
     * 'shop' (default) | 'customer_login' | 'admin_login'.
     *
     * @return string
     */
    function shop_landing_page()
    {
        $row = shop_settings();
        $landing = ($row && isset($row->ecommerce_landing_page)) ? $row->ecommerce_landing_page : 'shop';

        if (!in_array($landing, array('shop', 'customer_login', 'admin_login'), true)) {
            $landing = 'shop';
        }

        return $landing;
    }
}

if (!function_exists('shop_show_images')) {
    /**
     * Should product photos be shown on the storefront? Off by default;
     * when off a cart placeholder is shown instead.
     *
     * @return bool
     */
    function shop_show_images()
    {
        $row = shop_settings();

        return ($row && isset($row->ecommerce_show_images) && (int) $row->ecommerce_show_images === 1);
    }
}

if (!function_exists('shop_currency_symbol')) {
    /**
     * Display currency symbol (reuses Constant_model when available).
     *
     * @return string
     */
    function shop_currency_symbol()
    {
        $CI = &get_instance();

        if (isset($CI->Constant_model) && method_exists($CI->Constant_model, 'currency_symbol')) {
            return $CI->Constant_model->currency_symbol();
        }

        $row = shop_settings();

        return ($row && isset($row->currency)) ? $row->currency : '';
    }
}

if (!function_exists('shop_payment_whatsapp')) {
    /**
     * WhatsApp number customers send their payment proof to.
     * Digits and leading "+" only; empty when not configured.
     *
     * @return string
     */
    function shop_payment_whatsapp()
    {
        $row = shop_settings();
        $num = ($row && isset($row->payment_whatsapp_number)) ? trim((string) $row->payment_whatsapp_number) : '';

        return preg_replace('/[^\d+]/', '', $num);
    }
}

if (!function_exists('shop_payment_bank_details')) {
    /**
     * Bank transfer details shown to the customer at checkout.
     *
     * @return array
     */
    function shop_payment_bank_details()
    {
        $row = shop_settings();

        return array(
            'bank_name'      => ($row && isset($row->payment_bank_name)) ? $row->payment_bank_name : '',
            'account_name'   => ($row && isset($row->payment_account_name)) ? $row->payment_account_name : '',
            'account_number' => ($row && isset($row->payment_account_number)) ? $row->payment_account_number : '',
        );
    }
}

if (!function_exists('shop_payment_has_bank')) {
    /**
     * Has the owner configured any bank transfer details?
     *
     * @return bool
     */
    function shop_payment_has_bank()
    {
        $bank = shop_payment_bank_details();

        return !empty($bank['bank_name']) || !empty($bank['account_name']) || !empty($bank['account_number']);
    }
}

if (!function_exists('shop_notify')) {
    /**
     * Record one order-stage notification for a customer (drives the bell
     * icon and browser notifications). No-op when the table is missing.
     *
     * @param int    $customer_id
     * @param int    $order_id
     * @param string $order_number
     * @param string $stage
     * @param string $message
     */
    function shop_notify($customer_id, $order_id, $order_number, $stage, $message)
    {
        $CI = &get_instance();
        if (!isset($CI->db)) {
            return;
        }
        if (!$CI->db->table_exists('shop_notifications')) {
            return;
        }

        $CI->db->insert('shop_notifications', array(
            'customer_id'      => (int) $customer_id,
            'order_id'         => (int) $order_id,
            'order_number'     => $order_number,
            'stage'            => $stage,
            'message'          => $message,
            'read_at'          => null,
            'created_datetime' => date('Y-m-d H:i:s', time()),
        ));
        $CI->db->save_queries = false;
    }
}

if (!function_exists('shop_pin_hash')) {
    /**
     * Hash a customer PIN in a way that works on old AND new PHP.
     * Prefers password_hash() (bcrypt) when available; falls back to
     * sha256 so activation never breaks on older PHP versions.
     *
     * @param string $pin
     * @return string
     */
    function shop_pin_hash($pin)
    {
        if (function_exists('password_hash')) {
            $hash = @password_hash($pin, PASSWORD_DEFAULT);
            if ($hash !== false && $hash !== null) {
                return $hash;
            }
        }

        return hash('sha256', (string) $pin);
    }
}

if (!function_exists('shop_pin_verify')) {
    /**
     * Verify a customer PIN against a stored hash (bcrypt or sha256).
     *
     * @param string $pin
     * @param string $hash
     * @return bool
     */
    function shop_pin_verify($pin, $hash)
    {
        if (empty($hash)) {
            return false;
        }

        // bcrypt hashes start with '$'; legacy sha256 hashes are 64 hex chars.
        if ($hash[0] === '$' && function_exists('password_verify')) {
            return @password_verify($pin, $hash);
        }

        return hash('sha256', (string) $pin) === $hash;
    }
}

if (!function_exists('shop_price_mode')) {
    /**
     * Which price customers see on the storefront:
     * 'retail' (default) or 'wholesale' (only when a wholesale price exists).
     *
     * @return string
     */
    function shop_price_mode()
    {
        $row  = shop_settings();
        $mode = ($row && isset($row->ecommerce_price_mode)) ? $row->ecommerce_price_mode : 'retail';

        return ($mode === 'wholesale') ? 'wholesale' : 'retail';
    }
}

if (!function_exists('shop_customer_price_mode')) {
    /**
     * Effective price mode for the CURRENT customer. A logged-in customer
     * can have a per-customer override (VIP wholesale); otherwise the
     * site-wide ecommerce_price_mode applies.
     *
     * @return string
     */
    function shop_customer_price_mode()
    {
        $CI = &get_instance();

        $customer_id = isset($CI->session) ? $CI->session->userdata('shop_customer_id') : null;
        if (!empty($customer_id) && isset($CI->db)) {
            $row = $CI->db->get_where('customers', array('id' => (int) $customer_id))->row();
            $CI->db->save_queries = false;
            if ($row && isset($row->shop_price_mode) && $row->shop_price_mode === 'wholesale') {
                return 'wholesale';
            }
        }

        return shop_price_mode();
    }
}

if (!function_exists('shop_selling_price')) {
    /**
     * Selling price for a product on the storefront. Controlled by the
     * current customer's price mode (per-customer override or site default):
     * retail by default, wholesale when enabled and a wholesale price exists.
     *
     * @param object $product
     * @return float
     */
    function shop_selling_price($product)
    {
        if (shop_customer_price_mode() === 'wholesale'
            && isset($product->wholesale_price)
            && (float) $product->wholesale_price > 0) {
            return (float) $product->wholesale_price;
        }

        return isset($product->retail_price) ? (float) $product->retail_price : 0.0;
    }
}

if (!function_exists('shop_customer_logged_in')) {
    /**
     * Is a customer currently signed in to the storefront?
     *
     * @return bool
     */
    function shop_customer_logged_in()
    {
        $CI = &get_instance();
        $id = $CI->session->userdata('shop_customer_id');

        return !empty($id);
    }
}

if (!function_exists('shop_customer_id')) {
    /**
     * Current signed-in customer id (or null).
     *
     * @return int|null
     */
    function shop_customer_id()
    {
        $CI = &get_instance();
        $id = $CI->session->userdata('shop_customer_id');

        return (!empty($id)) ? (int) $id : null;
    }
}
