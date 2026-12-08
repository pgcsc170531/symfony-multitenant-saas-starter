<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * KYA-HI POS — Offline POS model
 * ============================================================================
 * Everything server-side that the offline PWA needs, except the sale insert
 * itself (which deliberately re-uses Pos::insertSale() so that there is
 * exactly ONE writer for a sale — see docs/OFFLINE_POS_PROPOSAL.md §13.1).
 *
 * Responsibilities
 *   • feature toggle + stale window            (site_setting)
 *   • device registry + heartbeat              (pos_devices)
 *   • the "report is not verified" status flag (§4A.3)
 *   • import bookkeeping: idempotency, locking, audit log, conflicts
 *
 * NOT responsible for
 *   • writing orders / order_items / order_payments / inventory  -> Pos
 *   • rendering anything                                          -> views
 * ============================================================================
 */
class Offline_model extends CI_Model
{
    /** Conflict-flag tokens stored in offline_sync_log.conflict_flags */
    const FLAG_NEGATIVE_STOCK = 'negative_stock';
    const FLAG_CLOCK_SKEW     = 'clock_skew';
    const FLAG_OFFLINE_CREDIT = 'offline_credit';

    /** Device clock is considered skewed beyond this many seconds. */
    const CLOCK_SKEW_SECONDS = 900; // 15 minutes

