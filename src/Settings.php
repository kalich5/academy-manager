<?php
/**
 * Plugin settings stored in one option. Later phases add their keys to defaults().
 *
 * @package AcademyManager
 */

namespace AcademyManager;

/**
 * Settings access.
 */
final class Settings {

	public const OPTION = 'academy_manager_settings';

	/**
	 * Default values; also the whitelist of known keys and their types.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return [
			'region_code'               => 'CH-ZH',
			'generation_horizon_months' => 12,
			'locales'                   => Locales::DEFAULT_SUPPORTED,
			'fallback_locale'           => Locales::FALLBACK,
			'session_days'              => 30,
			'session_max_days'          => 90,
			'login_max_failures_user'   => 5,
			'login_max_failures_ip'     => 20,
			'login_window_minutes'      => 15,
			'currency'                  => 'CHF',
			'notify_admin_email'        => true,
			'ics_show_cancelled'        => true,
		];
	}

	/**
	 * All settings, stored values merged over defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, [] );
		return self::merge( is_array( $stored ) ? $stored : [] );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key from defaults().
	 */
	public static function get( string $key ): mixed {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * Merges stored values over defaults: unknown keys are dropped and a value of the wrong type
	 * falls back to the default, so a damaged option can never break the plugin.
	 *
	 * @param array<string,mixed> $stored Raw stored option.
	 * @return array<string,mixed>
	 */
	public static function merge( array $stored ): array {
		$settings = self::defaults();
		foreach ( $settings as $key => $default ) {
			if ( array_key_exists( $key, $stored ) && gettype( $stored[ $key ] ) === gettype( $default ) ) {
				$settings[ $key ] = $stored[ $key ];
			}
		}
		return $settings;
	}
}
