<?php
/**
 * Boxes that other plugins add to a form: printing them, and after an error without the script
 * putting back what was typed and saying what is wrong with them.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Part of the renderer.
 */
trait Renderer_Extras {

	/**
	 * The boxes for one copy of a form.
	 *
	 * @param array $form Form.
	 * @return string Empty when no plugin adds any.
	 */
	private static function extras( array $form ) {
		/**
		 * Safe HTML that another plugin adds to a form. It is printed as it is, once per copy.
		 * Only code on the site can add this filter. No wp_kses(): it would remove the controls, SVG and data attributes of a form.
		 *
		 * @param string $html    Empty, or what an earlier callback added.
		 * @param int    $form_id Form.
		 * @param array  $context lang (locale), instance (for unique ids), preview.
		 */
		$html = Submission::filtered(
			'liberonda_forms_extra_html',
			'',
			(int) $form['id'],
			array(
				'lang'     => $form['lang'],
				'instance' => $form['dom'],
				'preview'  => (bool) $form['preview'],
			)
		);
		if ( ! is_string( $html ) || '' === trim( $html ) ) {
			return '';
		}
		// Adds to the summary what the server says about these boxes.
		wp_enqueue_script( 'liberonda_forms_extras' );
		$result = $form['result'];
		$failed = $result && 'ok' !== $result['status'];
		$errors = $failed && ! empty( $result['extra'] ) ? (array) $result['extra'] : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only printed back, escaped.
		$posted = $failed && $_POST ? wp_unslash( $_POST ) : array();
		$html   = self::extra_attributes( $html, $form['dom'], $posted, $errors );
		foreach ( $errors as $id => $message ) {
			$html = self::extra_error( $html, (string) $id, (string) $message );
		}
		return '<div class="lbf-extras" data-lbf-extras data-lbf-form="' . esc_attr( $form['dom'] ) . '">' . $html . '</div>';
	}

	/**
	 * Ties the controls to their form, which for parts is elsewhere on the page, puts back what
	 * was posted and marks what is wrong. Controls with data-lbf-keep, hidden, password and file
	 * inputs stay as their plugin printed them.
	 */
	private static function extra_attributes( $html, $dom, array $posted, array $errors ) {
		$tags   = new \WP_HTML_Tag_Processor( $html );
		$select = array();
		$seen   = array();
		while ( $tags->next_tag() ) {
			$tag  = $tags->get_tag();
			$name = (string) $tags->get_attribute( 'name' );
			if ( in_array( $tag, array( 'INPUT', 'SELECT', 'TEXTAREA', 'BUTTON' ), true ) && null === $tags->get_attribute( 'form' ) ) {
				$tags->set_attribute( 'form', $dom );
			}
			$keep = null !== $tags->get_attribute( 'data-lbf-keep' );
			if ( 'SELECT' === $tag ) {
				$select = $posted && ! $keep ? (array) self::posted( $posted, $name ) : array();
			} elseif ( 'OPTION' === $tag && $select && null !== $tags->get_attribute( 'value' ) ) {
				if ( in_array( (string) $tags->get_attribute( 'value' ), $select, true ) ) {
					$tags->set_attribute( 'selected', true );
				} else {
					$tags->remove_attribute( 'selected' );
				}
			} elseif ( 'INPUT' === $tag && $posted && ! $keep && '' !== $name ) {
				$kind  = strtolower( (string) $tags->get_attribute( 'type' ) );
				$value = self::posted( $posted, $name );
				if ( 'checkbox' === $kind || 'radio' === $kind ) {
					$own = $tags->get_attribute( 'value' );
					if ( in_array( null === $own ? 'on' : (string) $own, (array) $value, true ) ) {
						$tags->set_attribute( 'checked', true );
					} else {
						$tags->remove_attribute( 'checked' );
					}
				} elseif ( ! in_array( $kind, array( 'hidden', 'password', 'file', 'submit', 'button', 'image', 'reset' ), true ) && null !== $value ) {
					// Several inputs of one list take its values in order.
					$n             = isset( $seen[ $name ] ) ? $seen[ $name ] : 0;
					$seen[ $name ] = $n + 1;
					$value         = is_array( $value ) ? ( isset( $value[ $n ] ) ? $value[ $n ] : '' ) : $value;
					$tags->set_attribute( 'value', (string) $value );
				}
			}
			$id = (string) $tags->get_attribute( 'id' );
			if ( '' !== $id && isset( $errors[ $id ] ) ) {
				$tags->set_attribute( 'aria-invalid', 'true' );
				$tags->set_attribute( 'aria-describedby', trim( $tags->get_attribute( 'aria-describedby' ) . ' ' . $id . '-error' ) );
			}
		}
		$html = $tags->get_updated_html();
		if ( ! $posted ) {
			return $html;
		}
		return preg_replace_callback(
			'~(<textarea\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)(.*?)(</textarea>)~is',
			static function ( $found ) use ( $posted ) {
				// The processor wants the whole element.
				$tag = new \WP_HTML_Tag_Processor( $found[1] . '</textarea>' );
				$tag->next_tag();
				$value = null === $tag->get_attribute( 'data-lbf-keep' ) ? self::posted( $posted, (string) $tag->get_attribute( 'name' ) ) : null;
				// The browser drops a first line break.
				return is_string( $value ) ? $found[1] . "\n" . esc_textarea( $value ) . $found[3] : $found[0];
			},
			$html
		);
	}

