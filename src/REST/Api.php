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
		add_action( 'rest_api_init', [ self::class, 'register_feed_route' ] );
		add_filter( 'rest_post_dispatch', [ self::class, 'private_headers' ], 10, 3 );
		add_filter( 'rest_pre_serve_request', [ self::class, 'serve_ics' ], 10, 2 );
	}

	/**
	 * Public ICS feed: the token in the URL is the only credential (docs/19-calendar-ics.md).
	 */
	public static function register_feed_route(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/calendar/(?P<token>[a-f0-9]{64})\.ics',
			[
				'methods'             => 'GET',
				'callback'            => [ self::class, 'calendar_feed' ],
				'permission_callback' => '__return_true',
			]
		);
	}

	/**
	 * GET /calendar/{token}.ics. Unknown and revoked tokens get the same 404.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function calendar_feed( WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$ics = \AcademyManager\Services\CalendarFeedService::feed( (string) $request['token'], wp_date( 'Y-m-d' ) );
		if ( null === $ics ) {
			return new \WP_Error( 'am_not_found', __( 'The record was not found.', 'academy-manager' ), [ 'status' => 404 ] );
		}
		$etag     = '"' . md5( $ics ) . '"';
		$response = new \WP_REST_Response( $ics, trim( (string) $request->get_header( 'if_none_match' ) ) === $etag ? 304 : 200 );
		$response->header( 'Content-Type', 'text/calendar; charset=utf-8' );
		$response->header( 'ETag', $etag );
		return $response;
	}

	/**
	 * Sends the ICS body raw instead of JSON.
	 *
	 * @param bool             $served  Already served.
	 * @param WP_HTTP_Response $result  Response.
	 * @return bool
	 */
	public static function serve_ics( $served, $result ) {
		if ( $served || ! $result instanceof WP_HTTP_Response || ! str_starts_with( (string) ( $result->get_headers()['Content-Type'] ?? '' ), 'text/calendar' ) ) {
			return $served;
		}
		if ( 304 !== $result->get_status() ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ICS text, escaped per RFC 5545 by Ics.
			echo $result->get_data();
		}
		return true;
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
			$is_ics = str_starts_with( (string) ( $response->get_headers()['Content-Type'] ?? '' ), 'text/calendar' );
			// The feed may be revalidated with ETag; everything else is never stored.
			$response->header( 'Cache-Control', $is_ics ? 'private, no-cache' : 'no-store, private' );
			$response->header( 'X-Robots-Tag', 'noindex, nofollow' );
		}
		return $response;
	}
}
