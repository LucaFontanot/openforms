<?php
/**
 * A new password.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Checked, then dropped: never stored, mailed, logged or printed back.
 */
class Password extends Input {

	use Composed;

	/** What a password can be asked to hold: name => expression both PHP and the script read. */
	const RULES = array(
		'upper' => '\p{Lu}',
		'lower' => '\p{Ll}',
		'digit' => '\p{Nd}',
		'sign'  => '[^\p{L}\p{M}\p{N}\s]',
	);

	/** Type key. */
	public function type(): string {
		return 'password';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Password', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'text';
	}

	/** Icon name. */
	public function icon(): string {
		return 'password';
	}

	/** The second box can be renamed. */
	public function boxes(): array {
		return array( 'confirm' => __( 'Write the password again', 'liberonda-forms' ) );
	}

	/** Extra settings. */
	public function settings(): array {
		$second               = $this->box_settings( false )[0];
		$second['show_if']    = array( 'confirm' => true );
		$second['label']      = __( 'Name of the second box', 'liberonda-forms' );

		return array(
			array( 'key' => 'minlength', 'type' => 'number', 'label' => __( 'Fewest characters', 'liberonda-forms' ), 'default' => 8, 'group' => 'limits' ),
			array( 'key' => 'must_have', 'type' => 'checks', 'label' => __( 'It must contain', 'liberonda-forms' ), 'choices' => self::rule_names(), 'default' => array(), 'group' => 'limits' ),
			array( 'key' => 'confirm', 'type' => 'toggle', 'label' => __( 'Ask to type it twice', 'liberonda-forms' ), 'default' => false, 'group' => 'content' ),
			array( 'key' => 'show_button', 'type' => 'toggle', 'label' => __( 'Button to show what is written', 'liberonda-forms' ), 'default' => true, 'group' => 'look' ),
			array( 'key' => 'strength', 'type' => 'toggle', 'label' => __( 'Show how strong it is', 'liberonda-forms' ), 'default' => true, 'group' => 'look' ),
			$second,
		);
	}

	/** Rule => name. */
	private static function rule_names(): array {
		return array(
			'upper' => __( 'a capital letter', 'liberonda-forms' ),
			'lower' => __( 'a small letter', 'liberonda-forms' ),
			'digit' => __( 'a number', 'liberonda-forms' ),
			'sign'  => __( 'a sign, such as ! or -', 'liberonda-forms' ),
		);
	}

	/**
	 * Fields of the first version keep their plain box.
	 *
	 * @param array $field Field as given.
	 * @param bool  $old   Saved by the first version.
	 */
	public function inherited( array $field, bool $old ): array {
		return $old ? array(
			'show_button' => false,
			'strength'    => false,
		) : array();
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field = parent::sanitize_config( $field );
		if ( is_int( $field['minlength'] ) ) {
			$field['minlength'] = min( 128, max( 1, $field['minlength'] ) );
		}

		return $field;
	}

	/** Errors the owner may rewrite. */
	public function error_codes(): array {
		return parent::error_codes() + array( 'rules' => __( 'Message when something that must be there is missing', 'liberonda-forms' ) );
	}

	/**
	 * What to say when a rule is not kept.
	 *
	 * @param array $field Field.
	 */
	private function rules_message( array $field ): string {
		$names = array_intersect_key( self::rule_names(), array_flip( (array) $field['must_have'] ) );

		/* translators: %s: list such as "a capital letter, a number". */
		return $this->error( $field, 'rules', sprintf( __( 'The password must contain: %s.', 'liberonda-forms' ), implode( ', ', $names ) ) );
	}

	/**
	 * Exactly as typed: trimming or cleaning would change the password.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$raw = self::main( $raw );

		return is_string( $raw ) ? substr( $raw, 0, 4097 ) : '';
	}

	/**
	 * Length and confirmation.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		$min = $this->number_setting( $field, 'minlength', 8 );

		if ( self::length( $value ) < $min || strlen( $value ) > 4096 ) {
			/* translators: %d: number of characters. */
			return array( 'minlength' => $this->error( $field, 'minlength', sprintf( __( 'Use at least %d characters.', 'liberonda-forms' ), $min ) ) );
		}

		foreach ( isset( $field['must_have'] ) ? (array) $field['must_have'] : array() as $rule ) {
			if ( isset( self::RULES[ $rule ] ) && ! preg_match( '/' . self::RULES[ $rule ] . '/u', $value ) ) {
				return array( 'rules' => $this->rules_message( $field ) );
			}
		}

		if ( ! empty( $field['confirm'] ) && ( ! isset( $ctx['confirm'] ) || $ctx['confirm'] !== $value ) ) {
			return array( 'confirm' => $this->error( $field, 'confirm', __( 'Write the same password in both boxes.', 'liberonda-forms' ) ) );
		}

		return array();
	}

	/**
	 * The rules, and the words of the button and of the meter.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		$out = array( 'data' => array_filter( array( 'show' => ! empty( $field['show_button'] ), 'strength' => ! empty( $field['strength'] ) ) ) );
		foreach ( isset( $field['must_have'] ) ? (array) $field['must_have'] : array() as $rule ) {
			$out['data']['patterns'][] = array( 'rules', self::RULES[ $rule ] );
			$out['messages']           = array( 'rules' => $this->rules_message( $field ) );
		}
		if ( $out['data'] ) {
			$out['words'] = array(
				'passShow'     => __( 'Show the password', 'liberonda-forms' ),
				'passHide'     => __( 'Hide the password', 'liberonda-forms' ),
				'passStrength' => array(
					__( 'Very weak', 'liberonda-forms' ),
					__( 'Weak', 'liberonda-forms' ),
					__( 'Fair', 'liberonda-forms' ),
					__( 'Good', 'liberonda-forms' ),
					__( 'Strong', 'liberonda-forms' ),
				),
			);
		}

		return $out;
	}

	/** Script. */
	public function scripts( array $field ): array {
		return empty( $field['show_button'] ) && empty( $field['strength'] ) ? array() : array( 'typing' );
	}

	/**
	 * Empty inputs, whatever was sent.
	 *
	 * @param array $field Field.
	 * @param mixed $value Never printed.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$box = function ( array $field, array $ctx ) {
			return $this->input( 'password', $field, '', $ctx, array( 'autocomplete' => 'new-password', 'maxlength' => 4096 ) );
		};
		if ( empty( $field['confirm'] ) ) {
			return $box( $field, $ctx );
		}

		return $box( $field, array_merge( $ctx, array( 'name' => $ctx['name'] . '[value]' ) ) )
			. self::again( $field, $ctx, __( 'Write the password again', 'liberonda-forms' ), $box );
	}

	/**
	 * Never shows the password.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return $this->is_empty( $value ) ? '' : '••••';
	}
}
