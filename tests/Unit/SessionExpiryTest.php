<?php
/**
 * Sliding session expiry.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Unit;

use AcademyManager\Auth\SessionManager;
use PHPUnit\Framework\TestCase;

/**
 * SessionManager::expiry() and hashing.
 */
final class SessionExpiryTest extends TestCase {

	private const DAY = 86400;

	public function test_new_session_expires_after_sliding_lifetime(): void {
		$this->assertSame( 1000 + 30 * self::DAY, SessionManager::expiry( 1000, 1000, 30, 90 ) );
	}

	public function test_activity_extends_expiry(): void {
		$created = 1000;
		$now     = $created + 20 * self::DAY;
		$this->assertSame( $now + 30 * self::DAY, SessionManager::expiry( $created, $now, 30, 90 ) );
	}

	public function test_expiry_never_passes_the_absolute_maximum(): void {
		$created = 1000;
		$now     = $created + 80 * self::DAY;
		$this->assertSame( $created + 90 * self::DAY, SessionManager::expiry( $created, $now, 30, 90 ) );
	}

	public function test_stored_hash_is_not_the_token(): void {
		$token = str_repeat( 'a', 64 );
		$this->assertSame( hash( 'sha256', $token ), SessionManager::hash( $token ) );
		$this->assertNotSame( $token, SessionManager::hash( $token ) );
	}
}
