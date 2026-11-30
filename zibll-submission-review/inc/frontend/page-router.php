<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Views that can be selected through the page query string.
 *
 * @return array<int, string>
 */
function zsr_allowed_views()
{
    return array('detail', 'review', 'articles', 'edit', 'history');
}

/**
 * Normalize an incoming view to the allow-list.
 *
 * @param mixed $value
 * @return string
 */
function zsr_normalize_view($value)
{
    if (!is_string($value)) {
        return 'review';
    }
    $value = function_exists('sanitize_key') ? sanitize_key($value) : strtolower((string) $value);
    return in_array($value, zsr_allowed_views(), true) ? $value : 'review';
}

/**
 * Return the plugin page ID.
 *
 * @return int
 */
function zsr_page_id()
{
    return max(0, (int) zsr_get_option('zsr_page_id', 0));
}

/**
 * Store the page ID without replacing unrelated settings.
 *
 * @param int $page_id
 * @return void
 */
function zsr_set_page_id($page_id)
{
    if (!function_exists('update_option')) {
        return;
    }

    $options = zsr_get_options();
    $options['zsr_page_id'] = max(0, (int) $page_id);
    update_option(ZSR_OPTION, zsr_normalize_options($options));
    update_option('zsr_page_id', max(0, (int) $page_id));
}

/**
 * Find or create the page owned by this plugin.
 *
 * @return int
 */
function zsr_ensure_frontend_page()
{
    if (!function_exists('get_option') || !function_exists('wp_insert_post')) {
        if (function_exists('zsr_log')) {
            zsr_log('warning', 'page.ensure_unavailable');
        }
        return 0;
    }
    if (!zsr_get_option('zsr_enable', true)) {
        if (function_exists('zsr_log')) {
            zsr_log('debug', 'page.ensure_disabled');
        }
        return 0;
    }

    $configured_id = zsr_page_id();
    if ($configured_id && function_exists('get_post')) {
        $configured_page = get_post($configured_id);
        $owned = function_exists('get_post_meta') && get_post_meta($configured_id, '_zsr_created_page', true) === '1';
        if ($configured_page && $owned) {
            if (function_exists('zsr_log')) {
                zsr_log('debug', 'page.existing', array('page_id' => $configured_id));
            }
            return $configured_id;
        }
        zsr_set_page_id(0);
    }

    if (function_exists('get_posts')) {
        $owned = get_posts(array(
            'post_type'      => 'page',
            'post_status'    => 'any',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'meta_key'       => '_zsr_created_page',
            'meta_value'     => '1',
        ));
        if (!empty($owned[0])) {
            zsr_set_page_id((int) $owned[0]);
            if (function_exists('zsr_log')) {
                zsr_log('info', 'page.reused', array('page_id' => (int) $owned[0]));
            }
            return (int) $owned[0];
        }
    }

    $slug = (string) zsr_get_option('zsr_page_slug', 'submissions');
    $title = (string) zsr_get_option('zsr_menu_label', '我的投稿');
    $page_author = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
    if ($page_author < 1) {
        $page_author = 1;
    }
    $page_id = wp_insert_post(array(
        'post_title'  => $title !== '' ? $title : __('我的投稿', 'zib-sub-review'),
        'post_name'   => $slug !== '' ? $slug : 'submissions',
        'post_status' => 'publish',
        'post_type'   => 'page',
        'post_author' => $page_author,
    ), true);
    if (is_wp_error($page_id) || !$page_id) {
        if (function_exists('zsr_log')) {
            zsr_log('error', 'page.create_failed', array(
                'error' => is_wp_error($page_id) && method_exists($page_id, 'get_error_code') ? $page_id->get_error_code() : 'empty_id',
            ));
        }
        return 0;
    }

    if (function_exists('update_post_meta')) {
        update_post_meta($page_id, '_zsr_created_page', '1');
        update_post_meta($page_id, '_zsr_page_version', ZSR_VERSION);
    }
    zsr_set_page_id((int) $page_id);
    if (function_exists('zsr_log')) {
        zsr_log('info', 'page.created', array('page_id' => (int) $page_id));
    }
    return (int) $page_id;
}

/**
 * Whether the current request targets the plugin-owned page.
 *
 * @return bool
 */
function zsr_is_our_page()
{
    $page_id = zsr_page_id();
    if (!$page_id) {
        return false;
    }
    if (function_exists('is_page')) {
        return is_page($page_id);
    }
    return function_exists('get_queried_object_id') && (int) get_queried_object_id() === $page_id;
}

