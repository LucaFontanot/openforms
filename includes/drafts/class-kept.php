<?php
/**
 * Which answers may be kept before the form is sent, and what is read in them.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Drafts;

use Liberonda\Forms\Fields;
use Liberonda\Forms\Fields\Number;
use Liberonda\Forms\Mailer;
use Liberonda\Forms\Renderer;
use Liberonda\Forms\Repeater\Rows;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Upload_Store;
use Liberonda\Forms\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * Answers are kept as they were posted, { key: what stands in liberonda_forms[key] }, so that one that is
 * half written or wrong comes back as it was typed.
 *
 * @internal
 */
class Kept {

	/** Never kept, whoever asks. A calculation is made again by itself. */
	const NEVER = array( 'password', 'signature', 'payment', 'calculation' );

	/** Most bytes of the answers of one person. */
	const MOST = 1048576;

	/** Whether a field, or a field inside another one, is never kept. */
	public static function secret( array $field ): bool {
		return ! empty( $field['sensitive'] ) || in_array( isset( $field['type'] ) ? $field['type'] : '', self::NEVER, true );
	}

	/** Keys of the fields of a repeating group that are never kept. Files have no place there. */
	public static function secrets_inside( array $field ): array {
		return array_values( array_column( array_filter( Rows::fields( $field ), array( self::class, 'secret' ) ), 'key' ) );
	}

	/** Fields a person fills in that this form can keep: key => field. */
	public static function fields( array $doc ): array {
		$out = array();
		foreach ( $doc['fields'] as $field ) {
			$type = Fields::get( $field['type'] );
			if ( $type && $type->is_input() && ! self::secret( $field ) ) {
				$out[ $field['key'] ] = $field;
			}
		}
		return $out;
	}

	/** Names of the fields that must be filled in again, in the language of the document. */
	public static function forgotten( array $doc ): array {
		$out = array();
		foreach ( $doc['fields'] as $field ) {
			$type = Fields::get( $field['type'] );
			if ( $type && $type->is_input() && 'calculation' !== $field['type'] && self::secret( $field ) && ! $type->silent( $field ) ) {
				$out[] = self::label( $field );
			}
		}
		return $out;
	}

	/** The name of a field as plain text. */
	public static function label( array $field ): string {
		$type  = Fields::get( $field['type'] );
		$label = '' !== $field['label'] || ! $type ? $field['label'] : $type->name();
		return preg_replace( '/\[([^\[\]]+)\]\([^()\s]+\)/', '$1', $label );
	}

	/** Valid text in arrays that are not too deep. */
	private static function clean( $raw, $depth = 0 ) {
		if ( is_array( $raw ) ) {
			$out = array();
			foreach ( $depth > 4 ? array() : array_slice( $raw, 0, 500, true ) as $key => $item ) {
				if ( is_int( $key ) || preg_match( '/^[A-Za-z0-9_\-.]{1,190}$/D', $key ) ) {
					$out[ $key ] = self::clean( $item, $depth + 1 );
				}
			}
			return $out;
		}
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		$raw = (string) $raw;
		return str_replace( "\0", '', preg_match( '//u', $raw ) ? $raw : Schema::text( $raw ) );
	}

	/**
	 * The answers of a request, or of a draft, that this document has a place for.
	 *
	 * @param array $doc    Document.
	 * @param mixed $posted What stands in "liberonda_forms".
	 * @return array
	 */
	public static function answers( array $doc, $posted ): array {
		$out = array();
		foreach ( is_array( $posted ) ? self::fields( $doc ) : array() as $key => $field ) {
			if ( ! isset( $posted[ $key ] ) ) {
				continue;
			}
			$value = self::clean( $posted[ $key ] );
			$never = array_flip( self::secrets_inside( $field ) );
			if ( $never && is_array( $value ) ) {
				foreach ( $value as $i => $row ) {
					$value[ $i ] = is_array( $row ) ? array_diff_key( $row, $never ) : $row;
				}
			}
			if ( 'repeater' === $field['type'] && is_array( $value ) ) {
				// JavaScript puts numbered keys in the order of their numbers: rows that were moved
				// would come back where they began.
				$value = array_values( $value );
			}
			if ( 'file' === $field['type'] ) {
				// What the server refused travels as "!reason:name".
				$value = array_values(
					array_filter(
						(array) $value,
						static function ( $one ) {
							return is_string( $one ) && '' !== $one && '!' !== $one[0];
						}
					)
				);
			}
			$out[ $key ] = $value;
		}
		return $out;
	}

