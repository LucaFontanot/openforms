<?php
/**
 * Single line of text.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

use OpenForms\Countries;
use OpenForms\Entries;
use OpenForms\Fields;
use OpenForms\Letters;
use OpenForms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Text.
 */
class Text extends Field {

	use Affixed;

	/**
	 * Name used in documents.
	 */
	public function type(): string {
		return 'text';
	}

	/**
	 * Translated name.
	 */
	public function name(): string {
		return __( 'Text', 'openforms' );
	}

	/**
	 * What may be written, and how the box looks.
	 */
	public function settings(): array {
		return array_merge(
			array(
				array( 'key' => 'text_kind', 'type' => 'select', 'label' => __( 'What can be written', 'openforms' ), 'choices' => Text_Kinds::names(), 'default' => '', 'group' => 'format' ),
				array( 'key' => 'code_country', 'type' => 'select', 'label' => __( 'Country of the code', 'openforms' ), 'help' => __( 'With a country the code is checked by its own rule.', 'openforms' ), 'choices' => self::countries(), 'default' => '', 'group' => 'format', 'show_if' => array( 'text_kind' => array( 'vat', 'tax' ) ) ),
				array( 'key' => 'pattern', 'type' => 'text', 'label' => __( 'Pattern', 'openforms' ), 'help' => __( 'A regular expression for the whole text, such as [A-Z]{2}[0-9]{4}. Write below what to tell people who get it wrong.', 'openforms' ), 'default' => '', 'group' => 'format', 'show_if' => array( 'text_kind' => 'pattern' ) ),
				array(
					'key'     => 'transform',
					'type'    => 'select',
					'label'   => __( 'Capital letters', 'openforms' ),
					'choices' => array(
						''      => __( 'As written', 'openforms' ),
						'upper' => __( 'ALL CAPITALS', 'openforms' ),
						'lower' => __( 'all small letters', 'openforms' ),
						'title' => __( 'First Letter Of Each Word', 'openforms' ),
					),
					'default' => '',
					'group'   => 'format',
				),
				array(
					'key'     => 'minlength',
					'type'    => 'number',
					'label'   => __( 'Minimum length', 'openforms' ),
					'help'    => __( '0 means no minimum.', 'openforms' ),
					'default' => 0,
					'group'   => 'limits',
				),
				array(
					'key'     => 'maxlength',
					'type'    => 'number',
					'label'   => __( 'Maximum length', 'openforms' ),
					'help'    => __( '0 means no maximum.', 'openforms' ),
					'default' => 0,
					'group'   => 'limits',
				),
				self::unique_setting(),
				array( 'key' => 'refuse_cards', 'type' => 'toggle', 'label' => __( 'Refuse numbers of payment cards', 'openforms' ), 'default' => false, 'group' => 'limits' ),
				array( 'key' => 'suggestions', 'type' => 'textarea', 'label' => __( 'Suggestions', 'openforms' ), 'help' => __( 'One in each line. They appear while people type, who can still write something else.', 'openforms' ), 'default' => '', 'translate' => true, 'group' => 'content' ),
			),
			self::affix_settings(),
			array(
				array(
					'key'      => 'autocomplete',
					'type'     => 'text',
					'label'    => __( 'Autofill', 'openforms' ),
					'help'     => __( 'What the browser may fill in, for example organization.', 'openforms' ),
					'default'  => '',
					'advanced' => true,
					'group'    => 'advanced',
				),
			)
		);
	}

	/** Countries of the codes. */
	private static function countries(): array {
		$all = Countries::all( get_locale() );
		$out = array( '' => __( 'Any', 'openforms' ) );
		foreach ( array_keys( Text_Kinds::VAT ) as $code ) {
			$real         = 'EL' === $code ? 'GR' : $code;
			$out[ $code ] = isset( $all[ $real ] ) ? $all[ $real ] : $code;
		}

		return $out;
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field                = parent::sanitize_config( $field );
		$field['pattern']     = Entries::cut( $field['pattern'], 500 );
		$field['suggestions'] = implode( "\n", self::suggestions( $field ) );
		// Only the words a browser knows: anything else would switch the autofill off.
		$auto                  = strtolower( $field['autocomplete'] );
		$field['autocomplete'] = preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*(?: [a-z0-9]+(?:-[a-z0-9]+)*){0,4}$/D', $auto ) ? $auto : '';

		return $field;
	}

	/**
	 * A pattern that cannot be read, or that is missing.
	 *
	 * @param array $field Clean field.
	 */
	public function problems( array $field ): array {
		$out = parent::problems( $field );
		if ( 'pattern' === $field['text_kind'] && ( '' === $field['pattern'] || ! Text_Kinds::usable( $field['pattern'] ) ) ) {
			/* translators: %s: field label. */
			$out['pattern'] = sprintf( __( 'The field "%s": the pattern is empty or cannot be read.', 'openforms' ), Fields::called( $field ) );
		}

		return $out;
	}

	/** Errors the owner may rewrite. */
	public function error_codes(): array {
		return parent::error_codes() + array(
			'format' => __( 'Message when the answer is not in the right form', 'openforms' ),
			'card'   => __( 'Message when it holds the number of a payment card', 'openforms' ),
		) + self::unique_error();
	}

	/**
	 * The suggestions, one by one.
	 *
	 * @param array $field Field.
	 * @return string[]
	 */
	private static function suggestions( array $field ): array {
		$lines = array_map( array( Schema::class, 'line' ), explode( "\n", isset( $field['suggestions'] ) ? (string) $field['suggestions'] : '' ) );

		return array_slice( array_values( array_unique( array_filter( $lines, 'strlen' ) ) ), 0, 500 );
	}

