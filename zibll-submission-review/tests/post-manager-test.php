<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/i18n-helpers.php';
define('ABSPATH', __DIR__ . '/');
define('ZSR_OPTION', 'zsr_options');
define('ZSR_REVIEW_LOCK_FIXTURE_ONLY', true);
require_once __DIR__ . '/review-lock-test.php';

class WP_Error
{
    public $code;
    public $message;
    public $data;
    public function __construct($code, $message = '', $data = null) { $this->code = $code; $this->message = $message; $this->data = $data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}
function is_wp_error($value) { return $value instanceof WP_Error; }

$pm_options = array(ZSR_OPTION => array('zsr_cap_review' => array('editor'), 'zsr_allow_self_review' => false, 'zsr_notify_author' => false));
$pm_posts = array();
$pm_meta = array();
$pm_current_user = 12;
$pm_hooks = array();
$pm_lock_rows = array();
$pm_status_failure = false;
$pm_history_failure = false;
$pm_notifications = 0;
$pm_scheduled = array();
$pm_wp_lock = false;

class ZsrManagerTestDatabase extends ZsrReviewLockTestDatabase
{
    private $snapshot;
    public $posts = 'wp_posts';
    public function prepare($query, ...$args)
    {
        if (strpos($query, 'FOR UPDATE') !== false) { return str_replace('%d', (string) (int) $args[0], $query); }
        return parent::prepare($query, ...$args);
    }
    public function query($sql)
    {
        if ($sql === 'START TRANSACTION') {
            $this->snapshot = serialize(array($GLOBALS['pm_posts'], $GLOBALS['pm_meta'], $GLOBALS['pm_options'], $GLOBALS['pm_scheduled']));
            return 1;
        }
        if ($sql === 'COMMIT') { $this->snapshot = null; return 1; }
        if ($sql === 'ROLLBACK') {
            if ($this->snapshot !== null) {
                list($GLOBALS['pm_posts'], $GLOBALS['pm_meta'], $GLOBALS['pm_options'], $GLOBALS['pm_scheduled']) = unserialize($this->snapshot);
            }
            $this->snapshot = null;
            return 1;
        }
        if (is_string($sql) && strpos($sql, 'FOR UPDATE') !== false) { return 1; }
        return parent::query($sql);
    }
}
$wpdb = new ZsrManagerTestDatabase($pm_lock_rows);

function get_option($key, $default = false) { return $GLOBALS['pm_options'][$key] ?? $default; }
function update_option($key, $value) { $GLOBALS['pm_options'][$key] = $value; return true; }
function get_current_user_id() { return $GLOBALS['pm_current_user']; }
function get_userdata($id) { return $id > 0 ? (object) array('ID' => $id, 'roles' => array($id === 12 ? 'editor' : 'subscriber'), 'display_name' => 'Test editor') : false; }
function wp_get_current_user() { return get_userdata(get_current_user_id()); }
function wp_roles() { return new class { public function get_names() { return array('editor' => 'Editor', 'subscriber' => 'Subscriber'); } }; }
function get_post($id, $output = null) {
    $id = is_object($id) ? $id->ID : $id;
    if (!isset($GLOBALS['pm_posts'][$id])) { return null; }
    return $output === 'ARRAY_A' ? get_object_vars($GLOBALS['pm_posts'][$id]) : clone $GLOBALS['pm_posts'][$id];
}
function get_post_status($id) { $p = get_post($id); return $p ? $p->post_status : false; }
function get_post_meta($id, $key = '', $single = false) {
    $meta = $GLOBALS['pm_meta'][$id] ?? array();
    if ($key === '') { return array_map(function ($v) { return array($v); }, $meta); }
    return $meta[$key] ?? ($single ? '' : array());
}
function update_post_meta($id, $key, $value) {
    if ($key === 'zsr_review_history' && $GLOBALS['pm_history_failure']) { return false; }
    $GLOBALS['pm_meta'][$id][$key] = $value;
    return true;
}
function delete_post_meta($id, $key) { unset($GLOBALS['pm_meta'][$id][$key]); return true; }
function metadata_exists($type, $id, $key) { return isset($GLOBALS['pm_meta'][$id]) && array_key_exists($key, $GLOBALS['pm_meta'][$id]); }
function wp_update_post($data, $error = false) {
    if ($GLOBALS['pm_status_failure']) { return new WP_Error('test_write_failed', 'fixture failure'); }
    $id = $data['ID'];
    if (!isset($GLOBALS['pm_posts'][$id])) { return new WP_Error('not_found'); }
    foreach ($data as $key => $value) { $GLOBALS['pm_posts'][$id]->$key = $value; }
    $GLOBALS['pm_posts'][$id]->post_modified = '2026-11-30 12:00:00';
    $GLOBALS['pm_posts'][$id]->post_modified_gmt = '2026-11-30 04:00:00';
    do_action('save_post', $id, get_post($id), true);
    return $id;
}
function wp_trash_post($id) {
    update_post_meta($id, '_wp_trash_meta_status', get_post_status($id));
    $result = wp_update_post(array('ID' => $id, 'post_status' => 'trash'), true);
    return is_wp_error($result) ? false : get_post($id);
}
function wp_untrash_post($id) {
    $result = wp_update_post(array('ID' => $id, 'post_status' => apply_filters('wp_untrash_post_status', 'draft', $id, get_post_meta($id, '_wp_trash_meta_status', true))), true);
    return is_wp_error($result) ? false : get_post($id);
}
function wp_clear_scheduled_hook($hook, $args) { unset($GLOBALS['pm_scheduled'][$args[0]]); return true; }
function wp_check_post_lock($id) { return $GLOBALS['pm_wp_lock']; }
function wp_set_post_lock($id) { return array(time(), get_current_user_id()); }
function clean_post_cache($id) {}
function wp_cache_delete($key, $group = '') {}
function wp_slash($value) { return $value; }
function wp_unslash($value) { return $value; }
function wp_strip_all_tags($value) { return strip_tags($value); }
function wp_json_encode($value) { return json_encode($value); }
function current_time($type, $gmt = false) { return $type === 'timestamp' ? time() : '2026-11-30 12:00:00'; }
function get_date_from_gmt($date) { return $date; }
function get_gmt_from_date($date) { return $date; }
function get_post_type($id) { $p = get_post($id); return $p ? $p->post_type : false; }
function wp_get_post_revisions($id, $args = array()) { return array(); }
function wp_is_post_revision($id) { return false; }
function is_sticky($id) { return false; }
function get_object_taxonomies($type, $output = 'names') { return array(); }
function wp_get_object_terms($id, $tax, $args = array()) { return array(); }
function wp_generate_uuid4() { return bin2hex(random_bytes(16)); }
function has_action($name, $callback) { return $GLOBALS['pm_hooks'][$name][$callback]['priority'] ?? false; }
function add_action($name, $callback, $priority = 10, $argc = 1) { $GLOBALS['pm_hooks'][$name][$callback] = array('priority' => $priority, 'argc' => $argc); }
function remove_action($name, $callback, $priority = 10) { unset($GLOBALS['pm_hooks'][$name][$callback]); return true; }
function add_filter($name, $callback, $priority = 10, $argc = 1) { add_action($name, $callback, $priority, $argc); }
function remove_filter($name, $callback, $priority = 10) { return remove_action($name, $callback, $priority); }
function do_action($name, ...$args) { foreach ($GLOBALS['pm_hooks'][$name] ?? array() as $callback => $hook) { call_user_func_array($callback, array_slice($args, 0, $hook['argc'])); } }
function apply_filters($name, $value, ...$args) { foreach ($GLOBALS['pm_hooks'][$name] ?? array() as $callback => $hook) { $value = call_user_func_array($callback, array_slice(array_merge(array($value), $args), 0, $hook['argc'])); } return $value; }
function zibll_save_post_meta($id) { delete_post_meta($id, '_zibll_auth_enabled'); }
function zsr_validate_editor_patch($post, $patch) { return $patch; }
function zsr_editor_core_patch($post, $patch) { return array_merge(array('ID' => $post->ID), $patch['core'] ?? array()); }
function zsr_apply_editor_metadata($id, $patch) { return true; }

require_once dirname(__DIR__) . '/inc/core/options.php';
require_once dirname(__DIR__) . '/inc/core/capabilities.php';
require_once dirname(__DIR__) . '/inc/frontend/review-query.php';
require_once dirname(__DIR__) . '/inc/domain/state-machine.php';
require_once dirname(__DIR__) . '/inc/domain/audit-log.php';
require_once dirname(__DIR__) . '/inc/ajax/review.php';
require_once dirname(__DIR__) . '/inc/domain/post-manager.php';

function pm_assert($condition, $message) { if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); } }
function pm_fixture($status = 'publish', $author = 99) {
    $GLOBALS['pm_posts'][101] = (object) array('ID' => 101, 'post_type' => 'post', 'post_status' => $status, 'post_author' => $author,
        'post_title' => 'Original', 'post_content' => '<p>Body</p>', 'post_excerpt' => '', 'post_name' => 'original',
        'post_date' => $status === 'future' ? '2099-01-01 12:00:00' : '2020-01-01 12:00:00',
        'post_date_gmt' => $status === 'future' ? '2099-01-01 12:00:00' : '2020-01-01 12:00:00',
        'post_modified' => '2020-01-01 12:00:00', 'post_modified_gmt' => '2020-01-01 12:00:00', 'comment_status' => 'closed', 'ping_status' => 'closed');
    $GLOBALS['pm_meta'][101] = array('_zibll_auth_enabled' => 1, 'posts_zibpay' => array('pay_type' => 2, 'pay_price' => 5));
    $GLOBALS['pm_wp_lock'] = false;
    $GLOBALS['pm_status_failure'] = false;
    $GLOBALS['pm_history_failure'] = false;
}

