<?php
/**
 * Lets a suite run at any time on the shared site: in this process only, with a secret,
 * a word table and settings of its own, so nothing left by another run is counted
 * and nothing of anybody else is deleted.
 *
 * @package Liberonda\Forms
 */

/**
 * @param string $mark Start of the titles of the forms of the suite.
 */
function liberonda_forms_isolate( $mark ) {
	global $wpdb;

	// Default settings, whatever the site or an interrupted run has set.
	add_filter( 'option_liberonda_forms_settings', '__return_empty_array' );

	// Counters, tokens and hashes are keyed by the secret: a new one shares none of them.
	$secret = bin2hex( random_bytes( 32 ) );
	add_filter(
		'pre_option_liberonda_forms_secret',
		function () use ( $secret ) {
			return $secret;
		}
	);

	// The words the site has learned stay where they are; a temporary table dies with the process.
	$real = $wpdb->prefix . 'liberonda_forms_words';
	$own  = $wpdb->prefix . 'lbftest_words';
	$wpdb->query( $wpdb->prepare( 'CREATE TEMPORARY TABLE %i LIKE %i', $own, $real ) );
	add_filter(
		'query',
		function ( $query ) use ( $real, $own ) {
			return str_replace( "`$real`", "`$own`", $query );
		}
	);
	$key = false;
	add_filter(
		'pre_option_liberonda_forms_words_key',
		function () use ( &$key ) {
			return $key;
		}
	);
	add_filter(
		'pre_update_option_liberonda_forms_words_key',
		function ( $value, $old ) use ( &$key ) {
			$key = $value;
			return $old;
		},
		10,
		2
	);

	// Forms an interrupted run left behind.
	$stale = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE title LIKE %s AND updated_at < %s', $wpdb->prefix . 'liberonda_forms_forms', $wpdb->esc_like( $mark ) . '%', gmdate( 'Y-m-d H:i:s', time() - 5 * MINUTE_IN_SECONDS ) ) ); // phpcs:ignore
	foreach ( $stale as $id ) {
		Liberonda\Forms\Forms::delete( (int) $id );
	}
}
