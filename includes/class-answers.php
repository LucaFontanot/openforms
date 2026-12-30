<?php
/**
 * From posted data to the answers of a form.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

/**
 * The published form says which answers exist; this reads, cleans and checks them.
 */
class Answers {

	/** Longest single answer in bytes. */
	const MAX_BYTES = 60000;

	/** Make posted data safe to handle: valid UTF-8, no NUL, bounded depth and size. */
	private static function clean( $raw, $depth, &$too_long, $longest = self::MAX_BYTES ) {
		if ( is_array( $raw ) ) {
			if ( $depth > 4 ) {
				return array();
			}
			$out = array();
			foreach ( array_slice( $raw, 0, 500, true ) as $key => $item ) {
				$out[ $key ] = self::clean( $item, $depth + 1, $too_long, $longest );
			}
			return $out;
		}
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		$raw = (string) $raw;
		if ( strlen( $raw ) > $longest ) {
			$too_long = true;
			return '';
		}
		// Valid text is left exactly as typed (a password may end in a space); a bad byte costs only itself.
		if ( ! preg_match( '//u', $raw ) ) {
			$raw = Schema::text( $raw );
		}
		return str_replace( "\0", '', $raw );
	}

	/**
	 * Parse, apply the logic and validate.
	 *
	 * @return array { values of the visible fields, errors, passwords by key }.
	 */
	public static function read( array $doc, array $post, $lang, $trusted = false ) {
		$posted  = isset( $post['opf'] ) && is_array( $post['opf'] ) ? $post['opf'] : array();
		$fields  = array();
		$values  = array();
		$confirm = array();
		$broken  = array();
		$secrets = array();
		foreach ( $doc['fields'] as $field ) {
			$type = Fields::get( $field['type'] );
			if ( ! $type || ! $type->is_input() ) {
				continue;
			}
			$key      = $field['key'];
			$too_long = false;
			// Numbers are read with the separators of the form's language, pack installed or not.
			// Code gives numbers with a point, whatever the language.
			$field['lang'] = $trusted && $type instanceof Fields\Number ? 'en_US' : $lang;
			$raw      = isset( $posted[ $key ] ) ? self::clean( $posted[ $key ], 0, $too_long, $type->longest() ) : null;
			if ( is_array( $raw ) && array_key_exists( 'confirm', $raw ) ) {
				$confirm[ $key ] = $raw['confirm'];
				unset( $raw['confirm'] );
				if ( array_key_exists( 'value', $raw ) ) {
					$raw = $raw['value'];
				} elseif ( array_key_exists( 0, $raw ) ) {
					$raw = $raw[0];
				}
			}
			if ( $too_long ) {
				$broken[ $key ] = __( 'This text is too long.', 'openforms' );
			}
			try {
				$values[ $key ] = $type->parse( $raw, $field );
			} catch ( \Throwable $e ) {
				Submission::log( $e );
				$values[ $key ] = '';
				$broken[ $key ] = __( 'This value is not valid.', 'openforms' );
			}
			$fields[ $key ] = array( $field, $type );
			if ( 'password' === $field['type'] ) {
				$secrets[ $key ] = true;
			}
		}

		Hooks::action( 'openforms_before_validate', array_diff_key( $values, $secrets ), $doc );

		list( $values, $states ) = Calculations::resolve( $doc, $values );

		$clean  = array();
		$errors = array();
		foreach ( $fields as $key => $pair ) {
			list( $field, $type ) = $pair;
			$state                = isset( $states[ $key ] ) ? $states[ $key ] : array();
			if ( ( isset( $state['visible'] ) && ! $state['visible'] ) || ! empty( $state['disabled'] ) ) {
				continue;
			}
			$value         = array_key_exists( 'value', $state ) && null !== $state['value'] ? $state['value'] : $values[ $key ];
			$clean[ $key ] = $value;
			if ( isset( $broken[ $key ] ) ) {
				$errors[ $key ] = array( 'message' => $broken[ $key ] );
				continue;
			}
			if ( 'email' === $field['type'] && is_string( $value ) && strlen( $value ) > 190 ) {
				$errors[ $key ] = array( 'message' => __( 'This e-mail address is too long.', 'openforms' ) );
				continue;
			}
			try {
				$found = $type->validate(
					$value,
					$field,
					array(
						'lang'     => $lang,
						// A visitor cannot fill in a value they do not see.
						'required' => ( $trusted || 'hidden' !== $field['type'] ) && ( isset( $state['required'] ) ? (bool) $state['required'] : ! empty( $field['required'] ) ),
						'options'  => isset( $state['options'] ) ? $state['options'] : null,
						'values'   => array_diff_key( $values, $secrets ),
						// Code has nothing to type twice.
						'confirm'  => isset( $confirm[ $key ] ) ? $confirm[ $key ] : ( $trusted ? $value : null ),
					)
				);
			} catch ( \Throwable $e ) {
				Submission::log( $e );
				$found = array( 'invalid' => __( 'This value is not valid.', 'openforms' ) );
			}
			if ( $found ) {
				$errors[ $key ] = self::shape( (array) $found );
			}
		}

		// At least one of several products. Only those that can be chosen count, and the first answers for all.
		$group = array_intersect_key( Fields\Product::one_of( array_column( $fields, 0 ) ), $clean );
		$none  = $group && ! array_filter(
			array_keys( $group ),
			static function ( $key ) use ( $clean, $fields ) {
				return ! $fields[ $key ][1]->is_empty( $clean[ $key ] );
			}
		);
		if ( $none && ! isset( $errors[ key( $group ) ] ) ) {
			$first  = key( $group );
			$wrong  = array(
				'message' => Fields\Product::none_chosen( reset( $group ) ),
				'line'    => true,
			);
			$sorted = array();
			foreach ( array_keys( $clean ) as $key ) {
				$sorted += $key === $first ? array( $key => $wrong ) : array_intersect_key( $errors, array( $key => true ) );
			}
			$errors = $sorted;
		}

		$filtered = Submission::filtered( 'openforms_validate', $errors, array_diff_key( $clean, $secrets ), $doc );
		$errors   = is_array( $filtered ) ? $filtered : $errors;
		foreach ( $errors as $key => $error ) {
			if ( is_string( $error ) ) {
				$errors[ $key ] = array( 'message' => $error );
			}
		}
		// An unreadable number is marked "!text": no filter can let it be saved.
		foreach ( $fields as $key => $pair ) {
			if ( $pair[1] instanceof Fields\Number && isset( $clean[ $key ] ) && is_string( $clean[ $key ] ) && 0 === strpos( $clean[ $key ], '!' ) && ! isset( $errors[ $key ] ) ) {
				$errors[ $key ] = array( 'message' => __( 'This value is not valid.', 'openforms' ) );
			}
		}
		return array( $clean, $errors, array_intersect_key( $values, $secrets ) );
	}

