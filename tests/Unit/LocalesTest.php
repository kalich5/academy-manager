<?php
/**
 * Teacher locale resolution.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Unit;

use AcademyManager\Locales;
use PHPUnit\Framework\TestCase;

/**
 * Locales unit tests.
 */
final class LocalesTest extends TestCase {

	public function test_all_five_required_languages_are_supported_by_default(): void {
		$this->assertSame( [ 'cs_CZ', 'pl_PL', 'sk_SK', 'de_DE', 'en_US' ], Locales::DEFAULT_SUPPORTED );
	}

	public function test_supported_locale_is_kept(): void {
		$this->assertSame( 'pl_PL', Locales::resolve( 'pl_PL', Locales::DEFAULT_SUPPORTED ) );
	}

	public function test_unsupported_or_malformed_locale_falls_back_to_czech(): void {
		$this->assertSame( 'cs_CZ', Locales::resolve( 'fr_FR', Locales::DEFAULT_SUPPORTED ) );
		$this->assertSame( 'cs_CZ', Locales::resolve( 'PL_pl', Locales::DEFAULT_SUPPORTED ) );
		$this->assertSame( 'cs_CZ', Locales::resolve( '', Locales::DEFAULT_SUPPORTED ) );
	}
}
