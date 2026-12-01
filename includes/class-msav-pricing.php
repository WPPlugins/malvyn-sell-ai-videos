<?php
/**
 * Pricing, margin and balance-guardrail logic for Malvyn Sell AI Videos.
 *
 * Two money worlds meet here and are never mixed:
 *  - Wholesale: prepaid credits on the owner's Malvyn account. Rates
 *    (credits per 10 seconds, by tier) come from the service through
 *    GET /account; the service is the source of truth.
 *  - Retail: the owner's own prices, in the owner's own currency,
 *    collected through the owner's own Stripe account.
 *
 * The margin machinery (design v2.5) shows the owner their wholesale
 * cost next to every retail price: credits x the owner's cost per
 * credit, with a plain below-cost warning before anything goes live.
 *
 * @package Malvyn_Sell_AI_Videos
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure pricing calculations plus the balance guardrail.
 */
class Msav_Pricing {

	/**
	 * Contract default rates, used only when the service has not been
	 * reached yet. Live rates always come from GET /account.
	 *
	 * @return array
	 */
	public static function default_rates() {
		return array(
			'standard'        => 1,
			'premium'         => 3,
			'ultra'           => 6,
			'lipsync_per_10s' => 2,
		);
	}

	/**
	 * Current rates: the service's figures when reachable, defaults
	 * otherwise.
	 *
	 * @return array
	 */
	public static function rates() {
		$rates   = self::default_rates();
		$account = Msav_Admin::get_account_cached();
		if ( is_array( $account ) && isset( $account['rates'] ) && is_array( $account['rates'] ) ) {
			foreach ( $rates as $key => $default ) {
				if ( isset( $account['rates'][ $key ] ) ) {
					$rates[ $key ] = (int) $account['rates'][ $key ];
				}
			}
		}
		return $rates;
	}

	/**
	 * Credit cost of a video generation, mirroring the service's
	 * rule: the per-10s tier rate scaled by duration, rounded up,
	 * minimum one credit.
	 *
	 * @param string $tier      standard|premium|ultra.
	 * @param int    $duration_s 5 or 10.
	 * @return int
	 */
	public static function video_credit_cost( $tier, $duration_s ) {
		$rates = self::rates();
		$rate  = isset( $rates[ $tier ] ) ? (int) $rates[ $tier ] : 1;
		return max( 1, (int) ceil( $rate * (int) $duration_s / 10 ) );
	}

	/**
	 * Estimated credit cost of a Lip Sync job. The service charges
	 * per 10 seconds of source material and measures the real
	 * duration itself, so one 10-second unit is the floor estimate
	 * used for pricing display and the balance guardrail.
	 *
	 * @return int
	 */
	public static function lipsync_credit_cost() {
		$rates = self::rates();
		return max( 1, (int) $rates['lipsync_per_10s'] );
	}

	/**
	 * Credit cost for any storefront selection.
	 *
	 * @param string $service    video|lipsync.
	 * @param string $tier       Tier for video, '' for lipsync.
	 * @param int    $duration_s Duration for video.
	 * @return int
	 */
	public static function credit_cost( $service, $tier, $duration_s ) {
		if ( 'lipsync' === $service ) {
			return self::lipsync_credit_cost();
		}
		return self::video_credit_cost( $tier, $duration_s );
	}

	/**
	 * The owner's retail price for a selection, in decimal currency
	 * units, or null when the owner has not priced that item (it is
	 * not offered for sale). Video prices are set per 10 seconds and
	 * scale with duration; the Lip Sync price is flat per job.
	 *
	 * @param string $service    video|lipsync.
	 * @param string $tier       Tier for video, '' for lipsync.
	 * @param int    $duration_s Duration for video.
	 * @return float|null
	 */
	public static function retail_decimal( $service, $tier, $duration_s ) {
		$options = Msav_Admin::get_options();
		if ( 'lipsync' === $service ) {
			$raw = isset( $options['price_lipsync'] ) ? (string) $options['price_lipsync'] : '';
			return '' === $raw ? null : (float) $raw;
		}
		$key = 'price_' . $tier;
		$raw = isset( $options[ $key ] ) ? (string) $options[ $key ] : '';
		if ( '' === $raw ) {
			return null;
		}
		return (float) $raw * ( (int) $duration_s / 10 );
	}

	/**
	 * Retail price in the currency's minor units (what Stripe
	 * charges), or null when the item is not offered.
	 *
	 * @param string $service    video|lipsync.
	 * @param string $tier       Tier for video, '' for lipsync.
	 * @param int    $duration_s Duration for video.
	 * @return int|null
	 */
	public static function retail_minor( $service, $tier, $duration_s ) {
		$decimal = self::retail_decimal( $service, $tier, $duration_s );
		if ( null === $decimal ) {
			return null;
		}
		return self::to_minor_units( $decimal, self::currency() );
	}

