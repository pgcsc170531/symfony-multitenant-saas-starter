<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Paystack — online payment, when it is switched on (stage S9).
 *
 * The shape is PaySync's `Landlord\Billing\PaymentOptions` + gateway client:
 *
 *   • SECRETS LIVE IN THE ENVIRONMENT (`PAYSTACK_PUBLIC_KEY`,
 *     `PAYSTACK_SECRET_KEY`). A database dump can never leak a live key, and a
 *     key can be rotated without touching a row.
 *   • "ARE WE TAKING CARD PAYMENTS TODAY?" is a commercial decision, so that
 *     one boolean is a platform setting, not a deploy.
 *   • IT FAILS CLOSED. No key, no switch, unknown provider, non-200 answer: the
 *     answer is "not available". The failure mode of a payment integration must
 *     be a missing button, never a taken payment nobody can reconcile.
 *   • THE AMOUNT IS CHECKED SERVER-SIDE against the invoice before anything is
 *     recorded. A gateway that says "success" for ₦1 against a ₦25,000 invoice
 *     is a failed payment that looks like a successful one.
 *
 * Settlement stays in ONE place: everything here returns facts, and
 * `PlatformBilling::settle()` (via the caller) moves the money.
 */
class Paystack
{
    const API = 'https://api.paystack.co';

    /** @var CI_Controller */
    private $ci;

    /** @var BillingSettings */
    private $settings;

    public function __construct()
    {
        $this->ci = &get_instance();

        require_once APPPATH . 'libraries/Tenancy/BillingSettings.php';
        $this->settings = new BillingSettings();
    }

    /**
     * @return bool
     */
    public function enabled()
    {
        return $this->settings->flag('online_payments')
            && $this->secret() !== ''
            && $this->public_key() !== '';
    }

    /**
     * @return string
     */
    public function public_key()
    {
        return $this->env('PAYSTACK_PUBLIC_KEY');
    }

    /**
     * Would a payment taken right now be real money? Shown to the operator so a
     * test key in production is visible, not silent.
     *
     * @return string test|live|none
     */
    public function key_mode()
    {
        $secret = $this->secret();

        if ($secret === '') {
            return 'none';
        }

        return strpos($secret, 'sk_live_') === 0 ? 'live' : 'test';
    }

    /**
     * Start a transaction and get the hosted checkout URL.
     *
     * @param string $reference our own reference (one per attempt)
     * @param float  $amount    major units (naira)
     * @param string $email     payer email
     * @param string $callback  absolute URL to return to
     * @param array  $metadata
     * @return array{ok:bool,message:string,authorization_url:?string}
     */
    public function init($reference, $amount, $email, $callback, array $metadata = array())
    {
        if (!$this->enabled()) {
            return array('ok' => false, 'message' => 'Online payment is not enabled.', 'authorization_url' => null);
        }

        if ($amount <= 0) {
            return array('ok' => false, 'message' => 'There is nothing left to pay on this invoice.', 'authorization_url' => null);
        }

        $payload = array(
            'email'        => $email,
            'amount'       => (int) round($amount * 100),   // Paystack works in kobo
            'reference'    => $reference,
            'currency'     => $this->settings->get('currency', 'NGN'),
            'callback_url' => $callback,
            'metadata'     => $metadata,
        );

        $res = $this->api('POST', '/transaction/initialize', $payload);

        if (!$res['ok'] || empty($res['data']['authorization_url'])) {
            return array(
                'ok'                => false,
                'message'           => $res['message'] !== '' ? $res['message'] : 'The payment provider did not answer.',
                'authorization_url' => null,
            );
        }

        return array(
            'ok'                => true,
            'message'           => 'Redirecting to the payment page.',
            'authorization_url' => $res['data']['authorization_url'],
        );
    }

    /**
     * Verify a transaction server-side.
     *
     * @param string $reference
     * @return array{ok:bool,message:string,amount:float,currency:string,data:array}
     */
    public function verify($reference)
    {
        if (!$this->enabled()) {
            return array('ok' => false, 'message' => 'Online payment is not enabled.', 'amount' => 0.0, 'currency' => '', 'data' => array());
        }

        $res = $this->api('GET', '/transaction/verify/' . rawurlencode($reference));

        if (!$res['ok'] || empty($res['data'])) {
            return array('ok' => false, 'message' => $res['message'], 'amount' => 0.0, 'currency' => '', 'data' => array());
        }

        $data = $res['data'];

        if (!isset($data['status']) || $data['status'] !== 'success') {
            return array(
                'ok'       => false,
                'message'  => 'The payment was not successful (' . (isset($data['status']) ? $data['status'] : 'unknown') . ').',
                'amount'   => 0.0,
                'currency' => isset($data['currency']) ? $data['currency'] : '',
                'data'     => $data,
            );
        }

        return array(
            'ok'       => true,
            'message'  => 'Payment verified.',
            'amount'   => round(((int) $data['amount']) / 100, 2),
            'fee'      => isset($data['fees']) ? round(((int) $data['fees']) / 100, 2) : 0.0,
            'currency' => isset($data['currency']) ? $data['currency'] : '',
            'data'     => $data,
        );
    }

    /**
     * Paystack signs the RAW body with the secret key: HMAC-SHA512.
     *
     * @param string $raw_body
     * @param string $signature header x-paystack-signature
     * @return bool
     */
    public function signature_ok($raw_body, $signature)
    {
        $secret = $this->secret();

        if ($secret === '' || $signature === '' || $raw_body === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha512', $raw_body, $secret), (string) $signature);
    }

    /**
     * Our own reference for an attempt. Prefixed so it is obvious in the
     * Paystack dashboard and cannot collide with an operator's bank reference.
     *
     * @param object $invoice
     * @return string
     */
    public function reference_for($invoice)
    {
        return 'SP-' . $invoice->invoice_no . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
    }

    /* ------------------------------------------------------------------ */

    /**
     * @param string     $method
     * @param string     $path
     * @param array|null $payload
     * @return array{ok:bool,message:string,data:array}
     */
    private function api($method, $path, $payload = null)
    {
        if (!function_exists('curl_init')) {
            return array('ok' => false, 'message' => 'The server has no curl extension.', 'data' => array());
        }

        $ch = curl_init(self::API . $path);

        $headers = array(
            'Authorization: Bearer ' . $this->secret(),
            'Content-Type: application/json',
            'Accept: application/json',
        );

        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
        ));

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }

        $body   = curl_exec($ch);
        $errno  = curl_errno($ch);
        $error  = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($errno !== 0) {
            return array('ok' => false, 'message' => 'Could not reach the payment provider: ' . $error, 'data' => array());
        }

        $json = json_decode((string) $body, true);

        if (!is_array($json)) {
            return array('ok' => false, 'message' => 'The payment provider returned an unreadable answer.', 'data' => array());
        }

        $ok = ($status >= 200 && $status < 300 && !empty($json['status']));

        return array(
            'ok'      => $ok,
            'message' => isset($json['message']) ? (string) $json['message'] : '',
            'data'    => isset($json['data']) && is_array($json['data']) ? $json['data'] : array(),
        );
    }

    /**
     * @return string
     */
    private function secret()
    {
        return $this->env('PAYSTACK_SECRET_KEY');
    }

    /**
     * @param string $name
     * @return string
     */
    private function env($name)
    {
        $value = getenv($name);

        return $value === false ? '' : trim($value);
    }
}
