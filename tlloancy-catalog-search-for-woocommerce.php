<?php
/**
 * Plugin Name: tlloancy Catalog Search for WooCommerce
 * Description: Lightweight WooCommerce product search. Inverted index, ranked results, typo correction, discreet overlay, search-term stats.
 * Version: 1.2.1
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Author: tlloancy
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: tlloancy-catalog-search-for-woocommerce
 * Domain Path: /languages
 *
 * @package Tllocs
 */

defined( 'ABSPATH' ) || exit;

define( 'TLLOCS_VER', '1.2.1' );
define( 'TLLOCS_DB', '3' );
define( 'TLLOCS_DIR', plugin_dir_path( __FILE__ ) );
define( 'TLLOCS_URL', plugin_dir_url( __FILE__ ) );

require_once TLLOCS_DIR . 'includes/class-index.php';
require_once TLLOCS_DIR . 'includes/class-rest.php';
require_once TLLOCS_DIR . 'includes/class-stats.php';
require_once TLLOCS_DIR . 'includes/class-settings.php';
require_once TLLOCS_DIR . 'includes/class-query.php';

/**
 * WooCommerce is loaded and usable.
 */
function tllocs_woo_ready(): bool {
	return class_exists( 'WooCommerce' );
}

/**
 * Create tables, stamp schema, queue a rebuild. One site only.
 */
function tllocs_activate_site(): void {
	Tllocs_Stats::install();
	Tllocs_Index::install();
	update_option( 'tllocs_db', TLLOCS_DB, false );
	Tllocs_Index::queue_rebuild();
}

/**
 * @param bool $network_wide Whether the plugin is network-activated.
 */
function tllocs_activate( $network_wide ): void {
	if ( is_multisite() && $network_wide ) {
		$ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
		foreach ( $ids as $id ) {
			switch_to_blog( (int) $id );
			tllocs_activate_site();
			restore_current_blog();
		}
		return;
	}
	tllocs_activate_site();
}

register_activation_hook( __FILE__, 'tllocs_activate' );

register_deactivation_hook( __FILE__, static function () {
	$timestamp = wp_next_scheduled( Tllocs_Index::REBUILD_HOOK );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, Tllocs_Index::REBUILD_HOOK );
	}
} );

add_action(
	'wp_initialize_site',
	static function ( $site ) {
		if ( ! $site instanceof WP_Site ) {
			return;
		}
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( __FILE__ ) ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		tllocs_activate_site();
		restore_current_blog();
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( TLLOCS_DB !== (string) get_option( 'tllocs_db' ) ) {
			tllocs_activate_site();
		}
	}
);

Tllocs_Settings::boot();
Tllocs_Query::boot();

add_action(
	'admin_notices',
	static function () {
		if ( tllocs_woo_ready() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'Catalog Search for WooCommerce needs WooCommerce. Activate WooCommerce to index products.', 'tlloancy-catalog-search-for-woocommerce' );
		echo '</p></div>';
	}
);

add_action(
	'admin_init',
	static function () {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			'tlloancy Catalog Search for WooCommerce',
			'<p>' . esc_html__( 'When search-term statistics are enabled, Catalog Search for WooCommerce stores normalized queries and counters in the WordPress database. A random UUID cookie (tllocs_vid, 30 days, HttpOnly) is set only to deduplicate counts. No IP address and no WordPress account are stored with a query.', 'tlloancy-catalog-search-for-woocommerce' ) . '</p>'
		);
	}
);

add_action(
	'init',
	static function () {
		add_shortcode( 'tllocs_search', 'tllocs_markup' );
		register_block_type( TLLOCS_DIR . 'blocks/search' );
		wp_set_script_translations(
			'tllocs-loupe-editor-script',
			'tlloancy-catalog-search-for-woocommerce',
			TLLOCS_DIR . 'languages'
		);
	}
);

add_action( 'rest_api_init', array( 'Tllocs_Rest', 'register' ) );

/* ------------------------------------------------------------ freshness */

/**
 * Queue a product for reindex, skipping revisions and autosaves.
 *
 * @param int|mixed $post_id Product ID.
 */
