<?php
/**
 * The rows of a repeating group as people read them.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Repeater;

use Liberonda\Forms\Fields;
use Liberonda\Forms\Merge_Tags;

defined( 'ABSPATH' ) || exit;

/**
 * Text, tables and placeholders. What is sensitive in a row is told only to who may read it.
 *
 * @internal
 */
class View {

	/** Most columns that still fit in an e-mail or on a page as a table. */
	const COLUMNS = 5;

	/** The title of every row, with {n} for its number. */
	public static function title_pattern( array $field ): string {
		return isset( $field['row_title'] ) && '' !== $field['row_title'] ? (string) $field['row_title'] : __( 'Row {n}', 'liberonda-forms' );
	}

	/**
	 * The title of one row.
	 *
	 * @param array $field Group.
	 * @param int   $n     From 1.
	 */
	public static function title( array $field, $n ): string {
		return str_replace( '{n}', (string) $n, self::title_pattern( $field ) );
	}

	/** Whether an answer, or one inside it, is sensitive. */
	public static function is_sensitive( array $field ): bool {
		return ! empty( $field['sensitive'] ) || (bool) array_filter( array_column( Rows::fields( $field ), 'sensitive' ) );
	}

	/**
	 * The fields of a group that hold answers.
	 *
	 * @param array $field Group.
	 * @return array[]
	 */
	public static function inputs( array $field ): array {
		return array_values(
			array_filter(
				Rows::fields( $field ),
				static function ( $inner ) {
					return ! in_array( $inner['type'], Merge_Tags::NO_INPUT, true );
				}
			)
		);
	}

	/** The name of an inner field. */
	public static function label( array $inner ): string {
		$type = Fields::get( $inner['type'] );
		return Merge_Tags::label( isset( $inner['label'] ) && '' !== $inner['label'] ? $inner['label'] : ( $type ? $type->name() : $inner['key'] ) );
	}

	/** One answer of a row as text; '' when there is none. */
	private static function cell( array $inner, array $row, $lang, $mask ): string {
		$value = isset( $row[ $inner['key'] ] ) ? $row[ $inner['key'] ] : '';
		if ( '' === $value || array() === $value || null === $value ) {
			return '';
		}
		$text = Merge_Tags::format( $value, $inner, $lang );
		return $mask && '' !== $text && ! empty( $inner['sensitive'] ) ? Merge_Tags::HIDDEN : $text;
	}

	/**
	 * The rows as a table.
	 *
	 * @param mixed  $rows  Value.
	 * @param array  $field Group, in the wanted language.
	 * @param string $lang  Locale.
	 * @param bool   $mask  Whether sensitive answers show as dots.
	 * @return array { columns: { key, label, type, sensitive }[], rows: { title, cells: text[] }[] }.
	 */
	public static function table( $rows, array $field, $lang, $mask = false ): array {
		$inputs  = self::inputs( $field );
		$columns = array();
		foreach ( $inputs as $inner ) {
			$columns[] = array(
				'key'       => $inner['key'],
				'label'     => self::label( $inner ),
				'type'      => $inner['type'],
				'sensitive' => ! empty( $inner['sensitive'] ),
			);
		}
		$lines = array();
		foreach ( Rows::filled( $rows ) as $n => $row ) {
			$cells = array();
			foreach ( $inputs as $inner ) {
				$cells[] = self::cell( $inner, $row, $lang, $mask );
			}
			$lines[] = array(
				'title' => self::title( $field, $n + 1 ),
				'cells' => $cells,
			);
		}
		return array(
			'columns' => $columns,
			'rows'    => $lines,
		);
	}

	/** One row in one line: "Name: Mario Rossi; Age: 12". */
	private static function line( array $table, array $cells ): string {
		$said = array();
		foreach ( $cells as $i => $text ) {
			$text = trim( (string) preg_replace( '/\s*\R\s*/u', ', ', $text ) );
			if ( '' !== $text ) {
				$said[] = 1 === count( $table['columns'] ) ? $text : $table['columns'][ $i ]['label'] . ': ' . $text;
			}
		}
		return implode( '; ', $said );
	}

	/** The rows as plain text, one line each. */
	public static function text( $rows, array $field, $lang, $mask = false ): string {
		$table = self::table( $rows, $field, $lang, $mask );
		$lines = array();
		foreach ( $table['rows'] as $row ) {
			$lines[] = $row['title'] . ': ' . self::line( $table, $row['cells'] );
		}
		return implode( "\n", $lines );
	}

