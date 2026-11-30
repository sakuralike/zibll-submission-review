<?php

if (!defined('ABSPATH')) {
    exit;
}

function zsr_preview_request()
{
    if (!isset($_GET['zsr_preview'])) {
        return;
    }
    nocache_headers();
    if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE', true); }
    $id = zsr_manager_positive_id($_GET['zsr_preview']);
    $revision_id = zsr_manager_positive_id($_GET['revision'] ?? null);
    $post = $id ? zsr_get_managed_post($id) : false;
    $revision = $revision_id ? wp_get_post_revision($revision_id) : false;
    $nonce = isset($_GET['_wpnonce']) && is_string($_GET['_wpnonce']) ? $_GET['_wpnonce'] : '';
    $snapshot = $revision ? get_metadata('post', $revision_id, '_zsr_editor_snapshot', true) : false;
    if (!$post || !$revision || (int) $revision->post_parent !== $id || !is_array($snapshot)
        || (int) ($snapshot['user_id'] ?? 0) !== get_current_user_id()
        || !wp_verify_nonce($nonce, 'zsr_preview_' . $id . '_' . $revision_id)) {
        wp_die(esc_html__('预览不存在、已过期或没有访问权限。', 'zib-sub-review'), '', array('response' => 403));
    }
    $values = isset($snapshot['values']) && is_array($snapshot['values']) ? $snapshot['values'] : array();
    $preview_post = clone $post;
    foreach ((array) ($values['core'] ?? array()) as $key => $value) {
        if (in_array($key, array('post_title', 'post_content', 'post_excerpt', 'post_name', 'post_author', 'post_date', 'comment_status', 'ping_status'), true) && is_scalar($value)) {
            $preview_post->$key = $value;
        }
    }
    $GLOBALS['zsr_preview_context'] = array('id' => $id, 'values' => $values);
    add_filter('get_post_metadata', 'zsr_preview_metadata', 99, 4);
    add_filter('add_post_metadata', 'zsr_preview_prevent_metadata_write', PHP_INT_MAX, 3);
    add_filter('update_post_metadata', 'zsr_preview_prevent_metadata_write', PHP_INT_MAX, 3);
    add_filter('delete_post_metadata', 'zsr_preview_prevent_metadata_write', PHP_INT_MAX, 3);
    add_filter('get_the_terms', 'zsr_preview_terms', 99, 3);
    add_filter('get_object_terms', 'zsr_preview_object_terms', 99, 4);
    add_filter('pre_wp_mail', '__return_false', PHP_INT_MAX);
    add_filter('comments_open', '__return_false', PHP_INT_MAX);
    add_filter('pings_open', '__return_false', PHP_INT_MAX);
    $cache_key = 'post_meta_' . $id;
    wp_cache_add_non_persistent_groups(array('zib_option_meta_data'));
    $aggregate = get_post_meta($id, 'zib_other_data', true);
    wp_cache_set($cache_key, $aggregate, 'zib_option_meta_data');
    remove_action('wp_footer', 'zib_win_var');
    add_action('wp_footer', function () {
        ob_start();
        if (function_exists('zib_win_var')) { zib_win_var(); }
        $html = ob_get_clean();
        echo preg_replace("/views:\s*'[^']*'/", "views: ''", $html);
    }, 10);
    global $wp_query;
    $wp_query->posts = array($preview_post);
    $wp_query->post = $preview_post;
    $wp_query->post_count = 1;
    $wp_query->queried_object = $preview_post;
    $wp_query->queried_object_id = $id;
    $wp_query->is_404 = false;
    $wp_query->is_home = false;
    $wp_query->is_page = false;
    $wp_query->is_single = true;
    $wp_query->is_singular = true;
    $wp_query->is_preview = true;
    $wp_query->query_vars['p'] = $id;
    $GLOBALS['post'] = $preview_post;
    setup_postdata($preview_post);
    status_header(200);
    add_action('wp_head', function () { echo '<meta name="robots" content="noindex,nofollow">'; });
    add_action('wp_footer', function () { echo '<div style="position:fixed;left:16px;bottom:16px;z-index:9999;background:#fff;color:#333;padding:12px;border:1px solid #ccc;border-radius:8px">' . esc_html__('编辑预览：尚未更新线上文章', 'zib-sub-review') . '</div>'; }, 1);
    $template = get_single_template();
    if ($template) {
        include $template;
    } else {
        get_header();
        echo '<main class="container"><article class="zib-widget box-body"><h1>' . esc_html($preview_post->post_title) . '</h1>';
        echo wp_kses_post($preview_post->post_content);
        echo '</article></main>';
        get_footer();
    }
    exit;
}

