<?php
/**
 * The questions a report can speak about.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Stats;

use Liberonda\Forms\Abilities_Guard;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Entry_Search;
use Liberonda\Forms\Fields;
use Liberonda\Forms\Logic;
use Liberonda\Forms\Merge_Tags;

defined( 'ABSPATH' ) || exit;

/**
 * Read from the form as it is now and from every version that received an entry, so that the
 * answers to a question that was removed are not lost.
 *
 * @internal
 */
class Questions {

	/** What is never shown, not even as a number. */
	const NEVER = array( 'password', 'serial' );

	/** Type => how its answers are summed up. What is not here is a text. */
	const KINDS = array(
		'radio'       => 'choice',
		'select'      => 'choice',
		'checkboxes'  => 'choice',
		'multiselect' => 'choice',
		'country'     => 'choice',
		'state'       => 'choice',
		'color'       => 'choice',
		'yesno'       => 'yesno',
		'toggle'      => 'yesno',
		'privacy'     => 'yesno',
		'terms'       => 'yesno',
		'rating'      => 'points',
		'scale'       => 'points',
		'ranking'     => 'ranking',
		'matrix'      => 'matrix',
		'number'      => 'number',
		'currency'    => 'number',
		'quantity'    => 'number',
		'product'     => 'number',
		'slider'      => 'number',
		'range'       => 'number',
		'calculation' => 'number',
		'date'        => 'date',
		'daterange'   => 'date',
		'time'        => 'time',
		// Who somebody is cannot be summed up: only how many answered.
		'name'        => 'count',
		'email'       => 'count',
		'phone'       => 'count',
		'address'     => 'count',
		'username'    => 'count',
		'file'        => 'count',
		'signature'   => 'count',
	);

	/**
	 * The questions of a form.
	 *
	 * @param array $form As Forms::get() gives it.
	 * @return array { list: questions, hidden: how many sensitive ones were left out }.
	 */
	public static function of( array $form ): array {
		$docs = array( $form['doc'] );
		$sent = array_map( 'intval', array_column( Entry_Search::sent_with( $form['id'] ), 'version' ) );
		rsort( $sent );
		foreach ( $sent as $version ) {
			$docs[] = Entries::doc(
				array(
					'form_id' => $form['id'],
					'version' => $version,
				)
			);
		}
		// What was sensitive once stays so.
		$secret = array_flip( Abilities_Guard::sensitive_keys( $docs ) );
		$list   = array();
		$hidden = array();
		foreach ( $docs as $n => $doc ) {
			foreach ( isset( $doc['fields'] ) ? (array) $doc['fields'] : array() as $field ) {
				if ( isset( $secret[ $field['key'] ] ) ) {
					// A password is no question anybody would look for here.
					$hidden += 'password' === $field['type'] ? array() : array( $field['key'] => true );
					continue;
				}
				if ( empty( $field['fields'] ) || ! is_array( $field['fields'] ) ) {
					self::put( $list, $field, null, $n );
					continue;
				}
				// A group of fields that repeats: each of them is a question, asked once for each row.
				foreach ( $field['fields'] as $sub ) {
					$key = $field['key'] . '.' . $sub['key'];
					if ( ! empty( $sub['sensitive'] ) || 'password' === $sub['type'] || isset( $secret[ $key ] ) ) {
						$secret[ $key ] = true;
						$hidden[ $key ] = true;
						continue;
					}
					self::put( $list, $sub, $field, $n );
				}
			}
		}
		// An older version may have said that what a newer one shows is sensitive.
		return array(
			'list'   => array_values( array_diff_key( $list, $secret ) ),
			'hidden' => count( $hidden ),
		);
	}

	/** Adds a question, or to one that is there the choices it once had. */
	private static function put( array &$list, array $field, $parent, $n ) {
		$type = Fields::get( $field['type'] );
		if ( in_array( $field['type'], Logic::NO_ANSWER, true ) || in_array( $field['type'], self::NEVER, true ) || ( $type && ! $type->is_input() ) ) {
			return;
		}
		$key = ( $parent ? $parent['key'] . '.' : '' ) . $field['key'];
		if ( isset( $list[ $key ] ) ) {
			$list[ $key ]['older'][] = $field;
			return;
		}
		$kind = isset( self::KINDS[ $field['type'] ] ) ? self::KINDS[ $field['type'] ] : ( $type && $type->has_options() ? 'choice' : 'text' );
		if ( 'rating' === $field['type'] && isset( $field['symbol'] ) && 'thumbs' === $field['symbol'] ) {
			$kind = 'yesno';
		}
		$list[ $key ] = array(
			'key'    => $key,
			'label'  => Merge_Tags::label( Fields::called( $field ) ),
			'group'  => $parent ? Merge_Tags::label( Fields::called( $parent ) ) : '',
			'kind'   => $kind,
			'type'   => $field['type'],
			'field'  => $field,
			'older'  => array(),
			'parent' => $parent ? $parent['key'] : '',
			// Not in the form any more.
			'gone'   => $n > 0,
		);
	}

	/**
	 * The answers an entry gives to a question: one, or one for each row.
	 *
	 * @param array $question Question.
	 * @param array $data     Answers of the entry.
	 * @return array Without the empty ones.
	 */
	public static function answers( array $question, array $data ): array {
		$values = array();
		if ( '' === $question['parent'] ) {
			$values[] = isset( $data[ $question['key'] ] ) ? $data[ $question['key'] ] : '';
		} else {
			$rows = isset( $data[ $question['parent'] ] ) ? $data[ $question['parent'] ] : array();
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				$values[] = is_array( $row ) && isset( $row[ $question['field']['key'] ] ) ? $row[ $question['field']['key'] ] : '';
			}
		}
		return array_values(
			array_filter(
				$values,
				static function ( $value ) use ( $question ) {
					// A product nobody took is no answer; "no" is one.
					return self::filled( $value ) && ! ( 'product' === $question['type'] && is_scalar( $value ) && 0.0 === (float) $value );
				}
			)
		);
	}

	/** Whether anything is in a value, however deep. */
	private static function filled( $value ): bool {
		if ( is_array( $value ) ) {
			foreach ( $value as $one ) {
				if ( self::filled( $one ) ) {
					return true;
				}
			}
			return false;
		}
		return null !== $value && false !== $value && '' !== trim( (string) $value );
	}
}
