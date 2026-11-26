<?php
/**
 * Configuration for the WordPress test suite. bin/test-integration.sh supplies
 * the database settings through the environment.
 *
 * @package hm-relative-headings
 */

$hm_root = dirname( __DIR__, 2 );

define( 'ABSPATH', $hm_root . '/vendor/roots/wordpress-no-content/' );

// The WordPress package ships without wp-content, so give it a gitignored one.
define( 'WP_CONTENT_DIR', $hm_root . '/.wp-content' );
foreach ( [ '', '/plugins', '/themes', '/mu-plugins', '/uploads' ] as $hm_dir ) {
	if ( ! is_dir( WP_CONTENT_DIR . $hm_dir ) ) {
		mkdir( WP_CONTENT_DIR . $hm_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
	}
}

define( 'DB_NAME', getenv( 'WP_TESTS_DB_NAME' ) ?: 'wordpress_test' );
define( 'DB_USER', getenv( 'WP_TESTS_DB_USER' ) ?: 'root' );
define( 'DB_PASSWORD', getenv( 'WP_TESTS_DB_PASSWORD' ) ?: 'root' );
define( 'DB_HOST', getenv( 'WP_TESTS_DB_HOST' ) ?: '127.0.0.1' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
define( 'WP_DEBUG', true );

$table_prefix = 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
