<?php
/**
 * Many questions with the same answers.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Fields;
use Liberonda\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Rows by columns: a table on a wide screen, one card for each row on a phone. The columns are
 * the options of the field, so an amount of theirs counts in calculations.
 */
class Matrix extends Input {

	use Probes;

	const MOST_ROWS = 50;

	/** Type key. */
	public function type(): string {
		return 'matrix';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Table of answers', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'rating';
	}

	/** The columns are options. */
	public function has_options(): bool {
		return true;
	}

	/** Several controls. */
	public function is_group(): bool {
		return true;
	}

	/** Many answers cannot come from one parameter. */
	public function prefillable(): bool {
		return false;
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'matrix_rows', 'type' => 'rows', 'label' => __( 'Rows', 'liberonda-forms' ), 'default' => array(), 'group' => 'choices' ),
			array(
				'key'     => 'row_answer',
				'type'    => 'select',
				'label'   => __( 'In each row', 'liberonda-forms' ),
				'choices' => array(
					'one'    => __( 'One of the columns', 'liberonda-forms' ),
					'many'   => __( 'Any number of columns', 'liberonda-forms' ),
					'rating' => __( 'Points, from one up', 'liberonda-forms' ),
				),
				'default' => 'one',
				'group'   => 'choices',
			),
			array( 'key' => 'points', 'type' => 'number', 'label' => __( 'Most points', 'liberonda-forms' ), 'default' => 5, 'min' => 3, 'max' => 10, 'group' => 'choices', 'show_if' => array( 'row_answer' => 'rating' ) ),
			array( 'key' => 'striped', 'type' => 'toggle', 'label' => __( 'A shade on every other row', 'liberonda-forms' ), 'default' => true, 'group' => 'look' ),
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$given                = isset( $field['matrix_rows'] ) && is_array( $field['matrix_rows'] ) ? $field['matrix_rows'] : array();
		$field                = parent::sanitize_config( $field );
		$field['points']      = is_int( $field['points'] ) ? max( 3, min( 10, $field['points'] ) ) : $field['points'];
		$field['matrix_rows'] = array();
		$taken                = array();
		foreach ( array_slice( array_values( $given ), 0, self::MOST_ROWS ) as $i => $row ) {
			$label = Schema::line( is_array( $row ) && isset( $row['label'] ) ? $row['label'] : ( is_scalar( $row ) ? $row : '' ) );
			$value = is_array( $row ) && isset( $row['value'] ) && is_scalar( $row['value'] ) ? strtolower( (string) $row['value'] ) : '';
			// A name in the answers, in addresses of tags and in conditions.
			if ( ! preg_match( '/^[a-z0-9_]{1,40}$/D', $value ) || isset( $taken[ $value ] ) ) {
				$value = trim( substr( (string) preg_replace( '/[^a-z0-9]+/', '_', strtolower( remove_accents( $label ) ) ), 0, 30 ), '_' );
				$value = '' === $value ? 'row_' . ( $i + 1 ) : $value;
				for ( $n = 2, $base = $value; isset( $taken[ $value ] ); $n++ ) {
					$value = $base . '_' . $n;
				}
			}
			$taken[ $value ]        = true;
			$field['matrix_rows'][] = array(
				'value' => $value,
				'label' => $label,
			);
		}

