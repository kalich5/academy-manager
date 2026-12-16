<?php
/**
 * REST API registration and response headers shared by all routes.
 *
 * @package AcademyManager
 */

namespace AcademyManager\REST;

use WP_HTTP_Response;
use WP_REST_Request;

/**
 * REST bootstrap.
 */
final class Api {

	public const ROUTE_NAMESPACE = 'academy-manager/v1';

	/**
	 * Hooks routes and headers.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', [ AuthController::class, 'register_routes' ] );
		add_action( 'rest_api_init', [ TeacherController::class, 'register_routes' ] );
		add_action( 'rest_api_init', [ AdminController::class, 'register_routes' ] );
		add_filter( 'rest_post_dispatch', [ self::class, 'private_headers' ], 10, 3 );
	}

	/**
	 * Our responses are per-teacher: the WordPress.com page cache and search engines must never keep them.
	 *
	 * @param mixed           $response Response.
	 * @param mixed           $server   REST server.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function private_headers( $response, $server, $request ) {
		TeacherAuth::restore_locale();
		if ( $response instanceof WP_HTTP_Response && str_starts_with( $request->get_route(), '/' . self::ROUTE_NAMESPACE . '/' ) ) {
			$response->header( 'Cache-Control', 'no-store, private' );
			$response->header( 'X-Robots-Tag', 'noindex, nofollow' );
		}
		return $response;
	}
}
