<?php
/**
 * Contract of one anti-bot signal.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Spam;

defined( 'ABSPATH' ) || exit;

/**
 * A signal looks at one aspect of a submission and explains what it found.
 */
abstract class Signal {

	/**
	 * @param array $ctx { doc, values, post, meta, js, token, token_state, signals, texts, long, free, links, emails }.
	 * @return array[] Reasons, each array( 'code', 'points', 'text' ). The text is a full sentence for the owner.
	 */
	abstract public function check( array $ctx );

	/** One reason. */
	protected function reason( $code, $points, $text ) {
		return array(
			'code'   => $code,
			'points' => (int) $points,
			'text'   => $text,
		);
	}
}