	/** The e-mail address in the answers: of the chosen field, or of the first that has one. */
	public static function address( array $doc, array $answers, $wanted ): string {
		foreach ( self::fields( $doc ) as $key => $field ) {
			if ( 'email' !== $field['type'] || ( '' !== $wanted && $wanted !== $key ) || ! isset( $answers[ $key ] ) ) {
				continue;
			}
			$value = $answers[ $key ];
			if ( is_array( $value ) ) {
				$value = isset( $value['value'] ) ? $value['value'] : ( isset( $value[0] ) ? $value[0] : '' );
			}
			$value = Mailer::address( $value );
			if ( '' !== $value ) {
				return $value;
			}
		}
		return '';
	}

	/**
	 * Whether the owner may read these answers before they are sent: the box is ticked, or the
	 * form asks for none and says so under its buttons.
	 */
	public static function agreed( array $doc, array $answers, array $set ): bool {
		if ( ! $set['unfinished'] || '' === $set['consent_field'] ) {
			return $set['unfinished'];
		}
		foreach ( $doc['fields'] as $field ) {
			if ( $field['key'] === $set['consent_field'] && in_array( $field['type'], Options::CONSENTS, true ) ) {
				$type = Fields::get( $field['type'] );
				return $type && isset( $answers[ $field['key'] ] ) && '1' === (string) $type->parse( $answers[ $field['key'] ], $field );
			}
		}
		return false;
	}

	/** Names of the files in the answers, as the table of the files knows them. */
	public static function files( array $doc, array $answers ): array {
		$out = array();
		foreach ( self::fields( $doc ) as $key => $field ) {
			if ( 'file' === $field['type'] && isset( $answers[ $key ] ) ) {
				$out = array_merge( $out, array_map( 'strval', array_keys( Uploads::read( $answers[ $key ] ) ) ) );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Takes out the files that are not waiting any more.
	 *
	 * @param array    $doc     Document.
	 * @param int      $form_id Form.
	 * @param array    $answers Answers.
	 * @param string[] $lost    Filled with the names of the fields that lost one.
	 * @return array
	 */
	public static function with_files( array $doc, $form_id, array $answers, array &$lost ): array {
		$rows = Upload_Store::many( self::files( $doc, $answers ), true );
		foreach ( self::fields( $doc ) as $key => $field ) {
			if ( 'file' !== $field['type'] || empty( $answers[ $key ] ) ) {
				continue;
			}
			$here = array();
			foreach ( Uploads::read( $answers[ $key ] ) as $uid => $name ) {
				if ( isset( $rows[ $uid ] ) && 'temp' === $rows[ $uid ]['status'] && $rows[ $uid ]['form_id'] === (int) $form_id ) {
					$here[] = $uid . '/' . $name;
				}
			}
			if ( count( $here ) < count( $answers[ $key ] ) ) {
				$lost[] = self::label( $field );
			}
			$answers[ $key ] = $here;
		}
		return $answers;
	}

	/** Numbers typed in one language, as another one writes them. */
	public static function translated( array $doc, array $answers, $from, $to ): array {
		if ( $from === $to || '' === (string) $from ) {
			return $answers;
		}
		list( $point ) = Number::separators( $to );
		foreach ( self::fields( $doc ) as $key => $field ) {
			$type = Fields::get( $field['type'] );
			if ( ! $type instanceof Number || ! isset( $answers[ $key ] ) || ! is_string( $answers[ $key ] ) ) {
				continue;
			}
			$value = $type->parse( $answers[ $key ], array( 'lang' => $from ) + $field );
			if ( is_string( $value ) && '' !== $value && '!' !== $value[0] ) {
				$answers[ $key ] = str_replace( '.', $point, $value );
			}
		}
		return $answers;
	}

	/** What decides whether an answer still fits: kinds, choices and order of the fields. */
	public static function shape( array $doc ): string {
		$out = array();
		foreach ( $doc['fields'] as $field ) {
			$out[] = array( $field['key'], $field['type'], array_column( $field['options'], 'value' ), array_column( Rows::fields( $field ), 'type', 'key' ) );
		}
		return md5( (string) wp_json_encode( $out ) );
	}

	/** The pages of a document, as the script numbers them: key => title. */
	public static function pages( array $doc ): array {
		$out = array();
		foreach ( $doc['fields'] as $field ) {
			if ( 'page' === $field['type'] ) {
				$out[ $field['key'] ] = Renderer::page_title( array( 'field' => $field ), count( $out ) + 1 );
			} elseif ( ! $out ) {
				// What stands before the first page field is a page without a name.
				$out[''] = '';
			}
		}
		return $out;
	}
}