function tllocs_touch_product( $post_id ): void {
	$post_id = (int) $post_id;
	if ( ! tllocs_woo_ready() || $post_id <= 0 ) {
		return;
	}
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	Tllocs_Index::touch( $post_id );
}

/**
 * Queue the parent of a variation.
 *
 * @param int|mixed $variation_id Variation ID.
 */
function tllocs_touch_variation_parent( $variation_id ): void {
	$variation_id = (int) $variation_id;
	if ( ! tllocs_woo_ready() || $variation_id <= 0 ) {
		return;
	}
	if ( wp_is_post_revision( $variation_id ) || wp_is_post_autosave( $variation_id ) ) {
		return;
	}
	$parent = (int) wp_get_post_parent_id( $variation_id );
	if ( $parent ) {
		Tllocs_Index::touch( $parent );
	}
}

// Admin editor, REST, WP-CLI, CSV import, stock changes from orders: all end up here.
add_action( 'save_post_product', 'tllocs_touch_product', 20 );
add_action( 'woocommerce_new_product', 'tllocs_touch_product', 20 );
add_action( 'woocommerce_update_product', 'tllocs_touch_product', 20 );
add_action( 'woocommerce_product_set_stock_status', 'tllocs_touch_product', 20 );
add_action( 'woocommerce_product_set_visibility', 'tllocs_touch_product', 20 );

add_action( 'save_post_product_variation', 'tllocs_touch_variation_parent', 20 );
add_action( 'woocommerce_new_product_variation', 'tllocs_touch_variation_parent', 20 );
add_action( 'woocommerce_update_product_variation', 'tllocs_touch_variation_parent', 20 );
add_action( 'woocommerce_variation_set_stock_status', 'tllocs_touch_variation_parent', 20 );

add_action(
	'deleted_post',
	static function ( $post_id, $post ) {
		if ( ! tllocs_woo_ready() || ! $post ) {
			return;
		}
		if ( 'product' === $post->post_type ) {
			Tllocs_Index::remove( (int) $post_id );
			return;
		}
		if ( 'product_variation' === $post->post_type ) {
			$parent = (int) $post->post_parent;
			if ( $parent ) {
				Tllocs_Index::touch( $parent );
			}
		}
	},
	10,
	2
);

/**
 * A renamed or deleted category, tag, brand or attribute term changes many documents: full rebuild.
 *
 * @param int|mixed    $term_id  Term ID.
 * @param int|mixed    $tt_id    Term taxonomy ID.
 * @param string|mixed $taxonomy Taxonomy.
 */
function tllocs_term_changed( $term_id, $tt_id, $taxonomy ): void {
	$taxonomy = (string) $taxonomy;
	if ( in_array( $taxonomy, array( 'product_cat', 'product_tag', 'product_brand' ), true ) || str_starts_with( $taxonomy, 'pa_' ) ) {
		Tllocs_Index::queue_rebuild( 60 );
	}
}
add_action( 'edited_term', 'tllocs_term_changed', 10, 3 );
add_action( 'delete_term', 'tllocs_term_changed', 10, 3 );

add_action( Tllocs_Index::REBUILD_HOOK, array( 'Tllocs_Index', 'rebuild' ) );

/* --------------------------------------------------------------- assets */

add_action( 'wp_enqueue_scripts', 'tllocs_register_assets' );

add_action(
	'wp_enqueue_scripts',
	static function () {
		$post = get_post();
		if ( ! $post ) {
			return;
		}
		if ( has_block( 'tllocs/loupe', $post ) || has_shortcode( (string) $post->post_content, 'tllocs_search' ) ) {
			tllocs_enqueue_assets();
		}
	},
	20
);

/**
 * Register front assets (not printed until enqueue).
 */
