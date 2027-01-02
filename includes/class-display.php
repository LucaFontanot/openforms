<?php
/**
 * The ways a form shows: one question at a time, over the page, with steps and a last look.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Display\Layers;
use Liberonda\Forms\Display\Options;
use Liberonda\Forms\Display\Places;
use Liberonda\Forms\Display\Sample;
use Liberonda\Forms\Display\Screen;
use Liberonda\Forms\Display\Window;

defined( 'ABSPATH' ) || exit;

/**
 * Joins the parts in includes/display. Nothing here changes what is received or stored: a form is
 * the same form in every way it shows.
 */
class Display {

	/** Add hooks. */
	public static function init() {
		Form_Parts::add( 'display', array( Options::class, 'clean' ), array( Options::class, 'texts' ) );
		Layers::init();
		add_action( 'init', array( self::class, 'register' ), 6 );
		add_action( 'template_redirect', array( Window::class, 'show' ), 20 );
		add_filter( 'liberonda_forms_form_html', array( Screen::class, 'markup' ), 1, 2 );
		add_filter( 'template_include', array( Screen::class, 'template' ), PHP_INT_MAX - 1 );
	}

	/** The style of the layers, which comes without the styles of the forms. Assets has the scripts. */
	public static function register() {
		$url = Assets::url( 'layer', 'css' );
		if ( $url ) {
			// Also when the owner writes all the styles: without these rules nothing opens or closes.
			wp_register_style( 'liberonda_forms_layer', $url, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the address carries it.
		}
	}

	/**
	 * The document of a form that is about to be printed whole.
	 *
	 * @param int   $id  Form.
	 * @param array $doc Document in the language of the page.
	 * @return array
	 */
	public static function prepare( $id, array $doc ): array {
		return Screen::prepare( $id, $doc );
	}

	/** Names in Style_Parts of what a form needs. */
	public static function styles( array $doc ): array {
		return Screen::parts( $doc );
	}

	/** A button that opens a form: see Layers::button(). */
	public static function button( $id, $way = '', $text = '', $class = '', $draft = false ): string {
		return Layers::button( (int) $id, (string) $way, (string) $text, (string) $class, (bool) $draft );
	}

	/** What a button of a page can open: value => name. */
	public static function ways(): array {
		return array(
			'popup'  => __( 'A button that opens a pop-up', 'liberonda-forms' ),
			'slide'  => __( 'A button that opens a box in the corner', 'liberonda-forms' ),
			'panel'  => __( 'A button that opens a side panel', 'liberonda-forms' ),
			'screen' => __( 'A button that opens the whole screen', 'liberonda-forms' ),
			'bar'    => __( 'A button that opens a bar', 'liberonda-forms' ),
		);
	}

	/**
	 * What may be wrong with the way a form shows.
	 *
	 * @param array    $doc Clean document.
	 * @param callable $add Gets level, code, message, field.
	 */
	public static function issues( array $doc, callable $add ) {
		$part = Options::of( $doc );
		if ( 'none' === $part['layer']['way'] ) {
			return;
		}
		if ( 'some' === $part['where']['pages'] && ! Places::complete( $part['where']['only'] ) ) {
			$add( 'warning', 'display_nowhere', __( 'The form opens only on some pages, and no page is chosen yet.', 'liberonda-forms' ) );
		}
		if ( ( $part['opens']['click'] && '' === $part['opens']['click_what'] ) || ( $part['opens']['seen'] && '' === $part['opens']['seen_what'] ) ) {
			$add( 'warning', 'display_selector', __( 'The form opens with a part of the page that is not written yet.', 'liberonda-forms' ) );
		}
	}

	/** The page the panel shows while a layer is being set. */
	public static function preview( $id, array $doc ) {
		Sample::show( $id, $doc );
	}

	/** Categories, tags and the like to choose from, with the name of their kind. */
	private static function terms(): array {
		$out = array();
		foreach ( get_taxonomies( array( 'public' => true, 'show_ui' => true ), 'objects' ) as $tax ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			$found = get_terms(
				array(
					'taxonomy'   => $tax->name,
					'hide_empty' => false,
					'number'     => 100,
				)
			);
			foreach ( is_array( $found ) ? $found : array() as $term ) {
				$out[] = array( (string) $term->term_id, $tax->labels->singular_name . ': ' . wp_specialchars_decode( $term->name ) );
			}
		}
		return $out;
	}

	/** What the screen of the panel offers to choose from. */
	public static function panel_data(): array {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name ) {
				$types[] = array( $type->name, $type->labels->name );
			}
		}
		return array(
			'types'    => $types,
			'terms'    => self::terms(),
			'page'     => Window::url( 0 ),
			'defaults' => Options::clean( array() ),
		);
	}
}
