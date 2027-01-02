<?php
/**
 * What the analytics services need to know about a visit.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Cookies that Google Analytics and Meta have set on this site already. They are only read, and
 * only for a form that reports to one of the two. Nothing is set.
 *
 * @internal
 */
class Visit {

	/** Name in the data of an entry. */
	const META = 'lbf-visit';

	/** Adds it to the data that other plugins keep with an entry. */
	public static function note( $meta, $form_id, $request = null, $context = array() ) {
		if ( isset( $context['source'] ) && 'api' === $context['source'] ) {
			// Sent by code: the cookies are of somebody else.
			return $meta;
		}
		$doc   = Forms::published( (int) $form_id );
		$wants = static function ( $id ) use ( $doc ) {
			$item = isset( $doc['integrations'][ $id ] ) ? $doc['integrations'][ $id ] : array();
			return ! empty( $item['enabled'] ) && ! empty( $item['feeds'] ) && in_array( true, array_column( $item['feeds'], 'enabled' ), true );
		};
		$seen  = array();
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- each value must match a strict pattern.
		$cookie = static function ( $name, $pattern ) {
			return isset( $_COOKIE[ $name ] ) && is_string( $_COOKIE[ $name ] ) && preg_match( $pattern, wp_unslash( $_COOKIE[ $name ] ), $m ) ? $m[ count( $m ) - 1 ] : '';
		};
		// phpcs:enable
		if ( $wants( 'ga4' ) ) {
			$service            = Library::get( 'ga4' );
			$stream             = preg_replace( '/^G-|[^A-Z0-9]/', '', strtoupper( trim( (string) $service->key( 'measurement_id' ) ) ) );
			$seen['ga']         = $cookie( '_ga', '/^GA\d\.\d+\.(\d{1,20}\.\d{1,20})$/D' );
			$seen['ga_session'] = $cookie( '_ga_' . $stream, '/^GS\d\.\d+\.s?(\d{5,15})\D/' );
		}
		if ( $wants( 'meta-capi' ) ) {
			$seen['fbp']   = $cookie( '_fbp', '/^(fb\.\d\.\d{5,20}\.\d{1,20})$/D' );
			$seen['fbc']   = $cookie( '_fbc', '/^(fb\.\d\.\d{5,20}\.[\w-]{1,300})$/D' );
			$seen['agent'] = isset( $_SERVER['HTTP_USER_AGENT'] ) ? Entries::cut( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 255 ) : '';
		}
		$seen = array_filter( $seen, 'strlen' );
		if ( $seen && is_array( $meta ) ) {
			$meta[ self::META ] = $seen;
		}
		return $meta;
	}
}