	/**
	 * Change some answers of a stored entry, for the panel and the API. Passwords, and fields
	 * whose type is not there, are left as they are. Values are in their stored form.
	 *
	 * @return int|\WP_Error How many fields were written.
	 */
	public static function edit( array $entry, array $values ) {
		$clean  = array();
		$errors = array();
		$doc    = Entries::doc( $entry ) + array( 'fields' => array() );
		// A pasted list of choices may have other values in each language.
		$lists  = array_column( Schema::localize( $doc, $entry['lang'] )['fields'], 'source_list', 'key' );
		foreach ( $doc['fields'] as $field ) {
			$type = Fields::get( $field['type'] );
			$key  = $field['key'];
			if ( ! array_key_exists( $key, $values ) || ! $type || ! $type->is_input() || 'password' === $field['type'] ) {
				continue;
			}
			if ( isset( $lists[ $key ] ) ) {
				$field['source_list'] = $lists[ $key ];
			}
			// What is there stays allowed, also when the form does not offer it any more.
			$field['stored'] = isset( $entry['data'][ $key ] ) ? $entry['data'][ $key ] : '';
			// A number has a point here, whatever the language.
			$field['lang'] = $type instanceof Fields\Number ? 'en_US' : $entry['lang'];
			$value         = $type->parse( $values[ $key ], $field );
			$value         = $type->revised( $value, $field['stored'] );
			$field['lang'] = $entry['lang'];
			$found         = $type->validate(
				$value,
				$field,
				array(
					'lang'     => $entry['lang'],
					'required' => false,
					'options'  => null,
					'values'   => $entry['data'],
					'confirm'  => $value,
				)
			);
			if ( $found ) {
				$errors[ $key ] = (string) reset( $found );
			}
			$clean[ $key ] = $value;
		}
		if ( $errors ) {
			return new \WP_Error(
				'opf_invalid',
				__( 'Please check the fields marked below.', 'openforms' ),
				array(
					'status' => 422,
					'errors' => $errors,
				)
			);
		}
		$done = $clean ? Unique::change( $entry, $doc, $clean ) : true;
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		if ( $clean ) {
			Entries::note( $entry['id'], 'edited', 'event' );
		}
		return count( $clean );
	}

	/** code => message and part:code => message into { message, parts }. */
	private static function shape( array $found ) {
		$message = '';
		$parts   = array();
		foreach ( $found as $code => $text ) {
			$split = explode( ':', (string) $code, 2 );
			if ( isset( $split[1] ) ) {
				$parts += array( $split[0] => (string) $text );
			} elseif ( '' === $message ) {
				$message = (string) $text;
			}
		}
		$out = array( 'message' => '' !== $message ? $message : (string) reset( $parts ) );
		if ( $parts ) {
			$out['parts'] = $parts;
		}
		return $out;
	}

	/**
	 * Whether nobody answered anything. Hidden fields and defaults left as they were are not answers.
	 * A form that shows no field to fill in is never blank.
	 */
	public static function blank( array $doc, array $values ) {
		$states = Calculations::resolve( $doc, $values )[1];
		$asked  = false;
		foreach ( $doc['fields'] as $field ) {
			$type = Fields::get( $field['type'] );
			$key  = $field['key'];
			if ( ! $type || ! $type->is_input() || $type->silent( $field ) || ! array_key_exists( $key, $values )
				|| ( isset( $states[ $key ]['visible'] ) && ! $states[ $key ]['visible'] ) || ! empty( $states[ $key ]['disabled'] ) ) {
				continue;
			}
			$asked = true;
			if ( $type->is_empty( $values[ $key ] ) || ! $type->answered( $values[ $key ], $field ) ) {
				continue;
			}
			$default = isset( $field['default'] ) ? $field['default'] : '';
			if ( '' === $default || array() === $default || $type->parse( $default, $field ) !== $values[ $key ] ) {
				return false;
			}
		}
		return $asked;
	}
}
