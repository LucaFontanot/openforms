<?php
/**
 * The copy of a form an assistant gets.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * A copy starts like a new form: what sends answers or visitors elsewhere was chosen by a
 * person for the other one, and is left out.
 *
 * @internal
 */
class Abilities_Copy {

	/**
	 * @param array    $doc      The working copy to copy.
	 * @param array[]  $versions Published versions of it.
	 * @param string[] $removed  Filled with what was left out.
	 * @return array
	 */
	public static function of( array $doc, array $versions, array &$removed ) {
		/* translators: %s: form title. */
		$doc['title'] = sprintf( __( '%s (copy)', 'liberonda-forms' ), $doc['title'] );
		$own          = static function ( $address ) {
			return Abilities_Guard::OWN_ADDRESS === $address;
		};
		foreach ( $doc['notifications'] as $i => $item ) {
			$all = array_merge( $item['to'], $item['cc'], $item['bcc'], array_column( $item['routes'], 'to' ) );
			if ( array_diff( $all, array( Abilities_Guard::OWN_ADDRESS, '' ) ) || $item['routes'] || $item['when'] || ! $item['enabled'] || $item['confirmed'] || 'sent' !== $item['event'] || '' !== $item['from_email'] || 'now' !== $item['delay']['mode'] || array_filter( $item['attach'] ) ) {
				$removed[] = 'notifications';
				$item      = array_merge(
					$item,
					array(
						'to'      => array_values( array_filter( $item['to'], $own ) ),
						'cc'      => array(),
						'bcc'     => array(),
						'routes'  => array(),
						'when'    => null,
						'enabled' => true,
					),
					array_intersect_key( Mail_Design::options( array() ), array_flip( array( 'confirmed', 'event', 'from_email', 'from_name', 'delay', 'attach' ) ) )
				);
				$item['to'] = $item['to'] ? $item['to'] : array( Abilities_Guard::OWN_ADDRESS );
			}
			$doc['notifications'][ $i ] = $item;
		}
		$redirects = array_filter(
			$doc['confirmations'],
			static function ( $item ) {
				return 'message' !== $item['type'];
			}
		);
		if ( $redirects ) {
			$removed[]            = 'confirmations';
			$doc['confirmations'] = array_values( array_diff_key( $doc['confirmations'], $redirects ) );
		}
		// Of the messages only the words: buttons lead elsewhere, a summary shows answers.
		$plain = array_diff_key( Cleaner::confirmations( array( array( 'message' => '' ) ) )[0], array_flip( Abilities_Guard::CONFIRMATION_WORDS ) );
		foreach ( $doc['confirmations'] as $i => $item ) {
			if ( Abilities_Guard::differs( array_intersect_key( $item, $plain ), $plain ) ) {
				$removed[]                  = 'confirmations';
				$doc['confirmations'][ $i ] = array_merge( $item, $plain );
			}
		}
		// What is not known to be words or looks starts again, also settings that do not exist yet.
		$fresh = Schema::sanitize( array() )['settings'];
		foreach ( array_diff( array_keys( $doc['settings'] ), Abilities_Guard::OPEN_SETTINGS ) as $name ) {
			$new = Abilities_Guard::at( $fresh, $name );
			if ( Abilities_Guard::differs( $doc['settings'][ $name ], $new ) ) {
				$removed[] = "settings.$name";
				if ( null === $new ) {
					unset( $doc['settings'][ $name ] );
				} else {
					$doc['settings'][ $name ] = $new;
				}
			}
		}
		if ( ! empty( $doc['integrations'] ) ) {
			$removed[] = 'integrations';
		}
		$doc['integrations'] = array();
		// The copy has no history: what was sensitive is marked in it.
		$sensitive = Abilities_Guard::sensitive_keys( $versions );
		foreach ( $doc['fields'] as $i => $field ) {
			foreach ( Repeater\Rows::fields( $field ) as $n => $inner ) {
				if ( in_array( $inner['key'], $sensitive, true ) ) {
					$doc['fields'][ $i ]['fields'][ $n ]['sensitive'] = true;
				}
			}
			// A group is on the list for what is in it, too.
			if ( in_array( $field['key'], $sensitive, true ) && ! Repeater\View::is_sensitive( $doc['fields'][ $i ] ) ) {
				$doc['fields'][ $i ]['sensitive'] = true;
			}
		}
		$removed = array_values( array_unique( $removed ) );
		unset( $doc['schema'], $doc['translation_sources'] );
		return $doc;
	}
}
