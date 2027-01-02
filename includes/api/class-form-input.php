<?php
/**
 * What the form API accepts.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Api;

use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Fields as Registry;
use Liberonda\Forms\Integrations as Runner;
use Liberonda\Forms\Repeater\Rows;
use Liberonda\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Sanitising drops what it does not know or finds unsafe without a word. Somebody who writes
 * from code, or an assistant, is told instead.
 *
 * @internal
 */
class Form_Input {

	private static function check_keys( array $doc ) {
		$unknown = array_diff( array_keys( $doc ), Forms::DOC_KEYS );
		/* translators: 1: names, 2: names. */
		return $unknown ? self::error( 'liberonda_forms_unknown_key', sprintf( __( 'A form has no "%1$s". It has: %2$s.', 'liberonda-forms' ), implode( '", "', $unknown ), implode( ', ', Forms::DOC_KEYS ) ), 400 ) : null;
	}

	/** Sanitising drops what it does not know or finds unsafe: say it instead. */
	public static function check_doc( array $doc ) {
		$error = self::check_keys( $doc );
		$keys  = array();
		foreach ( ! $error && isset( $doc['fields'] ) ? (array) $doc['fields'] : array() as $field ) {
			$error = $error ? $error : self::check_field( $field );
			if ( ! $error && isset( $field['key'] ) ) {
				$error                 = isset( $keys[ $field['key'] ] ) ? self::duplicate_key( $field['key'] ) : null;
				$keys[ $field['key'] ] = true;
			}
			foreach ( $error ? array() : self::inside( $field ) as $inner ) {
				if ( isset( $inner['key'] ) ) {
					$error                 = isset( $keys[ $inner['key'] ] ) ? self::duplicate_key( $inner['key'] ) : $error;
					$keys[ $inner['key'] ] = true;
				}
			}
		}
		foreach ( ! $error && isset( $doc['integrations'] ) ? (array) $doc['integrations'] : array() as $name => $item ) {
			$error = $error ? $error : self::check_integration( (string) $name, $item );
		}
		if ( $error ) {
			return $error;
		}
		if ( isset( $doc['design'] ) ) {
			$given = array_filter(
				(array) $doc['design'],
				static function ( $value ) {
					return '' !== $value && null !== $value;
				}
			);
			$lost  = array_diff_key( $given, Schema::design( $given ) );
			if ( $lost ) {
				/* translators: %s: names of design settings. */
				return Args::bad( sprintf( __( 'These design settings do not exist or their value is not allowed: %s.', 'liberonda-forms' ), implode( ', ', array_keys( $lost ) ) ) );
			}
		}
		foreach ( isset( $doc['confirmations'] ) ? (array) $doc['confirmations'] : array() as $item ) {
			$url = is_array( $item ) && isset( $item['url'] ) ? $item['url'] : '';
			if ( '' === $url ) {
				continue;
			}
			$kept = Cleaner::confirmations( array( $item ) );
			if ( ! is_string( $url ) || empty( $kept[0]['url'] ) ) {
				return Args::bad( __( 'A redirect goes to an address that starts with https:// or http://, or to a path of the site.', 'liberonda-forms' ) );
			}
		}
		return null;
	}

