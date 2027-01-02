<?php
/**
 * A form as a file, and a form from a file.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * The file is { liberonda-forms: 1, version, form }. A file from anywhere is not trusted: it is
 * limited in size and depth, goes through Schema::sanitize() like every document, becomes a
 * draft, and what could send answers or visitors elsewhere is left out or named.
 */
class Transfer {

	const FORMAT = 1;

	const MAX_BYTES = 1048576;

	const MAX_DEPTH = 40;

	const MAX_FIELDS = 500;

	const MAX_OPTIONS = 5000;

	/** A recipient that is no address: {site:email}, {field:key}. */
	const PLACEHOLDER = '/^\{[a-z_]+:[a-z0-9_]+\}$/D';

	/** Adds the hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/** Registers the routes. */
	public static function routes() {
		Rest::route( '/admin/forms/(?P<id>\d+)/export', 'GET', array( __CLASS__, 'download' ), 'liberonda_forms_manage_forms' );
		Rest::route( '/admin/forms/import', 'POST', array( __CLASS__, 'upload' ), 'liberonda_forms_manage_forms' );
	}

	/**
	 * GET /admin/forms/{id}/export, with "addresses" to keep the e-mail addresses.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function download( $request ) {
		$file = self::export( (int) $request['id'], rest_sanitize_boolean( $request['addresses'] ) );
		return $file ? $file : Rest::error( 'liberonda_forms_not_found', __( 'This form does not exist.', 'liberonda-forms' ), 404 );
	}

	/**
	 * POST /admin/forms/import with "content" (the text of the file), "addresses" and "css".
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error { id, left_out: [ { code, message } ] }.
	 */
	public static function upload( $request ) {
		return self::import( $request['content'], rest_sanitize_boolean( $request['addresses'] ), rest_sanitize_boolean( $request['css'] ) );
	}

	/**
	 * The file of a form: its working copy without entries, revisions, keys and, unless asked, addresses.
	 *
	 * @param int  $id        Form id.
	 * @param bool $addresses Whether the e-mail addresses of the owner stay.
	 * @return array|null
	 */
	public static function export( $id, $addresses = false ) {
		$form = Forms::get( $id );
		if ( ! $form ) {
			return null;
		}
		$doc = $form['doc'];
		// Settings of an integration may hold keys, whatever its author was told.
		unset( $doc['integrations'], $doc['translation_sources'] );
		foreach ( $doc['confirmations'] as $i => $item ) {
			// A page number of this site means another page elsewhere.
			$doc['confirmations'][ $i ]['page_id'] = 0;
		}
		$left = array();
		$doc  = After\Parts::portable( $doc, $left );
		$doc  = Restrictions::portable( $doc, 'export' );
		if ( ! $addresses ) {
			$dropped = array();
			$doc     = self::without_addresses( $doc, $dropped );
		}
		return array(
			'liberonda_forms' => self::FORMAT,
			'version'   => LIBERONDA_FORMS_VERSION,
			'form'      => $doc,
		);
	}

