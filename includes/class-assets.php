<?php
/**
 * Scripts and styles of the public forms: only where a form is printed.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the files and queues what a form needs.
 */
class Assets {

	/** Scripts a field type can ask for. */
	const MODULES = array( 'address', 'phone', 'mask', 'extras', 'prefill', 'counter', 'tooltip', 'upload', 'signature', 'rating', 'slider', 'matrix', 'ranking', 'calc', 'color', 'embed', 'combobox', 'calendar', 'choices', 'typing', 'suggest', 'grow', 'richtext', 'captcha', 'steps', 'one', 'layer', 'payment', 'drafts', 'limits', 'repeater', 'stats' );

	/** Add hooks. */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'early' ) );
		add_action( 'wp_footer', array( Renderer::class, 'footer' ), 5 );
		add_filter( 'template_include', array( Renderer::class, 'at_template' ), PHP_INT_MAX );
		add_action( 'wp_head', array( Renderer::class, 'after_head' ), PHP_INT_MAX );
		add_filter( 'the_content', array( Renderer::class, 'content_run' ), 0 );
		add_filter( 'the_content', array( Renderer::class, 'content_ran' ), PHP_INT_MAX );
	}

	/** Register the files. */
	public static function register() {
		if ( is_readable( LIBERONDA_FORMS_PATH . 'assets/public/form.css' ) ) {
			wp_register_style( 'liberonda_forms', self::url( 'form', 'css' ), array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the address carries it.
			wp_register_style( 'liberonda_forms_design', self::url( 'design', 'css' ), array( 'liberonda_forms' ), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the address carries it.
			Style_Parts::register();
		}
		foreach ( array_merge( array( 'form' ), self::MODULES ) as $name ) {
			$url = self::url( $name );
			if ( $url ) {
				wp_register_script( 'liberonda_forms_' . $name, $url, array(), null, array( 'strategy' => 'defer', 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion, WordPress.Arrays.ArrayDeclarationSpacing
			}
		}
	}

	/**
	 * Address of a public file with its version: the small one when it is up to date.
	 *
	 * @param string $name File name without extension.
	 * @param string $kind js or css.
	 * @return string Empty when there is no such file.
	 */
	public static function url( $name, $kind = 'js' ) {
		$file = 'assets/public/' . $name . '.' . $kind;
		$path = LIBERONDA_FORMS_PATH . $file;
		if ( ! is_readable( $path ) ) {
			return '';
		}
		$small = 'assets/public/' . $name . '.min.' . $kind;
		if ( ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) && is_readable( LIBERONDA_FORMS_PATH . $small ) && filemtime( LIBERONDA_FORMS_PATH . $small ) >= filemtime( $path ) ) {
			$file = $small;
			$path = LIBERONDA_FORMS_PATH . $small;
		}
		return add_query_arg( 'ver', LIBERONDA_FORMS_VERSION . '.' . filemtime( $path ), LIBERONDA_FORMS_URL . $file );
	}

	/** In the head already when the page itself holds a form, so that nothing jumps. */
	public static function early() {
		$post = is_singular() ? get_post() : null;
		if ( $post && ( false !== strpos( $post->post_content, '<!-- wp:liberonda-forms/' ) || false !== strpos( $post->post_content, '[liberonda_forms' ) ) ) {
			self::style();
			if ( preg_match( '/<!-- wp:liberonda-forms\/entries|\[liberonda_forms_(entries|login)/', $post->post_content ) ) {
				Style_Parts::enqueue( array( 'after' ) );
			}
			// The looks of the forms named there too. A block with a look of its own adds it later.
			preg_match_all( '/"formId":(\d+)|\[liberonda_forms\w*[^\]]*?\b(?:id|form)="?(\d+)/', $post->post_content, $found, PREG_SET_ORDER );
			foreach ( array_slice( $found, 0, 20 ) as $match ) {
				$id  = (int) end( $match );
				$doc = Forms::published( $id );
				if ( $doc ) {
					Renderer::sheets( $id, $doc, Design::merge( (array) Settings::get( 'design' ), (array) $doc['design'] ) );
				}
			}
		}
	}

	/**
	 * Queue what these fields need.
	 *
	 * @param array $fields Fields of a form.
	 */
	public static function need( array $fields ) {
		self::style();
		wp_enqueue_script( 'liberonda_forms_form' );
		foreach ( Repeater\Rows::flat( $fields ) as $field ) {
			$type = Fields::get( $field['type'] );
			foreach ( $type ? $type->scripts( $field ) : array() as $name ) {
				self::enqueue( $name );
			}
			if ( ! empty( $field['prefill'] ) || Start_Values::templates( $field ) ) {
				wp_enqueue_script( 'liberonda_forms_prefill' );
			}
			if ( $type && self::counted( $type, $field ) ) {
				wp_enqueue_script( 'liberonda_forms_counter' );
			}
		}
	}

	/** A script of ours by name, or one of another plugin by handle or address. */
	private static function enqueue( $name ) {
		if ( ! is_string( $name ) || '' === $name ) {
			return;
		}
		if ( wp_script_is( 'liberonda_forms_' . $name, 'registered' ) ) {
			wp_enqueue_script( 'liberonda_forms_' . $name );
		} elseif ( wp_script_is( $name, 'registered' ) ) {
			wp_enqueue_script( $name );
		} elseif ( preg_match( '#^(https?:)?//#', $name ) ) {
			// The address carries its own version, if it has one.
			wp_enqueue_script( 'liberonda_forms_ext_' . md5( $name ), $name, array( 'liberonda_forms_form' ), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}
	}

	/**
	 * Whether a field shows how many characters are left.
	 *
	 * @param Fields\Field $type  Type.
	 * @param array        $field Field.
	 */
	public static function counted( $type, array $field ) {
		return in_array( $field['type'], array( 'text', 'textarea', 'richtext' ), true ) && ( $type->number_setting( $field, 'maxlength', 0 ) > 0 || $type->number_setting( $field, 'max_words', 0 ) > 0 );
	}

	/**
	 * With the style sheet switched off, the one rule that is behaviour: printed once.
	 *
	 * @return string
	 */
	public static function inline() {
		// With every form, not once: the one that had it may be thrown away.
		if ( Settings::get( 'css' ) ) {
			return '';
		}
		// The second rule keeps the trap out of sight where a content security policy drops style attributes.
		if ( ! wp_style_is( 'liberonda_forms_bare', 'registered' ) ) {
			wp_register_style( 'liberonda_forms_bare', false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- No file.
			wp_add_inline_style( 'liberonda_forms_bare', '.lbf [hidden],.liberonda_forms[hidden],.lbf-form>.lbf-nojs{display:none!important}.lbf-trap{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}' );
		}
		return self::tag( 'liberonda_forms_bare' );
	}

	/**
	 * Registers CSS that has no file and queues it.
	 *
	 * @param string $handle Handle.
	 * @param string $css    CSS.
	 */
	public static function inline_style( $handle, $css ) {
		if ( ! wp_style_is( $handle, 'registered' ) ) {
			wp_register_style( $handle, false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- No file.
			wp_add_inline_style( $handle, $css );
		}
		wp_enqueue_style( $handle );
	}

	/**
	 * The tag WordPress writes for one style, where nothing prints the queue: a page of the plugin
	 * with no wp_head(), or a form that arrives after it.
	 *
	 * @param string $handle Handle.
	 * @param string $url    Address, for a handle not yet registered.
	 * @return string
	 */
	public static function tag( $handle, $url = false ): string {
		if ( ! wp_style_is( $handle, 'registered' ) ) {
			wp_register_style( $handle, $url, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- The address carries it.
		}
		ob_start();
		wp_styles()->do_item( $handle );
		return ob_get_clean();
	}

	/** Queue every style, for the editors in which forms come and go. */
	public static function every_style() {
		Style_Parts::enqueue( array_merge( Style_Parts::ORDER, array( 'design' ) ) );
	}

	/** Queue the style sheet, unless it is switched off. */
	public static function style() {
		if ( Settings::get( 'css' ) ) {
			wp_enqueue_style( 'liberonda_forms' );
		}
	}
}
