<?php

declare(strict_types=1);

namespace App\Billing;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Paystack, for collecting a subscription payment.
 *
 * Port of `application/libraries/Tenancy/Paystack.php` (itself PaySync's
 * `landlord/Billing/Payment/PaystackGateway.php`). Three properties are copied
 * deliberately:
 *
 * 1. **Hosted checkout, not an embedded form.** `transaction/initialize` returns
 *    an `authorization_url` on Paystack's own domain; card details never reach
 *    this server, so it is never in a PCI scope and no provider script is loaded
 *    onto a page that also renders a shop's books.
 * 2. **The secret key is only ever an Authorization header.** It is never read
 *    back, printed, logged or put in a template. `enabled()` also requires the
 *    platform switch (`landlord_settings.online_payments`) to be on — a key in
 *    the environment is not on its own permission to take money.
 * 3. **An HTTP 200 is not a payment.** `initialize` succeeding only means a
 *    checkout page exists. A payment is confirmed by `verify()` on the browser's
 *    return, or by a webhook whose signature checks out — and both funnel into
 *    the one settlement in `PlatformBilling::settle()`.
 *
 * The reference is the idempotency key, and it is the legacy shape
 * `SP<invoice id>-<first 10 chars of the invoice public token>`: the webhook
 * finds the invoice from it alone, without a lookup table, and a replayed
 * event settles nothing twice.
 */
final class PaystackGateway
{
    private const API = 'https://api.paystack.co';

    public function __construct(
        private readonly BillingSettings $settings,
        #[Autowire('%env(string:default::SP_PAYSTACK_SECRET_KEY)%')] private readonly string $secretKey,
        #[Autowire('%env(string:default::SP_PAYSTACK_PUBLIC_KEY)%')] private readonly string $publicKey,
        #[Autowire('%env(default:sp_paystack_api:SP_PAYSTACK_BASE_URL)%')] private readonly string $baseUrl = self::API,
    ) {
    }

    /**
     * Would a payment taken right now be real money? Fails closed: the platform
     * switch, the secret key and the public key all have to be present.
     */
    public function enabled(): bool
    {
        return $this->settings->flag('online_payments')
            && trim($this->secretKey) !== ''
            && trim($this->publicKey) !== '';
    }

    /** test|live|none — shown so a test key in production is visible, not silent. */
    public function keyMode(): string
    {
        $secret = trim($this->secretKey);

        if ($secret === '') {
            return 'none';
        }

        return str_starts_with($secret, 'sk_live_') ? 'live' : 'test';
    }

    /** Our reference for one attempt, in the shape the legacy webhook parses. */
    public function referenceFor(int $invoiceId, string $publicToken): string
    {
        return 'SP' . $invoiceId . '-' . substr($publicToken, 0, 10);
    }

    /**
     * Which invoice does this reference belong to? `[id, token10]` or null —
     * exactly the match the legacy webhook made, so a reference from another
     * platform (or a hand-typed one) settles nothing.
     *
     * @return array{0:int,1:string}|null
     */
    public function parseReference(string $reference): ?array
    {
        if (preg_match('/^SP(\d+)-([a-f0-9]{10})$/', $reference, $m) !== 1) {
            return null;
        }

        return [(int) $m[1], (string) $m[2]];
    }

    /**
     * Start a transaction and return where to send the shop.
     *
     * @return array{ok:bool,message:string,authorization_url:?string}
     */
    public function initialize(string $reference, float $amountMajor, string $email, string $callbackUrl, array $metadata = []): array
    {
        if (!$this->enabled()) {
            return ['ok' => false, 'message' => 'Online payment is not available.', 'authorization_url' => null];
        }

        if ($amountMajor <= 0) {
            return ['ok' => false, 'message' => 'There is nothing left to pay on this invoice.', 'authorization_url' => null];
        }

        $res = $this->call('POST', '/transaction/initialize', [
            'email' => $email,
            // Minor units, rounded once, from the major-unit amount the invoice
            // is denominated in: Paystack works in kobo.
            'amount' => (int) round($amountMajor * 100),
            'reference' => $reference,
            'currency' => $this->settings->get('currency', 'NGN'),
            'callback_url' => $callbackUrl,
            'metadata' => $metadata,
        ]);

        if (empty($res['ok']) || empty($res['data']['authorization_url'])) {
            return [
                'ok' => false,
                'message' => (string) ($res['message'] ?? '') !== '' ? (string) $res['message'] : 'The payment provider did not answer.',
                'authorization_url' => null,
            ];
        }

        return ['ok' => true, 'message' => 'Redirecting to the payment page.', 'authorization_url' => (string) $res['data']['authorization_url']];
    }

