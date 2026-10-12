<?php
/**
 * Settings: display, search behavior, index status, stats.
 *
 * @package Tllocs
 */

defined( 'ABSPATH' ) || exit;

final class Tllocs_Settings {

	const OPTION = 'tllocs_layout';
	const MODE   = 'tllocs_mode';
	const COLOR  = 'tllocs_overlay_color';
	const LIMIT  = 'tllocs_limit';
	const FIELDS = 'tllocs_fields';
	const FUZZY  = 'tllocs_fuzzy';
	const RECENT = 'tllocs_recent';
	const CORE   = 'tllocs_core_search';

	const PAGE = 'tlloancy-catalog-search-for-woocommerce';

	const DEFAULT_COLOR  = '#2a241ca6';
	const DEFAULT_LIMIT  = 8;
	const DEFAULT_FIELDS = array( 'tag', 'brand' );

	public static function boot(): void {
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'admin_assets' ) );
		add_action( 'admin_post_tllocs_rebuild', array( self::class, 'handle_rebuild' ) );
		add_action( 'update_option_' . self::FIELDS, array( self::class, 'fields_changed' ), 10, 2 );
		add_action( 'add_option_' . self::FIELDS, array( self::class, 'fields_added' ) );
	}

	public static function admin_assets( string $hook ): void {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_script(
			self::PAGE . '-admin',
			TLLOCS_URL . 'public/admin-settings.js',
			array(),
			TLLOCS_VER,
			true
		);
		wp_add_inline_style(
			'common',
			'.tllocs-admin .form-table th{width:220px}'
			. '.tllocs-admin .tllocs-swatch{display:inline-block;width:24px;height:24px;vertical-align:middle;margin-left:8px;border:1px solid #c3c4c7;border-radius:3px}'
			. '.tllocs-admin #tllocs-color{font-family:Consolas,Monaco,monospace}'
			. '.tllocs-admin .tllocs-status{display:flex;flex-wrap:wrap;gap:1rem 2.5rem;margin:0 0 1rem}'
			. '.tllocs-admin .tllocs-status dt{margin:0;color:#50575e;font-size:12px;text-transform:uppercase;letter-spacing:.02em}'
			. '.tllocs-admin .tllocs-status dd{margin:.15rem 0 0;font-size:1.3em;font-weight:600;color:#1d2327}'
			. '.tllocs-admin .tllocs-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:1.5rem;margin-top:1rem}'
			. '.tllocs-admin .tllocs-stats h3{margin:0 0 .5rem}'
			. '.tllocs-admin .tllocs-stats td:not(:first-child),.tllocs-admin .tllocs-stats th:not(:first-child){text-align:right;width:6em}'
		);
	}

	/* ----------------------------------------------------------- getters */

	public static function layout(): string {
		$layout = get_option( self::OPTION, 'vertical' );
		return 'horizontal' === $layout ? 'horizontal' : 'vertical';
	}

	public static function mode(): string {
		$mode = get_option( self::MODE, 'overlay' );
		return 'popover' === $mode ? 'popover' : 'overlay';
	}

	public static function overlay_color(): string {
		$color = (string) get_option( self::COLOR, self::DEFAULT_COLOR );
		return self::is_hex8( $color ) ? $color : self::DEFAULT_COLOR;
	}

	public static function limit(): int {
		$n = (int) get_option( self::LIMIT, self::DEFAULT_LIMIT );
		return max( 4, min( 20, $n ?: self::DEFAULT_LIMIT ) );
	}

	/**
	 * Optional indexed fields: tag, brand, attr, desc.
	 *
	 * @return list<string>
	 */
	public static function fields(): array {
		$raw = get_option( self::FIELDS, null );
		if ( null === $raw ) {
			return self::DEFAULT_FIELDS;
		}
		return self::sanitize_fields( $raw );
	}

	public static function fuzzy(): bool {
		return '0' !== (string) get_option( self::FUZZY, '1' );
	}

	public static function recent(): bool {
		return '0' !== (string) get_option( self::RECENT, '1' );
	}

	public static function core_search(): bool {
		return '0' !== (string) get_option( self::CORE, '1' );
	}

	private static function is_hex8( string $value ): bool {
		return (bool) preg_match( '/^#[0-9a-f]{8}$/i', $value );
	}

	/**
	 * @param mixed $raw Posted value.
	 * @return list<string>
	 */
	public static function sanitize_fields( $raw ): array {
		$allowed = array( 'tag', 'brand', 'attr', 'desc' );
		$out     = array();
		foreach ( (array) $raw as $key ) {
			$key = sanitize_key( (string) $key );
			if ( in_array( $key, $allowed, true ) ) {
				$out[] = $key;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * @param mixed $value Posted value.
	 */
	public static function sanitize_flag( $value ): string {
		return '1' === (string) $value ? '1' : '0';
	}

	/* ------------------------------------------------------- registration */

	public static function register(): void {
		$flag = array(
			'type'              => 'string',
			'default'           => '1',
			'sanitize_callback' => array( self::class, 'sanitize_flag' ),
		);

		register_setting(
			'tllocs',
			self::OPTION,
			array(
				'type'              => 'string',
				'default'           => 'vertical',
				'sanitize_callback' => static fn( $value ) => 'horizontal' === $value ? 'horizontal' : 'vertical',
			)
		);
		register_setting(
			'tllocs',
			self::MODE,
			array(
				'type'              => 'string',
				'default'           => 'overlay',
				'sanitize_callback' => static fn( $value ) => 'popover' === $value ? 'popover' : 'overlay',
			)
		);
		register_setting(
			'tllocs',
			self::COLOR,
			array(
				'type'              => 'string',
				'default'           => self::DEFAULT_COLOR,
				'sanitize_callback' => static function ( $value ) {
					$value = strtolower( trim( (string) $value ) );
					return self::is_hex8( $value ) ? $value : self::DEFAULT_COLOR;
				},
			)
		);
		register_setting(
			'tllocs',
			self::LIMIT,
			array(
				'type'              => 'integer',
				'default'           => self::DEFAULT_LIMIT,
				'sanitize_callback' => static fn( $value ) => max( 4, min( 20, (int) $value ?: self::DEFAULT_LIMIT ) ),
			)
		);
		register_setting(
			'tllocs',
			self::FIELDS,
			array(
				'type'              => 'array',
				'default'           => self::DEFAULT_FIELDS,
				'sanitize_callback' => array( self::class, 'sanitize_fields' ),
			)
		);
		register_setting( 'tllocs', self::FUZZY, $flag );
		register_setting( 'tllocs', self::RECENT, $flag );
		register_setting( 'tllocs', self::CORE, $flag );
		register_setting(
			'tllocs',
			Tllocs_Stats::ENABLED,
			array(
				'type'              => 'string',
				'default'           => '0',
				'sanitize_callback' => array( self::class, 'sanitize_flag' ),
			)
		);

		add_settings_section(
			'tllocs_display',
			__( 'Display', 'tlloancy-catalog-search-for-woocommerce' ),
			static function () {
				echo '<p>' . esc_html__( 'How the magnifier sits in the page and how the panel opens.', 'tlloancy-catalog-search-for-woocommerce' ) . '</p>';
			},
			self::PAGE
		);
		add_settings_field( self::OPTION, __( 'Layout', 'tlloancy-catalog-search-for-woocommerce' ), array( self::class, 'field_layout' ), self::PAGE, 'tllocs_display' );
		add_settings_field( self::MODE, __( 'Opening', 'tlloancy-catalog-search-for-woocommerce' ), array( self::class, 'field_mode' ), self::PAGE, 'tllocs_display' );
		add_settings_field( self::COLOR, __( 'Backdrop color', 'tlloancy-catalog-search-for-woocommerce' ), array( self::class, 'field_color' ), self::PAGE, 'tllocs_display' );
		add_settings_field( self::LIMIT, __( 'Results shown', 'tlloancy-catalog-search-for-woocommerce' ), array( self::class, 'field_limit' ), self::PAGE, 'tllocs_display' );

		add_settings_section(
			'tllocs_search',
			__( 'Search', 'tlloancy-catalog-search-for-woocommerce' ),
			static function () {
				echo '<p>' . esc_html__( 'Title, SKU (parent and variations) and categories are always indexed. Results rank an exact SKU first, then exact title words, then words that start the title, then the other fields. Ties go to best sellers.', 'tlloancy-catalog-search-for-woocommerce' ) . '</p>';
			},
			self::PAGE
		);
		add_settings_field( self::FIELDS, __( 'Also search in', 'tlloancy-catalog-search-for-woocommerce' ), array( self::class, 'field_fields' ), self::PAGE, 'tllocs_search' );
		add_settings_field( self::FUZZY, __( 'Typos', 'tlloancy-catalog-search-for-woocommerce' ), array( self::class, 'field_fuzzy' ), self::PAGE, 'tllocs_search' );
		add_settings_field( self::RECENT, __( 'Recent searches', 'tlloancy-catalog-search-for-woocommerce' ), array( self::class, 'field_recent' ), self::PAGE, 'tllocs_search' );
		add_settings_field( self::CORE, __( 'Results page', 'tlloancy-catalog-search-for-woocommerce' ), array( self::class, 'field_core' ), self::PAGE, 'tllocs_search' );

		add_settings_section(
			'tllocs_stats',
			__( 'Statistics', 'tlloancy-catalog-search-for-woocommerce' ),
			'__return_false',
			self::PAGE
		);
		add_settings_field( Tllocs_Stats::ENABLED, __( 'Search terms', 'tlloancy-catalog-search-for-woocommerce' ), array( self::class, 'field_stats' ), self::PAGE, 'tllocs_stats' );
	}

	/**
	 * A change in indexed fields needs a rebuild.
	 *
	 * @param mixed $old Previous value.
	 * @param mixed $new New value.
	 */
	public static function fields_changed( $old, $new ): void {
		if ( self::sanitize_fields( $old ) !== self::sanitize_fields( $new ) ) {
			Tllocs_Index::queue_rebuild( 0 );
		}
	}

	public static function fields_added(): void {
		Tllocs_Index::queue_rebuild( 0 );
	}

	public static function handle_rebuild(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'tlloancy-catalog-search-for-woocommerce' ) );
		}
		check_admin_referer( 'tllocs_rebuild' );
		Tllocs_Index::queue_rebuild( 0 );
		spawn_cron();
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'tllocs' => 'queued' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	/* -------------------------------------------------------------- fields */

	private static function checkbox( string $name, bool $checked, string $label, string $value = '1' ): void {
		?>
		<label>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0">
			<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $checked ); ?>>
			<?php echo esc_html( $label ); ?>
		</label>
		<?php
	}

	public static function field_stats(): void {
		self::checkbox( Tllocs_Stats::ENABLED, Tllocs_Stats::enabled(), __( 'Record search terms (no IP, no account)', 'tlloancy-catalog-search-for-woocommerce' ) );
		echo '<p class="description">' . esc_html__( 'Only a commit is counted: Enter, a click on a result, or a query that stays without results. The same term from the same visitor counts once per 30 seconds.', 'tlloancy-catalog-search-for-woocommerce' ) . '</p>';
	}

	public static function field_fuzzy(): void {
		self::checkbox( self::FUZZY, self::fuzzy(), __( 'When nothing matches, try the closest indexed word (one letter off, two from seven letters)', 'tlloancy-catalog-search-for-woocommerce' ) );
		echo '<p class="description">' . esc_html__( 'The panel then says which spelling the results are for.', 'tlloancy-catalog-search-for-woocommerce' ) . '</p>';
	}

	public static function field_recent(): void {
		self::checkbox( self::RECENT, self::recent(), __( 'Show the visitor their last five searches when the field is empty', 'tlloancy-catalog-search-for-woocommerce' ) );
		echo '<p class="description">' . esc_html__( 'Kept in the browser only (localStorage). Nothing is sent to the server.', 'tlloancy-catalog-search-for-woocommerce' ) . '</p>';
	}

	public static function field_core(): void {
		self::checkbox( self::CORE, self::core_search(), __( 'Serve the WooCommerce product search results page from this index', 'tlloancy-catalog-search-for-woocommerce' ) );
		echo '<p class="description">' . esc_html__( 'Enter in the panel goes to the results page. With this on, that page lists the same products in the same order as the live suggestions, and typo correction applies there too. A sort chosen by the visitor (price, date…) is kept.', 'tlloancy-catalog-search-for-woocommerce' ) . '</p>';
	}

	public static function field_fields(): void {
		$current = self::fields();
		$name    = self::FIELDS . '[]';
		$options = array(
			'tag'   => __( 'Tags', 'tlloancy-catalog-search-for-woocommerce' ),
			'brand' => __( 'Brands', 'tlloancy-catalog-search-for-woocommerce' ),
			'attr'  => __( 'Attributes (color, size, material…)', 'tlloancy-catalog-search-for-woocommerce' ),
			'desc'  => __( 'Short description (first 60 words)', 'tlloancy-catalog-search-for-woocommerce' ),
		);
		echo '<fieldset>';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="">';
		foreach ( $options as $key => $label ) {
			?>
			<label style="display:block;margin-bottom:4px">
				<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $current, true ) ); ?>>
				<?php echo esc_html( $label ); ?>
			</label>
			<?php
		}
		echo '</fieldset>';
		echo '<p class="description">' . esc_html__( 'Saving a change here reindexes the catalog in the background. Fewer fields keep the index smaller and the matches tighter.', 'tlloancy-catalog-search-for-woocommerce' ) . '</p>';
	}

	public static function field_limit(): void {
		?>
		<input type="number" min="4" max="20" step="1" class="small-text" name="<?php echo esc_attr( self::LIMIT ); ?>" value="<?php echo esc_attr( (string) self::limit() ); ?>">
		<p class="description"><?php echo esc_html__( 'Suggestions listed in the panel (4 to 20). A link to the full results page follows when there are more.', 'tlloancy-catalog-search-for-woocommerce' ); ?></p>
		<?php
	}

	public static function menu(): void {
		add_options_page(
			__( 'Catalog Search for WooCommerce', 'tlloancy-catalog-search-for-woocommerce' ),
			__( 'Catalog Search for WooCommerce', 'tlloancy-catalog-search-for-woocommerce' ),
			'manage_options',
			self::PAGE,
			array( self::class, 'page' )
		);
	}

	public static function field_color(): void {
		$current = self::overlay_color();
		?>
		<input
			type="text"
			id="tllocs-color"
			name="<?php echo esc_attr( self::COLOR ); ?>"
			value="<?php echo esc_attr( $current ); ?>"
			pattern="#[0-9a-fA-F]{8}"
			maxlength="9"
			class="regular-text"
		>
		<span id="tllocs-color-preview" class="tllocs-swatch" style="background:<?php echo esc_attr( $current ); ?>;"></span>
		<p class="description">
			<?php echo esc_html__( '8-character hex (#RRGGBBAA) — the last two digits set opacity. Default: #2a241ca6.', 'tlloancy-catalog-search-for-woocommerce' ); ?>
		</p>
		<?php
	}

	public static function field_mode(): void {
		$current = self::mode();
		?>
		<fieldset>
			<label>
				<input type="radio" name="<?php echo esc_attr( self::MODE ); ?>" value="overlay" <?php checked( $current, 'overlay' ); ?>>
				<?php echo esc_html__( 'Overlay — dimmed backdrop, light text, centered field (default)', 'tlloancy-catalog-search-for-woocommerce' ); ?>
			</label>
			<br>
			<label>
				<input type="radio" name="<?php echo esc_attr( self::MODE ); ?>" value="popover" <?php checked( $current, 'popover' ); ?>>
				<?php echo esc_html__( 'Popover — under the magnifier, no backdrop', 'tlloancy-catalog-search-for-woocommerce' ); ?>
			</label>
		</fieldset>
		<?php
	}

	public static function field_layout(): void {
		$current = self::layout();
		?>
		<fieldset>
			<label>
				<input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>" value="vertical" <?php checked( $current, 'vertical' ); ?>>
				<?php echo esc_html__( 'Vertical — magnifier sits below the content (title, filters…)', 'tlloancy-catalog-search-for-woocommerce' ); ?>
			</label>
			<br>
			<label>
				<input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>" value="horizontal" <?php checked( $current, 'horizontal' ); ?>>
				<?php echo esc_html__( 'Horizontal — magnifier aligns on the same row as its neighbors', 'tlloancy-catalog-search-for-woocommerce' ); ?>
			</label>
		</fieldset>
		<?php
	}

	/* ---------------------------------------------------------------- page */

	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$queued = isset( $_GET['tllocs'] ) && 'queued' === $_GET['tllocs'];
		?>
		<div class="wrap tllocs-admin">
			<h1><?php echo esc_html__( 'tlloancy Catalog Search for WooCommerce', 'tlloancy-catalog-search-for-woocommerce' ); ?></h1>
			<?php if ( $queued ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Reindex queued. It runs in the background within a minute.', 'tlloancy-catalog-search-for-woocommerce' ); ?></p></div>
			<?php endif; ?>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'tllocs' );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>
			<hr>
			<?php self::index_status(); ?>
			<?php self::stats_tables(); ?>
		</div>
		<?php
	}

	private static function index_status(): void {
		$status = Tllocs_Index::status();
		$when   = $status['at']
			? wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $status['at'] )
			: __( 'Not yet', 'tlloancy-catalog-search-for-woocommerce' );
		?>
		<h2><?php echo esc_html__( 'Index', 'tlloancy-catalog-search-for-woocommerce' ); ?></h2>
		<dl class="tllocs-status">
			<div>
				<dt><?php echo esc_html__( 'Products indexed', 'tlloancy-catalog-search-for-woocommerce' ); ?></dt>
				<dd><?php echo esc_html( number_format_i18n( $status['docs'] ) ); ?></dd>
			</div>
			<div>
				<dt><?php echo esc_html__( 'Index entries', 'tlloancy-catalog-search-for-woocommerce' ); ?></dt>
				<dd><?php echo esc_html( number_format_i18n( $status['tokens'] ) ); ?></dd>
			</div>
			<div>
				<dt><?php echo esc_html__( 'Last full rebuild', 'tlloancy-catalog-search-for-woocommerce' ); ?></dt>
				<dd><?php echo esc_html( $when ); ?></dd>
			</div>
		</dl>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input type="hidden" name="action" value="tllocs_rebuild">
			<?php wp_nonce_field( 'tllocs_rebuild' ); ?>
			<?php submit_button( __( 'Rebuild index', 'tlloancy-catalog-search-for-woocommerce' ), 'secondary', 'submit', false ); ?>
			<p class="description"><?php echo esc_html__( 'Products are reindexed automatically when they are saved, when their stock status changes, and when a category, tag or brand is renamed. Use this after a bulk import or if a product seems missing.', 'tlloancy-catalog-search-for-woocommerce' ); ?></p>
		</form>
		<?php
	}

	private static function stats_tables(): void {
		echo '<h2>' . esc_html__( 'Search terms', 'tlloancy-catalog-search-for-woocommerce' ) . '</h2>';
		if ( ! Tllocs_Stats::enabled() ) {
			echo '<p>' . esc_html__( 'Turn on statistics to record search terms.', 'tlloancy-catalog-search-for-woocommerce' ) . '</p>';
			return;
		}
		$top   = Tllocs_Stats::top( 'hits' );
		$empty = Tllocs_Stats::top( 'empties' );
		?>
		<div class="tllocs-stats">
			<div>
				<h3><?php echo esc_html__( 'Most searched', 'tlloancy-catalog-search-for-woocommerce' ); ?></h3>
				<?php self::stats_table( $top ); ?>
			</div>
			<div>
				<h3><?php echo esc_html__( 'Searched with no results', 'tlloancy-catalog-search-for-woocommerce' ); ?></h3>
				<p class="description"><?php echo esc_html__( 'Products to add, or words worth adding as a tag or in the short description.', 'tlloancy-catalog-search-for-woocommerce' ); ?></p>
				<?php self::stats_table( $empty, true ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * @param list<array{q_norm:string,hits:string,empties:string,clicks:string}> $rows
	 */
	private static function stats_table( array $rows, bool $empty_only = false ): void {
		if ( $empty_only ) {
			$rows = array_values(
				array_filter(
					$rows,
					static fn( $row ) => ! empty( $row['empties'] ) && (int) $row['empties'] > 0
				)
			);
		}
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No searches recorded yet.', 'tlloancy-catalog-search-for-woocommerce' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Term', 'tlloancy-catalog-search-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Searches', 'tlloancy-catalog-search-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'No results', 'tlloancy-catalog-search-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Clicks', 'tlloancy-catalog-search-for-woocommerce' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr>';
			echo '<td>' . esc_html( $row['q_norm'] ) . '</td>';
			echo '<td>' . esc_html( (string) $row['hits'] ) . '</td>';
			echo '<td>' . esc_html( (string) $row['empties'] ) . '</td>';
			echo '<td>' . esc_html( (string) $row['clicks'] ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
}
