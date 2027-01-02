<?php
/**
 * Cleaning of single values, conditions and the parts of a form around its fields.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Cleaner.
 */
class Cleaner {

	/**
	 * One line of plain text, kept as written: whoever prints it escapes.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function line( $value ) {
		return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', self::valid( $value ) ) );
	}

	/**
	 * Plain text that may hold several lines. Kept as written, "<" and all: whoever prints it escapes.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function text( $value ) {
		return trim( self::valid( $value ) );
	}

	/**
	 * For the few texts that are HTML by contract: the HTML allowed in posts.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function rich( $value ) {
		$text = self::valid( $value );
		// Without tags, leave "&" alone: the text also goes into plain e-mail.
		if ( false === strpos( $text, '<' ) ) {
			return trim( $text );
		}
		// kses would swallow "<sales@example.test>": only what reads as a tag is left to it.
		$tags = implode( '|', array_merge( array_keys( wp_kses_allowed_html( 'post' ) ), array( 'script', 'style', 'iframe', 'object', 'embed', 'svg', 'input', 'link', 'meta' ) ) );
		$text = (string) preg_replace( '~<(?!/?(?:' . $tags . ')(?=[\s/>])[^<>]*>|!--)~i', '&lt;', $text );
		// A tag as a whole address: its colon would be read as the one of a protocol.
		$held = array();
		$text = (string) preg_replace_callback(
			'~(\b(?:href|src)\s*=\s*(["\']))(\{(?:field|form|entry|site|page|download|pdf|calendar)(?::[a-z0-9_.]+)?\})(?=\2)~',
			static function ( $m ) use ( &$held ) {
				$mark          = 'lbfaddress' . count( $held ) . 'z';
				$held[ $mark ] = $m[3];
				return $m[1] . $mark;
			},
			$text
		);
		return trim( strtr( Safe_Style::kses( $text ), $held ) );
	}

	/**
	 * Cleans a value of unknown shape, keeping booleans and numbers.
	 *
	 * @param mixed $value Value.
	 * @param int   $depth How deep it is.
	 * @return mixed
	 */
	public static function deep( $value, $depth = 0 ) {
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( ! is_array( $value ) ) {
			return self::text( $value );
		}
		$clean = array();
		foreach ( $depth < 12 ? $value : array() as $key => $item ) {
			$clean[ is_int( $key ) ? $key : self::line( $key ) ] = self::deep( $item, $depth + 1 );
		}
		return $clean;
	}

	/**
	 * A condition group, or null when there is none.
	 *
	 * @param mixed $group Group.
	 * @param int   $depth Level, from 1.
	 * @return array|null
	 */
	public static function group( $group, $depth = 1 ) {
		if ( ! is_array( $group ) || empty( $group['rules'] ) || ! is_array( $group['rules'] ) ) {
			return null;
		}
		$rules = array();
		foreach ( $group['rules'] as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			if ( isset( $rule['rules'] ) || isset( $rule['match'] ) ) {
				if ( $depth >= Schema::MAX_DEPTH && ! empty( $rule['rules'] ) ) {
					// Dropping it would leave a condition that is true more often than written.
					$rules[] = array(
						'field' => Schema::TOO_DEEP,
						'part'  => '',
						'op'    => 'is',
						'value' => '',
					);
					continue;
				}
				$nested = self::group( $rule, $depth + 1 );
				if ( $nested ) {
					$rules[] = $nested;
				}
				continue;
			}
			// Unfinished rules are kept: the owner may save while still writing them.
			$op      = in_array( self::at( $rule, 'op' ), Logic::OPERATORS, true ) ? $rule['op'] : 'is';
			$value   = self::at( $rule, 'value' );
			$rules[] = array(
				'field' => self::line( self::at( $rule, 'field' ) ),
				'part'  => self::line( self::at( $rule, 'part' ) ),
				'op'    => $op,
				'value' => 'in' === $op || 'not_in' === $op ? self::lines( $value ) : self::line( is_array( $value ) ? reset( $value ) : $value ),
			);
		}
		if ( ! $rules ) {
			return null;
		}
		return array(
			'match' => 'any' === self::at( $group, 'match' ) ? 'any' : 'all',
			'rules' => $rules,
		);
	}

	/**
	 * Valid UTF-8 without control characters. Only the bad bytes are lost.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function valid( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$text = (string) $value;
		if ( ! preg_match( '//u', $text ) ) {
			$good = '/(?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})+/';
			preg_match_all( $good, $text, $runs );
			$text = implode( '', $runs[0] );
		}
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		return (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text );
	}

	/**
	 * A list of non-empty lines.
	 *
	 * @param mixed $value List or single value.
	 * @return string[]
	 */
	public static function lines( $value ) {
		return array_values( array_filter( array_map( array( __CLASS__, 'line' ), (array) $value ), 'strlen' ) );
	}