    /**
     * Ask the gateway what actually happened. The browser's return can be typed
     * by anybody, so the amount and status come from here, never from the URL.
     *
     * @return array{ok:bool,message:string,amount:float,currency:string,reference:string,fee:float}
     */
    public function verify(string $reference): array
    {
        $res = $this->call('GET', '/transaction/verify/' . rawurlencode($reference));
        $data = is_array($res['data'] ?? null) ? $res['data'] : [];

        $status = (string) ($data['status'] ?? 'unknown');

        return [
            'ok' => empty($res['ok']) ? false : $status === 'success',
            'message' => $status === 'success'
                ? 'Payment confirmed.'
                : (string) ($res['message'] ?? 'The payment was not successful.'),
            'amount' => ((int) ($data['amount'] ?? 0)) / 100,
            'currency' => strtoupper((string) ($data['currency'] ?? '')),
            'reference' => (string) ($data['reference'] ?? $reference),
            'fee' => ((int) ($data['fees'] ?? 0)) / 100,
        ];
    }

    /**
     * Is this webhook genuinely from Paystack?
     *
     * HMAC-SHA512 of the RAW body keyed with the secret. It must be the raw
     * bytes (re-encoding the JSON changes them) and the comparison must be
     * constant time.
     */
    public function signatureIsValid(string $rawBody, ?string $signature): bool
    {
        $secret = trim($this->secretKey);

        if ($secret === '' || $signature === null || trim($signature) === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha512', $rawBody, $secret), trim($signature));
    }

    /**
     * @param array<string,mixed> $payload
     *
     * @return array{ok:bool,message:string,data:mixed}
     */
    private function call(string $method, string $path, array $payload = []): array
    {
        $secret = trim($this->secretKey);

        if ($secret === '') {
            return ['ok' => false, 'message' => 'No payment gateway key is configured.', 'data' => null];
        }

        $url = rtrim($this->baseUrl, '/') . '/' . ltrim($path, '/');
        $body = $this->send($method, $url, $secret, $payload);

        if ($body === null) {
            return ['ok' => false, 'message' => 'The payment provider could not be reached.', 'data' => null];
        }

        $decoded = json_decode($body, true);
        $body = is_array($decoded) ? $decoded : [];

        if (($body['status'] ?? false) !== true) {
            return [
                'ok' => false,
                'message' => (string) ($body['message'] ?? 'The payment provider rejected the request.'),
                'data' => null,
            ];
        }

        return ['ok' => true, 'message' => (string) ($body['message'] ?? ''), 'data' => $body['data'] ?? null];
    }

    /**
     * One place that talks HTTP. cURL directly, with no HTTP package to pull
     * in: the app already requires ext-curl, and a gateway call is one request
     * with a timeout and an Authorization header.
     *
     * @param array<string,mixed> $payload
     */
    private function send(string $method, string $url, string $secret, array $payload): ?string
    {
        if (!\function_exists('curl_init')) {
            return null;
        }

        $handle = curl_init($url);

        if ($handle === false) {
            return null;
        }

        $headers = [
            'Authorization: Bearer ' . $secret,
            'Accept: application/json',
        ];

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
        ]);

        if (strtoupper($method) !== 'GET') {
            curl_setopt($handle, CURLOPT_POSTFIELDS, (string) json_encode($payload === [] ? new \stdClass() : $payload));
            curl_setopt($handle, CURLOPT_HTTPHEADER, array_merge($headers, ['Content-Type: application/json']));
        }

        $response = curl_exec($handle);
        curl_close($handle);

        return \is_string($response) ? $response : null;
    }
}
