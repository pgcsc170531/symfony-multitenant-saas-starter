<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Provisioning + billing operations (landlord tier, stage S5 + S8).
 *
 * One screen for the two things that used to require a terminal: turning a
 * queued business into a live one, and applying the subscription ladder. The
 * tables are the same records the CLI worker reads, so what an operator sees is
 * what the cron job will do next.
 *
 * @var object[] $queue
 * @var object[] $logs
 * @var object[] $watch
 * @var array    $counts
 * @var int      $queued
 * @var int      $failed
 * @var string   $provision_user
 */
$chip = function ($status) {
    $map = array(
        'queued'       => 'bg-gray-100 text-gray-600',
        'processing'   => 'bg-sky-50 text-sky-700',
        'completed'    => 'bg-emerald-50 text-emerald-700',
        'failed'       => 'bg-red-50 text-red-700',
        'active'       => 'bg-emerald-50 text-emerald-700',
        'suspended'    => 'bg-amber-50 text-amber-700',
        'requested'    => 'bg-gray-100 text-gray-600',
        'provisioning' => 'bg-sky-50 text-sky-700',
        'closed'       => 'bg-gray-100 text-gray-500',
        'started'      => 'bg-gray-100 text-gray-600',
        'succeeded'    => 'bg-emerald-50 text-emerald-700',
    );
    $class = isset($map[$status]) ? $map[$status] : 'bg-gray-100 text-gray-600';

    return '<span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold '
         . $class . '">' . htmlspecialchars($status, ENT_QUOTES, 'UTF-8') . '</span>';
};
?>
<div x-data="jobsPage()" x-cloak>

    <!-- Heading + actions ================================================ -->
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <h1 class="text-xl font-semibold text-gray-900">Provisioning</h1>
            <p class="mt-1 max-w-2xl text-sm leading-6 text-gray-500">
                A business is registered by the console or the signup form, then provisioned here —
                database, schema, migrations, settings, outlet and owner account. Billing runs the
                same ladder the nightly worker runs: grace, then read-only.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="runQueue()" :disabled="busy"
                    class="inline-flex min-h-11 items-center rounded-lg bg-gray-900 px-4 text-sm font-semibold text-white hover:bg-gray-700 disabled:opacity-50">
                Run now
            </button>
            <button type="button" @click="checkSchemas()" :disabled="busy"
                    class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50">
                Check schemas
            </button>
            <button type="button" @click="migrateAll()" :disabled="busy"
                    class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50">
                Migrate all
            </button>
            <button type="button" @click="enforce('dry')" :disabled="busy"
                    class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50">
                Billing dry run
            </button>
            <button type="button" @click="enforce('live')" :disabled="busy"
                    class="inline-flex min-h-11 items-center rounded-lg border border-amber-300 bg-amber-50 px-4 text-sm font-semibold text-amber-800 hover:bg-amber-100 disabled:opacity-50">
                Apply billing
            </button>
            <a href="<?php echo base_url('landlord/jobs'); ?>"
               class="inline-flex min-h-11 items-center rounded-lg px-3 text-sm text-gray-500 hover:text-gray-800">
                Refresh
            </a>
        </div>
    </div>

    <!-- Result panel ==================================================== -->
    <div x-show="flash" class="mt-5 rounded-xl border px-4 py-3 text-sm"
         :class="flash && flash.ok ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-800'">
        <p class="font-semibold" x-text="flash ? flash.message : ''"></p>
        <ul class="mt-2 space-y-1 text-[13px]" x-show="results.length">
            <template x-for="line in results" :key="line">
                <li x-text="line" class="break-words"></li>
            </template>
        </ul>
    </div>

    <!-- Counters ======================================================== -->
    <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-xl border border-gray-200 bg-white p-4">
            <p class="text-xs uppercase tracking-wide text-gray-400">Live</p>
            <p class="mt-1 text-2xl font-semibold"><?php echo (int) $counts['active']; ?></p>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4">
            <p class="text-xs uppercase tracking-wide text-gray-400">Waiting to provision</p>
            <p class="mt-1 text-2xl font-semibold"><?php echo (int) $queued; ?></p>
            <p class="mt-1 text-xs text-gray-500"><?php echo (int) $counts['requested']; ?> registered</p>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4">
            <p class="text-xs uppercase tracking-wide text-gray-400">Failed jobs</p>
            <p class="mt-1 text-2xl font-semibold <?php echo $failed > 0 ? 'text-red-600' : ''; ?>">
                <?php echo (int) $failed; ?>
            </p>
            <p class="mt-1 text-xs text-gray-500">Retry after the cause is fixed</p>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4">
            <p class="text-xs uppercase tracking-wide text-gray-400">Read-only</p>
            <p class="mt-1 text-2xl font-semibold"><?php echo (int) $counts['suspended']; ?></p>
            <p class="mt-1 text-xs text-gray-500">Data visible, writes refused</p>
        </div>
    </div>

    <div class="mt-5 grid gap-4 lg:grid-cols-3">

        <!-- Queue ======================================================== -->
        <section class="min-w-0 rounded-xl border border-gray-200 bg-white lg:col-span-2">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-3">
                <h2 class="text-sm font-semibold">Queue</h2>
                <span class="text-xs text-gray-400">Newest first &middot; 40 rows</span>
            </div>

            <?php if (empty($queue)): ?>
                <p class="px-5 py-8 text-sm text-gray-500">
                    No provisioning job has been queued yet. Register a business, or let the signup form do it.
                </p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[720px] text-sm">
                        <thead>
                            <tr class="text-left text-xs uppercase tracking-wide text-gray-400">
                                <th class="px-4 py-2 font-medium">Job</th>
                                <th class="px-4 py-2 font-medium">Business</th>
                                <th class="px-4 py-2 font-medium">Status</th>
                                <th class="px-4 py-2 font-medium text-center">Tries</th>
                                <th class="px-4 py-2 font-medium">Last error</th>
                                <th class="px-4 py-2 font-medium text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <?php foreach ($queue as $job): ?>
                                <tr class="align-top">
                                    <td class="whitespace-nowrap px-4 py-3 text-gray-400">#<?php echo (int) $job->id; ?></td>
                                    <td class="px-4 py-3">
                                        <a href="<?php echo base_url('landlord/tenant/' . (int) $job->tenant_id); ?>"
                                           class="font-medium text-gray-900 hover:underline">
                                            <?php echo htmlspecialchars($job->business, ENT_QUOTES, 'UTF-8'); ?>
                                        </a>
                                        <span class="block text-[11px] text-gray-400"><?php echo htmlspecialchars($job->tenant_key, ENT_QUOTES, 'UTF-8'); ?></span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?php echo $chip($job->status); ?>
                                        <span class="mt-1 block text-[11px] text-gray-400">tenant: <?php echo htmlspecialchars($job->tenant_status, ENT_QUOTES, 'UTF-8'); ?></span>
                                    </td>
                                    <td class="px-4 py-3 text-center text-gray-600"><?php echo (int) $job->attempts; ?></td>
                                    <td class="max-w-[260px] px-4 py-3 text-[12px] leading-5 text-red-600">
                                        <?php echo $job->last_error ? htmlspecialchars($job->last_error, ENT_QUOTES, 'UTF-8') : '<span class="text-gray-300">—</span>'; ?>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <?php if ($job->tenant_status === 'active'): ?>
                                            <span class="text-[11px] text-gray-400">live</span>
                                        <?php else: ?>
                                            <button type="button"
                                                    @click="openProvision(<?php echo (int) $job->tenant_id; ?>, <?php echo htmlspecialchars(json_encode($job->business), ENT_QUOTES, 'UTF-8'); ?>)"
                                                    :disabled="busy"
                                                    class="rounded-lg bg-gray-900 px-3 py-1.5 text-[12px] font-semibold text-white hover:bg-gray-700 disabled:opacity-50">
                                                Provision
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($job->status === 'failed'): ?>
                                            <button type="button"
                                                    @click="retry(<?php echo (int) $job->tenant_id; ?>)" :disabled="busy"
                                                    class="ml-1 rounded-lg border border-gray-300 px-3 py-1.5 text-[12px] font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50">
                                                Retry
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <!-- Billing watch ================================================ -->
        <section class="min-w-0 rounded-xl border border-gray-200 bg-white">
            <div class="border-b border-gray-200 px-5 py-3">
                <h2 class="text-sm font-semibold">Billing watch</h2>
                <p class="mt-0.5 text-[11px] text-gray-400">In grace, read-only, or ending soon</p>
            </div>

            <?php if (empty($watch)): ?>
                <p class="px-5 py-8 text-sm text-gray-500">Every active business is paid up.</p>
            <?php else: ?>
                <ul class="divide-y divide-gray-100">
                    <?php foreach ($watch as $row): ?>
                        <li class="px-5 py-3">
                            <div class="flex items-start justify-between gap-3">
                                <a href="<?php echo base_url('landlord/tenant/' . (int) $row->id); ?>"
                                   class="text-sm font-medium text-gray-900 hover:underline">
                                    <?php echo htmlspecialchars($row->name, ENT_QUOTES, 'UTF-8'); ?>
                                </a>
                                <?php echo $chip($row->status); ?>
                            </div>
                            <p class="mt-1 text-[11px] leading-5 text-gray-500">
                                <?php if ($row->status_reason): ?>
                                    <?php echo htmlspecialchars($row->status_reason, ENT_QUOTES, 'UTF-8'); ?>
                                <?php else: ?>
                                    Period ends <?php echo htmlspecialchars((string) $row->period_end, ENT_QUOTES, 'UTF-8'); ?>;
                                    trial ends <?php echo htmlspecialchars((string) $row->trial_ends, ENT_QUOTES, 'UTF-8'); ?>
                                <?php endif; ?>
                            </p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <div class="border-t border-gray-100 px-5 py-3">
                <p class="text-[11px] leading-5 text-gray-400">
                    Runs as <span class="font-mono text-gray-600"><?php echo htmlspecialchars($provision_user, ENT_QUOTES, 'UTF-8'); ?></span>
                    (SP_PROVISION_DB_USER). The runtime account is granted only the business database.
                </p>
            </div>
        </section>
    </div>

    <!-- Step log ======================================================== -->
    <section class="mt-4 min-w-0 rounded-xl border border-gray-200 bg-white">
        <div class="flex items-center justify-between border-b border-gray-200 px-5 py-3">
            <h2 class="text-sm font-semibold">Recent provisioning steps</h2>
            <span class="text-xs text-gray-400">Last 60 &middot; durations in ms</span>
        </div>

        <?php if (empty($logs)): ?>
            <p class="px-5 py-8 text-sm text-gray-500">Nothing has been provisioned yet.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-wide text-gray-400">
                            <th class="px-4 py-2 font-medium">When</th>
                            <th class="px-4 py-2 font-medium">Business</th>
                            <th class="px-4 py-2 font-medium">Step</th>
                            <th class="px-4 py-2 font-medium">Status</th>
                            <th class="px-4 py-2 font-medium text-right">ms</th>
                            <th class="px-4 py-2 font-medium">Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td class="whitespace-nowrap px-4 py-2 text-[12px] text-gray-500"><?php echo htmlspecialchars((string) $log->created_datetime, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="whitespace-nowrap px-4 py-2 text-[12px] text-gray-700"><?php echo htmlspecialchars($log->tenant_key, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="whitespace-nowrap px-4 py-2 font-mono text-[12px] text-gray-700"><?php echo htmlspecialchars($log->step, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="whitespace-nowrap px-4 py-2"><?php echo $chip($log->status); ?></td>
                                <td class="whitespace-nowrap px-4 py-2 text-right text-[12px] text-gray-500"><?php echo $log->duration_ms === null ? '—' : (int) $log->duration_ms; ?></td>
                                <td class="max-w-[320px] px-4 py-2 text-[12px] leading-5 text-gray-500"><?php echo htmlspecialchars((string) $log->message, ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- Provision modal ================================================= -->
    <div x-show="provisionOpen" x-transition.opacity
         class="fixed inset-0 z-50 flex items-end justify-center bg-gray-900/50 p-4 sm:items-center">
        <div class="w-full max-w-md rounded-xl bg-white p-5 shadow-xl" @click.outside="provisionOpen = false">
            <h2 class="text-base font-semibold text-gray-900">Provision <span x-text="provisionName"></span></h2>
            <p class="mt-1 text-sm leading-6 text-gray-500">
                Creates the database, loads the schema and migrations, seeds the settings, outlet and
                owner account, then makes the shop live.
            </p>

            <label class="mt-4 block">
                <span class="text-xs font-medium text-gray-600">Owner password (optional)</span>
                <input type="text" x-model="ownerPassword" autocomplete="new-password"
                       placeholder="Leave empty to generate one"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                <span class="mt-1 block text-[11px] text-gray-400">
                    Ignored if the owner already chose a password at signup. A generated password is shown once.
                </span>
            </label>

            <div class="mt-5 flex justify-end gap-2">
                <button type="button" @click="provisionOpen = false"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>
                <button type="button" @click="provisionNow()" :disabled="busy"
                        class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700 disabled:opacity-50">
                    Provision
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    function jobsPage() {
        return {
            busy: false,
            flash: null,
            results: [],

            provisionOpen: false,
            provisionId: 0,
            provisionName: '',
            ownerPassword: '',

            openProvision: function (id, name) {
                this.provisionId   = id;
                this.provisionName = name;
                this.ownerPassword = '';
                this.provisionOpen = true;
            },

            collect: function (data) {
                const d = data.data || {};

                if (d.jobs) {
                    return d.jobs.map(function (job) {
                        return job.tenant + ': ' + (job.ok ? 'LIVE at ' + job.host : job.state + ' — ' + job.message);
                    });
                }

                if (d.actions) {
                    return d.actions.map(function (action) {
                        return action.tenant_key + ': ' + action.action.toUpperCase() + ' — ' + action.reason;
                    });
                }

                if (d.report) {
                    return d.report.map(function (row) {
                        if (row.pending !== undefined) {
                            return row.tenant + ': '
                                + (row.pending === null ? 'error — ' + row.message : row.pending + ' pending');
                        }

                        return row.tenant + ': ' + (row.ok
                            ? row.applied + ' applied'
                            : 'failed — ' + row.message);
                    });
                }

                return [];
            },

            post: async function (url, body) {
                this.busy = true;
                this.flash = null;
                this.results = [];

                try {
                    const data = await Kyahi.postJSON(url, body || {});
                    this.flash = {
                        ok: !!data.success,
                        message: data.message || ''
                    };
                    this.results = this.collect(data);

                    if (data.data && data.data.temp_password) {
                        this.results.push('Owner password (shown once): ' + data.data.temp_password);
                    }

                    return data;
                } catch (e) {
                    this.flash = { ok: false, message: 'The request failed. Check the server log.' };
                    return null;
                } finally {
                    this.busy = false;
                }
            },

            runQueue: function () {
                return this.post('<?php echo base_url('landlord/jobs/run'); ?>');
            },

            retry: function (id) {
                return this.post('<?php echo base_url('landlord/jobs/retry'); ?>/' + id);
            },

            provisionNow: async function () {
                const data = await this.post(
                    '<?php echo base_url('landlord/jobs/provision'); ?>/' + this.provisionId,
                    { owner_password: this.ownerPassword }
                );

                if (data && data.success) {
                    this.provisionOpen = false;
                }
            },

            migrateAll: function () {
                return this.post('<?php echo base_url('landlord/jobs/migrate'); ?>');
            },

            enforce: function (mode) {
                return this.post('<?php echo base_url('landlord/jobs/enforce'); ?>', { mode: mode });
            },

            checkSchemas: function () {
                return this.post('<?php echo base_url('landlord/jobs/schema'); ?>');
            }
        };
    }
</script>
