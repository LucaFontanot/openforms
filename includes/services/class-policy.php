<?php
/**
 * What the privacy policy of the site says about the services in use.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

use Liberonda\Forms\Captcha\Captcha;
use Liberonda\Forms\Install;

defined( 'ABSPATH' ) || exit;

/**
 * Suggested sentences for the page of WordPress about the privacy policy.
 *
 * @internal
 */
class Policy {

	/** What the published forms use, kept until one of them changes. */
	const USED = 'liberonda_forms_policy_used';

	/** Add hooks. */
	public static function init() {
		foreach ( array( 'published', 'status_changed', 'deleted' ) as $what ) {
			add_action( 'liberonda_forms_form_' . $what, array( self::class, 'forget' ) );
		}
	}

	/** A form changed: look again the next time. */
	public static function forget() {
		delete_transient( self::USED );
	}

	/**
	 * Choices of the published forms, from the version visitors see. Asked on every page of the
	 * panel, so the documents are read only after a change.
	 *
	 * @return array { services: ids, captchas: ids or "site", akismet: "on", "off" or "site" }, each without repeats.
	 */
	private static function used() {
		global $wpdb;
		$used = get_transient( self::USED );
		if ( is_array( $used ) ) {
			return $used;
		}
		$used = array(
			'services' => array(),
			'captchas' => array(),
			'akismet'  => array(),
		);
		// phpcs:ignore WordPress.DB
		$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT v.id FROM %i v JOIN %i f ON f.id = v.form_id AND f.version = v.version WHERE f.status = 'published'", Install::table( 'versions' ), Install::table( 'forms' ) ) );
		foreach ( $ids as $id ) {
			// One at a time: together they could be larger than the memory.
			$doc = json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT doc FROM %i WHERE id = %d', Install::table( 'versions' ), $id ) ), true ); // phpcs:ignore WordPress.DB
			foreach ( isset( $doc['integrations'] ) ? (array) $doc['integrations'] : array() as $name => $item ) {
				if ( ! empty( $item['enabled'] ) && ! empty( $item['feeds'] ) && in_array( true, array_column( (array) $item['feeds'], 'enabled' ), true ) ) {
					$used['services'][ $name ] = $name;
				}
			}
			$look    = isset( $doc['settings']['captcha'] ) ? (array) $doc['settings']['captcha'] : array();
			$captcha = isset( $look['provider'] ) ? $look['provider'] : 'site';
			$akismet = isset( $look['akismet'] ) ? $look['akismet'] : 'site';

			$used['captchas'][ $captcha ] = $captcha;
			$used['akismet'][ $akismet ]  = $akismet;
		}
		$used = array_map( 'array_values', $used );
		set_transient( self::USED, $used, DAY_IN_SECONDS );
		return $used;
	}

	/** @return string[] Empty while nothing leaves the site. */
	public static function texts() {
		Library::prime();
		$used  = self::used();
		$names = array();
		foreach ( Library::all() as $id => $service ) {
			if ( $service->outside() && $service->configured() && in_array( $id, $used['services'], true ) ) {
				$names[] = $service->name();
			}
		}
		$out = array();
		if ( $names ) {
			/* translators: %s: names of services. */
			$out[] = sprintf( __( 'Depending on the form, your answers are passed on to services we use for our work: %s. Each of them keeps the data under its own privacy policy. Deleting a message on this site does not delete the copy there: ask us, and we will have it deleted there too.', 'liberonda-forms' ), implode( ', ', $names ) );
		}
		// The choice of the site is named also before a form uses it.
		foreach ( array_unique( array_merge( array( Captcha::site()['provider'] ), $used['captchas'] ) ) as $id ) {
			$one = 'akismet' === $id ? null : Captcha::provider( $id );
			if ( ! $one || ! $one->configured() ) {
				continue;
			}
			/* translators: %s: name of a service. */
			$out[] = sprintf( __( 'Our forms are protected from programs by %s. Its content is loaded into the page from the servers of that company, which receives your IP address and data about your browser.', 'liberonda-forms' ), $one->name() );
		}
		if ( ( Captcha::site()['akismet'] || in_array( 'on', $used['akismet'], true ) ) && Captcha::provider( 'akismet' )->configured() ) {
			$out[] = __( 'To recognise unwanted messages, the text of your message, your name, your e-mail address, your IP address and data about your browser are checked by Akismet.', 'liberonda-forms' );
		}
		return $out;
	}
}
