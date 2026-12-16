<?php
/**
 * Settings merge rules.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Unit;

use AcademyManager\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Settings unit tests.
 */
final class SettingsTest extends TestCase {

	public function test_empty_option_gives_defaults(): void {
		$this->assertSame( Settings::defaults(), Settings::merge( [] ) );
		$this->assertSame( 12, Settings::defaults()['generation_horizon_months'] );
		$this->assertSame( 'cs_CZ', Settings::defaults()['fallback_locale'] );
	}

	public function test_stored_value_overrides_default(): void {
		$this->assertSame( 6, Settings::merge( [ 'generation_horizon_months' => 6 ] )['generation_horizon_months'] );
	}

	public function test_unknown_keys_are_dropped(): void {
		$this->assertArrayNotHasKey( 'evil', Settings::merge( [ 'evil' => 'x' ] ) );
	}

	public function test_wrong_type_falls_back_to_default(): void {
		$merged = Settings::merge(
			[
				'generation_horizon_months' => '6',
				'locales'                   => 'cs_CZ',
			]
		);
		$this->assertSame( 12, $merged['generation_horizon_months'] );
		$this->assertSame( Settings::defaults()['locales'], $merged['locales'] );
	}
}
