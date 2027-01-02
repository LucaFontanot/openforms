<?php
/**
 * One question at a time, the page that shows the answers before sending, and the looks of the steps.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Display;

use Liberonda\Forms\Fields;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Seal;
use Liberonda\Forms\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * The form is the usual one: the script shows its fields one by one. Without the script the whole
 * form is there.
 */
class Screen {

	/** Key of the page added at the end. */
	const REVIEW = 'liberonda_forms_review';

	/** Form id => what goes before the form element, between prepare() and markup(). */
	private static $ready = array();

	/**
	 * The document as it is printed whole.
	 *
	 * @param int   $id  Form.
	 * @param array $doc Document in the language of the page.
	 * @return array
	 */
	public static function prepare( $id, array $doc ): array {
		$part = Options::of( $doc );
		$one  = 'one' === $part['mode'];
		$set  = array();
		if ( $one ) {
			$doc = self::plain( $doc );
			$set = array(
				'one'     => $part['one'],
				'next'    => $doc['settings']['next'],
				'back'    => $doc['settings']['back'],
				/* translators: 1: number of the question, 2: how many there are. */
				'of'      => __( 'Question %1$s of %2$s', 'liberonda-forms' ),
				'enter'   => __( 'press Enter', 'liberonda-forms' ),
				'ctrl'    => __( 'press Ctrl + Enter', 'liberonda-forms' ),
				'several' => __( 'Choose as many as you like', 'liberonda-forms' ),
				/* translators: %s: name of a field and what is wrong with it. */
				'wrong'   => __( 'Please check: %s', 'liberonda-forms' ),
			);
		}
		if ( $part['review'] ) {
			$doc['fields'][] = self::review( $part );
			$set            += array(
				'change' => __( 'Change', 'liberonda-forms' ),
				/* translators: %s: name of a field. */
				'changes' => __( 'Change: %s', 'liberonda-forms' ),
				'empty'  => __( 'Not answered', 'liberonda-forms' ),
			);
		}
		if ( 'none' !== $part['move'] ) {
			$set['move'] = $part['move'];
		}
		foreach ( self::parts( $doc ) as $name ) {
			wp_enqueue_script( 'liberonda_forms_' . $name );
		}
		$html = $set ? '<div hidden data-lbf-show="' . esc_attr( (string) wp_json_encode( $set ) ) . '"></div>' : '';
		if ( $one ) {
			$html .= self::side( $part['one'] ) . self::welcome( $doc, $part );
		}
		self::$ready[ $id ] = array( $html, $one ? self::classes( $part['one'] ) : '' );
		return $doc;
	}

	/** Labels above their boxes, and our own progress: the rest of the design stays. */
	private static function plain( array $doc ) {
		$doc['settings']['progress']       = 'none';
		$doc['settings']['label_position'] = 'top';
		foreach ( $doc['fields'] as $i => $field ) {
			if ( 'hidden' !== $field['label_position'] ) {
				$doc['fields'][ $i ]['label_position'] = 'top';
			}
			foreach ( \Liberonda\Forms\Repeater\Rows::fields( $field ) as $n => $inner ) {
				if ( 'hidden' !== $inner['label_position'] ) {
					$doc['fields'][ $i ]['fields'][ $n ]['label_position'] = 'top';
				}
			}
		}
		return $doc;
	}

	private static function review( array $part ) {
		$doc = Schema::sanitize(
			array(
				'fields' => array(
					array(
						'type'  => 'page',
						'key'   => self::REVIEW,
						'label' => '' !== $part['review_title'] ? $part['review_title'] : __( 'Check your answers', 'liberonda-forms' ),
						'help'  => $part['review_message'],
					),
				),
			)
		);
		return $doc['fields'][0];
	}

	private static function classes( array $one ) {
		$media = $one['picture'] || $one['color'];
		return ' lbf-one' . ( $media && 'none' !== $one['side'] ? ' lbf-one-' . $one['side'] : '' );
	}

	/** The picture or colour beside the questions, or behind them. */
	private static function side( array $one ) {
		if ( 'none' === $one['side'] || ! ( $one['picture'] || $one['color'] ) ) {
			return '';
		}
		$style = $one['color'] ? '--lbf-side:' . $one['color'] . ';' : '';
		if ( 'behind' === $one['side'] ) {
			$style .= '--lbf-shade:' . (int) $one['shade'] . '%;';
		}
		$image = $one['picture'] ? wp_get_attachment_image( $one['picture'], '1536x1536', false, array( 'alt' => '', 'sizes' => 'behind' === $one['side'] ? '100vw' : '50vw' ) ) : ''; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		return '<div class="lbf-one-side" aria-hidden="true"' . ( $style ? ' style="' . esc_attr( $style ) . '"' : '' ) . '>' . $image . '</div>';
	}

