<?php
/**
 * Admin for Malvyn Sell AI Videos.
 *
 * Three screens under one menu:
 *  - Setup: the guided checklist (design v2.7) — connect the Malvyn
 *    account and load credits, connect Stripe, set prices, place
 *    the storefront. It reads live state and says plainly what is
 *    missing; the storefront cannot open until the prerequisites
 *    are met.
 *  - Settings: the connection, the owner's Stripe keys, retail
 *    pricing with the wholesale-cost and margin table (v2.5), the
 *    services switch, and the storefront's design controls.
 *  - Sales: rendered by Msav_Jobs.
 *
 * @package Malvyn_Sell_AI_Videos
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings, setup checklist, and admin-side helpers.
 */
class Msav_Admin {

	/**
	 * Transient key for the cached account payload (balance display).
	 */
	const ACCOUNT_TRANSIENT = 'msav_account_cache';

	/**
	 * Default option values.
	 *
	 * @return array
	 */
	public static function default_options() {
		return array(
			'api_key'               => '',
			'api_base_url'          => MSAV_DEFAULT_API_BASE,
			'services'              => 'video',
			'stripe_mode'           => 'test',
			'stripe_test_publishable' => '',
			'stripe_test_secret'    => '',
			'stripe_live_publishable' => '',
			'stripe_live_secret'    => '',
			'currency'              => 'USD',
			'cost_per_credit'       => '2.00',
			'price_standard'        => '',
			'price_premium'         => '',
			'price_ultra'           => '',
			'price_lipsync'         => '',
			'closed_message'        => __( 'Video generation is temporarily unavailable. Please check back soon.', 'malvyn-sell-ai-videos' ),
			'accent_color'          => '#3858e9',
			'button_label'          => __( 'Create', 'malvyn-sell-ai-videos' ),
			'layout'                => 'standard',
			'show_tier'             => 1,
			'show_duration'         => 1,
		);
	}

	/**
	 * Merged settings (stored values over defaults).
	 *
	 * @return array
	 */
	public static function get_options() {
		$stored = get_option( MSAV_OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::default_options(), $stored );
	}

	/**
	 * Register admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_msav_test_connection', array( __CLASS__, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_msav_test_stripe', array( __CLASS__, 'ajax_test_stripe' ) );
		add_action( 'updated_option', array( __CLASS__, 'maybe_clear_account_cache' ) );
	}

	/**
	 * Top-level menu (Setup checklist as the landing screen) plus
	 * Settings and Sales submenus. (Sales is rendered by Msav_Jobs.)
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'Malvyn Sell AI Videos', 'malvyn-sell-ai-videos' ),
			__( 'Sell AI Videos', 'malvyn-sell-ai-videos' ),
			'manage_options',
			'malvyn-sell-ai-videos',
			array( __CLASS__, 'render_setup_page' ),
			'dashicons-store',
			58
		);
		add_submenu_page(
			'malvyn-sell-ai-videos',
			__( 'Setup — Malvyn Sell AI Videos', 'malvyn-sell-ai-videos' ),
			__( 'Setup', 'malvyn-sell-ai-videos' ),
			'manage_options',
			'malvyn-sell-ai-videos',
			array( __CLASS__, 'render_setup_page' )
		);
		add_submenu_page(
			'malvyn-sell-ai-videos',
			__( 'Settings — Malvyn Sell AI Videos', 'malvyn-sell-ai-videos' ),
			__( 'Settings', 'malvyn-sell-ai-videos' ),
			'manage_options',
			'malvyn-sell-ai-videos-settings',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Register the single options array with the Settings API.
	 */
	public static function register_settings() {
		register_setting(
			'msav_settings_group',
			MSAV_OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_options' ),
				'default'           => self::default_options(),
			)
		);