function tllocs_register_assets(): void {
	$css     = TLLOCS_DIR . 'public/search.css';
	$js      = TLLOCS_DIR . 'public/search.js';
	$css_ver = is_readable( $css ) ? (string) filemtime( $css ) : TLLOCS_VER;
	$js_ver  = is_readable( $js ) ? (string) filemtime( $js ) : TLLOCS_VER;

	wp_register_style(
		'tlloancy-catalog-search-for-woocommerce',
		TLLOCS_URL . 'public/search.css',
		array(),
		$css_ver
	);
	wp_register_script(
		'tlloancy-catalog-search-for-woocommerce',
		TLLOCS_URL . 'public/search.js',
		array(),
		$js_ver,
		true
	);

	wp_localize_script(
		'tlloancy-catalog-search-for-woocommerce',
		'tllocsSearch',
		array(
			'rest'    => esc_url_raw( rest_url( 'tllocs/v1/q' ) ),
			'stat'    => esc_url_raw( rest_url( 'tllocs/v1/stat' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'stats'   => Tllocs_Stats::enabled(),
			'mode'    => Tllocs_Settings::mode(),
			'recent'  => Tllocs_Settings::recent(),
			'results' => esc_url_raw( home_url( '/' ) ),
			'i18n'    => array(
				'placeholder' => __( 'Search products…', 'tlloancy-catalog-search-for-woocommerce' ),
				'empty'       => __( 'No products.', 'tlloancy-catalog-search-for-woocommerce' ),
				'close'       => __( 'Close search', 'tlloancy-catalog-search-for-woocommerce' ),
				'open'        => __( 'Search', 'tlloancy-catalog-search-for-woocommerce' ),
				/* translators: %d: number of matching products. */
				'all'         => __( 'See all %d results', 'tlloancy-catalog-search-for-woocommerce' ),
				/* translators: %s: corrected search query. */
				'showing'     => __( 'Results for “%s”', 'tlloancy-catalog-search-for-woocommerce' ),
				'recent'      => __( 'Recent searches', 'tlloancy-catalog-search-for-woocommerce' ),
				'clear'       => __( 'Clear', 'tlloancy-catalog-search-for-woocommerce' ),
				'results'     => __( 'Products', 'tlloancy-catalog-search-for-woocommerce' ),
			),
		)
	);
}

/**
 * Print front assets when the magnifier is on the page.
 */
function tllocs_enqueue_assets(): void {
	if ( ! wp_style_is( 'tlloancy-catalog-search-for-woocommerce', 'registered' ) ) {
		tllocs_register_assets();
	}
	wp_enqueue_style( 'tlloancy-catalog-search-for-woocommerce' );
	$color = Tllocs_Settings::overlay_color();
	if ( Tllocs_Settings::DEFAULT_COLOR !== $color ) {
		wp_add_inline_style(
			'tlloancy-catalog-search-for-woocommerce',
			'.tllocs-search-layer--overlay{background:' . esc_attr( $color ) . '}'
		);
	}
	wp_enqueue_script( 'tlloancy-catalog-search-for-woocommerce' );
}

/**
 * Root classes of the magnifier: layout comes from Settings.
 */
function tllocs_root_class(): string {
	return 'tllocs-search tllocs-search--' . Tllocs_Settings::layout();
}

/**
 * Shortcode output. The block goes through tllocs_markup_html() with its wrapper attributes.
 *
 * @return string
 */
function tllocs_markup() {
	return tllocs_markup_html( 'class="' . esc_attr( tllocs_root_class() ) . '"' );
}

/**
 * Magnifier markup.
 *
 * @param string $wrapper_attr Escaped HTML attributes for the root element (class, style…).
 * @return string
 */
function tllocs_markup_html( string $wrapper_attr ): string {
	tllocs_enqueue_assets();

	static $instance = 0;
	++$instance;
	$panel_id = 'tllocs-search-panel-' . $instance;

	ob_start();
	?>
	<div <?php echo $wrapper_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by get_block_wrapper_attributes() or esc_attr(). ?>>
		<button type="button" class="tllocs-search__btn" aria-expanded="false" aria-controls="<?php echo esc_attr( $panel_id ); ?>">
			<span class="screen-reader-text"><?php echo esc_html__( 'Search', 'tlloancy-catalog-search-for-woocommerce' ); ?></span>
			<svg class="tllocs-search__ico" width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
				<circle cx="11" cy="11" r="6.25" stroke="currentColor" stroke-width="1.6"/>
				<path d="M16.2 16.2 21 21" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
			</svg>
		</button>
	</div>
	<?php
	return (string) ob_get_clean();
}
