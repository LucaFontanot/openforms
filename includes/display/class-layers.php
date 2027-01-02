<?php
/**
 * Forms that open over or beside the page.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Display;

use Liberonda\Forms\Forms;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Renderer;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Seal;
use Liberonda\Forms\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * The form is printed at the end of the page inside <noscript>. With JavaScript it is only text
 * until somebody opens it, and its scripts and styles are not loaded before; without JavaScript it
 * is a normal form, and the links that open it lead there.
 */
class Layers {

	/** Ids of the forms that open by themselves or with a button, kept to ask nothing on other pages. */
	const LIST = 'liberonda_forms_layers';

	/** Form id => the page has a link, a button or a block for it. */
	private static $asked = array();

	/** Add hooks. */
	public static function init() {
		foreach ( array( 'the_content', 'widget_text_content', 'widget_block_content', 'wp_nav_menu', 'render_block_core/navigation', 'render_block_core/buttons', 'render_block_core/template-part' ) as $hook ) {
			add_filter( $hook, array( self::class, 'look' ), 999 );
		}
		add_action( 'wp_footer', array( self::class, 'footer' ), 3 );
		foreach ( array( 'liberonda_forms_form_published', 'liberonda_forms_form_status_changed', 'liberonda_forms_form_deleted' ) as $hook ) {
			add_action( $hook, array( self::class, 'forget' ) );
		}
	}

	/** A form changed: the list is made again when it is next needed. */
	public static function forget() {
		delete_option( self::LIST );
	}

	/** Remembers the forms that a text of the page links to: #lbf-open-12, or the class lbf-open-12. */
	public static function look( $html ) {
		if ( is_string( $html ) && false !== strpos( $html, 'lbf-open' ) && preg_match_all( '/(?<=[#"\'\s])lbf-open-(\d{1,10})(?![\w-])/', $html, $found ) ) {
			foreach ( $found[1] as $id ) {
				self::$asked[ (int) $id ] = true;
			}
		}
		return $html;
	}

	/**
	 * A button that opens a form.
	 *
	 * @param int    $id    Form.
	 * @param string $way   One of Options::WAYS, '' for the one chosen in the form.
	 * @param string $text  Text of the button.
	 * @param string $class Classes of the box around it.
	 * @param bool   $draft The working copy will do: the block editor is asking.
	 * @return string
	 */
	public static function button( $id, $way = '', $text = '', $class = '', $draft = false ): string {
		$doc = Forms::published( $id );
		if ( ! $doc && $draft && current_user_can( 'liberonda_forms_manage_forms' ) ) {
			$form = Forms::get( $id );
			$doc  = $form ? $form['doc'] : null;
		}
		if ( ! $doc || is_feed() || doing_filter( 'get_the_excerpt' ) ) {
			return '';
		}
		self::$asked[ $id ] = true;
		$lang               = Languages::pick( $doc, Languages::current() );
		if ( '' === $text ) {
			$part = Options::of( Schema::localize( $doc, $lang ) );
			$text = $part['button_text'];
		}
		if ( '' === $text ) {
			$text = Languages::in(
				$lang,
				static function () {
					return __( 'Open the form', 'liberonda-forms' );
				}
			);
		}
		$names = implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', 'lbf-open-box ' . $class, -1, PREG_SPLIT_NO_EMPTY ) ) );
		return Seal::html(
			'<p class="' . esc_attr( $names ) . '"><a class="wp-element-button wp-block-button__link lbf-open" href="#lbf-open-' . (int) $id . '"'
			. ( in_array( $way, Options::WAYS, true ) && 'none' !== $way ? ' data-lbf-way="' . esc_attr( $way ) . '"' : '' ) . '>' . Renderer::text( $text ) . '</a></p>'
		);
	}

	/** Published forms that have a way of their own to open. */
	private static function everywhere() {
		$list = get_option( self::LIST );
		if ( ! is_array( $list ) ) {
			$list = array();
			foreach ( Forms::all( array( 'status' => 'published' ) ) as $form ) {
				$doc  = Forms::published( $form['id'] );
				$part = $doc ? Options::of( $doc ) : null;
				if ( $part && 'none' !== $part['layer']['way'] && 'links' !== $part['where']['pages'] ) {
					$list[] = (int) $form['id'];
				}
			}
			update_option( self::LIST, $list, true );
		}
		return $list;
	}

