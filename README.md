# AC WP Custom Loop Shortcode
A simple Wordpress plugin that creates Wordpress shortcode that will loop through posts, pages, or custom post types and display them on your website or blog.

## Progressive loading (ordinary PHP loops)

Existing numbered pagination is unchanged. Opt in with `[ac_custom_loop load_more="registered-list-key"]`.
Site code must register that key through `acclsc_load_more_loops`, supplying `attributes` (ordinary PHP loop attributes),
`permission_callback` (required, checked before every content query/render), and optional presentation `class`.
`show` controls the batch size (1-100). The initial batch and REST batches use the same server definition and template selection.
Grouped, taxonomy-collection and Twig loops continue through the existing shortcode paths.
The `acclsc_shortcode_attributes` filter can opt existing site shortcodes into registered lists without changing stored content.

GET `/wp-json/ac-custom-loop/v1/batch?loop=registered-list-key&page=2` accepts only the registered key and positive page number;
queries and template paths never come from the browser. Cookie-authenticated requests send the WordPress REST nonce.
Each site must define its own permission policy (including approval checks where required) and prevent page/edge caching
of authenticated initial HTML and API responses. Responses carry private/no-store headers. Public list policies must be explicitly registered too.
JavaScript prevents concurrent requests, de-duplicates IDs, announces loading/errors/completion, and permits retry.
Primary ordering is preserved with an ID tie-breaker for stable date/menu-order/title batches; concurrent edits can still move items between offset pages.
Sites style the item container, button and status classes. Without JavaScript the first batch remains visible with an explanatory message.
