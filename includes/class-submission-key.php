<?php
/**
 * Which stored message a request repeats.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * One filled form is one entry: a double click, a retry or a reload finds it again.
 */
class Submission_Key {

	/**
	 * The name of this message, and the entry that holds it when it was stored before.
	 *
	 * @param int   $form_id Form.
	 * @param array $doc     Published document.
	 * @param array $post    Posted fields, unslashed.
	 * @param array $data    Answers as they are stored.
	 * @param array $meta    As Submission::process() completes it.
	 * @return array { old: entry or null, key, token: what a page token says or null, state }.
	 */
	public static function find( $form_id, array $doc, array $post, array $data, array $meta ) {
		self::$doc   = $doc;
		self::$given = array_flip( array_column( wp_list_filter( $doc['fields'], array( 'type' => 'serial' ) ), 'key' ) );
		$token = isset( $post['liberonda_forms_token'] ) && is_string( $post['liberonda_forms_token'] ) && strlen( $post['liberonda_forms_token'] ) < 1000 ? $post['liberonda_forms_token'] : '';
		$read  = $token ? Settings::unsign( 'token', $token ) : null;
		$state = $token ? 'bad' : 'missing';
		$key   = '';
		$aged  = $token && ! $read ? Spam\Token::expired( $token ) : null;
		if ( $aged && time() - (int) $aged['t'] > Submission::TOKEN_AGE ) {
			// Too old to say anything: as if none had been sent.
			$aged  = null;
			$state = 'missing';
		} elseif ( $aged ) {
			$read = $aged;
		}
		if ( $meta['trusted'] ) {
			// Code of the site, not a browser: its own name for the message, or none.
			$key = '' !== (string) $meta['key'] ? md5( 'api|' . $form_id . '|' . $meta['key'] ) : '';
			$old = $key ? Entries::by_key( $key ) : null;
			if ( $old ) {
				return self::repeat( $old );
			}
		} elseif ( $read && (int) $read['f'] === $form_id ) {
			$state = $aged ? 'old' : 'ok';
			$key   = md5( $form_id . '|' . $read['n'] );
			$old   = Entries::by_key( $key );
			// The message this token sent may have been deleted since: the token stays spent.
			if ( $old ? ! self::same( $old['data'], $data ) : (bool) get_transient( 'liberonda_forms_spent_' . $key ) ) {
				// Another message with a spent token: it is kept, but looked at.
				$state = 'used';
				$key   = md5( $form_id . '|' . $read['n'] . '|' . self::said( $data ) );
				$old   = Entries::by_key( $key );
			}
			// The first try of this filled form may have had no token.
			$old = $old ? $old : self::tried( $form_id, $post, $data )[1];
			if ( $old ) {
				return self::repeat( $old );
			}
		} elseif ( self::attempt_of( $post ) ) {
			list( $key, $old ) = self::tried( $form_id, $post, $data );
			if ( $old ) {
				return self::repeat( $old );
			}
		} elseif ( self::substantial( $doc, $data ) ) {
			// Without a token, a double click is the same answers from the same browser within a minute.
			$base = 'twice|' . $form_id . '|' . $meta['ip'] . '|' . $meta['user_agent'] . '|' . self::said( $data );
			$slot = (int) floor( time() / MINUTE_IN_SECONDS );
			$key  = md5( $base . '|' . $slot );
			$old  = Entries::by_key( $key );
			$old  = $old ? $old : Entries::by_key( md5( $base . '|' . ( $slot - 1 ) ) );
			if ( $old ) {
				return self::repeat( $old );
			}
		}

		return array(
			'old'   => null,
			'key'   => $key,
			'token' => $read,
			'state' => $state,
		);
	}

	/** The answer of find() for a message that is already stored. */
	private static function repeat( array $old ) {
		return array(
			'old'   => $old,
			'key'   => '',
			'token' => null,
			'state' => '',
		);
	}

	/**
	 * The key of a message named by the script, and the entry that holds it. Another message
	 * under the same name (the answers were corrected) has a key of its own.
	 *
	 * @return array { key or '', entry or null }.
	 */
	private static function tried( $form_id, array $post, array $data ) {
		$try = self::attempt_of( $post );
		if ( '' === $try ) {
			return array( '', null );
		}
		$name = 'try|' . $form_id . '|' . $try;
		$key  = md5( $name );
		$old  = Entries::by_key( $key );
		if ( $old && ! self::same( $old['data'], $data ) ) {
			$name .= '|' . self::said( $data );
			$key   = md5( $name );
			$old   = Entries::by_key( $key );
		}
		if ( $old && strtotime( $old['created_at'] . ' UTC' ) < time() - DAY_IN_SECONDS ) {
			$key = md5( $name . '|' . gmdate( 'Y-m-d' ) );
			$old = Entries::by_key( $key );
		}
		return array( $key, $old );
	}

	/** The liberonda_forms_try of a request, or '' when it is not 32 hex digits. */
	private static function attempt_of( array $post ) {
		return isset( $post['liberonda_forms_try'] ) && is_string( $post['liberonda_forms_try'] ) && preg_match( '/^[0-9a-f]{32}$/iD', $post['liberonda_forms_try'] ) ? strtolower( $post['liberonda_forms_try'] ) : '';
	}

	/** Fields whose number is given while saving: a message sent again does not have it yet. */
	private static $given = array();

	/** The form the message is for. */
	private static $doc = array();

	/** The answers as one text. A file sent again has a new random name: its content says what it is. */
	private static function said( array $data ) {
		return (string) wp_json_encode( Uploads::told( self::$doc, $data ) );
	}

	/** Whether two sets of answers are the same. */
	private static function same( array $a, array $b ) {
		$a = array_diff_key( $a, self::$given );
		$b = array_diff_key( $b, self::$given );
		ksort( $a );
		ksort( $b );
		return wp_json_encode( $a ) === wp_json_encode( $b ) || self::said( $a ) === self::said( $b );
	}

	/**
	 * Answers particular enough that two equal ones are surely one person: a long free text
	 * an e-mail address or a file. Choices, dates, numbers and hidden values repeat between people.
	 */
	private static function substantial( array $doc, array $data ) {
		foreach ( Repeater\Rows::answers( $doc, $data ) as $answer ) {
			list( $field, $value ) = $answer;
			if ( Uploads::holds_files( $field ) && Uploads::read( $value ) ) {
				return true;
			}
			if ( ! is_string( $value ) || '' === $value ) {
				continue;
			}
			if ( 'email' === $field['type'] || ( in_array( $field['type'], array( 'text', 'textarea', 'richtext' ), true ) && strlen( wp_strip_all_tags( $value ) ) >= 20 ) ) {
				return true;
			}
		}
		return false;
	}
}
