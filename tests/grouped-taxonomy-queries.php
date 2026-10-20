<?php
/** wp eval-file <plugin>/tests/grouped-taxonomy-queries.php; request-only fixtures. */
if (!defined('WP_CLI') || !WP_CLI) { exit; }
$check = function ($ok, $label) { if (!$ok) { throw new RuntimeException('FAIL: ' . $label); } WP_CLI::log('PASS: ' . $label); };
$taxes = array('acclsc_test_audience', 'acclsc_test_kind', 'acclsc_test_group');
foreach ($taxes as $tax) { register_taxonomy($tax, 'post', array('public' => true)); }
$make_term = function ($tax, $slug, $id) { return new WP_Term((object) array('term_id'=>$id, 'term_taxonomy_id'=>$id, 'taxonomy'=>$tax, 'name'=>$slug, 'slug'=>$slug, 'description'=>'', 'parent'=>0, 'count'=>1, 'term_group'=>0, 'filter'=>'raw')); };
$term_stub = function ($pre, $query) use ($make_term) {
    $tax = $query->query_vars['taxonomy'][0];
    if ($tax === 'acclsc_test_group') { return array($make_term($tax, 'group-one', 2147483646)); }
    if ($tax === 'acclsc_test_audience') { return array($make_term($tax, 'staff', 2147483645)); }
    return $pre;
};
$queries = array();
$capture = function ($query) use (&$queries) { $queries[] = $query->query; };
$empty = function () { return array(); };
add_filter('terms_pre_query', $term_stub, 10, 2);
add_action('pre_get_posts', $capture);
add_filter('posts_pre_query', $empty);
set_error_handler(function ($n, $s, $f, $l) { if (($n & (E_WARNING|E_NOTICE)) && strpos($f, 'ac-custom-loop-shortcode') !== false) { throw new RuntimeException($s.' at '.$l); } return false; });
try {
    $base = acclsc_build_query_args('post', 3, 'title', 'ASC', 1, $taxes[0], 'staff', 'blocked', array(12,13), false, $taxes[1], ' pinned, PINNED, ', 'archived');
    $check($base['tax_query']['relation'] === 'AND' && count($base['tax_query']) === 5, 'base and both second-taxonomy conditions are ANDed');
    $check($base['tax_query'][2]['terms'] === array('pinned'), 'tax2 slugs normalised/deduplicated');
    foreach (array($taxes[2] => 1, $taxes[2].','.$taxes[0] => 2) as $groups => $extra) {
        $queries = array();
        $result = acclsc_handle_subtax_query($base, $groups, false, '', false, '');
        $check($result === array() && count($queries) === 1, 'empty grouped result has no warnings: '.$groups);
        $actual = $queries[0]; $expected = $base;
        for ($i=0; $i<$extra; ++$i) { array_pop($actual['tax_query']); }
        $check($actual === $expected, 'grouping preserves every base filter, exclusion, ID, limit and ordering: '.$groups);
    }
    $plain = acclsc_build_query_args('post', -1, 'date', 'DESC', 1, '', '', '', '', false);
    $queries = array(); acclsc_handle_subtax_query($plain, $taxes[2].','.$taxes[0], false, '', false, '');
    $check(count($queries) === 1 && count($queries[0]['tax_query']) === 3, 'nested grouping without base taxonomy does not access missing offsets');
    // This exercises shortcode initialisation using an in-memory grouping term, never a DB fixture.
    $queries = array();
    acclsc_sc(array('type'=>'post', 'subtax'=>$taxes[2], 'tax'=>'category', 'term'=>'news', 'exclude'=>'old', 'tax2'=>$taxes[1], 'term2'=>'pinned', 'orderby'=>'title', 'order'=>'ASC', 'css'=>'false', 'wrapper'=>'false', 'template_path'=>__DIR__.'/fixtures/', 'template'=>'grouped'));
    $check(count($queries) === 1 && $queries[0]['post_type'] === 'post' && $queries[0]['orderby'] === 'title' && count($queries[0]['tax_query']) === 5, 'shortcode grouped branch initialises and retains its base query');
    // Isolated classification: evaluate WordPress-generated taxonomy SQL over CTE fixtures.
    remove_filter('terms_pre_query', $term_stub, 10);
    $terms = array(900001=>array('term_id'=>900001,'term_taxonomy_id'=>900001,'taxonomy'=>$taxes[0],'name'=>'staff','slug'=>'staff','parent'=>0,'count'=>2),900002=>array('term_id'=>900002,'term_taxonomy_id'=>900002,'taxonomy'=>$taxes[1],'name'=>'pinned','slug'=>'pinned','parent'=>0,'count'=>2));
    $term_stub = function ($pre, $query) use ($terms) {
        $tax = $query->query_vars['taxonomy'][0];
        return array_map(function ($row) { return new WP_Term((object) ($row + array('description'=>'','term_group'=>0,'filter'=>'raw'))); }, array_values(array_filter($terms, function ($row) use ($tax) { return $row['taxonomy'] === $tax; })));
    };
    add_filter('terms_pre_query', $term_stub, 10, 2);
    $build = function ($include, $exclude) use ($taxes) { return acclsc_build_query_args('post',-1,'date','DESC',1,$taxes[0],'staff','','',false,$taxes[1],$include,$exclude); };
    $run = function ($args) {
        global $wpdb;
        $query = new WP_Tax_Query($args['tax_query']); $sql = $query->get_sql('fixtures','ID');
        $sql = str_replace($wpdb->term_relationships, 'fixture_rel', $sql);
        $result = $wpdb->get_col('WITH fixture_rel AS (SELECT 1 AS object_id,900001 AS term_taxonomy_id UNION ALL SELECT 1,900002 UNION ALL SELECT 2,900001 UNION ALL SELECT 3,900002) SELECT DISTINCT fixtures.ID FROM (SELECT 1 AS ID UNION ALL SELECT 2 UNION ALL SELECT 3) fixtures '.$sql['join'].' WHERE 1=1 '.$sql['where'].' ORDER BY fixtures.ID');
        if ($wpdb->last_error) { throw new RuntimeException($wpdb->last_error); }
        return array_map('intval',$result);
    };
    $check($run($build('pinned','')) === array(1), 'staff+pinned appears only in pinned list');
    $check($run($build('','pinned')) === array(2), 'staff+unpinned appears only in ordinary list');
    $check(!in_array(3,array_merge($run($build('pinned','')),$run($build('','pinned'))),true), 'non-staff fixture appears in neither list');
    $check($run($build('pinned','pinned')) === array(), 'inclusion and exclusion supported together');
    $invalid = acclsc_build_query_args('post',-1,'date','DESC',1,'','','','',false,'acclsc_unknown','pinned','');
    $check($invalid['post__in'] === array(0), 'invalid second taxonomy fails closed');
    WP_CLI::success('Grouped-query and tax2 checks passed; no posts/terms created.');
} finally {
    restore_error_handler(); remove_filter('terms_pre_query',$term_stub,10); remove_action('pre_get_posts',$capture); remove_filter('posts_pre_query',$empty);
    foreach ($taxes as $tax) { unregister_taxonomy($tax); }
}
