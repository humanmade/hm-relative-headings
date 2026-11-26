<?php
/**
 * Bootstrap for the unit tests. These run without WordPress.
 *
 * @package hm-relative-headings
 */

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

// The HTML API classes that WordPress loads before plugins. The code under test calls no WordPress function on these paths.
foreach ( [ 'attribute-token', 'span', 'text-replacement', 'tag-processor' ] as $hm_html_api_class ) {
	require_once dirname( __DIR__, 2 ) . "/vendor/roots/wordpress-no-content/wp-includes/html-api/class-wp-html-{$hm_html_api_class}.php";
}

require_once dirname( __DIR__, 2 ) . '/inc/class-heading-processor.php';
require_once dirname( __DIR__, 2 ) . '/inc/namespace.php';
