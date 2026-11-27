<?php
/**
 * Bootstrap for the unit tests. These run without WordPress.
 *
 * @package hm-relative-headings
 */

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

// The HTML API classes that WordPress loads before plugins. The code under test calls no WordPress function on these paths.
foreach ( [ 'attribute-token', 'span', 'text-replacement', 'decoder', 'tag-processor' ] as $hm_html_api_class ) {
	$hm_html_api_file = dirname( __DIR__, 2 ) . "/vendor/roots/wordpress-no-content/wp-includes/html-api/class-wp-html-{$hm_html_api_class}.php";
	// The decoder arrived in WordPress 6.6, and the suite also runs against 6.5.
	if ( is_file( $hm_html_api_file ) ) {
		require_once $hm_html_api_file;
	}
}

require_once dirname( __DIR__, 2 ) . '/inc/class-heading-processor.php';
require_once dirname( __DIR__, 2 ) . '/inc/namespace.php';
