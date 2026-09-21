<?php
/**
 * Settings: layout, overlay, color, stats.
 *
 * @package Tllocs
 */

defined( 'ABSPATH' ) || exit;

final class Tllocs_Settings {

	const OPTION = 'tllocs_layout';
	const MODE   = 'tllocs_mode';
	const COLOR  = 'tllocs_overlay_color';

	const DEFAULT_COLOR = '#2a241ca6';

	public static function boot(): void {
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'admin_assets' ) );
	}

	public static function admin_assets( string $hook ): void {
		if ( 'settings_page_tlloancy-catalog-search-for-woocommerce' !== $hook ) {
			return;
		}
		wp_enqueue_script(
			'tlloancy-catalog-search-for-woocommerce-admin',
			TLLOCS_URL . 'public/admin-settings.js',
			array(),
			TLLOCS_VER,
			true
		);
	}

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

	private static function is_hex8( string $value ): bool {
		return (bool) preg_match( '/^#[0-9a-f]{8}$/i', $value );
	}

	public static function register(): void {
		register_setting(
			'tllocs',
			self::OPTION,
			array(
				'type'              => 'string',
				'default'           => 'vertical',
				'sanitize_callback' => static function ( $value ) {
					return 'horizontal' === $value ? 'horizontal' : 'vertical';
				},
			)
		);

		add_settings_section( 'tllocs_main', '', '__return_false', 'tlloancy-catalog-search-for-woocommerce' );

		add_settings_field(
			self::OPTION,
			__( 'Layout', 'tlloancy-catalog-search-for-woocommerce' ),
			array( self::class, 'field' ),
			'tlloancy-catalog-search-for-woocommerce',
			'tllocs_main'
		);

		register_setting(
			'tllocs',
			self::MODE,
			array(
				'type'              => 'string',
				'default'           => 'overlay',
				'sanitize_callback' => static function ( $value ) {
					return 'popover' === $value ? 'popover' : 'overlay';
				},
			)
		);

		add_settings_field(
			self::MODE,
			__( 'Opening', 'tlloancy-catalog-search-for-woocommerce' ),
			array( self::class, 'field_mode' ),
			'tlloancy-catalog-search-for-woocommerce',
			'tllocs_main'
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

		add_settings_field(
			self::COLOR,
			__( 'Backdrop color', 'tlloancy-catalog-search-for-woocommerce' ),
			array( self::class, 'field_color' ),
			'tlloancy-catalog-search-for-woocommerce',
			'tllocs_main'
		);

		register_setting(
			'tllocs',
			Tllocs_Stats::ENABLED,
			array(
				'type'              => 'string',
				'default'           => '0',
				'sanitize_callback' => static function ( $value ) {
					return '1' === (string) $value ? '1' : '0';
				},
			)
		);

		add_settings_field(
			Tllocs_Stats::ENABLED,
			__( 'Statistics', 'tlloancy-catalog-search-for-woocommerce' ),
			array( self::class, 'field_stats' ),
			'tlloancy-catalog-search-for-woocommerce',
			'tllocs_main'
		);
	}

	public static function field_stats(): void {
		?>
		<label>
			<input type="hidden" name="<?php echo esc_attr( Tllocs_Stats::ENABLED ); ?>" value="0">
			<input type="checkbox" name="<?php echo esc_attr( Tllocs_Stats::ENABLED ); ?>" value="1" <?php checked( Tllocs_Stats::enabled() ); ?>>
			<?php echo esc_html__( 'Record search terms (no IP, no account)', 'tlloancy-catalog-search-for-woocommerce' ); ?>
		</label>
		<?php
	}

	public static function menu(): void {
		add_options_page(
			__( 'Catalog Search for WooCommerce', 'tlloancy-catalog-search-for-woocommerce' ),
			__( 'Catalog Search for WooCommerce', 'tlloancy-catalog-search-for-woocommerce' ),
			'manage_options',
			'tlloancy-catalog-search-for-woocommerce',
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
			style="font-family:monospace;"
		>
		<span
			id="tllocs-color-preview"
			style="display:inline-block;width:24px;height:24px;vertical-align:middle;margin-left:8px;border:1px solid #c3c4c7;border-radius:3px;background:<?php echo esc_attr( $current ); ?>;"
		></span>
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

	public static function field(): void {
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

	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'tlloancy Catalog Search for WooCommerce', 'tlloancy-catalog-search-for-woocommerce' ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'tllocs' );
				do_settings_sections( 'tlloancy-catalog-search-for-woocommerce' );
				submit_button();
				?>
			</form>
			<?php self::stats_tables(); ?>
		</div>
		<?php
	}

	private static function stats_tables(): void {
		if ( ! Tllocs_Stats::enabled() ) {
			echo '<p>' . esc_html__( 'Turn on statistics to record search terms.', 'tlloancy-catalog-search-for-woocommerce' ) . '</p>';
			return;
		}
		$top   = Tllocs_Stats::top( 'hits' );
		$empty = Tllocs_Stats::top( 'empties' );
		?>
		<h2><?php echo esc_html__( 'Most searched', 'tlloancy-catalog-search-for-woocommerce' ); ?></h2>
		<?php self::stats_table( $top ); ?>
		<h2><?php echo esc_html__( 'Searched with no results', 'tlloancy-catalog-search-for-woocommerce' ); ?></h2>
		<?php self::stats_table( $empty, true ); ?>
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