	/**
	 * Makes a draft from the text of a file.
	 *
	 * @param mixed $content   Text of the file.
	 * @param bool  $addresses Whether the e-mail addresses in it are kept.
	 * @param bool  $css       Whether the CSS in it is kept, when this person may write CSS.
	 * @return array|\WP_Error { id, left_out }.
	 */
	public static function import( $content, $addresses = false, $css = false ) {
		$doc = self::read( $content );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$left = array();
		$say  = static function ( $code, $message ) use ( &$left ) {
			$left[] = compact( 'code', 'message' );
		};
		$unknown = array_diff( array_keys( $doc ), array_keys( Schema::sanitize( array() ) ) );
		if ( $unknown ) {
			/* translators: %s: names. */
			$say( 'unknown_keys', sprintf( __( 'Parts of the file that Liberonda Forms does not know were left out: %s.', 'liberonda-forms' ), Schema::line( implode( ', ', array_slice( $unknown, 0, 20 ) ) ) ) );
		}
		if ( ! empty( $doc['integrations'] ) ) {
			$say( 'integrations', __( 'The connections to other services were left out: set them up again.', 'liberonda-forms' ) );
		}
		unset( $doc['integrations'], $doc['translation_sources'] );
		$doc = Schema::sanitize( $doc );

		$paged = false;
		$urls  = array();
		foreach ( $doc['confirmations'] as $i => $item ) {
			$paged = $paged || $item['page_id'] > 0;

			$doc['confirmations'][ $i ]['page_id'] = 0;
			if ( 'url' === $item['type'] && '' !== $item['url'] ) {
				$urls[] = $item['url'];
			}
		}
		if ( $paged ) {
			$say( 'page_redirect', __( 'The pages shown after sending were left out: choose them again.', 'liberonda-forms' ) );
		}
		if ( $urls ) {
			/* translators: %s: web addresses. */
			$say( 'url_redirect', sprintf( __( 'After sending, visitors are sent to these addresses. Check them before publishing: %s', 'liberonda-forms' ), implode( ' ', array_unique( $urls ) ) ) );
		}

		$found   = array();
		$cleaned = self::without_addresses( $doc, $found );
		if ( $found ) {
			$list = Schema::line( implode( ', ', array_slice( array_unique( $found ), 0, 50 ) ) );
			if ( $addresses ) {
				/* translators: %s: e-mail addresses. */
				$say( 'recipients_kept', sprintf( __( 'The answers of this form will be sent to these addresses. Check them before publishing: %s', 'liberonda-forms' ), $list ) );
			} else {
				$doc = $cleaned;
				/* translators: %s: e-mail addresses. */
				$say( 'recipients', sprintf( __( 'These e-mail addresses were left out: %s', 'liberonda-forms' ), $list ) );
			}
		}
		foreach ( Repeater\Rows::flat( $doc['fields'] ) as $field ) {
			if ( ! Fields::get( $field['type'] ) ) {
				/* translators: %s: field key. */
				$say( 'unknown_type', sprintf( __( 'The field "%s" needs a plugin that is not active. Visitors do not see it.', 'liberonda-forms' ), $field['key'] ) );
			}
		}

		// Kept as the file says, and worth a look before publishing: what is done with the data.
		$settings = $doc['settings'];
		if ( $settings['privacy']['retention_days'] ) {
			/* translators: %s: number of days. */
			$say( 'retention', sprintf( __( 'Entries of this form are deleted after %s days. Check it before publishing.', 'liberonda-forms' ), $settings['privacy']['retention_days'] ) );
		}
		if ( $settings['privacy']['store_ip'] ) {
			$say( 'store_ip', __( 'This form stores the IP address of the visitor. Check it before publishing.', 'liberonda-forms' ) );
		}
		if ( 'off' !== $settings['copy']['mode'] ) {
			$say( 'copy', __( 'This form sends a copy of the answers to the person who fills it in. Check it before publishing.', 'liberonda-forms' ) );
		}
		if ( ! $settings['spam']['enabled'] ) {
			$say( 'spam_off', __( 'The anti-bot protection of this form is off. Check it before publishing.', 'liberonda-forms' ) );
		}

		// CSS can hide what a visitor agrees to, or put other words over it.
		if ( ! empty( $doc['settings']['css']['code'] ) ) {
			if ( $css && Custom_Css::allowed() ) {
				$say( 'css_kept', __( 'The CSS in the file was kept. It can hide or cover parts of the form: read it before publishing.', 'liberonda-forms' ) );
			} else {
				$doc['settings']['css'] = Custom_Css::clean( array() );
				$say( 'css', __( 'The CSS in the file was left out, because it can hide or cover parts of the form. Whoever may write CSS can keep it while importing.', 'liberonda-forms' ) );
			}
		}

		$off = array();
		$doc = After\Parts::portable( $doc, $off );
		if ( $off ) {
			/* translators: %s: names of the parts. */
			$say( 'after', sprintf( __( 'These parts of the tab "After sending" were turned off or lost their files. Look at them again: %s.', 'liberonda-forms' ), implode( ', ', array_intersect_key( After\Parts::names(), array_flip( $off ) ) ) ) );
		}
		$limits = array();
		$doc    = Restrictions::portable( $doc, 'import', $limits );
		if ( isset( $limits['password'] ) ) {
			$say( 'limits_password', __( 'The form asks for a password, which is never in the file. Write a new one before publishing.', 'liberonda-forms' ) );
		}
		if ( isset( $limits['links'] ) ) {
			$say( 'limits_links', __( 'The forms to show when this one is closed were left out, because their numbers mean other forms here. Choose them again.', 'liberonda-forms' ) );
		}
		$media = array();
		$doc   = Media_Check::portable( $doc, $media );
		if ( $media ) {
			/* translators: %s: names of parts of the form. */
			$say( 'media', sprintf( __( 'Pictures and files of the media library were left out, because their numbers mean other files on another site. Choose them again: %s.', 'liberonda-forms' ), implode( ', ', $media ) ) );
		}
		$id = Forms::create( $doc );
		if ( ! $id ) {
			return Rest::error( 'liberonda_forms_save', __( 'The form could not be saved.', 'liberonda-forms' ), 500 );
		}
		return array(
			'id'       => $id,
			'left_out' => $left,
		);
	}

