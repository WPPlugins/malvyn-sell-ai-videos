<?php
/**
 * Malvyn Sell AI Videos — uninstall cleanup.
 *
 * Removes the plugin's options, cached account transient, throttle
 * transients, scheduled polling event, and all local sales records
 * (including any leftover visitor upload files referenced by those
 * records). Media Library clips imported from finished jobs are
 * the site owner's property and are deliberately NOT deleted.
 *
 * @package Malvyn_Sell_AI_Videos
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Options and transients.
delete_option( 'msav_options' );
delete_transient( 'msav_account_cache' );

// Scheduled polling event.
$msav_timestamp = wp_next_scheduled( 'msav_poll_jobs' );
if ( $msav_timestamp ) {
	wp_unschedule_event( $msav_timestamp, 'msav_poll_jobs' );
}
wp_clear_scheduled_hook( 'msav_poll_jobs' );

// Sales records (posts + their meta). Leftover pending uploads are
// removed with their records; imported Media Library attachments
// are left untouched on purpose.
$msav_records = get_posts(
	array(
		'post_type'      => 'msav_job',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $msav_records as $msav_record_id ) {
	foreach ( array( '_msav_source_file', '_msav_audio_file' ) as $msav_file_key ) {
		$msav_path = (string) get_post_meta( (int) $msav_record_id, $msav_file_key, true );
		if ( '' !== $msav_path && file_exists( $msav_path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			unlink( $msav_path );
		}
	}
	wp_delete_post( (int) $msav_record_id, true );
}
