<?php
/**
 * Serves the teacher PWA shell, manifest and service worker under /academy-manager/app/.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Pwa;

use AcademyManager\Locales;
use AcademyManager\REST\Api;
use AcademyManager\Settings;

/**
 * The shell is the same for every teacher (no personal data), so any page cache may keep it.
 */
final class App {

	public const QUERY_VAR = 'academy_manager_app';

	private const RULES_OPTION = 'academy_manager_rewrite_version';

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_action( 'init', [ self::class, 'rewrite' ] );
		add_filter( 'query_vars', [ self::class, 'query_vars' ] );
		add_action( 'template_redirect', [ self::class, 'serve' ], 0 );
		// Canonical redirects would add a trailing slash to sw.js / the manifest; browsers refuse a redirected service worker.
		add_filter( 'redirect_canonical', static fn( $url ) => get_query_var( self::QUERY_VAR ) ? false : $url );
	}

	/**
	 * Rewrite rules; flushed once per plugin version (activation does not run on a ZIP update).
	 */
	public static function rewrite(): void {
		add_rewrite_rule( '^academy-manager/app/?$', 'index.php?' . self::QUERY_VAR . '=shell', 'top' );
		add_rewrite_rule( '^academy-manager/app/manifest\.webmanifest$', 'index.php?' . self::QUERY_VAR . '=manifest', 'top' );
		add_rewrite_rule( '^academy-manager/app/sw\.js$', 'index.php?' . self::QUERY_VAR . '=sw', 'top' );
		if ( get_option( self::RULES_OPTION ) !== ACADEMY_MANAGER_VERSION ) {
			flush_rewrite_rules( false );
			update_option( self::RULES_OPTION, ACADEMY_MANAGER_VERSION );
		}
	}

	/**
	 * Registers the query var.
	 *
	 * @param string[] $vars Public query vars.
	 * @return string[]
	 */
	public static function query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * URL of the app or one of its files. Plain permalinks get query URLs and no service worker (its scope would be the whole site).
	 *
	 * @param string $file '' (shell), manifest.webmanifest or sw.js.
	 */
	public static function url( string $file = '' ): string {
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/academy-manager/app/' . $file );
		}
		$map = [
			''                     => 'shell',
			'manifest.webmanifest' => 'manifest',
			'sw.js'                => 'sw',
		];
		return add_query_arg( self::QUERY_VAR, $map[ $file ], home_url( '/' ) );
	}

	/**
	 * Outputs the requested part and stops WordPress.
	 */
	public static function serve(): void {
		$part = get_query_var( self::QUERY_VAR );
		if ( ! in_array( $part, [ 'shell', 'manifest', 'sw' ], true ) ) {
			return;
		}
		$dir = dirname( ACADEMY_MANAGER_FILE ) . '/assets/teacher/';
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Cache-Control: no-cache' );
		if ( 'manifest' === $part ) {
			header( 'Content-Type: application/manifest+json; charset=utf-8' );
			echo wp_json_encode( self::manifest() );
		} elseif ( 'sw' === $part ) {
			header( 'Content-Type: text/javascript; charset=utf-8' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.Security.EscapeOutput.OutputNotEscaped -- static file shipped with the plugin.
			echo str_replace( '__VERSION__', esc_js( self::asset_version() ), file_get_contents( $dir . 'sw.js' ) );
		} else {
			header( 'Content-Type: text/html; charset=utf-8' );
			$config = self::config();
			$assets = plugins_url( 'assets/teacher/', ACADEMY_MANAGER_FILE );
			require dirname( ACADEMY_MANAGER_FILE ) . '/templates/teacher-app.php';
		}
		exit;
	}

	/**
	 * Configuration for app.js (no personal data).
	 *
	 * @return array<string,mixed>
	 */
	public static function config(): array {
		$names   = [
			'cs_CZ' => 'Čeština',
			'pl_PL' => 'Polski',
			'sk_SK' => 'Slovenčina',
			'de_DE' => 'Deutsch',
			'en_US' => 'English',
		];
		$locales = [];
		foreach ( Locales::supported() as $locale ) {
			$locales[ $locale ] = $names[ $locale ] ?? $locale;
		}
		return [
			'api'      => esc_url_raw( rest_url( Api::ROUTE_NAMESPACE ) ),
			'locales'  => $locales,
			'fallback' => Settings::get( 'fallback_locale' ),
			'sw'       => get_option( 'permalink_structure' ) ? self::url( 'sw.js' ) : '',
			'version'  => self::asset_version(),
		];
	}

	/**
	 * Web app manifest.
	 *
	 * @return array<string,mixed>
	 */
	private static function manifest(): array {
		return [
			'name'             => 'Academy Manager',
			'short_name'       => 'Academy',
			'start_url'        => self::url(),
			'scope'            => self::url(),
			'display'          => 'standalone',
			'background_color' => '#F6F4EF',
			'theme_color'      => '#1F6F6B',
			'icons'            => [
				[
					'src'   => plugins_url( 'assets/teacher/icon.svg', ACADEMY_MANAGER_FILE ),
					'sizes' => 'any',
					'type'  => 'image/svg+xml',
				],
			],
		];
	}

	/**
	 * Plugin version plus asset change time: every app.js / app.css change gets a new URL and service worker cache.
	 */
	private static function asset_version(): string {
		$dir = dirname( ACADEMY_MANAGER_FILE ) . '/assets/teacher/';
		return ACADEMY_MANAGER_VERSION . '.' . max( (int) filemtime( $dir . 'app.js' ), (int) filemtime( $dir . 'app.css' ) );
	}
}