	/**
	 * A key of an array, or a default.
	 *
	 * @param array  $data    Array.
	 * @param string $key     Key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public static function at( array $data, $key, $default = '' ) {
		return isset( $data[ $key ] ) ? $data[ $key ] : $default;
	}

	/**
	 * A locale code, or empty.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function locale( $value ) {
		$value = is_string( $value ) ? $value : '';
		// The column that stores it holds 20 characters.
		return strlen( $value ) <= 20 && preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9]+)*$/D', $value ) ? $value : '';
	}

	/**
	 * One of the allowed words, or the first.
	 *
	 * @param mixed    $value   Value.
	 * @param string[] $allowed Allowed, default first.
	 * @return string
	 */
	public static function choice( $value, array $allowed ) {
		return in_array( $value, $allowed, true ) ? $value : $allowed[0];
	}

	/**
	 * An id such as f3a9c1: the given one when valid and free.
	 *
	 * @param mixed  $id     Given id.
	 * @param string $prefix Letter.
	 * @param array  $taken  Ids in use, updated.
	 * @return string
	 */
	public static function id( $id, $prefix, array &$taken ) {
		if ( ! is_string( $id ) || ! preg_match( '/^' . $prefix . '[0-9a-f]{6}$/D', $id ) || isset( $taken[ $id ] ) ) {
			do {
				$id = $prefix . bin2hex( random_bytes( 3 ) );
			} while ( isset( $taken[ $id ] ) );
		}
		$taken[ $id ] = true;
		return $id;
	}

