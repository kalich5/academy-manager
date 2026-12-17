<?php
/**
 * WP admin menu: one empty page per screen, filled by assets/admin/admin.js over the REST API.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Admin;

use AcademyManager\Locales;
use AcademyManager\Pwa\App;
use AcademyManager\Repositories\RequestRepository;
use AcademyManager\REST\Api;
use AcademyManager\Settings;

/**
 * Admin menu and assets.
 */
final class Menu {

	/**
	 * Screen key => page slug suffix (empty for the top page).
	 */
	private const SCREENS = [
		'overview' => '',
		'schedule' => '-schedule',
		'requests' => '-requests',
		'payroll'  => '-payroll',
		'reports'  => '-reports',
		'rates'    => '-rates',
		'students' => '-students',
		'rules'    => '-rules',
		'teachers' => '-teachers',
		'holidays' => '-holidays',
		'settings' => '-settings',
	];

	/**
	 * Native language names for the language selects.
	 */
	private const LANGUAGE_NAMES = [
		'cs_CZ' => 'Čeština',
		'pl_PL' => 'Polski',
		'sk_SK' => 'Slovenčina',
		'de_DE' => 'Deutsch',
		'en_US' => 'English',
	];

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'enqueue' ] );
	}

	/**
	 * Adds the menu and its subpages.
	 */
	public static function menu(): void {
		$strings = Strings::all();
		$open    = count( RequestRepository::list( null, 'requested' ) );
		$bubble  = $open ? sprintf( ' <span class="awaiting-mod">%d</span>', $open ) : '';
		add_menu_page( 'Academy Manager', 'Academy Manager' . $bubble, 'manage_options', 'academy-manager', [ self::class, 'render' ], 'dashicons-welcome-learn-more', 30 );
		foreach ( self::SCREENS as $screen => $suffix ) {
			$title = $strings[ 'menu_' . $screen ];
			add_submenu_page( 'academy-manager', $title, 'requests' === $screen ? $title . $bubble : $title, 'manage_options', 'academy-manager' . $suffix, [ self::class, 'render' ] );
		}
	}

	/**
	 * The current screen key, or null outside the plugin pages.
	 */
	private static function screen(): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only selects which page to show.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		foreach ( self::SCREENS as $screen => $suffix ) {
			if ( 'academy-manager' . $suffix === $page ) {
				return $screen;
			}
		}
		return null;
	}

	/**
	 * Page container; admin.js renders the screen into it.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		printf(
			'<div class="wrap am-admin" id="am-admin" data-screen="%s"><noscript>%s</noscript></div>',
			esc_attr( (string) self::screen() ),
			esc_html__( 'This page needs JavaScript.', 'academy-manager' )
		);
	}

	/**
	 * Assets only on the plugin pages.
	 */
	public static function enqueue(): void {
		if ( null === self::screen() ) {
			return;
		}
		$base    = plugins_url( 'assets/admin/', ACADEMY_MANAGER_FILE );
		$dir     = dirname( ACADEMY_MANAGER_FILE ) . '/assets/admin/';
		$version = ACADEMY_MANAGER_VERSION . '.' . max( (int) filemtime( $dir . 'admin.js' ), (int) filemtime( $dir . 'admin.css' ) );
		wp_enqueue_style( 'academy-manager-admin', $base . 'admin.css', [], $version );
		wp_enqueue_script( 'academy-manager-admin', $base . 'admin.js', [], $version, true );

		$pages = [];
		foreach ( self::SCREENS as $screen => $suffix ) {
			$pages[ $screen ] = admin_url( 'admin.php?page=academy-manager' . $suffix );
		}
		$locales = [];
		foreach ( Locales::supported() as $code ) {
			$locales[ $code ] = self::LANGUAGE_NAMES[ $code ] ?? $code;
		}
		$config = [
			'root'            => esc_url_raw( rest_url( Api::ROUTE_NAMESPACE ) ),
			'nonce'           => wp_create_nonce( 'wp_rest' ),
			'today'           => wp_date( 'Y-m-d' ),
			'currency'        => Settings::get( 'currency' ),
			'region'          => Settings::get( 'region_code' ),
			'locale'          => determine_locale(),
			'locales'         => $locales,
			'fallback_locale' => Settings::get( 'fallback_locale' ),
			'app_url'         => App::url(),
			'pages'           => $pages,
			'strings'         => Strings::all(),
		];
		wp_add_inline_script( 'academy-manager-admin', 'window.academyManagerAdmin = ' . wp_json_encode( $config ) . ';', 'before' );
	}
}
