<?php
/**
 * Public values of a form for the paragraph, heading and button blocks.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Block bindings source "liberonda-forms/form" with the keys title, left and status.
 */
class Bindings {

	/** Add hooks. */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/** Register the source. */
	public static function register() {
		if ( ! function_exists( 'register_block_bindings_source' ) ) {
			return;
		}
		register_block_bindings_source(
			'liberonda-forms/form',
			array(
				'label'              => __( 'Form', 'liberonda-forms' ),
				'get_value_callback' => array( __CLASS__, 'value' ),
				'uses_context'       => array( 'liberonda-forms/formId' ),
			)
		);
	}

	/**
	 * One value.
	 *
	 * @param array     $args      formId and key (title, left, status).
	 * @param \WP_Block $block     Bound block.
	 * @param string    $attribute Bound attribute of the block.
	 * @return string|null Null keeps the text written in the block.
	 */
	public static function value( $args, $block = null, $attribute = 'content' ) {
		$id = isset( $args['formId'] ) ? absint( $args['formId'] ) : 0;
		if ( ! $id && $block && ! empty( $block->context['liberonda-forms/formId'] ) ) {
			$id = absint( $block->context['liberonda-forms/formId'] );
		}
		$doc = $id ? Forms::published( $id ) : null;
		if ( ! $doc ) {
			return null;
		}
		$key  = isset( $args['key'] ) ? $args['key'] : 'title';
		$lang = Languages::pick( $doc, Languages::current() );
		return Languages::in(
			$lang,
			static function () use ( $id, $doc, $key, $lang, $attribute ) {
				if ( 'title' === $key ) {
					$local = Schema::localize( $doc, $lang );
					// WordPress escapes what goes in an attribute by itself, so an entity would show as typed.
					if ( ! in_array( $attribute, array( 'content', 'text' ), true ) ) {
						return str_replace( array( '[', ']' ), array( '(', ')' ), $local['title'] );
					}
					return Seal::html( Renderer::text( $local['title'] ) );
				}
				$open = Forms::availability( $id, $doc );
				if ( 'left' === $key ) {
					return null === $open['left'] ? null : esc_html( number_format_i18n( $open['left'] ) );
				}
				if ( 'status' === $key ) {
					return esc_html( $open['open'] ? __( 'Open', 'liberonda-forms' ) : __( 'Closed', 'liberonda-forms' ) );
				}
				return null;
			}
		);
	}
}
