<?php
/** wp eval-file <plugin>/tests/taxonomy-collections.php; creates no content. */
if (!defined('WP_CLI') || !WP_CLI) {
    exit;
}
$check = function ($ok, $message) {
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    WP_CLI::log('PASS: ' . $message);
};
$terms = array();
$stub = function () use (&$terms) { return $terms; };
add_filter('terms_pre_query', $stub);
set_error_handler(function ($severity, $message, $file, $line) {
    if (($severity & (E_WARNING | E_NOTICE)) && strpos($file, 'ac-custom-loop-shortcode') !== false) {
        throw new RuntimeException($message . ' at ' . $line);
    }
    return false;
});
try {
    $base = array('tax' => 'category', 'orderby' => 'name', 'css' => 'false', 'wrapper' => 'false', 'template_path' => dirname(__DIR__) . '/');
    foreach (class_exists('Timber') ? array(false, 'true') : array(false) as $timber) {
        foreach (array(array('type' => 'tax_term'), array('collections' => 'true')) as $mode) {
            $attrs = $mode + $base + array('timber' => $timber);
            $terms = array();
            $check(acclsc_handle_tax_query('category', 0, 'name', 'ASC', 'loop-template') === array(), 'helper preserves an empty result array');
            $html = acclsc_sc($attrs);
            $check($html === '<p><strong>No terms found in taxonomy:</strong> category</p>', 'empty collection returns message without iteration/rendering: ' . json_encode(array($mode, $timber)));
            $terms = new WP_Error('acclsc_test_error', '<script>bad</script>');
            $check(is_wp_error(acclsc_handle_tax_query('category', 0, 'name', 'ASC', 'loop-template')), 'helper preserves WP_Error');
            $html = acclsc_sc($attrs);
            $check(strpos($html, 'Unable to load terms for taxonomy:') !== false && strpos($html, '&lt;script&gt;bad&lt;/script&gt;') !== false && strpos($html, '<script>') === false, 'WP_Error gets escaped message without iteration/rendering');
            $terms = array(new WP_Term((object) array('term_id' => 2147483647, 'term_taxonomy_id' => 2147483647, 'taxonomy' => 'category', 'name' => 'Collection regression term', 'slug' => 'acclsc-collection-regression', 'description' => 'Fixture description', 'parent' => 0, 'count' => 1, 'term_group' => 0, 'filter' => 'raw')));
            if ($timber === false) {
                $template = acclsc_get_template(false, $base['template_path'], array('tax', 'category'), 'loop-template');
                $check($template === dirname(__DIR__) . '/loop-template-tax.php', 'non-empty PHP collection keeps taxonomy template selection');
                $html = acclsc_sc($attrs);
                $check(strpos($html, 'id="term-2147483647"') !== false && strpos($html, 'Collection regression term') !== false && strpos($html, 'Fixture description') !== false && strpos($html, 'acclsc-collection-regression') !== false, 'non-empty collection renders existing taxonomy template, name, description and link');
            }
            $terms = array();
            $wrapped = acclsc_sc(array_replace($attrs, array('wrapper' => 'true', 'class' => 'regression-wrapper')));
            $check(strpos($wrapped, '<div class="regression-wrapper">') === 0 && substr($wrapped, -6) === '</div>', 'empty collection preserves balanced wrapper');
        }
    }
    remove_filter('terms_pre_query', $stub);
    if (class_exists('Timber')) {
        $existing = get_terms(array('taxonomy' => 'category', 'hide_empty' => false, 'number' => 1));
        $check(!is_wp_error($existing) && !empty($existing), 'existing category available for read-only Twig rendering');
        $terms = $existing;
        add_filter('terms_pre_query', $stub);
        $template = acclsc_get_template(true, $base['template_path'], array('tax', 'category'), 'loop-template');
        $check(strpos($template, 'loop-template-tax.twig') !== false, 'non-empty Twig collection keeps taxonomy template selection');
        $html = acclsc_sc($base + array('type' => 'tax_term', 'timber' => 'true'));
        $check(strpos(html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES, 'UTF-8'), $existing[0]->name) !== false, 'non-empty Twig collection renders existing term name');
        remove_filter('terms_pre_query', $stub);
    }
    $check(is_wp_error(acclsc_handle_tax_query('acclsc_missing_taxonomy', 0, 'name', 'ASC', 'loop-template')), 'real invalid taxonomy returns WP_Error');
    $html = acclsc_sc(array_replace($base, array('type' => 'tax_term', 'tax' => 'acclsc_missing_taxonomy')));
    $check(strpos($html, 'Unable to load terms for taxonomy:') !== false, 'real invalid taxonomy displays error without foreach warning');
    WP_CLI::success('All taxonomy collection checks passed. No database content created.');
} finally {
    restore_error_handler();
    remove_filter('terms_pre_query', $stub);
}
