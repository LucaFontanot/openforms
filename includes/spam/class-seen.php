<?php
/**
 * A long text that was already sent.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Spam;

use Liberonda\Forms\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Campaigns send the same text many times. Only hashes are kept, for a week.
 */
class Seen extends Signal {

	/** Counter key of a text, or '' when it is too short to mean anything. */
	public static function key( $text ) {
		$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
		if ( strlen( $text ) < 80 ) {
			return '';
		}
		return 's' . substr( hash_hmac( 'sha256', function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text ), Settings::secret() ), 0, 32 );
	}

	/** {@inheritDoc} */
	public function check( array $ctx ) {
		$key   = self::key( $ctx['free'] );
		$count = $key ? Counter::count( $key, WEEK_IN_SECONDS ) : 0;
		if ( ! $count ) {
			return array();
		}
		/* translators: %d: number of times. */
		return array( $this->reason( 'seen', $count >= 3 ? 35 : 10, sprintf( _n( 'The same text was already received %d time.', 'The same text was already received %d times.', $count, 'liberonda-forms' ), $count ) ) );
	}
}
