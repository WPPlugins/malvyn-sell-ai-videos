<?php
/**
 * Visitor storefront for Malvyn Sell AI Videos.
 *
 * One renderer serves both the [malvyn_sell_ai_videos] shortcode and
 * the Gutenberg block. The storefront is PUBLIC — no login: a
 * visitor picks a service, sees the OWNER's retail price, and pays
 * the owner through a Stripe Checkout session created with the
 * owner's keys. Generation is submitted only after the payment is
 * confirmed server-side (see Msav_Jobs::confirm_and_submit()).
 *
 * The visitor follows their purchase through a private status link
 * carrying an unguessable token — no account, no email, nothing
 * else shared. Finished clips also land in the owner's Media
 * Library.
 *
 * When the storefront cannot sell — setup incomplete, or the
 * owner's prepaid credit balance empty (the auto-pause guardrail)
 * — visitors see the owner's paused message instead of a checkout.
 *
 * @package Malvyn_Sell_AI_Videos
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Storefront renderer and visitor AJAX endpoints.
 */
class Msav_Storefront {

	/**
	 * Whether assets have been enqueued for this request already.
	 *
	 * @var bool
	 */
	protected static $assets_enqueued = false;

	/**
	 * Number of storefronts rendered in this request (unique ids).
	 *
	 * @var int
	 */
	protected static $instance_count = 0;

	/**
	 * Checkout creations allowed per visitor IP per hour.
	 */
	const THROTTLE_LIMIT = 10;

	/**
	 * Register the shortcode, the block, and the visitor endpoints.
	 */
	public static function init() {
		add_shortcode( 'malvyn_sell_ai_videos', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'wp_ajax_msav_create_checkout', array( __CLASS__, 'ajax_create_checkout' ) );
		add_action( 'wp_ajax_nopriv_msav_create_checkout', array( __CLASS__, 'ajax_create_checkout' ) );
		add_action( 'wp_ajax_msav_confirm_payment', array( __CLASS__, 'ajax_confirm_payment' ) );
		add_action( 'wp_ajax_nopriv_msav_confirm_payment', array( __CLASS__, 'ajax_confirm_payment' ) );
		add_action( 'wp_ajax_msav_job_status', array( __CLASS__, 'ajax_job_status' ) );
		add_action( 'wp_ajax_nopriv_msav_job_status', array( __CLASS__, 'ajax_job_status' ) );
	}

