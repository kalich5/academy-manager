<?php
/**
 * Teacher languages. The teacher's locale is independent of the site/admin locale.
 *
 * @package AcademyManager
 */

namespace AcademyManager;

/**
 * Supported locales and fallback.
 */
final class Locales {

	public const FALLBACK = 'cs_CZ';

	public const DEFAULT_SUPPORTED = [ 'cs_CZ', 'pl_PL', 'sk_SK', 'de_DE', 'en_US' ];

	/**
	 * Locales enabled in settings.
	 *
	 * @return string[]
	 */
	public static function supported(): array {
		return Settings::get( 'locales' );
	}

	/**
	 * Returns $locale when it is supported, otherwise the fallback.
	 *
	 * @param string   $locale    Requested locale, e.g. a teacher's stored locale.
	 * @param string[] $supported Supported locales.
	 * @param string   $fallback  Fallback locale.
	 */
	public static function resolve( string $locale, array $supported, string $fallback = self::FALLBACK ): string {
		return in_array( $locale, $supported, true ) ? $locale : $fallback;
	}

	/**
	 * Loads the plugin's own translations for $locale under the current WP locale.
	 *
	 * switch_to_locale() is not used: it refuses locales whose core language pack is not installed
	 * (the site may only have Czech), and teachers must still get their language.
	 *
	 * @param string $locale Supported locale.
	 */
	public static function use_for_plugin( string $locale ): void {
		// Not reloadable: drops every loaded file (a reloadable unload keeps them and the first one wins)
		// and keeps en_US from reloading the site language just in time. load_textdomain() clears the flag.
		unload_textdomain( 'academy-manager' );
		if ( 'en_US' !== $locale ) {
			load_textdomain( 'academy-manager', dirname( ACADEMY_MANAGER_FILE ) . '/languages/academy-manager-' . $locale . '.mo' );
		}
	}

	/**
	 * Back to the site's own translations of the plugin.
	 */
	public static function reset_plugin(): void {
		// load_plugin_textdomain() would not reload after the hard unload above.
		self::use_for_plugin( determine_locale() );
	}
}
