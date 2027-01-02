<?php
/**
 * Fields the visitor fills in as often as needed.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Fields;
use Liberonda\Forms\Repeater\Check;
use Liberonda\Forms\Repeater\Rows;
use Liberonda\Forms\Repeater\View;

defined( 'ABSPATH' ) || exit;

/**
 * A group such as the participants of a course or the lines of an order. Its fields are in
 * "fields"; its answer is a list of rows, field => answer.
 */
class Repeater extends Field {

	/** Type key. */
	public function type(): string {
		return 'repeater';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Repeating group', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'structure';
	}

	/** Icon name. */
	public function icon(): string {
		return 'repeat';
	}

	/** Several controls. */
	public function is_group(): bool {
		return true;
	}

	/** One address cannot fill in rows. */
	public function prefillable(): bool {
		return false;
	}

	/** Extra settings. */
	public function settings(): array {
		$own = array( 'rows_from' => '' );

		return array(
			array( 'key' => 'row_title', 'type' => 'text', 'label' => __( 'Title of each one', 'liberonda-forms' ), 'help' => __( '{n} becomes its number: "Person {n}" shows as Person 1, Person 2.', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'content' ),
			array( 'key' => 'add_text', 'type' => 'text', 'label' => __( 'Text of the add button', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'content', 'show_if' => $own ),
			array( 'key' => 'start_rows', 'type' => 'number', 'label' => __( 'How many at the start', 'liberonda-forms' ), 'default' => 1, 'min' => 0, 'max' => 20, 'group' => 'limits', 'show_if' => $own ),
			array( 'key' => 'min_rows', 'type' => 'number', 'label' => __( 'At least', 'liberonda-forms' ), 'default' => 0, 'min' => 0, 'max' => Rows::MOST, 'group' => 'limits', 'show_if' => $own ),
			array( 'key' => 'max_rows', 'type' => 'number', 'label' => __( 'At most', 'liberonda-forms' ), 'default' => 10, 'min' => 1, 'max' => Rows::MOST, 'group' => 'limits' ),
			array(
				'key'     => 'rows_from',
				'type'    => 'field',
				'types'   => array( 'number', 'quantity', 'slider', 'scale', 'select', 'radio' ),
				'label'   => __( 'Take the number from another field', 'liberonda-forms' ),
				'help'    => __( 'For example "How many people?". There are then as many as that answer says, and no buttons to add or remove.', 'liberonda-forms' ),
				'default' => '',
				'group'   => 'advanced',
			),
			array(
				'key'     => 'layout',
				'type'    => 'select',
				'label'   => __( 'Arrangement', 'liberonda-forms' ),
				'choices' => array(
					'cards'   => __( 'Cards', 'liberonda-forms' ),
					'table'   => __( 'Table, one line each', 'liberonda-forms' ),
					'compact' => __( 'Compact, without boxes', 'liberonda-forms' ),
				),
				'default' => 'cards',
				'group'   => 'look',
			),
		);
	}

	/** Type settings and their defaults. "fields" is cleaned by Schema. */
	public function defaults(): array {
		return parent::defaults() + array( 'fields' => array() );
	}

	/** Number settings. */
	protected function numbers(): array {
		return array(
			'start_rows' => 'whole',
			'min_rows'   => 'whole',
			'max_rows'   => 'whole',
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$inside = isset( $field['fields'] ) && is_array( $field['fields'] ) ? $field['fields'] : array();
		$from   = isset( $field['rows_from'] ) ? $field['rows_from'] : '';
		$field  = parent::sanitize_config( $field );

		$field['rows_from'] = is_string( $from ) && preg_match( '/^[a-z][a-z0-9_]{0,39}$/D', $from ) ? $from : '';
		$field['fields']    = $inside;
		foreach ( array( 'start_rows', 'min_rows', 'max_rows' ) as $limit ) {
			if ( is_int( $field[ $limit ] ) ) {
				$field[ $limit ] = max( 'max_rows' === $limit ? 1 : 0, min( Rows::MOST, $field[ $limit ] ) );
			}
		}
		// A list of rows is no text anybody could write.
		$field['default'] = '';

		return $field;
	}

	/**
	 * Limits that cannot be met.
	 *
	 * @param array $field Clean field.
	 */
	public function problems( array $field ): array {
		$out   = parent::problems( $field );
		$least = $this->number_setting( $field, 'min_rows', 0 );
		$most  = $this->number_setting( $field, 'max_rows', 0 );
		if ( empty( $field['rows_from'] ) && $most > 0 && $least > $most ) {
			$out += array( 'max_rows' => $this->crossed( $field, 'min_rows', 'max_rows' ) );
		}

		return $out;
	}

	/** Errors with a text of the owner's. */
	public function error_codes(): array {
		return array(
			'min_rows' => __( 'Message when there are too few', 'liberonda-forms' ),
			'max_rows' => __( 'Message when there are too many', 'liberonda-forms' ),
		);
	}

	/**
	 * Its own texts and those of its fields, as "fields.{key}.{suffix}".
	 *
	 * @param array $field Field.
	 */
	public function texts( array $field ): array {
		$texts = parent::texts( $field );
		foreach ( Rows::fields( $field ) as $inner ) {
			$type = Fields::get( $inner['type'] );
			foreach ( $type ? $type->texts( $inner ) : \Liberonda\Forms\Schema::common_texts( $inner ) as $suffix => $text ) {
				$texts[ 'fields.' . $inner['key'] . '.' . $suffix ] = $text;
			}
		}

		return $texts;
	}

	/**
	 * The filled rows, in order.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$lang = isset( $field['lang'] ) ? $field['lang'] : get_locale();

		return Rows::filled( Rows::read( $raw, $field, $lang, 'en_US' === $lang )['rows'] );
	}

	/**
	 * Whether no row was filled in.
	 *
	 * @param mixed $value Value.
	 */
	public function is_empty( $value ): bool {
		return 0 === Rows::count( $value );
	}

	/**
	 * Whether a row holds something the visitor did.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 */
	public function answered( $value, array $field ): bool {
		foreach ( Rows::filled( $value ) as $row ) {
			foreach ( Rows::fields( $field ) as $inner ) {
				$type = Fields::get( $inner['type'] );
				if ( $type && isset( $row[ $inner['key'] ] ) && ! $type->is_empty( $row[ $inner['key'] ] ) && $type->answered( $row[ $inner['key'] ], $inner ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The number of rows, and for a stored entry also what is in them. Of a message that arrives,
	 * Answers checks every answer by itself and says so with "rows".
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	public function validate( $value, array $field, array $ctx ): array {
		$from  = isset( $field['rows_from'] ) ? $field['rows_from'] : '';
		$asked = '' !== $from && isset( $ctx['values'][ $from ] ) ? $ctx['values'][ $from ] : null;
		$count = Rows::count( $value );
		$edit  = empty( $ctx['rows'] ) && array_key_exists( 'stored', $field );

		list( $least, $most ) = Rows::bounds( $field, $asked, ! empty( $ctx['required'] ) );
		// Staff who correct a message may leave fewer, and never lose what was accepted.
		if ( $edit ) {
			$least = 0;
			$most  = Rows::MOST;
		}
		if ( $count < $least ) {
			return $count || $least > 1
				? array( 'min_rows' => $this->few( $field, $least ) )
				: array( 'required' => $this->error( $field, 'required', __( 'Fill in at least one.', 'liberonda-forms' ) ) );
		}
		if ( $count > $most ) {
			return array( 'max_rows' => $this->many( $field, $most ) );
		}

		return $edit ? Check::stored( (array) $value, $field, $ctx ) : array();
	}

	/** Too few, in words. */
	private function few( array $field, $least ): string {
		return str_replace( '{n}', (string) $least, $this->error( $field, 'min_rows', __( 'Fill in at least {n}.', 'liberonda-forms' ) ) );
	}

	/** Too many, in words. */
	private function many( array $field, $most ): string {
		return str_replace( '{n}', (string) $most, $this->error( $field, 'max_rows', __( 'There can be at most {n}.', 'liberonda-forms' ) ) );
	}

	/**
	 * Limits and words for the script.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		list( $least, $most ) = Rows::bounds( array( 'rows_from' => '' ) + $field );

		return array(
			'data'     => array(
				'least' => $least,
				'most'  => $most,
				'begin' => Rows::start( $field ),
				'from'  => $field['rows_from'],
				'title' => View::title_pattern( $field ),
			),
			'messages' => array(
				'min_rows' => $this->error( $field, 'min_rows', __( 'Fill in at least {n}.', 'liberonda-forms' ) ),
				'max_rows' => $this->error( $field, 'max_rows', __( 'There can be at most {n}.', 'liberonda-forms' ) ),
			),
			'words'    => array(
				/* translators: %s: name of a row, such as Person 2. */
				'rowAdded'   => __( '%s added', 'liberonda-forms' ),
				/* translators: %s: name of a row, such as Person 2. */
				'rowRemoved' => __( '%s removed', 'liberonda-forms' ),
				/* translators: 1: name of a row, 2: its new place, 3: how many rows there are. */
				'rowMoved'   => __( '%1$s is now number %2$s of %3$s', 'liberonda-forms' ),
				/* translators: %s: number of rows. */
				'rowsNow'    => __( 'There are now %s.', 'liberonda-forms' ),
				'rowUndo'    => __( 'Undo', 'liberonda-forms' ),
				/* translators: %s: name of a row, such as Person 2. */
				'rowBack'    => __( '%s is back', 'liberonda-forms' ),
				/* translators: %s: name of a row, such as Person 2. */
				'rowRemove'  => __( 'Remove %s', 'liberonda-forms' ),
				/* translators: %s: name of a row, such as Person 2. */
				'rowCopy'    => __( 'Duplicate %s', 'liberonda-forms' ),
				/* translators: %s: name of a row, such as Person 2. */
				'rowUp'      => __( 'Move %s up', 'liberonda-forms' ),
				/* translators: %s: name of a row, such as Person 2. */
				'rowDown'    => __( 'Move %s down', 'liberonda-forms' ),
			),
		);
	}

	/**
	 * The fields of each row are drawn by the renderer, which knows the form around them. Alone, a
	 * group shows nothing.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context; "rows" is the HTML made by Renderer.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return isset( $ctx['rows'] ) ? (string) $ctx['rows'] : '';
	}

	/**
	 * One line for each row.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return View::text( Rows::filled( $value ), $field, $lang );
	}

	/**
	 * Its script and those of its fields.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		$names = array( 'repeater' );
		foreach ( Rows::fields( $field ) as $inner ) {
			$type  = Fields::get( $inner['type'] );
			$names = array_merge( $names, $type ? $type->scripts( $inner ) : array() );
		}

		return array_values( array_unique( $names ) );
	}
}
