<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Audit trail (landlord tier, stage S4). Read-only: append-only table, no
 * delete and no edit anywhere in the console.
 *
 * @var array  $rows
 * @var int    $total
 * @var int    $page_no
 * @var int    $pages
 * @var string $q
 * @var string $action
 * @var array  $actions
 */
$query = function ($overrides) use ($q, $action) {
    $params = array_filter(array_merge(array('q' => $q, 'action' => $action), $overrides), function ($v) {
        return $v !== '' && $v !== null;
    });

    return base_url('landlord/audit') . (empty($params) ? '' : '?' . http_build_query($params));
};
?>
<form method="get" action="<?php echo base_url('landlord/audit'); ?>" class="mb-4 flex flex-wrap items-end gap-2">
    <div>
        <label class="mb-1 block text-xs text-gray-500" for="q">Search</label>
        <input id="q" name="q" value="<?php echo htmlspecialchars($q, ENT_QUOTES, 'UTF-8'); ?>"
               placeholder="Action, operator or detail"
               class="w-64 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
    </div>
    <div>
        <label class="mb-1 block text-xs text-gray-500" for="action">Action</label>
        <select id="action" name="action"
                class="rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
            <option value="">All</option>
            <?php foreach ($actions as $a): ?>
                <option value="<?php echo htmlspecialchars($a->action, ENT_QUOTES, 'UTF-8'); ?>"<?php echo ($action === $a->action) ? ' selected' : ''; ?>>
                    <?php echo htmlspecialchars($a->action, ENT_QUOTES, 'UTF-8'); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="rounded-lg border border-gray-200 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Filter</button>
    <?php if ($q !== '' || $action !== ''): ?>
        <a href="<?php echo base_url('landlord/audit'); ?>" class="text-sm text-gray-500 hover:text-gray-800">Clear</a>
    <?php endif; ?>
</form>

<div class="overflow-hidden rounded-xl border border-gray-200 bg-white">
    <?php if (empty($rows)): ?>
        <p class="px-5 py-10 text-center text-sm text-gray-500">No audit row matches this filter.</p>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[52rem] table-fixed text-sm">
                <thead>
                    <tr class="border-b border-gray-200 text-left text-xs uppercase tracking-wide text-gray-400">
                        <th class="w-[9rem] px-4 py-3 font-medium">When</th>
                        <th class="w-[11rem] px-4 py-3 font-medium">Operator</th>
                        <th class="w-[12rem] px-4 py-3 font-medium">Action</th>
                        <th class="w-[6rem] px-4 py-3 font-medium">Target</th>
                        <th class="px-4 py-3 font-medium">Detail</th>
                        <th class="w-[5rem] px-4 py-3 font-medium">IP</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td class="whitespace-nowrap px-4 py-3 text-gray-600"><?php echo htmlspecialchars($row->created_datetime, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="truncate px-4 py-3 text-gray-600" title="<?php echo htmlspecialchars($row->actor_email !== '' ? $row->actor_email : 'system', ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($row->actor_email !== '' ? $row->actor_email : 'system', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="truncate px-4 py-3" title="<?php echo htmlspecialchars($row->action, ENT_QUOTES, 'UTF-8'); ?>"><span class="font-mono text-xs"><?php echo htmlspecialchars($row->action, ENT_QUOTES, 'UTF-8'); ?></span></td>
                            <td class="whitespace-nowrap px-4 py-3 text-xs text-gray-500">
                                <?php if ($row->target_type === 'tenant' && (int) $row->target_id > 0): ?>
                                    <a href="<?php echo base_url('landlord/tenant/' . (int) $row->target_id); ?>" class="underline hover:no-underline">
                                        tenant #<?php echo (int) $row->target_id; ?>
                                    </a>
                                <?php else: ?>
                                    <?php echo htmlspecialchars($row->target_type, ENT_QUOTES, 'UTF-8'); ?>
                                    <?php echo (int) $row->target_id > 0 ? '#' . (int) $row->target_id : ''; ?>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3 text-gray-600"><?php echo htmlspecialchars($row->detail, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="px-5 py-3 text-xs text-gray-400"><?php echo htmlspecialchars($row->ip, ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="mt-4 flex items-center justify-between text-sm text-gray-500">
    <p><?php echo number_format($total); ?> row(s) &middot; page <?php echo (int) $page_no; ?> of <?php echo (int) $pages; ?></p>
    <div class="flex gap-2">
        <?php if ($page_no > 1): ?>
            <a href="<?php echo $query(array('page' => $page_no - 1)); ?>"
               class="rounded-lg border border-gray-200 px-3 py-1.5 text-gray-700 hover:bg-gray-50">Previous</a>
        <?php endif; ?>
        <?php if ($page_no < $pages): ?>
            <a href="<?php echo $query(array('page' => $page_no + 1)); ?>"
               class="rounded-lg border border-gray-200 px-3 py-1.5 text-gray-700 hover:bg-gray-50">Next</a>
        <?php endif; ?>
    </div>
</div>