pm_fixture();
$version = zsr_manage_version(get_post(101));
$GLOBALS['pm_meta'][101]['views'] = 900;
pm_assert(zsr_manage_version(get_post(101)) === $version, 'view counts do not invalidate editor versions');
$GLOBALS['pm_meta'][101]['posts_zibpay']['pay_cuont'] = '50';
pm_assert(zsr_manage_version(get_post(101)) === $version, 'sales counters do not invalidate editor versions');
$restored_values = zsr_manage_restore_fields(array(
    array('id' => 'description', 'type' => 'textarea'),
    array('id' => 'enabled', 'type' => 'switcher'),
    array('id' => 'rows', 'type' => 'group', 'fields' => array()),
    array('id' => 'readonly', 'type' => 'text', 'readonly' => true),
), array());
pm_assert($restored_values === array('description' => '', 'enabled' => '0', 'rows' => array()), 'restoring a complete snapshot clears later-added editable fields');
$GLOBALS['pm_current_user'] = 99;
pm_assert(zsr_get_managed_post(101) === false, 'unconfigured group cannot inspect a managed article');
$denied = zsr_manage_execute(101, 'unpublish', array(), $version);
pm_assert(is_wp_error($denied) && get_post_status(101) === 'publish', 'unconfigured group cannot unpublish');
$GLOBALS['pm_current_user'] = 12;
add_action('save_post', 'zibll_save_post_meta', 10, 1);
$result = zsr_manage_execute(101, 'unpublish', array('message' => 'Temporarily offline'), $version);
pm_assert(!is_wp_error($result) && $result['status'] === 'pending', 'unpublish returns published article to pending');
pm_assert(get_post_meta(101, '_zibll_auth_enabled', true) === 1, 'unpublish preserves Giraffe certification fields');
pm_assert(has_action('save_post', 'zibll_save_post_meta') === 10, 'known plugin hook is restored after mutation');
pm_assert(get_post_meta(101, 'posts_zibpay', true)['pay_price'] === 5, 'unpublish preserves payment settings');
pm_assert(get_post_meta(101, 'zsr_state', true) === 'pending', 'unpublish clears old approval result');
pm_assert(count(zsr_get_review_history(101)) === 1, 'unpublish is recorded once');
pm_assert(!$pm_lock_rows, 'successful mutation releases its database lock');
$replay = zsr_manage_execute(101, 'approve', array(), $version);
pm_assert(is_wp_error($replay) && $replay->get_error_code() === 'zsr_conflict', 'stale article version is rejected');