/**
 * Return the plugin page URL when WordPress can resolve it.
 *
 * @return string
 */
function zsr_page_url()
{
    $page_id = zsr_page_id();
    return $page_id && function_exists('get_permalink') ? (string) get_permalink($page_id) : '';
}

/**
 * Load the plugin-owned template instead of relying on the theme template path.
 *
 * @param string $template
 * @return string
 */
function zsr_template_include($template)
{
    if (!zsr_get_option('zsr_enable', true) || !zsr_is_our_page()) {
        return $template;
    }

    $plugin_template = ZSR_DIR . 'templates/zsr-submissions.php';
    return is_readable($plugin_template) ? $plugin_template : $template;
}

/**
 * Apply page-only request behavior.
 *
 * @return void
 */
function zsr_frontend_page_setup()
{
    if (!zsr_is_our_page()) {
        return;
    }

    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    if (function_exists('nocache_headers')) {
        nocache_headers();
    }

    if (function_exists('add_filter')) {
        add_filter('wp_robots', 'zsr_noindex_robots');
    }
}

function zsr_manager_i18n_strings()
{
    return array(
        '；' => __('；', 'zib-sub-review'),
        '%s 未保存内容仍保留在当前页面。' => __('%s 未保存内容仍保留在当前页面。', 'zib-sub-review'),
        '%s通知未发送，操作已保存，请勿重复提交' => __('%s通知未发送，操作已保存，请勿重复提交', 'zib-sub-review'),
        '保存修改' => __('保存修改', 'zib-sub-review'),
        '驳回' => __('驳回', 'zib-sub-review'),
        '操作未完成，请检查连接后重试。' => __('操作未完成，请检查连接后重试。', 'zib-sub-review'),
        '操作已完成。' => __('操作已完成。', 'zib-sub-review'),
        '草稿' => __('草稿', 'zib-sub-review'),
        '打开方式' => __('打开方式', 'zib-sub-review'),
        '打开预览' => __('打开预览', 'zib-sub-review'),
        '待审核' => __('待审核', 'zib-sub-review'),
        '当前窗口' => __('当前窗口', 'zib-sub-review'),
        '定时发布' => __('定时发布', 'zib-sub-review'),
        '读取媒体中…' => __('读取媒体中…', 'zib-sub-review'),
        '分类条目已保存。' => __('分类条目已保存。', 'zib-sub-review'),
        '否' => __('否', 'zib-sub-review'),
        '附件' => __('附件', 'zib-sub-review'),
        '附件已上传，保存文章后生效。' => __('附件已上传，保存文章后生效。', 'zib-sub-review'),
        '还原为草稿' => __('还原为草稿', 'zib-sub-review'),
        '恢复此版本' => __('恢复此版本', 'zib-sub-review'),
        '恢复此版本的内容和设置？当前发布状态保持不变。' => __('恢复此版本的内容和设置？当前发布状态保持不变。', 'zib-sub-review'),
        '回收站' => __('回收站', 'zib-sub-review'),
        '立即发布' => __('立即发布', 'zib-sub-review'),
        '链接地址' => __('链接地址', 'zib-sub-review'),
        '链接文字' => __('链接文字', 'zib-sub-review'),
        '没有更多媒体。' => __('没有更多媒体。', 'zib-sub-review'),
        '没有需要保存的修改。' => __('没有需要保存的修改。', 'zib-sub-review'),
        '请输入%s名称' => __('请输入%s名称', 'zib-sub-review'),
        '请先保存或撤销编辑内容，再执行状态操作。' => __('请先保存或撤销编辑内容，再执行状态操作。', 'zib-sub-review'),
        '请先勾选文章。' => __('请先勾选文章。', 'zib-sub-review'),
        '请先选择一个条目。' => __('请先选择一个条目。', 'zib-sub-review'),
        '请选择' => __('请选择', 'zib-sub-review'),
        '请选择要修改的字段。' => __('请选择要修改的字段。', 'zib-sub-review'),
        '确定对 %1$d 篇文章执行“%2$s”？' => __('确定对 %1$d 篇文章执行“%2$s”？', 'zib-sub-review'),
        '确定执行“%s”？' => __('确定执行“%s”？', 'zib-sub-review'),
        '删除此项' => __('删除此项', 'zib-sub-review'),
        '上移' => __('上移', 'zib-sub-review'),
        '设为私密' => __('设为私密', 'zib-sub-review'),
        '是' => __('是', 'zib-sub-review'),
        '输入名称搜索' => __('输入名称搜索', 'zib-sub-review'),
        '私密' => __('私密', 'zib-sub-review'),
        '搜索' => __('搜索', 'zib-sub-review'),
        '搜索%s' => __('搜索%s', 'zib-sub-review'),
        '添加%s' => __('添加%s', 'zib-sub-review'),
        '通过审核' => __('通过审核', 'zib-sub-review'),
        '退回' => __('退回', 'zib-sub-review'),
        '未设置' => __('未设置', 'zib-sub-review'),
        '未完成' => __('未完成', 'zib-sub-review'),
        '文章已读取。' => __('文章已读取。', 'zib-sub-review'),
        '下架为待审核' => __('下架为待审核', 'zib-sub-review'),
        '新窗口' => __('新窗口', 'zib-sub-review'),
        '新增' => __('新增', 'zib-sub-review'),
        '选择媒体' => __('选择媒体', 'zib-sub-review'),
        '移入回收站' => __('移入回收站', 'zib-sub-review'),
        '已发布' => __('已发布', 'zib-sub-review'),
        '已完成 %1$d 篇，未完成 %2$d 篇。刷新列表可查看最新计数。' => __('已完成 %1$d 篇，未完成 %2$d 篇。刷新列表可查看最新计数。', 'zib-sub-review'),
        '已找到 %d 个匹配项，请在下拉列表中选择。' => __('已找到 %d 个匹配项，请在下拉列表中选择。', 'zib-sub-review'),
        '已自动保存编辑快照 %s，尚未更新文章' => __('已自动保存编辑快照 %s，尚未更新文章', 'zib-sub-review'),
        '邮件' => __('邮件', 'zib-sub-review'),
        '有未保存的修改' => __('有未保存的修改', 'zib-sub-review'),
        '站内信' => __('站内信', 'zib-sub-review'),
        '正在保存…' => __('正在保存…', 'zib-sub-review'),
        '正在上传附件…' => __('正在上传附件…', 'zib-sub-review'),
        '正在逐篇处理…' => __('正在逐篇处理…', 'zib-sub-review'),
        '重命名选中项' => __('重命名选中项', 'zib-sub-review'),
        '转为草稿' => __('转为草稿', 'zib-sub-review'),
        '自动保存' => __('自动保存', 'zib-sub-review'),
    );
}