function zsr_preview_metadata($value, $post_id, $key, $single)
{
    $context = $GLOBALS['zsr_preview_context'] ?? array();
    if ((int) $post_id !== (int) ($context['id'] ?? 0)) {
        return $value;
    }
    $values = $context['values'];
    if ($key === 'zib_other_data') {
        remove_filter('get_post_metadata', 'zsr_preview_metadata', 99);
        try { $existing = get_post_meta($post_id, $key, true); } finally { add_filter('get_post_metadata', 'zsr_preview_metadata', 99, 4); }
        $data = array_replace(is_array($existing) ? $existing : array(), (array) ($values['theme'] ?? array()));
    } elseif ($key === 'posts_zibpay' && isset($values['pay'])) {
        remove_filter('get_post_metadata', 'zsr_preview_metadata', 99);
        try { $existing = get_post_meta($post_id, $key, true); } finally { add_filter('get_post_metadata', 'zsr_preview_metadata', 99, 4); }
        $data = array_replace(is_array($existing) ? $existing : array(), $values['pay']);
    } elseif ($key === '_thumbnail_id' && array_key_exists('_thumbnail_id', $values['core'] ?? array())) {
        $data = $values['core']['_thumbnail_id'];
    } elseif (array_key_exists($key, $values['theme'] ?? array())) {
        $data = $values['theme'][$key];
    } elseif ($key === '_zibll_ffqttg_download_resources' && isset($values['ffqttg']['resources'])) {
        $data = $values['ffqttg']['resources'];
    } elseif ($key === '_wr_waifu_id' && isset($values['waifu']['_wr_waifu_id'])) {
        $data = $values['waifu']['_wr_waifu_id'];
    } elseif (array_key_exists($key, $values['giraffe'] ?? array())) {
        $data = $values['giraffe'][$key];
    } else {
        return $value;
    }
    return array($data);
}

function zsr_preview_prevent_metadata_write($check, $post_id, $key)
{
    return (int) $post_id === (int) ($GLOBALS['zsr_preview_context']['id'] ?? 0) ? false : $check;
}

function zsr_preview_terms($terms, $post_id, $taxonomy)
{
    $context = $GLOBALS['zsr_preview_context'] ?? array();
    if ((int) $post_id !== (int) ($context['id'] ?? 0)) {
        return $terms;
    }
    if ($taxonomy === 'post_format' && array_key_exists('post_format', $context['values']['core'] ?? array())) {
        $format = $context['values']['core']['post_format'];
        $term = $format && $format !== 'standard' ? get_term_by('slug', 'post-format-' . $format, 'post_format') : false;
        return $term ? array($term) : array();
    }
    if (!array_key_exists($taxonomy, $context['values']['taxonomies'] ?? array())) { return $terms; }
    $result = array();
    foreach ($context['values']['taxonomies'][$taxonomy] as $id) {
        $term = get_term((int) $id, $taxonomy);
        if ($term && !is_wp_error($term)) { $result[] = $term; }
    }
    return $result;
}

function zsr_preview_object_terms($terms, $object_ids, $taxonomies, $args)
{
    $context = $GLOBALS['zsr_preview_context'] ?? array();
    if (count($object_ids) !== 1 || (int) reset($object_ids) !== (int) ($context['id'] ?? 0) || count($taxonomies) !== 1) {
        return $terms;
    }
    $taxonomy = reset($taxonomies);
    if ($taxonomy !== 'post_format' && !array_key_exists($taxonomy, $context['values']['taxonomies'] ?? array())) { return $terms; }
    $objects = zsr_preview_terms(array(), (int) reset($object_ids), $taxonomy);
    $fields = $args['fields'] ?? 'all';
    $result = array();
    foreach ($objects as $term) {
        if ($fields === 'ids') { $result[] = (int) $term->term_id; }
        elseif ($fields === 'names') { $result[] = $term->name; }
        elseif ($fields === 'slugs') { $result[] = $term->slug; }
        elseif ($fields === 'tt_ids') { $result[] = (int) $term->term_taxonomy_id; }
        elseif ($fields === 'id=>parent') { $result[$term->term_id] = (int) $term->parent; }
        else {
            $term = clone $term;
            if ($fields === 'all_with_object_id') { $term->object_id = (int) reset($object_ids); }
            $result[] = $term;
        }
    }
    return $result;
}

add_action('template_redirect', 'zsr_preview_request', 0);
