<?php
/**
 * Text with a little formatting.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A text area that keeps a short list of formatting tags.
 */
class Richtext extends Textarea {

	/** Type key. */
	public function type(): string {
		return 'richtext';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Formatted text', 'liberonda-forms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'richtext';
	}

	/** Extra settings. */
	public function settings(): array {
		$settings   = parent::settings();
		$settings[] = array( 'key' => 'toolbar', 'type' => 'toggle', 'label' => __( 'Buttons for bold, lists and links', 'liberonda-forms' ), 'help' => __( 'Without them, or without JavaScript, people can write the tags.', 'liberonda-forms' ), 'default' => true, 'group' => 'look' );

		return $settings;
	}

	/**
	 * Forms of the first version have no buttons.
	 *
	 * @param array $field Field as given.
	 * @param bool  $old   Saved by the first version.
	 */
	public function inherited( array $field, bool $old ): array {
		return parent::inherited( $field, $old ) + ( $old ? array( 'toolbar' => false ) : array() );
	}

	/**
	 * The words of the buttons.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		$out = parent::client( $field, $lang );
		if ( ! empty( $field['toolbar'] ) ) {
			$out['data']['toolbar'] = true;
			$out['words']           = ( isset( $out['words'] ) ? $out['words'] : array() ) + array(
				'rich' => array(
					'bar'    => __( 'Formatting', 'liberonda-forms' ),
					'bold'   => __( 'Bold', 'liberonda-forms' ),
					'italic' => __( 'Italic', 'liberonda-forms' ),
					'ul'     => __( 'List', 'liberonda-forms' ),
					'ol'     => __( 'Numbered list', 'liberonda-forms' ),
					'link'   => __( 'Link', 'liberonda-forms' ),
					'clear'  => __( 'Remove the formatting', 'liberonda-forms' ),
					'url'    => __( 'Address of the link', 'liberonda-forms' ),
					'add'    => __( 'Add', 'liberonda-forms' ),
					'unlink' => __( 'Remove the link', 'liberonda-forms' ),
				),
			);
		}

		return $out;
	}

	/** Scripts. */
	public function scripts( array $field ): array {
		return empty( $field['toolbar'] ) ? parent::scripts( $field ) : array( 'richtext' );
	}

	/**
	 * The tags a visitor may use.
	 */
	private static function allowed(): array {
		return array(
			'a'      => array( 'href' => array() ),
			'b'      => array(),
			'br'     => array(),
			'em'     => array(),
			'i'      => array(),
			'li'     => array(),
			'ol'     => array(),
			'p'      => array(),
			'strong' => array(),
			'ul'     => array(),
		);
	}

	/**
	 * Removes every other tag and unsafe links.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$text = self::clean( $raw, true );
		// What a script or style holds is not text the person wrote.
		$text = (string) preg_replace( '#<(script|style)\b[^>]*>.*?(</\1>|$)#is', '', $text );

		// A "<" that starts no tag is a sign the person typed, as in "a<b".
		$text = (string) preg_replace( '#<(?!/?[a-zA-Z][a-zA-Z0-9-]*(\s[^<>]*)?/?>|!--)#', '&lt;', $text );

		$text = trim( wp_kses( $text, self::allowed(), array( 'http', 'https', 'mailto' ) ) );

		// Tags around nothing, or a comment, are no answer.
		return preg_match( '/[^\s\p{Z}]/u', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ? $text : '';
	}

	/**
	 * Length of what is read, not of the tags.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		$text   = $this->format( $value, $field, '' );
		$errors = $this->check_length( $text, $field, self::MAX );

		return $errors ? $errors : $this->check_words( $text, $field );
	}

	/**
	 * Without tags, lists marked with dashes.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$text = (string) preg_replace( '#<li[^>]*>#i', "\n- ", $value );
		$text = (string) preg_replace( '#<br\s*/?>|</p>|</ul>|</ol>#i', "\n", $text );
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( (string) preg_replace( "/\n{3,}/", "\n\n", $text ) );
	}
}