	/**
	 * A table as safe HTML, for e-mails, pages and PDF. With many columns each row is a small list.
	 *
	 * @param array $table As table() gives it.
	 * @param array $look  line: colour of the rules; soft: colour of the heads, when the place has its own.
	 */
	public static function html( array $table, array $look = array() ): string {
		if ( ! $table['rows'] ) {
			return '';
		}
		$line = isset( $look['line'] ) ? $look['line'] : '#d5d9d8';
		$soft = isset( $look['soft'] ) ? 'color:' . $look['soft'] . ';' : '';
		if ( count( $table['columns'] ) > self::COLUMNS ) {
			$out = '';
			foreach ( $table['rows'] as $row ) {
				$out .= '<div style="margin:0 0 10px"><strong>' . Merge_Tags::safe( $row['title'] ) . '</strong>';
				foreach ( $row['cells'] as $i => $text ) {
					$out .= '' === $text ? '' : '<br><span class="lbf-soft" style="' . esc_attr( $soft ) . '">' . Merge_Tags::safe( $table['columns'][ $i ]['label'] ) . ':</span> ' . nl2br( Merge_Tags::safe( $text ) );
				}
				$out .= '</div>';
			}
			return $out;
		}
		$cell = 'padding:6px 10px 6px 0;text-align:start;vertical-align:top;border-bottom:1px solid ' . $line . ';';
		$head = '<th class="lbf-line" scope="col" aria-label="' . esc_attr__( 'Row', 'liberonda-forms' ) . '" style="' . esc_attr( $cell ) . '">&nbsp;</th>';
		foreach ( $table['columns'] as $column ) {
			$head .= '<th class="lbf-soft lbf-line" scope="col" style="' . esc_attr( $cell . $soft . 'font-weight:600;' ) . '">' . Merge_Tags::safe( $column['label'] ) . '</th>';
		}
		$body = '';
		foreach ( $table['rows'] as $row ) {
			$body .= '<tr><th class="lbf-soft lbf-line" scope="row" style="' . esc_attr( $cell . $soft . 'font-weight:400;' ) . '">' . Merge_Tags::safe( $row['title'] ) . '</th>';
			foreach ( $row['cells'] as $text ) {
				$body .= '<td class="lbf-line" style="' . esc_attr( $cell ) . '">' . nl2br( Merge_Tags::safe( $text ) ) . '</td>';
			}
			$body .= '</tr>';
		}
		return '<table class="lbf-rows-table" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:inherit"><thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table>';
	}

	/**
	 * What a placeholder with a part says: {field:people.count} the number, {field:people.2} the
	 * second row, {field:people.2.name} one answer of it, {field:people.name} that answer of all.
	 *
	 * @param mixed  $rows  Value.
	 * @param array  $field Group.
	 * @param string $part  What follows the key.
	 * @param string $lang  Locale.
	 */
	public static function part( $rows, array $field, $part, $lang ): string {
		$bits   = explode( '.', $part );
		$inputs = array_column( self::inputs( $field ), null, 'key' );
		$rows   = Rows::filled( $rows );
		if ( isset( $inputs[ $bits[0] ] ) ) {
			$all = array();
			foreach ( $rows as $row ) {
				$all[] = self::cell( $inputs[ $bits[0] ], $row, $lang, true );
			}
			return implode( ', ', array_filter( $all, 'strlen' ) );
		}
		if ( 'count' === $bits[0] ) {
			return (string) count( $rows );
		}
		$n = ctype_digit( $bits[0] ) ? (int) $bits[0] - 1 : -1;
		if ( ! isset( $rows[ $n ] ) ) {
			return '';
		}
		if ( ! isset( $bits[1] ) ) {
			$table = self::table( array( $rows[ $n ] ), $field, $lang, true );
			return self::line( $table, $table['rows'][0]['cells'] );
		}
		if ( ! isset( $inputs[ $bits[1] ] ) ) {
			return '';
		}
		$inner = $inputs[ $bits[1] ];
		if ( isset( $bits[2] ) ) {
			$value = isset( $rows[ $n ][ $bits[1] ][ $bits[2] ] ) && is_array( $rows[ $n ][ $bits[1] ] ) ? $rows[ $n ][ $bits[1] ][ $bits[2] ] : '';
			return ! is_scalar( $value ) ? '' : ( ! empty( $inner['sensitive'] ) && '' !== (string) $value ? Merge_Tags::HIDDEN : (string) $value );
		}
		return self::cell( $inner, $rows[ $n ], $lang, true );
	}

	/** The rows without what only some may read. */
	public static function masked( $rows, array $field ): array {
		$hidden = array();
		foreach ( Rows::fields( $field ) as $inner ) {
			if ( ! empty( $inner['sensitive'] ) ) {
				$hidden[ $inner['key'] ] = true;
			}
		}
		return array_map(
			static function ( $row ) use ( $hidden ) {
				return array_diff_key( $row, $hidden );
			},
			Rows::filled( $rows )
		);
	}
}