	/** What was posted under a name such as "box", "box[a]" or "box[]": text, a list, or null. */
	private static function posted( array $posted, $name ) {
		if ( ! preg_match( '/^([^\[\]]+)((?:\[[^\[\]]*\])*)$/D', $name, $found ) ) {
			return null;
		}
		$value = isset( $posted[ $found[1] ] ) ? $posted[ $found[1] ] : null;
		preg_match_all( '/\[([^\[\]]*)\]/', $found[2], $keys );
		foreach ( $keys[1] as $key ) {
			if ( '' === $key ) {
				break;
			}
			$value = is_array( $value ) && isset( $value[ $key ] ) ? $value[ $key ] : null;
		}
		if ( is_array( $value ) ) {
			return array_values( array_filter( $value, 'is_string' ) );
		}
		return is_string( $value ) ? $value : null;
	}

	/** One message beside its element: after the label around it, else after it. */
	private static function extra_error( $html, $id, $message ) {
		preg_match_all( '~<([a-z][a-z0-9-]*)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~i', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		foreach ( $tags as $found ) {
			// The processor wants the whole of a textarea.
			$tag = new \WP_HTML_Tag_Processor( $found[0][0] . ( 0 === strcasecmp( 'textarea', $found[1][0] ) ? '</textarea>' : '' ) );
			if ( ! $tag->next_tag() || (string) $tag->get_attribute( 'id' ) !== $id ) {
				continue;
			}
			$at     = $found[0][1];
			$end    = $at + strlen( $found[0][0] );
			$name   = strtolower( $found[1][0] );
			$before = strtolower( substr( $html, 0, $at ) );
			$opened = strrpos( $before, '<label' );
			if ( 'label' === $name || ( false !== $opened && false === strpos( substr( $before, $opened ), '</label' ) ) ) {
				$close = stripos( $html, '</label>', $end );
				$at    = false === $close ? $end : $close + 8;
			} elseif ( 'input' === $name ) {
				$at = $end;
			} elseif ( 'select' === $name || 'textarea' === $name ) {
				$close = stripos( $html, '</' . $name . '>', $end );
				$at    = false === $close ? $end : $close + strlen( $name ) + 3;
			}
			$said = '<span class="lbf-error lbf-extra-error" id="' . esc_attr( $id ) . '-error">' . self::text( $message ) . '</span>';
			return substr( $html, 0, $at ) . $said . substr( $html, $at );
		}
		return $html;
	}
}
