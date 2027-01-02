<?php
/**
 * Double opt-in: the person confirms the address before anything else happens with it.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * The entry is stored at once. E-mails marked "confirmed" and, when the form says so, the
 * integrations wait until the link in the first e-mail is used.
 */
class Mail_Optin {

	const PENDING   = 'pending';
	const CONFIRMED = 'confirmed';

	/** Confirmed, but what waited is still being let go; with the number of the attempt after it. */
	const RELEASING = 'releasing:';

	/** Looks after a confirmation that was interrupted. */
	const EVENT    = 'liberonda_forms_confirm_event';
	const ATTEMPTS = 3;

	/** Add hooks. */
	public static function init() {
		Form_Parts::add( 'optin', array( self::class, 'clean' ), array( self::class, 'texts' ) );
		add_action( 'template_redirect', array( self::class, 'serve' ), 1 );
		add_action( self::EVENT, array( self::class, 'resume' ) );
	}

	/** The group settings.optin of a form. */
	public static function clean( array $raw ) {
		$days = Cleaner::whole( Cleaner::at( $raw, 'days', 7 ) );
		return array(
			'enabled'      => rest_sanitize_boolean( Cleaner::at( $raw, 'enabled', false ) ),
			'field'        => Cleaner::line( Cleaner::at( $raw, 'field' ) ),
			'days'         => min( 90, max( 1, null === $days ? 7 : $days ) ),
			// Integrations wait too.
			'hold'         => rest_sanitize_boolean( Cleaner::at( $raw, 'hold', true ) ),
			'subject'      => Cleaner::line( Cleaner::at( $raw, 'subject' ) ),
			'message'      => Mail_Blocks::rich( Cleaner::at( $raw, 'message' ) ),
			'button'       => Cleaner::line( Cleaner::at( $raw, 'button' ) ),
			'done_message' => Mail_Blocks::rich( Cleaner::at( $raw, 'done_message' ) ),
		);
	}

	/** Its texts. */
	public static function texts( array $group ) {
		return empty( $group['enabled'] ) ? array() : array_intersect_key( $group, array_flip( array( 'subject', 'message', 'button', 'done_message' ) ) );
	}

	private static function setting( array $doc ) {
		return isset( $doc['settings']['optin'] ) ? (array) $doc['settings']['optin'] : array( 'enabled' => false );
	}

	/** The address to confirm: that of the chosen field, or of the first e-mail field with one. */
	private static function address( array $doc, array $entry ) {
		$want = self::setting( $doc );
		foreach ( $doc['fields'] as $field ) {
			if ( 'email' === $field['type'] && ( '' === $want['field'] || $want['field'] === $field['key'] ) && isset( $entry['data'][ $field['key'] ] ) ) {
				$address = Mailer::address( $entry['data'][ $field['key'] ] );
				if ( $address ) {
					return $address;
				}
			}
		}
		return '';
	}

	/** Where an entry stands: '' when nothing was asked, "pending" or "confirmed". */
	public static function state( $entry_id ) {
		$state = self::stored( $entry_id );
		return 0 === strpos( $state, self::RELEASING ) ? self::CONFIRMED : $state;
	}

