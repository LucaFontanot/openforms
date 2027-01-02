<?php
/**
 * Many messages from the same place in a short time.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Spam;

use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Offices and schools share one address, so the first messages weigh nothing.
 */
class Rate extends Signal {

	/** Counter keys of this submission; Guard::remember() adds to them once it is saved. */
	public static function keys( array $ctx ) {
		$keys = array();
		// A private address is a proxy or the office itself: everybody would share its count.
		if ( ! empty( $ctx['meta']['ip'] ) && ! Counter::is_private( $ctx['meta']['ip'] ) ) {
			$keys['network'] = 'n' . Counter::hash( Counter::network( $ctx['meta']['ip'] ) );
		}
		foreach ( $ctx['emails'] as $i => $email ) {
			$keys[ 'email' . $i ] = 'e' . Counter::hash( Counter::mailbox( $email ) );
		}
		return $keys;
	}

	/** {@inheritDoc} */
	public function check( array $ctx ) {
		$out   = array();
		$email = 0;
		foreach ( self::keys( $ctx ) as $kind => $key ) {
			$count = Counter::count( $key );
			if ( 'network' === $kind ) {
				// A flood: nothing more from this address is let in, whatever else it does.
				if ( $count >= max( 1, (int) Submission::filtered( 'liberonda_forms_network_flood', 300 ) ) ) {
					/* translators: %d: number of messages. */
					$out[] = $this->reason( 'rate_flood', 100, sprintf( __( '%d entries came from the same network in the last hour.', 'liberonda-forms' ), $count ) );
					continue;
				}
				$points = $count >= 100 ? 60 : ( $count >= 30 ? 35 : ( $count >= 10 ? 15 : 0 ) );
				if ( $points ) {
					/* translators: %d: number of messages. */
					$out[] = $this->reason( 'rate_network', $points, sprintf( __( '%d entries came from the same network in the last hour.', 'liberonda-forms' ), $count ) );
				}
			} elseif ( $count >= 3 ) {
				$email = max( $email, $count );
			}
		}
		if ( $email ) {
			/* translators: %d: number of messages. */
			$out[] = $this->reason( 'rate_email', $email >= 10 ? 40 : 20, sprintf( __( '%d entries used the same e-mail address in the last hour.', 'liberonda-forms' ), $email ) );
		}
		return $out;
	}
}
