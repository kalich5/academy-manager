<?php
/**
 * PSR-4 autoloader for the AcademyManager namespace, so the plugin runs without Composer on the site.
 *
 * @package AcademyManager
 */

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'AcademyManager\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$file = __DIR__ . '/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);
