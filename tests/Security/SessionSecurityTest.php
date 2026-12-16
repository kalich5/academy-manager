<?php
/**
 * Session, CSRF and transport rules on the teacher REST API.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Security;

use AcademyManager\Auth\SessionManager;
use AcademyManager\Repositories\TeacherRepository;
use AcademyManager\REST\Api;
use AcademyManager\REST\TeacherAuth;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Security regression tests (docs/15-security.md: SessionTest, CsrfTest, NoStoreHeadersTest).
 */
final class SessionSecurityTest extends WP_UnitTestCase {

	private int $teacher_id;

	public function set_up(): void {
		parent::set_up();
		$this->teacher_id = TeacherRepository::insert( 'petra', password_hash( 'long enough pw', PASSWORD_DEFAULT ), 'Petra', 'K', 'sk_SK' );
		$_SERVER['HTTPS'] = 'on';
	}

	public function tear_down(): void {
		unset( $_COOKIE[ SessionManager::COOKIE ], $_SERVER['HTTPS'] );
		parent::tear_down();
	}

	/**
	 * Dispatches a REST request as a browser with the given cookie and CSRF header.
	 *
	 * @param string              $method HTTP method.
	 * @param string              $route  Route below the namespace, e.g. /me.
	 * @param string|null         $token  Session cookie value.
	 * @param string|null         $csrf   X-AM-CSRF header.
	 * @param array<string,mixed> $body   Body params.
	 */
	private function call( string $method, string $route, ?string $token = null, ?string $csrf = null, array $body = [] ): WP_REST_Response {
		unset( $_COOKIE[ SessionManager::COOKIE ] );
		if ( null !== $token ) {
			$_COOKIE[ SessionManager::COOKIE ] = $token;
		}
		$request = new WP_REST_Request( $method, '/' . Api::ROUTE_NAMESPACE . $route );
		if ( null !== $csrf ) {
			$request->set_header( TeacherAuth::CSRF_HEADER, $csrf );
		}
		foreach ( $body as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	public function test_me_requires_a_session(): void {
		$this->assertSame( 401, $this->call( 'GET', '/me' )->get_status() );
	}

	public function test_me_with_valid_session_returns_only_public_fields(): void {
		$token    = SessionManager::create( $this->teacher_id, '', time() );
		$response = $this->call( 'GET', '/me', $token );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( [ 'id', 'username', 'first_name', 'last_name', 'locale' ], array_keys( $data['teacher'] ) );
		$this->assertSame( 'sk_SK', $data['teacher']['locale'] );
		$this->assertSame( SessionManager::csrf_token( $token ), $data['csrf_token'] );
	}

	public function test_unknown_and_malformed_tokens_are_rejected(): void {
		$this->assertSame( 401, $this->call( 'GET', '/me', str_repeat( 'a', 64 ) )->get_status() );
		$this->assertSame( 401, $this->call( 'GET', '/me', "' OR 1=1 --" )->get_status() );
	}

	public function test_expired_session_is_rejected(): void {
		$token = SessionManager::create( $this->teacher_id, '', time() - 100 * DAY_IN_SECONDS );
		$this->assertSame( 401, $this->call( 'GET', '/me', $token )->get_status() );
	}

	public function test_revoked_session_is_rejected(): void {
		$token = SessionManager::create( $this->teacher_id, '', time() );
		SessionManager::revoke( $token );
		$this->assertSame( 401, $this->call( 'GET', '/me', $token )->get_status() );
	}

	public function test_all_sessions_of_a_teacher_can_be_revoked(): void {
		$first  = SessionManager::create( $this->teacher_id, '', time() );
		$second = SessionManager::create( $this->teacher_id, '', time() );
		SessionManager::revoke_all( $this->teacher_id );
		$this->assertSame( 401, $this->call( 'GET', '/me', $first )->get_status() );
		$this->assertSame( 401, $this->call( 'GET', '/me', $second )->get_status() );
	}

	public function test_deactivated_teacher_session_is_rejected_immediately(): void {
		$token = SessionManager::create( $this->teacher_id, '', time() );
		TeacherRepository::update( $this->teacher_id, [ 'is_active' => 0 ] );
		$this->assertSame( 401, $this->call( 'GET', '/me', $token )->get_status() );
	}

	public function test_write_without_or_with_wrong_csrf_is_rejected(): void {
		$token = SessionManager::create( $this->teacher_id, '', time() );
		$this->assertSame( 403, $this->call( 'POST', '/auth/logout', $token )->get_status() );
		$this->assertSame( 403, $this->call( 'POST', '/auth/logout', $token, str_repeat( '0', 64 ) )->get_status() );

		$other = SessionManager::create( $this->teacher_id, '', time() );
		$this->assertSame( 403, $this->call( 'POST', '/auth/logout', $token, SessionManager::csrf_token( $other ) )->get_status(), 'CSRF token of another session' );

		$this->assertSame( 200, $this->call( 'GET', '/me', $token )->get_status(), 'session still valid' );
	}

	public function test_logout_with_csrf_revokes_the_session(): void {
		$token = SessionManager::create( $this->teacher_id, '', time() );
		$this->assertSame( 200, $this->call( 'POST', '/auth/logout', $token, SessionManager::csrf_token( $token ) )->get_status() );
		$this->assertSame( 401, $this->call( 'GET', '/me', $token )->get_status() );
	}

	public function test_login_over_rest_returns_no_password_hash(): void {
		$response = $this->call(
			'POST',
			'/auth/login',
			null,
			null,
			[
				'username' => 'petra',
				'password' => 'long enough pw',
			]
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayNotHasKey( 'password_hash', $response->get_data()['teacher'] );
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/', $response->get_data()['csrf_token'] );
	}

	public function test_login_over_plain_http_is_refused(): void {
		unset( $_SERVER['HTTPS'] );
		$response = $this->call(
			'POST',
			'/auth/login',
			null,
			null,
			[
				'username' => 'petra',
				'password' => 'long enough pw',
			]
		);
		$this->assertSame( 403, $response->get_status() );
	}

	public function test_plugin_responses_are_not_cacheable_or_indexable(): void {
		$response = Api::private_headers( new WP_REST_Response(), null, new WP_REST_Request( 'GET', '/' . Api::ROUTE_NAMESPACE . '/me' ) );
		$this->assertSame( 'no-store, private', $response->get_headers()['Cache-Control'] );
		$this->assertSame( 'noindex, nofollow', $response->get_headers()['X-Robots-Tag'] );

		$other = Api::private_headers( new WP_REST_Response(), null, new WP_REST_Request( 'GET', '/wp/v2/posts' ) );
		$this->assertArrayNotHasKey( 'Cache-Control', $other->get_headers() );
	}
}
