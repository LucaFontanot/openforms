<?php
/**
 * The real form for the editor: what visitors would see, drawn from a document that is not saved yet.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Routes that render without saving. They only read, and only for those who manage forms.
 */
class Preview_Render {

	/** Add hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/** Register the routes. */
	public static function routes() {
		Rest::route( '/admin/render', 'POST', array( __CLASS__, 'render' ), array( __CLASS__, 'may_design' ) );
		Rest::route( '/admin/render/looks', 'POST', array( __CLASS__, 'looks' ), array( __CLASS__, 'may_design' ) );
		Rest::route( '/admin/render/theme', 'GET', array( __CLASS__, 'theme' ), array( __CLASS__, 'may_design' ) );
		Design_Library::routes();
	}

	/** The design of a form or of the whole site. */
	public static function may_design(): bool {
		return current_user_can( 'liberonda_forms_manage_forms' ) || current_user_can( 'liberonda_forms_manage_settings' );
	}

	/**
	 * POST /admin/render with "doc", "template" or "form", and "id" of the form being edited.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error html, class and style of the wrapper.
	 */
	public static function render( $request ) {
		$doc = $request['doc'];
		$id  = (int) $request['id'];
		// Who only sets the design of the site draws the sample, not the forms.
		if ( ( $id || $request['form'] ) && ! current_user_can( 'liberonda_forms_manage_forms' ) ) {
			return Rest::error( 'rest_forbidden', __( 'You cannot see this form.', 'liberonda-forms' ), 403 );
		}
		if ( is_string( $request['template'] ) && '' !== $request['template'] ) {
			$doc = Ready_Forms::doc( $request['template'] );
		} elseif ( $request['form'] ) {
			$id   = (int) $request['form'];
			$form = Forms::get( $id );
			$doc  = $form ? $form['doc'] : null;
		}
		if ( ! is_array( $doc ) ) {
			return Rest::error( 'liberonda_forms_doc', __( 'The form is missing.', 'liberonda-forms' ) );
		}
		$form = $id ? Forms::get( $id ) : null;
		return self::draw( Media_Check::without( Schema::sanitize( $doc ), $form ? $form['doc'] : null ), $id );
	}

	/**
	 * A clean document as the visitor sees it, in the language it is written in.
	 *
	 * @param array $doc Clean document.
	 * @param int   $id  Form, 0 when there is none yet.
	 * @return array
	 */
	private static function draw( array $doc, $id ) {
		$doc['languages']    = array( $doc['language'] );
		$doc['translations'] = array();

		$html = Renderer::form(
			$id,
			array(
				'preview' => $doc,
				// The editor shows every field at once, in whatever way the form opens.
				'whole'   => false,
			)
		);
		// Data and scripts of the page have no use in a drawing, which holds all our styles already.
		$html = preg_replace( '#<(script|noscript)\b[^>]*>.*?</\1>|<link\b[^>]*>#is', '', $html );
		return array( 'html' => $html ) + self::look( $doc['design'] );
	}

	/**
	 * Class and style of the wrapper for one design, laid over that of the site.
	 *
	 * @param array $design Design.
	 * @param bool  $alone  Without the design of the site.
	 * @return array
	 */
	private static function look( array $design, $alone = false ) {
		$all = $alone ? Design::merge( $design ) : Design::merge( (array) Settings::get( 'design' ), $design );
		return Design::attributes( $all ) + array( 'fonts' => Fonts::sheets( Design::expand( $all ) ) );
	}

	/**
	 * POST /admin/render/looks with "designs", a list or a map, and "alone": classes and styles in the same order.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public static function looks( $request ) {
		$out = array();
		foreach ( array_slice( (array) $request['designs'], 0, 100, true ) as $key => $design ) {
			$design      = Media_Check::without( array( 'design' => (array) $design ) )['design'];
			$out[ $key ] = self::look( $design, rest_sanitize_boolean( $request['alone'] ) );
		}
		return array( 'looks' => $out );
	}

	/**
	 * GET /admin/render/theme: the styles of the theme, written for a drawing that stands apart from the page.
	 *
	 * @return array css, faces (font faces, which only work in the page itself), files of the theme, forms (ours, for any form).
	 */
	public static function theme() {
		$css = function_exists( 'wp_get_global_stylesheet' ) ? (string) wp_get_global_stylesheet() : '';
		$css = preg_replace( '/:root\b/', ':host', $css );
		$css = preg_replace( '/(?<![\w.#-])body(?![\w-])/', '.lbf-a-stage', (string) $css );

		$faces = '';
		if ( function_exists( 'wp_print_font_faces' ) ) {
			ob_start();
			wp_print_font_faces();
			$faces = trim( preg_replace( '#</?style[^>]*>#i', '', (string) ob_get_clean() ) );
		}
		$files = array();
		if ( ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() ) {
			$files[] = get_stylesheet_uri();
			if ( is_child_theme() ) {
				array_unshift( $files, get_template_directory_uri() . '/style.css' );
			}
		}
		return array(
			'css'   => $css,
			'faces' => $faces,
			'files' => $files,
			'forms' => Settings::get( 'css' ) ? Style_Parts::urls() : array(),
		);
	}
}
