<?php
/**
 * Stats mots tapés. Commit seulement (submit / clic / vide).
 *
 * @package Tllocs
 */

defined( 'ABSPATH' ) || exit;

final class Tllocs_Stats {

	const ENABLED    = 'tllocs_stats';
	const COOKIE     = 'tllocs_vid';
	const RATE_LIMIT = 20; // commits distincts max, par fenêtre, par visiteur et par IP.

	public static function enabled(): bool {
		return '1' === (string) get_option( self::ENABLED, '0' );
	}

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'tllocs_stats';
	}

	/**
	 * Nom de table échappé (préfixe $wpdb uniquement).
	 */
	private static function table_sql(): string {
		return '`' . esc_sql( self::table() ) . '`';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$tbl = self::table();
		$cs  = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE {$tbl} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			q_norm varchar(80) NOT NULL,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			empties bigint(20) unsigned NOT NULL DEFAULT 0,
			clicks bigint(20) unsigned NOT NULL DEFAULT 0,
			updated datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY q_norm (q_norm)
		) {$cs};";
		dbDelta( $sql );
	}

	public static function normalize( string $q ): string {
		$q = remove_accents( $q );
		$q = strtolower( $q );
		$q = (string) preg_replace( '/\s+/u', ' ', trim( $q ) );
		$max = function_exists( 'mb_strlen' ) ? (int) mb_strlen( $q, 'UTF-8' ) : strlen( $q );
		if ( $max > 80 ) {
			$q = function_exists( 'mb_substr' ) ? (string) mb_substr( $q, 0, 80, 'UTF-8' ) : substr( $q, 0, 80 );
		}
		return $q;
	}

	public static function record( string $q, string $kind ): void {
		if ( ! self::enabled() ) {
			return;
		}

		$kind = in_array( $kind, array( 'submit', 'click', 'empty' ), true ) ? $kind : 'submit';
		$norm = self::normalize( $q );
		if ( strlen( $norm ) < 2 ) {
			return;
		}

		$vid = self::visitor();
		if ( self::too_many( $vid ) ) {
			return;
		}

		$key  = 'tllocs_' . md5( $vid . '|' . $norm );
		$prev = get_transient( $key );

		global $wpdb;
		$tbl = self::table_sql();
		$now = current_time( 'mysql' );

		if ( is_string( $prev ) && 'click' !== $kind ) {
			return;
		}

		if ( is_string( $prev ) && 'click' === $kind ) {
			$sql = 'UPDATE ' . $tbl . ' SET clicks = clicks + 1, updated = %s WHERE q_norm = %s';
			// Compteurs : écriture directe, pas de groupe object-cache.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( $wpdb->prepare( $sql, $now, $norm ) );
			set_transient( $key, 'click', 30 );
			return;
		}

		// A new term is only stored while the table is below its cap: a script cannot fill it with random words.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $tbl );
		if ( $rows >= (int) apply_filters( 'tllocs_stats_max_rows', 5000 ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . $tbl . ' WHERE q_norm = %s', $norm ) ) ) {
				return;
			}
		}

		if ( 'empty' === $kind ) {
			$sql = 'INSERT INTO ' . $tbl . ' (q_norm, hits, empties, clicks, updated) VALUES (%s, 1, 1, 0, %s)
				ON DUPLICATE KEY UPDATE hits = hits + 1, empties = empties + 1, updated = VALUES(updated)';
		} elseif ( 'click' === $kind ) {
			$sql = 'INSERT INTO ' . $tbl . ' (q_norm, hits, empties, clicks, updated) VALUES (%s, 1, 0, 1, %s)
				ON DUPLICATE KEY UPDATE hits = hits + 1, clicks = clicks + 1, updated = VALUES(updated)';
		} else {
			$sql = 'INSERT INTO ' . $tbl . ' (q_norm, hits, empties, clicks, updated) VALUES (%s, 1, 0, 0, %s)
				ON DUPLICATE KEY UPDATE hits = hits + 1, updated = VALUES(updated)';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( $wpdb->prepare( $sql, $norm, $now ) );

		set_transient( $key, $kind, 30 );
	}

	/**
	 * @return list<array{q_norm:string,hits:string,empties:string,clicks:string}>
	 */
	public static function top( string $order, int $limit = 20 ): array {
		global $wpdb;
		$tbl = self::table_sql();
		$sql = 'empties' === $order
			? 'SELECT q_norm, hits, empties, clicks FROM ' . $tbl . ' ORDER BY empties DESC, updated DESC LIMIT %d'
			: 'SELECT q_norm, hits, empties, clicks FROM ' . $tbl . ' ORDER BY hits DESC, updated DESC LIMIT %d';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $limit ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Anti-flood léger. Fenêtre glissante de 60 s, clé transient uniquement —
	 * l’IP n’est jamais écrite en base (conforme à la politique « pas d’IP stockée » :
	 * elle ne sert qu’à un compteur éphémère, jamais associée à une recherche).
	 */
	private static function too_many( string $vid ): bool {
		$keys = array( 'tllocs_rl_v_' . md5( $vid ) );
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( '' !== $ip ) {
			$keys[] = 'tllocs_rl_i_' . md5( $ip );
		}

		foreach ( $keys as $key ) {
			if ( (int) get_transient( $key ) >= self::RATE_LIMIT ) {
				return true;
			}
		}

		foreach ( $keys as $key ) {
			set_transient( $key, (int) get_transient( $key ) + 1, MINUTE_IN_SECONDS );
		}

		return false;
	}

	private static function visitor(): string {
		$raw = '';
		if ( isset( $_COOKIE[ self::COOKIE ] ) ) {
			$raw = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
		}
		if ( $raw && preg_match( '/^[a-f0-9-]{36}$/', $raw ) ) {
			return $raw;
		}
		$id = wp_generate_uuid4();
		if ( ! headers_sent() ) {
			setcookie(
				self::COOKIE,
				$id,
				array(
					'expires'  => time() + ( 30 * DAY_IN_SECONDS ),
					'path'     => defined( 'COOKIEPATH' ) ? COOKIEPATH : '/',
					'domain'   => defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		return $id;
	}
}
