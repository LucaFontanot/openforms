<?php
/**
 * The rows of a repeating group on the page.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Repeater\Rows;
use Liberonda\Forms\Repeater\View;

defined( 'ABSPATH' ) || exit;

/**
 * Part of Renderer. Each row holds fields drawn as any other, with names such as
 * "liberonda_forms[people][3][name]". A <template> has one more, from which the script makes new ones. Without
 * the script some spare rows follow, and what stays empty is not sent on.
 */
trait Renderer_Rows {

	/** What stands for the number of a row in the template. */
	private static $row_mark = '__liberonda_forms_row__';

	/** Spare rows for a browser without JavaScript. */
	private static $spare_rows = 5;

	/**
	 * Every row of a group, and the template.
	 *
	 * @param array $form  Form.
	 * @param array $field Group.
	 * @param mixed $value Rows that were sent, by the number each had; anything else for a new page.
	 * @param array $ctx   Context of the group.
	 * @return string Safe HTML.
	 */
	private static function rows( array $form, array $field, $value, array $ctx ): string {
		list( $least, $most ) = Rows::bounds( $field, null, $ctx['required'] );

		$sent  = is_array( $value ) && $form['result'];
		$ids   = $sent ? array_keys( $value ) : range( 0, max( 0, Rows::start( $field ) - 1 ) );
		$ids   = $sent || Rows::start( $field ) ? $ids : array();
		$html  = '';
		$shown = 0;
		foreach ( $ids as $id ) {
			$html .= self::row( $form, $field, (string) $id, ++$shown, $sent && is_array( $value[ $id ] ) ? $value[ $id ] : null, $shown <= $least );
		}
		// As many more as a page without the script may need.
		$next  = $ids ? max( array_map( 'intval', $ids ) ) + 1 : 0;
		$spare = '';
		for ( $n = $shown; $n < min( $most, max( $least, self::$spare_rows, $shown + 1 ) ); $n++ ) {
			$spare .= self::row( $form, $field, (string) $next++, $n + 1, null, false, true );
		}
		if ( '' !== $spare ) {
			$html .= '<noscript><p class="lbf-help">' . esc_html__( 'Fill in only as many as you need and leave the others empty.', 'liberonda-forms' ) . '</p>' . $spare . '</noscript>';
		}
		$text = '' !== $field['add_text'] ? $field['add_text'] : __( 'Add another', 'liberonda-forms' );
		$add  = '' !== $field['rows_from'] ? '' : '<p class="lbf-row-actions"><button type="button" class="lbf-row-add" data-lbf-row-add hidden>' . self::text( $text ) . '</button></p>';

		return '<div class="' . esc_attr( 'lbf-rows lbf-rows-' . $field['layout'] ) . '" id="' . esc_attr( $ctx['id'] ) . '" tabindex="-1" data-lbf-rows' . ( '' === $ctx['describedby'] ? '' : ' role="group" aria-label="' . esc_attr( wp_strip_all_tags( $field['label'] ) ) . '" aria-describedby="' . esc_attr( $ctx['describedby'] ) . '"' ) . '>' . $html . '</div>'
			. $add
			. '<template data-lbf-row-template>' . self::row( array( 'result' => null ) + $form, $field, self::$row_mark, 0, null, false ) . '</template>';
	}

	/**
	 * One row.
	 *
	 * @param array  $form   Form.
	 * @param array  $field  Group.
	 * @param string $id     Number in the names.
	 * @param int    $n      Place, from 1; 0 in the template.
	 * @param array  $value  Answers that were sent, or null.
	 * @param bool   $needed Whether the browser insists on its required fields.
	 * @param bool   $spare  Whether it is there only for pages without the script.
	 */
	private static function row( array $form, array $field, $id, $n, $value, $needed, $spare = false ): string {
		$dom    = $form['dom'] . '-' . $field['key'] . '-' . $id;
		$result = null;
		if ( null !== $value ) {
			$errors = array();
			$start  = $field['key'] . '.' . $id . '.';
			foreach ( isset( $form['result']['errors'] ) ? $form['result']['errors'] : array() as $name => $error ) {
				if ( 0 === strpos( (string) $name, $start ) ) {
					$errors[ substr( $name, strlen( $start ) ) ] = $error;
				}
			}
			$result = array(
				'values' => $value,
				'errors' => $errors,
			) + $form['result'];
		}
		$inside = array_column( Rows::fields( $field ), null, 'key' );
		$row    = array(
			'result' => $result,
			'row'    => array(
				'key'    => $field['key'],
				'id'     => $id,
				'fields' => $inside,
				'needed' => $needed,
			),
		) + $form;
		$html   = '';
		foreach ( $inside as $inner ) {
			// An address may follow the country of its own row.
			if ( ! empty( $inner['country_field'] ) && isset( $inside[ $inner['country_field'] ] ) ) {
				$inner['country_field'] = $field['key'] . '][' . $id . '][' . $inner['country_field'];
			}
			$html .= self::field( $row, $inner );
		}
		return '<div class="lbf-row" role="group" aria-labelledby="' . esc_attr( $dom ) . '-title" data-lbf-row="' . esc_attr( $id ) . '">'
			. '<input type="hidden" name="' . esc_attr( 'liberonda_forms[' . $field['key'] . '][' . $id . '][' . Rows::SENT . ']' ) . '" value="' . ( $spare ? '0' : '1' ) . '" form="' . esc_attr( $form['dom'] ) . '">'
			. '<div class="lbf-row-head"><span class="lbf-row-title" id="' . esc_attr( $dom ) . '-title">' . self::text( $n ? View::title( $field, $n ) : View::title_pattern( $field ) ) . '</span></div>'
			. '<div class="lbf-fields lbf-row-fields">' . $html . '</div></div>';
	}

	/**
	 * The field an error is about, and the start of the id of its control.
	 *
	 * @param array  $form Form.
	 * @param string $name Key of a field, or "people.3.email".
	 * @return array|null { field with the label people read, end of the id }.
	 */
	private static function wrong_field( array $form, $name ) {
		if ( isset( $form['fields'][ $name ] ) ) {
			return array( $form['fields'][ $name ], $name );
		}
		$parts = explode( '.', (string) $name );
		$group = isset( $form['fields'][ $parts[0] ] ) ? $form['fields'][ $parts[0] ] : array();
		$inner = array_column( Rows::fields( $group ), null, 'key' );
		if ( ! isset( $parts[2], $inner[ $parts[2] ] ) ) {
			return null;
		}
		$sent  = isset( $form['result']['values'][ $parts[0] ] ) ? array_map( 'strval', array_keys( (array) $form['result']['values'][ $parts[0] ] ) ) : array();
		$place = array_search( $parts[1], $sent, true );
		$field = $inner[ $parts[2] ];

		$field['label'] = View::title( $group, ( false === $place ? (int) $parts[1] : $place ) + 1 ) . ', ' . View::label( $field );
		return array( $field, implode( '-', $parts ) );
	}
}