pm_fixture('future');
$pm_scheduled[101] = true;
$result = zsr_manage_execute(101, 'unpublish', array(), zsr_manage_version(get_post(101)));
pm_assert(!is_wp_error($result) && get_post_status(101) === 'pending' && !isset($pm_scheduled[101]), 'unpublish cancels scheduled publication');

pm_fixture('pending', 12);
pm_assert(zsr_get_managed_post(101) !== false, 'self review restriction does not hide own article');
$result = zsr_manage_execute(101, 'approve', array(), zsr_manage_version(get_post(101)));
pm_assert(is_wp_error($result) && get_post_status(101) === 'pending', 'self approval remains prohibited');
pm_assert(!in_array('publish', zsr_manage_allowed_actions(get_post(101)), true), 'self publication is not offered as a bypass');
$result = zsr_manage_execute(101, 'save', array('patch' => array('core' => array('post_author' => 99))), zsr_manage_version(get_post(101)));
pm_assert(is_wp_error($result) && $result->get_error_code() === 'zsr_self_transfer_forbidden' && (int) get_post(101)->post_author === 12, 'self transfer cannot bypass the self review restriction');
pm_fixture('publish', 12);
$result = zsr_manage_execute(101, 'save', array('patch' => array('core' => array('post_title' => 'Updated own article'))), zsr_manage_version(get_post(101)));
pm_assert(!is_wp_error($result) && get_post(101)->post_title === 'Updated own article' && get_post_status(101) === 'publish', 'own published article permits direct edits without self approval');

