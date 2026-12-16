<?php
/**
 * PHPUnit bootstrap.
 *
 * Without WP_TESTS_DIR only the unit suite can run (pure PHP, no WordPress):
 *   vendor/bin/phpunit --testsuite unit
 * With WP_TESTS_DIR (see bin/install-wp-tests.sh) WordPress is loaded for all suites.
 *
 * @package AcademyManager
 */

$academy_manager_root = dirname( __DIR__ );
require $academy_manager_root . '/vendor/autoload.php';

$academy_manager_wp_tests = getenv( 'WP_TESTS_DIR' );

if ( ! $academy_manager_wp_tests ) {
	require $academy_manager_root . '/src/autoload.php';
	return;
}

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $academy_manager_root . '/vendor/yoast/phpunit-polyfills' );

require $academy_manager_wp_tests . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $academy_manager_root ): void {
		require $academy_manager_root . '/academy-manager.php';
	}
);

require $academy_manager_wp_tests . '/includes/bootstrap.php';
