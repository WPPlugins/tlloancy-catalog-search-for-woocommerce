<?php
/**
 * GET /wp-json/tllocs/v1/q?q=
 * POST /wp-json/tllocs/v1/stat
 *
 * @package Tllocs
 */

defined( 'ABSPATH' ) || exit;

final class Tllocs_Rest {

	public static function register(): void {
		register_rest_route(
			'tllocs/v1',
			'/q',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'q' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
				'callback'            => array( self::class, 'handle' ),
			)
		);

		register_rest_route(
			'tllocs/v1',
			'/stat',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( self::class, 'can_stat' ),
				'callback'            => array( self::class, 'stat' ),
			)
		);
	}

	public static function can_stat( WP_REST_Request $req ): bool {
		$nonce = $req->get_header( 'X-WP-Nonce' );
		return (bool) wp_verify_nonce( is_string( $nonce ) ? $nonce : '', 'wp_rest' );
	}

	public static function stat( WP_REST_Request $req ): WP_REST_Response {
		$json = $req->get_json_params();
		$q    = sanitize_text_field( (string) ( $json['q'] ?? $req->get_param( 'q' ) ) );
		$kind = sanitize_key( (string) ( $json['kind'] ?? $req->get_param( 'kind' ) ) );
		Tllocs_Stats::record( $q, $kind );
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Response: { items: [...], total: n, q: "corrected query" | null }.
	 */
	public static function handle( WP_REST_Request $req ): WP_REST_Response {
		$q = (string) $req->get_param( 'q' );
		if ( strlen( $q ) > 80 ) {
			$q = substr( $q, 0, 80 );
		}
		return new WP_REST_Response( Tllocs_Index::search( $q, Tllocs_Settings::limit() ), 200 );
	}
}
