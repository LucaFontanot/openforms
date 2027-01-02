<?php
/**
 * FluentCRM.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * FluentCRM.
 *
 * @internal
 */
class Fluentcrm extends Service {

	const ID = 'fluentcrm';

	public function about(): array {
		return array(
			'name'     => 'FluentCRM',
			'category' => 'email',
			'text'     => __( 'Adds contacts to the lists and tags of the FluentCRM plugin on this site.', 'liberonda-forms' ),
			'link'     => '',
			'steps'    => array(
				__( 'Install and activate the plugin on this site: there is no key to enter.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
		);
	}

	public function configured(): bool {
		return function_exists( 'FluentCrmApi' );
	}

	public function outside(): bool {
		return false;
	}

	public function test() {
		return $this->configured() ? __( 'Installed on this site', 'liberonda-forms' ) : self::no( __( 'The plugin is not active on this site.', 'liberonda-forms' ) );
	}

	public function actions(): array {
		return array(
			'subscribe' => array(
				'label'  => __( 'Add or update a contact', 'liberonda-forms' ),
				'fields' => array(
					self::value( 'lists', __( 'Lists', 'liberonda-forms' ), 'many', array( 'source' => 'lists' ) ),
					self::value( 'tags', __( 'Tags', 'liberonda-forms' ), 'many', array( 'source' => 'tags' ) ),
					self::email(),
					self::first(),
					self::last(),
					self::phone(),
					self::flag( 'double', __( 'Ask the person to confirm by e-mail (double opt-in)', 'liberonda-forms' ), array( 'default' => true ) ),
				),
				'more'   => array( 'source' => 'fields' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( ! $this->configured() ) {
			return array();
		}
		if ( 'fields' === $source ) {
			return self::options( FluentCrmApi( 'contacts' )->getCustomFields(), 'slug', 'label' );
		}
		$out = array();
		foreach ( FluentCrmApi( 'tags' === $source ? 'tags' : 'lists' )->all() as $item ) {
			$out[] = array(
				'value' => (string) $item->id,
				'label' => (string) $item->title,
			);
		}
		return $out;
	}

	public function send( Delivery $d ) {
		list( $first, $last ) = $d->names();
		$contact = FluentCrmApi( 'contacts' )->createOrUpdate(
			array_filter(
				array(
					'email'         => $d->get( 'email' ),
					'first_name'    => $first,
					'last_name'     => $last,
					'phone'         => $d->get( 'phone' ),
					'status'        => $d->on( 'double' ) ? 'pending' : 'subscribed',
					'lists'         => array_map( 'intval', $d->many( 'lists' ) ),
					'tags'          => array_map( 'intval', $d->many( 'tags' ) ),
					'custom_values' => $d->custom(),
				)
			)
		);
		if ( ! $contact ) {
			return self::no( __( 'FluentCRM did not accept this contact.', 'liberonda-forms' ) );
		}
		if ( 'pending' === $contact->status ) {
			$contact->sendDoubleOptinEmail();
		}
		return true;
	}
}