	/**
	 * The owner's selling currency code.
	 *
	 * @return string
	 */
	public static function currency() {
		$options = Msav_Admin::get_options();
		$code    = isset( $options['currency'] ) ? strtoupper( (string) $options['currency'] ) : 'USD';
		return isset( self::currencies()[ $code ] ) ? $code : 'USD';
	}

	/**
	 * Currencies the storefront can price and charge in (v1 list:
	 * common two-decimal and zero-decimal Stripe currencies).
	 *
	 * @return array code => label.
	 */
	public static function currencies() {
		return array(
			'USD' => 'US Dollar (USD)',
			'EUR' => 'Euro (EUR)',
			'GBP' => 'British Pound (GBP)',
			'CAD' => 'Canadian Dollar (CAD)',
			'AUD' => 'Australian Dollar (AUD)',
			'NZD' => 'New Zealand Dollar (NZD)',
			'CHF' => 'Swiss Franc (CHF)',
			'SEK' => 'Swedish Krona (SEK)',
			'NOK' => 'Norwegian Krone (NOK)',
			'DKK' => 'Danish Krone (DKK)',
			'PLN' => 'Polish Zloty (PLN)',
			'SGD' => 'Singapore Dollar (SGD)',
			'HKD' => 'Hong Kong Dollar (HKD)',
			'JPY' => 'Japanese Yen (JPY)',
			'KRW' => 'South Korean Won (KRW)',
		);
	}

	/**
	 * Zero-decimal currencies: their minor unit is the currency unit
	 * itself, so Stripe amounts are whole numbers.
	 *
	 * @return array
	 */
	public static function zero_decimal_currencies() {
		return array( 'JPY', 'KRW' );
	}

	/**
	 * Convert a decimal amount to minor units for a currency.
	 *
	 * @param float  $decimal  Amount in currency units.
	 * @param string $currency Currency code.
	 * @return int
	 */
	public static function to_minor_units( $decimal, $currency ) {
		if ( in_array( strtoupper( (string) $currency ), self::zero_decimal_currencies(), true ) ) {
			return (int) round( (float) $decimal );
		}
		return (int) round( (float) $decimal * 100 );
	}

	/**
	 * Convert minor units back to a decimal amount.
	 *
	 * @param int    $minor    Amount in minor units.
	 * @param string $currency Currency code.
	 * @return float
	 */
	public static function from_minor_units( $minor, $currency ) {
		if ( in_array( strtoupper( (string) $currency ), self::zero_decimal_currencies(), true ) ) {
			return (float) $minor;
		}
		return (float) $minor / 100;
	}

	/**
	 * Format a decimal amount for display, with the currency symbol
	 * where one is unambiguous, the code otherwise.
	 *
	 * @param float  $decimal  Amount in currency units.
	 * @param string $currency Currency code (defaults to the owner's).
	 * @return string
	 */
	public static function format_money( $decimal, $currency = '' ) {
		$currency = '' !== $currency ? strtoupper( (string) $currency ) : self::currency();
		$symbols  = array(
			'USD' => '$',
			'CAD' => '$',
			'AUD' => '$',
			'NZD' => '$',
			'HKD' => '$',
			'SGD' => '$',
			'EUR' => '€',
			'GBP' => '£',
			'JPY' => '¥',
			'KRW' => '₩',
			'PLN' => 'zł',
		);
		$decimals = in_array( $currency, self::zero_decimal_currencies(), true ) ? 0 : 2;
		$number   = number_format( (float) $decimal, $decimals );
		if ( isset( $symbols[ $currency ] ) ) {
			return $symbols[ $currency ] . $number;
		}
		return $currency . ' ' . $number;
	}

	/**
	 * What one prepaid credit costs the owner, in their selling
	 * currency (owner-entered; credits load at 2.00 per credit —
	 * $40 first load (20 credits), then $10 increments, volume packs
	 * above that). Used only for the margin display — the
	 * service itself only ever sees credits.
	 *
	 * @return float
	 */
	public static function cost_per_credit() {
		$options = Msav_Admin::get_options();
		$value   = isset( $options['cost_per_credit'] ) ? (float) $options['cost_per_credit'] : 2.0;
		return $value >= 0 ? $value : 2.0;
	}

