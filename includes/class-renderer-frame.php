<?php
/**
 * What surrounds the fields: form element, messages, progress, buttons and page data.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Spam\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Part of Renderer.
 */
trait Renderer_Frame {

	/** Whether the page shows what comes after sending this copy. */
	private static function was_sent( array $form ) {
		return $form['result'] && 'ok' === $form['result']['status'] && isset( $form['result']['confirmation']['html'] );
	}

	/** What takes the place of the form: the confirmation, or why it is closed. Null when the form shows. */
	private static function replacement( array $form ) {
		$result = $form['result'];
		if ( self::was_sent( $form ) ) {
			$copy = empty( $result['copy'] ) ? '' : '<p><button type="button" class="lbf-send-copy wp-element-button wp-block-button__link" data-lbf-copy="' . esc_attr( $result['copy'] ) . '" hidden>' . esc_html__( 'Send me a copy', 'liberonda-forms' ) . '</button></p>';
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
		return $form['preview'] ? null : Restrictions::replace( $form );
	}

	private static function piece( array $form, $inner ) {
		return '<div class="' . esc_attr( 'lbf lbf-piece ' . $form['class'] ) . '" data-lbf-form="' . esc_attr( $form['dom'] ) . '"' . $form['wrapper'] . '>' . $inner . '</div>';
	}

	private static function attributes( array $form ) {
		// A fragment alone posts to the address the page was read at, and is the same for everyone.
		// The fragment names the messages box, which can take the focus: without JavaScript the browser goes there.
		return ' class="lbf-form" method="post" action="#' . esc_attr( $form['dom'] ) . '-lbf-messages" data-lbf-form="' . esc_attr( $form['dom'] ) . '"'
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
		return '<noscript class="lbf-nojs">' . esc_html__( 'This form cannot be sent here without JavaScript.', 'liberonda-forms' ) . '</noscript>';
	}

	private static function hidden( array $form ) {
		$dom    = esc_attr( $form['dom'] );
		$values = array(
			'liberonda_forms_form'     => $form['id'],
			'liberonda_forms_lang'     => $form['lang'],
			'liberonda_forms_source'   => is_singular() ? (int) get_queried_object_id() : 0,
			'liberonda_forms_instance' => $form['instance'],
			'liberonda_forms_code'     => self::code(),
		) + Restrictions::inputs( $form );
		$html   = '';
		foreach ( $values as $name => $value ) {
			$html .= '<input type="hidden" name="' . $name . '" value="' . esc_attr( $value ) . '" form="' . $dom . '">';
		}
		if ( class_exists( Guard::class ) ) {
			// Out of sight even when the style sheet is off.
			$html .= '<p class="lbf-trap" aria-hidden="true" style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);margin:0;padding:0">'
				. '<label>' . esc_html__( 'Leave this field empty', 'liberonda-forms' )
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
			$title = isset( $result['message'] ) ? $result['message'] : __( 'Please check the fields marked below.', 'liberonda-forms' );
			foreach ( isset( $result['errors'] ) ? $result['errors'] : array() as $key => $error ) {
				$found = self::wrong_field( $form, $key );
				if ( ! $found ) {
					continue;
				}
				list( $field, $end ) = $found;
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
					'href' => esc_attr( $form['dom'] . '-' . $end . $part ),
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
		$above = Restrictions::above( $form );
		if ( $only_posted && '' === $title ) {
			return $above;
		}
		return $above . Templates::render(
			'messages',
			array(
				'id'           => esc_attr( $form['dom'] ),
				'box'          => esc_attr( $form['dom'] ),
				'title'        => self::text( $title ),
				'errors'       => $errors,
				'confirmation' => '',
				'note'         => $form['preview'] ? '<p class="lbf-preview-note">' . esc_html__( 'This is a preview. Nothing you send is saved.', 'liberonda-forms' ) . '</p>' : Drafts::note( $form ),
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
				'label'  => esc_attr__( 'Progress', 'liberonda-forms' ),
			)
		);
	}

	private static function submit( array $form ) {
		$settings = $form['doc']['settings'];
		$copy     = '';
		if ( 'ask' === $settings['copy']['mode'] ) {
			$copy = '<label class="lbf-choice lbf-copy-ask"><input type="checkbox" name="liberonda_forms_copy" value="1" form="' . esc_attr( $form['dom'] ) . '"> <span>' . esc_html__( 'Send me a copy of my answers', 'liberonda-forms' ) . '</span></label>';
		}
		return Templates::render(
			'submit',
			array(
				'id'         => esc_attr( $form['dom'] ),
				'attributes' => ' data-lbf-form="' . esc_attr( $form['dom'] ) . '"',
				'copy'       => $copy,
				'back'       => self::text( $settings['back'] ),
				'next'       => self::text( $settings['next'] ),
				'submit'     => self::text( $settings['submit'] ),
				'icon'       => isset( $form['design']['button_icon'] ) ? Icons::svg( $form['design']['button_icon'] ) : '',
				'icon_first' => isset( $form['design']['button_icon_position'] ) && 'start' === $form['design']['button_icon_position'],
				'pages'      => count( $form['pages'] ) > 1,
			)
		) . Drafts::after_buttons( $form );
	}

	private static function json( array $form, $done = false ) {
		// With "<" and "&" as escapes, no text of the form can close the tag.
		return wp_get_inline_script_tag(
			wp_json_encode( Page_Data::build( $form, $done ), JSON_HEX_TAG | JSON_HEX_AMP ),
			array(
				'type'          => 'application/json',
				'id'            => $form['dom'] . '-data',
				'data-lbf-data' => $form['dom'],
			)
		);
	}
}
