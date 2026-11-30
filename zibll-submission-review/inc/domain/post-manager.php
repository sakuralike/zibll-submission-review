<?php

if (!defined('ABSPATH')) {
    exit;
}

function zsr_manage_error($code, $message, $status = 400)
{
    return new WP_Error($code, $message, array('status' => $status));
}

function zsr_get_managed_post($id, $user_id = 0)
{
    if ((!is_int($id) && !is_string($id)) || (int) $id < 1 || (string) (int) $id !== (string) $id) {
        return false;
    }
    return zsr_get_review_post((int) $id, $user_id, false);
}

function zsr_manage_canonical($value)
{
    if (!is_array($value)) {
        return $value;
    }
    if (array_keys($value) !== range(0, count($value) - 1)) {
        ksort($value, SORT_STRING);
    }
    foreach ($value as $key => $item) {
        $value[$key] = zsr_manage_canonical($item);
    }
    return $value;
}

function zsr_manage_version($post)
{
    if (!is_object($post) || empty($post->ID)) {
        return '';
    }
    $core = array();
    foreach (array('ID', 'post_type', 'post_status', 'post_author', 'post_title', 'post_content', 'post_excerpt', 'post_name', 'post_date', 'post_date_gmt', 'post_modified_gmt', 'post_password', 'comment_status', 'ping_status', 'menu_order', 'post_parent') as $key) {
        $core[$key] = isset($post->$key) ? $post->$key : '';
    }
    $version_meta = array();
    $keys = array('zsr_state', 'zsr_reviewed_at', 'zsr_review_history', 'posts_zibpay', '_zibll_ffqttg_download_resources', '_wr_waifu_id', '_thumbnail_id', '_zibll_auth_enabled', '_zibll_auth_name', '_zibll_auth_desc', 'footer_tabbar', 'article_property', '_zb_password_protected', '_page_watermark_enabled', '_page_watermark_color', '_font_package', '_custom_font_url', '_custom_font_family', '_custom_font_format', '_default_text', '_default_size', '_default_color', '_display_font_preview', '_font_attributes');
    foreach ((array) get_post_meta($post->ID) as $key => $raw) {
        if (in_array($key, $keys, true) || strpos($key, '_single_prefix_') === 0 || preg_match('/^zib_badge_(?:text|color)_[1-6]$/D', $key)) {
            $version_meta[$key] = get_post_meta($post->ID, $key, true);
        }
    }
    if (isset($version_meta['posts_zibpay']) && is_array($version_meta['posts_zibpay'])) { unset($version_meta['posts_zibpay']['pay_cuont']); }
    $theme_keys = array('description', 'keywords', 'title', 'article_maxheight_xz', 'no_article-navs', 'show_layout', 'subtitle', 'featured_video_title', 'featured_video_episode', 'featured_slide', 'featured_video', 'cover_image', 'thumbnail_url');
    $aggregate = get_post_meta($post->ID, 'zib_other_data', true);
    $version_meta['zib_other_data'] = array_intersect_key(is_array($aggregate) ? $aggregate : array(), array_flip($theme_keys));
    foreach ($theme_keys as $key) {
        if (metadata_exists('post', $post->ID, $key)) {
            $version_meta[$key] = get_post_meta($post->ID, $key, true);
        }
    }
    if (function_exists('zib_get_custom_filter_args')) {
        foreach ((array) zib_get_custom_filter_args() as $filter) {
            if (!empty($filter['key'])) {
                $version_meta[$filter['key']] = get_post_meta($post->ID, $filter['key'], true);
            }
        }
    }
    $taxonomies = array();
    foreach ((array) get_object_taxonomies('post') as $taxonomy) {
        $terms = wp_get_object_terms($post->ID, $taxonomy, array('fields' => 'ids'));
        if (!is_wp_error($terms)) { $terms = array_map('intval', $terms); sort($terms); $taxonomies[$taxonomy] = $terms; }
    }
    return hash('sha256', serialize(zsr_manage_canonical(array($core, $version_meta, $taxonomies, is_sticky($post->ID)))));
}

function zsr_manage_allowed_actions($post, $user_id = 0)
{
    $user_id = $user_id ?: get_current_user_id();
    if (!is_object($post) || !zsr_get_managed_post($post->ID, $user_id)) {
        return array();
    }
    if ($post->post_status === 'trash') {
        return array('restore');
    }
    $actions = array('save', 'draft', 'private', 'trash');
    if (in_array($post->post_status, array('publish', 'future'), true)) {
        $actions[] = 'unpublish';
    }
    if ((int) $post->post_author !== (int) $user_id || zsr_get_option('zsr_allow_self_review', false)) {
        if (in_array($post->post_status, array('pending', 'future'), true)) {
            $actions = array_merge($actions, (array) zsr_get_option('zsr_actions', array('approve', 'reject', 'return')));
        }
        $actions[] = 'publish';
        $actions[] = 'schedule';
    }
    return array_values(array_unique($actions));
}

