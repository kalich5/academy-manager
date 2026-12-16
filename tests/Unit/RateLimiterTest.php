<?php
/**
 * Login failure counting.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Unit;

use AcademyManager\Auth\RateLimiter;
use PHPUnit\Framework\TestCase;

/**
 * RateLimiter::next_state() and key().
 */
final class RateLimiterTest extends TestCase {

	private const WINDOW = 900;

	public function test_first_failure_starts_a_window(): void {
		$state = RateLimiter::next_state( null, 5, self::WINDOW, 1000 );
		$this->assertSame(
			[
				'failures'          => 1,
				'window_started_at' => 1000,
				'locked_until'      => null,
			],
			$state
		);
	}

	public function test_reaching_the_limit_locks_for_one_window(): void {
		$state = null;
		for ( $i = 0; $i < 5; $i++ ) {
			$state = RateLimiter::next_state( $state, 5, self::WINDOW, 1000 + $i );
		}
		$this->assertSame( 5, $state['failures'] );
		$this->assertSame( 1004 + self::WINDOW, $state['locked_until'] );
	}

	public function test_failures_below_the_limit_do_not_lock(): void {
		$state = RateLimiter::next_state( null, 5, self::WINDOW, 1000 );
		$state = RateLimiter::next_state( $state, 5, self::WINDOW, 1001 );
		$this->assertNull( $state['locked_until'] );
	}

	public function test_failure_after_the_window_starts_counting_again(): void {
		$previous = [
			'failures'          => 4,
			'window_started_at' => 1000,
		];
		$state    = RateLimiter::next_state( $previous, 5, self::WINDOW, 1000 + self::WINDOW );
		$this->assertSame( 1, $state['failures'] );
		$this->assertNull( $state['locked_until'] );
	}

	public function test_keys_do_not_contain_raw_values_and_separate_kinds(): void {
		$this->assertStringNotContainsString( 'anna', RateLimiter::key( 'user', 'anna' ) );
		$this->assertNotSame( RateLimiter::key( 'user', '1.2.3.4' ), RateLimiter::key( 'ip', '1.2.3.4' ) );
	}
}
