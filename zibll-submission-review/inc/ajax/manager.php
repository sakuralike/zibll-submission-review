<?php

if (!defined('ABSPATH')) {
    exit;
}

function zsr_manager_error($error)
{
    $data = $error->get_error_data();
    $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : 400;
    wp_send_json_error(array('code' => $error->get_error_code(), 'message' => $error->get_error_message()), $status);
}

function zsr_manager_gate()
{
    nocache_headers();
    if (!zsr_can_review()) {
        zsr_manager_error(new WP_Error('zsr_forbidden', __('没有文章管理权限。', 'zib-sub-review'), array('status' => 403)));
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || !isset($_POST['_wpnonce']) || !is_string($_POST['_wpnonce'])
        || !wp_verify_nonce($_POST['_wpnonce'], 'zsr_article_manager')) {
        zsr_manager_error(new WP_Error('zsr_nonce', __('安全校验失败，请刷新页面。', 'zib-sub-review'), array('status' => 403)));
    }
}

function zsr_manager_positive_id($value)
{
    return (is_string($value) || is_int($value)) && preg_match('/^[1-9][0-9]*$/D', (string) $value)
        && (string) (int) $value === (string) $value ? (int) $value : 0;
}

function zsr_manager_input()
{
    $raw = $_POST['payload'] ?? '{}';
    if (!is_string($raw) || strlen($raw) > 4 * MB_IN_BYTES) {
        zsr_manager_error(new WP_Error('zsr_payload', __('文章数据格式或大小无效。', 'zib-sub-review')));
    }
    $payload = json_decode(wp_unslash($raw), true, 32);
    if (!is_array($payload) || json_last_error() !== JSON_ERROR_NONE) {
        zsr_manager_error(new WP_Error('zsr_payload', __('文章数据格式无效。', 'zib-sub-review')));
    }
    return $payload;
}

function zsr_manager_editor_response($post)
{
    return array(
        'post' => array('id' => (int) $post->ID, 'title' => $post->post_title, 'status' => $post->post_status, 'date' => $post->post_date),
        'sections' => zsr_editor_schema($post),
        'values' => zsr_editor_values($post),
        'version' => zsr_manage_version($post),
        'actions' => zsr_manage_allowed_actions($post),
        'revisions' => zsr_editor_revisions($post->ID),
    );
}

function zsr_manage_bulk($payload, $user_id = 0)
{
    $user_id = (int) ($user_id ?: get_current_user_id());
    if ($user_id < 1 || $user_id !== (int) get_current_user_id() || !zsr_can_review($user_id)) {
        return new WP_Error('zsr_forbidden', __('没有文章管理权限。', 'zib-sub-review'), array('status' => 403));
    }
    if (!is_array($payload)) {
        return new WP_Error('zsr_bulk', __('文章数据格式无效。', 'zib-sub-review'));
    }
    $items = $payload['items'] ?? array();
    $method = $payload['method'] ?? '';
    if (!is_array($items) || !$items || count($items) > 50
        || !is_string($method) || !in_array($method, array('approve', 'reject', 'return', 'unpublish', 'trash', 'restore', 'save'), true)) {
        return new WP_Error('zsr_bulk', __('请勾选当前页的文章并选择批量操作，最多 50 篇。', 'zib-sub-review'));
    }
    $patch = $payload['patch'] ?? array();
    if (!is_array($patch) || array_diff(array_keys($patch), array('core', 'taxonomies'))
        || (isset($patch['taxonomies']) && !is_array($patch['taxonomies']))
        || (isset($patch['core']) && (!is_array($patch['core'])
        || array_diff(array_keys($patch['core']), array('post_author', 'comment_status', 'ping_status', 'sticky'))))) {
        return new WP_Error('zsr_bulk_fields', __('批量编辑包含不支持的字段。', 'zib-sub-review'));
    }
    foreach ((array) ($patch['taxonomies'] ?? array()) as $taxonomy => $terms) {
        $object = get_taxonomy($taxonomy);
        if (!is_array($terms) || !$object || !$object->show_ui || !in_array('post', $object->object_type, true)) {
            return new WP_Error('zsr_bulk_terms', __('批量分类格式无效。', 'zib-sub-review'));
        }
        foreach ($terms as $term) {
            if (!zsr_manager_positive_id($term) || !term_exists((int) $term, $taxonomy)) {
                return new WP_Error('zsr_bulk_terms', __('批量分类格式无效。', 'zib-sub-review'));
            }
        }
    }
    $seen = array();
    foreach ($items as $item) {
        $id = is_array($item) ? zsr_manager_positive_id($item['id'] ?? null) : 0;
        if (!$id || isset($seen[$id])) {
            return new WP_Error('zsr_bulk_id', __('批量文章编号无效或重复。', 'zib-sub-review'));
        }
        $seen[$id] = true;
    }

    $message = $payload['message'] ?? '';
    if (!is_string($message)) {
        return new WP_Error('zsr_bulk', __('审核意见格式不正确。', 'zib-sub-review'));
    }
    $results = array();
    foreach ($items as $item) {
        $id = (int) $item['id'];
        $item_patch = $patch;
        if ($method === 'save' && !empty($patch['taxonomies']) && zsr_get_managed_post($id, $user_id)) {
            foreach ($patch['taxonomies'] as $taxonomy => $terms) {
                $existing = wp_get_object_terms($id, $taxonomy, array('fields' => 'ids'));
                if (is_wp_error($existing)) {
                    $results[] = array('post_id' => $id, 'ok' => false, 'code' => 'zsr_bulk_terms', 'message' => __('读取原分类失败，未修改此文章。', 'zib-sub-review'));
                    continue 2;
                }
                $item_patch['taxonomies'][$taxonomy] = array_values(array_unique(array_merge($existing, $terms)));
            }
        }
        $arguments = array('message' => $message);
        if ($method === 'save') {
            $arguments['patch'] = $item_patch;
        }
        $result = zsr_manage_execute($id, $method, $arguments, $item['version'] ?? '', $user_id);
        $results[] = is_wp_error($result)
            ? array('post_id' => $id, 'ok' => false, 'code' => $result->get_error_code(), 'message' => $result->get_error_message())
            : array_merge($result, array('ok' => true));
    }
    return array('results' => $results);
}

