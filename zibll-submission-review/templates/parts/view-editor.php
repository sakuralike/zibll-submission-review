<?php
if (!defined('ABSPATH')) { exit; }
$id = isset($_GET['post_id']) && is_scalar($_GET['post_id']) ? absint($_GET['post_id']) : 0;
$editing_post = zsr_get_managed_post($id);
?>
<section class="article main-bg theme-box box-body radius8 main-shadow zsr-panel">
    <?php if (!$editing_post) : ?>
        <p><?php esc_html_e('文章不存在或没有访问权限。', 'zib-sub-review'); ?></p>
    <?php else : ?>
    <div id="zsr-editor" data-post-id="<?php echo (int) $id; ?>" data-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('zsr_article_manager')); ?>">
        <div class="zsr-editor-toolbar">
            <h2 class="title-theme"><?php echo esc_html(sprintf(__('编辑文章 #%d', 'zib-sub-review'), $id)); ?></h2>
            <a class="but radius" href="<?php echo esc_url(add_query_arg(array('view' => 'articles'), zsr_page_url())); ?>"><?php esc_html_e('返回文章列表', 'zib-sub-review'); ?></a>
            <span id="zsr-editor-state" class="badge"></span>
        </div>
        <div id="zsr-editor-feedback" role="status" aria-live="polite"><?php esc_html_e('正在读取文章…', 'zib-sub-review'); ?></div>
        <form id="zsr-editor-form">
            <div id="zsr-editor-fields"></div>
            <details class="zsr-detail-group" open>
                <summary><?php esc_html_e('正文', 'zib-sub-review'); ?></summary>
                <div class="zsr-detail-group-body">
                    <div class="zsr-editor-media-actions">
                        <button class="but c-blue radius" type="button" id="zsr-insert-media"><?php esc_html_e('从媒体库插入', 'zib-sub-review'); ?></button>
                        <label class="but c-blue radius"><?php esc_html_e('上传图片或附件', 'zib-sub-review'); ?><input type="file" id="zsr-upload-media"></label>
                    </div>
                    <?php wp_editor('', 'zsr_article_content', array('textarea_name' => 'zsr_article_content', 'textarea_rows' => 20, 'media_buttons' => false, 'quicktags' => true, 'default_editor' => 'html', 'wpautop' => !has_blocks($editing_post->post_content), 'tinymce' => array('protect' => '[/<!--[\s\S]*?-->/g]'))); ?>
                </div>
            </details>
            <div class="zsr-editor-actions">
                <button type="submit" class="but jb-blue radius" id="zsr-save-article" disabled><?php esc_html_e('保存修改', 'zib-sub-review'); ?></button>
                <button type="button" class="but c-blue radius" id="zsr-preview-article" disabled><?php esc_html_e('预览未保存内容', 'zib-sub-review'); ?></button>
                <span id="zsr-autosave-state" class="muted-2-color" role="status"></span>
            </div>
        </form>
        <details class="zsr-detail-group" open>
            <summary><?php esc_html_e('发布与状态管理', 'zib-sub-review'); ?></summary>
            <div class="zsr-detail-group-body">
                <label for="zsr-action-message"><?php esc_html_e('审核或操作理由', 'zib-sub-review'); ?></label>
                <textarea id="zsr-action-message" class="form-control" rows="2" maxlength="<?php echo (int) zsr_get_option('zsr_reason_maxlength', 200); ?>"></textarea>
                <label for="zsr-schedule-date"><?php esc_html_e('定时发布时间（站点时区）', 'zib-sub-review'); ?></label>
                <input type="datetime-local" class="form-control" id="zsr-schedule-date">
                <div id="zsr-status-actions" class="zsr-editor-actions"></div>
            </div>
        </details>
        <details class="zsr-detail-group">
            <summary><?php esc_html_e('历史版本与自动保存', 'zib-sub-review'); ?></summary>
            <div class="zsr-detail-group-body">
                <p class="muted-2-color"><?php esc_html_e('恢复内容与文章设置，保持当前发布状态。', 'zib-sub-review'); ?></p>
                <div id="zsr-revision-list"></div>
            </div>
        </details>
        <details class="zsr-detail-group">
            <summary><?php esc_html_e('操作记录', 'zib-sub-review'); ?></summary>
            <div class="zsr-detail-group-body">
                <?php foreach (array_reverse(zsr_get_review_history($id)) as $event) : ?>
                <p><?php echo esc_html(($event['time'] ?? '') . ' · ' . ($event['reviewer_name'] ?? '') . ' · ' . ($event['method'] ?? '') . ' · ' . ($event['from_status'] ?? '') . ' → ' . ($event['to_status'] ?? '') . ' ' . ($event['msg'] ?? '')); ?></p>
                <?php endforeach; ?>
            </div>
        </details>
        <dialog id="zsr-media-dialog" class="zsr-media-dialog">
            <h3><?php esc_html_e('选择媒体', 'zib-sub-review'); ?></h3>
            <form method="dialog"><button class="but radius" type="submit"><?php esc_html_e('关闭', 'zib-sub-review'); ?></button></form>
            <label><?php esc_html_e('搜索媒体', 'zib-sub-review'); ?><input class="form-control" id="zsr-media-search"></label>
            <button class="but c-blue radius" type="button" id="zsr-media-search-button"><?php esc_html_e('搜索', 'zib-sub-review'); ?></button>
            <p id="zsr-media-feedback" role="status"></p>
            <div id="zsr-media-grid"></div>
            <button class="but radius" type="button" id="zsr-media-next"><?php esc_html_e('加载更多', 'zib-sub-review'); ?></button>
        </dialog>
    </div>
    <?php endif; ?>
</section>
