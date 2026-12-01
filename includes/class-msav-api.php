<?php
/**
 * API client for the Malvyn generation service.
 *
 * Implements the plugin side of API contract v1: Bearer key auth,
 * idempotency keys on every POST, and WP_Error values shaped after
 * the service's error responses (401 / 402 / 422). All generation,
 * credit and refund logic lives server-side in the service; this
 * client only carries jobs and displays results.
 *
 * @package Malvyn_Sell_AI_Videos
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin client over wp_remote_* for the generation service.
 */
class Msav_API {

	/**
	 * Get the configured API base URL (no trailing slash).
	 *
	 * @return string
	 */
	public static function base_url() {
		$options = get_option( MSAV_OPTION_KEY, array() );
		$base    = isset( $options['api_base_url'] ) && '' !== $options['api_base_url']
			? $options['api_base_url']
			: MSAV_DEFAULT_API_BASE;
		return untrailingslashit( $base );
	}

	/**
	 * Get the stored API key, or an empty string when not connected.
	 *
	 * @return string
	 */
	public static function api_key() {
		$options = get_option( MSAV_OPTION_KEY, array() );
		return isset( $options['api_key'] ) ? trim( (string) $options['api_key'] ) : '';
	}

	/**
	 * Whether an API key has been saved.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return '' !== self::api_key();
	}

	/**
	 * Perform a request against the service.
	 *
	 * @param string     $method HTTP method (GET or POST).
	 * @param string     $path   Path relative to the base URL, e.g. "/account".
	 * @param array|null $body   JSON body for POSTs, or null.
	 * @return array|WP_Error Decoded response body on success, WP_Error on failure.
	 *                        For 402 responses the WP_Error data carries
	 *                        array( 'balance' => int, 'required' => int ).
	 */
	protected static function request( $method, $path, $body = null ) {
		$key = self::api_key();
		if ( '' === $key ) {
			return new WP_Error(
				'msav_no_api_key',
				__( 'No API key is configured. An administrator can connect one under Malvyn Sell AI Videos settings.', 'malvyn-sell-ai-videos' )
			);
		}

		$headers = array(
			'Authorization' => 'Bearer ' . $key,
			'Accept'        => 'application/json',
		);

		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => $headers,
		);

		if ( 'POST' === $method ) {
			$headers['Content-Type']    = 'application/json';
			$headers['Idempotency-Key'] = wp_generate_uuid4();
			$args['headers']            = $headers;
			$args['body']               = wp_json_encode( null === $body ? new stdClass() : $body );
		}

		$response = wp_remote_request( self::base_url() . $path, $args );

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'msav_http_error',
				sprintf(
					/* translators: %s: transport error message from WordPress. */
					__( 'Could not reach the generation service: %s', 'malvyn-sell-ai-videos' ),
					$response->get_error_message()
				)
			);
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$raw     = wp_remote_retrieve_body( $response );
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			$decoded = array();
		}

		if ( 200 === $code || 201 === $code ) {
			return $decoded;
		}

		switch ( $code ) {
			case 401:
				return new WP_Error(
					'msav_unauthorized',
					__( 'The API key was not accepted. Check the key in Malvyn Sell AI Videos settings and try again.', 'malvyn-sell-ai-videos' )
				);
			case 402:
				return new WP_Error(
					'msav_insufficient_credits',
					__( 'Not enough credits on your account for this generation.', 'malvyn-sell-ai-videos' ),
					array(
						'balance'  => isset( $decoded['balance'] ) ? (int) $decoded['balance'] : 0,
						'required' => isset( $decoded['required'] ) ? (int) $decoded['required'] : 0,
					)
				);
			case 422:
				$message = isset( $decoded['message'] ) && '' !== $decoded['message']
					? (string) $decoded['message']
					: __( 'The generation service rejected the request.', 'malvyn-sell-ai-videos' );
				return new WP_Error( 'msav_invalid_request', $message );
			default:
				return new WP_Error(
					'msav_service_error',
					sprintf(
						/* translators: %d: HTTP status code returned by the service. */
						__( 'The generation service returned an unexpected response (HTTP %d). Please try again shortly.', 'malvyn-sell-ai-videos' ),
						$code
					)
				);
		}
	}

	/**
	 * GET /account — account name, credit balance, enabled services, rates.
	 *
	 * @return array|WP_Error
	 */
	public static function get_account() {
		return self::request( 'GET', '/account' );
	}

	/**
	 * POST /jobs — submit a generation job.
	 *
	 * Video body:   service, tier, prompt, duration_s, aspect_ratio.
	 * LipSync body: service, source_url, audio_url.
	 *
	 * @param array $body Job body per the contract.
	 * @return array|WP_Error 201 body: job_id, status, credits_charged.
	 */
	public static function submit_job( array $body ) {
		return self::request( 'POST', '/jobs', $body );
	}

	/**
	 * GET /jobs/{id} — job status, result URL, charge and refund amounts.
	 *
	 * @param string $job_id Service-side job identifier.
	 * @return array|WP_Error
	 */
	public static function get_job( $job_id ) {
		return self::request( 'GET', '/jobs/' . rawurlencode( $job_id ) );
	}

	/**
	 * Test the stored key by reading the account. Used by the settings
	 * screen's "Test connection" button.
	 *
	 * @return array|WP_Error Account payload on success.
	 */
	public static function test_connection() {
		return self::get_account();
	}
}
