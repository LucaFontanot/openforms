<?php
/**
 * A person's name.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * One box for the full name, or first and last name with what the owner adds to them.
 */
class Name extends Input {

	use Composed;

	/** Boxes a name can have besides first and last. */
	const MORE = array( 'prefix', 'middle', 'suffix' );

	/** Type key. */
	public function type(): string {
		return 'name';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Name', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'text';
	}

	/** Icon name. */
	public function icon(): string {
		return 'name';
	}

	/** Several controls. */
	public function is_group(): bool {
		return true;
	}

	/** Parts of the value. The full name in one box is kept as "first". */
	public function parts(): array {
		return array(
			'prefix' => __( 'Title', 'liberonda-forms' ),
			'first'  => __( 'First name', 'liberonda-forms' ),
			'middle' => __( 'Middle name', 'liberonda-forms' ),
			'last'   => __( 'Last name', 'liberonda-forms' ),
			'suffix' => __( 'Suffix', 'liberonda-forms' ),
		);
	}

	/** Extra settings. */
	public function settings(): array {
		$more = array( 'name_format' => 'extended' );
		$two  = array( 'name_format' => array( 'first_last', 'extended' ) );

		return array_merge(
			array(
				array(
					'key'     => 'name_format',
					'type'    => 'select',
					'label'   => __( 'How to ask for the name', 'liberonda-forms' ),
					'choices' => array(
						'first_last' => __( 'First name and last name', 'liberonda-forms' ),
						'full'       => __( 'One box for the full name', 'liberonda-forms' ),
						'extended'   => __( 'With title, middle name or suffix', 'liberonda-forms' ),
					),
					'default' => 'first_last',
					'group'   => 'content',
				),
				array( 'key' => 'show_prefix', 'type' => 'toggle', 'label' => __( 'Ask for a title', 'liberonda-forms' ), 'default' => false, 'group' => 'content', 'show_if' => $more ),
				array( 'key' => 'titles', 'type' => 'text', 'label' => __( 'Titles to choose from', 'liberonda-forms' ), 'help' => __( 'Separated by commas, for example Ms, Mr, Dr. Leave empty to let people write their own.', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'content', 'show_if' => $more + array( 'show_prefix' => true ) ),
				array( 'key' => 'show_middle', 'type' => 'toggle', 'label' => __( 'Ask for a middle name', 'liberonda-forms' ), 'default' => false, 'group' => 'content', 'show_if' => $more ),
				array( 'key' => 'show_suffix', 'type' => 'toggle', 'label' => __( 'Ask for a suffix, such as Jr. or PhD', 'liberonda-forms' ), 'default' => false, 'group' => 'content', 'show_if' => $more ),
				array(
					'key'     => 'name_required',
					'type'    => 'select',
					'label'   => __( 'When the field is required, ask for', 'liberonda-forms' ),
					'help'    => __( 'Many people have one name only.', 'liberonda-forms' ),
					'choices' => array(
						'any'   => __( 'At least one of the two names', 'liberonda-forms' ),
						'both'  => __( 'First and last name', 'liberonda-forms' ),
						'first' => __( 'The first name', 'liberonda-forms' ),
						'last'  => __( 'The last name', 'liberonda-forms' ),
					),
					'default' => 'any',
					'group'   => 'content',
					'show_if' => $two,
				),
				array(
					'key'     => 'name_order',
					'type'    => 'select',
					'label'   => __( 'Order', 'liberonda-forms' ),
					'choices' => array(
						'first_last' => __( 'First name, then last name', 'liberonda-forms' ),
						'last_first' => __( 'Last name, then first name', 'liberonda-forms' ),
					),
					'default' => 'first_last',
					'group'   => 'look',
					'show_if' => $two,
				),
			),
			$this->box_settings(),
			array(
				array( 'key' => 'from_user', 'type' => 'toggle', 'label' => __( 'Start with the name of who is logged in', 'liberonda-forms' ), 'default' => false, 'group' => 'advanced' ),
			)
		);
	}

	/** A new name shows its two boxes as two labelled fields, without a title above them. */
	public function defaults(): array {
		return parent::defaults() + array( 'label_position' => 'hidden' );
	}

	/**
	 * Settings under the names they had first.
	 *
	 * @param array $field Field as given.
	 * @param bool  $old   Saved by the first version.
	 */
	public function inherited( array $field, bool $old ): array {
		$asked = ! empty( $field['show_prefix'] ) || ! empty( $field['show_middle'] ) || ! empty( $field['show_suffix'] );

		return ( $old ? array( 'label_position' => '' ) : array() ) + array(
			'name_format'   => $asked ? 'extended' : 'first_last',
			'name_required' => empty( $field['require_both'] ) ? 'any' : 'both',
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field           = parent::sanitize_config( $field );
		$field['titles'] = implode( ', ', self::titles( $field ) );

		return $field;
	}

	/**
	 * The titles offered, none when they are written freely.
	 *
	 * @param array $field Field.
	 * @return string[]
	 */
	private static function titles( array $field ): array {
		$titles = isset( $field['titles'] ) && is_string( $field['titles'] ) ? explode( ',', $field['titles'] ) : array();

		return array_slice( array_values( array_unique( array_filter( array_map( 'trim', $titles ), 'strlen' ) ) ), 0, 50 );
	}

	/**
	 * The boxes that are shown, in order.
	 *
	 * @param array $field Field.
	 * @return array Part => our name.
	 */
	private function shown( array $field ): array {
		$names  = $this->parts();
		$format = isset( $field['name_format'] ) ? $field['name_format'] : 'first_last';
		if ( 'full' === $format ) {
			return array( 'first' => __( 'Full name', 'liberonda-forms' ) );
		}
		foreach ( self::MORE as $part ) {
			if ( 'extended' !== $format || empty( $field[ 'show_' . $part ] ) ) {
				unset( $names[ $part ] );
			}
		}
		if ( isset( $field['name_order'] ) && 'last_first' === $field['name_order'] ) {
			$order = array_flip( array( 'prefix', 'last', 'first', 'middle', 'suffix' ) );
			$names = array_replace( array_intersect_key( $order, $names ), $names );
		}

		return $names;
	}

	/**
	 * The parts, those that are not asked empty. A suffix is there only when it is asked: most
	 * forms know four. While an entry is corrected every part counts: it may be of an older form.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$value = array();
		$shown = $this->shown( $field );
		foreach ( array_keys( $this->parts() ) as $part ) {
			$asked = isset( $shown[ $part ] ) || isset( $field['stored'] );
			$text  = $asked && is_array( $raw ) && isset( $raw[ $part ] ) ? self::clean( $raw[ $part ] ) : '';
			if ( 'suffix' !== $part || isset( $shown['suffix'] ) || '' !== $text ) {
				$value[ $part ] = $text;
			}
		}

		return $value;
	}

	/**
	 * Empty when every part is.
	 *
	 * @param mixed $value Value.
	 */
	public function is_empty( $value ): bool {
		return ! is_array( $value ) || '' === implode( '', array_filter( $value, 'is_string' ) );
	}

	/**
	 * The names that must be written when the field is required; none when one of the two is enough.
	 *
	 * @param array $field Field.
	 * @return string[]
	 */
	private function needed( array $field ): array {
		$rule = isset( $field['name_required'] ) ? $field['name_required'] : 'any';
		if ( isset( $field['name_format'] ) && 'full' === $field['name_format'] ) {
			return array();
		}

		return 'both' === $rule ? array( 'first', 'last' ) : ( 'any' === $rule ? array() : array( $rule ) );
	}

	/**
	 * A required name is at least one of first and last, or those the owner says.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	public function validate( $value, array $field, array $ctx ): array {
		$errors = array();
		$needed = $this->needed( $field );

		if ( ! empty( $ctx['required'] ) && $needed ) {
			$messages = array(
				'first' => __( 'Write your first name.', 'liberonda-forms' ),
				'last'  => __( 'Write your last name.', 'liberonda-forms' ),
			);
			foreach ( $needed as $part ) {
				if ( empty( $value[ $part ] ) ) {
					$errors[ $part . ':required' ] = $this->error( $field, 'required', $messages[ $part ] );
				}
			}
		} elseif ( ! empty( $ctx['required'] ) && empty( $value['first'] ) && empty( $value['last'] ) ) {
			// The first name carries the mark, so it is the one asked for.
			$errors['first:required'] = $this->error( $field, 'required', __( 'Write your name.', 'liberonda-forms' ) );
		}
		foreach ( (array) $value as $part => $text ) {
			if ( self::length( $text ) > 100 ) {
				$errors[ $part . ':maxlength' ] = $this->error( $field, 'maxlength', __( 'Write at most 100 characters.', 'liberonda-forms' ) );
			}
		}
		$titles = self::titles( $field );
		$shown  = $this->shown( $field );
		if ( $titles && isset( $shown['prefix'] ) && ! empty( $value['prefix'] ) && ! in_array( $value['prefix'], $titles, true ) ) {
			$errors['prefix:invalid'] = $this->error( $field, 'invalid', __( 'Choose a title from the list.', 'liberonda-forms' ) );
		}

		return $errors;
	}

	/**
	 * The full name is one box: it is the one to fill in. Else one of the two names may be enough.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		if ( 'full' === ( isset( $field['name_format'] ) ? $field['name_format'] : '' ) ) {
			return array( 'data' => array( 'needs' => array( 'first' ) ) );
		}

		return array( 'data' => $this->needed( $field ) ? array() : array( 'any' => true ) );
	}

	/**
	 * One box for each part that is asked.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$full   = isset( $field['name_format'] ) && 'full' === $field['name_format'];
		$auto   = array(
			'prefix' => 'honorific-prefix',
			'first'  => $full ? 'name' : 'given-name',
			'middle' => 'additional-name',
			'last'   => 'family-name',
			'suffix' => 'honorific-suffix',
		);
		$needed = $this->needed( $field );
		$titles = self::titles( $field );
		$html   = '<span class="' . self::boxes_class( $field ) . '">';

		foreach ( $this->shown( $field ) as $part => $label ) {
			$own             = $ctx;
			$own['required'] = ! empty( $ctx['required'] ) && ( in_array( $part, $needed, true ) || ( $full && 'first' === $part ) );
			$text            = is_array( $value ) && isset( $value[ $part ] ) && is_string( $value[ $part ] ) ? $value[ $part ] : '';
			$box             = array_merge( $field, array( 'part_placeholders' => array( $part => self::box_hint( $field, $part, $label ) ) ) );

			if ( 'prefix' === $part && $titles ) {
				$control = '<select ' . trim( $this->attrs( array_merge( $box, array( 'part_placeholders' => array() ) ), $own, array( 'class' => 'lbf-input', 'autocomplete' => $auto[ $part ] ), $part ) )
					. '><option value="">' . esc_html( self::box_hint( $field, $part, $label ) ) . '</option>';
				foreach ( $titles as $title ) {
					$control .= '<option value="' . self::val( $title ) . '"' . ( $title === $text ? ' selected' : '' ) . '>' . esc_html( $title ) . '</option>';
				}
				$control .= '</select>';
			} else {
				$control = $this->input( 'text', $box, $text, $own, array( 'autocomplete' => $auto[ $part ], 'maxlength' => 100 ), $part );
			}
			// With one of the two names enough, the first carries the mark.
			$own['required'] = $own['required'] || ( ! empty( $ctx['required'] ) && ! $needed && 'first' === $part );
			$html           .= self::box( $field, $own, $part, $label, $control );
		}

		return $html . '</span>';
	}

	/**
	 * The parts in reading order, titles before and suffixes after.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return is_array( $value ) ? implode( ' ', array_filter( array_filter( $value, 'is_string' ), 'strlen' ) ) : '';
	}
}
