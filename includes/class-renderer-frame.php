<?php
/**
 * What surrounds the fields: form element, messages, progress, buttons and page data.
 *
 * @package OpenForms
 */

namespace OpenForms;

use OpenForms\Spam\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Part of Renderer.
 */
trait Renderer_Frame {

	/** What takes the place of the form: the confirmation, or why it is closed. Null when the form shows. */
	private static function replacement( array $form ) {
		$result = $form['result'];
		if ( $result && 'ok' === $result['status'] && isset( $result['confirmation']['html'] ) ) {
			$copy = empty( $result['copy'] ) ? '' : '<p><button type="button" class="opf-send-copy wp-element-button wp-block-button__link" data-opf-copy="' . esc_attr( $result['copy'] ) . '" hidden>' . esc_html__( 'Send me a copy', 'openforms' ) . '</button></p>';
			return Templates::render(
				'messages',
				array(
					'id'           => esc_attr( $form['dom'] ),
					// The address after the redirect names the copy as it was sent, and only a box
					// that can take the focus gets it.
					'box'          => esc_attr( empty( $result['instance'] ) ? $form['dom'] : $result['instance'] ),
					'title'        => '',
					'errors'       => array(),
					'confirmation' => wp_kses_post( $result['confirmation']['html'] ) . $copy,
					'note'         => '',
				)
			) . self::json( $form, true );
		}
		if ( $form['preview'] ) {
			return null;
		}
		$open = Forms::availability( $form['id'], $form['doc'] );
		if ( $open['open'] ) {
			return null;
		}
		$own = isset( $form['doc']['settings']['limit']['message'] ) ? (string) $form['doc']['settings']['limit']['message'] : '';
		if ( '' === $own ) {
			$reasons = array(
				'early' => __( 'This form is not open yet.', 'openforms' ),
				'late'  => __( 'The time to send this form has passed.', 'openforms' ),
				'full'  => __( 'All places are taken.', 'openforms' ),
			);
			$own     = isset( $reasons[ $open['reason'] ] ) ? $reasons[ $open['reason'] ] : __( 'This form is closed.', 'openforms' );
		}
		return '<div class="opf-notice">' . wp_kses_post( wpautop( $own ) ) . '</div>';
	}

	private static function piece( array $form, $inner ) {
		return '<div class="' . esc_attr( 'opf opf-piece ' . $form['class'] ) . '" data-opf-form="' . esc_attr( $form['dom'] ) . '"' . $form['wrapper'] . '>' . $inner . '</div>';
	}

	private static function attributes( array $form ) {
		// A fragment alone posts to the address the page was read at, and is the same for everyone.
		// The fragment names the messages box, which can take the focus: without JavaScript the browser goes there.
		return ' class="opf-form" method="post" action="#' . esc_attr( $form['dom'] ) . '-opf-messages" data-opf-form="' . esc_attr( $form['dom'] ) . '"'
			. ( in_array( 'file', array_column( $form['doc']['fields'], 'type' ), true ) ? ' enctype="multipart/form-data"' : '' );
	}

	private static function form_tag( array $form ) {
		return '<form id="' . esc_attr( $form['dom'] ) . '"' . self::attributes( $form ) . '>' . self::hidden( $form ) . self::no_script() . '</form>';
	}

	/**
	 * Seen only when the browser dropped our form element inside one of the theme and there is no
	 * script to make another: where the element is kept, a style rule hides this.
	 */
	private static function no_script() {
		return '<noscript class="opf-nojs">' . esc_html__( 'This form cannot be sent here without JavaScript.', 'openforms' ) . '</noscript>';
	}

	private static function hidden( array $form ) {
		$dom    = esc_attr( $form['dom'] );
		$values = array(
			'opf_form'     => $form['id'],
			'opf_lang'     => $form['lang'],
			'opf_source'   => is_singular() ? (int) get_queried_object_id() : 0,
			'opf_instance' => $form['instance'],
			'opf_code'     => self::code(),
		);
		$html   = '';
		foreach ( $values as $name => $value ) {
			$html .= '<input type="hidden" name="' . $name . '" value="' . esc_attr( $value ) . '" form="' . $dom . '">';
		}
		if ( class_exists( Guard::class ) ) {
			// Out of sight even when the style sheet is off.
			$html .= '<p class="opf-trap" aria-hidden="true" style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);margin:0;padding:0">'
				. '<label>' . esc_html__( 'Leave this field empty', 'openforms' )
				. '<input type="text" name="' . esc_attr( Guard::trap( $form['id'] ) ) . '" value="" tabindex="-1" autocomplete="off" data-1p-ignore data-lpignore="true" data-bwignore data-form-type="other" form="' . $dom . '"></label></p>';
		}
		return $html;
	}

