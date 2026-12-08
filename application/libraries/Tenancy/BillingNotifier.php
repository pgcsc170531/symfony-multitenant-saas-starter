<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Billing email (landlord tier, stage S9).
 *
 * The app had no mailer at all: a shop could be suspended without ever being
 * told, and a new customer got no welcome. This is deliberately small — one
 * HTML body builder, one SMTP transport read from the environment, and a row in
 * `billing_notices` for every attempt, so "did we tell them?" is a query and not
 * a memory.
 *
 * FAILS GENTLY, NEVER SILENTLY. With no SMTP configured the notice is recorded
 * as `skipped` with the reason; the console shows those rows. It must never
 * throw into a request that is otherwise doing useful work (provisioning,
 * settlement) — the money matters more than the email about it, which is
 * PaySync's rule for its LifecycleNotifier too.
 *
 * Secrets do not live in the database: SMTP_* come from the environment.
 */
class BillingNotifier
{
    /** @var CI_Controller */
    private $ci;

    /** @var CI_DB_driver */
    private $ll;

    public function __construct()
    {
        $this->ci = &get_instance();
        $this->ll = $this->ci->load->database('landlord', TRUE);
    }

    /**
     * @return bool
     */
    public function transport_ready()
    {
        return $this->env('SMTP_HOST') !== '' ;
    }

    /**
     * Send one notice and record the attempt.
     *
     * @param object      $tenant    tenants row (needs contact_email, name, tenant_key)
     * @param string      $notice    stable key, e.g. invoice_due
     * @param string      $subject
     * @param string      $body_html
     * @param int|null    $invoice_id
     * @return array{ok:bool,status:string,detail:string}
     */
    public function send($tenant, $notice, $subject, $body_html, $invoice_id = null)
    {
        $to = isset($tenant->contact_email) ? trim((string) $tenant->contact_email) : '';

        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return $this->log($tenant, $notice, '', 'skipped', 'No billing email on this business.', $invoice_id);
        }

        if (!$this->transport_ready()) {
            return $this->log($tenant, $notice, $to, 'skipped', 'SMTP is not configured (SMTP_HOST).', $invoice_id);
        }

