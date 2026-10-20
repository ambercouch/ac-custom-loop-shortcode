<?php
/** Read-only integration checks: wp eval-file <plugin>/tests/validate-post-types.php */
if (!defined('WP_CLI') || !WP_CLI) {
    exit;
}

$check = function ($ok, $message) {
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    WP_CLI::log('PASS: ' . $message);
};
register_post_type('acclsc_test_public', array('public' => true));
register_post_type('acclsc_test_hidden', array('public' => false));
$post_queries = array();
$term_queries = array();
$record_posts = function ($query) use (&$post_queries) { $post_queries[] = $query->query; };
$record_terms = function ($query) use (&$term_queries) { $term_queries[] = $query->query_vars; };
$empty_posts = function () { return array(); };
$fixture_terms = function () {
    return array(new WP_Term((object) array('term_id' => 2147483647, 'term_taxonomy_id' => 2147483647, 'taxonomy' => 'category', 'name' => 'Regression term', 'slug' => 'acclsc-regression-term', 'description' => '', 'parent' => 0, 'count' => 1, 'term_group' => 0, 'filter' => 'raw')));
};
add_action('pre_get_posts', $record_posts);
add_action('pre_get_terms', $record_terms);
add_filter('posts_pre_query', $empty_posts);
add_filter('terms_pre_query', $fixture_terms);
set_error_handler(function ($severity, $message, $file, $line) {
    if (($severity & (E_WARNING | E_NOTICE)) && strpos($file, 'ac-custom-loop-shortcode') !== false) {
        throw new RuntimeException($message . ' at ' . $line);
    }
    return false;
});
try {
    foreach (array('post', 'page', 'acclsc_test_public', ' post ', 'post,page', ' post, page ', 'post,post', 'any', ' any ', 'tax_term', ' tax_term ') as $type) {
        $check(acclsc_valid_post_type($type) === true, 'valid type ' . $type);
    }
    $invalid = array('', ' ', ',', 'post,', ',post', 'post,,page', 'unknown_acclsc_type', 'post,unknown_acclsc_type', 'post,any', 'tax_term,post', 'acclsc_test_hidden', '<script>alert(1)</script>', array('post'), null, false, 123);
    foreach ($invalid as $type) {
        $check(acclsc_valid_post_type($type) === false, 'invalid type ' . json_encode($type));
        $post_queries = $term_queries = array();
        $output = acclsc_sc(array('type' => $type, 'css' => 'false'));
        $check($output === acclsc_invalid_post_type_message($type) && !$post_queries && !$term_queries, 'invalid input returns intended error before post/term query');
        $check(strpos($output, '<script>') === false, 'invalid-type error safely escapes input');
    }
    foreach (array(array('ids' => '1'), array('collections' => 'true', 'tax' => 'category')) as $attributes) {
        $post_queries = $term_queries = array();
        $output = acclsc_sc(array('type' => 'unknown_acclsc_type', 'css' => 'false') + $attributes);
        $check($output === acclsc_invalid_post_type_message('unknown_acclsc_type') && !$post_queries && !$term_queries, 'ids/collections do not bypass invalid-type error');
    }
    $post_queries = $term_queries = array();
    acclsc_sc(array('type' => ' post, page ', 'css' => 'false'));
    $check(count($post_queries) === 1 && $post_queries[0]['post_type'] === array('post', 'page'), 'trimmed list reaches WP_Query as separate registered types');
    $post_queries = array();
    acclsc_sc(array('type' => ' any ', 'css' => 'false'));
    $check(count($post_queries) === 1 && $post_queries[0]['post_type'] === 'any', 'standalone any remains a post query');
    foreach (array(array('type' => ' tax_term '), array('collections' => 'true'), array('type' => ' page ', 'collections' => 'true')) as $attributes) {
        $post_queries = $term_queries = array();
        acclsc_sc($attributes + array('tax' => 'category', 'orderby' => 'name', 'css' => 'false', 'template_path' => dirname(__DIR__) . '/'));
        $check(!$post_queries && count($term_queries) === 1 && $term_queries[0]['taxonomy'] === array('category'), 'taxonomy collection still uses get_terms: ' . json_encode($attributes));
    }
    $post_queries = $term_queries = array();
    $message = acclsc_sc(array('type' => 'tax_term', 'css' => 'false'));
    $check(strpos($message, 'You must specify a taxonomy') !== false && !$post_queries && !$term_queries, 'tax_term still requires taxonomy before querying');
    WP_CLI::success('All post-type validation checks passed. No content or database records created.');
} finally {
    restore_error_handler();
    remove_action('pre_get_posts', $record_posts);
    remove_action('pre_get_terms', $record_terms);
    remove_filter('posts_pre_query', $empty_posts);
    remove_filter('terms_pre_query', $fixture_terms);
    unregister_post_type('acclsc_test_public');
    unregister_post_type('acclsc_test_hidden');
}
