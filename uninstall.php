<?php
/**
 * @package Tllocs
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Drop options, transients, cron, and tables for the current site.
 */
function tllocs_uninstall_site(): void {
	delete_option( 'tllocs_index' );
	delete_option( 'tllocs_layout' );
	delete_option( 'tllocs_mode' );
	delete_option( 'tllocs_overlay_color' );
	delete_option( 'tllocs_stats' );
	delete_option( 'tllocs_db' );
	delete_option( 'tllocs_limit' );
	delete_option( 'tllocs_fields' );
	delete_option( 'tllocs_fuzzy' );
	delete_option( 'tllocs_recent' );
	delete_option( 'tllocs_core_search' );
	delete_option( 'tllocs_indexed_at' );

	$timestamp = wp_next_scheduled( 'tllocs_rebuild_event' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'tllocs_rebuild_event' );
	}

	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query(
		$wpdb->prepare(
			'DROP TABLE IF EXISTS %i',
			$wpdb->prefix . 'tllocs_stats'
		)
	);
	$wpdb->query(
		$wpdb->prepare(
			'DROP TABLE IF EXISTS %i',
			$wpdb->prefix . 'tllocs_tokens'
		)
	);
	$wpdb->query(
		$wpdb->prepare(
			'DROP TABLE IF EXISTS %i',
			$wpdb->prefix . 'tllocs_docs'
		)
	);

	$like_front = $wpdb->esc_like( '_transient_tllocs_' ) . '%';
	$like_time  = $wpdb->esc_like( '_transient_timeout_tllocs_' ) . '%';
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$like_front,
			$like_time
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
}

/**
 * Uninstall on every site (network) or the current site.
 */
function tllocs_uninstall(): void {
	if ( is_multisite() ) {
		$site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			tllocs_uninstall_site();
			restore_current_blog();
		}
		return;
	}
	tllocs_uninstall_site();
}

tllocs_uninstall();
