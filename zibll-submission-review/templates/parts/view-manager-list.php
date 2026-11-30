<?php
if (!defined('ABSPATH')) { exit; }
$filters = array();
foreach (array('status', 's', 'author', 'category', 'topic', 'month', 'orderby', 'order') as $key) {
    if (isset($_GET['zsr_' . $key]) && is_string($_GET['zsr_' . $key])) {
        $filters[$key] = sanitize_text_field(wp_unslash($_GET['zsr_' . $key]));
    }
}
$filters['status'] = $filters['status'] ?? ($view === 'articles' ? 'all' : 'review');
$filters['order'] = $filters['order'] ?? ($filters['status'] === 'review' ? 'ASC' : 'DESC');
$paged = isset($_GET['zsr_page']) && is_scalar($_GET['zsr_page']) ? max(1, (int) $_GET['zsr_page']) : 1;
$query = zsr_get_review_queue(get_current_user_id(), $paged, 20, $filters);
$status_labels = array('all' => '全部文章', 'review' => '待处理', 'pending' => '待审核', 'publish' => '已发布', 'draft' => '草稿', 'future' => '定时发布', 'private' => '私密', 'trash' => '回收站');
$counts = wp_count_posts('post');
?>
<section class="article main-bg theme-box box-body radius8 main-shadow zsr-panel zsr-manager-list" data-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('zsr_article_manager')); ?>">
    <h2 class="title-theme"><?php echo esc_html($view === 'articles' ? __('全部文章', 'zib-sub-review') : __('审核台', 'zib-sub-review')); ?></h2>
    <nav class="zsr-status-tabs" aria-label="<?php esc_attr_e('文章状态', 'zib-sub-review'); ?>">
        <?php foreach ($status_labels as $status => $label) :
            $count = $status === 'review' ? (int) $counts->pending + (int) $counts->future : ($counts->$status ?? null);
        ?>
        <a class="but radius <?php echo $filters['status'] === $status ? 'jb-blue' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('view' => $view, 'zsr_status' => $status), zsr_page_url())); ?>"><?php echo esc_html(__($label, 'zib-sub-review') . ($count !== null ? ' (' . $count . ')' : '')); ?></a>
        <?php endforeach; ?>
    </nav>
    <form class="zsr-filters" method="get">
        <input type="hidden" name="view" value="<?php echo esc_attr($view); ?>">
        <input type="hidden" name="zsr_status" value="<?php echo esc_attr($filters['status']); ?>">
        <label><?php esc_html_e('搜索文章', 'zib-sub-review'); ?><input class="form-control" name="zsr_s" value="<?php echo esc_attr($filters['s'] ?? ''); ?>" placeholder="<?php esc_attr_e('标题、内容或 #文章ID', 'zib-sub-review'); ?>"></label>
        <label><?php esc_html_e('作者 ID', 'zib-sub-review'); ?><input class="form-control" name="zsr_author" type="number" min="1" value="<?php echo esc_attr($filters['author'] ?? ''); ?>"></label>
        <label><?php esc_html_e('分类', 'zib-sub-review'); ?><?php wp_dropdown_categories(array('name' => 'zsr_category', 'hide_empty' => false, 'show_option_all' => __('全部分类', 'zib-sub-review'), 'selected' => (int) ($filters['category'] ?? 0), 'class' => 'form-control')); ?></label>
        <?php if (taxonomy_exists('topics')) : ?><label><?php esc_html_e('专题', 'zib-sub-review'); ?><?php wp_dropdown_categories(array('taxonomy' => 'topics', 'name' => 'zsr_topic', 'hide_empty' => false, 'show_option_all' => __('全部专题', 'zib-sub-review'), 'selected' => (int) ($filters['topic'] ?? 0), 'class' => 'form-control')); ?></label><?php endif; ?>
        <label><?php esc_html_e('月份', 'zib-sub-review'); ?><input class="form-control" name="zsr_month" type="month" value="<?php echo esc_attr($filters['month'] ?? ''); ?>"></label>
        <label><?php esc_html_e('排序', 'zib-sub-review'); ?><select class="form-control" name="zsr_orderby"><?php foreach (array('modified' => '更新时间', 'date' => '发布时间', 'title' => '标题') as $key => $text) : ?><option value="<?php echo esc_attr($key); ?>" <?php selected($filters['orderby'] ?? 'modified', $key); ?>><?php echo esc_html(__($text, 'zib-sub-review')); ?></option><?php endforeach; ?></select></label>
        <label><?php esc_html_e('顺序', 'zib-sub-review'); ?><select class="form-control" name="zsr_order"><option value="DESC" <?php selected($filters['order'] ?? 'DESC', 'DESC'); ?>><?php esc_html_e('降序', 'zib-sub-review'); ?></option><option value="ASC" <?php selected($filters['order'] ?? 'DESC', 'ASC'); ?>><?php esc_html_e('升序', 'zib-sub-review'); ?></option></select></label>
        <button class="but jb-blue radius" type="submit"><?php esc_html_e('筛选', 'zib-sub-review'); ?></button>
    </form>
    <div class="zsr-bulk-tools">
        <label><input type="checkbox" class="zsr-select-page"> <?php esc_html_e('选择当前页', 'zib-sub-review'); ?></label>
        <select class="form-control zsr-bulk-method" aria-label="<?php esc_attr_e('批量操作', 'zib-sub-review'); ?>">
            <?php foreach (array('approve' => '通过审核', 'reject' => '驳回', 'return' => '退回', 'unpublish' => '下架为待审核', 'trash' => '移入回收站', 'restore' => '还原为草稿', 'save' => '编辑常用字段') as $method => $label) : ?><option value="<?php echo esc_attr($method); ?>"><?php echo esc_html(__($label, 'zib-sub-review')); ?></option><?php endforeach; ?>
        </select>
        <input class="form-control zsr-bulk-message" aria-label="<?php esc_attr_e('操作理由', 'zib-sub-review'); ?>" placeholder="<?php esc_attr_e('操作理由（驳回时必填）', 'zib-sub-review'); ?>">
        <button class="but c-red radius zsr-bulk-submit" type="button"><?php esc_html_e('应用到选中文章', 'zib-sub-review'); ?></button>
    </div>
    <fieldset class="zsr-bulk-fields" hidden>
        <legend><?php esc_html_e('批量修改字段，留空表示不修改', 'zib-sub-review'); ?></legend>
        <label><?php esc_html_e('作者 ID', 'zib-sub-review'); ?><input class="form-control" data-bulk-field="post_author" type="number" min="1"></label>
        <?php foreach (array('comment_status' => '评论', 'ping_status' => '引用', 'sticky' => '置顶') as $key => $label) : ?>
        <label><?php echo esc_html(__($label, 'zib-sub-review')); ?><select class="form-control" data-bulk-field="<?php echo esc_attr($key); ?>"><option value=""><?php esc_html_e('不修改', 'zib-sub-review'); ?></option><option value="<?php echo $key === 'sticky' ? '1' : 'open'; ?>"><?php esc_html_e('开启', 'zib-sub-review'); ?></option><option value="<?php echo $key === 'sticky' ? '0' : 'closed'; ?>"><?php esc_html_e('关闭', 'zib-sub-review'); ?></option></select></label>
        <?php endforeach; ?>
        <?php foreach (array('category' => '追加分类 ID', 'post_tag' => '追加标签 ID', 'topics' => '追加专题 ID') as $tax => $label) : if (!taxonomy_exists($tax)) { continue; } ?>
        <label><?php echo esc_html(__($label, 'zib-sub-review')); ?><input class="form-control" data-bulk-taxonomy="<?php echo esc_attr($tax); ?>" placeholder="<?php esc_attr_e('多个 ID 用逗号分隔', 'zib-sub-review'); ?>"></label>
        <?php endforeach; ?>
    </fieldset>
    <div class="zsr-manager-feedback" role="status" aria-live="polite"></div>
    <?php if (!$query || !$query->posts) : ?>
        <p class="muted-2-color"><?php esc_html_e('没有符合条件的文章。', 'zib-sub-review'); ?></p>
    <?php else : ?>
    <p class="muted-2-color"><?php echo esc_html(sprintf(__('共 %d 篇文章', 'zib-sub-review'), $query->found_posts)); ?></p>
    <div class="zsr-article-table">
        <?php foreach ($query->posts as $item) : $author = get_userdata($item->post_author); ?>
        <article class="zsr-article-row" data-post-id="<?php echo esc_attr((string) $item->ID); ?>">
            <label class="zsr-article-check"><input type="checkbox" class="zsr-select-post" value="<?php echo esc_attr((string) $item->ID); ?>" data-version="<?php echo esc_attr(zsr_manage_version($item)); ?>" aria-label="<?php echo esc_attr(sprintf(__('选择文章 %d', 'zib-sub-review'), $item->ID)); ?>"></label>
            <div class="zsr-article-copy">
                <a class="zsr-item-title" href="<?php echo esc_url(add_query_arg(array('view' => 'edit', 'post_id' => $item->ID), zsr_page_url())); ?>"><?php echo esc_html($item->post_title ?: __('无标题', 'zib-sub-review')); ?></a>
                <div class="muted-2-color">#<?php echo (int) $item->ID; ?> · <?php echo esc_html($author ? $author->display_name : ''); ?> · <?php echo esc_html($item->post_modified); ?></div>
                <div class="zsr-row-result" role="status"></div>
            </div>
            <span class="badge zsr-status"><?php echo esc_html(__($status_labels[$item->post_status] ?? $item->post_status, 'zib-sub-review')); ?></span>
            <a class="but c-blue radius" href="<?php echo esc_url(add_query_arg(array('view' => 'edit', 'post_id' => $item->ID), zsr_page_url())); ?>"><?php echo $item->post_status === 'trash' ? esc_html__('查看与还原', 'zib-sub-review') : esc_html__('管理文章', 'zib-sub-review'); ?></a>
        </article>
        <?php endforeach; ?>
    </div>
    <?php if ($query->max_num_pages > 1) : ?>
        <nav class="theme-pagination mt20" aria-label="<?php esc_attr_e('文章分页', 'zib-sub-review'); ?>"><?php
            $pagination_args = array('view' => $view, 'zsr_page' => '%#%');
            foreach ($filters as $key => $value) { $pagination_args['zsr_' . $key] = $value; }
            echo wp_kses_post(paginate_links(array('base' => str_replace('%25%23%25', '%#%', add_query_arg($pagination_args, zsr_page_url())), 'format' => '', 'current' => $paged, 'total' => (int) $query->max_num_pages, 'type' => 'list')));
        ?></nav>
    <?php endif; endif; ?>
</section>