pm_fixture('pending');
$before = serialize(array($pm_posts, $pm_meta));
$pm_history_failure = true;
$result = zsr_manage_execute(101, 'approve', array(), zsr_manage_version(get_post(101)));
pm_assert(is_wp_error($result) && serialize(array($pm_posts, $pm_meta)) === $before, 'audit write failure rolls back status and metadata');
pm_assert(!$pm_lock_rows && has_action('save_post', 'zibll_save_post_meta') === 10, 'rollback releases lock and restores hook');
$pm_history_failure = false;

pm_fixture('publish');
$pm_wp_lock = 44;
$result = zsr_manage_execute(101, 'unpublish', array(), zsr_manage_version(get_post(101)));
pm_assert(is_wp_error($result) && $result->get_error_code() === 'zsr_locked' && get_post_status(101) === 'publish', 'WordPress editor lock prevents overwrite');

pm_fixture('publish');
$result = zsr_manage_execute(101, 'trash', array(), zsr_manage_version(get_post(101)));
pm_assert(!is_wp_error($result) && get_post_status(101) === 'trash', 'soft delete moves an article to trash');
$result = zsr_manage_execute(101, 'restore', array(), zsr_manage_version(get_post(101)));
pm_assert(!is_wp_error($result) && get_post_status(101) === 'draft', 'restore never silently republishes an article');
pm_fixture('draft');
$result = zsr_manage_execute(101, 'schedule', array('date' => '2099-01-01 12:00:00'), zsr_manage_version(get_post(101)));
pm_assert(!is_wp_error($result) && get_post_status(101) === 'future', 'schedule accepts a future publication date');
$result = zsr_manage_execute(101, 'delete', array(), zsr_manage_version(get_post(101)));
pm_assert(is_wp_error($result), 'permanent deletion is not implemented');

fwrite(STDOUT, "post manager tests passed\n");
