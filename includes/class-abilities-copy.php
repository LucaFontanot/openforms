<?php
/**
 * The copy of a form an assistant gets.
 *
 * @package OpenForms
 */

namespace OpenForms;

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
		$doc['title'] = sprintf( __( '%s (copy)', 'openforms' ), $doc['title'] );
		$own          = static function ( $address ) {
			return Abilities_Guard::OWN_ADDRESS === $address;
		};
		foreach ( $doc['notifications'] as $i => $item ) {
			$all = array_merge( $item['to'], $item['cc'], $item['bcc'], array_column( $item['routes'], 'to' ) );
			if ( array_diff( $all, array( Abilities_Guard::OWN_ADDRESS, '' ) ) || $item['routes'] || $item['when'] || ! $item['enabled'] ) {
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
					)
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
		$fresh = Schema::sanitize( array() )['settings'];
		foreach ( array( 'copy', 'spam', 'limit', 'privacy' ) as $name ) {
			if ( $doc['settings'][ $name ] !== $fresh[ $name ] ) {
				$removed[]               = "settings.$name";
				$doc['settings'][ $name ] = $fresh[ $name ];
			}
		}
		if ( ! empty( $doc['integrations'] ) ) {
			$removed[] = 'integrations';
		}
		$doc['integrations'] = array();
		// The copy has no history: what was sensitive is marked in it.
		$sensitive = Abilities_Guard::sensitive_keys( $versions );
		foreach ( $doc['fields'] as $i => $field ) {
			if ( in_array( $field['key'], $sensitive, true ) ) {
				$doc['fields'][ $i ]['sensitive'] = true;
			}
		}
		$removed = array_values( array_unique( $removed ) );
		unset( $doc['schema'], $doc['translation_sources'] );
		return $doc;
	}
}
