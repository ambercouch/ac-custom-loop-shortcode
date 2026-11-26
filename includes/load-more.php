<?php
/** Opt-in ordinary PHP loops. Definitions and permission callbacks come only from site code. */
defined('ABSPATH') || exit;

function acclsc_load_more_definition($key) {
    $definitions = apply_filters('acclsc_load_more_loops', array());
    $definition = isset($definitions[$key]) ? $definitions[$key] : null;
    if (!is_array($definition) || empty($definition['permission_callback']) || !is_callable($definition['permission_callback'])) {
        return new WP_Error('acclsc_unknown_loop', 'List unavailable.', array('status'=>404));
    }
    $allowed = call_user_func($definition['permission_callback']);
    if (is_wp_error($allowed)) { return $allowed; }
    if ($allowed !== true) {
        return new WP_Error('acclsc_forbidden', 'List unavailable.', array('status'=>403));
    }
    return $definition;
}

function acclsc_load_more_batch($key, $page) {
    $definition = acclsc_load_more_definition($key);
    if (is_wp_error($definition)) { return $definition; }
    if (!is_int($page) || $page < 1 || $page > 100000) {
        return new WP_Error('acclsc_invalid_page', 'Invalid page.', array('status'=>400));
    }
    $a = wp_parse_args($definition['attributes'] ?? array(), array('type'=>'post', 'show'=>8, 'orderby'=>'', 'order'=>'DESC',
        'ignore_sticky_posts'=>1, 'tax'=>'', 'term'=>'', 'exclude'=>'', 'tax2'=>'', 'term2'=>'', 'exclude2'=>'',
        'ids'=>'', 'template'=>'loop-template', 'template_path'=>get_stylesheet_directory() . '/'));
    if (!acclsc_valid_post_type($a['type']) || in_array($a['type'], array('any','tax_term'), true)) {
        return new WP_Error('acclsc_invalid_loop', 'Invalid list definition.', array('status'=>500));
    }
    $ids = $a['ids'] === '' ? '' : array_map('absint', explode(',', $a['ids']));
    $orderby = $a['orderby'] ?: acclsc_get_orderby($ids, $a['type']);
    $args = acclsc_build_query_args($a['type'], max(1, min(100, (int) $a['show'])), $orderby, $a['order'],
        $a['ignore_sticky_posts'], $a['tax'], $a['term'], $a['exclude'], $ids, false, $a['tax2'], $a['term2'], $a['exclude2']);
    // Stable ties prevent items moving between pages when primary sort values are equal.
    if (in_array($orderby, array('menu_order','date','title'), true)) {
        $args['orderby'] = array($orderby=>$a['order'], 'ID'=>'ASC');
    }
    $args['post_status'] = 'publish';
    $args['paged'] = $page;
    $template = acclsc_get_template(false, $a['template_path'], $a['type'], $a['template']);
    if (is_array($template)) { $template = $template['template']; }
    $names = array('post','wp_query','wp_the_query','id','authordata','currentday','currentmonth','page','pages','multipage','more','numpages');
    $saved = array(); foreach ($names as $name) { if (array_key_exists($name, $GLOBALS)) { $saved[$name] = $GLOBALS[$name]; } }
    try {
        $query = new WP_Query($args);
        $html = acclsc_render_php_template($query, $template);
        return array('html'=>$html, 'ids'=>array_map('intval', wp_list_pluck($query->posts, 'ID')), 'page'=>$page,
            'has_more'=>$page < (int) $query->max_num_pages, 'total'=>(int) $query->found_posts);
    } finally {
        foreach ($names as $name) { if (array_key_exists($name, $saved)) { $GLOBALS[$name] = $saved[$name]; } else { unset($GLOBALS[$name]); } }
    }
}

function acclsc_load_more_render($key) {
    $batch = acclsc_load_more_batch($key, 1);
    if (is_wp_error($batch)) { return ''; }
    $definition = acclsc_load_more_definition($key);
    if (is_wp_error($definition)) { return ''; }
    wp_enqueue_script('acclsc-load-more', plugins_url('assets/js/load-more.js', dirname(__DIR__) . '/ac-wp-custom-loop-sc.php'), array(),
        (string) filemtime(dirname(__DIR__) . '/assets/js/load-more.js'), true);
    $id = wp_unique_id('acclsc-items-');
    return '<div class="acclsc-load-more ' . esc_attr($definition['class'] ?? '') . '" data-loop="' . esc_attr($key)
        . '" data-endpoint="' . esc_url(rest_url('ac-custom-loop/v1/batch')) . '" data-nonce="' . esc_attr(wp_create_nonce('wp_rest'))
        . '" data-ids="' . esc_attr(wp_json_encode($batch['ids'])) . '"><div id="' . esc_attr($id)
        . '" class="acclsc-load-more__items">' . $batch['html'] . '</div><div class="acclsc-load-more__controls"><button type="button" class="acclsc-load-more__button" aria-controls="'
        . esc_attr($id) . '"' . ($batch['has_more'] ? '' : ' hidden') . '>Load more</button>'
        . '<p class="acclsc-load-more__status" role="status" aria-live="polite" aria-atomic="true"></p></div>'
        . ($batch['has_more'] ? '<noscript>Enable JavaScript to load more items.</noscript>' : '') . '</div>';
}

add_action('rest_api_init', function () {
    register_rest_route('ac-custom-loop/v1', '/batch', array(
        'methods'=>'GET',
        'permission_callback'=>function ($request) {
            if (!is_string($request->get_param('loop')) || !is_scalar($request->get_param('page'))) {
                return new WP_Error('acclsc_invalid_request', 'Invalid list request.', array('status'=>400));
            }
            $definition = acclsc_load_more_definition($request->get_param('loop'));
            if (is_wp_error($definition)) { return $definition; }
            if (array_diff(array_keys($request->get_params()), array('loop','page')) || !preg_match('/^[1-9][0-9]{0,5}$/D', (string) $request->get_param('page'))) {
                return new WP_Error('acclsc_invalid_request', 'Invalid list request.', array('status'=>400));
            }
            return true;
        },
        'callback'=>function ($request) {
            $batch = acclsc_load_more_batch((string) $request['loop'], (int) $request['page']);
            if (is_wp_error($batch)) { return $batch; }
            $response = new WP_REST_Response($batch);
            $response->header('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
            return $response;
        }
    ));
});

// Apply to errors too, including nonce/authentication failures before the route callback.
add_filter('rest_post_dispatch', function ($response, $server, $request) {
    if (strpos($request->get_route(), '/ac-custom-loop/v1/') === 0) {
        $response->header('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
    }
    return $response;
}, 100, 3);