	/**
	 * Register the Gutenberg block from block.json, rendering on the
	 * server through the same code path as the shortcode.
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			MSAV_PLUGIN_DIR . 'block',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array $atts Shortcode attributes (unused in v1).
	 * @return string
	 */
	public static function render_shortcode( $atts ) {
		return self::render();
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes (unused in v1).
	 * @return string
	 */
	public static function render_block( $attributes ) {
		return self::render();
	}

	// -----------------------------------------------------------------
	// Rendering
	// -----------------------------------------------------------------

	/**
	 * Render the storefront (plus the tracking panel when the URL
	 * carries a visitor token).
	 *
	 * @return string HTML.
	 */
	public static function render() {
		self::enqueue_assets();
		self::$instance_count++;

		$options = Msav_Admin::get_options();
		$accent  = sanitize_hex_color( $options['accent_color'] );
		if ( ! $accent ) {
			$accent = Msav_Admin::default_options()['accent_color'];
		}

		ob_start();
		?>
		<div class="msav-storefront msav-layout-<?php echo esc_attr( $options['layout'] ); ?>" style="--msav-accent: <?php echo esc_attr( $accent ); ?>;">
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_tracking_panel escapes its values.
			echo self::render_tracking_panel();
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_shop escapes its values.
			echo self::render_shop( $options );
			?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * The tracking panel for ?msav_track=<token>: live status of
	 * one purchase, the finished clip with a download link when
	 * ready, and the honest failure note when not.
	 *
	 * @return string HTML (empty when no token is in the URL).
	 */
	protected static function render_tracking_panel() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status view keyed by an unguessable token; no state changes.
		$token = isset( $_GET['msav_track'] ) ? sanitize_text_field( wp_unslash( $_GET['msav_track'] ) ) : '';
		if ( '' === $token ) {
			return '';
		}
		$post = Msav_Jobs::find_by_token( $token );
		ob_start();
		?>
		<div class="msav-tracking" data-msav-token="<?php echo esc_attr( $token ); ?>" <?php echo isset( $_GET['msav_session'] ) ? 'data-msav-confirm="1"' : ''; ?>>
			<?php if ( ! $post ) : ?>
				<p class="msav-tracking-note"><?php esc_html_e( 'This tracking link was not recognised. If you just paid, keep the link from your checkout page and try again in a moment.', 'malvyn-sell-ai-videos' ); ?></p>
			<?php else : ?>
				<?php
				$payload = Msav_Jobs::job_payload( $post );
				$status  = $payload['status'];
				?>
				<h3 class="msav-tracking-heading"><?php esc_html_e( 'Your video', 'malvyn-sell-ai-videos' ); ?></h3>
				<p class="msav-tracking-status" data-msav-status="<?php echo esc_attr( $status ); ?>">
					<strong><?php echo esc_html( $payload['title'] ); ?></strong> —
					<span class="msav-tracking-label"><?php echo esc_html( Msav_Jobs::status_label( $status ) ); ?></span>
				</p>
				<?php if ( 'imported' === $status && $payload['media_url'] ) : ?>
					<video class="msav-tracking-video" controls preload="metadata" src="<?php echo esc_url( $payload['media_url'] ); ?>"></video>
					<p><a class="msav-download" href="<?php echo esc_url( $payload['media_url'] ); ?>" download><?php esc_html_e( 'Download your video', 'malvyn-sell-ai-videos' ); ?></a></p>
				<?php elseif ( 'failed' === $status || 'import_failed' === $status ) : ?>
					<p class="msav-tracking-note"><?php esc_html_e( 'This generation failed. Your payment is refunded by the site owner — the sale has been flagged for them. If your refund has not arrived within a few days, please contact the site.', 'malvyn-sell-ai-videos' ); ?></p>
				<?php elseif ( 'expired' === $status ) : ?>
					<p class="msav-tracking-note"><?php esc_html_e( 'This checkout was not completed, so nothing was charged and no video was started. You can buy again below whenever you are ready.', 'malvyn-sell-ai-videos' ); ?></p>
				<?php else : ?>
					<p class="msav-tracking-note"><?php esc_html_e( 'Keep this page link — it is your private window on this purchase. The finished video will appear right here.', 'malvyn-sell-ai-videos' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * The shop itself: the purchase forms, or the owner's paused
	 * message when the storefront cannot sell.
	 *
	 * @param array $options Plugin options.
	 * @return string HTML.
	 */
	protected static function render_shop( $options ) {
		$status = Msav_Pricing::storefront_status();
		if ( ! $status['open'] ) {
			return '<div class="msav-closed"><p>' . esc_html( $options['closed_message'] ) . '</p></div>';
		}

		$items    = Msav_Pricing::offered_items();
		$balance  = Msav_Pricing::balance();
		$services = array();
		foreach ( $items as $item ) {
			$services[ $item['service'] ] = true;
		}
		$tiers = array();
		foreach ( $items as $item ) {
			if ( 'video' === $item['service'] ) {
				$tiers[] = $item['tier'];
			}
		}

		ob_start();
		?>
		<div class="msav-columns">
			<aside class="msav-controls" aria-label="<?php esc_attr_e( 'Purchase controls', 'malvyn-sell-ai-videos' ); ?>">
				<?php if ( count( $services ) > 1 ) : ?>
					<div class="msav-control">
						<label for="<?php echo esc_attr( self::uid( 'service' ) ); ?>"><?php esc_html_e( 'Service', 'malvyn-sell-ai-videos' ); ?></label>
						<select class="msav-service-select" id="<?php echo esc_attr( self::uid( 'service' ) ); ?>">
							<?php foreach ( array_keys( $services ) as $service ) : ?>
								<option value="<?php echo esc_attr( $service ); ?>"><?php echo esc_html( 'lipsync' === $service ? __( 'Lip Sync', 'malvyn-sell-ai-videos' ) : __( 'Video Generation', 'malvyn-sell-ai-videos' ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php endif; ?>

				<?php if ( isset( $services['video'] ) ) : ?>
					<div class="msav-video-controls">
						<?php if ( $options['show_tier'] && count( $tiers ) > 1 ) : ?>
							<div class="msav-control">
								<span class="msav-control-label" id="<?php echo esc_attr( self::uid( 'tier-label' ) ); ?>"><?php esc_html_e( 'Quality tier', 'malvyn-sell-ai-videos' ); ?></span>
								<div class="msav-tier-group" role="radiogroup" aria-labelledby="<?php echo esc_attr( self::uid( 'tier-label' ) ); ?>">
									<?php
									$labels = array(
										'standard' => __( 'Standard', 'malvyn-sell-ai-videos' ),
										'premium'  => __( 'Premium', 'malvyn-sell-ai-videos' ),
										'ultra'    => __( 'Ultra', 'malvyn-sell-ai-videos' ),
									);
									foreach ( $tiers as $i => $tier ) :
										$unavailable = ! is_wp_error( $balance ) && ! Msav_Pricing::balance_covers( Msav_Pricing::video_credit_cost( $tier, 10 ) );
										?>
										<label class="msav-tier">
											<input type="radio" name="msav_tier" value="<?php echo esc_attr( $tier ); ?>" <?php checked( $i, 0 ); ?> <?php disabled( $unavailable ); ?> />
											<?php echo esc_html( $labels[ $tier ] ); ?> ·
											<?php echo esc_html( Msav_Pricing::format_money( (float) Msav_Pricing::retail_decimal( 'video', $tier, 10 ) ) ); ?>
											<?php if ( $unavailable ) : ?>
												<span class="msav-unavailable"><?php esc_html_e( '(temporarily unavailable)', 'malvyn-sell-ai-videos' ); ?></span>
											<?php endif; ?>
										</label>
									<?php endforeach; ?>
								</div>
							</div>
						<?php endif; ?>

						<?php if ( $options['show_duration'] ) : ?>
							<div class="msav-control">
								<label for="<?php echo esc_attr( self::uid( 'duration' ) ); ?>"><?php esc_html_e( 'Duration', 'malvyn-sell-ai-videos' ); ?></label>
								<select class="msav-duration-select" id="<?php echo esc_attr( self::uid( 'duration' ) ); ?>">
									<option value="5"><?php esc_html_e( '5 seconds', 'malvyn-sell-ai-videos' ); ?></option>
									<option value="10" selected><?php esc_html_e( '10 seconds', 'malvyn-sell-ai-videos' ); ?></option>
								</select>
							</div>
						<?php endif; ?>

						<div class="msav-control">
							<label for="<?php echo esc_attr( self::uid( 'aspect' ) ); ?>"><?php esc_html_e( 'Aspect ratio', 'malvyn-sell-ai-videos' ); ?></label>
							<select class="msav-aspect-select" id="<?php echo esc_attr( self::uid( 'aspect' ) ); ?>">
								<option value="16:9">16:9</option>
								<option value="9:16">9:16</option>
								<option value="1:1">1:1</option>
							</select>
						</div>
					</div>
				<?php endif; ?>

				<p class="msav-price" aria-live="polite"></p>
			</aside>

			<div class="msav-main">
				<?php if ( isset( $services['video'] ) ) : ?>
					<form class="msav-form msav-form-video" novalidate>
						<?php if ( ( ! $options['show_tier'] || count( $tiers ) <= 1 ) && $tiers ) : ?>
							<input type="hidden" class="msav-fixed-tier" value="<?php echo esc_attr( $tiers[0] ); ?>" />
						<?php endif; ?>
						<label class="msav-prompt-label" for="<?php echo esc_attr( self::uid( 'prompt' ) ); ?>"><?php esc_html_e( 'Describe your video', 'malvyn-sell-ai-videos' ); ?></label>
						<textarea class="msav-prompt" id="<?php echo esc_attr( self::uid( 'prompt' ) ); ?>" rows="4" placeholder="<?php esc_attr_e( 'Aerial view of a coastline at sunrise, gentle waves, slow camera drift…', 'malvyn-sell-ai-videos' ); ?>"></textarea>
						<button type="submit" class="msav-submit"><?php echo esc_html( $options['button_label'] ); ?></button>
						<p class="msav-form-note"><?php esc_html_e( 'You pay securely through Stripe. Your video is generated after payment, and this page becomes your private tracking link.', 'malvyn-sell-ai-videos' ); ?></p>
					</form>
				<?php endif; ?>

				<?php if ( isset( $services['lipsync'] ) ) : ?>
					<form class="msav-form msav-form-lipsync" <?php echo isset( $services['video'] ) ? 'hidden' : ''; ?> novalidate enctype="multipart/form-data">
						<label class="msav-prompt-label" for="<?php echo esc_attr( self::uid( 'source' ) ); ?>"><?php esc_html_e( 'Your video file', 'malvyn-sell-ai-videos' ); ?></label>
						<input type="file" class="msav-source-file" id="<?php echo esc_attr( self::uid( 'source' ) ); ?>" accept="video/mp4,video/quicktime,video/webm" />
						<label class="msav-prompt-label" for="<?php echo esc_attr( self::uid( 'audio' ) ); ?>"><?php esc_html_e( 'Your audio file', 'malvyn-sell-ai-videos' ); ?></label>
						<input type="file" class="msav-audio-file" id="<?php echo esc_attr( self::uid( 'audio' ) ); ?>" accept="audio/mpeg,audio/wav,audio/x-wav,audio/mp4,audio/ogg" />
						<p class="msav-form-note">
							<?php
							printf(
								/* translators: %s: the owner's flat Lip Sync price. */
								esc_html__( 'One flat price per job: %s. The finished clip syncs the speaker in your video to your audio.', 'malvyn-sell-ai-videos' ),
								esc_html( Msav_Pricing::format_money( (float) Msav_Pricing::retail_decimal( 'lipsync', '', 10 ) ) )
							);
							?>
						</p>
						<button type="submit" class="msav-submit"><?php echo esc_html( $options['button_label'] ); ?></button>
					</form>
				<?php endif; ?>

				<div class="msav-message" role="status" aria-live="polite"></div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Unique-ish element id suffix per storefront instance.
	 *
	 * @param string $part Element name.
	 * @return string
	 */
	protected static function uid( $part ) {
		return 'msav-' . $part . '-' . max( 1, self::$instance_count );
	}

	/**
	 * Enqueue the storefront's CSS/JS once per request, with the
	 * price map the UI needs (owner's retail prices, formatted and
	 * in minor units).
	 */
	protected static function enqueue_assets() {
		if ( self::$assets_enqueued ) {
			return;
		}
		self::$assets_enqueued = true;

		wp_enqueue_style(
			'msav-storefront',
			MSAV_PLUGIN_URL . 'assets/css/storefront.css',
			array(),
			MSAV_VERSION
		);
		wp_enqueue_script(
			'msav-storefront',
			MSAV_PLUGIN_URL . 'assets/js/storefront.js',
			array(),
			MSAV_VERSION,
			true
		);

		$prices = array();
		foreach ( array( 'standard', 'premium', 'ultra' ) as $tier ) {
			foreach ( array( 5, 10 ) as $duration ) {
				$minor = Msav_Pricing::retail_minor( 'video', $tier, $duration );
				if ( null !== $minor ) {
					$prices[ 'video_' . $tier . '_' . $duration ] = array(
						'minor'   => $minor,
						'display' => Msav_Pricing::format_money( Msav_Pricing::from_minor_units( $minor, Msav_Pricing::currency() ) ),
					);
				}
			}
		}
		$lipsync_minor = Msav_Pricing::retail_minor( 'lipsync', '', 10 );
		if ( null !== $lipsync_minor ) {
			$prices['lipsync'] = array(
				'minor'   => $lipsync_minor,
				'display' => Msav_Pricing::format_money( Msav_Pricing::from_minor_units( $lipsync_minor, Msav_Pricing::currency() ) ),
			);
		}

		wp_localize_script(
			'msav-storefront',
			'msavStorefront',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'msav_storefront_nonce' ),
				'prices'       => $prices,
				'pollInterval' => 15000,
				'strings'      => array(
					'working'    => __( 'Working…', 'malvyn-sell-ai-videos' ),
					'redirecting' => __( 'Taking you to secure checkout…', 'malvyn-sell-ai-videos' ),
					'needPrompt' => __( 'Please describe the video you want to create.', 'malvyn-sell-ai-videos' ),
					'needFiles'  => __( 'Please choose both a video file and an audio file.', 'malvyn-sell-ai-videos' ),
					'networkError' => __( 'Something went wrong. Please try again.', 'malvyn-sell-ai-videos' ),
					/* translators: %s: formatted price. */
					'priceLabel' => __( 'Price: %s', 'malvyn-sell-ai-videos' ),
				),
			)
		);
	}

	// -----------------------------------------------------------------
	// Visitor AJAX endpoints
	// -----------------------------------------------------------------

	/**
	 * Count this visitor IP's recent checkout creations (simple
	 * anti-abuse throttle for the public endpoint).
	 *
	 * @return bool True when the visitor may create another checkout.
	 */
	protected static function throttle_ok() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key   = 'msav_throttle_' . md5( $ip );
		$count = (int) get_transient( $key );
		if ( $count >= self::THROTTLE_LIMIT ) {
			return false;
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * AJAX: validate a purchase, guard the owner's balance, create
	 * the sale record and the Stripe Checkout session, and return
	 * the checkout URL. No generation happens here — payment first.
	 */
	public static function ajax_create_checkout() {
		check_ajax_referer( 'msav_storefront_nonce', 'nonce' );

		if ( ! self::throttle_ok() ) {
			wp_send_json_error( array( 'message' => __( 'Too many checkout attempts. Please wait a little and try again.', 'malvyn-sell-ai-videos' ) ), 429 );
		}

		$options = Msav_Admin::get_options();
		$status  = Msav_Pricing::storefront_status();
		if ( ! $status['open'] ) {
			wp_send_json_error( array( 'message' => $options['closed_message'] ) );
		}

		$service = isset( $_POST['service'] ) ? sanitize_key( wp_unslash( $_POST['service'] ) ) : '';
		if ( ! in_array( $service, Msav_Admin::enabled_services(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'That service is not available.', 'malvyn-sell-ai-videos' ) ) );
		}

		$return_url = self::validated_return_url( isset( $_POST['return_url'] ) ? esc_url_raw( wp_unslash( $_POST['return_url'] ) ) : '' );

		$data = array(
			'service'    => $service,
			'return_url' => $return_url,
		);

		if ( 'video' === $service ) {
			$prompt = isset( $_POST['prompt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompt'] ) ) : '';
			if ( '' === $prompt ) {
				wp_send_json_error( array( 'message' => __( 'Please describe the video you want to create.', 'malvyn-sell-ai-videos' ) ) );
			}
			$tier = isset( $_POST['tier'] ) ? sanitize_key( wp_unslash( $_POST['tier'] ) ) : 'standard';
			if ( ! in_array( $tier, array( 'standard', 'premium', 'ultra' ), true ) ) {
				$tier = 'standard';
			}
			$duration = isset( $_POST['duration_s'] ) ? (int) $_POST['duration_s'] : 10;
			if ( ! in_array( $duration, array( 5, 10 ), true ) ) {
				$duration = 10;
			}
			$aspect = isset( $_POST['aspect_ratio'] ) ? sanitize_text_field( wp_unslash( $_POST['aspect_ratio'] ) ) : '16:9';
			if ( ! in_array( $aspect, array( '16:9', '9:16', '1:1' ), true ) ) {
				$aspect = '16:9';
			}
			$data['prompt']       = $prompt;
			$data['tier']         = $tier;
			$data['duration_s']   = $duration;
			$data['aspect_ratio'] = $aspect;
			$item_label           = sprintf(
				/* translators: 1: tier name, 2: duration in seconds. */
				__( 'AI Video — %1$s (%2$ds)', 'malvyn-sell-ai-videos' ),
				ucfirst( $tier ),
				$duration
			);
		} else {
			$uploads = self::handle_lipsync_uploads();
			if ( is_wp_error( $uploads ) ) {
				wp_send_json_error( array( 'message' => $uploads->get_error_message() ) );
			}
			$data = array_merge( $data, $uploads );
			$item_label = __( 'Lip Sync video', 'malvyn-sell-ai-videos' );
		}

		$retail_minor = Msav_Pricing::retail_minor( $service, isset( $data['tier'] ) ? $data['tier'] : '', isset( $data['duration_s'] ) ? $data['duration_s'] : 10 );
		if ( null === $retail_minor || $retail_minor <= 0 ) {
			self::delete_upload_files( $data );
			wp_send_json_error( array( 'message' => __( 'That item is not on sale right now.', 'malvyn-sell-ai-videos' ) ) );
		}

		// The balance guardrail, per job: never take a visitor's
		// money for a generation the owner's credits cannot start.
		$credits = Msav_Pricing::credit_cost( $service, isset( $data['tier'] ) ? $data['tier'] : '', isset( $data['duration_s'] ) ? $data['duration_s'] : 10 );
		if ( ! Msav_Pricing::balance_covers( $credits ) ) {
			self::delete_upload_files( $data );
			wp_send_json_error( array( 'message' => $options['closed_message'] ) );
		}

		$post_id = Msav_Jobs::create_pending_record( $data );
		if ( is_wp_error( $post_id ) ) {
			self::delete_upload_files( $data );
			wp_send_json_error( array( 'message' => __( 'Something went wrong. Please try again.', 'malvyn-sell-ai-videos' ) ) );
		}
		$post  = get_post( $post_id );
		$token = (string) get_post_meta( $post_id, '_msav_token', true );

		$success_url = add_query_arg(
			array(
				'msav_track'   => $token,
				'msav_session' => '{CHECKOUT_SESSION_ID}',
			),
			$return_url
		);
		$cancel_url  = add_query_arg( array( 'msav_track' => $token ), $return_url );

		$session = Msav_Stripe::create_checkout_session(
			array(
				'amount_minor' => $retail_minor,
				'currency'     => Msav_Pricing::currency(),
				'product_name' => sprintf( '%s — %s', get_bloginfo( 'name' ), $item_label ),
				'success_url'  => $success_url,
				'cancel_url'   => $cancel_url,
				'metadata'     => array( 'msav_record' => (string) $post_id ),
			)
		);
		if ( is_wp_error( $session ) || ! isset( $session['id'] ) || ! isset( $session['url'] ) ) {
			// No checkout, no sale: retire the record and any uploads.
			update_post_meta( $post_id, '_msav_status', 'expired' );
			Msav_Jobs::cleanup_uploads( $post );
			wp_send_json_error( array( 'message' => is_wp_error( $session ) ? $session->get_error_message() : __( 'Checkout could not be started. Please try again.', 'malvyn-sell-ai-videos' ) ) );
		}

		update_post_meta( $post_id, '_msav_stripe_session', sanitize_text_field( (string) $session['id'] ) );

		wp_send_json_success(
			array(
				'checkout_url' => (string) $session['url'],
				'track_url'    => Msav_Jobs::track_url( $post ),
			)
		);
	}

	/**
	 * AJAX: confirm a purchase's payment (server-side, via Stripe)
	 * and start its generation. Keyed by the visitor token; the
	 * session id the browser carries is never trusted — the record's
	 * stored session is the one read back.
	 */
	public static function ajax_confirm_payment() {
		check_ajax_referer( 'msav_storefront_nonce', 'nonce' );
		$post = self::record_from_request();
		if ( ! $post ) {
			wp_send_json_error( array( 'message' => __( 'This tracking link was not recognised.', 'malvyn-sell-ai-videos' ) ), 404 );
		}
		wp_send_json_success( Msav_Jobs::confirm_and_submit( $post ) );
	}

	/**
	 * AJAX: live status for one purchase, by token. A record still
	 * awaiting payment gets a fresh server-side confirmation check
	 * here too, so the tracking page settles even when the visitor
	 * never lands on the success URL.
	 */
	public static function ajax_job_status() {
		check_ajax_referer( 'msav_storefront_nonce', 'nonce' );
		$post = self::record_from_request();
		if ( ! $post ) {
			wp_send_json_error( array( 'message' => __( 'This tracking link was not recognised.', 'malvyn-sell-ai-videos' ) ), 404 );
		}
		if ( 'awaiting_payment' === (string) get_post_meta( $post->ID, '_msav_status', true ) ) {
			wp_send_json_success( Msav_Jobs::confirm_and_submit( $post ) );
		}
		$payload          = Msav_Jobs::job_payload( $post );
		$payload['label'] = Msav_Jobs::status_label( $payload['status'] );
		wp_send_json_success( $payload );
	}

	/**
	 * Resolve the job record for a visitor AJAX call from its token.
	 *
	 * @return WP_Post|null
	 */
	protected static function record_from_request() {
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		return Msav_Jobs::find_by_token( $token );
	}

	/**
	 * Validate the page URL the visitor is buying from: same site,
	 * query stripped (the plugin adds its own parameters).
	 *
	 * @param string $url Candidate URL from the browser.
	 * @return string
	 */
	protected static function validated_return_url( $url ) {
		$fallback = home_url( '/' );
		if ( '' === $url ) {
			return $fallback;
		}
		$host       = wp_parse_url( $url, PHP_URL_HOST );
		$home_host  = wp_parse_url( $fallback, PHP_URL_HOST );
		if ( ! $host || $host !== $home_host ) {
			return $fallback;
		}
		$parts = wp_parse_url( $url );
		$clean = ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . $host;
		if ( isset( $parts['port'] ) ) {
			$clean .= ':' . $parts['port'];
		}
		$clean .= isset( $parts['path'] ) ? $parts['path'] : '/';
		return $clean;
	}

	// -----------------------------------------------------------------
	// Lip Sync uploads
	// -----------------------------------------------------------------

	/**
	 * Send uploads into a dedicated pending folder.
	 *
	 * @param array $dirs Upload directory data.
	 * @return array
	 */
	public static function pending_upload_dir( $dirs ) {
		$dirs['subdir'] = '/msav-pending';
		$dirs['path']   = $dirs['basedir'] . '/msav-pending';
		$dirs['url']    = $dirs['baseurl'] . '/msav-pending';
		return $dirs;
	}

	/**
	 * Validate and store the visitor's Lip Sync files. Files land in
	 * uploads/msav-pending/ and their URLs go to the service after
	 * payment; the files are deleted when the job finishes.
	 *
	 * @return array|WP_Error {source_url, audio_url, source_file, audio_file}
	 */
	protected static function handle_lipsync_uploads() {
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$specs = array(
			'source' => array(
				'field' => 'source_file',
				'exts'  => array( 'mp4', 'mov', 'webm' ),
				'max'   => 100 * 1024 * 1024,
				'label' => __( 'video', 'malvyn-sell-ai-videos' ),
			),
			'audio'  => array(
				'field' => 'audio_file',
				'exts'  => array( 'mp3', 'wav', 'm4a', 'ogg' ),
				'max'   => 25 * 1024 * 1024,
				'label' => __( 'audio', 'malvyn-sell-ai-videos' ),
			),
		);

		$out = array();
		add_filter( 'upload_dir', array( __CLASS__, 'pending_upload_dir' ) );
		foreach ( $specs as $kind => $spec ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- the file array is validated by wp_handle_upload plus the checks below.
			$file = isset( $_FILES[ $spec['field'] ] ) && is_array( $_FILES[ $spec['field'] ] ) ? $_FILES[ $spec['field'] ] : null;
			if ( ! $file || ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] || empty( $file['tmp_name'] ) ) {
				remove_filter( 'upload_dir', array( __CLASS__, 'pending_upload_dir' ) );
				self::delete_upload_files( $out );
				return new WP_Error(
					'msav_upload_missing',
					sprintf(
						/* translators: %s: "video" or "audio". */
						__( 'Please choose a %s file to upload.', 'malvyn-sell-ai-videos' ),
						$spec['label']
					)
				);
			}
			if ( (int) $file['size'] > $spec['max'] ) {
				remove_filter( 'upload_dir', array( __CLASS__, 'pending_upload_dir' ) );
				self::delete_upload_files( $out );
				return new WP_Error(
					'msav_upload_too_big',
					sprintf(
						/* translators: 1: "video" or "audio", 2: size limit in MB. */
						__( 'That %1$s file is too large (limit %2$d MB).', 'malvyn-sell-ai-videos' ),
						$spec['label'],
						(int) ( $spec['max'] / ( 1024 * 1024 ) )
					)
				);
			}
			$ext = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, $spec['exts'], true ) ) {
				remove_filter( 'upload_dir', array( __CLASS__, 'pending_upload_dir' ) );
				self::delete_upload_files( $out );
				return new WP_Error(
					'msav_upload_type',
					sprintf(
						/* translators: 1: "video" or "audio", 2: allowed extensions. */
						__( 'That %1$s file type is not supported (use %2$s).', 'malvyn-sell-ai-videos' ),
						$spec['label'],
						implode( ', ', $spec['exts'] )
					)
				);
			}
			$handled = wp_handle_upload( $file, array( 'test_form' => false ) );
			if ( ! is_array( $handled ) || isset( $handled['error'] ) || empty( $handled['url'] ) ) {
				remove_filter( 'upload_dir', array( __CLASS__, 'pending_upload_dir' ) );
				self::delete_upload_files( $out );
				return new WP_Error(
					'msav_upload_failed',
					isset( $handled['error'] ) ? (string) $handled['error'] : __( 'The upload failed. Please try again.', 'malvyn-sell-ai-videos' )
				);
			}
			$out[ $kind . '_url' ]  = (string) $handled['url'];
			$out[ $kind . '_file' ] = isset( $handled['file'] ) ? (string) $handled['file'] : '';
		}
		remove_filter( 'upload_dir', array( __CLASS__, 'pending_upload_dir' ) );
		return $out;
	}

	/**
	 * Delete already-stored upload files from a partial data array
	 * (used when a later step of checkout creation fails).
	 *
	 * @param array $data Data possibly carrying source_file/audio_file.
	 */
	protected static function delete_upload_files( array $data ) {
		foreach ( array( 'source_file', 'audio_file' ) as $key ) {
			if ( ! empty( $data[ $key ] ) && file_exists( (string) $data[ $key ] ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				unlink( (string) $data[ $key ] );
			}
		}
	}
}