	/**
	 * Wholesale cost of a selection, in the owner's currency:
	 * credits x cost per credit.
	 *
	 * @param string $service    video|lipsync.
	 * @param string $tier       Tier for video, '' for lipsync.
	 * @param int    $duration_s Duration for video.
	 * @return float
	 */
	public static function wholesale_cost( $service, $tier, $duration_s ) {
		return self::credit_cost( $service, $tier, $duration_s ) * self::cost_per_credit();
	}

	/**
	 * The full margin picture for one sellable item, at the
	 * reference size (10 seconds for video, per job for Lip Sync).
	 *
	 * @param string $service video|lipsync.
	 * @param string $tier    Tier for video, '' for lipsync.
	 * @return array{credits:int, wholesale:float, retail:float|null, margin:float|null, below_cost:bool}
	 */
	public static function margin_row( $service, $tier ) {
		$duration  = 10;
		$credits   = self::credit_cost( $service, $tier, $duration );
		$wholesale = $credits * self::cost_per_credit();
		$retail    = self::retail_decimal( $service, $tier, $duration );
		$margin    = null === $retail ? null : $retail - $wholesale;
		return array(
			'credits'    => $credits,
			'wholesale'  => $wholesale,
			'retail'     => $retail,
			'margin'     => $margin,
			'below_cost' => null !== $margin && $margin < 0,
		);
	}

	/**
	 * Items the storefront can currently sell: enabled services with
	 * a price set. Video is offered per priced tier.
	 *
	 * @return array List of array( 'service' => ..., 'tier' => ... ).
	 */
	public static function offered_items() {
		$items   = array();
		$enabled = Msav_Admin::enabled_services();
		if ( in_array( 'video', $enabled, true ) ) {
			foreach ( array( 'standard', 'premium', 'ultra' ) as $tier ) {
				if ( null !== self::retail_decimal( 'video', $tier, 10 ) ) {
					$items[] = array(
						'service' => 'video',
						'tier'    => $tier,
					);
				}
			}
		}
		if ( in_array( 'lipsync', $enabled, true ) && null !== self::retail_decimal( 'lipsync', '', 10 ) ) {
			$items[] = array(
				'service' => 'lipsync',
				'tier'    => '',
			);
		}
		return $items;
	}

	/**
	 * The owner's current credit balance, from the cached account.
	 *
	 * @return int|WP_Error Balance, or WP_Error when the account
	 *                      cannot be read.
	 */
	public static function balance() {
		$account = Msav_Admin::get_account_cached();
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		return isset( $account['balance_credits'] ) ? (int) $account['balance_credits'] : 0;
	}

	/**
	 * The balance guardrail (design v2.5): the plant never extends
	 * credit, so a sale may only start when the owner's prepaid
	 * balance covers the job's credit cost. When the balance cannot
	 * even be read, the guardrail fails closed — the storefront
	 * pauses rather than selling blind.
	 *
	 * @param int $credits Credit cost of the job being sold.
	 * @return bool
	 */
	public static function balance_covers( $credits ) {
		$balance = self::balance();
		if ( is_wp_error( $balance ) ) {
			return false;
		}
		return $balance >= (int) $credits;
	}

	/**
	 * Storefront open/closed state with plain-language reasons,
	 * shared by the storefront renderer, the setup checklist and
	 * the checkout endpoint so all three always agree.
	 *
	 * Open requires: Malvyn account connected, Stripe connected,
	 * at least one priced item, and a readable balance above zero.
	 * (The per-job balance check happens again at checkout.)
	 *
	 * @return array{open:bool, reasons:string[]}
	 */
	public static function storefront_status() {
		$reasons = array();
		if ( ! Msav_API::is_connected() ) {
			$reasons[] = __( 'The Malvyn account is not connected yet.', 'malvyn-sell-ai-videos' );
		}
		if ( ! Msav_Stripe::is_connected() ) {
			$reasons[] = __( 'Stripe is not connected yet, so visitors cannot pay.', 'malvyn-sell-ai-videos' );
		}
		if ( ! self::offered_items() ) {
			$reasons[] = __( 'No prices are set for the enabled services yet.', 'malvyn-sell-ai-videos' );
		}
		if ( Msav_API::is_connected() ) {
			$balance = self::balance();
			if ( is_wp_error( $balance ) ) {
				$reasons[] = __( 'The credit balance could not be read, so selling is paused.', 'malvyn-sell-ai-videos' );
			} elseif ( $balance <= 0 ) {
				$reasons[] = __( 'The prepaid credit balance is empty, so selling is paused until it is topped up.', 'malvyn-sell-ai-videos' );
			}
		}
		return array(
			'open'    => empty( $reasons ),
			'reasons' => $reasons,
		);
	}
}