function zsr_ajax_article_manager()
{
    zsr_manager_gate();
    $payload = zsr_manager_input();
    $operation = isset($_POST['operation']) && is_string($_POST['operation']) ? sanitize_key($_POST['operation']) : '';
    if ($operation === 'bulk') {
        $result = zsr_manage_bulk($payload, get_current_user_id());
        if (is_wp_error($result)) {
            zsr_manager_error($result);
        }
        wp_send_json_success($result);
    }
    $id = zsr_manager_positive_id($_POST['post_id'] ?? null);
    $post = $id ? zsr_get_managed_post($id) : false;
    if (!$post) {
        zsr_manager_error(new WP_Error('zsr_post', __('文章不存在或没有访问权限。', 'zib-sub-review'), array('status' => 403)));
    }
    if ($operation === 'read') {
        wp_send_json_success(zsr_manager_editor_response($post));
    }
    if ($operation === 'lookup') {
        wp_send_json_success(zsr_manager_lookup($payload));
    }
    if ($operation === 'term') {
        $result = zsr_manager_term($payload);
    } elseif ($operation === 'lock') {
        $result = zsr_manage_editor_lock($id);
    } elseif ($operation === 'autosave' || $operation === 'preview') {
        $result = zsr_editor_autosave($id, $payload['patch'] ?? array(), $payload['version'] ?? '');
        if (!is_wp_error($result) && $operation === 'preview') {
            $result['url'] = add_query_arg(array(
                'zsr_preview' => $id,
                'revision' => $result['revision_id'],
                '_wpnonce' => wp_create_nonce('zsr_preview_' . $id . '_' . $result['revision_id']),
            ), home_url('/'));
        }
    } elseif ($operation === 'revisions') {
        $result = array('revisions' => zsr_editor_revisions($id));
    } elseif ($operation === 'restore_revision') {
        $result = zsr_editor_restore($id, zsr_manager_positive_id($payload['revision_id'] ?? null), $payload['version'] ?? '');
    } else {
        $result = zsr_manage_execute($id, $operation, $payload, $payload['version'] ?? '');
    }
    if (is_wp_error($result)) {
        zsr_manager_error($result);
    }
    wp_send_json_success($result);
}

function zsr_manager_lookup($payload)
{
    $type = isset($payload['type']) && is_string($payload['type']) ? $payload['type'] : '';
    $search = isset($payload['search']) && is_string($payload['search']) ? sanitize_text_field($payload['search']) : '';
    if ($type === 'author') {
        $args = array('number' => 30, 'orderby' => 'display_name', 'fields' => array('ID', 'display_name'));
        if ($search !== '') {
            $args['search'] = '*' . $search . '*';
            $args['search_columns'] = array('user_login', 'display_name');
        }
        $items = get_users($args);
        return array('items' => array_map(function ($user) { return array('id' => (int) $user->ID, 'text' => $user->display_name . ' (#' . $user->ID . ')'); }, $items));
    }
    $taxonomy = get_taxonomy($type);
    if (!$taxonomy || !$taxonomy->show_ui || !in_array('post', $taxonomy->object_type, true)) {
        return array('items' => array());
    }
    $terms = get_terms(array('taxonomy' => $type, 'hide_empty' => false, 'number' => 50, 'search' => $search));
    return array('items' => is_wp_error($terms) ? array() : array_map(function ($term) { return array('id' => (int) $term->term_id, 'text' => $term->name); }, $terms));
}