function zsr_enqueue_frontend_assets()
{
    if (!zsr_get_option('zsr_enable', true) || !zsr_is_our_page() || !function_exists('wp_enqueue_script') || !function_exists('wp_enqueue_style')) {
        return;
    }

    $style_path = ZSR_DIR . 'assets/css/zsr-frontend.css';
    $style_version = is_readable($style_path) ? (string) filemtime($style_path) : ZSR_VERSION;
    wp_enqueue_style(
        'zsr-frontend-style',
        ZSR_URL . 'assets/css/zsr-frontend.css',
        array(),
        $style_version
    );

    wp_enqueue_script(
        'zsr-frontend',
        ZSR_URL . 'assets/js/zsr-frontend.js',
        array('jquery'),
        (string) filemtime(ZSR_DIR . 'assets/js/zsr-frontend.js'),
        true
    );
    if (function_exists('zsr_can_review') && zsr_can_review()) {
        wp_enqueue_script('zsr-manager', ZSR_URL . 'assets/js/zsr-manager.js', array('jquery'), (string) filemtime(ZSR_DIR . 'assets/js/zsr-manager.js'), true);
        if (function_exists('wp_localize_script')) {
            wp_localize_script('zsr-manager', 'zsrManagerI18n', zsr_manager_i18n_strings());
        }
        wp_enqueue_style('zsr-manager', ZSR_URL . 'assets/css/zsr-manager.css', array('zsr-frontend-style'), (string) filemtime(ZSR_DIR . 'assets/css/zsr-manager.css'));
        if (isset($_GET['view']) && in_array($_GET['view'], array('edit', 'detail'), true) && function_exists('wp_enqueue_editor')) {
            wp_enqueue_editor();
            add_filter('tinymce_hide', '__return_true');
            add_filter('tinymce_upload_file', '__return_true');
        }
    }
}

/**
 * Keep the private workflow page out of search indexes.
 *
 * @param array $robots
 * @return array
 */
function zsr_noindex_robots($robots)
{
    $robots['noindex'] = true;
    $robots['nofollow'] = true;
    return $robots;
}