function zsr_manage_editor_lock($post_id)
{
    $post = zsr_get_managed_post($post_id);
    if (!$post || $post->post_status === 'trash') {
        return zsr_manage_error('zsr_forbidden', __('您没有编辑此文章的权限。', 'zib-sub-review'), 403);
    }
    if (!function_exists('wp_check_post_lock') && is_readable(ABSPATH . 'wp-admin/includes/post.php')) {
        require_once ABSPATH . 'wp-admin/includes/post.php';
    }
    $owner = function_exists('wp_check_post_lock') ? wp_check_post_lock($post->ID) : false;
    if ($owner) {
        return zsr_manage_error('zsr_locked', __('文章正在被其他用户编辑，请稍后重试。', 'zib-sub-review'), 409);
    }
    if (function_exists('wp_set_post_lock')) {
        wp_set_post_lock($post->ID);
    }
    return array('post_id' => $post->ID, 'version' => zsr_manage_version($post));
}

function zsr_manage_snapshot_values($post)
{
    $values = function_exists('zsr_editor_values') ? zsr_editor_values($post) : array();
    unset($values['core']['post_password'], $values['core']['password_set'], $values['core']['clear_password'], $values['theme']['views'], $values['theme']['like'], $values['pay']['pay_cuont']);
    if (isset($values['ffqttg']['resources']) && is_array($values['ffqttg']['resources'])) {
        foreach ($values['ffqttg']['resources'] as &$resource) {
            unset($resource['source_token']);
        }
        unset($resource);
    }
    return $values;
}

function zsr_manage_revision_snapshot($post, $values, $version)
{
    return array(
        'values' => $values,
        'version' => $version,
        'user_id' => get_current_user_id(),
        'created_at' => current_time('mysql'),
        'status' => $post->post_status,
    );
}

function zsr_manage_write_snapshot($revision_id, $snapshot)
{
    update_metadata('post', $revision_id, '_zsr_editor_snapshot', wp_slash($snapshot));
    return get_metadata('post', $revision_id, '_zsr_editor_snapshot', true) === $snapshot;
}

function zsr_manage_record_revision($post_id)
{
    if (!function_exists('wp_save_post_revision') || !function_exists('zsr_editor_values')) {
        return 0;
    }
    $post = get_post($post_id);
    $snapshot = zsr_manage_revision_snapshot($post, zsr_manage_snapshot_values($post), zsr_manage_version($post));
    $latest = wp_get_post_revisions($post_id, array('numberposts' => 1, 'check_enabled' => false));
    foreach ($latest as $revision) {
        $old = get_post_meta($revision->ID, '_zsr_editor_snapshot', true);
        if (is_array($old) && isset($old['values']) && zsr_manage_canonical($old['values']) === zsr_manage_canonical($snapshot['values'])) {
            return (int) $revision->ID;
        }
        if (!$old && (!function_exists('wp_is_post_autosave') || !wp_is_post_autosave($revision))
            && $revision->post_title === $post->post_title && $revision->post_content === $post->post_content && $revision->post_excerpt === $post->post_excerpt) {
            return zsr_manage_write_snapshot($revision->ID, $snapshot)
                ? (int) $revision->ID
                : zsr_manage_error('zsr_revision_failed', __('文章修订保存失败。', 'zib-sub-review'), 500);
        }
    }
    $force = function ($check, $latest_revision, $current) use ($post_id) {
        return is_object($current) && (int) $current->ID === (int) $post_id ? false : $check;
    };
    add_filter('wp_save_post_revision_check_for_changes', $force, 10, 3);
    try {
        $revision_id = wp_save_post_revision($post_id);
    } finally {
        remove_filter('wp_save_post_revision_check_for_changes', $force, 10);
    }
    if (is_wp_error($revision_id)) {
        return $revision_id;
    }
    if ($revision_id && !zsr_manage_write_snapshot($revision_id, $snapshot)) {
        return zsr_manage_error('zsr_revision_failed', __('文章修订保存失败。', 'zib-sub-review'), 500);
    }
    return (int) $revision_id;
}

function zsr_manage_clean($post_id)
{
    clean_post_cache($post_id);
    wp_cache_delete($post_id, 'post_meta');
    wp_cache_delete('post_meta_' . $post_id, 'zib_option_meta_data');
    if (function_exists('clean_object_term_cache')) {
        clean_object_term_cache($post_id, 'post');
    }
}