	/** The screen before the first question. */
	private static function welcome( array $doc, array $part ) {
		if ( ! $part['one']['welcome'] ) {
			return '';
		}
		$time = '';
		if ( $part['one']['time'] ) {
			$minutes = max( 1, (int) round( self::questions( $doc ) * 9 / 60 ) );
			/* translators: %s: number of minutes. */
			$time = sprintf( _n( 'Takes about %s minute', 'Takes about %s minutes', $minutes, 'liberonda-forms' ), number_format_i18n( $minutes ) );
		}
		return Templates::render(
			'welcome',
			array(
				'title'   => \Liberonda\Forms\Renderer::text( '' !== $part['welcome_title'] ? $part['welcome_title'] : $doc['title'] ),
				'message' => wp_kses_post( wpautop( $part['welcome_message'] ) ),
				'button'  => \Liberonda\Forms\Renderer::text( '' !== $part['welcome_button'] ? $part['welcome_button'] : __( 'Start', 'liberonda-forms' ) ),
				'time'    => esc_html( $time ),
			)
		);
	}

	/** How many answers a form asks for. */
	public static function questions( array $doc ): int {
		$count = 0;
		foreach ( $doc['fields'] as $field ) {
			$type = Fields::get( $field['type'] );
			if ( $type && $type->is_input() && ! $type->silent( $field ) && 'calculation' !== $field['type'] ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Scripts and styles of a form that is printed whole.
	 *
	 * @param array $doc Document.
	 * @return string[]
	 */
	public static function parts( array $doc ): array {
		$part = Options::of( $doc );
		$out  = array();
		if ( 'one' === $part['mode'] ) {
			$out[] = 'one';
		}
		if ( $part['review'] || 'none' !== $part['move'] || in_array( $doc['settings']['progress'], array( 'dots', 'tabs', 'percent' ), true ) ) {
			array_unshift( $out, 'steps' );
		}
		return $out;
	}

	/**
	 * Puts what prepare() made around the form.
	 *
	 * @param string $html Form.
	 * @param int    $id   Form id.
	 * @return string
	 */
	public static function markup( $html, $id ) {
		if ( ! isset( self::$ready[ $id ] ) ) {
			return $html;
		}
		list( $before, $class ) = self::$ready[ $id ];
		unset( self::$ready[ $id ] );
		$at = strpos( $html, '<form ' );
		if ( false === $at || '' === $before ) {
			return $html;
		}
		$html = substr( $html, 0, $at ) . Seal::html( $before ) . substr( $html, $at );
		return preg_replace( '/class="lbf lbf-whole/', '$0' . $class, $html, 1 );
	}

	/**
	 * A page that holds a form meant to fill the window is that form and nothing else: no menu, no
	 * footer. The usual page comes back as soon as the owner chooses otherwise.
	 *
	 * @param string $template Template file.
	 * @return string
	 */
	public static function template( $template ) {
		$post = is_singular() && ! post_password_required() ? get_queried_object() : null;
		if ( ! $post instanceof \WP_Post || ! self::fills( $post->post_content ) ) {
			return $template;
		}
		return LIBERONDA_FORMS_PATH . 'includes/display/window.php';
	}

	/** Whether a content holds a whole form that fills the window. */
	private static function fills( $content ) {
		preg_match_all( '/<!-- wp:liberonda-forms\/form (\{.*?\}) \/?-->|\[liberonda_forms\s([^\]]*)\]/', (string) $content, $found, PREG_SET_ORDER );
		foreach ( array_slice( $found, 0, 20 ) as $match ) {
			$atts = '' !== $match[1] ? (array) json_decode( $match[1], true ) : (array) shortcode_parse_atts( $match[2] );
			$id   = isset( $atts['formId'] ) ? $atts['formId'] : ( isset( $atts['id'] ) ? $atts['id'] : 0 );
			// A button that opens the form is not the form.
			$link = ! empty( $atts['display'] ) || ( '' === $match[1] && ! empty( $atts['button'] ) );
			$doc  = empty( $atts['parts'] ) && ! $link ? Forms::published( absint( $id ) ) : null;
			$part = $doc ? Options::of( $doc ) : null;
			if ( $part && 'one' === $part['mode'] && 'window' === $part['one']['fill'] ) {
				return true;
			}
		}
		return false;
	}
}
