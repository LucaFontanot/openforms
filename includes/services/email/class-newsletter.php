<?php
/**
 * The Newsletter Plugin.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * The Newsletter Plugin.
 *
 * @internal
 */
class Newsletter extends Service {

	const ID = 'newsletter';

	public function about(): array {
		return array(
			'name'     => 'The Newsletter Plugin',
			'category' => 'email',
			'text'     => __( 'Adds subscribers to the lists of The Newsletter Plugin on this site.', 'liberonda-forms' ),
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
		return class_exists( '\\TNP' ) && class_exists( '\\Newsletter' );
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
					self::email(),
					self::first(),
					self::last(),
					self::flag( 'mails', __( 'Send the e-mails of the plugin (confirmation or welcome)', 'liberonda-forms' ), array( 'default' => true ) ),
				),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( ! $this->configured() ) {
			return array();
		}
		$out = array();
		foreach ( \Newsletter::instance()->get_lists_public() as $list ) {
			$out[] = array(
				'value' => (string) $list->id,
				'label' => (string) $list->name,
			);
		}
		return $out;
	}

	public function send( Delivery $d ) {
		list( $first, $last ) = $d->names();
		$user = \TNP::subscribe(
			array(
				'email'       => $d->get( 'email' ),
				'name'        => $first,
				'surname'     => $last,
				'lists'       => array_map( 'intval', $d->many( 'lists' ) ),
				'send_emails' => $d->on( 'mails' ),
			)
		);
		if ( is_wp_error( $user ) ) {
			return self::no( $user->get_error_message() );
		}
		return $user ? true : self::no( __( 'The Newsletter Plugin did not accept this address.', 'liberonda-forms' ) );
	}
}
