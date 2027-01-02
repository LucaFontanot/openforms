<?php
/**
 * The calculation asked in doubtful cases.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Spam;

use Liberonda\Forms\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Proof of work: a signed salt, bound to the form, used once.
 */
class Proof {

	const TTL = 600;

	/** What the browser has to solve. */
	public static function create( $form_id, $score ) {
		// Two levels only: the difficulty must not tell a bot what it scored.
		$bits = $score - (int) Settings::get( 'spam.challenge' ) < 15 ? 14 : 16;
		return array(
			'salt' => Settings::sign(
				'salt',
				array(
					'f' => (int) $form_id,
					'b' => $bits,
					'n' => wp_generate_password( 12, false ),
				),
				self::TTL
			),
			'bits' => $bits,
		);
	}

	/** Whether $hash starts with that many zero bits. */
	public static function zero_bits( $hash, $bits ) {
		$full = intdiv( $bits, 8 );
		if ( substr( $hash, 0, $full ) !== str_repeat( "\0", $full ) ) {
			return false;
		}
		$rest = $bits % 8;
		return ! $rest || 0 === ord( $hash[ $full ] ) >> ( 8 - $rest );
	}

	/** Check an answer and spend the salt. */
	public static function solve( $form_id, $salt, $proof ) {
		if ( ! is_string( $salt ) || ! is_string( $proof ) || ! preg_match( '/^\d{1,12}$/', $proof ) || strlen( $salt ) > 1000 ) {
			return false;
		}
		$data = Settings::unsign( 'salt', $salt );
		if ( ! $data || (int) $data['f'] !== (int) $form_id || ! self::zero_bits( hash( 'sha256', $salt . ':' . $proof, true ), (int) $data['b'] ) ) {
			return false;
		}
		return Counter::attempt( 'p' . md5( $data['n'] ), 1, self::TTL );
	}
}
