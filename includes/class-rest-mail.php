<?php
/**
 * Panel routes of the e-mail designer and of the mail server.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * The preview is the e-mail itself, made by the code that sends it.
 */
class Rest_Mail {

	/** Add hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** Register the routes. */
	public static function routes() {
		$forms  = 'liberonda_forms_manage_forms';
		$manage = 'liberonda_forms_manage_settings';
		$routes = array(
			array( '/mail/preview', 'POST', 'preview', $forms ),
			array( '/mail/send-test', 'POST', 'send_test', $forms ),
			array( '/mail/last/(?P<form>\d+)', 'GET', 'last', $forms ),
			array( '/mail/brand', 'POST', 'brand', $manage ),
			array( '/mail/server', 'GET', 'server', $manage ),
			array( '/mail/server', 'PUT', 'save_server', $manage ),
			array( '/mail/check', 'POST', 'check', $manage ),
		);
		foreach ( $routes as $route ) {
			Rest::route( '/admin' . $route[0], $route[1], array( self::class, $route[2] ), $route[3] );
		}
	}

	/** One text of the request, '' for anything else. */
	private static function text( \WP_REST_Request $request, $key ) {
		$value = $request->get_param( $key );
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * The e-mail of a draft as it would leave.
	 *
	 * @return array|\WP_Error { mail: subject, preheader, html, text; n: notification }.
	 */
	private static function made( \WP_REST_Request $request ) {
		$raw = $request->get_param( 'doc' );
		if ( ! is_array( $raw ) ) {
			return Rest::error( 'liberonda_forms_invalid', __( 'The form is missing.', 'liberonda-forms' ) );
		}
		$doc   = Schema::sanitize( $raw );
		$which = self::text( $request, 'mail' );
		$form  = absint( self::text( $request, 'form' ) );
		$saved = $form ? Forms::get( $form ) : null;
		// The preview shows the files of the draft, and a test carries them.
		$doc   = Media_Check::without( $doc, $saved ? $saved['doc'] : null );
		$id    = absint( self::text( $request, 'entry' ) );
		$main  = $doc['language'] ? $doc['language'] : get_locale();
		$lang  = self::text( $request, 'lang' );
		$lang  = in_array( $lang, $doc['languages'], true ) ? $lang : $main;
		$entry = null;
		if ( $id ) {
			// Answers of people are for who may read them, and belong to this form.
			$entry = current_user_can( 'liberonda_forms_read_entries' ) ? Entries::get( $id ) : null;
			if ( ! $entry || (int) $entry['form_id'] !== $form ) {
				return Rest::error( 'liberonda_forms_not_found', __( 'Not found.', 'liberonda-forms' ), 404 );
			}
		}
		return Languages::in(
			$lang,
			static function () use ( $doc, $which, $form, $entry, $lang ) {
				$entry = $entry ? $entry : Mail_Sample::entry( $doc, $form, $lang );
				$local = Schema::localize( $doc, $lang );
				if ( 'optin' === $which ) {
					$n = Mail_Optin::mail( $local, home_url( '/?liberonda_forms_confirm=example' ) );
				} else {
					$n = Cleaner::at( array_column( $local['notifications'], null, 'id' ), $which, null );
				}
				if ( ! $n ) {
					return Rest::error( 'liberonda_forms_not_found', __( 'Not found.', 'liberonda-forms' ), 404 );
				}
				return array(
					'n'    => $n,
					'mail' => Mail_Design::compose( $n, $local, $entry, $lang ),
				);
			}
		);
	}

	/** POST mail/preview: { doc, form, mail: id or "optin", entry, lang }. */
	public static function preview( \WP_REST_Request $request ) {
		$made = self::made( $request );
		if ( is_wp_error( $made ) ) {
			return $made;
		}
		$name = empty( $made['n']['from_name'] ) ? (string) Settings::get( 'mail.from_name' ) : Merge_Tags::plain( $made['n']['from_name'] );
		return $made['mail'] + array(
			'from'       => empty( $made['n']['from_email'] ) ? Mail_Delivery::sender() : $made['n']['from_email'],
			'from_name'  => '' !== $name ? $name : 'WordPress',
			// Gmail cuts a message that is larger than this.
			'too_large'  => strlen( $made['mail']['html'] ) > 100000,
		);
	}

	/** POST mail/send-test: the same, and "to". Who does not manage the site writes to themselves only. */
	public static function send_test( \WP_REST_Request $request ) {
		$own = wp_get_current_user()->user_email;
		$to  = self::text( $request, 'to' );
		$to  = Mailer::address( '' === $to ? $own : $to );
		if ( '' === $to ) {
			return Rest::error( 'liberonda_forms_address', __( 'That is not an e-mail address.', 'liberonda-forms' ) );
		}
		if ( 0 !== strcasecmp( $to, $own ) && ! current_user_can( 'liberonda_forms_manage_settings' ) ) {
			return Rest::error( 'liberonda_forms_own_address', __( 'You can send a test only to your own address.', 'liberonda-forms' ), 403 );
		}
		if ( ! Spam\Counter::attempt( 'mt' . get_current_user_id(), 40 ) ) {
			return Rest::error( 'liberonda_forms_limit', __( 'That was many tests in one hour. Try again later.', 'liberonda-forms' ), 429 );
		}
		$made = self::made( $request );
		if ( is_wp_error( $made ) ) {
			return $made;
		}
		$headers = array();
		if ( ! empty( $made['n']['from_email'] ) ) {
			$headers[] = 'From: "' . Mail_Delivery::name( isset( $made['n']['from_name'] ) ? Merge_Tags::plain( $made['n']['from_name'] ) : '' ) . '" <' . $made['n']['from_email'] . '>';
		}
		$row = Mailer::try_now(
			array(
				'kind'      => 'test',
				'recipient' => $to,
				/* translators: %s: subject of an e-mail. */
				'subject'   => sprintf( __( '[Test] %s', 'liberonda-forms' ), $made['mail']['subject'] ),
				'body_html' => $made['mail']['html'],
				'body_text' => $made['mail']['text'],
				'headers'   => $headers,
				'attach'    => array( 'files' => isset( $made['n']['attach']['files'] ) ? $made['n']['attach']['files'] : array() ),
			)
		);
		if ( ! $row ) {
			return Rest::error( 'liberonda_forms_not_sent', __( 'The test could not be written to the queue.', 'liberonda-forms' ), 500 );
		}
		return array(
			'to'      => $to,
			'sent'    => 'sent' === $row['status'],
			'error'   => $row['last_error'],
			'explain' => Mail_Check::explain( $row['last_error'] ),
		);
	}

	/** GET mail/last/{form}: when each e-mail last left, and how it went. */
	public static function last( \WP_REST_Request $request ) {
		global $wpdb;
		$table = Install::table( 'mail' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT m.source, m.kind, m.status, m.next_at, m.created_at, m.sent_at FROM %i m JOIN ( SELECT MAX(id) id FROM %i WHERE form_id = %d GROUP BY source, kind ) l ON l.id = m.id", $table, $table, (int) $request['form'] ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$name = 'confirm' === $row['kind'] ? 'optin' : $row['source'];
			if ( '' !== $name && 'copy' !== $row['kind'] ) {
				$out[ $name ] = array(
					'status' => $row['status'],
					'at'     => $row['sent_at'] ? $row['sent_at'] : ( 'queued' === $row['status'] ? $row['next_at'] : $row['created_at'] ),
				);
			}
		}
		$entries = array();
		if ( current_user_can( 'liberonda_forms_read_entries' ) ) {
			$found = Entries::query(
				array(
					'form'     => (int) $request['form'],
					'per_page' => 10,
				)
			);
			foreach ( is_wp_error( $found ) ? array() : $found['items'] as $entry ) {
				$entries[] = array(
					'id'   => (int) $entry['id'],
					'date' => $entry['created_at'],
				);
			}
		}
		return array(
			'last'    => (object) $out,
			'entries' => $entries,
		);
	}

	/** POST mail/brand: an example with a brand that is not saved yet. */
	public static function brand( \WP_REST_Request $request ) {
		$brand  = $request->get_param( 'brand' );
		$brand  = Mail_Themes::clean( $brand, Mail_Themes::brand_keys() );
		$doc    = Schema::sanitize(
			array(
				'title'         => __( 'Contact', 'liberonda-forms' ),
				'fields'        => array(
					array(
						'type'  => 'name',
						'key'   => 'name',
						'label' => __( 'Name', 'liberonda-forms' ),
					),
					array(
						'type'  => 'email',
						'key'   => 'email',
						'label' => __( 'E-mail', 'liberonda-forms' ),
					),
					array(
						'type'  => 'textarea',
						'key'   => 'message',
						'label' => __( 'Message', 'liberonda-forms' ),
					),
				),
				'notifications' => array(
					array(
						'subject' => __( 'New message', 'liberonda-forms' ),
						'format'  => 'blocks',
						'blocks'  => array(
							array(
								'type' => 'heading',
								'text' => __( 'You have a new message', 'liberonda-forms' ),
							),
							array(
								'type' => 'text',
								'html' => '<p>' . __( 'This is how the e-mails of your forms look.', 'liberonda-forms' ) . '</p>',
							),
							array( 'type' => 'answers' ),
							array(
								'type'  => 'button',
								'label' => __( 'Open the entry', 'liberonda-forms' ),
								'url'   => '{site:url}',
							),
						),
					),
				),
			)
		);
		$lang = get_locale();
		return Mail_Design::compose( $doc['notifications'][0], $doc, Mail_Sample::entry( $doc, 0, $lang ), $lang, $brand );
	}

	/** GET mail/server. */
	public static function server() {
		$presets = array();
		foreach ( Mail_Server::presets() as $id => $preset ) {
			$presets[] = array( 'id' => $id ) + $preset;
		}
		return array(
			'server'   => Mail_Server::shown(),
			'presets'  => $presets,
			'replaced' => self::replaced(),
		);
	}

	/** Whether another plugin sends the mail of WordPress its own way, without PHPMailer. */
	private static function replaced() {
		try {
			$file = ( new \ReflectionFunction( 'wp_mail' ) )->getFileName();
		} catch ( \ReflectionException $e ) {
			return false;
		}
		return $file && wp_normalize_path( $file ) !== wp_normalize_path( ABSPATH . WPINC . '/pluggable.php' );
	}

	/** PUT mail/server. */
	public static function save_server( \WP_REST_Request $request ) {
		$new  = $request->get_json_params();
		$done = Mail_Server::save( is_array( $new ) ? $new : array() );
		return is_wp_error( $done ) ? $done : self::server();
	}

	/** POST mail/check: ask the DNS about the sender. */
	public static function check() {
		return Mail_Check::run();
	}
}