        try {
            $this->ci->load->library('email');

            $this->ci->email->initialize(array(
                'protocol'    => 'smtp',
                'smtp_host'   => $this->env('SMTP_HOST'),
                'smtp_port'   => (int) ($this->env('SMTP_PORT') !== '' ? $this->env('SMTP_PORT') : 587),
                'smtp_user'   => $this->env('SMTP_USER'),
                'smtp_pass'   => $this->env('SMTP_PASS'),
                'smtp_crypto' => $this->env('SMTP_CRYPTO') !== '' ? $this->env('SMTP_CRYPTO') : 'tls',
                'smtp_timeout'=> 10,
                'mailtype'    => 'html',
                'charset'     => 'utf-8',
                'newline'     => "\r\n",
                'crlf'        => "\r\n",
                'wordwrap'    => true,
            ));

            $from = $this->env('SMTP_FROM');

            $this->ci->email->from(
                $from !== '' ? $from : 'billing@' . $this->base_domain(),
                $this->env('SMTP_FROM_NAME') !== '' ? $this->env('SMTP_FROM_NAME') : APP_BRAND
            );
            $this->ci->email->to($to);
            $this->ci->email->subject($subject);
            $this->ci->email->message($body_html);

            $ok = $this->ci->email->send();

            // CI's email library keeps its own debug text; keep the useful part.
            $detail = $ok ? 'Delivered to ' . $to : trim(strip_tags($this->ci->email->print_debugger()));

            return $this->log($tenant, $notice, $to, $ok ? 'sent' : 'failed',
                substr($detail, 0, 255), $invoice_id);

        } catch (Throwable $e) {
            return $this->log($tenant, $notice, $to, 'failed', substr($e->getMessage(), 0, 255), $invoice_id);
        }
    }

    /**
     * True when this notice already went out for this invoice within the window
     * — the guard that stops two cron runs emailing twice (edus stamps a date
     * on the row for the same reason).
     *
     * @param int      $tenant_id
     * @param string   $notice
     * @param int|null $invoice_id
     * @param int      $hours
     * @return bool
     */
    public function recently_sent($tenant_id, $notice, $invoice_id = null, $hours = 20)
    {
        $this->ll->where('tenant_id', (int) $tenant_id)
                 ->where('notice', $notice)
                 ->where('created_datetime >=', date('Y-m-d H:i:s', time() - ($hours * 3600)));

        if ($invoice_id === null) {
            $this->ll->where('invoice_id IS NULL', null, false);
        } else {
            $this->ll->where('invoice_id', (int) $invoice_id);
        }

        return (int) $this->ll->count_all_results('billing_notices') > 0;
    }

    /**
     * A plain, brand-neutral HTML body. Deliberately inline styles: email
     * clients cannot be trusted with a stylesheet.
     *
     * @param string $title
     * @param array  $paragraphs
     * @param array  $facts  label => value
     * @param string $cta_label
     * @param string $cta_url
     * @return string
     */
    public function body($title, array $paragraphs, array $facts = array(), $cta_label = '', $cta_url = '')
    {
        $html = '<div style="font:15px/1.6 -apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#0f172a;max-width:560px;margin:0 auto;padding:24px">';
        $html .= '<p style="margin:0 0 4px;font-size:11px;letter-spacing:.16em;text-transform:uppercase;color:#0f766e">' . htmlspecialchars(APP_BRAND, ENT_QUOTES, 'UTF-8') . '</p>';
        $html .= '<h1 style="margin:0 0 16px;font-size:22px;line-height:1.25">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1>';

        foreach ($paragraphs as $p) {
            $html .= '<p style="margin:0 0 12px;color:#334155">'
                   . nl2br(htmlspecialchars($p, ENT_QUOTES, 'UTF-8')) . '</p>';
        }

        if ($facts) {
            $html .= '<table style="width:100%;border-collapse:collapse;margin:16px 0;font-size:14px">';
            foreach ($facts as $label => $value) {
                $html .= '<tr><td style="padding:6px 0;color:#64748b">' . htmlspecialchars((string) $label, ENT_QUOTES, 'UTF-8')
                      . '</td><td style="padding:6px 0;text-align:right;font-weight:600">'
                      . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '</td></tr>';
            }
            $html .= '</table>';
        }

        if ($cta_label !== '' && $cta_url !== '') {
            $html .= '<p style="margin:20px 0"><a href="' . htmlspecialchars($cta_url, ENT_QUOTES, 'UTF-8')
                  . '" style="display:inline-block;background:#0f766e;color:#fff;text-decoration:none;'
                  . 'padding:12px 20px;border-radius:8px;font-weight:700">'
                  . htmlspecialchars($cta_label, ENT_QUOTES, 'UTF-8') . '</a></p>';
        }

        $html .= '<p style="margin:24px 0 0;font-size:12px;color:#94a3b8">'
              . htmlspecialchars(APP_BRAND, ENT_QUOTES, 'UTF-8') . '.ng &middot; 0806 662 0283</p>';
        $html .= '</div>';

        return $html;
    }

    /* ------------------------------------------------------------------ */

    /**
     * @return array{ok:bool,status:string,detail:string}
     */
    private function log($tenant, $notice, $to, $status, $detail, $invoice_id)
    {
        $tenant_id = isset($tenant->id) ? (int) $tenant->id : 0;

        $this->ll->insert('billing_notices', array(
            'tenant_id'        => $tenant_id,
            'invoice_id'       => empty($invoice_id) ? null : (int) $invoice_id,
            'notice'           => substr((string) $notice, 0, 60),
            'channel'          => 'email',
            'sent_to'          => substr((string) $to, 0, 190),
            'status'           => $status,
            'detail'           => $detail === '' ? null : substr((string) $detail, 0, 255),
            'created_datetime' => date('Y-m-d H:i:s'),
        ));

        return array('ok' => $status === 'sent', 'status' => $status, 'detail' => $detail);
    }

    /**
     * @return string
     */
    private function base_domain()
    {
        $base = getenv('SP_BASE_DOMAIN');

        return ($base === false || $base === '') ? 'salepoint.ng' : $base;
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
