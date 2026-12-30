<?php
/**
 * Text with a little formatting.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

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
		return __( 'Formatted text', 'openforms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'richtext';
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

		return trim( wp_kses( $text, self::allowed(), array( 'http', 'https', 'mailto' ) ) );
	}

	/**
	 * Length of what is read, not of the tags.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		return $this->check_length( $this->format( $value, $field, '' ), $field, self::MAX );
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
