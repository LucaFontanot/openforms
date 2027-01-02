<?php
/**
 * Accounts of the site made or changed by a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Hooks;
use Liberonda\Forms\Mail_Optin;
use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * The role is checked when the account is made, whatever the form says. An address that has an
 * account already gets an e-mail, and the visitor the same answer as everybody: a form never
 * tells who is a member. A password lives only in the memory of the request.
 *
 * Whoever fills in a form may type the address of somebody else. With the confirmation of the
 * address on, nothing is made before it; without it, a password is chosen through a link by
 * e-mail, unless the owner accepts the one typed in the form.
 */
class Accounts {

	/** Details of a user that a form may fill in. */
	const DETAILS = array( 'first_name', 'last_name', 'display_name', 'nickname', 'description', 'user_url' );

	const MOST = 40;

	/** Accounts an hour for one mailbox, whatever stands after its "+". */
	const PER_MAILBOX = 3;

	/** Add hooks. */
	public static function init() {
		Login_Form::init();
	}

	/** The part as stored. */
	public static function clean( array $part ) {
		$map = array();
		foreach ( Clean::rows( $part, 'map', self::MOST ) as $row ) {
			$to = Clean::line( $row, 'to', 100 );
			if ( in_array( $to, self::DETAILS, true ) || '' === $to || Meta_Names::safe( $to ) ) {
				$map[] = array(
					'field' => Clean::key( $row, 'field' ),
					'to'    => $to,
				);
			}
		}
		$role = Cleaner::at( $part, 'role' );
		return Clean::base( $part ) + array(
			'mode'           => Cleaner::choice( Cleaner::at( $part, 'mode' ), array( 'register', 'update' ) ),
			'role'           => is_string( $role ) && preg_match( '/^[a-z0-9_-]{1,60}$/Di', $role ) ? $role : 'subscriber',
			'email_field'    => Clean::key( $part, 'email_field' ),
			'username_field' => Clean::key( $part, 'username_field' ),
			'password_field' => Clean::key( $part, 'password_field' ),
			'typed_password' => Clean::flag( $part, 'typed_password' ),
			'map'            => $map,
			'approve'        => Clean::flag( $part, 'approve' ),
			'login'          => Clean::flag( $part, 'login' ),
			'tell'           => Clean::flag( $part, 'tell' ),
			'subject'        => Clean::line( $part, 'subject' ),
			'mail_message'   => Cleaner::rich( Cleaner::at( $part, 'mail_message' ) ),
		);
	}

	/** What translators see. */
	public static function texts( array $part ) {
		return $part['enabled'] && 'register' === $part['mode'] ? array_intersect_key( $part, array_flip( array( 'subject', 'mail_message' ) ) ) : array();
	}

	/** The words used where the owner wrote none. */
	public static function words() {
		return array(
			'subject'      => __( 'Welcome to {site:name}', 'liberonda-forms' ),
			'mail_message' => __( "Hello,\n\nyour account is ready.", 'liberonda-forms' ),
		);
	}

	/** At once, unless the address has to be confirmed or an administrator decides. */
	public static function run( array $entry, array $doc ) {
		$part = $doc['settings']['account'];
		if ( 'update' === $part['mode'] ) {
			self::update( $entry, $doc );
		} else {
			self::create( $entry, $doc );
		}
	}

	/** The yes of an administrator, the confirmed address, or another try after a failure. */
	public static function released( array $entry, array $doc ) {
		if ( 'register' === $doc['settings']['account']['mode'] ) {
			self::create( $entry, $doc );
		}
	}

	/** Whether the form asks people to confirm their address. */
	private static function asks( array $doc ) {
		return ! empty( $doc['settings']['optin']['enabled'] );
	}

	/** Whether something has still to happen before the account is made. */
	private static function waits( array $entry, array $doc ) {
		if ( $doc['settings']['account']['approve'] && 'approved' !== Approval::state( $entry['id'] ) ) {
			return true;
		}
		return self::asks( $doc ) && Mail_Optin::PENDING === Mail_Optin::state( $entry['id'] );
	}

	/** Whether the person has shown that this very address is theirs. */
	private static function proven( array $entry, array $doc, $email ) {
		return self::asks( $doc ) && Mail_Optin::CONFIRMED === Mail_Optin::state( $entry['id'] )
			&& 0 === strcasecmp( $email, Clean::address( $doc, $entry, $doc['settings']['optin']['field'] ) );
	}

	/** Every account means e-mails to an address a stranger typed. What the owner does is not counted. */
	private static function free( $email ) {
		if ( current_user_can( 'liberonda_forms_read_entries' ) ) {
			return true;
		}
		$ip = wp_doing_cron() ? '' : Counter::client_ip();
		return ( '' === $ip || Counter::attempt( 'un' . Counter::hash( Counter::network( $ip ) ), Counter::send_limit( $ip ) ) )
			&& Counter::attempt( 'ua' . Counter::hash( Counter::mailbox( $email ) ), self::PER_MAILBOX );
	}