	/** What may be written. */
	private static function kind( array $field ): string {
		return isset( $field['text_kind'] ) ? (string) $field['text_kind'] : '';
	}

	/**
	 * Always one line, with the letters that are asked.
	 *
	 * @param mixed $raw   Posted value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$text = Schema::line( $raw );
		$kind = self::kind( $field );
		if ( 'digits' === $kind || Text_Kinds::is_code( $kind ) ) {
			$text = Countries::digits( $text );
		}
		if ( Text_Kinds::is_code( $kind ) ) {
			return Text_Kinds::compact( $text );
		}
		$how = isset( $field['transform'] ) ? $field['transform'] : '';
		if ( 'title' === $how ) {
			// Only the first letters: "McDonald" and "USA" stay.
			return (string) preg_replace_callback(
				'/(?<![\p{L}\p{M}\p{N}\'’])\p{Ll}/u',
				static function ( $m ) {
					return Letters::upper( $m[0] );
				},
				$text
			);
		}
		if ( 'upper' === $how ) {
			return Letters::upper( $text );
		}

		return 'lower' === $how ? Letters::lower( $text ) : $text;
	}

	/**
	 * Checks required and length.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	public function validate( $value, array $field, array $ctx ): array {
		$errors = parent::validate( $value, $field, $ctx );
		if ( $errors || $this->is_empty( $value ) ) {
			return $errors;
		}
		$length = mb_strlen( (string) $value, 'UTF-8' );
		$min    = $this->number_setting( $field, 'minlength', 0 );
		if ( $min && $length < $min ) {
			/* translators: %d: number of characters. */
			$errors['minlength'] = $this->error( $field, 'minlength', sprintf( __( 'Enter at least %d characters.', 'openforms' ), $min ) );
		}
		$max = $this->number_setting( $field, 'maxlength', 0 );
		if ( $max && $length > $max ) {
			/* translators: %d: number of characters. */
			$errors['maxlength'] = $this->error( $field, 'maxlength', sprintf( __( 'Enter no more than %d characters.', 'openforms' ), $max ) );
		}
		if ( $errors ) {
			return $errors;
		}
		$kind  = self::kind( $field );
		$wrong = 'pattern' === $kind
			? ( true === Text_Kinds::matches( $field['pattern'], (string) $value ) || '' === $field['pattern'] ? '' : Text_Kinds::message( $kind ) )
			: Text_Kinds::wrong( (string) $value, $kind, isset( $field['code_country'] ) ? $field['code_country'] : '' );
		if ( '' !== $wrong ) {
			$errors['format'] = $this->error( $field, 'format', $wrong );
		} elseif ( ! empty( $field['refuse_cards'] ) && Text_Kinds::has_card( (string) $value ) ) {
			$errors['card'] = $this->error( $field, 'card', __( 'For your safety, do not write the number of a payment card here.', 'openforms' ) );
		}
		return $errors;
	}

	/**
	 * The shape the script checks. A pattern of the owner is checked by the server only, which
	 * can give up on a slow one.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		$shape = Text_Kinds::shape( self::kind( $field ) );
		$out   = array( 'data' => array_filter( array( 'transform' => isset( $field['transform'] ) ? $field['transform'] : '' ) ) );
		if ( '' !== $shape ) {
			$out['data']['patterns'] = array( array( 'format', $shape ) );
			$out['messages']         = array( 'format' => $this->error( $field, 'format', Text_Kinds::message( self::kind( $field ) ) ) );
		}

		return $out;
	}

	/**
	 * Scripts.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		return empty( $field['transform'] ) ? array() : array( 'typing' );
	}

	/**
	 * A text input with its limits and suggestions.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$list  = self::suggestions( $field );
		$kind  = self::kind( $field );
		$extra = array(
			'type'           => 'text',
			'class'          => 'opf-input',
			'value'          => is_scalar( $value ) ? (string) $value : '',
			'minlength'      => $this->number_setting( $field, 'minlength' ) ? $this->number_setting( $field, 'minlength' ) : null,
			'maxlength'      => $this->number_setting( $field, 'maxlength' ) ? $this->number_setting( $field, 'maxlength' ) : null,
			'inputmode'      => 'digits' === $kind ? 'numeric' : null,
			'autocapitalize' => 'upper' === ( isset( $field['transform'] ) ? $field['transform'] : '' ) || Text_Kinds::is_code( $kind ) ? 'characters' : null,
			'spellcheck'     => Text_Kinds::is_code( $kind ) ? 'false' : null,
			'list'           => $list ? $ctx['id'] . '-list' : null,
		);
		$html  = self::affixed(
			$field,
			$ctx,
			function ( array $ctx ) use ( $field, $extra ) {
				return '<input' . $this->attrs( $field, $ctx, $extra ) . '>';
			}
		);
		if ( ! $list ) {
			return $html;
		}
		$html .= '<datalist id="' . esc_attr( $ctx['id'] . '-list' ) . '">';
		foreach ( $list as $item ) {
			$html .= '<option value="' . esc_attr( $item ) . '"></option>';
		}

		return $html . '</datalist>';
	}

	/**
	 * An IBAN in groups of four, as banks print it.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		$text = parent::format( $value, $field, $lang );

		return 'iban' === self::kind( $field ) ? trim( chunk_split( $text, 4, ' ' ) ) : $text;
	}
}
