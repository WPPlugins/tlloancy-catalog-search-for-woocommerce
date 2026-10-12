<?php
/**
 * Product search results page served from the index, so Enter shows the same
 * products in the same order as the live suggestions.
 *
 * @package Tllocs
 */

defined( 'ABSPATH' ) || exit;

final class Tllocs_Query {

	const VAR = 'tllocs_ids';

	public static function boot(): void {
		add_action( 'pre_get_posts', array( self::class, 'pre_get_posts' ), 5 );
		add_filter( 'posts_search', array( self::class, 'posts_search' ), 20, 2 );
		add_filter( 'posts_orderby', array( self::class, 'posts_orderby' ), 20, 2 );
	}

	/**
	 * @param WP_Query $query Main query on a product search.
	 */
	public static function pre_get_posts( $query ): void {
		if ( is_admin() || ! $query instanceof WP_Query || ! $query->is_main_query() || ! $query->is_search() ) {
			return;
		}
		if ( ! Tllocs_Settings::core_search() || ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		$type = $query->get( 'post_type' );
		if ( is_array( $type ) ) {
			$type = 1 === count( $type ) ? (string) reset( $type ) : '';
		}
		if ( 'product' !== $type ) {
			return;
		}

		$s = trim( (string) $query->get( 's' ) );
		if ( '' === $s ) {
			return;
		}

		$res = Tllocs_Index::ids( $s, 1000 );
		$query->set( self::VAR, $res['ids'] ? $res['ids'] : array( 0 ) );
	}

	/**
	 * @param string   $search Core search WHERE clause.
	 * @param WP_Query $query  Current query.
	 */
	public static function posts_search( $search, $query ) {
		$ids = $query instanceof WP_Query ? $query->get( self::VAR ) : null;
		if ( ! is_array( $ids ) || ! $ids ) {
			return $search;
		}
		global $wpdb;
		$ids = array_map( 'intval', $ids );
		return ' AND ' . $wpdb->posts . '.ID IN (' . implode( ',', $ids ) . ') ';
	}

	/**
	 * Keep the index order unless the visitor picked a sort (price, date…).
	 *
	 * @param string   $orderby Core ORDER BY clause.
	 * @param WP_Query $query   Current query.
	 */
	public static function posts_orderby( $orderby, $query ) {
		$ids = $query instanceof WP_Query ? $query->get( self::VAR ) : null;
		if ( ! is_array( $ids ) || ! $ids ) {
			return $orderby;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$chosen = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( (string) $_GET['orderby'] ) ) : '';
		if ( '' !== $chosen && 'relevance' !== $chosen ) {
			return $orderby;
		}
		global $wpdb;
		$ids = array_map( 'intval', $ids );
		return 'FIELD(' . $wpdb->posts . '.ID, ' . implode( ',', $ids ) . ')';
	}
}