    /**
     * offline_receipts.receipt_status — the STATE of one offline receipt.
     * Distinct from offline_sync_log, which is the append-only audit of every
     * attempt (proposal §3 B1/B2).
     */
    const RECEIPT_RECEIVED  = 'received';
    const RECEIPT_IMPORTED  = 'imported';
    const RECEIPT_DUPLICATE = 'duplicate';
    const RECEIPT_ERROR     = 'error';
    const RECEIPT_ARCHIVED  = 'archived';
    const RECEIPT_FOREIGN   = 'foreign';

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->model('Constant_model');
    }

    // ========================================================================
    // 1. Feature toggle / settings
    // ========================================================================

    /**
     * Is the offline MACHINERY present on this installation?
     *
     * Since db_upgrade_039 this is about the ENGINE only — the cached catalogue,
     * the service worker and the app shell, i.e. "fast load". It deliberately no
     * longer looks at the host: a localhost install wants fast load too.
     *
     * Whether a sale may be QUEUED when the server is unreachable is a separate
     * question — see queue_sales_enabled().
     *
     * Falls back to FALSE while db_upgrade_027 has not been run, so nothing
     * changes for an existing installation until the migration is applied.
     */
    public function is_enabled()
    {
        if (!$this->db->field_exists('offline_pos_enabled', 'site_setting')) {
            return false;
        }

        $row = $this->db->get_where('site_setting', array('id' => '1'))->row();

        return ($row && (int) $row->offline_pos_enabled === 1);
    }

    /**
     * "Fast load": the engine is loaded, the catalogue is cached on the device
     * and the service worker serves the POS shell instantly.
     *
     * Kept as its own name because that is what the shop actually notices — and
     * because it is exactly what the old always-online teardown used to remove.
     */
    public function fast_load_enabled()
    {
        return $this->is_enabled();
    }

    /**
     * The raw deployment mode: 'auto' | 'yes' | 'no'.
     *
     * 'auto' is the stored default, but until db_upgrade_033 has been run this
     * reports 'no' (never auto-force) so that deploying the code before the
     * migration changes NOTHING about how the POS behaves today.
     */
    public function always_online_mode()
    {
        if (!$this->db->field_exists('pos_always_online', 'site_setting')) {
            return 'no';
        }

        $row = $this->db->get_where('site_setting', array('id' => '1'))->row();
        if (!$row || !isset($row->pos_always_online)) {
            return 'auto';
        }

        $value = strtolower(trim((string) $row->pos_always_online));

        if ($value === 'yes' || $value === '1' || $value === 'on') {
            return 'yes';
        }
        if ($value === 'no' || $value === '0' || $value === 'off') {
            return 'no';
        }

        return 'auto';
    }

    /**
     * Should this installation behave as if it is permanently online?
     *
     * 'yes' -> always. 'no' -> never. 'auto' -> only when the app is being
     * served from the machine that also runs the server (localhost).
     */
    public function always_online()
    {
        $mode = $this->always_online_mode();

        if ($mode === 'yes') {
            return true;
        }
        if ($mode === 'no') {
            return false;
        }

        return $this->host_is_local();
    }

    /**
     * Is the current request served from the local machine?
     *
     * Only localhost / 127.0.0.1 / ::1 count. A private/LAN address
     * (192.168.x.x, 10.x.x.x, ...) is NOT local: a LAN install with tablets is
     * a legitimate offline-POS customer, and forcing it online would break them.
     */
    public function host_is_local()
    {
        $host = parse_url(base_url(), PHP_URL_HOST);

        if (empty($host) && isset($_SERVER['HTTP_HOST'])) {
            $host = $_SERVER['HTTP_HOST'];
        }

        // HTTP_HOST may carry a port ("localhost:8080").
        $host = strtolower(preg_replace('/:\d+$/', '', (string) $host));

        return in_array($host, array('localhost', '127.0.0.1', '::1', '[::1]'), true);
    }

    /**
     * Is the server on this machine's own network (loopback, private LAN, or an
     * intranet hostname)?
     *
     * When it is, a failed request means the SERVER is down, not that the world
     * went away — queueing a sale locally would only hide the fault and flood the
     * books with "unsynced" money later. Public hosts are the opposite case: an
     * outage is transient and the sale must be kept.
     */
    public function host_is_local_network()
    {
        // base_url() belongs to the url helper; every controller that reaches this
        // model loads it, but never rely on it for a boolean answer.
        $host = function_exists('base_url') ? parse_url(base_url(), PHP_URL_HOST) : null;

        if (empty($host) && isset($_SERVER['HTTP_HOST'])) {
            $host = $_SERVER['HTTP_HOST'];
        }

        // Strip the port, and the brackets IPv6 literals carry in a URL.
        $host = strtolower(trim((string) preg_replace('/:\d+$/', '', (string) $host), '[]'));

        if ($host === '') {
            // Unknown host: treat it as local. The safe failure is "do not queue".
            return true;
        }

        if (in_array($host, array('localhost', '127.0.0.1', '::1'), true)) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            // Private (10/8, 172.16/12, 192.168/16), link-local, loopback and
            // reserved ranges all fail the "public" check.
            $is_public = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);

            return $is_public === false;
        }

        // An intranet name has no dot (http://server/) — the classic XAMPP PC.
        if (strpos($host, '.') === false) {
            return true;
        }

        foreach (array('.local', '.lan', '.home', '.internal', '.localdomain', '.test') as $suffix) {
            if (substr($host, -strlen($suffix)) === $suffix) {
                return true;
            }
        }

        return false;
    }

    /**
     * May a sale be QUEUED when the server is unreachable?  ('auto' | 'yes' | 'no')
     *
     * Before db_upgrade_039 the column does not exist and this reports 'yes', so
     * deploying the code alone changes nothing.
     */
    public function offline_sales_mode()
    {
        if (!$this->db->field_exists('pos_offline_sales', 'site_setting')) {
            return 'yes';
        }

        $row   = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $value = ($row && isset($row->pos_offline_sales))
            ? strtolower(trim((string) $row->pos_offline_sales))
            : 'auto';

        if ($value === 'yes' || $value === '1' || $value === 'on') {
            return 'yes';
        }
        if ($value === 'no' || $value === '0' || $value === 'off') {
            return 'no';
        }

        return 'auto';
    }

    /**
     * The single answer the POS needs: can this till hold a sale that the server
     * never saw?
     */
    public function queue_sales_enabled()
    {
        if (!$this->is_enabled()) {
            return false;
        }

        // The explicit kill switch (db_upgrade_033) still wins.
        if ($this->always_online_mode() === 'yes') {
            return false;
        }

        $mode = $this->offline_sales_mode();

        if ($mode === 'no') {
            return false;
        }
        if ($mode === 'yes') {
            return true;
        }

        // 'auto': queue only when the server is NOT on this machine/network.
        return !$this->host_is_local_network();
    }

    /**
     * The identity of THIS installation (db_upgrade_038).
     *
     * Generated once and never regenerated, so a till that queued a sale weeks
     * ago still reconciles against the database it actually sold from. A queue
     * carrying a DIFFERENT install_id is refused at sync (Pos::offline_sync):
     * that is the dev-database-into-live-database case.
     *
     * Returns '' when db_upgrade_038 has not been applied, so nothing changes
     * for an install that has not migrated yet.
     */
    public function install_id()
    {
        if (!$this->db->field_exists('install_id', 'site_setting')) {
            return '';
        }

        $row = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $id  = ($row && isset($row->install_id)) ? trim((string) $row->install_id) : '';

        if ($id !== '') {
            return $id;
        }

        // First read after the migration without a backfill — mint one now.
        $id = 'inst-' . substr(md5(uniqid('', true) . mt_rand()), 0, 12);

        $this->db->where('id', '1');
        $this->db->update('site_setting', array('install_id' => $id));

        return $id;
    }

    /**
     * How long (minutes) a device may stay silent before the daily report
     * stops claiming to be complete. Default 15 (proposal §14, W2).
     */
    public function stale_minutes()
    {
        if (!$this->db->field_exists('offline_stale_minutes', 'site_setting')) {
            return 15;
        }

        $row = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $mins = ($row && isset($row->offline_stale_minutes)) ? (int) $row->offline_stale_minutes : 15;

        if ($mins < 1) {
            $mins = 15;
        }

        return $mins;
    }

    /** All settings in one round trip, for the POS bootstrap payload. */
    public function settings()
    {
        return array(
            'enabled'            => $this->is_enabled(),
            // Fast load (engine + service worker) and "may queue a sale" are two
            // different things since db_upgrade_039.
            'fast_load'          => $this->fast_load_enabled(),
            'queue_sales'        => $this->queue_sales_enabled(),
            'offline_sales_mode' => $this->offline_sales_mode(),
            'local_server'       => $this->host_is_local_network(),
            'stale_minutes'      => $this->stale_minutes(),
            // Kept for the admin screens that still ask the older question.
            'always_online'      => $this->always_online(),
            'always_online_mode' => $this->always_online_mode(),
        );
    }

    // ========================================================================
    // 2. Device registry
    // ========================================================================

    /**
     * Everything here is inert until db_upgrade_027 has been applied, so that
     * deploying the code before running the migration cannot break the POS.
     */
    private function has_device_table()
    {
        return $this->db->table_exists('pos_devices');
    }

    /**
     * Register (or refresh) a till. Called on every POS load and every
     * heartbeat, so it doubles as "last seen".
     *
     * @param array $d device_uuid, device_label, outlet_id, user_id,
     *                 pending_count, app_version
     * @return int|false row id
     */
    public function register_device(array $d)
    {
        if (!$this->has_device_table()) {
            return false;
        }

        $uuid = isset($d['device_uuid']) ? trim((string) $d['device_uuid']) : '';
        if ($uuid === '') {
            return false;
        }

        $now     = date('Y-m-d H:i:s', time());
        $outlet  = isset($d['outlet_id']) ? (int) $d['outlet_id'] : 0;
        $pending = isset($d['pending_count']) ? max(0, (int) $d['pending_count']) : 0;
        $label   = isset($d['device_label']) ? trim((string) $d['device_label']) : '';

        // How MUCH the till says it is holding (db_upgrade_038). A count alone
        // cannot be reconciled against the books. Guarded, so deploying the code
        // before the migration changes nothing.
        $has_total = $this->db->field_exists('pending_total', 'pos_devices');
        $p_total   = isset($d['pending_total']) ? round((float) $d['pending_total'], 2) : 0;
        $p_oldest  = isset($d['pending_oldest']) ? trim((string) $d['pending_oldest']) : '';
        $p_oldest  = ($p_oldest !== '' && strtotime($p_oldest) !== false)
            ? date('Y-m-d H:i:s', strtotime($p_oldest))
            : null;

        $existing = $this->db->get_where('pos_devices', array('device_uuid' => $uuid))->row();

        if ($existing) {
            $update = array(
                'outlet_id'          => $outlet,
                'user_id'            => isset($d['user_id']) ? (int) $d['user_id'] : (int) $existing->user_id,
                'pending_count'      => $pending,
                'last_seen_datetime' => $now,
            );

            if ($has_total) {
                $update['pending_total']           = $p_total;
                $update['pending_oldest_datetime'] = $p_oldest;
            }

            // An admin-renamed label must not be overwritten by the device's
            // own default label, so only fill it in when it is still empty.
            if ($label !== '' && trim((string) $existing->device_label) === '') {
                $update['device_label'] = $label;
            }

            if (!empty($d['app_version'])) {
                $update['app_version'] = substr((string) $d['app_version'], 0, 20);
            }

            $this->db->where('id', $existing->id);
            $this->db->update('pos_devices', $update);

            return (int) $existing->id;
        }

        if ($label === '') {
            $label = $this->next_device_label($outlet);
        }

        $insert = array(
            'device_uuid'        => $uuid,
            'device_label'       => $label,
            'outlet_id'          => $outlet,
            'user_id'            => isset($d['user_id']) ? (int) $d['user_id'] : 0,
            'pending_count'      => $pending,
            'last_seen_datetime' => $now,
            'app_version'        => !empty($d['app_version']) ? substr((string) $d['app_version'], 0, 20) : null,
            'status'             => 1,
            'created_datetime'   => $now,
        );

        if ($has_total) {
            $insert['pending_total']           = $p_total;
            $insert['pending_oldest_datetime'] = $p_oldest;
        }

        $this->db->insert('pos_devices', $insert);

        return (int) $this->db->insert_id();
    }

    /** "Till 1", "Till 2" … per outlet, so an admin has something to read. */
    private function next_device_label($outlet_id)
    {
        // Labels must be unique per outlet: two tills both called "Till 2" made the
        // daily report say "no report from Till 2" while the cashier was standing at
        // Till 2 using it. Take the first free number instead of counting rows.
        $this->db->select('device_label');
        $this->db->where('outlet_id', (int) $outlet_id);
        $used = array();
        foreach ($this->db->get('pos_devices')->result() as $row) {
            $used[(string) $row->device_label] = true;
        }

        $n = 1;
        while (isset($used['Till ' . $n])) {
            $n++;
        }

        return 'Till ' . $n;
    }

    /** Mark the moment a device finished a successful sync. */
    public function mark_synced($uuid)
    {
        if (!$this->has_device_table() || !$this->db->field_exists('last_sync_datetime', 'pos_devices')) {
            return;
        }

        $now = date('Y-m-d H:i:s', time());

        $update = array(
            'last_sync_datetime' => $now,
            'last_seen_datetime' => $now,
            'pending_count'      => 0,
        );

        // The queue just drained, so the reported amount drains with it
        // (db_upgrade_038). The next heartbeat corrects any remainder.
        if ($this->db->field_exists('pending_total', 'pos_devices')) {
            $update['pending_total']           = 0;
            $update['pending_oldest_datetime'] = null;
        }

        $this->db->where('device_uuid', (string) $uuid);
        $this->db->update('pos_devices', $update);
    }
    /**
     * All registered tills.
     * @param int $outlet_id 0 = every outlet
     */
    public function devices($outlet_id = 0, $include_retired = true)
    {
        if (!$this->has_device_table()) {
            return array();
        }

        if ($outlet_id > 0) {
            $this->db->where('outlet_id', (int) $outlet_id);
        }
        if (!$include_retired) {
            $this->db->where('status', 1);
        }

        $this->db->order_by('outlet_id', 'ASC');
        $this->db->order_by('id', 'ASC');
        $rows = $this->db->get('pos_devices')->result();

        $this->db->save_queries = false;

        return $rows;
    }

    public function device($id)
    {
        if (!$this->has_device_table()) {
            return null;
        }

        return $this->db->get_where('pos_devices', array('id' => (int) $id))->row();
    }

    public function device_by_uuid($device_uuid)
    {
        if (!$this->has_device_table() || $device_uuid === '') {
            return null;
        }

        $row = $this->db->get_where('pos_devices', array('device_uuid' => (string) $device_uuid))->row();

        $this->db->save_queries = false;

        return $row ? $row : null;
    }

    public function update_device($id, array $data)
    {
        if (!$this->has_device_table()) {
            return;
        }

        $this->db->where('id', (int) $id);
        $this->db->update('pos_devices', $data);
    }

    /**
     * Retire a dead till. It stops raising the report flag, but the audit
     * note is kept so the decision is traceable (proposal §10 #16).
     */
    public function retire_device($id, $note = '')
    {
        if (!$this->has_device_table()) {
            return;
        }

        $this->db->where('id', (int) $id);
        $this->db->update('pos_devices', array(
            'status'       => 0,
            'pending_count' => 0,
            'retired_note' => substr((string) $note, 0, 255),
        ));
    }

    public function revive_device($id)
    {
        if (!$this->has_device_table()) {
            return;
        }

        $this->db->where('id', (int) $id);
        $this->db->update('pos_devices', array('status' => 1, 'retired_note' => null));
    }

    /** Active tills that have not been heard from within the stale window. */
    public function stale_devices($outlet_id = 0)
    {
        if (!$this->has_device_table()) {
            return array();
        }

        $cutoff = date('Y-m-d H:i:s', time() - ($this->stale_minutes() * 60));

        // …but only for tills that are still in service. A device that has been
        // silent for two weeks is retired or replaced, not "missing today": without
        // this floor an old till kept warning on every daily report for ever, which
        // trains everyone to ignore the banner.
        $floor = date('Y-m-d H:i:s', time() - (14 * 86400));

        $sql = "SELECT * FROM pos_devices
                WHERE status = 1
                  AND (last_seen_datetime IS NULL OR last_seen_datetime < ?)
                  AND (last_seen_datetime IS NULL OR last_seen_datetime >= ?)";
        $params = array($cutoff, $floor);

        if ($outlet_id > 0) {
            $sql .= ' AND outlet_id = ?';
            $params[] = (int) $outlet_id;
        }

        $sql .= ' ORDER BY last_seen_datetime ASC';

        $rows = $this->db->query($sql, $params)->result();

        $this->db->save_queries = false;

        return $rows;
    }

    /** Active tills that know they are holding unsynced sales. */
    public function pending_devices($outlet_id = 0)
    {
        if (!$this->has_device_table()) {
            return array();
        }

        $this->db->where('status', 1);
        $this->db->where('pending_count >', 0);
        if ($outlet_id > 0) {
            $this->db->where('outlet_id', (int) $outlet_id);
        }
        $this->db->order_by('pending_count', 'DESC');
        $rows = $this->db->get('pos_devices')->result();

        $this->db->save_queries = false;

        return $rows;
    }

    // ========================================================================
    // 3. The report sync flag (§4A.3)
    // ========================================================================

    /**
     * Can this report be trusted?
     *
     * IMPORTANT — what this can and cannot claim:
     *   ✅ "Till 2 has not reported since 12:40 — figures may be incomplete."
     *   ❌ "3 sales are missing."   (nobody can know that: a truly offline
     *                                device cannot phone home by definition)
     *   ✅ "12 sales were imported after this day closed."
     *
     * @param string $date       Y-m-d of the report
     * @param int    $outlet_id  0 = every outlet
     * @return array
     */
    public function report_status($date, $outlet_id = 0)
    {
        if (!$this->has_device_table()) {
            return array(
                'available'   => false,
                'verified'    => false,
                'stale'       => array(),
                'pending'     => array(),
                'late_count'  => 0,
                'offline_count' => 0,
                'messages'    => array(),
            );
        }

        $stale   = $this->stale_devices($outlet_id);
        $pending = $this->pending_devices($outlet_id);
        $late    = $this->late_import_count($date, $outlet_id);
        $offline = $this->offline_sale_count($date, $outlet_id);

        $messages = array();

        $pending_total = 0;
        foreach ($pending as $p) {
            $pending_total += (int) $p->pending_count;
        }

        if ($pending_total > 0) {
            $messages[] = array(
                'type' => 'pending',
                'text' => $this->lang_or('offline_flag_pending',
                    '%s sale(s) are still waiting on %s device(s) and are NOT in these figures.'),
                'args' => array($pending_total, count($pending)),
            );
        }

        foreach ($stale as $s) {
            $messages[] = array(
                'type' => 'stale',
                'text' => $this->lang_or('offline_flag_stale',
                    'No report from %s since %s — figures may be incomplete.'),
                'args' => array(
                    trim((string) $s->device_label),
                    $s->last_seen_datetime ? date('H:i', strtotime($s->last_seen_datetime)) : '—',
                ),
            );
        }

        if ($late > 0) {
            $messages[] = array(
                'type' => 'late',
                'text' => $this->lang_or('offline_flag_late',
                    'Revised: %s offline sale(s) were imported after this day closed.'),
                'args' => array($late),
            );
        }

        return array(
            'available'     => true,
            'verified'      => (count($stale) === 0 && $pending_total === 0 && $late === 0),
            'stale'         => $stale,
            'pending'       => $pending,
            'pending_total' => $pending_total,
            'late_count'    => $late,
            'offline_count' => $offline,
            'messages'      => $messages,
        );
    }

    /** Normalise a lang call so the model works even if the key is missing. */
    private function lang_or($key, $fallback)
    {
        $line = $this->lang->line($key);

        return ($line === false || $line === null || $line === '') ? $fallback : $line;
    }

    /** Offline sales whose SALE date is $date. */
    public function offline_sale_count($date, $outlet_id = 0)
    {
        if (!$this->db->field_exists('offline_ref', 'orders')) {
            return 0;
        }

        $sql = "SELECT COUNT(*) AS c FROM orders
                WHERE offline_ref IS NOT NULL
                  AND DATE(COALESCE(offline_created_datetime, ordered_datetime)) = ?";
        $params = array($date);

        if ($outlet_id > 0) {
            $sql .= ' AND outlet_id = ?';
            $params[] = (int) $outlet_id;
        }

        $row = $this->db->query($sql, $params)->row();
        $this->db->save_queries = false;

        return $row ? (int) $row->c : 0;
    }

    /**
     * Imports that arrived AFTER the calendar day of the sale they belong to,
     * i.e. the day was already reported and its figures have now moved.
     */
    public function late_import_count($date, $outlet_id = 0)
    {
        if (!$this->db->table_exists('offline_sync_log')) {
            return 0;
        }

        $sql = "SELECT COUNT(*) AS c FROM offline_sync_log
                WHERE status = 'imported'
                  AND DATE(created_datetime) > ?";
        $params = array($date);

        if ($outlet_id > 0) {
            $sql .= ' AND outlet_id = ?';
            $params[] = (int) $outlet_id;
        }

        $row = $this->db->query($sql, $params)->row();
        $this->db->save_queries = false;

        return $row ? (int) $row->c : 0;
    }

    // ========================================================================
    // 4. Import bookkeeping
    // ========================================================================

    /** Idempotency: has this ref already produced an order? */
    public function find_order_by_ref($offline_ref)
    {
        if (!$this->db->field_exists('offline_ref', 'orders')) {
            return null;
        }

        $row = $this->db->get_where('orders', array('offline_ref' => (string) $offline_ref))->row();

        $this->db->save_queries = false;

        return $row ? $row : null;
    }

    public function has_sync_log($offline_ref)
    {
        if (!$this->db->table_exists('offline_sync_log')) {
            return false;
        }

        $this->db->where('offline_ref', (string) $offline_ref);
        $this->db->where('status', 'imported');
        $exists = $this->db->count_all_results('offline_sync_log') > 0;

        $this->db->save_queries = false;

        return $exists;
    }

    /**
     * Take an exclusive lock on every inventory row an offline sale touches.
     *
     * WHY THIS EXISTS — the one real concurrency risk (§6.3):
     *   Pos::insertSale() deducts stock with a read → subtract → write of the
     *   ABSOLUTE value. With one cashier that is harmless, but three tills
     *   flushing at the same instant would each read 10, each write 4, and one
     *   sale's deduction would vanish.
     *
     *   We do not change insertSale() (business logic stays untouched). Instead
     *   the whole import runs inside one transaction and locks the affected
     *   inventory rows FIRST. Every other importer must queue on that lock, so
     *   the read-modify-write is serialised and no update is lost.
     *
     * Codes are sorted so two imports touching the same products always take
     * locks in the same order — that is what prevents a deadlock.
     */
    public function lock_inventory(array $product_codes, $outlet_id)
    {
        if (!$this->db->table_exists('inventory')) {
            return;
        }

        $codes = array();
        foreach ($product_codes as $c) {
            $c = trim((string) $c);
            if ($c !== '') {
                $codes[$c] = $c; // de-duplicate
            }
        }
        sort($codes);

        foreach ($codes as $code) {
            $this->db->query(
                'SELECT id FROM inventory WHERE product_code = ? AND outlet_id = ? FOR UPDATE',
                array($code, (int) $outlet_id)
            );
        }
    }

    /** Current stock for the codes touched, so we can detect an oversell. */
    public function inventory_snapshot(array $product_codes, $outlet_id)
    {
        $codes = array();
        foreach ($product_codes as $c) {
            $c = trim((string) $c);
            if ($c !== '') {
                $codes[$c] = $c;
            }
        }

        if (empty($codes)) {
            return array();
        }

        $this->db->select('product_code, SUM(qty) AS qty', false);
        $this->db->where('outlet_id', (int) $outlet_id);
        $this->db->where_in('product_code', array_values($codes));
        $this->db->group_by('product_code');
        $rows = $this->db->get('inventory')->result();

        // One entry per code, the SUM of its rows: `inventory` is not unique on
        // (product_code, outlet_id), and keeping only the last row hid a negative
        // outlet total behind a duplicated row — so the oversell/negative-stock
        // check never fired.
        $out = array();
        foreach ($rows as $r) {
            $out[(string) $r->product_code] = (float) $r->qty;
        }

        $this->db->save_queries = false;

        return $out;
    }

    /**
     * Write the offline provenance onto a freshly imported order.
     * Done as a separate UPDATE so Pos::insertSale() stays untouched, and it
     * degrades gracefully when the migration has not been run yet.
     */
    public function stamp_offline_order($order_id, array $data)
    {
        if (!$this->db->field_exists('offline_ref', 'orders')) {
            return;
        }

        $update = array();

        foreach (array('offline_ref', 'device_label', 'offline_credit') as $col) {
            if (array_key_exists($col, $data)) {
                $update[$col] = $data[$col];
            }
        }
        foreach (array('offline_created_datetime', 'synced_datetime') as $col) {
            if (!empty($data[$col])) {
                $update[$col] = $data[$col];
            }
        }

        if (empty($update)) {
            return;
        }

        $this->db->where('id', (int) $order_id);
        $this->db->update('orders', $update);
    }

    /** Append one row to the import audit. */
    public function log_sync(array $row)
    {
        if (!$this->db->table_exists('offline_sync_log')) {
            return false;
        }

        $row['created_datetime'] = isset($row['created_datetime'])
            ? $row['created_datetime']
            : date('Y-m-d H:i:s', time());

        $this->db->insert('offline_sync_log', $row);

        return (int) $this->db->insert_id();
    }

    public function log_sync_result($offline_ref, $status, array $extra = array())
    {
        if (!$this->db->table_exists('offline_sync_log')) {
            return false;
        }

        $row = array_merge(array(
            'offline_ref'      => (string) $offline_ref,
            'outlet_id'        => 0,
            'device_uuid'      => null,
            'device_label'     => null,
            'status'           => (string) $status,
            'order_id'         => null,
            'message'          => null,
            'conflict_flags'   => null,
            'payload_json'     => null,
            'created_user_id'  => null,
            'created_datetime' => date('Y-m-d H:i:s', time()),
        ), $extra);

        $this->db->insert('offline_sync_log', $row);

        return (int) $this->db->insert_id();
    }

    // ========================================================================
    // 4b. Receipt archive (§3 B1/B2 — db_upgrade_038)
    // ========================================================================

    public function has_receipt_table()
    {
        return $this->db->table_exists('offline_receipts');
    }

    /**
     * The server's copy of ONE offline receipt.
     *
     * Called from Pos::_import_one_offline_sale() on EVERY exit path, so a
     * receipt the server has seen can never become invisible again — even when
     * the import itself failed and the sale will never post. It is the screen
     * the office reconciles from (proposal §3 B/C).
     *
     * One row per offline_ref, upserted. `attempts` counts how many times the
     * till tried, `receipt_status` holds the latest state. A receipt that has
     * already imported is NEVER downgraded by a later retry.
     *
     * @param array  $sale  the queued payload as received
     * @param string $state one of the RECEIPT_* constants
     * @param array  $extra outlet_id, device_uuid, device_label, user_id,
     *                      order_id, message, conflict_flags
     * @return int|false row id
     */
    public function record_receipt(array $sale, $state, array $extra = array())
    {
        if (!$this->has_receipt_table()) {
            return false;
        }

        $keys  = array('outlet_id', 'device_uuid', 'device_label', 'user_id', 'order_id', 'message', 'conflict_flags');
        $extra = array_merge(array_fill_keys($keys, null), $extra);

        // A payload with no reference still has to be visible: key it by its own
        // content so a retry of the same broken payload updates the same row.
        $ref = isset($sale['offline_ref']) ? trim((string) $sale['offline_ref']) : '';
        if ($ref === '') {
            $ref = 'noref-' . substr(md5(json_encode($sale)), 0, 16);
        }

        $items      = (isset($sale['items']) && is_array($sale['items'])) ? $sale['items'] : array();
        $item_count = 0;
        $total_qty  = 0.0;
        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            ++$item_count;
            $total_qty += (float) (isset($it['qty']) ? $it['qty'] : 0);
        }

        $paid = (float) (isset($sale['paid']) ? $sale['paid'] : 0)
            + (float) (isset($sale['transfer_paid']) ? $sale['transfer_paid'] : 0)
            + (float) (isset($sale['transfer_paid_bank']) ? $sale['transfer_paid_bank'] : 0)
            + (float) (isset($sale['deposit_used']) ? $sale['deposit_used'] : 0);

        $receipt_dt = isset($sale['created_datetime']) ? trim((string) $sale['created_datetime']) : '';
        $receipt_dt = ($receipt_dt !== '' && strtotime($receipt_dt) !== false)
            ? date('Y-m-d H:i:s', strtotime($receipt_dt))
            : null;

        $now = date('Y-m-d H:i:s', time());

        $row = array(
            'install_id'       => isset($sale['install_id']) ? substr(trim((string) $sale['install_id']), 0, 40) : null,
            'origin'           => isset($sale['origin']) ? substr(trim((string) $sale['origin']), 0, 120) : null,
            'outlet_id'        => (int) (isset($sale['outlet_id']) ? $sale['outlet_id'] : 0),
            'device_uuid'      => $extra['device_uuid'] !== null ? substr((string) $extra['device_uuid'], 0, 64) : null,
            'device_label'     => $extra['device_label'] !== null ? substr((string) $extra['device_label'], 0, 64) : null,
            'user_id'          => $extra['user_id'] !== null ? (int) $extra['user_id'] : null,
            'receipt_status'   => (string) $state,
            'order_id'         => $extra['order_id'] !== null ? (int) $extra['order_id'] : null,
            'grandtotal'       => round((float) (isset($sale['grandtotal']) ? $sale['grandtotal'] : 0), 2),
            'paid_total'       => round($paid, 2),
            'item_count'       => $item_count,
            'total_qty'        => round($total_qty, 4),
            'customer_name'    => substr((string) (isset($sale['customer_name']) && $sale['customer_name'] !== ''
                ? $sale['customer_name']
                : (isset($sale['walk_in_name']) ? $sale['walk_in_name'] : '')), 0, 120),
            'payment_method'   => isset($sale['payment_method']) ? substr(trim((string) $sale['payment_method']), 0, 64) : null,
            'receipt_datetime' => $receipt_dt,
            'payload_json'     => json_encode($sale),
            'conflict_flags'   => $extra['conflict_flags'] !== null ? substr((string) $extra['conflict_flags'], 0, 255) : null,
            'last_message'     => $extra['message'] !== null ? substr((string) $extra['message'], 0, 255) : null,
            'updated_datetime' => $now,
        );

        $existing = $this->db->get_where('offline_receipts', array('offline_ref' => $ref))->row();

        if ($existing) {
            // Once a receipt has posted, a later retry ('duplicate') or a later
            // failure must not rewrite history: keep the posted state and its
            // order id, but still record the attempt.
            if ($existing->receipt_status === self::RECEIPT_IMPORTED
                && $state !== self::RECEIPT_IMPORTED) {
                $row['receipt_status'] = self::RECEIPT_IMPORTED;
                unset($row['order_id']);
            }

            $row['attempts'] = (int) $existing->attempts + 1;

            $this->db->where('id', (int) $existing->id);
            $this->db->update('offline_receipts', $row);

            return (int) $existing->id;
        }

        $row['offline_ref']      = $ref;
        $row['attempts']         = 1;
        $row['created_datetime'] = $now;

        $this->db->insert('offline_receipts', $row);

        return (int) $this->db->insert_id();
    }

    /** Paged audit listing for pos/offline_imports. */
    public function import_logs(array $filters = array(), $limit = 50, $offset = 0)    {
        if (!$this->db->table_exists('offline_sync_log')) {
            return array();
        }

        $this->apply_log_filters($filters);
        $this->db->order_by('id', 'DESC');
        $this->db->limit((int) $limit, (int) $offset);
        $rows = $this->db->get('offline_sync_log')->result();

        $this->db->save_queries = false;

        return $rows;
    }

    public function import_logs_count(array $filters = array())
    {
        if (!$this->db->table_exists('offline_sync_log')) {
            return 0;
        }

        $this->apply_log_filters($filters);
        $count = $this->db->count_all_results('offline_sync_log');

        $this->db->save_queries = false;

        return (int) $count;
    }

    private function apply_log_filters(array $filters)
    {
        if (!empty($filters['status'])) {
            $this->db->where('status', $filters['status']);
        }
        if (!empty($filters['outlet_id'])) {
            $this->db->where('outlet_id', (int) $filters['outlet_id']);
        }
        if (!empty($filters['flag'])) {
            // "offline_credit" also matches the audit-only credit filter (§7.1)
            $this->db->like('conflict_flags', $filters['flag']);
        }
        if (!empty($filters['from'])) {
            $this->db->where('created_datetime >=', $filters['from'] . ' 00:00:00');
        }
        if (!empty($filters['to'])) {
            $this->db->where('created_datetime <=', $filters['to'] . ' 23:59:59');
        }
        if (!empty($filters['q'])) {
            $this->db->group_start();
            $this->db->like('offline_ref', $filters['q']);
            $this->db->or_like('device_label', $filters['q']);
            $this->db->or_like('message', $filters['q']);
            $this->db->group_end();
        }
    }

    // ========================================================================
    // 5. Conflicts (§6.4)
    // ========================================================================

    /** Record products pushed into negative stock by this offline sale. */
    public function record_conflicts($offline_ref, $order_id, array $negative, $outlet_id, $device_label)
    {
        if (!$this->db->table_exists('offline_conflicts') || empty($negative)) {
            return;
        }

        $now = date('Y-m-d H:i:s', time());

        foreach ($negative as $code => $qty_after) {
            $this->db->insert('offline_conflicts', array(
                'offline_ref'      => (string) $offline_ref,
                'order_id'         => $order_id ? (int) $order_id : null,
                'product_code'     => (string) $code,
                'outlet_id'        => (int) $outlet_id,
                'qty_after'        => (float) $qty_after,
                'device_label'     => $device_label,
                'created_datetime' => $now,
            ));
        }
    }

    /**
     * Products currently below zero that an offline import contributed to —
     * the list a manager clears during the next stock take.
     */
    public function conflicts($outlet_id = 0, $limit = 200)
    {
        if (!$this->db->table_exists('offline_conflicts')) {
            return array();
        }

        $sql = "SELECT c.product_code,
                       MAX(p.name)                AS product_name,
                       c.outlet_id,
                       COUNT(*)                   AS import_count,
                       MAX(c.created_datetime)    AS last_import,
                       MAX(c.device_label)        AS device_label
                FROM offline_conflicts c
                LEFT JOIN products p ON p.code = c.product_code
                WHERE 1=1";
        $params = array();

        if ($outlet_id > 0) {
            $sql .= ' AND c.outlet_id = ?';
            $params[] = (int) $outlet_id;
        }

        $sql .= ' GROUP BY c.product_code, c.outlet_id
                  ORDER BY last_import DESC
                  LIMIT ' . (int) $limit;

        $rows = $this->db->query($sql, $params)->result();

        // Attach the live stock level and the contributing refs.
        foreach ($rows as $r) {
            $inv = $this->db->get_where('inventory', array(
                'product_code' => $r->product_code,
                'outlet_id'    => $r->outlet_id,
            ))->row();

            $r->qty_now = $inv ? (float) $inv->qty : null;

            $this->db->select('offline_ref');
            $this->db->where('product_code', $r->product_code);
            $this->db->where('outlet_id', $r->outlet_id);
            $this->db->order_by('id', 'DESC');
            $this->db->limit(10);
            $refs = $this->db->get('offline_conflicts')->result();

            $r->refs = array();
            foreach ($refs as $ref) {
                $r->refs[] = $ref->offline_ref;
            }
        }

        $this->db->save_queries = false;

        return $rows;
    }

    // ========================================================================
    // 6. Bootstrap payload cached by the device
    // ========================================================================

    /**
     * Everything the POS needs to survive an outage: catalogue, customers,
     * payment methods, outlet letterhead, tax, currency.
     * Kept deliberately small — it is downloaded on every POS load.
     */
    public function bootstrap_payload($outlet_id, $user_id)
    {
        $setting = $this->db->get_where('site_setting', array('id' => '1'))->row();

        // ---- catalogue (pos_item already holds the outlet-scoped stock) ----
        $products = $this->db->query(
            'SELECT pi.code, pi.name, pi.retail_price, pi.qty,
                    COALESCE(pr.wholesale_price, 0) AS wholesale_price,
                    COALESCE(pr.purchase_price, 0)  AS purchase_price,
                    COALESCE(pc.category_name, "")  AS category_name
             FROM pos_item pi
             LEFT JOIN products   pr ON pr.code = pi.code
             LEFT JOIN product_cat pc ON pc.code = pi.code
             WHERE pi.outlet_id = ?',
            array((int) $outlet_id)
        )->result();

        $catalog = array();
        $catalogIndex = array();
        foreach ($products as $p) {
            $code = (string) $p->code;

            // pos_item repeats a code when the product has more than one inventory
            // row for this outlet. Ship ONE cache entry whose qty is the sum, so an
            // offline till enforces the same stock limit as the online one.
            if (isset($catalogIndex[$code])) {
                $catalog[$catalogIndex[$code]]['qty'] += (float) $p->qty;
                continue;
            }

            $catalogIndex[$code] = count($catalog);
            $catalog[] = array(
                'code'      => $code,
                'name'      => (string) $p->name,
                'category'  => (string) $p->category_name,
                'price'     => (float) $p->retail_price,
                'wholesale' => (float) $p->wholesale_price,
                'cost'      => (float) $p->purchase_price,
                'qty'       => (float) $p->qty,
            );
        }

        // ---- customers + ledger-driven balance (same maths as loadCustomer) ----
        $customers = array();
        $custRows = $this->db->query(
            'SELECT id, fullname, COALESCE(mobile, "") AS mobile, COALESCE(email, "") AS email
             FROM customers ORDER BY id ASC'
        )->result();

        // Same ledger rule as the online screens (Constant_model::customer_balances),
        // so an offline till can never show a different balance than the server.
        // Opening balances carried over from the previous software are included.
        $this->load->model('Constant_model');

        $balance = array();
        foreach ($this->Constant_model->customer_balances() as $cid => $parts) {
            $balance[$cid] = $parts['balance'];
        }

        foreach ($custRows as $c) {
            $b = isset($balance[$c->id]) ? (float) $balance[$c->id] : 0;
            $customers[] = array(
                'cust_id'   => (string) $c->id,
                'cust_name' => (string) $c->fullname,
                'cust_mobile' => (string) $c->mobile,
                // Kept for display only — credit is refused offline (§7.1).
                'cust_balance' => $b,
                'cust_deposit' => $b < 0 ? abs($b) : 0,
            );
        }

        // ---- payment methods ----
        $payments = array();
        $pmRows = $this->db->get_where('payment_method', array('status' => '1'))->result();
        foreach ($pmRows as $pm) {
            $payments[] = array('id' => (string) $pm->id, 'name' => (string) $pm->name);
        }

        // ---- collection (set) sale ----
        // Only when the business profile enables it, so a disabled install ships no
        // extra payload. A set is a list of real products: the till adds the members
        // as ordinary lines and the replay deducts each member's own stock.
        $sets = array();
        if ($this->Constant_model->get_collection_sale()) {
            foreach ($this->Constant_model->sets_for_outlet($outlet_id) as $set) {
                if ((int) $set['status'] !== 1) {
                    continue;
                }

                $members = array();
                foreach ($set['members'] as $m) {
                    $members[] = array(
                        'pcode'           => $m['pcode'],
                        'name'            => $m['name'],
                        'price'           => (float) $m['retail'],
                        'wholesale_price' => (float) $m['wholesale'],
                        'qty'             => (int) $m['required_qty'],
                        'in_stock'        => (float) $m['in_stock'],
                    );
                }

                $sets[] = array(
                    'code'            => $set['code'],
                    'name'            => $set['name'],
                    'sellable'        => (bool) $set['sellable'],
                    'reason'          => (string) $set['reason'],
                    'sets_available'  => (int) $set['sets_available'],
                    'retail_total'    => (float) $set['retail_total'],
                    'wholesale_total' => (float) $set['wholesale_total'],
                    'members'         => $members,
                );
            }
        }

        // ---- outlet letterhead (so an offline receipt looks identical) ----
        $outlet = $this->db->get_where('outlets', array('id' => (int) $outlet_id))->row();

        $user = $this->db->get_where('users', array('id' => (int) $user_id))->row();

        $this->db->save_queries = false;

        return array(
            'generated_at'    => date('Y-m-d H:i:s', time()),
            'install_id'      => $this->install_id(),
            'outlet_id'       => (int) $outlet_id,
            'products'        => $catalog,
            'sets'            => $sets,
            'customers'       => $customers,
            'payment_methods' => $payments,
            'default_customer_id' => $setting ? (string) $setting->default_customer_id : '',
            'tax'             => $setting ? (float) $setting->tax : 0,
            'currency'        => $this->Constant_model->currency_symbol($setting ? $setting->currency : null),
            'site_name'       => $setting ? (string) $setting->site_name : '',
            // The SOFTWARE's brand, for the small top-right attribution on the
            // documents this payload prints (never the client's own name).
            'brand'           => APP_BRAND,
            'date_format'     => $setting ? (string) $setting->datetime_format : 'Y-m-d',
            'offline'         => $this->settings(),
            'cashier'         => array(
                'user_id' => (int) $user_id,
                'name'    => $user ? (string) $user->fullname : '',
            ),
            'outlet'          => array(
                'name'          => $outlet ? (string) $outlet->name : '',
                'address'       => $outlet ? (string) $outlet->address : '',
                'contact'       => $outlet ? (string) $outlet->contact_number : '',
                'receipt_footer' => $outlet ? (string) $outlet->receipt_footer : '',
            ),
        );
    }
}
