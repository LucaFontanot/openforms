<?php
/**
 * From posted data to the answers of a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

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
		$posted  = isset( $post['liberonda_forms'] ) && is_array( $post['liberonda_forms'] ) ? $post['liberonda_forms'] : array();
		$fields  = array();
		$values  = array();
		$confirm = array();
		$broken  = array();
		$secrets = array();
		$tables  = array();
		foreach ( $doc['fields'] as $field ) {
			$type = Fields::get( $field['type'] );
			if ( ! $type || ! $type->is_input() ) {
				continue;
			}
			$key = $field['key'];
			if ( $type instanceof Fields\Repeater ) {
				$field['lang']  = $lang;
				$tables[ $key ] = Repeater\Rows::read( isset( $posted[ $key ] ) ? $posted[ $key ] : null, $field, $lang, $trusted );
				$fields[ $key ] = array( $field, $type );
				$values[ $key ] = $tables[ $key ]['rows'];
				continue;
			}
			$got            = self::take( isset( $posted[ $key ] ) ? $posted[ $key ] : null, $field, $type, $lang, $trusted );
			$field          = $got['field'];
			$values[ $key ] = $got['value'];
			if ( array_key_exists( 'confirm', $got ) ) {
				$confirm[ $key ] = $got['confirm'];
			}
			if ( isset( $got['broken'] ) ) {
				$broken[ $key ] = $got['broken'];
			}
			$fields[ $key ] = array( $field, $type );
			if ( 'password' === $field['type'] ) {
				$secrets[ $key ] = true;
			}
		}

		// How many rows are needed may be the answer of another field.
		foreach ( $tables as $key => $read ) {
			$group          = $fields[ $key ][0];
			$asked          = '' !== $group['rows_from'] && isset( $values[ $group['rows_from'] ] ) ? $values[ $group['rows_from'] ] : null;
			$tables[ $key ] = Repeater\Rows::settle( $read, Repeater\Rows::bounds( $group, $asked, $group['required'] )[0] );
			$values[ $key ] = $tables[ $key ]['rows'];
		}

		Hooks::action( 'liberonda_forms_before_validate', array_diff_key( self::without_blanks( $values, $tables ), $secrets ), $doc );

		list( $values, $states ) = Calculations::resolve( $doc, $values );

		$clean  = array();
		$errors = array();
		foreach ( $fields as $key => $pair ) {
			list( $field, $type ) = $pair;
			$state                = isset( $states[ $key ] ) ? $states[ $key ] : array();
			if ( ( isset( $state['visible'] ) && ! $state['visible'] ) || ! empty( $state['disabled'] ) ) {
				continue;
			}
			if ( isset( $tables[ $key ] ) ) {
				$seen = array_diff_key( $values, $secrets );
				$from = $field['rows_from'];
				if ( isset( $states[ $from ] ) ) {
					$seen[ $from ] = $states[ $from ]['visible'] && ! $states[ $from ]['disabled'] ? $states[ $from ]['value'] : '';
				}
				$tables[ $key ]['rows'] = is_array( $values[ $key ] ) ? $values[ $key ] : array();
				$judged                 = Repeater\Check::rows( $field, $tables[ $key ], $state, $seen, compact( 'lang', 'trusted' ) );
				$clean[ $key ]          = $judged[0];
				$errors                += $judged[1];
				continue;
			}
			$value         = array_key_exists( 'value', $state ) && null !== $state['value'] ? $state['value'] : $values[ $key ];
			$clean[ $key ] = $value;
			$found         = isset( $broken[ $key ] ) ? array( 'message' => $broken[ $key ] ) : self::judge(
				$value,
				$field,
				$type,
				$state,
				array(
					'lang'    => $lang,
					'trusted' => $trusted,
					'values'  => array_diff_key( $values, $secrets ),
					'confirm' => isset( $confirm[ $key ] ) ? $confirm[ $key ] : null,
				)
			);
			if ( $found ) {
				$errors[ $key ] = $found;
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
				$sorted += $key === $first ? array( $key => $wrong ) : array_filter(
					$errors,
					static function ( $name ) use ( $key ) {
						// Those of the rows of a group begin with its key.
						return (string) $key === (string) $name || 0 === strpos( (string) $name, $key . '.' );
					},
					ARRAY_FILTER_USE_KEY
				);
			}
			$errors = $sorted;
		}

		$filtered = Submission::filtered( 'liberonda_forms_validate', $errors, array_diff_key( self::without_blanks( $clean, $tables ), $secrets ), $doc );
		$errors   = is_array( $filtered ) ? $filtered : $errors;
		foreach ( $errors as $key => $error ) {
			if ( is_string( $error ) ) {
				$errors[ $key ] = array( 'message' => $error );
			}
		}
		// An unreadable number is marked "!text": no filter can let it be saved.
		foreach ( $fields as $key => $pair ) {
			if ( $pair[1] instanceof Fields\Number && isset( $clean[ $key ] ) && is_string( $clean[ $key ] ) && 0 === strpos( $clean[ $key ], '!' ) && ! isset( $errors[ $key ] ) ) {
				$errors[ $key ] = array( 'message' => __( 'This value is not valid.', 'liberonda-forms' ) );
			}
		}
		foreach ( array_intersect_key( $tables, $clean ) as $key => $read ) {
			$errors += Repeater\Check::unreadable( $fields[ $key ][0], $read, $clean[ $key ], $errors );
		}
		if ( ! $errors ) {
			$clean = self::without_blanks( $clean, $tables );
		} elseif ( $tables ) {
			// The page shows each row in the place its errors are named after.
			foreach ( array_intersect_key( $tables, $clean ) as $key => $read ) {
				$clean[ $key ] = Repeater\Check::numbered( $read, $clean[ $key ] );
			}
		}
		return array( $clean, $errors, array_intersect_key( $values, $secrets ) );
	}

	/** The values with the filled rows of each group only. */
	private static function without_blanks( array $values, array $tables ) {
		foreach ( array_intersect_key( $values, $tables ) as $key => $rows ) {
			$values[ $key ] = Repeater\Rows::filled( $rows );
		}
		return $values;
	}

	/**
	 * One posted answer in its canonical form. Also for the fields in the rows of a group.
	 *
	 * @param mixed  $given   Posted value, null for none.
	 * @param array  $field   Field.
	 * @param object $type    Its type.
	 * @param string $lang    Locale.
	 * @param bool   $trusted Whether code sent it.
	 * @return array { field: with the language of its numbers, value, confirm: when typed twice, broken: why it cannot be read }.
	 */
	public static function take( $given, array $field, $type, $lang, $trusted ): array {
		$too_long = false;
		// Numbers are read with the separators of the form's language, pack installed or not.
		// Code gives numbers with a point, whatever the language.
		$field['lang'] = $trusted && $type instanceof Fields\Number ? 'en_US' : $lang;
		$out           = array( 'field' => $field );
		$raw           = null === $given ? null : self::clean( $given, 0, $too_long, $type->longest() );
		if ( is_array( $raw ) && array_key_exists( 'confirm', $raw ) ) {
			$out['confirm'] = $raw['confirm'];
			unset( $raw['confirm'] );
			if ( array_key_exists( 'value', $raw ) ) {
				$raw = $raw['value'];
			} elseif ( array_key_exists( 0, $raw ) ) {
				$raw = $raw[0];
			}
		}
		if ( $too_long ) {
			$out['broken'] = __( 'This text is too long.', 'liberonda-forms' );
		}
		try {
			$out['value'] = $type->parse( $raw, $field );
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			$out['value']  = '';
			$out['broken'] = __( 'This value is not valid.', 'liberonda-forms' );
		}
		return $out;
	}

	/**
	 * What is wrong with one answer.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field, its "lang" set by take() when it is a number.
	 * @param object $type  Its type.
	 * @param array  $state State as Logic gives it.
	 * @param array  $ctx   lang, trusted, values, confirm; rows for a group.
	 * @return array { message, parts }, empty when it is right.
	 */
	public static function judge( $value, array $field, $type, array $state, array $ctx ): array {
		$trusted = ! empty( $ctx['trusted'] );
		if ( 'email' === $field['type'] && is_string( $value ) && strlen( $value ) > 190 ) {
			return array( 'message' => __( 'This e-mail address is too long.', 'liberonda-forms' ) );
		}
		if ( ! isset( $field['lang'] ) ) {
			$field['lang'] = $trusted && $type instanceof Fields\Number ? 'en_US' : $ctx['lang'];
		}
		try {
			$found = $type->validate(
				$value,
				$field,
				array(
					'lang'     => $ctx['lang'],
					// A visitor cannot fill in a value they do not see.
					'required' => ( $trusted || 'hidden' !== $field['type'] ) && ( isset( $state['required'] ) ? (bool) $state['required'] : ! empty( $field['required'] ) ),
					'options'  => isset( $state['options'] ) ? $state['options'] : null,
					'values'   => $ctx['values'],
					// Code has nothing to type twice.
					'confirm'  => null !== $ctx['confirm'] ? $ctx['confirm'] : ( $trusted ? $value : null ),
					'rows'     => ! empty( $ctx['rows'] ),
				)
			);
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			$found = array( 'invalid' => __( 'This value is not valid.', 'liberonda-forms' ) );
		}
		return $found ? self::shape( (array) $found ) : array();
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
			$field['lang'] = $type instanceof Fields\Number || $type instanceof Fields\Repeater ? 'en_US' : $entry['lang'];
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
				'liberonda_forms_invalid',
				__( 'Please check the fields marked below.', 'liberonda-forms' ),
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
