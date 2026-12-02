<?php
/**
 * Inverted index on two dedicated tables (docs + tokens).
 *
 * Every token row knows its field (title, SKU, category…) and its position,
 * so ranking happens in SQL. Typo correction looks for the nearest indexed term.
 *
 * @package Tllocs
 */

defined( 'ABSPATH' ) || exit;

final class Tllocs_Index {

	const REBUILD_HOOK = 'tllocs_rebuild_event';
	const BATCH_SIZE   = 500;
	const CACHE_GROUP  = 'tllocs';
	const INDEXED_AT   = 'tllocs_indexed_at';

	const F_TITLE = 1;
	const F_SKU   = 2;
	const F_CAT   = 3;
	const F_TAG   = 4;
	const F_BRAND = 5;
	const F_ATTR  = 6;
	const F_DESC  = 7;

	/** Short descriptions are capped so the token table stays small. */
	const DESC_TOKENS = 60;

	/** @var array<int, true> Products to reindex at shutdown. */
	private static array $queue = array();

	private static bool $shutdown_hooked = false;

	public static function docs_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'tllocs_docs';
	}

	public static function tokens_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'tllocs_tokens';
	}

	private static function docs_table_sql(): string {
		return '`' . esc_sql( self::docs_table() ) . '`';
	}

	private static function tokens_table_sql(): string {
		return '`' . esc_sql( self::tokens_table() ) . '`';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cs   = $wpdb->get_charset_collate();
		$docs = self::docs_table();
		$tok  = self::tokens_table();

		dbDelta(
			"CREATE TABLE {$docs} (
				doc_id bigint(20) unsigned NOT NULL,
				title varchar(255) NOT NULL,
				url varchar(500) NOT NULL,
				sales int(10) unsigned NOT NULL DEFAULT 0,
				lang varchar(10) NOT NULL DEFAULT '',
				PRIMARY KEY  (doc_id)
			) {$cs};"
		);

		dbDelta(
			"CREATE TABLE {$tok} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				doc_id bigint(20) unsigned NOT NULL,
				token varchar(64) NOT NULL,
				field tinyint(3) unsigned NOT NULL DEFAULT 1,
				pos smallint(5) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY token (token),
				KEY doc_id (doc_id)
			) {$cs};"
		);
	}

	/**
	 * Schedule a full rebuild. `$delay` 0 runs it on the next cron tick.
	 */
	public static function queue_rebuild( int $delay = 30 ): void {
		$next = wp_next_scheduled( self::REBUILD_HOOK );
		if ( $next && $next <= time() + $delay ) {
			return;
		}
		if ( $next ) {
			wp_unschedule_event( $next, self::REBUILD_HOOK );
		}
		wp_schedule_single_event( time() + $delay, self::REBUILD_HOOK );
	}

	/**
	 * Mark a product for reindex. Several hooks fire for one save; the queue
	 * collapses them into a single upsert at shutdown.
	 */
	public static function touch( int $id ): void {
		if ( $id <= 0 ) {
			return;
		}
		self::$queue[ $id ] = true;
		if ( ! self::$shutdown_hooked ) {
			self::$shutdown_hooked = true;
			add_action( 'shutdown', array( self::class, 'flush_queue' ), 5 );
		}
	}

	public static function flush_queue(): void {
		$ids         = array_keys( self::$queue );
		self::$queue = array();
		foreach ( $ids as $id ) {
			self::upsert( (int) $id );
		}
	}

	/**
	 * Whether a product should appear in live search.
	 */
	public static function is_searchable( int $id ): bool {
		if ( $id <= 0 ) {
			return false;
		}

		if ( ! function_exists( 'wc_get_product' ) ) {
			$post = get_post( $id );
			return $post && 'product' === $post->post_type && 'publish' === $post->post_status;
		}

		$product = wc_get_product( $id );
		if ( ! $product || 'publish' !== $product->get_status() ) {
			return false;
		}

		if ( $product->is_type( 'variation' ) ) {
			return false;
		}

		if ( in_array( $product->get_catalog_visibility(), array( 'hidden', 'catalog' ), true ) ) {
			return false;
		}

		if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) && ! $product->is_in_stock() ) {
			return false;
		}

		return (bool) apply_filters( 'tllocs_is_searchable', true, $id, $product );
	}

	/**
	 * Reindex one product, or drop it when it is no longer searchable.
	 */
	public static function upsert( int $id ): void {
		$id = (int) $id;
		if ( ! self::is_searchable( $id ) ) {
			self::remove( $id );
			return;
		}
		self::remove( $id, false );
		self::index_batch( array( $id ), self::docs_table_sql(), self::tokens_table_sql() );
		self::bump_cache();
	}

	/**
	 * Remove one document and its tokens.
	 */
	public static function remove( int $id, bool $bump = true ): void {
		global $wpdb;
		$id = (int) $id;
		if ( $id <= 0 ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::docs_table(), array( 'doc_id' => $id ), array( '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::tokens_table(), array( 'doc_id' => $id ), array( '%d' ) );
		if ( $bump ) {
			self::bump_cache();
		}
	}

	/**
	 * Full rebuild in paged batches. The previous index keeps answering until each batch replaces its products.
	 */
	public static function rebuild(): void {
		global $wpdb;
		$docs_tbl = self::docs_table();
		$tok_tbl  = self::tokens_table();

		// The old index keeps answering while the new one is built: each batch replaces its own products,
		// and what is no longer searchable is dropped at the end. A run cut short leaves a usable index.
		$seen = array();
		$page = 1;
		do {
			$query = array(
				'post_type'              => 'product',
				'post_status'            => 'publish',
				'posts_per_page'         => self::BATCH_SIZE,
				'paged'                  => $page,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'lang'                   => '',
			);

			if ( taxonomy_exists( 'product_visibility' ) ) {
				$query['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => 'product_visibility',
						'field'    => 'name',
						'terms'    => array( 'exclude-from-search' ),
						'operator' => 'NOT IN',
					),
				);
			}

			$ids = get_posts( $query );
			if ( ! $ids ) {
				break;
			}
			self::purge_docs( $ids );
			self::index_batch( $ids, self::docs_table_sql(), self::tokens_table_sql() );
			foreach ( $ids as $seen_id ) {
				$seen[ (int) $seen_id ] = true;
			}
			++$page;
		} while ( count( $ids ) === self::BATCH_SIZE );

		// Products that are gone, hidden or unpublished since the last build.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$existing = $wpdb->get_col( 'SELECT doc_id FROM ' . self::docs_table_sql() );
		$stale    = array_diff( array_map( 'intval', (array) $existing ), array_keys( $seen ) );
		foreach ( array_chunk( $stale, 500 ) as $chunk ) {
			self::purge_docs( $chunk );
		}

		update_option( self::INDEXED_AT, time(), false );
		self::bump_cache();
	}

	/**
	 * Delete the documents and tokens of some products (IDs are cast to integers).
	 *
	 * @param array<int|string> $ids Product IDs.
	 */
	private static function purge_docs( array $ids ): void {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( ! $ids ) {
			return;
		}
		$in = implode( ',', $ids );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( 'DELETE FROM ' . self::docs_table_sql() . ' WHERE doc_id IN (' . $in . ')' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( 'DELETE FROM ' . self::tokens_table_sql() . ' WHERE doc_id IN (' . $in . ')' );
	}

	/**
	 * Which optional fields go into the index.
	 *
	 * @return array<string, true>
	 */
	private static function fields(): array {
		$out = array();
		foreach ( Tllocs_Settings::fields() as $key ) {
			$out[ $key ] = true;
		}
		return $out;
	}

	/**
	 * @param list<int> $ids
	 */
	private static function index_batch( array $ids, string $docs_tbl, string $tok_tbl ): void {
		global $wpdb;

		$fields   = self::fields();
		$doc_rows = array();
		$doc_args = array();
		$tok_rows = array();
		$tok_args = array();

		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( ! self::is_searchable( $id ) ) {
				continue;
			}

			$title = self::clean_text( (string) get_the_title( $id ) );

			$permalink = (string) get_permalink( $id );
			if ( ! $permalink || ! wp_http_validate_url( $permalink ) ) {
				continue;
			}

			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;

			$doc_rows[] = '(%d, %s, %s, %d, %s)';
			array_push(
				$doc_args,
				$id,
				$title,
				$permalink,
				(int) get_post_meta( $id, 'total_sales', true ),
				self::doc_lang( $id )
			);

			$per_field = array(
				self::F_TITLE => $title,
				self::F_SKU   => self::sku_blob( $id, $product ),
				self::F_CAT   => self::term_blob( $id, 'product_cat', true ),
			);

			if ( isset( $fields['tag'] ) ) {
				$per_field[ self::F_TAG ] = self::term_blob( $id, 'product_tag', false );
			}
			if ( isset( $fields['brand'] ) && taxonomy_exists( 'product_brand' ) ) {
				$per_field[ self::F_BRAND ] = self::term_blob( $id, 'product_brand', false );
			}
			if ( isset( $fields['attr'] ) && $product ) {
				$per_field[ self::F_ATTR ] = self::attribute_blob( $product );
			}
			if ( isset( $fields['desc'] ) && $product ) {
				$per_field[ self::F_DESC ] = self::clean_text( (string) $product->get_short_description() );
			}

			$seen = array();
			foreach ( $per_field as $field => $text ) {
				$limit = self::F_DESC === $field ? self::DESC_TOKENS : 0;
				foreach ( self::positioned_tokens( $text, $limit ) as $pos => $tok ) {
					// One row per (field, token): the first position wins.
					$key = $field . '|' . $tok;
					if ( isset( $seen[ $key ] ) ) {
						continue;
					}
					$seen[ $key ] = true;
					$tok_rows[]   = '(%d, %s, %d, %d)';
					array_push( $tok_args, $id, $tok, $field, min( $pos, 65535 ) );
				}
			}
		}

		if ( $doc_rows ) {
			$sql = 'INSERT INTO ' . $docs_tbl . ' (doc_id, title, url, sales, lang) VALUES ' . implode( ', ', $doc_rows );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( $wpdb->prepare( $sql, $doc_args ) );
		}

		if ( $tok_rows ) {
			$sql = 'INSERT INTO ' . $tok_tbl . ' (doc_id, token, field, pos) VALUES ' . implode( ', ', $tok_rows );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( $wpdb->prepare( $sql, $tok_args ) );
		}
	}

	/**
	 * Parent SKU, variation SKUs, and each SKU without separators ("abc-123" → "abc123").
	 *
	 * @param WC_Product|null $product Loaded product or null.
	 */
	private static function sku_blob( int $id, $product ): string {
		$skus = array( (string) get_post_meta( $id, '_sku', true ) );
		if ( $product && $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $vid ) {
				$skus[] = (string) get_post_meta( (int) $vid, '_sku', true );
			}
		}
		$parts = array();
		foreach ( $skus as $sku ) {
			$sku = trim( $sku );
			if ( '' === $sku ) {
				continue;
			}
			$parts[] = $sku;
			$joined  = (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', remove_accents( $sku ) );
			if ( '' !== $joined && strtolower( $joined ) !== strtolower( $sku ) ) {
				$parts[] = $joined;
			}
		}
		return implode( ' ', $parts );
	}

	/**
	 * Term names, optionally with ancestors (a product in "Chairs" is found with "Furniture").
	 */
	private static function term_blob( int $id, string $taxonomy, bool $ancestors ): string {
		$terms = get_the_terms( $id, $taxonomy );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return '';
		}
		$names = array();
		foreach ( $terms as $term ) {
			$names[] = $term->name;
			if ( ! $ancestors ) {
				continue;
			}
			foreach ( get_ancestors( (int) $term->term_id, $taxonomy, 'taxonomy' ) as $anc_id ) {
				$anc = get_term( (int) $anc_id, $taxonomy );
				if ( $anc && ! is_wp_error( $anc ) ) {
					$names[] = $anc->name;
				}
			}
		}
		return implode( ' ', array_unique( $names ) );
	}

	/**
	 * Attribute values: global attribute term names and custom attribute options.
	 *
	 * @param WC_Product $product Loaded product.
	 */
	private static function attribute_blob( $product ): string {
		if ( ! method_exists( $product, 'get_attributes' ) ) {
			return '';
		}
		$values = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! is_object( $attribute ) || ! method_exists( $attribute, 'is_taxonomy' ) ) {
				continue;
			}
			if ( $attribute->is_taxonomy() ) {
				$terms = $attribute->get_terms();
				if ( is_array( $terms ) ) {
					foreach ( $terms as $term ) {
						$values[] = (string) $term->name;
					}
				}
			} else {
				foreach ( (array) $attribute->get_options() as $opt ) {
					$values[] = (string) $opt;
				}
			}
		}
		return implode( ' ', $values );
	}

	/**
	 * Language code of a product when Polylang or WPML is active, '' otherwise.
	 */
	private static function doc_lang( int $id ): string {
		$lang = '';
		if ( function_exists( 'pll_get_post_language' ) ) {
			$lang = (string) pll_get_post_language( $id, 'slug' );
		} elseif ( has_filter( 'wpml_post_language_details' ) ) {
			$details = apply_filters( 'wpml_post_language_details', null, $id );
			if ( is_array( $details ) && ! empty( $details['language_code'] ) ) {
				$lang = (string) $details['language_code'];
			}
		}
		$lang = (string) apply_filters( 'tllocs_doc_lang', $lang, $id );
		return substr( sanitize_key( $lang ), 0, 10 );
	}

	/**
	 * Language of the current request, '' when no multilingual plugin filters it.
	 */
	public static function current_lang(): string {
		$lang = '';
		if ( function_exists( 'pll_current_language' ) ) {
			$lang = (string) pll_current_language( 'slug' );
		} elseif ( has_filter( 'wpml_current_language' ) ) {
			$lang = (string) apply_filters( 'wpml_current_language', null );
		}
		$lang = (string) apply_filters( 'tllocs_current_lang', $lang );
		return substr( sanitize_key( $lang ), 0, 10 );
	}

	private static function clean_text( string $text ): string {
		return html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/* ---------------------------------------------------------------- search */

	/**
	 * Live search. `q` is the corrected query when typo correction kicked in.
	 *
	 * @return array{items: list<array<string, string>>, total: int, q: ?string}
	 */
	public static function search( string $q, int $limit = 8 ): array {
		$limit = max( 1, min( 50, $limit ) );
		$lang  = self::current_lang();
		$key   = 'q|' . self::cache_ver() . '|' . $lang . '|' . $limit . '|' . Tllocs_Stats::normalize( $q );

		$cached = wp_cache_get( $key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$empty = array(
			'items' => array(),
			'total' => 0,
			'q'     => null,
		);

		$tokens = self::query_tokens( $q );
		if ( ! $tokens ) {
			return $empty;
		}

		$res = self::resolve( $tokens, $limit, $lang );

		$out = array(
			'items' => array(),
			'total' => $res['total'],
			'q'     => $res['q'],
		);
		foreach ( $res['rows'] as $row ) {
			$out['items'][] = self::present( (int) $row['doc_id'], (string) $row['title'], (string) $row['url'], $res['tokens'] );
		}

		wp_cache_set( $key, $out, self::CACHE_GROUP, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Ordered product IDs for a search results page.
	 *
	 * @return array{ids: list<int>, q: ?string}
	 */
	public static function ids( string $q, int $limit = 500 ): array {
		$tokens = self::query_tokens( $q );
		if ( ! $tokens ) {
			return array(
				'ids' => array(),
				'q'   => null,
			);
		}
		$res = self::resolve( $tokens, max( 1, $limit ), self::current_lang(), false );
		return array(
			'ids' => array_map( static fn( $row ) => (int) $row['doc_id'], $res['rows'] ),
			'q'   => $res['q'],
		);
	}

	/**
	 * Match, then fall back to typo correction when nothing matched.
	 *
	 * @param list<string> $tokens
	 * @return array{rows: list<array<string, string>>, total: int, q: ?string, tokens: list<string>}
	 */
	private static function resolve( array $tokens, int $limit, string $lang, bool $count = true ): array {
		$hit = self::match( $tokens, $limit, $lang, $count );
		if ( $hit['rows'] || ! Tllocs_Settings::fuzzy() ) {
			return $hit + array(
				'q'      => null,
				'tokens' => $tokens,
			);
		}

		$fixed = self::correct( $tokens );
		if ( null === $fixed ) {
			return $hit + array(
				'q'      => null,
				'tokens' => $tokens,
			);
		}

		$hit = self::match( $fixed, $limit, $lang, $count );
		if ( ! $hit['rows'] ) {
			return $hit + array(
				'q'      => null,
				'tokens' => $tokens,
			);
		}
		return $hit + array(
			'q'      => implode( ' ', $fixed ),
			'tokens' => $fixed,
		);
	}

	/**
	 * Ranked match of all tokens (AND). Each token contributes its best field weight;
	 * ties go to best sellers, then newest products.
	 *
	 * @param list<string> $tokens
	 * @return array{rows: list<array<string, string>>, total: int}
	 */
	private static function match( array $tokens, int $limit, string $lang, bool $count ): array {
		global $wpdb;

		$tok_tbl  = self::tokens_table_sql();
		$docs_tbl = self::docs_table_sql();

		$weight = '('
			. 'CASE field WHEN %d THEN 20 WHEN %d THEN 15 WHEN %d THEN 6 WHEN %d THEN 5 WHEN %d THEN 7 WHEN %d THEN 5 ELSE 3 END'
			. ' * CASE WHEN token = %s THEN 2 ELSE 1 END'
			. ' + CASE WHEN field = %d AND pos = 0 THEN 10 ELSE 0 END'
			. ' + CASE WHEN field = %d AND token = %s THEN 40 ELSE 0 END'
			. ')';

		$parts = array();
		$args  = array();
		foreach ( array_values( $tokens ) as $i => $tok ) {
			$parts[] = 'SELECT doc_id, ' . (int) $i . ' AS qi, MAX(' . $weight . ') AS sc FROM ' . $tok_tbl . ' WHERE token LIKE %s GROUP BY doc_id';
			array_push(
				$args,
				self::F_TITLE,
				self::F_SKU,
				self::F_CAT,
				self::F_TAG,
				self::F_BRAND,
				self::F_ATTR,
				$tok,
				self::F_TITLE,
				self::F_SKU,
				$tok,
				$wpdb->esc_like( $tok ) . '%'
			);
		}

		$inner = 'SELECT s.doc_id, SUM(s.sc) AS sc FROM (' . implode( ' UNION ALL ', $parts ) . ') s GROUP BY s.doc_id HAVING COUNT(DISTINCT s.qi) = %d';
		$args[] = count( $tokens );

		$lang_sql = '';
		if ( '' !== $lang ) {
			$lang_sql = ' AND d.lang IN (%s, %s)';
		}

		$sql = 'SELECT d.doc_id, d.title, d.url FROM (' . $inner . ') r JOIN ' . $docs_tbl . ' d ON d.doc_id = r.doc_id WHERE 1=1' . $lang_sql
			. ' ORDER BY r.sc DESC, d.sales DESC, d.doc_id DESC LIMIT %d';

		$sel_args = $args;
		if ( '' !== $lang ) {
			array_push( $sel_args, '', $lang );
		}
		$sel_args[] = $limit;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $sel_args ), ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();

		$total = count( $rows );
		if ( $count && $total >= $limit ) {
			$csql     = 'SELECT COUNT(*) FROM (' . $inner . ') r JOIN ' . $docs_tbl . ' d ON d.doc_id = r.doc_id WHERE 1=1' . $lang_sql;
			$cnt_args = $args;
			if ( '' !== $lang ) {
				array_push( $cnt_args, '', $lang );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$total = max( $total, (int) $wpdb->get_var( $wpdb->prepare( $csql, $cnt_args ) ) );
		}

		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Replace tokens that match nothing with the nearest indexed term
	 * (edit distance 1, or 2 from seven characters). Null when nothing can be fixed.
	 *
	 * @param list<string> $tokens
	 * @return list<string>|null
	 */
	private static function correct( array $tokens ): ?array {
		global $wpdb;
		$tok_tbl = self::tokens_table_sql();
		$changed = false;
		$out     = array();

		foreach ( $tokens as $tok ) {
			$len = self::token_len( $tok );
			if ( $len < 4 ) {
				$out[] = $tok;
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . $tok_tbl . ' WHERE token LIKE %s LIMIT 1', $wpdb->esc_like( $tok ) . '%' ) );
			if ( $exists ) {
				$out[] = $tok;
				continue;
			}

			$best = self::nearest( $tok, $len );
			if ( null === $best ) {
				return null;
			}
			$out[]   = $best;
			$changed = true;
		}

		return $changed ? $out : null;
	}

	private static function nearest( string $tok, int $len ): ?string {
		global $wpdb;
		$tok_tbl = self::tokens_table_sql();
		$max     = $len >= 7 ? 2 : 1;
		$first   = function_exists( 'mb_substr' ) ? mb_substr( $tok, 0, 1, 'UTF-8' ) : substr( $tok, 0, 1 );

		$sql = 'SELECT DISTINCT token FROM ' . $tok_tbl . ' WHERE token LIKE %s AND CHAR_LENGTH(token) BETWEEN %d AND %d LIMIT 3000';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$cands = $wpdb->get_col( $wpdb->prepare( $sql, $wpdb->esc_like( $first ) . '%', $len - 1, $len + 1 ) );
		$best  = self::pick_nearest( $tok, is_array( $cands ) ? $cands : array(), $max );
		if ( null !== $best ) {
			return $best;
		}

		// The first letter itself may be the typo: same length, any first letter.
		$sql = 'SELECT DISTINCT token FROM ' . $tok_tbl . ' WHERE CHAR_LENGTH(token) = %d AND token LIKE %s LIMIT 3000';
		$rest = function_exists( 'mb_substr' ) ? mb_substr( $tok, 1, 1, 'UTF-8' ) : substr( $tok, 1, 1 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$cands = $wpdb->get_col( $wpdb->prepare( $sql, $len, '_' . $wpdb->esc_like( $rest ) . '%' ) );
		return self::pick_nearest( $tok, is_array( $cands ) ? $cands : array(), 1 );
	}

	/**
	 * @param list<string> $cands
	 */
	private static function pick_nearest( string $tok, array $cands, int $max ): ?string {
		$best      = null;
		$best_dist = $max + 1;
		foreach ( $cands as $cand ) {
			$cand = (string) $cand;
			if ( $cand === $tok ) {
				continue;
			}
			$dist = levenshtein( $tok, $cand );
			if ( $dist < $best_dist || ( $dist === $best_dist && null !== $best && strlen( $cand ) === strlen( $tok ) && strlen( $best ) !== strlen( $tok ) ) ) {
				$best_dist = $dist;
				$best      = $cand;
			}
		}
		return $best;
	}

	/* -------------------------------------------------------------- present */

	/**
	 * Title and URL come from the index. Image, price, category, SKU are read live for the few hits shown.
	 *
	 * @param list<string> $tokens Query tokens, to decide whether the SKU is worth showing.
	 * @return array<string, string>
	 */
	private static function present( int $id, string $title, string $url, array $tokens ): array {
		$item = array(
			't' => $title,
			'u' => $url,
		);

		if ( ! function_exists( 'wc_get_product' ) ) {
			return $item;
		}

		$product = wc_get_product( $id );
		if ( ! $product ) {
			return $item;
		}

		$image_id = (int) $product->get_image_id();
		if ( $image_id ) {
			$src = wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' );
			if ( ! is_string( $src ) || '' === $src ) {
				$src = wp_get_attachment_image_url( $image_id, 'thumbnail' );
			}
			if ( is_string( $src ) && wp_http_validate_url( $src ) ) {
				$item['i'] = $src;
			}
		}

		foreach ( self::price_fields( $product ) as $key => $value ) {
			$item[ $key ] = $value;
		}

		$cat = self::primary_category( $id );
		if ( '' !== $cat ) {
			$item['c'] = $cat;
		}

		$sku = self::matched_sku( $product, $tokens );
		if ( '' !== $sku ) {
			$item['k'] = $sku;
		}

		return $item;
	}

	private static function primary_category( int $id ): string {
		$terms = get_the_terms( $id, 'product_cat' );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return '';
		}
		// Deepest assigned category reads best ("Chairs" rather than "Furniture").
		$best  = null;
		$depth = -1;
		foreach ( $terms as $term ) {
			if ( 'uncategorized' === $term->slug ) {
				continue;
			}
			$d = count( get_ancestors( (int) $term->term_id, 'product_cat', 'taxonomy' ) );
			if ( $d > $depth ) {
				$depth = $d;
				$best  = $term;
			}
		}
		return $best ? self::clean_text( (string) $best->name ) : '';
	}

	/**
	 * The SKU (parent or variation) the visitor is typing, or '' when the match came from elsewhere.
	 *
	 * @param WC_Product   $product Loaded product.
	 * @param list<string> $tokens  Query tokens.
	 */
	private static function matched_sku( $product, array $tokens ): string {
		$skus = array( (string) $product->get_sku() );
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $vid ) {
				$skus[] = (string) get_post_meta( (int) $vid, '_sku', true );
			}
		}
		foreach ( $skus as $sku ) {
			$sku = trim( $sku );
			if ( '' === $sku ) {
				continue;
			}
			$norm = strtolower( remove_accents( $sku ) );
			$flat = (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', $norm );
			foreach ( $tokens as $tok ) {
				if ( str_starts_with( $flat, $tok ) || str_starts_with( $norm, $tok ) ) {
					return $sku;
				}
				foreach ( self::tokens( $sku ) as $part ) {
					if ( str_starts_with( $part, $tok ) ) {
						return $sku;
					}
				}
			}
		}
		return '';
	}

	/**
	 * Plain prices for the result row. `r` is the regular price when the product is on sale.
	 *
	 * @param WC_Product $product Product already loaded for this hit.
	 * @return array{p?:string,r?:string}
	 */
	private static function price_fields( $product ): array {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_price' ) ) {
			return array();
		}

		if ( $product->is_type( 'variable' ) ) {
			$min = $product->get_variation_price( 'min', true );
			$max = $product->get_variation_price( 'max', true );
			if ( '' === (string) $min ) {
				return array();
			}
			$label = self::money( $min );
			if ( '' !== (string) $max && (string) $min !== (string) $max ) {
				$high = self::money( $max );
				if ( '' !== $high ) {
					$label .= ' – ' . $high;
				}
			}
			return '' === $label ? array() : array( 'p' => $label );
		}

		if ( $product->is_type( 'grouped' ) ) {
			$label = self::plain_html( (string) $product->get_price_html() );
			return '' === $label ? array() : array( 'p' => $label );
		}

		if ( '' === (string) $product->get_price() || ! function_exists( 'wc_get_price_to_display' ) ) {
			return array();
		}

		$current = self::money( wc_get_price_to_display( $product ) );
		if ( '' === $current ) {
			return array();
		}

		$out = array( 'p' => $current );
		if ( $product->is_on_sale() && '' !== (string) $product->get_regular_price() ) {
			$regular = wc_get_price_to_display(
				$product,
				array( 'price' => $product->get_regular_price() )
			);
			$was = self::money( $regular );
			if ( '' !== $was && $was !== $current ) {
				$out['r'] = $was;
			}
		}

		return $out;
	}

	/**
	 * @param float|int|string $amount Amount already adjusted for display tax.
	 */
	private static function money( $amount ): string {
		if ( ! function_exists( 'wc_price' ) || '' === (string) $amount ) {
			return '';
		}
		return self::plain_html( (string) wc_price( $amount ) );
	}

	private static function plain_html( string $html ): string {
		$html = (string) preg_replace( '/<span class="screen-reader-text">.*?<\/span>/is', '', $html );
		$text = wp_strip_all_tags( $html );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( "\xc2\xa0", ' ', $text );
		return (string) preg_replace( '/\s+/u', ' ', trim( $text ) );
	}

	/* ---------------------------------------------------------------- cache */

	private static function cache_ver(): string {
		$ver = wp_cache_get( 'ver', self::CACHE_GROUP );
		if ( ! is_string( $ver ) || '' === $ver ) {
			$ver = (string) microtime( true );
			wp_cache_set( 'ver', $ver, self::CACHE_GROUP );
		}
		return $ver;
	}

	public static function bump_cache(): void {
		wp_cache_set( 'ver', (string) microtime( true ), self::CACHE_GROUP );
	}

	/* -------------------------------------------------------------- status */

	/**
	 * @return array{docs: int, tokens: int, at: int}
	 */
	public static function status(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$docs = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::docs_table_sql() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$tokens = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::tokens_table_sql() );
		return array(
			'docs'   => $docs,
			'tokens' => $tokens,
			'at'     => (int) get_option( self::INDEXED_AT, 0 ),
		);
	}

	/* -------------------------------------------------------------- tokens */

	/**
	 * Query tokens: drop stopwords, keep the order typed.
	 *
	 * @return list<string>
	 */
	public static function query_tokens( string $text ): array {
		$tokens    = self::tokens( $text );
		$stopwords = self::stopwords();
		$kept      = array_values(
			array_filter(
				$tokens,
				static function ( $tok ) use ( $stopwords ) {
					return ! isset( $stopwords[ $tok ] );
				}
			)
		);
		/**
		 * Filter how many words of a query are searched (each one is a sub-query). Default 6.
		 *
		 * @param int $max Maximum number of words.
		 */
		$max = max( 1, (int) apply_filters( 'tllocs_max_query_tokens', 6 ) );
		return array_slice( $kept ? $kept : $tokens, 0, $max );
	}

	/**
	 * @return array<string, true>
	 */
	private static function stopwords(): array {
		$list = apply_filters(
			'tllocs_stopwords',
			array( 'le', 'la', 'les', 'de', 'des', 'du', 'un', 'une', 'et', 'en', 'au', 'the', 'and', 'or', 'of', 'to', 'for', 'in', 'on' )
		);
		$out  = array();
		foreach ( (array) $list as $word ) {
			$word = (string) $word;
			if ( '' !== $word ) {
				$out[ $word ] = true;
			}
		}
		return $out;
	}

	/**
	 * @return list<string>
	 */
	public static function tokens( string $text ): array {
		return array_values( array_unique( self::positioned_tokens( $text, 0 ) ) );
	}

	/**
	 * Tokens keyed by word position (0 = first word). `$limit` 0 keeps everything.
	 *
	 * @return array<int, string>
	 */
	private static function positioned_tokens( string $text, int $limit ): array {
		$text = remove_accents( $text );
		$text = strtolower( $text );
		$text = (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text );
		$raw  = preg_split( '/\s+/u', trim( $text ) );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		$pos = 0;
		foreach ( $raw as $w ) {
			$len = self::token_len( $w );
			if ( $len >= 2 && $len <= 64 ) {
				$out[ $pos ] = $w;
				++$pos;
				if ( $limit > 0 && $pos >= $limit ) {
					break;
				}
			}
		}
		return $out;
	}

	private static function token_len( string $w ): int {
		return function_exists( 'mb_strlen' ) ? (int) mb_strlen( $w, 'UTF-8' ) : strlen( $w );
	}
}