	/**
	 * Cleans the form settings.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public static function settings( array $settings ) {
		$limit   = (array) self::at( $settings, 'limit', array() );
		$copy    = (array) self::at( $settings, 'copy', array() );
		$privacy = (array) self::at( $settings, 'privacy', array() );
		$spam    = (array) self::at( $settings, 'spam', array() );
		$texts   = array(
			'submit' => __( 'Send', 'liberonda-forms' ),
			'next'   => __( 'Next', 'liberonda-forms' ),
			'back'   => __( 'Back', 'liberonda-forms' ),
		);
		foreach ( $texts as $key => $default ) {
			$value         = self::line( self::at( $settings, $key ) );
			$texts[ $key ] = '' !== $value ? $value : $default;
		}
		return $texts + array(
			'progress'       => self::choice( self::at( $settings, 'progress' ), array( 'none', 'bar', 'percent', 'steps', 'dots', 'tabs' ) ),
			'label_position' => self::choice( self::at( $settings, 'label_position' ), array( 'top', 'side', 'inside', 'hidden' ) ),
			'required_mark'  => rest_sanitize_boolean( self::at( $settings, 'required_mark', true ) ),
			'limit'          => array(
				'entries' => self::kept( self::at( $limit, 'entries', 0 ), 0 ),
				'from'    => self::moment( self::at( $limit, 'from' ) ),
				'until'   => self::moment( self::at( $limit, 'until' ) ),
				'message' => self::rich( self::at( $limit, 'message' ) ),
			),
			'copy'           => array(
				'mode'        => self::choice( self::at( $copy, 'mode' ), array( 'off', 'ask', 'always' ) ),
				'delivery'    => self::choice( self::at( $copy, 'delivery' ), array( 'text', 'link' ) ),
				'email_field' => self::line( self::at( $copy, 'email_field' ) ),
				'fields'      => self::lines( self::at( $copy, 'fields', array() ) ),
				'days'        => self::days( self::at( $copy, 'days', 7 ) ),
			),
			'privacy'        => array(
				'retention_days' => self::kept( self::at( $privacy, 'retention_days', 0 ), 0 ),
				'store_ip'       => rest_sanitize_boolean( self::at( $privacy, 'store_ip', false ) ),
			),
			'spam'           => array(
				'enabled' => rest_sanitize_boolean( self::at( $spam, 'enabled', true ) ),
			),
		) + Form_Parts::clean( $settings );
	}

	/**
	 * The one reader of whole numbers an owner writes. Digits only: "1.000" and "1,000" are how
	 * many write a thousand, and (int) takes them for one.
	 *
	 * @param mixed $value Value.
	 * @return int|null Null when it is not a plain whole number.
	 */
	public static function whole( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			$value = (string) $value;
		}
		return is_string( $value ) && preg_match( '/^\d{1,9}$/D', $value ) ? (int) $value : null;
	}

	/**
	 * A whole number as stored: anything that cannot be read stays as written, to be reported.
	 *
	 * @param mixed $value   Value.
	 * @param int   $default Value of an empty one.
	 * @return int|string
	 */
	private static function kept( $value, $default ) {
		$text = is_scalar( $value ) && ! is_bool( $value ) ? self::line( $value ) : '';
		if ( '' === $text ) {
			return $default;
		}
		$whole = self::whole( $text );
		return null === $whole ? substr( $text, 0, 50 ) : $whole;
	}

	/**
	 * Days a link works.
	 *
	 * @param mixed $value Value.
	 * @return int|string
	 */
	private static function days( $value ) {
		$days = self::kept( $value, 7 );
		return is_int( $days ) ? min( 365, max( 1, $days ) ) : $days;
	}

	/**
	 * A date, or date and time, of the site: "Y-m-d" or "Y-m-d H:i".
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function moment( $value ) {
		$value = str_replace( 'T', ' ', self::line( $value ) );
		return preg_match( '/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2})?$/D', $value ) ? $value : '';
	}

	/**
	 * Cleans the notifications.
	 *
	 * @param mixed $items Notifications.
	 * @return array[]
	 */
	public static function notifications( $items ) {
		$ids   = array();
		$clean = array();
		foreach ( array_filter( (array) $items, 'is_array' ) as $item ) {
			$routes = array();
			foreach ( array_filter( (array) self::at( $item, 'routes', array() ), 'is_array' ) as $route ) {
				$routes[] = array(
					'to'   => self::line( self::at( $route, 'to' ) ),
					'when' => self::group( self::at( $route, 'when', null ) ),
				);
			}
			$clean[] = array(
				'id'       => self::id( self::at( $item, 'id' ), 'n', $ids ),
				'name'     => self::line( self::at( $item, 'name' ) ),
				'enabled'  => rest_sanitize_boolean( self::at( $item, 'enabled', true ) ),
				'to'       => self::lines( self::at( $item, 'to', array() ) ),
				'routes'   => $routes,
				'cc'       => self::lines( self::at( $item, 'cc', array() ) ),
				'bcc'      => self::lines( self::at( $item, 'bcc', array() ) ),
				'reply_to' => self::line( self::at( $item, 'reply_to' ) ),
				'subject'  => self::line( self::at( $item, 'subject' ) ),
				'message'  => self::rich( self::at( $item, 'message' ) ),
				'when'     => self::group( self::at( $item, 'when', null ) ),
			) + Mail_Design::options( $item );
		}
		return $clean;
	}

	/**
	 * Cleans the confirmations. There is always one, and the last has no condition.
	 *
	 * @param mixed $items Confirmations.
	 * @return array[]
	 */
	public static function confirmations( $items ) {
		$items = array_values( array_filter( (array) $items, 'is_array' ) );
		if ( ! $items ) {
			$items = array( array( 'message' => __( 'Thank you. Your answers have been sent.', 'liberonda-forms' ) ) );
		}
		$ids   = array();
		$clean = array();
		foreach ( $items as $i => $item ) {
			$clean[] = array(
				'id'      => self::id( self::at( $item, 'id' ), 'c', $ids ),
				'type'    => self::choice( self::at( $item, 'type' ), array( 'message', 'page', 'url' ) ),
				'message' => self::rich( self::at( $item, 'message' ) ),
				'page_id' => absint( self::at( $item, 'page_id', 0 ) ),
				'url'     => self::url( self::at( $item, 'url' ) ),
				'when'    => count( $items ) - 1 === $i ? null : self::group( self::at( $item, 'when', null ) ),
			) + After\Screen::clean( $item );
		}
		return $clean;
	}

	/**
	 * Cleans an address that may hold placeholders such as {field:email}.
	 *
	 * @param mixed $value Address.
	 * @return string
	 */
	public static function url( $value ) {
		$tags = array();
		// esc_url_raw() would drop the braces: the placeholders wait aside.
		$value = preg_replace_callback(
			Merge_Tags::PATTERN,
			static function ( $m ) use ( &$tags ) {
				$mark          = 'lbftag' . count( $tags ) . 'z';
				$tags[ $mark ] = $m[0];
				return $mark;
			},
			self::line( $value )
		);
		$clean = strtr( esc_url_raw( (string) $value ), $tags );
		// These two are whole addresses: the "http://" put before a word would break them.
		return (string) preg_replace( '~^http://(?=\{(?:entry:link|site:url)\})~', '', $clean );
	}
}
