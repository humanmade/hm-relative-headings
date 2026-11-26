<?php
/**
 * Bootstrap for the integration tests. These run in a real WordPress install.
 *
 * @package hm-relative-headings
 */

$hm_root = dirname( __DIR__, 2 );

define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php' );
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $hm_root . '/vendor/yoast/phpunit-polyfills' );

require_once $hm_root . '/vendor/wp-phpunit/wp-phpunit/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $hm_root ) {
		require $hm_root . '/hm-relative-headings.php';
	}
);

require $hm_root . '/vendor/wp-phpunit/wp-phpunit/includes/bootstrap.php';
