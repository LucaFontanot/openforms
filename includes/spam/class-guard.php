<?php
/**
 * Adds up the signals and decides.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Spam;

use Liberonda\Forms\Settings;
use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing is ever thrown away: the worst outcome is the quarantine.
 */
class Guard {

	const SIGNALS = array( 'Token', 'Timing', 'Trap', 'Browser', 'Rate', 'Links', 'Repetition', 'Email_Domain', 'Seen', 'Words' );

	/** Points under which the number of messages alone may be answered with the calculation. */
	const LITTLE = 20;

	/** Field types whose text is written freely by the visitor. */
	const FREE_TEXT = array( 'text', 'textarea', 'richtext', 'name' );

	/** The guard runs inside Submission; only the slow check of a domain waits for WP-Cron. */
	public static function init() {
		add_action( 'liberonda_forms_domain_event', array( Email_Domain::class, 'batch' ) );
	}

	/** Name of the trap field of a form. It must not change, because pages are cached. */
	public static function trap( $form_id ) {
		// A name no password manager or browser takes for something to fill in.
		return 'liberonda_forms_z_' . substr( hash_hmac( 'sha256', 'trap|' . (int) $form_id, Settings::secret() ), 0, 8 );
	}

	/**
	 * Score a submission.
	 *
	 * @param array $doc    Published form.
	 * @param array $values Parsed values, key => canonical value.
	 * @param array $post   What was posted.
	 * @param array $meta   { form_id, js, ip, user_agent, token_state, token }.
	 * @return array { score, reasons, action: accept|challenge|quarantine }
	 */
	public static function assess( array $doc, array $values, array $post, array $meta ) {
		$reasons = array();
		if ( ! isset( $doc['settings']['spam']['enabled'] ) || $doc['settings']['spam']['enabled'] ) {
			$ctx = self::context( $doc, $values, $post, $meta );
			// Code that sends has no page, no clock and no browser: only what was written counts.
			$skip = isset( $meta['source'] ) && 'api' === $meta['source'] ? array( 'Token', 'Timing', 'Trap', 'Browser' ) : array();
			foreach ( array_diff( self::SIGNALS, $skip ) as $name ) {
				$class = __NAMESPACE__ . '\\' . $name;
				try {
					$signal  = new $class();
					$reasons = array_merge( $reasons, $signal->check( $ctx ) );
				} catch ( \Throwable $e ) {
					// A signal that fails must not stop the message.
					self::log( $name . ': ' . $e->getMessage() );
				}
			}
			$reasons = array_filter(
				(array) Submission::filtered( 'liberonda_forms_spam_reasons', self::soften( $reasons, $ctx ), $doc, $values, $meta ),
				function ( $reason ) {
					return is_array( $reason ) && isset( $reason['code'], $reason['points'], $reason['text'] );
				}
			);
		}
		$score     = max( 0, min( 100, (int) array_sum( array_column( $reasons, 'points' ) ) ) );
		$challenge = max( 1, (int) Settings::get( 'spam.challenge' ) );
		$limit     = max( $challenge, (int) Settings::get( 'spam.quarantine' ) );
		$action = $score >= $limit ? 'quarantine' : ( $score >= $challenge ? 'challenge' : 'accept' );
		if ( in_array( 'rate_flood', array_column( $reasons, 'code' ), true ) ) {
			$action = 'quarantine';
		} elseif ( 'quarantine' === $action && ! empty( $meta['js'] ) ) {
			// A crowded network is no proof against one person: with script, the calculation
			// decides, as long as little else speaks against the message.
			$network = 0;
			foreach ( $reasons as $reason ) {
				$network += 'rate_network' === $reason['code'] ? (int) $reason['points'] : 0;
			}
			if ( $network && $score - $network < self::LITTLE ) {
				$action = 'challenge';
			}
		}
		return array(
			'score'   => $score,
			'reasons' => array_values( $reasons ),
			'action'  => $action,
		);
	}