	private static function stored( $entry_id ) {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT text FROM %i WHERE entry_id = %d AND kind = 'optin' LIMIT 1", Install::table( 'notes' ), $entry_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Whether the integrations of an entry must wait. */
	public static function holds( array $entry ) {
		if ( self::PENDING !== self::state( $entry['id'] ) ) {
			return false;
		}
		$want = self::setting( Entries::doc( $entry ) );
		return ! empty( $want['enabled'] ) && ! empty( $want['hold'] );
	}

	/**
	 * Ask for the confirmation, when the form wants one.
	 *
	 * @return bool Whether what waits for it must wait.
	 */
	public static function ask( array $entry, array $doc, $ip ) {
		global $wpdb;
		$want = self::setting( $doc );
		if ( empty( $want['enabled'] ) ) {
			return false;
		}
		$state = self::state( $entry['id'] );
		if ( '' !== $state ) {
			return self::PENDING === $state;
		}
		$to = self::address( $doc, $entry );
		if ( '' === $to ) {
			return false;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB
			Install::table( 'notes' ),
			array(
				'entry_id'   => (int) $entry['id'],
				'user_id'    => 0,
				'kind'       => 'optin',
				'text'       => self::PENDING,
				'created_at' => current_time( 'mysql', true ),
			)
		);
		$free = ( '' === $ip || Spam\Counter::attempt( 'vn' . Spam\Counter::hash( Spam\Counter::network( $ip ) ), Spam\Counter::send_limit( $ip ) ) )
			&& Spam\Counter::attempt( 'v' . Spam\Counter::hash( Spam\Counter::mailbox( $to ) ), 10 );
		Mailer::queue(
			self::message( $entry, $doc, $to ) + ( $free ? array() : array(
				'status' => 'failed',
				'error'  => __( 'Not sent: too many messages to this address in one hour. You can send it again from here.', 'liberonda-forms' ),
			) )
		);
		return true;
	}

	/** The words used where the form has none, in the current language. */
	public static function defaults() {
		return array(
			'subject'      => __( 'Please confirm your e-mail address', 'liberonda-forms' ),
			'message'      => '<p>' . __( 'You, or somebody else, gave this address on our site. Use the button to confirm that it is yours.', 'liberonda-forms' ) . '</p><p>' . __( 'If it was not you, do nothing: you will not hear from us again.', 'liberonda-forms' ) . '</p>',
			'button'       => __( 'Confirm my address', 'liberonda-forms' ),
			'done_message' => '<p>' . __( 'Thank you. Your address is confirmed.', 'liberonda-forms' ) . '</p>',
		);
	}

	private static function words( array $doc ) {
		$group = self::setting( $doc );
		$out   = self::defaults();
		foreach ( $out as $key => $text ) {
			$out[ $key ] = isset( $group[ $key ] ) && '' !== $group[ $key ] ? $group[ $key ] : $text;
		}
		return $out;
	}

	/** The e-mail as a notification of the form, for the sender and for the preview. */
	public static function mail( array $doc, $url ) {
		$words = self::words( $doc );
		return array(
			'subject'   => $words['subject'],
			'preheader' => '',
			'format'    => 'blocks',
			'look'      => array(),
			'message'   => '',
			'blocks'    => Mail_Blocks::clean(
				array(
					array(
						'type' => 'text',
						'html' => $words['message'],
					),
					array(
						'type'  => 'button',
						'label' => $words['button'],
						'url'   => $url,
					),
				)
			),
		);
	}

	private static function message( array $entry, array $doc, $to ) {
		$lang = $entry['lang'] ? $entry['lang'] : get_locale();
		$days = (int) self::setting( $doc )['days'];
		$url  = add_query_arg(
			'liberonda_forms_confirm',
			Settings::sign(
				'confirm',
				array(
					'i' => (int) $entry['id'],
					// Only for the address it was sent to.
					'a' => substr( hash_hmac( 'sha256', strtolower( $to ), Settings::secret() ), 0, 16 ),
				),
				$days * DAY_IN_SECONDS
			),
			home_url( '/' )
		);
		$mail = Languages::in(
			$lang,
			static function () use ( $doc, $entry, $lang, $url ) {
				$local = Schema::localize( $doc, $lang );
				return Mail_Design::compose( self::mail( $local, $url ), $local, $entry, $lang );
			}
		);
		return array(
			'entry_id'  => $entry['id'],
			'form_id'   => $entry['form_id'],
			'kind'      => 'confirm',
			'recipient' => $to,
			'subject'   => $mail['subject'],
			'body_html' => $mail['html'],
			'body_text' => $mail['text'],
		);
	}

	/** The entry a link belongs to, or null. */
	private static function entry( $token ) {
		$data  = is_string( $token ) && strlen( $token ) < 1000 ? Settings::unsign( 'confirm', $token ) : null;
		$entry = $data && isset( $data['i'], $data['a'] ) ? Entries::get( (int) $data['i'] ) : null;
		if ( ! $entry || in_array( $entry['status'], array( 'spam', 'trash', 'quarantine' ), true ) || '' === self::state( $entry['id'] ) ) {
			return null;
		}
		$to = self::address( Entries::doc( $entry ), $entry );
		return hash_equals( substr( hash_hmac( 'sha256', strtolower( $to ), Settings::secret() ), 0, 16 ), (string) $data['a'] ) ? $entry : null;
	}

	/** Move an entry from one state to the next. One statement: of two at once only one does it. */
	private static function move( $entry_id, $from, $to ) {
		global $wpdb;
		return 1 === $wpdb->query( $wpdb->prepare( "UPDATE %i SET text = %s WHERE entry_id = %d AND kind = 'optin' AND text = %s", Install::table( 'notes' ), $to, (int) $entry_id, $from ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Mark an entry confirmed, once, and let go what waited.
	 *
	 * @param int $entry_id Entry.
	 * @return bool True when this call confirmed it.
	 */
	public static function confirm( $entry_id ) {
		if ( self::PENDING !== self::stored( $entry_id ) ) {
			return false;
		}
		// Before the claim: if this process dies at any point after it, somebody comes back.
		self::watch( $entry_id );
		if ( ! self::move( $entry_id, self::PENDING, self::RELEASING . 1 ) ) {
			return false;
		}
		$entry = Entries::get( (int) $entry_id );
		if ( ! $entry ) {
			return false;
		}
		Entries::note( $entry['id'], __( 'The person confirmed the e-mail address.', 'liberonda-forms' ), 'event', 0 );
		self::release( $entry, 1 );
		return true;
	}

	private static function watch( $entry_id ) {
		wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, self::EVENT, array( (int) $entry_id ) );
	}

	/**
	 * WP-Cron, some minutes after a confirmation: finish it when the process that did it has died.
	 *
	 * @param int $entry_id Entry.
	 */
	public static function resume( $entry_id ) {
		$state = self::stored( $entry_id );
		if ( 0 !== strpos( $state, self::RELEASING ) ) {
			return;
		}
		$try   = (int) substr( $state, strlen( self::RELEASING ) ) + 1;
		$entry = Entries::get( (int) $entry_id );
		if ( ! $entry || $try > self::ATTEMPTS || in_array( $entry['status'], array( 'spam', 'trash', 'quarantine' ), true ) ) {
			self::move( $entry_id, $state, self::CONFIRMED );
			if ( $entry && $try > self::ATTEMPTS ) {
				Entries::note( $entry['id'], __( 'The address is confirmed, but an error on the site stopped what waited for it. Check whether the e-mails were sent.', 'liberonda-forms' ), 'event', 0 );
			}
			return;
		}
		self::watch( $entry_id );
		if ( self::move( $entry_id, $state, self::RELEASING . $try ) ) {
			self::release( $entry, $try );
		}
	}

	/** Let go what waited. Only when all of it is in the queue is the entry marked as done. */
	private static function release( array $entry, $try ) {
		$doc = Entries::doc( $entry );
		try {
			Notifications::send( $entry, $doc, '', 'confirmed' );
			Integrations::status_changed( $entry['id'], $entry['status'] );
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			if ( $try < self::ATTEMPTS ) {
				return;
			}
		}
		/**
		 * The person confirmed the e-mail address of an entry. Runs once, or again when the process
		 * was stopped before the end.
		 *
		 * @param int   $id    Entry id.
		 * @param array $entry Entry.
		 * @param array $doc   Form.
		 */
		Hooks::action( 'liberonda_forms_entry_confirmed', (int) $entry['id'], Entries::shared( $entry ), $doc );
		self::move( $entry['id'], self::RELEASING . $try, self::CONFIRMED );
		wp_clear_scheduled_hook( self::EVENT, array( (int) $entry['id'] ) );
	}

	/** Answer the address in the e-mail. */
	public static function serve() {
		// phpcs:disable WordPress.Security.NonceVerification -- the token is signed.
		if ( ! isset( $_GET['liberonda_forms_confirm'] ) ) {
			return;
		}
		$token = is_string( $_GET['liberonda_forms_confirm'] ) ? sanitize_text_field( wp_unslash( $_GET['liberonda_forms_confirm'] ) ) : '';
		$post  = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
		// phpcs:enable
		$page = self::page( $token, $post );
		nocache_headers();
		header( 'Cache-Control: no-store, private, max-age=0' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/html; charset=UTF-8' );
		status_header( $page['status'] );
		echo $page['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes.
		exit;
	}

	/**
	 * Status and HTML of the page. Mail programs open links by themselves to check them: only the
	 * button on the page confirms.
	 *
	 * @param string $token Token of the link.
	 * @param bool   $post  Whether the button was used.
	 * @return array
	 */
	public static function page( $token, $post ) {
		$entry = self::entry( $token );
		if ( $entry && $post ) {
			self::confirm( $entry['id'] );
		}
		$lang = $entry && $entry['lang'] ? $entry['lang'] : get_locale();
		$html = Languages::in(
			$lang,
			static function () use ( $entry, $lang ) {
				$doc   = $entry ? Schema::localize( Entries::doc( $entry ), $lang ) : array();
				$words = $doc ? self::words( $doc ) : array();
				$done  = $entry && self::CONFIRMED === self::state( $entry['id'] );
				$ctx   = array(
					'doc'   => $doc,
					'entry' => $entry,
					'lang'  => $lang,
				);
				$said  = $done ? Merge_Tags::html( $words['done_message'], array( 'screen' => true ) + $ctx ) : '';
				// What was promised for the confirmation is here at once, not only in the next e-mail.
				if ( $done && isset( $doc['settings']['download'] ) && 'confirmed' === $doc['settings']['download']['wait'] ) {
					$said .= After\Downloads::screen( $doc, $entry );
				}
				return Receipt::template(
					'confirm',
					array(
						'state'   => $done ? 'done' : ( $entry ? 'ask' : 'gone' ),
						'title'   => $done ? __( 'Address confirmed', 'liberonda-forms' ) : ( $entry ? $words['subject'] : __( 'This link is no longer valid.', 'liberonda-forms' ) ),
						'address' => $entry ? Email_Address::readable( self::address( $doc, $entry ) ) : '',
						'button'  => $entry ? $words['button'] : '',
						'message' => $said,
						'look'    => Mail_Themes::resolve( $doc ),
						'lang'    => str_replace( '_', '-', $lang ),
						'rtl'     => (bool) Languages::is_rtl( $lang ),
					)
				);
			}
		);
		return array(
			'status' => $entry ? 200 : 404,
			'html'   => $html,
		);
	}
}
