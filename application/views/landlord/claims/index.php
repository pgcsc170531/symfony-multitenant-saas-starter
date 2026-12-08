<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Payment claims queue (landlord tier, stage S9).
 *
 * @var object[] $pending
 * @var object[] $recent
 */
$chip = function ($status) {
    $map = array(
        'pending'  => 'bg-amber-50 text-amber-700',
        'approved' => 'bg-emerald-50 text-emerald-700',
        'declined' => 'bg-red-50 text-red-700',
    );
    $class = isset($map[$status]) ? $map[$status] : 'bg-gray-100 text-gray-600';

    return '<span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold ' . $class . '">'
         . htmlspecialchars($status, ENT_QUOTES, 'UTF-8') . '</span>';
};

$money = function ($value) {
    return SP_PLATFORM_CURRENCY . number_format((float) $value, 2);
};
?>
<div x-data="claimsPage()" x-cloak>

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-gray-900">Payment claims</h1>
            <p class="mt-1 max-w-2xl text-sm leading-6 text-gray-500">
                A shop says it has paid. Confirm the money against the bank, then approve — the invoice,
                the paid period and the shop's access move together. Nothing is recorded on the shop's word.
            </p>
        </div>
        <a href="<?php echo base_url('landlord/billing'); ?>" class="text-sm text-gray-500 hover:text-gray-800">Billing settings →</a>
    </div>

    <div x-show="flash" class="mt-4 rounded-xl border px-4 py-3 text-sm"
         :class="flash && flash.ok ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-800'">
        <p class="font-semibold" x-text="flash ? flash.message : ''"></p>
    </div>

    <section class="mt-5 rounded-xl border border-gray-200 bg-white">
        <div class="flex items-center justify-between border-b border-gray-200 px-5 py-3">
            <h2 class="text-sm font-semibold">Waiting for review</h2>
            <span class="text-xs text-gray-400"><?php echo count($pending); ?> claim(s)</span>
        </div>

        <?php if (empty($pending)): ?>
            <p class="px-5 py-8 text-sm text-gray-500">Nothing waiting. Good.</p>
        <?php else: ?>
            <ul class="divide-y divide-gray-100">
                <?php foreach ($pending as $claim): ?>
                    <li class="px-5 py-4">
                        <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-gray-900">
                                    <?php echo htmlspecialchars($claim->tenant_name, ENT_QUOTES, 'UTF-8'); ?>
                                    <span class="ml-1 text-xs font-normal text-gray-400"><?php echo htmlspecialchars($claim->tenant_key, ENT_QUOTES, 'UTF-8'); ?></span>
                                </p>
                                <p class="mt-1 text-[13px] text-gray-600">
                                    <?php echo htmlspecialchars($claim->invoice_no, ENT_QUOTES, 'UTF-8'); ?>
                                    &middot; claims <b class="tabular-nums"><?php echo $money($claim->amount); ?></b>
                                    &middot; <?php echo htmlspecialchars($claim->method, ENT_QUOTES, 'UTF-8'); ?>
                                </p>
                                <p class="mt-1 text-[12px] text-gray-500">
                                    Reference:
                                    <span class="font-mono text-gray-800"><?php echo htmlspecialchars((string) $claim->reference, ENT_QUOTES, 'UTF-8'); ?></span>
                                    &middot; <?php echo htmlspecialchars((string) $claim->created_datetime, ENT_QUOTES, 'UTF-8'); ?>
                                </p>
                                <?php if (!empty($claim->note)): ?>
                                    <p class="mt-1 text-[12px] italic text-gray-500">“<?php echo htmlspecialchars($claim->note, ENT_QUOTES, 'UTF-8'); ?>”</p>
                                <?php endif; ?>

                                <div class="mt-2 flex flex-wrap gap-3 text-[12px]">
                                    <?php if (!empty($claim->proof_path)): ?>
                                        <a href="<?php echo base_url('landlord/claims/proof/' . (int) $claim->id); ?>"
                                           target="_blank" rel="noopener"
                                           class="font-semibold text-gray-700 underline hover:no-underline">Open proof</a>
                                    <?php else: ?>
                                        <span class="text-gray-400">No proof attached</span>
                                    <?php endif; ?>
                                    <a href="<?php echo base_url('landlord/tenant/' . (int) $claim->tenant_id); ?>"
                                       class="font-semibold text-gray-700 underline hover:no-underline">Open business</a>
                                </div>
                            </div>

                            <div class="flex shrink-0 flex-wrap gap-2">
                                <button type="button" @click="approve(<?php echo (int) $claim->id; ?>)" :disabled="busy"
                                        class="inline-flex min-h-11 items-center rounded-lg bg-gray-900 px-4 text-sm font-semibold text-white hover:bg-gray-700 disabled:opacity-50">
                                    Approve &amp; record
                                </button>
                                <button type="button" @click="openDecline(<?php echo (int) $claim->id; ?>)" :disabled="busy"
                                        class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50">
                                    Decline
                                </button>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="mt-4 min-w-0 rounded-xl border border-gray-200 bg-white">
        <div class="border-b border-gray-200 px-5 py-3">
            <h2 class="text-sm font-semibold">Answered</h2>
        </div>

        <?php if (empty($recent)): ?>
            <p class="px-5 py-6 text-sm text-gray-500">No claim has been answered yet.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[680px] text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-wide text-gray-400">
                            <th class="px-4 py-2 font-medium">Shop</th>
                            <th class="px-4 py-2 font-medium">Invoice</th>
                            <th class="px-4 py-2 font-medium text-right">Amount</th>
                            <th class="px-4 py-2 font-medium">Status</th>
                            <th class="px-4 py-2 font-medium">Reviewed</th>
                            <th class="px-4 py-2 font-medium">Reason</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($recent as $claim): ?>
                            <tr>
                                <td class="px-4 py-2">
                                    <a href="<?php echo base_url('landlord/tenant/' . (int) $claim->tenant_id); ?>" class="font-medium hover:underline">
                                        <?php echo htmlspecialchars($claim->tenant_name, ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                </td>
                                <td class="whitespace-nowrap px-4 py-2 text-gray-600"><?php echo htmlspecialchars($claim->invoice_no, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums"><?php echo $money($claim->amount); ?></td>
                                <td class="px-4 py-2"><?php echo $chip($claim->status); ?></td>
                                <td class="whitespace-nowrap px-4 py-2 text-[12px] text-gray-500">
                                    <?php echo htmlspecialchars((string) $claim->reviewed_at, ENT_QUOTES, 'UTF-8'); ?>
                                    <span class="block text-gray-400"><?php echo htmlspecialchars((string) $claim->reviewed_by, ENT_QUOTES, 'UTF-8'); ?></span>
                                </td>
                                <td class="max-w-[240px] px-4 py-2 text-[12px] text-gray-500"><?php echo htmlspecialchars((string) $claim->review_note, ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- Decline modal -->
    <div x-show="declineOpen" x-cloak x-transition.opacity
         class="fixed inset-0 z-50 flex items-end justify-center bg-gray-900/50 p-4 sm:items-center">
        <div class="w-full max-w-md rounded-xl bg-white p-5 shadow-xl" @click.outside="declineOpen = false">
            <h2 class="text-base font-semibold text-gray-900">Decline this claim</h2>
            <p class="mt-1 text-sm leading-6 text-gray-500">
                The shop receives this sentence by email. Say what was wrong — wrong amount, reference not found, already paid.
            </p>

            <textarea x-model="declineNote" rows="3" maxlength="255"
                      class="mt-3 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none"
                      placeholder="We could not find a transfer with this reference."></textarea>

            <div class="mt-4 flex justify-end gap-2">
                <button type="button" @click="declineOpen = false"
                        class="min-h-10 rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>
                <button type="button" @click="decline()" :disabled="busy"
                        class="min-h-10 rounded-lg bg-red-600 px-4 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-50">
                    Decline
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    function claimsPage() {
        return {
            busy: false,
            flash: null,
            declineOpen: false,
            declineId: 0,
            declineNote: '',

            post: async function (url, body, reload) {
                this.busy = true;
                this.flash = null;

                try {
                    const data = await Kyahi.postJSON(url, body || {});
                    this.flash = { ok: !!data.success, message: data.message || '' };

                    if (data.success && reload) {
                        setTimeout(function () { window.location.reload(); }, 900);
                    }

                    return data;
                } catch (e) {
                    this.flash = { ok: false, message: 'The request failed. Check the server log.' };
                    return null;
                } finally {
                    this.busy = false;
                }
            },

            approve: function (id) {
                return this.post('<?php echo base_url('landlord/claims/approve'); ?>/' + id, {}, true);
            },

            openDecline: function (id) {
                this.declineId = id;
                this.declineNote = '';
                this.declineOpen = true;
            },

            decline: function () {
                if (this.declineNote.trim() === '') {
                    return;
                }

                return this.post(
                    '<?php echo base_url('landlord/claims/decline'); ?>/' + this.declineId,
                    { note: this.declineNote },
                    true
                );
            }
        };
    }
</script>
