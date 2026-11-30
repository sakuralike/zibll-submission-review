<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Whether a user may review posts submitted by other users.
 *
 * @param int $user_id
 * @return bool
 */
function zsr_can_review_others($user_id = 0)
{
    return zsr_can_review($user_id);
}

/**
 * Whether a user can access the review area.
 *
 * @param int $user_id
 * @return bool
 */
function zsr_can_review($user_id = 0)
{
    $user_id = $user_id ?: (function_exists('get_current_user_id') ? get_current_user_id() : 0);
    if ($user_id < 1 || !zsr_get_option('zsr_enable', true) || !zsr_get_option('zsr_enable_review', true)) {
        return false;
    }
    return zsr_user_can($user_id, 'zsr_review');
}

/**
 * Build the pending review queue query.
 *
 * @param int $user_id
 * @param int $paged
 * @param int $per_page
 * @return array<string, mixed>|false
 */
function zsr_review_queue_query_args($user_id, $paged = 1, $per_page = 20, $filters = array())
{
    if (!zsr_can_review($user_id)) {
        return false;
    }
    $filters = is_array($filters) ? $filters : array();
    $statuses = array('draft', 'pending', 'future', 'publish', 'private', 'trash');
    $status = isset($filters['status']) && is_string($filters['status']) ? $filters['status'] : 'review';
    $selected_statuses = $status === 'all' ? array_diff($statuses, array('trash'))
        : (in_array($status, $statuses, true) ? array($status) : array('pending', 'future'));
    $args = array(
        'post_type'              => 'post',
        'post_status'            => array_values($selected_statuses),
        'posts_per_page'         => max(1, min(50, (int) $per_page)),
        'paged'                  => max(1, (int) $paged),
        'orderby'                => 'modified',
        'order'                  => $status === 'review' ? 'ASC' : 'DESC',
        'ignore_sticky_posts'    => true,
        'update_post_meta_cache' => true,
        'update_post_term_cache' => true,
    );
    $search = isset($filters['s']) ? $filters['s'] : (isset($filters['q']) ? $filters['q'] : '');
    if (is_string($search) && trim($search) !== '') {
        $search = trim(strip_tags($search));
        if (preg_match('/^#([1-9][0-9]*)$/D', $search, $match)) {
            $args['p'] = (int) $match[1];
        } else {
            $args['s'] = $search;
        }
    }
    foreach (array('author' => 'author', 'category' => 'cat') as $input => $query_key) {
        if (isset($filters[$input]) && is_scalar($filters[$input]) && ctype_digit((string) $filters[$input]) && (int) $filters[$input] > 0) {
            $args[$query_key] = (int) $filters[$input];
        }
    }
    if (!empty($filters['topic']) && is_scalar($filters['topic']) && ctype_digit((string) $filters['topic'])) {
        $args['tax_query'] = array(array('taxonomy' => 'topics', 'field' => 'term_id', 'terms' => array((int) $filters['topic'])));
    }
    if (isset($filters['month']) && is_string($filters['month']) && preg_match('/^([0-9]{4})-?(0[1-9]|1[0-2])$/D', $filters['month'], $match)) {
        $args['date_query'] = array(array('year' => (int) $match[1], 'month' => (int) $match[2]));
    }
    if (isset($filters['orderby']) && in_array($filters['orderby'], array('date', 'modified', 'title'), true)) {
        $args['orderby'] = $filters['orderby'];
    }
    if (isset($filters['order']) && is_string($filters['order']) && in_array(strtoupper($filters['order']), array('ASC', 'DESC'), true)) {
        $args['order'] = strtoupper($filters['order']);
    }
    return $args;
}

/**
 * Return a pending review queue.
 *
 * @param int $user_id
 * @param int $paged
 * @param int $per_page
 * @return WP_Query|false
 */
function zsr_get_review_queue($user_id, $paged = 1, $per_page = 20, $filters = array())
{
    $args = zsr_review_queue_query_args($user_id, $paged, $per_page, $filters);
    if ($args === false || !class_exists('WP_Query')) {
        return false;
    }
    return new WP_Query($args);
}

/**
 * Load a post that the current reviewer may inspect.
 *
 * @param int $post_id
 * @param int $user_id
 * @param bool $pending_only
 * @return WP_Post|false
 */
function zsr_get_review_post($post_id, $user_id = 0, $pending_only = true)
{
    $user_id = $user_id ?: (function_exists('get_current_user_id') ? get_current_user_id() : 0);
    if (!zsr_can_review($user_id) || !function_exists('get_post')) {
        return false;
    }
    $post = get_post((int) $post_id);
    if (!$post || $post->post_type !== 'post') {
        return false;
    }
    if ($pending_only && !in_array($post->post_status, array('pending', 'future'), true)) {
        return false;
    }
    if (!in_array($post->post_status, array('draft', 'pending', 'future', 'publish', 'private', 'trash'), true)) {
        return false;
    }
    return $post;
}