	/**
	 * Honest people send the same petition, and write the words of rejected messages.
	 * While nothing else is suspicious, those two weigh less.
	 */
	private static function soften( array $reasons, array $ctx ) {
		foreach ( $reasons as $reason ) {
			if ( $reason['points'] > 0 && ! in_array( $reason['code'], array( 'no_script', 'seen', 'words' ), true ) ) {
				return $reasons;
			}
		}
		foreach ( $reasons as $i => $reason ) {
			if ( 'seen' === $reason['code'] ) {
				$reasons[ $i ]['points'] = Counter::count( Seen::key( $ctx['free'] ) ) >= 10 ? 20 : 10;
			} elseif ( 'words' === $reason['code'] && ! $ctx['js'] ) {
				$reasons[ $i ]['points'] = min( 10, $reason['points'] );
			}
		}
		return $reasons;
	}

	/** Count this submission for the signals that look back. Call it once it is saved. */
	public static function remember( array $doc, array $values, array $meta ) {
		$ctx = self::context( $doc, $values, array(), $meta );
		foreach ( Rate::keys( $ctx ) as $key ) {
			Counter::add( $key );
		}
		$seen = Seen::key( $ctx['free'] );
		if ( $seen ) {
			Counter::add( $seen, WEEK_IN_SECONDS );
		}
	}

	/** Teach the word filter from a saved entry. */
	public static function learn( array $doc, array $values, $is_spam, $weight = 1 ) {
		if ( Settings::get( 'spam.learn' ) ) {
			$ctx = self::context( $doc, $values, array(), array() );
			Words::learn( $ctx['text'], $is_spam, $weight );
		}
	}

	private static function context( array $doc, array $values, array $post, array $meta ) {
		$texts  = array();
		$long   = array();
		$free   = array();
		$emails = array();
		$links  = 0;
		$named  = false;
		foreach ( \Liberonda\Forms\Repeater\Rows::answers( $doc, $values ) as $answer ) {
			list( $field, $value ) = $answer;
			if ( 'email' === $field['type'] && is_string( $value ) && is_email( $value ) ) {
				$emails[] = $value;
			}
			if ( ! in_array( $field['type'], self::FREE_TEXT, true ) ) {
				continue;
			}
			$text = trim( implode( ' ', array_filter( (array) $value, 'is_string' ) ) );
			if ( '' === $text ) {
				continue;
			}
			$texts[] = $text;
			if ( 'textarea' === $field['type'] || 'richtext' === $field['type'] ) {
				$long[] = $text;
				$free[] = $text;
			} elseif ( 'text' === $field['type'] && strlen( $text ) >= 20 ) {
				$free[] = $text;
			}
			$count   = Links::number( $text );
			$links  += $count;
			$named   = $named || ( $count && 'name' === $field['type'] );
		}
		$signals = isset( $post['liberonda_forms_signals'] ) && is_string( $post['liberonda_forms_signals'] ) && strlen( $post['liberonda_forms_signals'] ) < 2000 ? json_decode( $post['liberonda_forms_signals'], true ) : null;
		return array(
			'form_id'       => isset( $meta['form_id'] ) ? (int) $meta['form_id'] : 0,
			'doc'           => $doc,
			'values'        => $values,
			'post'          => $post,
			'meta'          => $meta,
			'js'            => ! empty( $meta['js'] ),
			'token'         => isset( $meta['token'] ) ? $meta['token'] : null,
			'token_state'   => isset( $meta['token_state'] ) ? $meta['token_state'] : 'missing',
			'signals'       => is_array( $signals ) ? $signals : array(),
			'texts'         => $texts,
			'text'          => implode( "\n", $texts ),
			// Long texts, and everything a person wrote freely: short answers repeat by nature.
			'long'          => $long,
			'free'          => implode( "\n", $free ),
			'links'         => $links,
			'links_in_name' => $named,
			'emails'        => array_slice( array_unique( $emails ), 0, 3 ),
		);
	}

	private static function log( $message ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'Liberonda Forms anti-bot: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}