		return $field;
	}

	/**
	 * The rows are texts too.
	 *
	 * @param array $field Field.
	 */
	public function texts( array $field ): array {
		$texts = parent::texts( $field );
		foreach ( $field['matrix_rows'] as $row ) {
			$texts[ 'matrix_rows.' . $row['value'] ] = $row['label'];
		}

		return $texts;
	}

	/** Row => label. */
	public static function rows( array $field ): array {
		$rows = array();
		foreach ( isset( $field['matrix_rows'] ) ? $field['matrix_rows'] : array() as $row ) {
			$rows[ $row['value'] ] = '' === $row['label'] ? $row['value'] : $row['label'];
		}

		return $rows;
	}

	/** Column => label. */
	private function columns( array $field ): array {
		if ( 'rating' !== $field['row_answer'] ) {
			return array_column( $field['options'], 'label', 'value' );
		}
		$numbers = array_map( 'strval', range( 1, max( 3, min( 10, $this->number_setting( $field, 'points', 5 ) ) ) ) );

		return array_combine( $numbers, $numbers );
	}

	/**
	 * Settings that leave nothing to answer.
	 *
	 * @param array $field Clean field.
	 */
	public function problems( array $field ): array {
		$out = parent::problems( $field );
		if ( ! $field['matrix_rows'] ) {
			/* translators: %s: field label. */
			$out['matrix_rows'] = sprintf( __( 'The table "%s" has no rows.', 'liberonda-forms' ), Fields::called( $field ) );
		} elseif ( ! $this->columns( $field ) ) {
			/* translators: %s: field label. */
			$out['options'] = sprintf( __( 'The table "%s" has no columns.', 'liberonda-forms' ), Fields::called( $field ) );
		}

		return $out;
	}

	/**
	 * Row => column, or a list of columns. Rows without an answer are left out.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$value = array();
		foreach ( array_keys( self::rows( $field ) ) as $row ) {
			$row    = (string) $row;
			$picked = is_array( $raw ) && isset( $raw[ $row ] ) ? $raw[ $row ] : '';
			$picked = array_values( array_unique( array_filter( array_map( array( self::class, 'clean' ), array_slice( array_values( (array) $picked ), 0, 100 ) ), 'strlen' ) ) );
			if ( $picked ) {
				$value[ $row ] = 'many' === $field['row_answer'] ? $picked : $picked[0];
			}
		}

		return $value;
	}

	/**
	 * A required table wants every row.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	public function validate( $value, array $field, array $ctx ): array {
		$value   = is_array( $value ) ? $value : array();
		$rows    = self::rows( $field );
		$columns = array_map( 'strval', array_keys( $this->columns( $field ) ) );
		if ( 'rating' !== $field['row_answer'] && isset( $ctx['options'] ) && is_array( $ctx['options'] ) ) {
			$columns = array_intersect( $columns, array_map( 'strval', $ctx['options'] ) );
		}
		$out = array();
		foreach ( $value as $row => $picked ) {
			if ( ! isset( $rows[ $row ] ) || array_diff( array_map( 'strval', (array) $picked ), $columns ) ) {
				$out['invalid'] = $this->error( $field, 'invalid', __( 'Choose one of the options in the list.', 'liberonda-forms' ) );
			}
		}
		if ( ! $out && ! empty( $ctx['required'] ) ) {
			foreach ( $rows as $row => $label ) {
				if ( ! isset( $value[ $row ] ) ) {
					$out['required']           = $this->error( $field, 'required', __( 'Answer every row.', 'liberonda-forms' ) );
					$out[ $row . ':required' ] = $out['required'];
				}
			}
		}

		return $out;
	}

	/** Errors with a text of the owner's. */
	public function error_codes(): array {
		return self::named( array( 'invalid' ) );
	}

	/**
	 * The rows the script asks for.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		return array(
			'data' => array(
				'rows' => array_map( 'strval', array_keys( self::rows( $field ) ) ),
				'many' => 'many' === $field['row_answer'],
			),
		);
	}

	/**
	 * The table.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$value   = is_array( $value ) ? $value : array();
		$columns = $this->columns( $field );
		$many    = 'many' === $field['row_answer'];
		$html    = '<table class="lbf-matrix lbf-box' . ( $field['striped'] ? ' lbf-matrix-striped' : '' ) . ( 'rating' === $field['row_answer'] ? ' lbf-matrix-points' : '' ) . '" role="presentation"><thead><tr><td></td>';
		foreach ( $columns as $label ) {
			$html .= '<th scope="col" aria-hidden="true">' . esc_html( $label ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		$first = true;
		foreach ( self::rows( $field ) as $row => $name ) {
			$row     = (string) $row;
			$id      = $ctx['id'] . '-row-' . $row;
			$chosen  = array_map( 'strval', isset( $value[ $row ] ) ? (array) $value[ $row ] : array() );
			$invalid = ! empty( $ctx['invalid'] ) && ( empty( $ctx['invalid_parts'] ) || in_array( $row, array_map( 'strval', $ctx['invalid_parts'] ), true ) );
			$html   .= '<tr role="group" aria-labelledby="' . esc_attr( $id ) . '"><th scope="row" id="' . esc_attr( $id ) . '">' . esc_html( $name ) . '</th>';
			$i       = 0;
			foreach ( $columns as $column => $label ) {
				$own             = $ctx;
				$own['name']     = $ctx['name'] . '[' . $row . ']' . ( $many ? '[]' : '' );
				$own['id']       = $first ? $ctx['id'] : $id . '-' . $i;
				$own['required'] = ! $many && ! empty( $ctx['required'] );
				$own['invalid']  = $invalid;
				// "invalid_parts" speaks of rows: attrs() must not look for this one in it.
				$own['invalid_parts'] = array();
				$html                .= '<td><label><input type="' . ( $many ? 'checkbox' : 'radio' ) . '" ' . trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $own ) )
					. ' value="' . self::val( $column ) . '"' . ( in_array( (string) $column, $chosen, true ) ? ' checked' : '' ) . '><span>' . esc_html( $label ) . '</span></label></td>';
				$first                = false;
				++$i;
			}
			$html .= '</tr>';
		}

		return $html . '</tbody></table>';
	}

	/**
	 * One line for each row.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		$columns = $this->columns( $field );
		$rows    = self::rows( $field );
		$lines   = array();
		foreach ( is_array( $value ) ? $value : array() as $row => $picked ) {
			$labels = array();
			foreach ( (array) $picked as $item ) {
				$labels[] = isset( $columns[ $item ] ) ? $columns[ $item ] : (string) $item;
			}
			$name    = isset( $rows[ $row ] ) ? $rows[ $row ] : (string) $row;
			$lines[] = $name . ( preg_match( '/[?!:]$/', $name ) ? ' ' : ': ' ) . implode( ', ', $labels ) . ( 'rating' === $field['row_answer'] ? '/' . count( $columns ) : '' );
		}

		return implode( "\n", $lines );
	}

	/**
	 * Its script.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		return array( 'matrix' );
	}
}