	/**
	 * Errors, and the place where the script writes.
	 *
	 * @param array $form        Form.
	 * @param bool  $only_posted Nothing unless there is something to say.
	 */
	private static function messages( array $form, $only_posted = false ) {
		$result = $form['result'];
		$title  = '';
		$errors = array();
		if ( $result && in_array( $result['status'], array( 'invalid', 'error' ), true ) ) {
			$title = isset( $result['message'] ) ? $result['message'] : __( 'Please check the fields marked below.', 'openforms' );
			foreach ( isset( $result['errors'] ) ? $result['errors'] : array() as $key => $error ) {
				if ( ! isset( $form['fields'][ $key ] ) ) {
					continue;
				}
				$field = $form['fields'][ $key ];
				// Composed fields have one id for each part.
				$first = array(
					'name'      => 'first',
					'address'   => 'line1',
					'phone'     => 'number',
					'daterange' => 'from',
				);
				$part  = empty( $error['parts'] ) ? ( isset( $first[ $field['type'] ] ) ? $first[ $field['type'] ] : '' ) : (string) key( $error['parts'] );
				$part  = '' === $part ? '' : '-' . $part;
				// Consent labels carry link syntax, which means nothing in a list.
				$label    = preg_replace( '/\[([^\[\]]+)\]\([^()\s]+\)/', '$1', '' !== $field['label'] ? $field['label'] : $key );
				$errors[] = array(
					'href' => esc_attr( $form['dom'] . '-' . $key . $part ),
					// A label that ends a sentence takes no second mark, a question takes no colon.
					'text' => self::text( ! empty( $error['line'] ) ? $error['message'] : ( preg_match( '/\?\s*$/', $label ) ? trim( $label ) . ' ' . $error['message'] : preg_replace( '/[\s.:]+$/', '', $label ) . ': ' . $error['message'] ) ),
				);
			}
		}
		// What another plugin says about its own boxes: element id => message.
		if ( '' !== $title && ! empty( $result['extra'] ) ) {
			foreach ( (array) $result['extra'] as $id => $message ) {
				$errors[] = array(
					'href' => esc_attr( $id ),
					'text' => self::text( $message ),
				);
			}
		}
		if ( $only_posted && '' === $title ) {
			return '';
		}
		return Templates::render(
			'messages',
			array(
				'id'           => esc_attr( $form['dom'] ),
				'box'          => esc_attr( $form['dom'] ),
				'title'        => self::text( $title ),
				'errors'       => $errors,
				'confirmation' => '',
				'note'         => $form['preview'] ? '<p class="opf-preview-note">' . esc_html__( 'This is a preview. Nothing you send is saved.', 'openforms' ) . '</p>' : '',
			)
		);
	}

	private static function progress( array $form ) {
		$type = $form['doc']['settings']['progress'];
		if ( 'none' === $type || count( $form['pages'] ) < 2 ) {
			return '';
		}
		$titles = array();
		foreach ( $form['pages'] as $i => $page ) {
			$titles[] = self::text( self::page_title( $page, $i + 1 ) );
		}
		return Templates::render(
			'progress',
			array(
				'id'     => esc_attr( $form['dom'] ),
				'type'   => esc_attr( $type ),
				'titles' => $titles,
				'label'  => esc_attr__( 'Progress', 'openforms' ),
			)
		);
	}

	private static function submit( array $form ) {
		$settings = $form['doc']['settings'];
		$copy     = '';
		if ( 'ask' === $settings['copy']['mode'] ) {
			$copy = '<label class="opf-choice opf-copy-ask"><input type="checkbox" name="opf_copy" value="1" form="' . esc_attr( $form['dom'] ) . '"> <span>' . esc_html__( 'Send me a copy of my answers', 'openforms' ) . '</span></label>';
		}
		return Templates::render(
			'submit',
			array(
				'id'         => esc_attr( $form['dom'] ),
				'attributes' => ' data-opf-form="' . esc_attr( $form['dom'] ) . '"',
				'copy'       => $copy,
				'back'       => self::text( $settings['back'] ),
				'next'       => self::text( $settings['next'] ),
				'submit'     => self::text( $settings['submit'] ),
				'icon'       => isset( $form['design']['button_icon'] ) ? Icons::svg( $form['design']['button_icon'] ) : '',
				'icon_first' => isset( $form['design']['button_icon_position'] ) && 'start' === $form['design']['button_icon_position'],
				'pages'      => count( $form['pages'] ) > 1,
			)
		);
	}

	private static function json( array $form, $done = false ) {
		return '<script type="application/json" id="' . esc_attr( $form['dom'] ) . '-data" data-opf-data="' . esc_attr( $form['dom'] ) . '">'
			. wp_json_encode( Page_Data::build( $form, $done ), JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>';
	}
}