function zsr_manager_term($payload)
{
    $name = isset($payload['name']) && is_string($payload['name']) ? sanitize_text_field($payload['name']) : '';
    $taxonomy = isset($payload['taxonomy']) && is_string($payload['taxonomy']) ? get_taxonomy($payload['taxonomy']) : false;
    if ($name === '' || !$taxonomy || !$taxonomy->show_ui || !in_array($taxonomy->name, array('category', 'post_tag', 'topics'), true)) {
        return new WP_Error('zsr_taxonomy', __('分类、标签或专题名称无效。', 'zib-sub-review'));
    }
    $id = zsr_manager_positive_id($payload['id'] ?? null);
    $parent = isset($payload['parent']) ? absint($payload['parent']) : 0;
    if ($parent && (!is_taxonomy_hierarchical($taxonomy->name) || !term_exists($parent, $taxonomy->name))) {
        return new WP_Error('zsr_term_parent', __('上级分类不存在。', 'zib-sub-review'));
    }
    $args = array('name' => $name);
    if (isset($payload['parent'])) {
        $args['parent'] = $parent;
    }
    if ($id && !term_exists($id, $taxonomy->name)) {
        return new WP_Error('zsr_term', __('分类条目不存在。', 'zib-sub-review'));
    }
    $result = $id ? wp_update_term($id, $taxonomy->name, $args) : wp_insert_term($name, $taxonomy->name, $args);
    if (is_wp_error($result)) {
        return $result;
    }
    zsr_log('info', 'article.term_saved', array('user_id' => get_current_user_id(), 'term_id' => $result['term_id'], 'taxonomy' => $taxonomy->name));
    return array('id' => (int) $result['term_id'], 'text' => $name, 'taxonomy' => $taxonomy->name);
}

function zsr_ajax_article_media()
{
    zsr_manager_gate();
    $id = zsr_manager_positive_id($_POST['post_id'] ?? null);
    if (!$id || !zsr_get_managed_post($id)) {
        zsr_manager_error(new WP_Error('zsr_post', __('没有该文章的媒体操作权限。', 'zib-sub-review'), array('status' => 403)));
    }
    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    $mode = isset($_POST['mode']) && is_string($_POST['mode']) ? $_POST['mode'] : 'query';
    if ($mode === 'upload') {
        $upload = media_handle_upload('async-upload', $id, array(), array('test_form' => false));
        if (is_wp_error($upload)) {
            zsr_manager_error($upload);
        }
        wp_send_json_success(wp_prepare_attachment_for_js($upload));
    }
    if ($mode !== 'query') {
        zsr_manager_error(new WP_Error('zsr_media_mode', __('不支持此媒体操作。', 'zib-sub-review')));
    }
    $query = isset($_POST['query']) && is_array($_POST['query']) ? wp_unslash($_POST['query']) : array();
    $args = array(
        'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 40,
        'paged' => isset($query['paged']) ? max(1, (int) $query['paged']) : 1,
        'orderby' => 'date', 'order' => 'DESC', 'suppress_filters' => false,
    );
    if (isset($query['s']) && is_string($query['s'])) {
        $args['s'] = sanitize_text_field($query['s']);
    }
    if (isset($query['type']) && is_string($query['type']) && in_array($query['type'], array('image', 'audio', 'video', 'application'), true)) {
        $args['post_mime_type'] = $query['type'];
    }
    $attachments = new WP_Query($args);
    wp_send_json_success(array_values(array_filter(array_map('wp_prepare_attachment_for_js', $attachments->posts))));
}

add_action('wp_ajax_zsr_article_manager', 'zsr_ajax_article_manager');
add_action('wp_ajax_zsr_article_media', 'zsr_ajax_article_media');

function zsr_ajax_legacy_manager()
{
    nocache_headers();
    zsr_verify_ajax_nonce('zsr_review');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !zsr_can_review()) {
        zsr_ajax_response(false, __('没有文章管理权限。', 'zib-sub-review'));
    }
    $id = zsr_manager_positive_id($_POST['post_id'] ?? null);
    $method = isset($_POST['method']) && is_string($_POST['method']) ? $_POST['method'] : '';
    if (!$id || !in_array($method, array('approve', 'reject', 'return'), true)) {
        zsr_ajax_response(false, __('审核请求参数无效', 'zib-sub-review'));
    }
    $version = isset($_POST['version']) && is_string($_POST['version']) ? $_POST['version'] : '';
    $result = zsr_manage_execute($id, $method, array('message' => $_POST['msg'] ?? ''), $version);
    if (is_wp_error($result)) {
        zsr_ajax_response(false, $result->get_error_message());
    }
    zsr_ajax_response(true, $result['message'], $result);
}

add_action('wp_ajax_zsr_review', 'zsr_ajax_legacy_manager');

function zsr_manager_sync_article($post, $patch)
{
    if (function_exists('zib_new_post_media_attach_action')) {
        zib_new_post_media_attach_action($post);
    }
}

add_action('zsr_managed_article_saved', 'zsr_manager_sync_article', 20, 2);
