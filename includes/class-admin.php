<?php
/**
 * The administration screens.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Menu, root element and data of the panel. The screens themselves are built in the browser.
 */
class Admin {

	/** Hook suffixes of the plugin's screens. */
	private static $hooks = array();

	/** Add hooks. */
	public static function init() {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'admin_body_class', array( self::class, 'body_class' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LIBERONDA_FORMS_FILE ), array( self::class, 'links' ) );
	}

	/** "Forms" beside the plugin in the list of plugins. */
	public static function links( $links ) {
		if ( current_user_can( 'liberonda_forms_manage_forms' ) || current_user_can( 'liberonda_forms_translate_forms' ) ) {
			array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=liberonda-forms' ) ), esc_html__( 'Forms', 'liberonda-forms' ) ) );
		}
		return $links;
	}

	/** Slug => title and capability of each screen. */
	private static function screens() {
		return array(
			// Someone who may only translate gets this screen too, as a list of forms to translate.
			'liberonda-forms'          => array( __( 'Forms', 'liberonda-forms' ), current_user_can( 'liberonda_forms_manage_forms' ) ? 'liberonda_forms_manage_forms' : 'liberonda_forms_translate_forms' ),
			'liberonda-forms-entries'  => array( __( 'Entries', 'liberonda-forms' ), 'liberonda_forms_read_entries' ),
			'liberonda-forms-statistics' => array( __( 'Statistics', 'liberonda-forms' ), 'liberonda_forms_read_entries' ),
			'liberonda-forms-payments' => array( __( 'Payments', 'liberonda-forms' ), 'liberonda_forms_read_entries' ),
			'liberonda-forms-integrations' => array( __( 'Integrations', 'liberonda-forms' ), 'liberonda_forms_manage_settings' ),
			'liberonda-forms-mail'     => array( __( 'Mail log', 'liberonda-forms' ), 'liberonda_forms_manage_settings' ),
			'liberonda-forms-settings' => array( __( 'Settings', 'liberonda-forms' ), 'liberonda_forms_manage_settings' ),
		);
	}

	/** Register the menu, with the number of entries waiting in quarantine. */
	public static function menu() {
		$bubble = self::bubble();
		// Someone who may only read entries gets the menu opening on them.
		$first = current_user_can( 'liberonda_forms_manage_forms' ) || current_user_can( 'liberonda_forms_translate_forms' ) ? 'liberonda-forms' : ( current_user_can( 'liberonda_forms_read_entries' ) ? 'liberonda-forms-entries' : 'liberonda-forms-settings' );
		$all   = self::screens();

		add_menu_page( 'Liberonda Forms', 'Liberonda Forms' . $bubble, $all[ $first ][1], $first, array( self::class, 'page' ), self::icon(), 58 );
		foreach ( $all as $slug => $screen ) {
			$label         = 'liberonda-forms-entries' === $slug ? $screen[0] . $bubble : $screen[0];
			self::$hooks[] = add_submenu_page( $first, $screen[0], $label, $screen[1], $slug, array( self::class, 'page' ) );
		}
		self::$hooks = array_filter( self::$hooks );
	}

	private static function bubble() {
		if ( ! current_user_can( 'liberonda_forms_read_entries' ) || ! class_exists( __NAMESPACE__ . '\\Entries' ) ) {
			return '';
		}
		$counts = Entries::counts();
		$n      = isset( $counts['quarantine'] ) ? (int) $counts['quarantine'] : 0;
		if ( ! $n ) {
			return '';
		}
		/* translators: %s: number of entries waiting in quarantine. */
		$label = sprintf( _n( '%s entry in quarantine', '%s entries in quarantine', $n, 'liberonda-forms' ), number_format_i18n( $n ) );
		return sprintf( ' <span class="awaiting-mod"><span aria-hidden="true">%1$s</span><span class="screen-reader-text">%2$s</span></span>', esc_html( number_format_i18n( $n ) ), esc_html( $label ) );
	}

	private static function icon() {
		// The colour is replaced by the admin's own, as for every menu icon.
		return 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M4 1h12a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2zm1 4v2h10V5zm0 4v2h10V9zm0 4v2h6v-2z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the format WordPress asks for.
	}

	private static function current() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only says which screen is open.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return array_key_exists( $page, self::screens() ) ? $page : '';
	}

	/** Class on the body of the plugin's screens only. */
	public static function body_class( $classes ) {
		return self::current() ? $classes . ' lbf-screen ' : $classes;
	}

	/** The element the interface is drawn into. */
	public static function page() {
		printf(
			'<div id="lbf-app" class="lbf-a-app"><noscript><p>%s</p></noscript></div>',
			esc_html__( 'Liberonda Forms needs JavaScript on this screen. Your forms keep working for visitors without it.', 'liberonda-forms' )
		);
	}

	/** Script, style and data, on the plugin's screens only. */
	public static function assets( $hook ) {
		if ( ! in_array( $hook, self::$hooks, true ) ) {
			return;
		}
		$base = LIBERONDA_FORMS_URL . 'assets/admin/';
		$dir  = LIBERONDA_FORMS_PATH . 'assets/admin/';
		$ver  = static function ( $file ) use ( $dir ) {
			return file_exists( $dir . $file ) ? (string) filemtime( $dir . $file ) : '1';
		};
		// Pictures of choices, backgrounds and e-mails come from the media library.
		if ( current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}
		wp_enqueue_style( 'liberonda_forms_admin', $base . 'style.css', array(), $ver( 'style.css' ) );
		wp_enqueue_script( 'liberonda_forms_admin', $base . 'app.js', array( 'wp-element', 'wp-i18n', 'wp-api-fetch', 'wp-a11y' ), $ver( 'app.js' ), true );
		wp_set_script_translations( 'liberonda_forms_admin', 'liberonda-forms', LIBERONDA_FORMS_PATH . 'languages' );
		wp_add_inline_script( 'liberonda_forms_admin', 'window.liberondaFormsAdmin = ' . wp_json_encode( self::data(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/** What the interface knows before it asks the server anything. */
	public static function data() {
		$user = wp_get_current_user();
		$caps = array();
		foreach ( array( 'manage_forms' => 'liberonda_forms_manage_forms', 'read_entries' => 'liberonda_forms_read_entries', 'manage_settings' => 'liberonda_forms_manage_settings', 'translate_forms' => 'liberonda_forms_translate_forms', 'refund_payments' => 'liberonda_forms_refund_payments' ) as $name => $cap ) {
			$caps[ $name ] = current_user_can( $cap );
		}
		// For the button that makes a draft page with a form in it.
		$caps['edit_pages'] = current_user_can( 'edit_pages' );
		// CSS written by hand.
		$caps['unfiltered_html'] = Custom_Css::allowed();
		$pages = array();
		foreach ( get_pages( array( 'number' => 300 ) ) as $page ) {
			$pages[] = array(
				'id'    => $page->ID,
				'title' => wp_specialchars_decode( '' !== $page->post_title ? $page->post_title : '#' . $page->ID ),
			);
		}
		return array(
			'page'          => self::current(),
			'version'       => defined( 'LIBERONDA_FORMS_VERSION' ) ? LIBERONDA_FORMS_VERSION : '',
			'rest'          => esc_url_raw( rest_url() ),
			'nonce'         => wp_create_nonce( 'wp_rest' ),
			'user'          => array(
				'id'    => $user->ID,
				'name'  => $user->display_name,
				'email' => $user->user_email,
			),
			'can'           => $caps,
			// The design of the whole site, under the live preview of a form's own.
			'design'        => (object) ( class_exists( __NAMESPACE__ . '\\Settings' ) ? Settings::get()['design'] : array() ),
			'design_tokens'  => Design::tokens(),
			'design_presets' => Design::presets(),
			'languages'     => (object) ( class_exists( __NAMESPACE__ . '\\Languages' ) ? Languages::site() : array() ),
			'site_language' => get_locale(),
			// Where the plugin's own texts are not in English.
			'built_in'      => class_exists( __NAMESPACE__ . '\\Languages' ) ? Languages::built_in() : array(),
			'field_types'   => self::field_types(),
			'pages'         => $pages,
			'preview'       => add_query_arg( '_wpnonce', wp_create_nonce( 'liberonda_forms_preview' ), home_url( '/' ) ),
			'export'        => add_query_arg(
				array(
					'action'   => 'liberonda_forms_export',
					'_wpnonce' => wp_create_nonce( 'liberonda_forms_export' ),
				),
				admin_url( 'admin-post.php' )
			),
			'urls'          => array(
				'admin' => admin_url(),
				'home'  => home_url( '/' ),
			),
			'locale'        => get_user_locale(),
			'zone'          => wp_timezone_string(),
			'first_day'     => (int) get_option( 'start_of_week' ),
			'modules'       => (object) self::modules(),
		);
	}

	/** What each module gives the interface: module => its panel_data(). */
	private static function modules() {
		$out = array();
		foreach ( Plugin::MODULES as $module ) {
			$class = __NAMESPACE__ . '\\' . $module;
			if ( class_exists( $class ) && method_exists( $class, 'panel_data' ) ) {
				$parts                                             = explode( '\\', $module );
				$out[ strtolower( end( $parts ) ) ] = call_user_func( array( $class, 'panel_data' ) );
			}
		}
		return $out;
	}

	private static function field_types() {
		$out = array();
		if ( ! class_exists( __NAMESPACE__ . '\\Fields' ) ) {
			return $out;
		}
		foreach ( Fields::all() as $field ) {
			$out[] = array(
				'type'        => $field->type(),
				'name'        => $field->name(),
				'group'       => $field->group(),
				'icon'        => $field->icon(),
				'is_input'    => $field->is_input(),
				'is_group'    => $field->is_group(),
				'has_options' => $field->has_options(),
				'parts'       => (object) $field->parts(),
				'boxes'       => (object) $field->boxes(),
				'settings'    => array_values( $field->settings() ),
				'defaults'    => (object) $field->defaults(),
				'prefill'     => $field->prefillable(),
				'errors'      => (object) $field->error_codes(),
			);
		}
		return $out;
	}
}
