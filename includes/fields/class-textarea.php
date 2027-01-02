<?php
/**
 * Text on several lines.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A text area.
 */
class Textarea extends Input {

	/** Longest text when the field sets none. */
	const MAX = 10000;

	/** Type key. */
	public function type(): string {
		return 'textarea';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Text area', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'text';
	}

	/** Icon name. */
	public function icon(): string {
		return 'textarea';
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'rows', 'type' => 'number', 'label' => __( 'Visible lines', 'liberonda-forms' ), 'default' => 5, 'group' => 'look' ),
			array( 'key' => 'auto_grow', 'type' => 'toggle', 'label' => __( 'Grow with the text', 'liberonda-forms' ), 'default' => true, 'group' => 'look' ),
			array( 'key' => 'minlength', 'type' => 'number', 'label' => __( 'Fewest characters', 'liberonda-forms' ), 'default' => 0, 'advanced' => true, 'group' => 'limits' ),
			array( 'key' => 'maxlength', 'type' => 'number', 'label' => __( 'Most characters', 'liberonda-forms' ), 'default' => 0, 'advanced' => true, 'group' => 'limits' ),
			array( 'key' => 'min_words', 'type' => 'number', 'label' => __( 'Fewest words', 'liberonda-forms' ), 'default' => 0, 'group' => 'limits' ),
			array( 'key' => 'max_words', 'type' => 'number', 'label' => __( 'Most words', 'liberonda-forms' ), 'default' => 0, 'group' => 'limits' ),
		);
	}

	/**
	 * Forms of the first version keep a box of one height.
	 *
	 * @param array $field Field as given.
	 * @param bool  $old   Saved by the first version.
	 */
	public function inherited( array $field, bool $old ): array {
		return $old ? array( 'auto_grow' => false ) : array();
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field = parent::sanitize_config( $field );
		if ( is_int( $field['rows'] ) ) {
			$field['rows'] = min( 40, max( 2, $field['rows'] ) );
		}

		return $field;
	}

	/** Errors the owner may rewrite. */
	public function error_codes(): array {
		return parent::error_codes() + array(
			'min_words' => __( 'Message when there are too few words', 'liberonda-forms' ),
			'max_words' => __( 'Message when there are too many words', 'liberonda-forms' ),
		);
	}

	/**
	 * Words of a text. Chinese and Japanese put no space between words: each sign is counted. The
	 * script counts in the same way.
	 *
	 * @param string $text Text.
	 */
	public static function words( $text ): int {
		return (int) preg_match_all( '/[\p{Han}\p{Hiragana}\p{Katakana}]|(?:(?![\p{Han}\p{Hiragana}\p{Katakana}])[\p{L}\p{M}\p{N}])+(?:[\'’.,\-](?:(?![\p{Han}\p{Hiragana}\p{Katakana}])[\p{L}\p{M}\p{N}])+)*/u', (string) $text );
	}

	/**
	 * What to say of too few or too many words.
	 *
	 * @param array  $field Field.
	 * @param string $limit min_words or max_words.
	 */
	private function words_error( array $field, $limit ): string {
		$count = $this->number_setting( $field, $limit, 0 );
		/* translators: %d: number of words. */
		$text = 'min_words' === $limit ? _n( 'Write at least %d word.', 'Write at least %d words.', $count, 'liberonda-forms' ) : _n( 'Write at most %d word.', 'Write at most %d words.', $count, 'liberonda-forms' );

		return $this->error( $field, $limit, sprintf( $text, $count ) );
	}

	/**
	 * Limits of words, once those of characters are kept.
	 *
	 * @param string $text  Text as it is read.
	 * @param array  $field Field.
	 */
	protected function check_words( $text, array $field ): array {
		$min = $this->number_setting( $field, 'min_words', 0 );
		$max = $this->number_setting( $field, 'max_words', 0 );
		if ( ! $min && ! $max ) {
			return array();
		}
		$count = self::words( $text );
		if ( $count < $min ) {
			return array( 'min_words' => $this->words_error( $field, 'min_words' ) );
		}

		return $max && $count > $max ? array( 'max_words' => $this->words_error( $field, 'max_words' ) ) : array();
	}

	/**
	 * What the script checks and does.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		$out = array( 'data' => array_filter( array( 'grow' => ! empty( $field['auto_grow'] ) ) ) );
		foreach ( array( 'min_words', 'max_words' ) as $limit ) {
			$count = $this->number_setting( $field, $limit, 0 );
			if ( $count ) {
				$out['data'][ $limit ]     = $count;
				$out['messages'][ $limit ] = $this->words_error( $field, $limit );
			}
		}
		if ( isset( $out['data']['max_words'] ) ) {
			$out['words'] = array(
				/* translators: %s: number of words. */
				'wordsLeft' => __( 'Words left: %s', 'liberonda-forms' ),
				/* translators: %s: number of words. */
				'wordsOver' => __( 'Words too many: %s', 'liberonda-forms' ),
				/* translators: 1: words written, 2: most words. */
				'wordsOf'   => __( '%1$s / %2$s words', 'liberonda-forms' ),
			);
		}

		return $out;
	}

	/** Script. */
	public function scripts( array $field ): array {
		return empty( $field['auto_grow'] ) ? array() : array( 'grow' );
	}

	/**
	 * Keeps line breaks.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return self::clean( $raw, true );
	}

	/**
	 * Length limits.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		$errors = $this->check_length( $value, $field, self::MAX );

		return $errors ? $errors : $this->check_words( $value, $field );
	}

	/**
	 * The text area.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$extra = array(
			'class'     => 'lbf-input',
			'rows'      => $this->number_setting( $field, 'rows', 5 ),
			'maxlength' => $this->number_setting( $field, 'maxlength', 0 ) ? $this->number_setting( $field, 'maxlength' ) : self::MAX,
		);

		// The first line break after the tag is dropped by the browser.
		return '<textarea ' . trim( $this->attrs( $field, $ctx, $extra ) ) . ">\n"
			. esc_textarea( is_string( $value ) ? $value : '' ) . '</textarea>';
	}
}