		add_settings_section(
			'msav_connection',
			__( 'Step 1 — Your Malvyn account (the fuel)', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'render_connection_section' ),
			'malvyn-sell-ai-videos'
		);
		add_settings_field(
			'msav_api_key',
			__( 'API key', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_api_key' ),
			'malvyn-sell-ai-videos',
			'msav_connection'
		);
		add_settings_field(
			'msav_api_base_url',
			__( 'Service address', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_api_base_url' ),
			'malvyn-sell-ai-videos',
			'msav_connection'
		);

		add_settings_section(
			'msav_payments',
			__( 'Step 2 — Your Stripe account (the till)', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'render_payments_section' ),
			'malvyn-sell-ai-videos'
		);
		add_settings_field(
			'msav_stripe_mode',
			__( 'Key mode', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_stripe_mode' ),
			'malvyn-sell-ai-videos',
			'msav_payments'
		);
		add_settings_field(
			'msav_stripe_test_keys',
			__( 'Test keys', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_stripe_test_keys' ),
			'malvyn-sell-ai-videos',
			'msav_payments'
		);
		add_settings_field(
			'msav_stripe_live_keys',
			__( 'Live keys', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_stripe_live_keys' ),
			'malvyn-sell-ai-videos',
			'msav_payments'
		);

		add_settings_section(
			'msav_pricing',
			__( 'Step 3 — Your prices', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'render_pricing_section' ),
			'malvyn-sell-ai-videos'
		);
		add_settings_field(
			'msav_currency',
			__( 'Selling currency', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_currency' ),
			'malvyn-sell-ai-videos',
			'msav_pricing'
		);
		add_settings_field(
			'msav_cost_per_credit',
			__( 'Your cost per credit', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_cost_per_credit' ),
			'malvyn-sell-ai-videos',
			'msav_pricing'
		);
		add_settings_field(
			'msav_price_standard',
			__( 'Standard — price per 10s', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_price_standard' ),
			'malvyn-sell-ai-videos',
			'msav_pricing'
		);
		add_settings_field(
			'msav_price_premium',
			__( 'Premium — price per 10s', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_price_premium' ),
			'malvyn-sell-ai-videos',
			'msav_pricing'
		);
		add_settings_field(
			'msav_price_ultra',
			__( 'Ultra — price per 10s', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_price_ultra' ),
			'malvyn-sell-ai-videos',
			'msav_pricing'
		);
		add_settings_field(
			'msav_price_lipsync',
			__( 'Lip Sync — price per job', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_price_lipsync' ),
			'malvyn-sell-ai-videos',
			'msav_pricing'
		);

		add_settings_section(
			'msav_storefront',
			__( 'Services & storefront design', 'malvyn-sell-ai-videos' ),
			'__return_false',
			'malvyn-sell-ai-videos'
		);
		add_settings_field(
			'msav_services_switch',
			__( 'Services', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_services' ),
			'malvyn-sell-ai-videos',
			'msav_storefront'
		);
		add_settings_field(
			'msav_closed_message',
			__( 'Paused message', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_closed_message' ),
			'malvyn-sell-ai-videos',
			'msav_storefront'
		);
		add_settings_field(
			'msav_accent_color',
			__( 'Accent colour', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_accent_color' ),
			'malvyn-sell-ai-videos',
			'msav_storefront'
		);
		add_settings_field(
			'msav_button_label',
			__( 'Action button label', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_button_label' ),
			'malvyn-sell-ai-videos',
			'msav_storefront'
		);
		add_settings_field(
			'msav_layout',
			__( 'Layout', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_layout' ),
			'malvyn-sell-ai-videos',
			'msav_storefront'
		);
		add_settings_field(
			'msav_show_tier',
			__( 'Tier selector', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_show_tier' ),
			'malvyn-sell-ai-videos',
			'msav_storefront'
		);
		add_settings_field(
			'msav_show_duration',
			__( 'Duration selector', 'malvyn-sell-ai-videos' ),
			array( __CLASS__, 'field_show_duration' ),
			'malvyn-sell-ai-videos',
			'msav_storefront'
		);
	}

	/**
	 * Sanitize one money field: empty stays empty (item not offered);
	 * otherwise a non-negative amount with two decimals.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	protected static function sanitize_money( $value ) {
		if ( ! isset( $value ) || '' === trim( (string) $value ) ) {
			return '';
		}
		$amount = (float) $value;
		if ( $amount < 0 ) {
			// A negative price is a typo, not a giveaway: treat the
			// item as not offered rather than priced at zero.
			return '';
		}
		return number_format( $amount, 2, '.', '' );
	}

	/**
	 * Sanitize the whole options array on save.
	 *
	 * @param mixed $input Raw submitted values.
	 * @return array
	 */
	public static function sanitize_options( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::default_options();
		$clean    = $defaults;

		$clean['api_key'] = isset( $input['api_key'] ) ? sanitize_text_field( trim( (string) $input['api_key'] ) ) : '';

		$base = isset( $input['api_base_url'] ) ? esc_url_raw( trim( (string) $input['api_base_url'] ) ) : '';
		$clean['api_base_url'] = '' !== $base ? untrailingslashit( $base ) : $defaults['api_base_url'];

		$services = isset( $input['services'] ) ? (string) $input['services'] : '';
		$clean['services'] = in_array( $services, array( 'video', 'lipsync', 'both' ), true ) ? $services : 'video';

		$mode = isset( $input['stripe_mode'] ) ? (string) $input['stripe_mode'] : '';
		$clean['stripe_mode'] = 'live' === $mode ? 'live' : 'test';

		foreach ( array( 'stripe_test_publishable', 'stripe_test_secret', 'stripe_live_publishable', 'stripe_live_secret' ) as $key_field ) {
			$clean[ $key_field ] = isset( $input[ $key_field ] ) ? sanitize_text_field( trim( (string) $input[ $key_field ] ) ) : '';
		}

		$currency = isset( $input['currency'] ) ? strtoupper( (string) $input['currency'] ) : '';
		$clean['currency'] = isset( Msav_Pricing::currencies()[ $currency ] ) ? $currency : 'USD';

		$cost = isset( $input['cost_per_credit'] ) ? (float) $input['cost_per_credit'] : 2.0;
		$clean['cost_per_credit'] = number_format( max( 0, $cost ), 2, '.', '' );

		foreach ( array( 'price_standard', 'price_premium', 'price_ultra', 'price_lipsync' ) as $price_field ) {
			$clean[ $price_field ] = self::sanitize_money( isset( $input[ $price_field ] ) ? $input[ $price_field ] : '' );
		}

		$closed = isset( $input['closed_message'] ) ? sanitize_textarea_field( (string) $input['closed_message'] ) : '';
		$clean['closed_message'] = '' !== $closed ? $closed : $defaults['closed_message'];

		$color = isset( $input['accent_color'] ) ? sanitize_hex_color( (string) $input['accent_color'] ) : null;
		$clean['accent_color'] = $color ? $color : $defaults['accent_color'];

		$label = isset( $input['button_label'] ) ? sanitize_text_field( (string) $input['button_label'] ) : '';
		$clean['button_label'] = '' !== $label ? $label : $defaults['button_label'];

		$layout = isset( $input['layout'] ) ? (string) $input['layout'] : '';
		$clean['layout'] = in_array( $layout, array( 'standard', 'compact' ), true ) ? $layout : 'standard';

		$clean['show_tier']     = empty( $input['show_tier'] ) ? 0 : 1;
		$clean['show_duration'] = empty( $input['show_duration'] ) ? 0 : 1;

		delete_transient( self::ACCOUNT_TRANSIENT );
		return $clean;
	}

	/**
	 * Clear the cached account when our options change (key edits).
	 *
	 * @param string $option Option name that was updated.
	 */
	public static function maybe_clear_account_cache( $option ) {
		if ( MSAV_OPTION_KEY === $option ) {
			delete_transient( self::ACCOUNT_TRANSIENT );
		}
	}

	/**
	 * Enqueue admin assets on our screens only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_assets( $hook ) {
		$ours = array(
			'toplevel_page_malvyn-sell-ai-videos',
			'sell-ai-videos_page_malvyn-sell-ai-videos-settings',
			'sell-ai-videos_page_malvyn-sell-ai-videos-sales',
		);
		if ( ! in_array( $hook, $ours, true ) ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		wp_enqueue_style(
			'msav-admin',
			MSAV_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			MSAV_VERSION
		);
		wp_enqueue_script(
			'msav-admin',
			MSAV_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery', 'wp-color-picker' ),
			MSAV_VERSION,
			true
		);

		// Live rates for the margin calculator.
		$items = array();
		foreach ( array(
			array( 'standard', 'video' ),
			array( 'premium', 'video' ),
			array( 'ultra', 'video' ),
			array( '', 'lipsync' ),
		) as $pair ) {
			$row                        = Msav_Pricing::margin_row( $pair[1], $pair[0] );
			$key                        = 'lipsync' === $pair[1] ? 'lipsync' : $pair[0];
			$items[ $key ]              = array(
				'credits' => $row['credits'],
			);
		}
		wp_localize_script(
			'msav-admin',
			'msavAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'msav_admin_nonce' ),
				'items'   => $items,
				'strings' => array(
					'testing'    => __( 'Testing…', 'malvyn-sell-ai-videos' ),
					'failed'     => __( 'Connection test failed.', 'malvyn-sell-ai-videos' ),
					'belowCost'  => __( 'Below your cost — you would lose money on every sale at this price.', 'malvyn-sell-ai-videos' ),
				),
			)
		);
	}

	/**
	 * Account payload, cached in a transient for five minutes so the
	 * admin screens and the balance guardrail don't call the service
	 * on every page load.
	 *
	 * @param bool $force_refresh Skip the cache and call the service.
	 * @return array|WP_Error
	 */
	public static function get_account_cached( $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_transient( self::ACCOUNT_TRANSIENT );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$account = Msav_API::get_account();
		if ( ! is_wp_error( $account ) ) {
			set_transient( self::ACCOUNT_TRANSIENT, $account, 5 * MINUTE_IN_SECONDS );
		}
		return $account;
	}

	/**
	 * AJAX: test the saved Malvyn key and report account + balance.
	 * Administrators only, nonce checked.
	 */
	public static function ajax_test_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'malvyn-sell-ai-videos' ) ), 403 );
		}
		check_ajax_referer( 'msav_admin_nonce', 'nonce' );

		$account = self::get_account_cached( true );
		if ( is_wp_error( $account ) ) {
			wp_send_json_error( array( 'message' => $account->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'account_name'    => isset( $account['account_name'] ) ? (string) $account['account_name'] : '',
				'balance_credits' => isset( $account['balance_credits'] ) ? (int) $account['balance_credits'] : 0,
			)
		);
	}

	/**
	 * AJAX: test the saved Stripe secret key (active mode) against
	 * the owner's own Stripe account. Administrators only.
	 */
	public static function ajax_test_stripe() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'malvyn-sell-ai-videos' ) ), 403 );
		}
		check_ajax_referer( 'msav_admin_nonce', 'nonce' );

		$account = Msav_Stripe::test_connection();
		if ( is_wp_error( $account ) ) {
			wp_send_json_error( array( 'message' => $account->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'account_id'   => isset( $account['id'] ) ? (string) $account['id'] : '',
				'display_name' => isset( $account['business_profile']['name'] ) ? (string) $account['business_profile']['name'] : ( isset( $account['email'] ) ? (string) $account['email'] : '' ),
				'mode'         => Msav_Stripe::mode(),
			)
		);
	}

	/**
	 * Enabled services from the services switch.
	 *
	 * @return array List containing any of 'video', 'lipsync'.
	 */
	public static function enabled_services() {
		$options  = self::get_options();
		$services = array();
		if ( 'video' === $options['services'] || 'both' === $options['services'] ) {
			$services[] = 'video';
		}
		if ( 'lipsync' === $options['services'] || 'both' === $options['services'] ) {
			$services[] = 'lipsync';
		}
		return $services;
	}

	/**
	 * Whether WooCommerce is active on this site. Detected for the
	 * setup checklist: in this version payments run through the
	 * owner's directly connected Stripe account (see the readme
	 * FAQ); the detection is reported honestly, not hidden.
	 *
	 * @return bool
	 */
	public static function woocommerce_active() {
		if ( class_exists( 'WooCommerce' ) ) {
			return true;
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( 'woocommerce/woocommerce.php' );
	}

	/**
	 * Whether any published content carries the storefront
	 * (shortcode or block), for the setup checklist's last step.
	 *
	 * @return bool
	 */
	public static function storefront_placed() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one cached checklist lookup; content search has no WP_Query equivalent for raw shortcode text.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','private') AND (post_content LIKE %s OR post_content LIKE %s) LIMIT 1",
				'%[malvyn_sell_ai_videos%',
				'%malvyn-sell-ai-videos/storefront%'
			)
		);
		return null !== $found;
	}

	// -----------------------------------------------------------------
	// Setup checklist
	// -----------------------------------------------------------------

	/**
	 * The Setup screen: storefront status plus the four guided steps
	 * with their live states.
	 */
	public static function render_setup_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'malvyn-sell-ai-videos' ) );
		}
		$settings_url = admin_url( 'admin.php?page=malvyn-sell-ai-videos-settings' );
		$status       = Msav_Pricing::storefront_status();
		$account      = Msav_API::is_connected() ? self::get_account_cached() : null;
		$balance      = is_array( $account ) && isset( $account['balance_credits'] ) ? (int) $account['balance_credits'] : null;

		$step1_done = Msav_API::is_connected() && is_array( $account );
		$step1b_done = null !== $balance && $balance > 0;
		$step2_done = Msav_Stripe::is_connected();
		$step3_done = (bool) Msav_Pricing::offered_items();
		$step4_done = self::storefront_placed();
		?>
		<div class="wrap msav-setup">
			<h1><?php esc_html_e( 'Malvyn Sell AI Videos — Setup', 'malvyn-sell-ai-videos' ); ?></h1>
			<p class="msav-intro"><?php esc_html_e( 'This plugin puts a video storefront on your site: your visitors pay you, the clips are generated against your prepaid credits, and you keep the difference. Two prerequisites run the whole thing — your Malvyn credits are the fuel, and your own Stripe account is the till. You are the merchant: visitor payments, refunds and customer care are yours; generation and credit refunds are the service\'s.', 'malvyn-sell-ai-videos' ); ?></p>

			<div class="msav-status-panel <?php echo $status['open'] ? 'msav-open' : 'msav-paused'; ?>">
				<?php if ( $status['open'] ) : ?>
					<p><strong><?php esc_html_e( 'Your storefront is OPEN.', 'malvyn-sell-ai-videos' ); ?></strong>
					<?php
					printf(
						/* translators: %d: credit balance. */
						esc_html__( 'Balance: %d credits. Selling pauses automatically if the balance reaches zero.', 'malvyn-sell-ai-videos' ),
						(int) $balance
					);
					?>
					</p>
				<?php else : ?>
					<p><strong><?php esc_html_e( 'Your storefront is PAUSED.', 'malvyn-sell-ai-videos' ); ?></strong> <?php esc_html_e( 'Visitors see your paused message instead of a checkout. To open:', 'malvyn-sell-ai-videos' ); ?></p>
					<ul>
						<?php foreach ( $status['reasons'] as $reason ) : ?>
							<li><?php echo esc_html( $reason ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>

			<ol class="msav-checklist">
				<li class="<?php echo $step1_done ? 'done' : 'todo'; ?>">
					<h2><?php esc_html_e( '1. Connect your Malvyn account and load credits', 'malvyn-sell-ai-videos' ); ?></h2>
					<?php if ( $step1_done ) : ?>
						<p>
							<?php
							printf(
								/* translators: 1: account name, 2: credit balance. */
								esc_html__( 'Connected: %1$s — balance %2$d credits.', 'malvyn-sell-ai-videos' ),
								esc_html( isset( $account['account_name'] ) ? (string) $account['account_name'] : '' ),
								(int) $balance
							);
							?>
							<?php if ( ! $step1b_done ) : ?>
								<strong><?php esc_html_e( 'Your balance is empty — top up credits on your Malvyn account before the storefront can sell.', 'malvyn-sell-ai-videos' ); ?></strong>
							<?php endif; ?>
						</p>
					<?php else : ?>
						<p><?php esc_html_e( 'Paste your API key in Settings, save, and press Test connection. Credits are prepaid on your Malvyn account and shared by everything connected to it.', 'malvyn-sell-ai-videos' ); ?></p>
					<?php endif; ?>
					<p><a class="button" href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Open Settings', 'malvyn-sell-ai-videos' ); ?></a>
					<a class="button" href="https://store.malvyn.ai" target="_blank" rel="noopener"><?php esc_html_e( 'Your Malvyn account', 'malvyn-sell-ai-videos' ); ?></a></p>
				</li>
				<li class="<?php echo $step2_done ? 'done' : 'todo'; ?>">
					<h2><?php esc_html_e( '2. Connect your Stripe account', 'malvyn-sell-ai-videos' ); ?></h2>
					<p>
					<?php if ( $step2_done ) : ?>
						<?php
						printf(
							/* translators: %s: key mode, test or live. */
							esc_html__( 'Stripe keys saved (%s mode). Visitor payments go directly into this account.', 'malvyn-sell-ai-videos' ),
							esc_html( Msav_Stripe::mode() )
						);
						?>
					<?php else : ?>
						<?php esc_html_e( 'Visitors pay you through your own Stripe account — the plugin never touches their money. In Settings, paste your Stripe publishable and secret keys (test keys first, if you like). If you do not have a Stripe account yet, create one free at stripe.com, then copy the keys from its dashboard.', 'malvyn-sell-ai-videos' ); ?>
					<?php endif; ?>
					</p>
					<?php if ( self::woocommerce_active() ) : ?>
						<p class="msav-note"><?php esc_html_e( 'WooCommerce is active on this site — noted. In this version of the plugin, storefront payments run through the Stripe account you connect here, not through WooCommerce checkout. WooCommerce checkout integration is planned for a later version.', 'malvyn-sell-ai-videos' ); ?></p>
					<?php endif; ?>
					<p><a class="button" href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Open Settings', 'malvyn-sell-ai-videos' ); ?></a></p>
				</li>
				<li class="<?php echo $step3_done ? 'done' : 'todo'; ?>">
					<h2><?php esc_html_e( '3. Set your prices', 'malvyn-sell-ai-videos' ); ?></h2>
					<p><?php esc_html_e( 'You set the retail prices; the pricing screen shows your wholesale credit cost beside each one, with your margin — and warns you before a price goes live below your cost.', 'malvyn-sell-ai-videos' ); ?>
					<?php if ( $step3_done ) {
						esc_html_e( 'At least one priced item is live.', 'malvyn-sell-ai-videos' );
					} ?>
					</p>
					<p><a class="button" href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Open Settings', 'malvyn-sell-ai-videos' ); ?></a></p>
				</li>
				<li class="<?php echo $step4_done ? 'done' : 'todo'; ?>">
					<h2><?php esc_html_e( '4. Place the storefront', 'malvyn-sell-ai-videos' ); ?></h2>
					<p><?php esc_html_e( 'Add the Malvyn Sell AI Videos block to any page, or use the [malvyn_sell_ai_videos] shortcode. That page is your shopfront — it is also where visitors land to watch their finished clips.', 'malvyn-sell-ai-videos' ); ?>
					<?php if ( $step4_done ) {
						esc_html_e( 'The storefront was found on a published page.', 'malvyn-sell-ai-videos' );
					} ?>
					</p>
				</li>
			</ol>
		</div>
		<?php
	}

	// -----------------------------------------------------------------
	// Settings page rendering
	// -----------------------------------------------------------------

	/**
	 * The settings page.
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'malvyn-sell-ai-videos' ) );
		}
		$options = self::get_options();
		?>
		<div class="wrap msav-settings">
			<h1><?php esc_html_e( 'Malvyn Sell AI Videos — Settings', 'malvyn-sell-ai-videos' ); ?></h1>
			<?php self::render_balance_panel( $options ); ?>
			<form method="post" action="options.php">
				<?php
				settings_fields( 'msav_settings_group' );
				do_settings_sections( 'malvyn-sell-ai-videos' );
				submit_button();
				?>
			</form>
			<p class="msav-privacy-note">
				<?php esc_html_e( 'How it works: a visitor pays you through your own Stripe account. Only after Stripe confirms the payment does this plugin send the generation job to the Malvyn service, spending your prepaid credits. Finished clips are downloaded into this site\'s Media Library and the visitor watches them through a private link. If a generation fails, its credits return to your account in full, automatically — and the sale is flagged in your Sales list, because refunding the visitor is yours to do, from your Stripe dashboard.', 'malvyn-sell-ai-videos' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Connection status + live balance panel above the form.
	 *
	 * @param array $options Current options.
	 */
	protected static function render_balance_panel( $options ) {
		?>
		<div class="msav-balance-panel">
			<?php if ( ! Msav_API::is_connected() ) : ?>
				<p><strong><?php esc_html_e( 'Malvyn account not connected yet.', 'malvyn-sell-ai-videos' ); ?></strong>
				<?php esc_html_e( 'Paste your API key below and save, then test the connection.', 'malvyn-sell-ai-videos' ); ?></p>
			<?php else : ?>
				<?php
				$account = self::get_account_cached();
				if ( is_wp_error( $account ) ) :
					?>
					<p><strong><?php esc_html_e( 'Connected key saved, but the service could not be reached:', 'malvyn-sell-ai-videos' ); ?></strong>
					<?php echo esc_html( $account->get_error_message() ); ?></p>
				<?php else : ?>
					<p>
						<strong><?php esc_html_e( 'Account:', 'malvyn-sell-ai-videos' ); ?></strong>
						<?php echo esc_html( isset( $account['account_name'] ) ? (string) $account['account_name'] : '' ); ?>
						&nbsp;·&nbsp;
						<strong><?php esc_html_e( 'Balance:', 'malvyn-sell-ai-videos' ); ?></strong>
						<?php
						printf(
							/* translators: %d: credit balance. */
							esc_html__( '%d credits', 'malvyn-sell-ai-videos' ),
							isset( $account['balance_credits'] ) ? (int) $account['balance_credits'] : 0
						);
						?>
					</p>
					<?php if ( isset( $account['rates'] ) && is_array( $account['rates'] ) ) : ?>
						<p class="msav-rates">
							<?php
							printf(
								/* translators: 1: Standard rate, 2: Premium rate, 3: Ultra rate, 4: Lip Sync rate. */
								esc_html__( 'Current rates per 10 seconds — Standard: %1$d credit(s) · Premium: %2$d · Ultra: %3$d · Lip Sync: %4$d', 'malvyn-sell-ai-videos' ),
								isset( $account['rates']['standard'] ) ? (int) $account['rates']['standard'] : 1,
								isset( $account['rates']['premium'] ) ? (int) $account['rates']['premium'] : 3,
								isset( $account['rates']['ultra'] ) ? (int) $account['rates']['ultra'] : 6,
								isset( $account['rates']['lipsync_per_10s'] ) ? (int) $account['rates']['lipsync_per_10s'] : 2
							);
							?>
						</p>
					<?php endif; ?>
				<?php endif; ?>
				<p>
					<button type="button" class="button" id="msav-test-connection"><?php esc_html_e( 'Test connection', 'malvyn-sell-ai-videos' ); ?></button>
					<span id="msav-test-result" role="status" aria-live="polite"></span>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Intro text for the connection section.
	 */
	public static function render_connection_section() {
		echo '<p>' . esc_html__( 'Connect this site to your Malvyn account with an API key. Keys are created and revoked in your account on the service; keep this key private — it spends your credits. Credits are prepaid: load them on your account first, and your storefront draws against that balance.', 'malvyn-sell-ai-videos' ) . '</p>';
	}

	/**
	 * API key field.
	 */
	public static function field_api_key() {
		$options = self::get_options();
		printf(
			'<input type="password" class="regular-text" name="%1$s[api_key]" value="%2$s" autocomplete="off" spellcheck="false" />',
			esc_attr( MSAV_OPTION_KEY ),
			esc_attr( $options['api_key'] )
		);
		echo '<p class="description">' . esc_html__( 'Stored in this site\'s options, visible only to administrators.', 'malvyn-sell-ai-videos' ) . '</p>';
	}

	/**
	 * Service address field (advanced; rarely changed).
	 */
	public static function field_api_base_url() {
		$options = self::get_options();
		printf(
			'<input type="url" class="regular-text" name="%1$s[api_base_url]" value="%2$s" spellcheck="false" />',
			esc_attr( MSAV_OPTION_KEY ),
			esc_attr( $options['api_base_url'] )
		);
		echo '<p class="description">' . esc_html__( 'Leave this at the default unless you have been given a different service address.', 'malvyn-sell-ai-videos' ) . '</p>';
	}

	/**
	 * Intro text for the payments section, including the Stripe
	 * test button and the WooCommerce note.
	 */
	public static function render_payments_section() {
		echo '<p>' . esc_html__( 'Your visitors pay YOU. Connect your own Stripe account here — the plugin creates a Stripe Checkout for each purchase with these keys and confirms the payment with Stripe before any generation starts. This plugin never sees or holds visitor money. Start with test keys, run a test purchase, then switch to live keys when you are ready to sell.', 'malvyn-sell-ai-videos' ) . '</p>';
		if ( self::woocommerce_active() ) {
			echo '<p class="msav-note">' . esc_html__( 'WooCommerce is active on this site — noted for the checklist. In this version, storefront payments run through the Stripe keys below, not through WooCommerce checkout; WooCommerce checkout integration is planned for a later version.', 'malvyn-sell-ai-videos' ) . '</p>';
		}
		?>
		<p>
			<button type="button" class="button" id="msav-test-stripe"><?php esc_html_e( 'Test Stripe connection', 'malvyn-sell-ai-videos' ); ?></button>
			<span id="msav-stripe-test-result" role="status" aria-live="polite"></span>
		</p>
		<?php
	}

	/**
	 * Stripe key mode select.
	 */
	public static function field_stripe_mode() {
		$options = self::get_options();
		printf( '<select name="%s[stripe_mode]">', esc_attr( MSAV_OPTION_KEY ) );
		foreach ( array(
			'test' => __( 'Test keys', 'malvyn-sell-ai-videos' ),
			'live' => __( 'Live keys', 'malvyn-sell-ai-videos' ),
		) as $value => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $value ),
				selected( $options['stripe_mode'], $value, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Which key pair the storefront charges with. Test mode never moves real money.', 'malvyn-sell-ai-videos' ) . '</p>';
	}

	/**
	 * One publishable + secret key pair.
	 *
	 * @param string $mode 'test' or 'live'.
	 */
	protected static function field_stripe_keys( $mode ) {
		$options = self::get_options();
		foreach ( array(
			'publishable' => __( 'Publishable key', 'malvyn-sell-ai-videos' ),
			'secret'      => __( 'Secret key', 'malvyn-sell-ai-videos' ),
		) as $kind => $label ) {
			$name = 'stripe_' . $mode . '_' . $kind;
			printf(
				'<label class="msav-key-label">%1$s<br /><input type="%2$s" class="regular-text" name="%3$s[%4$s]" value="%5$s" autocomplete="off" spellcheck="false" /></label><br />',
				esc_html( $label ),
				'secret' === $kind ? 'password' : 'text',
				esc_attr( MSAV_OPTION_KEY ),
				esc_attr( $name ),
				esc_attr( $options[ $name ] )
			);
		}
	}

	/**
	 * Test key pair fields.
	 */
	public static function field_stripe_test_keys() {
		self::field_stripe_keys( 'test' );
		echo '<p class="description">' . esc_html__( 'From your Stripe dashboard (Developers → API keys), test mode. Test card: 4242 4242 4242 4242, any future date and CVC.', 'malvyn-sell-ai-videos' ) . '</p>';
	}

	/**
	 * Live key pair fields.
	 */
	public static function field_stripe_live_keys() {
		self::field_stripe_keys( 'live' );
		echo '<p class="description">' . esc_html__( 'From your Stripe dashboard (Developers → API keys), live mode. Secret keys are stored in this site\'s options and shown only to administrators.', 'malvyn-sell-ai-videos' ) . '</p>';
	}

	/**
	 * Intro for the pricing section: the wholesale cost and margin
	 * table (design v2.5 cost transparency). The fields below set
	 * the prices; this table shows what each sale costs and earns.
	 */
	public static function render_pricing_section() {
		echo '<p>' . esc_html__( 'Your visitors pay your prices. This table keeps the maths honest: what each item costs you in prepaid credits, what that costs in money at your cost per credit, and what you keep per sale. A price under your cost is flagged before it can do damage. Leave a price empty to not offer that item.', 'malvyn-sell-ai-videos' ) . '</p>';
		$rows = array(
			array( 'key' => 'standard', 'label' => __( 'Standard (10s video)', 'malvyn-sell-ai-videos' ), 'service' => 'video', 'tier' => 'standard' ),
			array( 'key' => 'premium', 'label' => __( 'Premium (10s video)', 'malvyn-sell-ai-videos' ), 'service' => 'video', 'tier' => 'premium' ),
			array( 'key' => 'ultra', 'label' => __( 'Ultra (10s video)', 'malvyn-sell-ai-videos' ), 'service' => 'video', 'tier' => 'ultra' ),
			array( 'key' => 'lipsync', 'label' => __( 'Lip Sync (per job)', 'malvyn-sell-ai-videos' ), 'service' => 'lipsync', 'tier' => '' ),
		);
		?>
		<table class="widefat striped msav-margin-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Item', 'malvyn-sell-ai-videos' ); ?></th>
					<th><?php esc_html_e( 'Wholesale credits', 'malvyn-sell-ai-videos' ); ?></th>
					<th><?php esc_html_e( 'Your cost', 'malvyn-sell-ai-videos' ); ?></th>
					<th><?php esc_html_e( 'Your price', 'malvyn-sell-ai-videos' ); ?></th>
					<th><?php esc_html_e( 'You keep', 'malvyn-sell-ai-videos' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $rows as $row ) :
				$margin = Msav_Pricing::margin_row( $row['service'], $row['tier'] );
				?>
				<tr data-msav-item="<?php echo esc_attr( $row['key'] ); ?>" class="<?php echo $margin['below_cost'] ? 'msav-below-cost' : ''; ?>">
					<td><?php echo esc_html( $row['label'] ); ?></td>
					<td class="msav-cell-credits"><?php echo esc_html( (string) $margin['credits'] ); ?></td>
					<td class="msav-cell-cost"><?php echo esc_html( Msav_Pricing::format_money( $margin['wholesale'] ) ); ?></td>
					<td class="msav-cell-price"><?php echo null === $margin['retail'] ? esc_html__( 'not offered', 'malvyn-sell-ai-videos' ) : esc_html( Msav_Pricing::format_money( $margin['retail'] ) ); ?></td>
					<td class="msav-cell-margin">
						<?php
						if ( null === $margin['margin'] ) {
							echo '—';
						} else {
							echo esc_html( Msav_Pricing::format_money( $margin['margin'] ) );
							if ( $margin['below_cost'] ) {
								echo ' <strong class="msav-below-cost-note">' . esc_html__( 'Below your cost — you would lose money on every sale at this price.', 'malvyn-sell-ai-videos' ) . '</strong>';
							}
						}
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Selling currency select.
	 */
	public static function field_currency() {
		$options = self::get_options();
		printf( '<select name="%s[currency]">', esc_attr( MSAV_OPTION_KEY ) );
		foreach ( Msav_Pricing::currencies() as $code => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $code ),
				selected( $options['currency'], $code, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'The currency your prices are in and your Stripe account charges in.', 'malvyn-sell-ai-videos' ) . '</p>';
	}

	/**
	 * Cost per credit field.
	 */
	public static function field_cost_per_credit() {
		$options = self::get_options();
		printf(
			'<input type="text" inputmode="decimal" class="small-text msav-cost-per-credit" name="%1$s[cost_per_credit]" value="%2$s" />',
			esc_attr( MSAV_OPTION_KEY ),
			esc_attr( $options['cost_per_credit'] )
		);
		echo '<p class="description">' . esc_html__( 'What one prepaid credit costs you, in your selling currency. Credits load at 2.00 per credit — a $40 first load (20 credits), then $10 increments (5 credits each), with volume packs at 500 and 2,000 credits. Used only for the margin table above — the service itself only ever counts credits.', 'malvyn-sell-ai-videos' ) . '</p>';
	}

	/**
	 * One retail price field.
	 *
	 * @param string $key Option key, e.g. 'price_standard'.
	 */
	protected static function field_price( $key ) {
		$options = self::get_options();
		$item    = 'price_lipsync' === $key ? 'lipsync' : substr( $key, strlen( 'price_' ) );
		printf(
			'<input type="text" inputmode="decimal" class="small-text msav-price-input" data-msav-item="%1$s" name="%2$s[%3$s]" value="%4$s" placeholder="—" /> %5$s',
			esc_attr( $item ),
			esc_attr( MSAV_OPTION_KEY ),
			esc_attr( $key ),
			esc_attr( $options[ $key ] ),
			esc_html( Msav_Pricing::currency() )
		);
	}

	/** Standard price field. */
	public static function field_price_standard() {
		self::field_price( 'price_standard' );
	}

	/** Premium price field. */
	public static function field_price_premium() {
		self::field_price( 'price_premium' );
	}

	/** Ultra price field. */
	public static function field_price_ultra() {
		self::field_price( 'price_ultra' );
	}

	/** Lip Sync price field. */
	public static function field_price_lipsync() {
		self::field_price( 'price_lipsync' );
		echo '<p class="description">' . esc_html__( 'Flat price per Lip Sync job. The service charges 2 credits per 10 seconds of source material, measured on the real audio length.', 'malvyn-sell-ai-videos' ) . '</p>';
	}

	/**
	 * Services switch: video / lipsync / both.
	 */
	public static function field_services() {
		$options = self::get_options();
		$choices = array(
			'video'   => __( 'Video Generation', 'malvyn-sell-ai-videos' ),
			'lipsync' => __( 'Lip Sync', 'malvyn-sell-ai-videos' ),
			'both'    => __( 'Both', 'malvyn-sell-ai-videos' ),
		);
		foreach ( $choices as $value => $label ) {
			printf(
				'<label class="msav-radio"><input type="radio" name="%1$s[services]" value="%2$s" %3$s /> %4$s</label><br />',
				esc_attr( MSAV_OPTION_KEY ),
				esc_attr( $value ),
				checked( $options['services'], $value, false ),
				esc_html( $label )
			);
		}
		echo '<p class="description">' . esc_html__( 'Only enabled services appear in the storefront.', 'malvyn-sell-ai-videos' ) . '</p>';
	}

	/**
	 * Paused message field: what visitors see instead of a checkout
	 * whenever the storefront cannot sell (setup incomplete, or the
	 * credit balance is empty).
	 */
	public static function field_closed_message() {
		$options = self::get_options();
		printf(
			'<textarea class="large-text" rows="2" name="%1$s[closed_message]">%2$s</textarea>',
			esc_attr( MSAV_OPTION_KEY ),
			esc_textarea( $options['closed_message'] )
		);
		echo '<p class="description">' . esc_html__( 'Shown to visitors when the storefront is paused — including automatically when your credit balance reaches zero.', 'malvyn-sell-ai-videos' ) . '</p>';
	}

	/**
	 * Accent colour field (WordPress colour picker).
	 */
	public static function field_accent_color() {
		$options = self::get_options();
		printf(
			'<input type="text" class="msav-color-picker" name="%1$s[accent_color]" value="%2$s" data-default-color="%3$s" />',
			esc_attr( MSAV_OPTION_KEY ),
			esc_attr( $options['accent_color'] ),
			esc_attr( self::default_options()['accent_color'] )
		);
	}

	/**
	 * Action button label field.
	 */
	public static function field_button_label() {
		$options = self::get_options();
		printf(
			'<input type="text" class="regular-text" name="%1$s[button_label]" value="%2$s" />',
			esc_attr( MSAV_OPTION_KEY ),
			esc_attr( $options['button_label'] )
		);
		echo '<p class="description">' . esc_html__( 'The label on the storefront\'s action button. "Create" is the default.', 'malvyn-sell-ai-videos' ) . '</p>';
	}

	/**
	 * Layout select.
	 */
	public static function field_layout() {
		$options = self::get_options();
		$choices = array(
			'standard' => __( 'Standard', 'malvyn-sell-ai-videos' ),
			'compact'  => __( 'Compact', 'malvyn-sell-ai-videos' ),
		);
		printf( '<select name="%s[layout]">', esc_attr( MSAV_OPTION_KEY ) );
		foreach ( $choices as $value => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $value ),
				selected( $options['layout'], $value, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
	}

	/**
	 * Show tier selector toggle.
	 */
	public static function field_show_tier() {
		$options = self::get_options();
		printf(
			'<label><input type="checkbox" name="%1$s[show_tier]" value="1" %2$s /> %3$s</label>',
			esc_attr( MSAV_OPTION_KEY ),
			checked( $options['show_tier'], 1, false ),
			esc_html__( 'Show the quality tier selector (Standard / Premium / Ultra, each with your price)', 'malvyn-sell-ai-videos' )
		);
	}

	/**
	 * Show duration selector toggle.
	 */
	public static function field_show_duration() {
		$options = self::get_options();
		printf(
			'<label><input type="checkbox" name="%1$s[show_duration]" value="1" %2$s /> %3$s</label>',
			esc_attr( MSAV_OPTION_KEY ),
			checked( $options['show_duration'], 1, false ),
			esc_html__( 'Show the duration selector (5s / 10s; a 5s clip costs half the 10s price)', 'malvyn-sell-ai-videos' )
		);
	}
}