	/**
	 * The document inside a file, or why it is refused.
	 *
	 * @param mixed $content Text.
	 * @return array|\WP_Error
	 */
	private static function read( $content ) {
		$refuse = static function ( $message, $status = 400 ) {
			return Rest::error( 'liberonda_forms_import', $message, $status );
		};
		if ( ! is_string( $content ) ) {
			return $refuse( __( 'The file is missing.', 'liberonda-forms' ) );
		}
		if ( strlen( $content ) > self::MAX_BYTES ) {
			return $refuse( __( 'The file is too large.', 'liberonda-forms' ), 413 );
		}
		$file = json_decode( 0 === strpos( $content, "\xEF\xBB\xBF" ) ? substr( $content, 3 ) : $content, true, self::MAX_DEPTH );
		if ( ! is_array( $file ) || ! isset( $file['liberonda_forms'], $file['form'] ) || ! is_array( $file['form'] ) ) {
			return $refuse( __( 'This is not a form saved by Liberonda Forms.', 'liberonda-forms' ) );
		}
		if ( self::FORMAT !== $file['liberonda_forms'] ) {
			return $refuse( __( 'This file was saved by a newer version of Liberonda Forms.', 'liberonda-forms' ) );
		}
		$fields  = isset( $file['form']['fields'] ) ? (array) $file['form']['fields'] : array();
		foreach ( $fields as $field ) {
			$fields = array_merge( $fields, is_array( $field ) && isset( $field['fields'] ) && is_array( $field['fields'] ) ? array_values( $field['fields'] ) : array() );
		}
		$options = 0;
		foreach ( $fields as $field ) {
			$options += isset( $field['options'] ) && is_array( $field['options'] ) ? count( $field['options'] ) : 0;
		}
		if ( count( $fields ) > self::MAX_FIELDS || $options > self::MAX_OPTIONS ) {
			return $refuse( __( 'The form in this file has too many fields or choices.', 'liberonda-forms' ), 413 );
		}
		return $file['form'];
	}

	/**
	 * The notifications without literal recipients; placeholders stay.
	 *
	 * @param array $doc   Clean document.
	 * @param array $found Gets what was taken out.
	 * @return array
	 */
	private static function without_addresses( array $doc, array &$found ) {
		$keep = static function ( $value ) use ( &$found ) {
			if ( '' === $value || preg_match( self::PLACEHOLDER, $value ) ) {
				return true;
			}
			$found[] = $value;
			return false;
		};
		foreach ( $doc['notifications'] as $i => $item ) {
			foreach ( array( 'to', 'cc', 'bcc' ) as $key ) {
				$item[ $key ] = array_values( array_filter( $item[ $key ], $keep ) );
			}
			$item['reply_to'] = $keep( $item['reply_to'] ) ? $item['reply_to'] : '';
			if ( isset( $item['from_email'] ) ) {
				$item['from_email'] = $keep( $item['from_email'] ) ? $item['from_email'] : '';
			}
			$item['routes']   = array_values(
				array_filter(
					$item['routes'],
					static function ( $route ) use ( $keep ) {
						return $keep( $route['to'] );
					}
				)
			);

			$doc['notifications'][ $i ] = $item;
		}
		return $doc;
	}
}