	private static function check_integration( $name, $item ) {
		$known = is_array( $item ) && ! array_diff( array_keys( $item ), array( 'enabled', 'settings', 'feeds' ) ) && ( ! isset( $item['feeds'] ) || is_array( $item['feeds'] ) ) && ( ! isset( $item['settings'] ) || is_array( $item['settings'] ) || is_object( $item['settings'] ) );
		if ( ! $known ) {
			/* translators: %s: id of an integration. */
			return self::error( 'liberonda_forms_unknown_setting', sprintf( __( 'An integration has "enabled", "settings" and "feeds": "%s" was given something else.', 'liberonda-forms' ), $name ), 400 );
		}
		$integration = Runner::get( $name );
		$settings    = isset( $item['settings'] ) ? (array) $item['settings'] : array();
		if ( ! $integration ) {
			return null;
		}
		$has     = array_column( Runner::describe( $integration )['settings'], 'key' );
		$unknown = array_diff( array_keys( $settings ), $has );
		if ( $unknown ) {
			/* translators: 1: id of an integration, 2: names, 3: names. */
			return self::error( 'liberonda_forms_unknown_setting', sprintf( __( 'The integration "%1$s" has no setting "%2$s". It has: %3$s.', 'liberonda-forms' ), $name, implode( '", "', $unknown ), implode( ', ', $has ) ), 400 );
		}
		return array_filter( $settings, 'is_array' ) || array_filter( $settings, 'is_object' ) ? Args::bad() : null;
	}

	/** The fields written in a group. */
	private static function inside( $field ): array {
		return is_array( $field ) && isset( $field['type'], $field['fields'] ) && 'repeater' === $field['type'] ? array_filter( (array) $field['fields'], 'is_array' ) : array();
	}

	/** What is wrong with the fields of a group, or null. */
	private static function check_group( array $field ) {
		foreach ( self::inside( $field ) as $inner ) {
			if ( isset( $inner['type'] ) && is_string( $inner['type'] ) && ! Rows::allows( $inner['type'] ) ) {
				/* translators: %s: id of a field type. */
				return self::error( 'liberonda_forms_field_type', sprintf( __( 'A field of type "%s" cannot stand in a group that repeats.', 'liberonda-forms' ), $inner['type'] ), 400 );
			}
			$error = self::check_field( $inner );
			if ( $error ) {
				return $error;
			}
		}
		return null;
	}

	/** Sanitising would drop what it does not know without a word: say it instead. */
	public static function check_field( $field ) {
		if ( ! is_array( $field ) ) {
			return self::error( 'liberonda_forms_invalid', __( 'A field is an object with "type" and "label".', 'liberonda-forms' ), 400 );
		}
		if ( isset( $field['key'] ) && ( ! is_string( $field['key'] ) || ! preg_match( '/^[a-z][a-z0-9_]{0,39}$/D', $field['key'] ) ) ) {
			return self::error( 'liberonda_forms_invalid', __( 'A field key starts with a lowercase letter and has up to 40 letters, numbers and _.', 'liberonda-forms' ), 400 );
		}
		if ( ! isset( $field['type'] ) ) {
			return null;
		}
		$type = is_string( $field['type'] ) ? Registry::get( $field['type'] ) : null;
		if ( ! $type ) {
			// A field of a plugin that is switched off is passed back as it was.
			if ( isset( $field['id'] ) ) {
				return null;
			}
			/* translators: 1: a name, 2: list of names. */
			return self::error( 'liberonda_forms_field_type', sprintf( __( 'There is no field type "%1$s". The types are: %2$s.', 'liberonda-forms' ), is_string( $field['type'] ) ? $field['type'] : '', implode( ', ', array_keys( Registry::all() ) ) ), 400 );
		}
		$known   = array_merge( Forms::FIELD_KEYS, array_keys( $type->defaults() ) );
		$unknown = array_diff( array_keys( $field ), $known, array( 'id' ) );
		/* translators: 1: a type, 2: names, 3: names. */
		return $unknown ? self::error( 'liberonda_forms_unknown_setting', sprintf( __( 'A field of type "%1$s" has no setting "%2$s". It has: %3$s.', 'liberonda-forms' ), $field['type'], implode( '", "', $unknown ), implode( ', ', array_unique( $known ) ) ), 400 ) : self::check_group( $field );
	}

	public static function duplicate_key( $key ) {
		/* translators: %s: field key. */
		return self::error( 'liberonda_forms_duplicate_key', sprintf( __( 'Another field already has the key "%s".', 'liberonda-forms' ), $key ), 409 );
	}

	private static function error( $code, $message, $status ) {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
