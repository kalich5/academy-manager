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
}
