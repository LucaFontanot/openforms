<?php
/**
 * What is still missing in the parts of "After sending".
 *
 * @package OpenForms
 */

namespace OpenForms\After;

use OpenForms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Shown with the other issues of the form: a part that is on and cannot work says so before
 * visitors find out.
 *
 * @internal
 */
class Forms_Note {

	/**
	 * Issues of a form.
	 *
	 * @param array    $doc Clean document.
	 * @param callable $add Gets level, code, message and field.
	 */
	public static function issues( array $doc, callable $add ) {
		$set   = $doc['settings'];
		$names = Parts::names();
		$types = array_column( $doc['fields'], 'type', 'key' );
		$say   = static function ( $name, $message, $level = 'warning' ) use ( $add, $names ) {
			$add( $level, 'after_' . $name, $names[ $name ] . ': ' . $message );
		};
		foreach ( Parts::keys( $doc ) as $name => $keys ) {
			foreach ( array_diff( $keys, array_keys( $types ) ) as $key ) {
				if ( isset( $names[ $name ] ) ) {
					/* translators: %s: field key. */
					$say( $name, sprintf( __( 'the field "%s" is not in the form any more.', 'openforms' ), $key ) );
				}
			}
		}
		$mail = in_array( 'email', $types, true );
		$on   = static function ( $name ) use ( $set ) {
			return ! empty( $set[ $name ]['enabled'] );
		};
		if ( $on( 'download' ) ) {
			// People would leave an address and get nothing for it.
			if ( ! $set['download']['files'] ) {
				$say( 'download', __( 'choose the file to give.', 'openforms' ), 'error' );
			}
			foreach ( $set['download']['files'] as $file ) {
				if ( ! Downloads::exists( $file ) ) {
					$name = '' !== $file['name'] ? $file['name'] : $file['file'];
					/* translators: %s: name of a file. */
					$gone = sprintf( __( 'the file "%s" is not there any more. Choose it again, or remove it.', 'openforms' ), $name );
					$say( 'download', 'link' === $file['kind'] ? __( 'write the address of the file.', 'openforms' ) : $gone, 'error' );
				}
			}
			if ( $set['download']['by_mail'] && ! $mail ) {
				$say( 'download', __( 'an e-mail needs an e-mail field in the form.', 'openforms' ) );
			}
			if ( ! $set['download']['by_mail'] && ! $set['download']['on_screen'] && false === strpos( (string) wp_json_encode( array( $doc['notifications'], $doc['confirmations'] ) ), '{download}' ) ) {
				$say( 'download', __( 'nobody gets the file: show it on the page or send it by e-mail.', 'openforms' ) );
			}
		}
		foreach ( array( 'download', 'pdf' ) as $name ) {
			if ( $on( $name ) && 'confirmed' === $set[ $name ]['wait'] && empty( $set['optin']['enabled'] ) ) {
				$say( $name, __( 'it waits for a confirmed address, but the form does not ask for the confirmation. Turn it on in the tab E-mails.', 'openforms' ) );
			}
		}
		if ( $on( 'pdf' ) && Pdf_Engine::missing() ) {
			/* translators: %s: names of PHP extensions. */
			$say( 'pdf', sprintf( __( 'this server lacks the PHP extensions it needs: %s.', 'openforms' ), implode( ', ', Pdf_Engine::missing() ) ) );
		}
		if ( $on( 'calendar' ) && ( 'fixed' === $set['calendar']['source'] ? '' === $set['calendar']['date'] : '' === $set['calendar']['date_field'] ) ) {
			$say( 'calendar', __( 'choose the date.', 'openforms' ) );
		}
		if ( $on( 'account' ) ) {
			if ( 'register' === $set['account']['mode'] && ! $mail ) {
				$say( 'account', __( 'an account needs an e-mail field in the form.', 'openforms' ) );
			}
			if ( ! Roles_Allowed::safe( $set['account']['role'] ) ) {
				/* translators: %s: name of a role. */
				$say( 'account', sprintf( __( 'the role "%s" can change things of others, so new accounts become subscribers.', 'openforms' ), $set['account']['role'] ) );
			}
			$password = $set['account']['password_field'];
			if ( '' !== $password && isset( $types[ $password ] ) && 'password' !== $types[ $password ] ) {
				$say( 'account', __( 'the password must come from a password field: any other is stored with the entry.', 'openforms' ) );
			}
		}
		if ( $on( 'post' ) && ! in_array( $set['post']['type'], array_column( Posts::types(), 'name' ), true ) ) {
			$say( 'post', __( 'the type of content is not there any more.', 'openforms' ) );
		}
		if ( $on( 'post' ) && 'publish' === $set['post']['status'] && ! $set['post']['approve'] ) {
			$say( 'post', __( 'what anybody sends is published at once. A review first is safer.', 'openforms' ) );
		}
		if ( $on( 'front' ) ) {
			if ( $set['front']['public'] && ! $set['front']['fields'] ) {
				$say( 'front', __( 'choose which answers everybody may read.', 'openforms' ) );
			}
			foreach ( $doc['fields'] as $field ) {
				if ( ! empty( $field['sensitive'] ) && in_array( $field['key'], $set['front']['fields'], true ) ) {
					/* translators: %s: field key. */
					$say( 'front', sprintf( __( 'the field "%s" is sensitive and is never shown.', 'openforms' ), Fields::called( $field ) ) );
				}
			}
			if ( $set['front']['public'] && array_intersect( array( 'email', 'phone' ), array_intersect_key( $types, array_flip( $set['front']['fields'] ) ) ) ) {
				$say( 'front', __( 'everybody will read e-mail addresses or phone numbers. Check that people know it.', 'openforms' ) );
			}
		}
	}
}
