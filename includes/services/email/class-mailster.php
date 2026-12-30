<?php
/**
 * Mailster.
 *
 * @package OpenForms
 */

namespace OpenForms\Services\Email;

use OpenForms\Services\Delivery;
use OpenForms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Mailster, by the functions of https://kb.mailster.co/mailster-for-developers/.
 *
 * @internal
 */
class Mailster extends Service {

	const ID = 'mailster';

	public function about(): array {
		return array(
			'name'     => 'Mailster',
			'category' => 'email',
			'text'     => __( 'Adds subscribers to the lists of the Mailster plugin on this site.', 'openforms' ),
			'link'     => '',
			'steps'    => array(
				__( 'Install and activate the plugin on this site: there is no key to enter.', 'openforms' ),
			),
		);
	}

	public function keys(): array {
		return array();
	}

	public function configured(): bool {
		return function_exists( 'mailster' );
	}

	public function outside(): bool {
		return false;
	}

	public function test() {
		return $this->configured() ? __( 'Installed on this site', 'openforms' ) : self::no( __( 'The plugin is not active on this site.', 'openforms' ) );
	}

	public function actions(): array {
		return array(
			'subscribe' => array(
				'label'  => __( 'Add or update a subscriber', 'openforms' ),
				'fields' => array(
					self::value( 'lists', __( 'Lists', 'openforms' ), 'many', array( 'source' => 'lists' ) ),
					self::email(),
					self::first(),
					self::last(),
					self::double_opt_in(),
				),
				'more'   => array( 'source' => 'fields' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( ! $this->configured() ) {
			return array();
		}
		$out = array();
		if ( 'fields' === $source ) {
			foreach ( (array) mailster()->get_custom_fields() as $key => $field ) {
				$out[] = array(
					'value' => (string) $key,
					'label' => is_array( $field ) && isset( $field['name'] ) ? (string) $field['name'] : (string) $key,
				);
			}
			return $out;
		}
		foreach ( (array) mailster( 'lists' )->get() as $list ) {
			$out[] = array(
				'value' => (string) $list->ID,
				'label' => (string) $list->name,
			);
		}
		return $out;
	}

	public function send( Delivery $d ) {
		$people = mailster( 'subscribers' );
		$email  = $d->get( 'email' );
		$known  = $people->get_by_mail( $email );
		// Somebody who has confirmed is not asked again.
		$status = ( $known && 1 === (int) $known->status ) || ! $d->on( 'double' ) ? 1 : 0;

		list( $first, $last ) = $d->names();
		$id = $people->add(
			array_filter(
				array(
					'firstname' => $first,
					'lastname'  => $last,
				)
			) + array(
				'email'   => $email,
				'status'  => $status,
				'referer' => 'OpenForms',
			) + $d->custom(),
			true
		);
		if ( is_wp_error( $id ) ) {
			return self::no( $id->get_error_message() );
		}
		$lists = array_map( 'intval', $d->many( 'lists' ) );
		if ( $lists ) {
			// The last value says when the person joined the list: not before confirming.
			$people->assign_lists( $id, $lists, false, 1 === $status );
		}
		if ( $known && 0 === $status ) {
			// A new subscriber gets the confirmation by itself, one who is already there does not.
			$people->send_confirmations( $id, true, true );
		}
		return true;
	}
}