function zsr_manage_execute($post_id, $operation, $payload, $expected_version, $user_id = 0)
{
    global $wpdb;
    $user_id = $user_id ?: get_current_user_id();
    $post = zsr_get_managed_post($post_id, $user_id);
    if (!$post || (int) $user_id !== (int) get_current_user_id()) {
        return zsr_manage_error('zsr_forbidden', __('您没有管理此文章的权限。', 'zib-sub-review'), 403);
    }
    if (!is_string($operation) || !in_array($operation, array('save', 'approve', 'reject', 'return', 'publish', 'schedule', 'unpublish', 'trash', 'restore', 'draft', 'private', 'revision_restore'), true)) {
        return zsr_manage_error('zsr_invalid_action', __('无效的文章操作。', 'zib-sub-review'));
    }
    if (!is_array($payload)) {
        return zsr_manage_error('zsr_invalid_payload', __('请求参数格式无效。', 'zib-sub-review'));
    }
    if (!is_string($expected_version) || !preg_match('/^[a-f0-9]{64}$/D', $expected_version)) {
        return zsr_manage_error('zsr_conflict', __('文章版本无效，请刷新后重试。', 'zib-sub-review'), 409);
    }
    if (!hash_equals(zsr_manage_version($post), $expected_version)) {
        return zsr_manage_error('zsr_conflict', __('文章已被修改，请刷新后核对最新内容。', 'zib-sub-review'), 409);
    }
    $is_edit = in_array($operation, array('save', 'revision_restore'), true);
    $permission_operation = $operation === 'revision_restore' ? 'save' : $operation;
    if (!in_array($permission_operation, zsr_manage_allowed_actions($post, $user_id), true)) {
        return zsr_manage_error('zsr_action_forbidden', __('当前状态或自审设置不允许此操作。', 'zib-sub-review'), 403);
    }
    $editor_lock = zsr_manage_editor_lock($post->ID);
    if (is_wp_error($editor_lock) && $operation !== 'restore') {
        return $editor_lock;
    }
    $patch = array();
    if (isset($payload['patch'])) {
        if (!$is_edit || !is_array($payload['patch'])) {
            return zsr_manage_error('zsr_invalid_payload', __('保存修改与状态操作必须分别提交。', 'zib-sub-review'));
        }
        $patch = zsr_validate_editor_patch($post, $payload['patch']);
        if (is_wp_error($patch)) {
            return $patch;
        }
        if (isset($patch['core']['post_author']) && (int) $patch['core']['post_author'] !== (int) $post->post_author
            && (int) $post->post_author === (int) $user_id && $post->post_status !== 'publish'
            && !zsr_get_option('zsr_allow_self_review', false)) {
            return zsr_manage_error('zsr_self_transfer_forbidden', __('未开启自审时，不能转让自己的未发布文章，请由其他审核人修改作者。', 'zib-sub-review'), 403);
        }
    }
    if ($is_edit && !$patch) {
        return array('post_id' => (int) $post->ID, 'status' => $post->post_status, 'version' => $expected_version, 'message' => __('没有需要保存的修改。', 'zib-sub-review'));
    }
    $message = isset($payload['message']) && is_string($payload['message']) ? trim(wp_strip_all_tags($payload['message'])) : '';
    $message = function_exists('mb_substr') ? mb_substr($message, 0, 2000, 'UTF-8') : substr($message, 0, 2000);
    $transition = null;
    $target_status = $post->post_status;
    $postarr = array('ID' => $post->ID);
    if ($is_edit) {
        $postarr = zsr_editor_core_patch($post, $patch);
        if (is_wp_error($postarr)) {
            return $postarr;
        }
        unset($postarr['post_type']);
        $postarr['ID'] = $post->ID;
        $postarr['post_status'] = $post->post_status;
        if (isset($postarr['post_date'])) {
            $gmt = get_gmt_from_date($postarr['post_date']);
            $time = strtotime($gmt . ' UTC');
            if (!$time || ($post->post_status === 'publish' && $time > time()) || ($post->post_status === 'future' && $time <= time())) {
                return zsr_manage_error('zsr_date_requires_action', __('请通过发布或定时发布操作修改发布状态与计划时间。', 'zib-sub-review'));
            }
            $postarr['post_date_gmt'] = $gmt;
        }
    } elseif (in_array($operation, array('approve', 'reject', 'return'), true)) {
        $settings = zsr_get_options();
        $already_reviewed = false;
        foreach (zsr_get_review_history($post->ID) as $event) {
            if ((int) ($event['reviewer_id'] ?? 0) === (int) $user_id && in_array($event['method'] ?? '', array('approve', 'reject', 'return'), true)) {
                $already_reviewed = true;
            }
        }
        $transition = zsr_state_transition($post->post_status, get_post_meta($post->ID, 'zsr_state', true), $operation, $settings, array(
            'post_type' => 'post', 'can_review' => true, 'can_review_others' => true,
            'is_self' => (int) $post->post_author === (int) $user_id, 'is_other' => (int) $post->post_author !== (int) $user_id,
            'message' => $message, 'already_reviewed' => $already_reviewed,
            'last_reviewed_at' => get_post_meta($post->ID, 'zsr_reviewed_at', true),
        ));
        if (!$transition['ok']) {
            return zsr_manage_error($transition['code'], $transition['message']);
        }
        $target_status = $transition['to_status'];
        $message = $transition['message'];
        if ($target_status === 'publish' && strtotime($post->post_date_gmt . ' UTC') > time()) {
            $postarr['post_date'] = current_time('mysql');
            $postarr['post_date_gmt'] = current_time('mysql', true);
        }
    } elseif ($operation === 'unpublish') {
        $target_status = 'pending';
        $transition = array(
            'ok' => true, 'method' => 'unpublish', 'from_status' => $post->post_status,
            'from_state' => get_post_meta($post->ID, 'zsr_state', true),
            'to_status' => 'pending', 'to_state' => 'pending', 'message' => $message, 'status_changed' => true,
        );
        if ($post->post_status === 'future') {
            $postarr['post_date'] = current_time('mysql');
            $postarr['post_date_gmt'] = current_time('mysql', true);
        }
    } elseif ($operation === 'publish') {
        $target_status = 'publish';
        $postarr['post_date'] = current_time('mysql');
        $postarr['post_date_gmt'] = current_time('mysql', true);
    } elseif ($operation === 'schedule') {
        $date = isset($payload['date']) && is_string($payload['date']) ? str_replace('T', ' ', $payload['date']) : '';
        if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}$/D', $date)) {
            $date .= ':00';
        }
        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $date)
            || !strtotime($date) || gmdate('Y-m-d H:i:s', strtotime($date . ' UTC')) !== $date
            || strtotime(get_gmt_from_date($date) . ' UTC') <= time() + 60) {
            return zsr_manage_error('zsr_invalid_date', __('请选择至少一分钟后的有效发布时间。', 'zib-sub-review'));
        }
        $target_status = 'future';
        $postarr['post_date'] = $date;
        $postarr['post_date_gmt'] = get_gmt_from_date($date);
    } elseif (in_array($operation, array('draft', 'private'), true)) {
        $target_status = $operation;
    } elseif ($operation === 'trash') {
        if (defined('EMPTY_TRASH_DAYS') && !EMPTY_TRASH_DAYS) {
            return zsr_manage_error('zsr_trash_disabled', __('站点未启用回收站，已取消删除操作。', 'zib-sub-review'));
        }
        $target_status = 'trash';
    } elseif ($operation === 'restore') {
        $target_status = 'draft';
    }
    if ($target_status === 'trash' && defined('EMPTY_TRASH_DAYS') && !EMPTY_TRASH_DAYS) {
        return zsr_manage_error('zsr_trash_disabled', __('站点未启用回收站，已取消删除操作。', 'zib-sub-review'));
    }
    $lock = zsr_acquire_review_lock($post->ID, $user_id);
    if (!$lock) {
        return zsr_manage_error('zsr_locked', __('文章正在被其他请求处理，请稍后重试。', 'zib-sub-review'), 409);
    }
    $transaction = false;
    $removed = array();
    $deferred = array();
    $result = null;
    $before = $post;
    $before_password_protected = get_post_meta($post->ID, '_zb_password_protected', true);
    $revision_ids = array();
    try {
        zsr_manage_clean($post->ID);
        $post = zsr_get_managed_post($post->ID, $user_id);
        if (!$post || !hash_equals(zsr_manage_version($post), $expected_version)) {
            return zsr_manage_error('zsr_conflict', __('文章已被修改，请刷新后核对最新内容。', 'zib-sub-review'), 409);
        }
        if ($wpdb->query('START TRANSACTION') === false) {
            return zsr_manage_error('zsr_transaction_failed', __('无法开始文章保存，请稍后重试。', 'zib-sub-review'), 500);
        }
        $transaction = true;
        if (!empty($wpdb->posts)) {
            if ($wpdb->query($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE", $post->ID)) === false) {
                throw new RuntimeException('row_lock_failed');
            }
            zsr_manage_clean($post->ID);
            $post = get_post($post->ID);
            if (!hash_equals(zsr_manage_version($post), $expected_version)) {
                $result = zsr_manage_error('zsr_conflict', __('文章已被修改，请刷新后核对最新内容。', 'zib-sub-review'), 409);
                throw new RuntimeException('content_changed');
            }
        }
        foreach (array('save_post' => array('zibll_save_post_meta', 'zb_save_password_protection_meta'), 'pending_to_publish' => array('zib_newmsg_pending_to_publish', 'zib_email_pending_to_publish'), 'transition_post_status' => array('zb_assign_passwords_on_publish')) as $hook => $callbacks) {
            foreach ($callbacks as $callback) {
                $priority = has_action($hook, $callback);
                if ($priority !== false && remove_action($hook, $callback, $priority)) {
                    $removed[] = array($hook, $callback, $priority, $hook === 'transition_post_status' || $callback === 'zb_save_password_protection_meta' ? 3 : 1);
                }
            }
        }
        global $wp_filter;
        foreach (array('save_post', 'updated_post_meta') as $hook) {
            if (!isset($wp_filter[$hook]) || !is_object($wp_filter[$hook]) || !isset($wp_filter[$hook]->callbacks)) { continue; }
            foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
                foreach ($callbacks as $entry) {
                    $callback = $entry['function'];
                    $name = is_string($callback) ? $callback : (is_array($callback) ? (is_object($callback[0]) ? get_class($callback[0]) : $callback[0]) . '::' . $callback[1] : '');
                    if (in_array($name, array('zibll_pan_parse_post_links', 'zib_post_baidu_resource_submission', 'zib_ms::sync_post', 'zib_ms::sync_post_meta', 'zib_user_level_integral_add::post_new', 'zibpay_points_free_add::post_new'), true)) {
                        remove_action($hook, $callback, $priority);
                        $deferred[] = array($hook, $callback, $priority, $entry['accepted_args']);
                    }
                }
            }
        }
        if ($is_edit) {
            $revision = zsr_manage_record_revision($post->ID);
            if (is_wp_error($revision)) { $result = $revision; throw new RuntimeException('revision_failed'); }
            if ($revision) { $revision_ids[] = $revision; }
        }
        $postarr['post_status'] = $target_status;
        if ($target_status === 'trash') {
            $updated = wp_trash_post($post->ID);
        } elseif ($operation === 'restore') {
            add_filter('wp_untrash_post_status', 'zsr_manage_restore_status', PHP_INT_MAX, 3);
            try {
                $updated = wp_untrash_post($post->ID);
            } finally {
                remove_filter('wp_untrash_post_status', 'zsr_manage_restore_status', PHP_INT_MAX);
            }
        } else {
            $updated = wp_update_post(wp_slash($postarr), true);
        }
        if (is_wp_error($updated) || !$updated || get_post_status($post->ID) !== $target_status) {
            $result = is_wp_error($updated) ? $updated : zsr_manage_error('zsr_save_failed', __('文章保存失败，修改未生效。', 'zib-sub-review'), 500);
            throw new RuntimeException('post_write_failed');
        }
        if ($is_edit) {
            $metadata_result = zsr_apply_editor_metadata($post->ID, $patch);
            if (is_wp_error($metadata_result) || !$metadata_result) {
                $result = is_wp_error($metadata_result) ? $metadata_result : zsr_manage_error('zsr_meta_failed', __('文章属性保存失败，已取消修改。', 'zib-sub-review'), 500);
                throw new RuntimeException('metadata_failed');
            }
        }
        if ($post->post_status === 'future' && $target_status !== 'future') {
            $cleared = wp_clear_scheduled_hook('publish_future_post', array((int) $post->ID));
            if (is_wp_error($cleared) || $cleared === false) { throw new RuntimeException('schedule_clear_failed'); }
        }
        $state = $transition ? $transition['to_state'] : ($target_status === 'pending' ? 'pending' : ($target_status === 'draft' ? 'draft' : 'approved'));
        if (!$is_edit && !zsr_update_review_meta_checked($post->ID, 'zsr_state', $state)) { throw new RuntimeException('state_write_failed'); }
        if (!$is_edit) {
            foreach (array('zsr_reviewed_at' => current_time('mysql'), 'zsr_reviewed_by' => $user_id, 'zsr_reviewer_name' => wp_get_current_user()->display_name) as $key => $value) {
                if (!zsr_update_review_meta_checked($post->ID, $key, $value)) { throw new RuntimeException('review_meta_failed'); }
            }
        }
        if (in_array($operation, array('reject', 'return', 'unpublish'), true)) {
            if (!zsr_update_review_meta_checked($post->ID, 'zsr_reject_reason', $message)) { throw new RuntimeException('reason_write_failed'); }
        } elseif (!$is_edit) {
            delete_post_meta($post->ID, 'zsr_reject_reason');
        }
        if (zsr_append_review_history($post->ID, $operation, $post->post_status, $target_status, $message, $user_id, wp_get_current_user()->display_name) === false) {
            throw new RuntimeException('history_write_failed');
        }
        if ($is_edit) {
            $revision = zsr_manage_record_revision($post->ID);
            if (is_wp_error($revision)) { $result = $revision; throw new RuntimeException('revision_failed'); }
            if ($revision) { $revision_ids[] = $revision; }
        }
        if ($wpdb->query('COMMIT') === false) { throw new RuntimeException('commit_failed'); }
        $transaction = false;
    } catch (Throwable $error) {
        if ($transaction) {
            $wpdb->query('ROLLBACK');
            $transaction = false;
        }
        zsr_manage_clean($before->ID);
        foreach (array('cron', 'sticky_posts', 'alloptions', 'notoptions') as $option) {
            wp_cache_delete($option, 'options');
        }
        if (function_exists('clean_term_cache')) {
            foreach ((array) get_object_taxonomies('post') as $taxonomy) {
                $terms = wp_get_object_terms($before->ID, $taxonomy, array('fields' => 'ids'));
                if (!is_wp_error($terms)) { clean_term_cache(array_unique(array_merge($terms, $patch['taxonomies'][$taxonomy] ?? array())), $taxonomy); }
            }
        }
        foreach ($revision_ids as $revision_id) { zsr_manage_clean($revision_id); }
        if (function_exists('zsr_log')) {
            zsr_log('error', 'manager.save_failed', array('post_id' => $before->ID, 'action' => $operation, 'reason_code' => is_wp_error($result) ? $result->get_error_code() : 'persistence_failed'));
        }
        return $result ?: zsr_manage_error('zsr_save_failed', __('保存失败，已取消本次修改，请重试。', 'zib-sub-review'), 500);
    } finally {
        if ($transaction) { $wpdb->query('ROLLBACK'); }
        foreach (array_merge($removed, $deferred) as $hook) { add_action($hook[0], $hook[1], $hook[2], $hook[3]); }
        zsr_release_review_lock($before->ID, $lock);
    }
    zsr_manage_clean($before->ID);
    $saved = get_post($before->ID);
    $warnings = array();
    foreach ($deferred as $hook) {
        if ($hook[0] !== 'save_post') { continue; }
        try {
            $args = $hook[0] === 'save_post' ? array($saved->ID, $saved, true) : ($hook[0] === 'transition_post_status' ? array($saved->post_status, $before->post_status, $saved) : array($saved));
            call_user_func_array($hook[1], array_slice($args, 0, $hook[3]));
        } catch (Throwable $error) {
            $warnings[] = __('文章已保存，发布后同步失败，请联系管理员检查。', 'zib-sub-review');
        }
    }
    if ($saved->post_status === 'publish' && function_exists('zb_assign_passwords_to_all_users')
        && get_post_meta($saved->ID, '_zb_password_protected', true)
        && ($before->post_status !== 'publish' || !$before_password_protected)) {
        try { zb_assign_passwords_to_all_users($saved->ID); } catch (Throwable $error) {
            $warnings[] = __('文章已保存，访问密码同步失败，请联系管理员检查。', 'zib-sub-review');
        }
    }
    if ($is_edit && function_exists('do_action')) {
        try {
            do_action('zsr_managed_article_saved', $saved, $patch);
        } catch (Throwable $error) {
            $warnings[] = __('文章已保存，关联插件同步失败，请勿重复提交。', 'zib-sub-review');
            if (function_exists('zsr_log')) {
                zsr_log('error', 'manager.sync_failed', array('post_id' => $before->ID, 'action' => $operation, 'reason_code' => 'plugin_sync_failed'));
            }
        }
    }
    $notifications = array();
    if ($transition && function_exists('zsr_notify_review_author')) {
        $notifications = zsr_notify_review_author($before, $transition, $user_id);
    }
    if (function_exists('zsr_log')) {
        zsr_log('info', 'manager.saved', array('post_id' => $before->ID, 'user_id' => $user_id, 'action' => $operation, 'from_status' => $before->post_status, 'to_status' => $saved->post_status));
    }
    return array(
        'post_id' => (int) $saved->ID, 'status' => $saved->post_status, 'version' => zsr_manage_version($saved),
        'message' => __('操作已完成。', 'zib-sub-review'), 'notifications' => $notifications, 'warnings' => $warnings,
    );
}

