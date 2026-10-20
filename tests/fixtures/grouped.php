<?php
// Grouped renderer fixture: empty groups produce no markup.
foreach ($grouped_posts as $group => $posts) {
    echo esc_html($group);
}
