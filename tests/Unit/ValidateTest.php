<?php
/**
 * Input validators.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Unit;

use AcademyManager\Services\Validate;
use PHPUnit\Framework\TestCase;

/**
 * Validate unit tests.
 */
final class ValidateTest extends TestCase {

	public function test_name_is_trimmed_and_limited(): void {
		$this->assertSame( 'Anna', Validate::name( '  Anna ' ) );
		$this->assertSame( 'Žofie', Validate::name( 'Žofie' ) );
		$this->assertNull( Validate::name( '   ' ) );
		$this->assertNull( Validate::name( str_repeat( 'a', 101 ) ) );
		$this->assertNull( Validate::name( 42 ) );
	}

	public function test_username_allows_only_safe_characters(): void {
		$this->assertSame( 'anna.k-1_x', Validate::username( 'anna.k-1_x' ) );
		$this->assertNull( Validate::username( 'an' ) );
		$this->assertNull( Validate::username( 'anna novak' ) );
		$this->assertNull( Validate::username( "anna'--" ) );
		$this->assertNull( Validate::username( [ 'anna' ] ) );
	}

	public function test_password_length(): void {
		$this->assertSame( '1234567890', Validate::password( '1234567890' ) );
		$this->assertNull( Validate::password( '123456789' ) );
		$this->assertNull( Validate::password( str_repeat( 'x', 201 ) ) );
		$this->assertNull( Validate::password( null ) );
	}

	public function test_date_must_exist(): void {
		$this->assertSame( '2027-02-28', Validate::date( '2027-02-28' ) );
		$this->assertNull( Validate::date( '2027-02-30' ) );
		$this->assertNull( Validate::date( '28.2.2027' ) );
		$this->assertNull( Validate::date( '2027-2-8' ) );
		$this->assertNull( Validate::date( '' ) );
	}
}
