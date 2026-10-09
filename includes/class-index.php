<?php
/**
 * Inverted index on two dedicated tables (docs + tokens).
 *
 * @package Tllocs
 */

defined( 'ABSPATH' ) || exit;

final class Tllocs_Index {

	const REBUILD_HOOK  = 'tllocs_rebuild_event';
	const BATCH_SIZE    = 500;
	const CANDIDATE_CAP = 500;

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
				PRIMARY KEY  (doc_id)
			) {$cs};"
		);

		dbDelta(
			"CREATE TABLE {$tok} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				doc_id bigint(20) unsigned NOT NULL,
				token varchar(64) NOT NULL,
				PRIMARY KEY  (id),
				KEY token (token),
				KEY doc_id (doc_id)
			) {$cs};"
		);
	}

	public static function queue_rebuild(): void {
		if ( ! wp_next_scheduled( self::REBUILD_HOOK ) ) {
			wp_schedule_single_event( time() + 30, self::REBUILD_HOOK );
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

		if ( in_array( $product->get_catalog_visibility(), array( 'hidden', 'catalog' ), true ) ) {
			return false;
		}

		if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) && ! $product->is_in_stock() ) {
			return false;
		}

		return true;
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
		self::remove( $id );
		self::index_batch( array( $id ), self::docs_table_sql(), self::tokens_table_sql() );
	}

	/**
	 * Remove one document and its tokens.
	 */
	public static function remove( int $id ): void {
		global $wpdb;
		$id = (int) $id;
		if ( $id <= 0 ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::docs_table(), array( 'doc_id' => $id ), array( '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::tokens_table(), array( 'doc_id' => $id ), array( '%d' ) );
	}

	/**
	 * Full rebuild in paged batches. Search is empty until the first batch lands.
	 */
	public static function rebuild(): void {
		global $wpdb;
		$docs_tbl = self::docs_table();
		$tok_tbl  = self::tokens_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $docs_tbl ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $tok_tbl ) );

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
			self::index_batch( $ids, self::docs_table_sql(), self::tokens_table_sql() );
			++$page;
		} while ( count( $ids ) === self::BATCH_SIZE );
	}

	/**
	 * @param list<int> $ids
	 */
	private static function index_batch( array $ids, string $docs_tbl, string $tok_tbl ): void {
		global $wpdb;

		$doc_rows = array();
		$doc_args = array();
		$tok_rows = array();
		$tok_args = array();

		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( ! self::is_searchable( $id ) ) {
				continue;
			}

			$title = html_entity_decode(
				wp_strip_all_tags( (string) get_the_title( $id ) ),
				ENT_QUOTES | ENT_HTML5,
				'UTF-8'
			);
			$blob = $title . ' ' . (string) get_post_meta( $id, '_sku', true );

			if ( function_exists( 'wc_get_product' ) ) {
				$product = wc_get_product( $id );
				if ( $product && $product->is_type( 'variable' ) ) {
					foreach ( $product->get_children() as $vid ) {
						$blob .= ' ' . (string) get_post_meta( (int) $vid, '_sku', true );
					}
				}
			}

			$terms = get_the_terms( $id, 'product_cat' );
			if ( $terms && ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$blob .= ' ' . $term->name;
				}
			}

			$permalink = (string) get_permalink( $id );
			if ( ! $permalink || ! wp_http_validate_url( $permalink ) ) {
				continue;
			}

			$doc_rows[] = '(%d, %s, %s)';
			array_push( $doc_args, $id, $title, $permalink );

			foreach ( self::tokens( $blob ) as $tok ) {
				$tok_rows[] = '(%d, %s)';
				array_push( $tok_args, $id, $tok );
			}
		}

		if ( $doc_rows ) {
			$sql = 'INSERT INTO ' . $docs_tbl . ' (doc_id, title, url) VALUES ' . implode( ', ', $doc_rows );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( $wpdb->prepare( $sql, $doc_args ) );
		}

		if ( $tok_rows ) {
			$sql = 'INSERT INTO ' . $tok_tbl . ' (doc_id, token) VALUES ' . implode( ', ', $tok_rows );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( $wpdb->prepare( $sql, $tok_args ) );
		}
	}

	/**
	 * @return list<array{t:string,u:string,i?:string,p?:string,r?:string}>
	 */
	public static function search( string $q, int $limit = 8 ): array {
		global $wpdb;
		$q = trim( $q );
		if ( '' === $q ) {
			return array();
		}

		$tokens = self::query_tokens( $q );
		if ( ! $tokens ) {
			return array();
		}

		$tok_tbl  = self::tokens_table_sql();
		$docs_tbl = self::docs_table_sql();

		$candidates = null;

		foreach ( $tokens as $tok ) {
			$like = $wpdb->esc_like( $tok ) . '%';

			if ( null === $candidates ) {
				$sql = 'SELECT DISTINCT doc_id FROM ' . $tok_tbl . ' WHERE token LIKE %s LIMIT %d';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$rows       = $wpdb->get_col( $wpdb->prepare( $sql, $like, self::CANDIDATE_CAP ) );
				$candidates = array_map( 'intval', $rows );
			} else {
				if ( ! $candidates ) {
					break;
				}
				$placeholders = implode( ', ', array_fill( 0, count( $candidates ), '%d' ) );
				$sql          = 'SELECT DISTINCT doc_id FROM ' . $tok_tbl . ' WHERE token LIKE %s AND doc_id IN (' . $placeholders . ')';
				$args         = array_merge( array( $like ), $candidates );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$rows       = $wpdb->get_col( $wpdb->prepare( $sql, $args ) );
				$candidates = array_map( 'intval', $rows );
			}

			if ( ! $candidates ) {
				return array();
			}
		}

		if ( ! $candidates ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $candidates ), '%d' ) );
		$sql          = 'SELECT doc_id, title, url FROM ' . $docs_tbl . ' WHERE doc_id IN (' . $placeholders . ')';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $candidates ), ARRAY_A );

		$scored = array();
		foreach ( (array) $rows as $row ) {
			$url = (string) $row['url'];
			if ( ! wp_http_validate_url( $url ) ) {
				continue;
			}
			$scored[] = array(
				'id'    => (int) $row['doc_id'],
				't'     => (string) $row['title'],
				'u'     => $url,
				'score' => self::score( (string) $row['title'], $tokens ),
			);
		}

		usort(
			$scored,
			static function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);

		$out = array();
		foreach ( array_slice( $scored, 0, $limit ) as $row ) {
			$out[] = self::present( (int) $row['id'], (string) $row['t'], (string) $row['u'] );
		}

		return $out;
	}

	/**
	 * Title and URL come from the index. Image and price are read live for the few hits shown.
	 *
	 * @return array{t:string,u:string,i?:string,p?:string,r?:string}
	 */
	private static function present( int $id, string $title, string $url ): array {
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

		return $item;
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

	/**
	 * @param list<string> $tokens
	 */
	private static function score( string $title, array $tokens ): int {
		$hay   = self::tokens( $title );
		$score = 0;
		foreach ( $tokens as $tok ) {
			foreach ( $hay as $word ) {
				if ( $word === $tok ) {
					$score += 3;
					break;
				}
				if ( str_starts_with( $word, $tok ) ) {
					$score += 1;
					break;
				}
			}
		}
		return $score;
	}

	/**
	 * Query tokens: drop stopwords, longest first (rarer prefixes before CANDIDATE_CAP).
	 *
	 * @return list<string>
	 */
	public static function query_tokens( string $text ): array {
		$tokens    = self::tokens( $text );
		$stopwords = self::stopwords();
		$tokens    = array_values(
			array_filter(
				$tokens,
				static function ( $tok ) use ( $stopwords ) {
					return ! isset( $stopwords[ $tok ] );
				}
			)
		);
		if ( ! $tokens ) {
			$tokens = self::tokens( $text );
		}
		usort(
			$tokens,
			static function ( $a, $b ) {
				return self::token_len( $b ) <=> self::token_len( $a );
			}
		);
		return $tokens;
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
		$text = remove_accents( $text );
		$text = strtolower( $text );
		$text = (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text );
		$raw  = preg_split( '/\s+/u', trim( $text ) );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $w ) {
			$len = self::token_len( $w );
			if ( $len >= 2 && $len <= 64 ) {
				$out[] = $w;
			}
		}
		return array_values( array_unique( $out ) );
	}

	private static function token_len( string $w ): int {
		return function_exists( 'mb_strlen' ) ? (int) mb_strlen( $w, 'UTF-8' ) : strlen( $w );
	}
}
