<?php
/**
 * MailPoet.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * MailPoet.
 *
 * @internal
 */
class Mailpoet extends Service {

	const ID = 'mailpoet';

	public function about(): array {
		return array(
			'name'     => 'MailPoet',
			'category' => 'email',
			'text'     => __( 'Adds subscribers to the lists of the MailPoet plugin on this site.', 'liberonda-forms' ),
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
		return class_exists( '\\MailPoet\\API\\API' );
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
					self::value( 'lists', __( 'Lists', 'liberonda-forms' ), 'many', array( 'source' => 'lists', 'required' => true ) ),
					self::email(),
					self::first(),
					self::last(),
					self::flag( 'double', __( 'Send the confirmation e-mail of MailPoet', 'liberonda-forms' ), array( 'default' => true ) ),
				),
				'more'   => array( 'source' => 'fields' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( ! $this->configured() ) {
			return array();
		}
		$api = \MailPoet\API\API::MP( 'v1' );
		if ( 'lists' === $source ) {
			return self::options(
				$api->getLists(),
				'id',
				'name',
				static function ( $list ) {
					return ! empty( $list['deleted_at'] );
				}
			);
		}
		return self::options(
			$api->getSubscriberFields(),
			'id',
			'name',
			static function ( $field ) {
				return 0 !== strpos( self::account( $field, 'id' ), 'cf_' );
			}
		);
	}

	public function send( Delivery $d ) {
		list( $first, $last ) = $d->names();
		$api     = \MailPoet\API\API::MP( 'v1' );
		$person  = array_filter(
			array(
				'email'      => $d->get( 'email' ),
				'first_name' => $first,
				'last_name'  => $last,
			)
		) + $d->custom();
		$options = array( 'send_confirmation_email' => $d->on( 'double' ) );
		try {
			$known = $api->getSubscriber( $d->get( 'email' ) );
		} catch ( \Exception $e ) {
			$known = null;
		}
		try {
			if ( $known ) {
				$api->updateSubscriber( $known['id'], $person );
				$api->subscribeToLists( $known['id'], $d->many( 'lists' ), $options );
			} else {
				$api->addSubscriber( $person, $d->many( 'lists' ), $options );
			}
		} catch ( \Exception $e ) {
			return self::no( $e->getMessage() );
		}
		return true;
	}
}
