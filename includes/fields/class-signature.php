<?php
/**
 * A signature.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Schema;
use Liberonda\Forms\Signature_Image;
use Liberonda\Forms\Upload_Store;
use Liberonda\Forms\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * Drawn with a finger, a pen or the mouse, or written as a name. Without the script the name is
 * typed. The answer is the place of a picture, or the typed name.
 */
class Signature extends Input {

	/** Type key. */
	public function type(): string {
		return 'signature';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Signature', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'file';
	}

	/** Several controls. */
	public function is_group(): bool {
		return true;
	}

	/** Nobody signs with an address. */
	public function prefillable(): bool {
		return false;
	}

	/** A picture is longer than a text. */
	public function longest(): int {
		return 540000;
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array(
				'key'     => 'sign_with',
				'type'    => 'select',
				'label'   => __( 'How to sign', 'liberonda-forms' ),
				'choices' => array(
					'both' => __( 'Draw it or type the name', 'liberonda-forms' ),
					'draw' => __( 'Draw it', 'liberonda-forms' ),
					'type' => __( 'Type the name', 'liberonda-forms' ),
				),
				'default' => 'both',
				'help'    => __( 'Those who cannot draw need to type: choose both when you can.', 'liberonda-forms' ),
				'group'   => 'content',
			),
			array( 'key' => 'pen_color', 'type' => 'color', 'label' => __( 'Ink', 'liberonda-forms' ), 'default' => '#111827', 'group' => 'look' ),
			array( 'key' => 'pad_height', 'type' => 'number', 'label' => __( 'Height in pixels', 'liberonda-forms' ), 'default' => 180, 'min' => 100, 'max' => 500, 'group' => 'look' ),
			array( 'key' => 'attach', 'type' => 'toggle', 'label' => __( 'Attach the picture to the e-mail for you', 'liberonda-forms' ), 'default' => false, 'group' => 'advanced' ),
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field               = parent::sanitize_config( $field );
		$color               = sanitize_hex_color( $field['pen_color'] );
		$field['pen_color']  = $color ? $color : '#111827';
		$field['pad_height'] = is_int( $field['pad_height'] ) ? max( 100, min( 500, $field['pad_height'] ) ) : $field['pad_height'];

		return $field;
	}

	/**
	 * A picture gets its place, and is put away when the message is kept; a name stays a name.
	 *
	 * @param mixed $raw   { image, mark, typed, kept }, or the stored answer.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$raw   = is_array( $raw ) ? $raw : array( 'kept' => $raw );
		$given = static function ( $key ) use ( $raw ) {
			return isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) ? $raw[ $key ] : '';
		};
		if ( '' !== $given( 'image' ) ) {
			$kept = Signature_Image::keep( $given( 'image' ), substr( $given( 'mark' ), 0, 64 ), $field );
			return '' === $kept ? '!' : $kept;
		}
		$found = Uploads::read( $given( 'kept' ) );
		if ( $found ) {
			$row = Upload_Store::get( (string) key( $found ) );
			return $row && $row['field_key'] === $field['key'] ? $row['uid'] . '/' . $row['name'] : '!';
		}
		$typed = '' !== $given( 'typed' ) ? $given( 'typed' ) : $given( 'kept' );

		return Schema::line( substr( $typed, 0, 1000 ) );
	}

	/**
	 * A picture that could not be read is asked for again; a typed name is short.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		if ( ! is_string( $value ) || '!' === $value || self::length( $value ) > 150 ) {
			return array( 'invalid' => __( 'The signature did not arrive. Sign again.', 'liberonda-forms' ) );
		}

		return array();
	}

	/**
	 * In the panel a signature can be taken away, not made.
	 *
	 * @param mixed $value New value.
	 * @param mixed $old   Stored value.
	 */
	public function revised( $value, $old ) {
		return '' === $value ? '' : $old;
	}

	/** What to say when there is none. */
	protected function missing(): string {
		return __( 'Sign here.', 'liberonda-forms' );
	}

	/**
	 * Words for the script.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		return array(
			'words' => array(
				'signDraw'   => __( 'Draw', 'liberonda-forms' ),
				'signType'   => __( 'Type', 'liberonda-forms' ),
				'signUndo'   => __( 'Undo', 'liberonda-forms' ),
				'signClear'  => __( 'Clear', 'liberonda-forms' ),
				'signHere'   => __( 'Sign here with a finger, a pen or the mouse', 'liberonda-forms' ),
				'signPad'    => __( 'Area to draw the signature. To sign with the keyboard, choose Type.', 'liberonda-forms' ),
				'signOnly'   => __( 'Area to draw the signature', 'liberonda-forms' ),
				'signDone'   => __( 'Signed.', 'liberonda-forms' ),
				'signEmpty'  => __( 'The signature was cleared.', 'liberonda-forms' ),
			),
		);
	}

	/**
	 * A box for the name; the script puts the pad above it.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$value = is_string( $value ) ? $value : '';
		$kept  = array_filter( array_map( 'strval', array_keys( Uploads::read( $value ) ) ), array( Upload_Store::class, 'get' ) );
		$value = $kept || ! Uploads::read( $value ) ? $value : '';
		$own   = array_merge( $field, array( 'placeholder' => '' ) );
		if ( $kept ) {
			$ctx['required'] = false;
		}

		return '<span class="lbf-sign" data-lbf-sign="' . esc_attr( $field['sign_with'] ) . '" data-lbf-name="' . esc_attr( $ctx['name'] ) . '" style="--lbf-ink:' . esc_attr( $field['pen_color'] ) . ';--lbf-pad:' . (int) $this->number_setting( $field, 'pad_height', 180 ) . 'px">'
			. '<span class="lbf-sign-typed"><label for="' . esc_attr( $ctx['id'] . '-typed' ) . '">' . esc_html__( 'Type your full name to sign', 'liberonda-forms' ) . '</label>'
			. $this->input( 'text', $own, $kept ? '' : $value, $ctx, array( 'autocomplete' => 'off', 'maxlength' => 150, 'class' => 'lbf-input lbf-sign-name' ), 'typed' ) . '</span>'
			. ( $kept ? '<input type="hidden" form="' . esc_attr( $ctx['form'] ) . '" name="' . esc_attr( $ctx['name'] ) . '[kept]" value="' . self::val( $value ) . '"><span class="lbf-sign-kept">' . esc_html__( 'Your signature is kept.', 'liberonda-forms' ) . '</span>' : '' ) . '</span>';
	}

	/**
	 * The name, or a word for the picture.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return Uploads::read( $value ) ? __( 'Signed', 'liberonda-forms' ) : ( is_scalar( $value ) ? (string) $value : '' );
	}

	/**
	 * Its script.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		return array( 'signature' );
	}
}