	/** Says why there is no account, and lets it be tried again. */
	private static function fail( array $entry, $text ) {
		State::failed( $entry['id'], 'account' );
		self::note( $entry, $text );
	}

	private static function note( array $entry, $text ) {
		Entries::note( $entry['id'], $text, 'event', 0 );
	}

	private static function create( array $entry, array $doc ) {
		if ( self::waits( $entry, $doc ) ) {
			return;
		}
		$part  = $doc['settings']['account'];
		$email = Clean::address( $doc, $entry, $part['email_field'] );
		if ( '' === $email ) {
			self::note( $entry, __( 'No account was made: the answers hold no valid e-mail address.', 'liberonda-forms' ) );
			return;
		}
		if ( ! State::once( $entry['id'], 'account_done' ) ) {
			return;
		}
		// Counted before anything tells a new address from a known one.
		if ( ! self::proven( $entry, $doc, $email ) && ! self::free( $email ) ) {
			self::fail( $entry, __( 'No account was made: too many were asked for in one hour, for this address or from this network. Try again from this page.', 'liberonda-forms' ) );
			return;
		}
		// Two forms sent together must not make two accounts of one address.
		$lock = 'account' . md5( strtolower( $email ) );
		if ( ! Counter::lock( $lock, 10 ) ) {
			self::fail( $entry, __( 'No account was made: the site was busy. Try again from this page.', 'liberonda-forms' ) );
			return;
		}
		try {
			self::create_locked( $entry, $doc, $part, $email );
		} finally {
			Counter::unlock( $lock );
		}
	}

