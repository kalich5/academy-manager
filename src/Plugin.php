<?php
/**
 * Wires the plugin into WordPress. No business logic here.
 *
 * @package AcademyManager
 */

namespace AcademyManager;

use AcademyManager\Database\Migrator;

/**
 * Plugin bootstrap.
 */
final class Plugin {

	/**
	 * Runs on plugins_loaded.
	 */
	public static function boot(): void {
		// Activation hooks do not run when a plugin is updated by uploading a new ZIP.
		Migrator::maybe_migrate();
		add_action( 'init', [ self::class, 'load_textdomain' ] );
		add_action( 'init', [ Services\GenerationService::class, 'ensure_scheduled' ] );
		add_action( Services\GenerationService::CRON_HOOK, [ Services\GenerationService::class, 'run_scheduled' ] );
		REST\Api::register();
		Pwa\App::register();
		if ( is_admin() ) {
			Admin\Menu::register();
		}
	}

	/**
	 * Loads translations from the plugin's languages/ folder.
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain( 'academy-manager', false, dirname( plugin_basename( ACADEMY_MANAGER_FILE ) ) . '/languages' );
	}
}