function zsr_manage_restore_status($status, $post_id = 0, $previous_status = '')
{
    return 'draft';
}

function zsr_editor_autosave($post_id, $patch, $expected_version)
{
    global $wpdb;
    $post = zsr_get_managed_post($post_id);
    if (!$post || $post->post_status === 'trash') {
        return zsr_manage_error('zsr_forbidden', __('您没有编辑此文章的权限。', 'zib-sub-review'), 403);
    }
    if (!is_string($expected_version) || !hash_equals(zsr_manage_version($post), $expected_version)) {
        return zsr_manage_error('zsr_conflict', __('文章已被修改，请刷新后核对最新内容。', 'zib-sub-review'), 409);
    }
    $patch = zsr_validate_editor_patch($post, $patch);
    if (is_wp_error($patch)) { return $patch; }
    $lock_result = zsr_manage_editor_lock($post_id);
    if (is_wp_error($lock_result)) { return $lock_result; }
    $values = zsr_manage_snapshot_values($post);
    foreach ($patch as $section => $fields) {
        foreach ($fields as $key => $value) { $values[$section][$key] = $value; }
    }
    unset($values['core']['post_password'], $values['core']['clear_password'], $values['core']['password_set'], $values['theme']['views'], $values['theme']['like'], $values['pay']['pay_cuont']);
    if (isset($values['ffqttg']['resources']) && is_array($values['ffqttg']['resources'])) {
        foreach ($values['ffqttg']['resources'] as &$resource) { unset($resource['source_token']); }
        unset($resource);
    }
    $snapshot = zsr_manage_revision_snapshot($post, $values, $expected_version);
    $revision = array(
        'post_title' => $values['core']['post_title'] ?? $post->post_title,
        'post_content' => $values['core']['post_content'] ?? $post->post_content,
        'post_excerpt' => $values['core']['post_excerpt'] ?? $post->post_excerpt,
        'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $post->ID,
        'post_author' => get_current_user_id(), 'post_name' => $post->ID . '-autosave-v1',
    );
    $lock = zsr_acquire_review_lock($post_id, get_current_user_id());
    if (!$lock) {
        return zsr_manage_error('zsr_locked', __('文章正在被其他请求处理，请稍后重试。', 'zib-sub-review'), 409);
    }
    $transaction = false;
    $revision_id = 0;
    $result = null;
    $removed = has_action('save_post', 'zibll_save_post_meta');
    if ($removed !== false) { remove_action('save_post', 'zibll_save_post_meta', $removed); }
    try {
        if ($wpdb->query('START TRANSACTION') === false) {
            return zsr_manage_error('zsr_transaction_failed', __('无法开始自动保存，请稍后重试。', 'zib-sub-review'), 500);
        }
        $transaction = true;
        if ($wpdb->query($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE", $post_id)) === false) {
            throw new RuntimeException('row_lock_failed');
        }
        zsr_manage_clean($post_id);
        $current = zsr_get_managed_post($post_id);
        if (!$current || !hash_equals(zsr_manage_version($current), $expected_version)) {
            $result = zsr_manage_error('zsr_conflict', __('文章已被修改，请刷新后核对最新内容。', 'zib-sub-review'), 409);
            throw new RuntimeException('content_changed');
        }
        if (function_exists('wp_check_post_lock') && wp_check_post_lock($post_id)) {
            $result = zsr_manage_error('zsr_locked', __('文章正在被其他用户编辑，请稍后重试。', 'zib-sub-review'), 409);
            throw new RuntimeException('editor_locked');
        }
        $existing = wp_get_post_autosave($post_id, get_current_user_id());
        if ($existing) { $revision['ID'] = $existing->ID; }
        $revision_id = wp_insert_post(wp_slash($revision), true);
        if (is_wp_error($revision_id) || !$revision_id) {
            $result = is_wp_error($revision_id) ? $revision_id : null;
            throw new RuntimeException('revision_failed');
        }
        if (!zsr_manage_write_snapshot($revision_id, $snapshot)) {
            throw new RuntimeException('snapshot_failed');
        }
        if ($wpdb->query('COMMIT') === false) { throw new RuntimeException('commit_failed'); }
        $transaction = false;
    } catch (Throwable $error) {
        if ($transaction) { $wpdb->query('ROLLBACK'); $transaction = false; }
        if (is_int($revision_id) && $revision_id > 0) { zsr_manage_clean($revision_id); }
        zsr_manage_clean($post_id);
        return $result ?: zsr_manage_error('zsr_autosave_failed', __('自动保存失败，请重试。', 'zib-sub-review'), 500);
    } finally {
        if ($transaction) { $wpdb->query('ROLLBACK'); }
        if ($removed !== false) { add_action('save_post', 'zibll_save_post_meta', $removed, 1); }
        zsr_release_review_lock($post_id, $lock);
    }
    return array('revision_id' => (int) $revision_id, 'version' => $expected_version, 'saved_at' => $snapshot['created_at']);
}

function zsr_editor_revisions($post_id)
{
    if (!zsr_get_managed_post($post_id)) {
        return array();
    }
    $items = array();
    foreach (wp_get_post_revisions($post_id, array('numberposts' => 50, 'check_enabled' => false)) as $revision) {
        $autosave = function_exists('wp_is_post_autosave') && wp_is_post_autosave($revision);
        if ($autosave && (int) $revision->post_author !== get_current_user_id()) { continue; }
        $snapshot = get_post_meta($revision->ID, '_zsr_editor_snapshot', true);
        $author = get_userdata($revision->post_author);
        $items[] = array(
            'id' => (int) $revision->ID, 'author' => $author ? $author->display_name : '',
            'date' => $revision->post_modified, 'autosave' => (bool) $autosave,
            'complete' => is_array($snapshot) && isset($snapshot['values']),
        );
    }
    return $items;
}

function zsr_manage_restore_fields($fields, $values)
{
    $result = array();
    foreach ($fields as $field) {
        if (!empty($field['readonly'])) { continue; }
        $key = $field['id'];
        $type = $field['type'] ?? 'text';
        if ($type === 'fieldset') {
            $result[$key] = zsr_manage_restore_fields($field['fields'] ?? array(), isset($values[$key]) && is_array($values[$key]) ? $values[$key] : array());
        } elseif ($type === 'group') {
            $result[$key] = array();
            foreach (isset($values[$key]) && is_array($values[$key]) ? $values[$key] : array() as $row) {
                $result[$key][] = zsr_manage_restore_fields($field['fields'] ?? array(), is_array($row) ? $row : array());
            }
        } elseif (array_key_exists($key, $values)) {
            $result[$key] = $values[$key];
        } else {
            $result[$key] = !empty($field['multiple']) || ($type === 'checkbox' && !empty($field['options'])) ? array()
                : ($type === 'attachment' ? 0 : (in_array($type, array('switcher', 'checkbox'), true) ? '0' : ''));
        }
    }
    return $result;
}

function zsr_editor_restore($post_id, $revision_id, $expected_version)
{
    $post = zsr_get_managed_post($post_id);
    $revision = get_post($revision_id);
    if (!$post || !$revision || $revision->post_type !== 'revision' || (int) $revision->post_parent !== (int) $post_id
        || (function_exists('wp_is_post_autosave') && wp_is_post_autosave($revision) && (int) $revision->post_author !== get_current_user_id())) {
        return zsr_manage_error('zsr_revision_forbidden', __('无法恢复此文章版本。', 'zib-sub-review'), 403);
    }
    $snapshot = get_post_meta($revision_id, '_zsr_editor_snapshot', true);
    $patch = is_array($snapshot) && isset($snapshot['values']) && is_array($snapshot['values']) ? $snapshot['values'] : array('core' => array(
        'post_title' => $revision->post_title, 'post_content' => $revision->post_content, 'post_excerpt' => $revision->post_excerpt,
    ));
    $supported = array();
    foreach (zsr_editor_schema($post) as $section) {
        if (empty($section['error']) && isset($patch[$section['id']]) && is_array($patch[$section['id']])) {
            $supported[$section['id']] = in_array($section['id'], array('core', 'taxonomies'), true)
                ? zsr_editor_filter_values($section['fields'], $patch[$section['id']])
                : zsr_manage_restore_fields($section['fields'], $patch[$section['id']]);
        }
    }
    $patch = $supported;
    unset($patch['core']['post_password'], $patch['core']['password_set'], $patch['core']['clear_password'], $patch['core']['post_date'], $patch['theme']['views'], $patch['theme']['like'], $patch['pay']['pay_cuont']);
    if (isset($patch['ffqttg']['resources']) && is_array($patch['ffqttg']['resources'])) {
        foreach ($patch['ffqttg']['resources'] as &$resource) { unset($resource['source_token']); }
        unset($resource);
        if (function_exists('zsr_editor_restore_resources')) {
            $resources = zsr_editor_restore_resources($post, $patch['ffqttg']['resources'], $patch['taxonomies']['category'] ?? wp_get_post_categories($post_id));
            if (is_wp_error($resources)) { return $resources; }
            $patch['ffqttg']['resources'] = $resources;
        }
    }
    return zsr_manage_execute($post_id, 'revision_restore', array('patch' => $patch), $expected_version);
}