	private static function create_locked( array $entry, array $doc, array $part, $email ) {
		$old = get_user_by( 'email', $email );
		if ( $old ) {
			State::set( $entry['id'], 'account', array( 'status' => 'exists', 'id' => (int) $old->ID ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			self::note( $entry, __( 'No account was made: this address has one already. The person was told by e-mail, not on the page.', 'liberonda-forms' ) );
			self::known( $entry, $doc, $email );
			return;
		}
		$secret = $part['typed_password'] && ! self::asks( $doc ) ? Secrets::get( $entry['id'], $part['password_field'] ) : '';
		$role   = Roles_Allowed::safe( $part['role'] ) ? $part['role'] : ( Roles_Allowed::safe( 'subscriber' ) ? 'subscriber' : '' );
		if ( $role !== $part['role'] ) {
			/* translators: %s: name of a role. */
			self::note( $entry, sprintf( __( 'The role "%s" can change things of others, so the new account did not get it.', 'liberonda-forms' ), $part['role'] ) );
		}
		$details = self::details( $entry, $doc, $part['map'] );
		$user    = array_merge(
			$details['user'],
			array(
				'user_login' => self::username( Clean::answer( $doc, $entry, $part['username_field'] ), $email ),
				'user_email' => $email,
				'user_pass'  => '' !== $secret ? $secret : wp_generate_password( 32, true, true ),
				'role'       => $role,
				'meta_input' => $details['meta'],
			)
		);
		if ( $entry['lang'] && in_array( $entry['lang'], get_available_languages(), true ) ) {
			$user['locale'] = $entry['lang'];
		}
		$id = wp_insert_user( wp_slash( $user ) );
		if ( is_wp_error( $id ) ) {
			/* translators: %s: reason. */
			self::fail( $entry, sprintf( __( 'WordPress did not make the account: %s', 'liberonda-forms' ), wp_strip_all_tags( $id->get_error_message() ) ) );
			return;
		}
		State::set( $entry['id'], 'account', array( 'status' => 'created', 'id' => $id ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		/* translators: %s: user name. */
		self::note( $entry, sprintf( __( 'Account "%s" made.', 'liberonda-forms' ), $user['user_login'] ) );
		self::welcome( $entry, $doc, $email, $id, '' === $secret );
		if ( $part['tell'] ) {
			self::later( $id, 'admin' );
		}
		if ( $part['login'] && ! $part['approve'] && ! self::asks( $doc ) && Secrets::live( $entry['id'] ) && Origin::own() && ! Origin::user() && ! headers_sent() ) {
			wp_set_auth_cookie( $id );
		}
		/**
		 * Fires when a form made an account.
		 *
		 * @param int   $id    User.
		 * @param array $entry Entry.
		 * @param array $doc   Form.
		 */
		Hooks::action( 'liberonda_forms_account_created', $id, Entries::shared( $entry ), $doc );
	}

	/** Our words, and the link of WordPress to choose a password when there is none yet. */
	private static function welcome( array $entry, array $doc, $email, $id, $choose ) {
		Letter::send(
			$entry,
			$doc,
			$email,
			'account',
			static function ( array $local ) use ( $id, $choose ) {
				$part  = $local['settings']['account'];
				$words = self::words();
				$login = get_userdata( $id )->user_login;
				$html  = wpautop( '' !== $part['mail_message'] ? $part['mail_message'] : $words['mail_message'] );
				/* translators: %s: user name. */
				$html .= '<p>' . sprintf( esc_html__( 'User name: %s', 'liberonda-forms' ), '<strong>' . esc_html( $login ) . '</strong>' ) . '</p>';
				$html .= $choose ? '<p>' . esc_html__( 'You get another e-mail with a link to choose your password.', 'liberonda-forms' ) . '</p>' : '<p><a href="' . esc_url( wp_login_url() ) . '">' . esc_html__( 'Log in', 'liberonda-forms' ) . '</a></p>';
				return array(
					'subject' => '' !== $part['subject'] ? $part['subject'] : $words['subject'],
					'html'    => $html,
				);
			}
		);
		if ( $choose ) {
			self::later( $id, 'user' );
		}
	}

	/** The person has an account and forgot it, or somebody else typed the address. */
	private static function known( array $entry, array $doc, $email ) {
		Letter::send(
			$entry,
			$doc,
			$email,
			'account',
			static function () {
				return array(
					'subject' => __( 'You already have an account at {site:name}', 'liberonda-forms' ),
					'html'    => '<p>' . esc_html__( 'Somebody asked for an account with this address. There is one already, so nothing changed.', 'liberonda-forms' ) . '</p><p><a href="' . esc_url( wp_login_url() ) . '">' . esc_html__( 'Log in', 'liberonda-forms' ) . '</a><br><a href="' . esc_url( wp_lostpassword_url() ) . '">' . esc_html__( 'Choose a new password', 'liberonda-forms' ) . '</a></p><p>' . esc_html__( 'If it was not you, do nothing.', 'liberonda-forms' ) . '</p>',
				);
			}
		);
	}

	/**
	 * The e-mails of WordPress about a new user, once the visitor has the answer. The link to choose
	 * a password never goes through our list of e-mails, where others could read it.
	 */
	private static function later( $id, $who ) {
		add_action(
			'shutdown',
			static function () use ( $id, $who ) {
				if ( function_exists( 'fastcgi_finish_request' ) ) {
					fastcgi_finish_request();
				}
				wp_new_user_notification( $id, null, $who );
			},
			20
		);
	}

	/** A free user name: the one asked for, or what stands before the @. */
	public static function username( $wanted, $email ) {
		$base = sanitize_user( '' !== $wanted ? $wanted : strstr( $email, '@', true ), true );
		$base = trim( (string) preg_replace( '/\s+/', '-', $base ), '-.@ ' );
		$base = mb_substr( '' === $base || ! validate_username( $base ) ? 'user' : $base, 0, 50 );
		$bad  = array_map( 'strtolower', (array) apply_filters( 'illegal_user_logins', array( 'admin', 'administrator', 'root' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- a filter of WordPress.
		$name = $base;
		while ( username_exists( $name ) || in_array( strtolower( $name ), $bad, true ) ) {
			$name = $base . '-' . wp_rand( 1000, 999999 );
		}
		return $name;
	}

	/** Answers for the profile: { user, meta }. Names are checked again here. */
	private static function details( array $entry, array $doc, array $map ) {
		$out = array(
			'user' => array(),
			'meta' => array(),
		);
		foreach ( $map as $row ) {
			$value = Clean::answer( $doc, $entry, $row['field'] );
			if ( '' === $row['to'] || '' === $value ) {
				continue;
			}
			if ( in_array( $row['to'], self::DETAILS, true ) ) {
				$out['user'][ $row['to'] ] = 'user_url' === $row['to'] ? esc_url_raw( $value, array( 'http', 'https' ) ) : ( 'description' === $row['to'] ? sanitize_textarea_field( $value ) : mb_substr( sanitize_text_field( $value ), 0, 190 ) );
			} elseif ( Meta_Names::safe( $row['to'] ) ) {
				$out['meta'][ $row['to'] ] = sanitize_textarea_field( $value );
			}
		}
		return $out;
	}

	/** Changes the profile of who is logged in and sent the form from this site; never address, password or role. */
	private static function update( array $entry, array $doc ) {
		$id = (int) $entry['user_id'];
		// After a payment the delivery comes later, without the person: who was logged in was written down then.
		$here = Secrets::live( $entry['id'] ) ? Origin::user() : \Liberonda\Forms\Payments\Payments::member( $entry['id'] );
		if ( ! $id || $here !== $id ) {
			self::note( $entry, __( 'No profile was changed: nobody was logged in on this site when the form was sent.', 'liberonda-forms' ) );
			return;
		}
		if ( ! State::once( $entry['id'], 'account_done' ) ) {
			return;
		}
		$details = self::details( $entry, $doc, $doc['settings']['account']['map'] );
		$change  = $details['user'] + array_filter( array( 'meta_input' => $details['meta'] ) );
		$done    = $change ? wp_update_user( wp_slash( array( 'ID' => $id ) + $change ) ) : $id;
		if ( is_wp_error( $done ) ) {
			State::set( $entry['id'], 'account', array( 'status' => 'unchanged', 'id' => $id ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			self::note( $entry, wp_strip_all_tags( $done->get_error_message() ) );
			return;
		}
		State::set( $entry['id'], 'account', array( 'status' => 'updated', 'id' => $id ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		self::note( $entry, __( 'Profile of the person changed.', 'liberonda-forms' ) );
	}
}