	/** Prints the layers of this page. */
	public static function footer() {
		$out = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only what is shown.
		$quiet = isset( $_GET['liberonda_forms_preview'] ) || isset( $_GET['elementor-preview'] );
		$ids   = array_keys( self::$asked );
		foreach ( $quiet ? array() : self::everywhere() as $id ) {
			$ids[] = $id;
		}
		foreach ( array_slice( array_unique( $ids ), 0, 20 ) as $id ) {
			$doc = Forms::published( $id );
			if ( ! $doc ) {
				continue;
			}
			$part  = Options::of( $doc );
			$comes = 'none' !== $part['layer']['way'] && in_array( $id, $quiet ? array() : self::everywhere(), true ) && Places::here( $part['where'] ) && Forms::availability( $id, $doc )['open'];
			if ( $comes || isset( self::$asked[ $id ] ) ) {
				$out[] = self::one( $id, $doc, $comes );
			}
		}
		self::$asked = array();
		self::write( array_filter( $out ) );
	}

	/** The markup and data of one layer. $comes: it may open by itself, or have a button. */
	private static function one( $id, array $doc, $comes, array $args = array() ) {
		$lang = Languages::pick( $doc, Languages::current() );
		$doc  = Schema::localize( $doc, $lang );
		$part = Options::of( $doc );
		$way  = 'none' === $part['layer']['way'] ? 'popup' : $part['layer']['way'];
		$need = Needs::collect(
			static function () use ( $id, $args ) {
				return Renderer::form( $id, $args );
			}
		);
		if ( '' === $need['html'] ) {
			return null;
		}
		$layer = array( 'way' => $way ) + $part['layer'];
		$name  = '' !== $part['layer_title'] ? $part['layer_title'] : $doc['title'];
		return Languages::in(
			$lang,
			static function () use ( $id, $doc, $part, $layer, $name, $need, $comes ) {
				$look = Look::of( $doc );
				$text = '' !== $part['button_text'] ? $part['button_text'] : __( 'Open the form', 'liberonda-forms' );
				$html = Templates::render(
					'layer',
					array(
						'id'      => (int) $id,
						'class'   => esc_attr( trim( $look['class'] . ( 'one' === $part['mode'] ? ' lbf-layer-one' : '' ) . ( Screen::questions( $doc ) > 2 ? '' : ' lbf-layer-short' ) ) ),
						'style'   => '' === $look['style'] ? '' : ' style="' . esc_attr( $look['style'] ) . '"',
						'name'    => esc_attr( $name ),
						'title'   => Renderer::text( $part['layer_title'] ),
						'message' => wp_kses_post( wpautop( $part['layer_message'] ) ),
						'picture' => $layer['picture'] && 'bar' !== $layer['way'] ? wp_get_attachment_image( $layer['picture'], 'large', false, array( 'alt' => '' ) ) : '',
						'side'    => esc_attr( $layer['side'] ),
						'text'    => Renderer::text( $text ),
						'strip'   => Renderer::text( $name ),
						'button'  => $comes && $layer['button'] ? esc_attr( $layer['button_at'] ) : '',
						'icon'    => \Liberonda\Forms\Icons::svg( $layer['button_icon'] ),
						'form'    => (string) preg_replace( '#<noscript\b[^>]*>.*?</noscript>#is', '', $need['html'] ),
					)
				);
				return array(
					'html' => Seal::html( $html ),
					'data' => array(
						'id'      => (int) $id,
						'way'     => $layer['way'],
						'place'   => $layer['place'],
						'size'    => $layer['size'],
						'enter'   => $layer['enter'],
						'veil'    => $layer['veil'],
						'outside' => $layer['outside'],
						'scripts' => $need['scripts'],
						'styles'  => $need['styles'],
					) + ( $comes ? Rules::of( $part ) : array() ),
				);
			}
		);
	}

	private static function write( array $layers, $now = false ) {
		if ( ! $layers ) {
			return;
		}
		wp_enqueue_script( 'liberonda_forms_layer' );
		wp_enqueue_style( 'liberonda_forms_layer' );
		$data = array_column( $layers, 'data' );
		echo implode( '', array_column( $layers, 'html' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the templates and the renderer.
			. wp_get_inline_script_tag( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with tags encoded.
				wp_json_encode( $now ? array_merge( array( 'now' => true ), $data[0] ) : $data, JSON_HEX_TAG | JSON_HEX_AMP ),
				array(
					'type' => 'application/json',
					'id'   => 'lbf-layers',
				)
			);
	}

	/**
	 * One layer of a form that is not stored, open at once: for the panel.
	 *
	 * @param int   $id  Form.
	 * @param array $doc Clean document.
	 */
	public static function preview( $id, array $doc ) {
		$one = self::one( $id, $doc, true, array( 'preview' => $doc ) );
		if ( $one ) {
			self::write( array( $one ), true );
		}
	}
}
