<?php

declare(strict_types=1);

namespace App\Ui;

/**
 * F7.1/F7.2 — the platform console's shared chrome: which strings every console
 * screen prints, and the rail (built sections as links, the rest muted).
 *
 * One place, so a screen added to the console only has to say its own key and
 * flip `ready`.
 */
final class LandlordConsole
{
    /** Strings the chrome prints (the rail, the top bar, the footer). */
    public const CHROME = [
        'landlord_console', 'landlord_overview', 'landlord_sign_out', 'landlord_menu',
        'landlord_close_menu', 'landlord_footer_tail', 'landlord_not_built',
        'landlord_tenants', 'landlord_domains', 'landlord_agencies', 'landlord_jobs', 'landlord_plans', 'landlord_invoices',
        'landlord_audit', 'claims', 'landlord_billing', 'search', 'no_match_found', 'landlord_health_nav', 'landlord_support', 'support_open', 'support_answered', 'support_closed',
    ];

    /** section key => [label key, href] — rail order. */
    private const SECTIONS = [
        'dashboard' => ['landlord_overview', '/landlord/dashboard'],
        'tenants' => ['landlord_tenants', '/landlord/tenants'],
        'domains' => ['landlord_domains', '/landlord/domains'],
        'agencies' => ['landlord_agencies', '/landlord/agencies'],
        'jobs' => ['landlord_jobs', '/landlord/jobs'],
        'plans' => ['landlord_plans', '/landlord/plans'],
        'invoices' => ['landlord_invoices', '/landlord/invoices'],
        'claims' => ['claims', '/landlord/claims'],
        'billing' => ['landlord_billing', '/landlord/billing'],
        'tickets' => ['landlord_support', '/landlord/tickets'],
        'health' => ['landlord_health_nav', '/landlord/health'],
        'audit' => ['landlord_audit', '/landlord/audit'],
    ];

    /**
     * What a section requires before it is drawn at all. A section an operator
     * may not open is not shown muted or as a link: it is not their console.
     *
     * @var array<string,string>
     */
    private const SECTION_PERMISSION = [
        'dashboard' => 'console.view',
        'tenants' => 'console.tenant.view',
        'domains' => 'console.domain.manage',
        'agencies' => 'console.tenant.view',
        'jobs' => 'console.jobs.manage',
        'plans' => 'console.plan.manage',
        'invoices' => 'console.billing.view',
        'claims' => 'console.billing.view',
        'billing' => 'console.billing.manage',
        'tickets' => 'console.view',
        'health' => 'console.view',
        'audit' => 'console.audit.view',
    ];

    /**
     * Which sections are built. A section that is not ready is drawn muted with
     * a "soon" tag instead of as a link that 404s: an entry that does nothing
     * teaches operators the console is unreliable.
     */
    private const READY = [
        'dashboard', 'tenants', 'domains', 'agencies', 'jobs', 'plans', 'invoices', 'claims',
        'billing', 'tickets', 'health', 'audit',
    ];

    public function __construct(private readonly Translator $translator)
    {
    }

    /**
     * The console's dictionary slice: the chrome plus whatever this screen
     * prints.
     *
     * @param  array<int,string>     $extraKeys
     * @return array<string,string>
     */
    public function strings(array $extraKeys = []): array
    {
        return $this->translator->slice(
            array_values(array_unique(array_merge(self::CHROME, $extraKeys))),
            'english'
        );
    }

    /**
     * @param  array<string,string>          $strings
     * @param  array<int,string>|null         $allowed the operator's permission keys;
     *                                                null means "everything" (the owner)
     * @return array<int,array<string,mixed>>
     */
    public function nav(array $strings, ?array $allowed = null): array
    {
        $nav = [];

        foreach (self::SECTIONS as $key => [$labelKey, $href]) {
            $required = self::SECTION_PERMISSION[$key] ?? 'console.view';

            if ($allowed !== null && !\in_array($required, $allowed, true)) {
                continue;
            }

            $ready = \in_array($key, self::READY, true);

            $nav[] = [
                'key' => $key,
                'label' => $strings[$labelKey] ?? $labelKey,
                'href' => $href,
                'ready' => $ready,
                'note' => $ready ? '' : ($strings['landlord_not_built'] ?? ''),
            ];
        }

        return $nav;
    }

    /** The title the top bar shows for a screen. */
    public function title(string $page, array $strings): string
    {
        if ($page === 'forbidden') {
            return $strings['landlord_forbidden_title'] ?? 'Not available';
        }

        $labelKey = self::SECTIONS[$page][0] ?? 'landlord_overview';

        return $strings[$labelKey] ?? $labelKey;
    }
}
