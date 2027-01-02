<?php
/**
 * Where the e-mail address leads.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Spam;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Mailer;
use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Throwaway addresses and domains that cannot receive mail.
 * Nothing is looked up while the visitor waits: DNS is asked later, by WP-Cron.
 */
class Email_Domain extends Signal {

	const DISPOSABLE = array( '10minutemail.com', '20minutemail.com', 'burnermail.io', 'discard.email', 'dispostable.com', 'emailondeck.com', 'fakeinbox.com', 'getairmail.com', 'getnada.com', 'grr.la', 'guerrillamail.com', 'guerrillamail.info', 'guerrillamail.net', 'guerrillamail.org', 'harakirimail.com', 'inboxbear.com', 'mailcatch.com', 'maildrop.cc', 'mailinator.com', 'mailnesia.com', 'mailsac.com', 'mintemail.com', 'moakt.com', 'mohmal.com', 'mytemp.email', 'sharklasers.com', 'spam4.me', 'spamgourmet.com', 'temp-mail.io', 'temp-mail.org', 'tempail.com', 'tempmail.com', 'tempmailo.com', 'tempr.email', 'throwawaymail.com', 'tmpmail.org', 'trashmail.com', 'trashmail.de', 'yopmail.com', 'yopmail.fr' );

	private static function domain( $email ) {
		return strtolower( (string) substr( strrchr( $email, '@' ), 1 ) );
	}

	private static function disposable( $domain ) {
		return in_array( $domain, (array) Submission::filtered( 'liberonda_forms_disposable_domains', self::DISPOSABLE ), true );
	}

	/** {@inheritDoc} */
	public function check( array $ctx ) {
		foreach ( $ctx['emails'] as $email ) {
			$domain = self::domain( $email );
			if ( '' === $domain ) {
				continue;
			}
			if ( self::disposable( $domain ) ) {
				/* translators: %s: domain name. */
				return array( $this->reason( 'disposable', 20, sprintf( __( 'The e-mail address is a throwaway one (%s).', 'liberonda-forms' ), $domain ) ) );
			}
			if ( 'no' === get_transient( 'liberonda_forms_mx_' . md5( $domain ) ) ) {
				// Without script a mistyped address must not be what tips the balance.
				return array( $this->reason( 'no_mail', $ctx['js'] ? 10 : 0, self::no_mail( $domain ) ) );
			}
		}
		return array();
	}

	private static function no_mail( $domain ) {
		/* translators: %s: domain name. */
		return sprintf( __( 'The domain %s cannot receive e-mail.', 'liberonda-forms' ), $domain );
	}

	/** Entries whose domains wait to be looked up. */
	const QUEUE = 'liberonda_forms_domain_queue';

	/** Entries looked at by one run. */
	const BATCH = 50;

	/** Whether the site may ask its DNS resolver; false from the filter means never. */
	private static function allowed( $domain ) {
		return (bool) Submission::filtered( 'liberonda_forms_dns_check', true, $domain );
	}

	/** After an entry is stored: plan the lookup of the domains nobody has asked about. */
	public static function later( array $doc, array $entry ) {
		if ( isset( $doc['settings']['spam']['enabled'] ) && ! $doc['settings']['spam']['enabled'] ) {
			return;
		}
		foreach ( Entries::emails( $entry, $doc ) as $email ) {
			$domain = self::domain( $email );
			if ( ! self::reserved( $domain ) && ! self::disposable( $domain ) && self::allowed( $domain ) && false === get_transient( 'liberonda_forms_mx_' . md5( $domain ) ) ) {
				self::wait( (int) $entry['id'] );
				return;
			}
		}
	}

	/** One event for all the entries that wait, a minute later: mail goes first. */
	private static function wait( $entry_id ) {
		$locked = Counter::lock( 'domains' );
		wp_cache_delete( self::QUEUE, 'options' );
		$ids = (array) get_option( self::QUEUE, array() );
		if ( $entry_id ) {
			$ids[] = $entry_id;
			update_option( self::QUEUE, array_slice( $ids, -500 ), false );
		}
		if ( ! wp_next_scheduled( 'liberonda_forms_domain_event' ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'liberonda_forms_domain_event' );
		}
		if ( $locked ) {
			Counter::unlock( 'domains' );
		}
	}

	/** The scheduled run: the mail that is due first, then the domains. */
	public static function batch( $entry_id = 0 ) {
		Mailer::run();
		if ( $entry_id ) {
			self::examine( $entry_id );
			return;
		}
		$locked = Counter::lock( 'domains' );
		wp_cache_delete( self::QUEUE, 'options' );
		$ids  = (array) get_option( self::QUEUE, array() );
		$now  = array_splice( $ids, 0, self::BATCH );
		if ( $ids ) {
			update_option( self::QUEUE, $ids, false );
		} else {
			delete_option( self::QUEUE );
		}
		if ( $locked ) {
			Counter::unlock( 'domains' );
		}
		foreach ( $now as $id ) {
			self::examine( $id );
		}
		if ( $ids ) {
			self::wait( 0 );
		}
	}

	/** The scheduled lookup: a domain without mail is written on the entry. */
	public static function examine( $entry_id ) {
		$entry = Entries::get( (int) $entry_id );
		if ( ! $entry ) {
			return;
		}
		foreach ( Entries::emails( $entry, Entries::doc( $entry ) ) as $email ) {
			$domain = self::domain( $email );
			if ( false === self::receives_mail( $domain ) ) {
				Entries::note( $entry['id'], self::no_mail( $domain ), 'event', 0 );
			}
		}
	}

	/** Reserved names are never looked up. */
	private static function reserved( $domain ) {
		return (bool) preg_match( '/(^|\.)(test|example|invalid|local|localhost|example\.(com|net|org))$/', $domain );
	}

	/** True or false, null when it cannot be known. */
	public static function receives_mail( $domain ) {
		if ( self::reserved( $domain ) || ! self::allowed( $domain ) ) {
			return null;
		}
		$key    = 'liberonda_forms_mx_' . md5( $domain );
		$cached = get_transient( $key );
		if ( false !== $cached ) {
			return 'yes' === $cached ? true : ( 'no' === $cached ? false : null );
		}
		$found = self::lookup( $domain );
		set_transient( $key, true === $found ? 'yes' : ( false === $found ? 'no' : 'unknown' ), null === $found ? 10 * MINUTE_IN_SECONDS : DAY_IN_SECONDS );
		return $found;
	}

	private static function lookup( $domain ) {
		try {
			// For a site, or a test, that knows the answer without asking.
			$answer = Submission::filtered( 'liberonda_forms_dns_answer', null, $domain );
			if ( null !== $answer ) {
				return (bool) $answer;
			}
			if ( ! function_exists( 'checkdnsrr' ) ) {
				return null;
			}
			$ascii = function_exists( 'idn_to_ascii' ) ? idn_to_ascii( $domain ) : $domain;
			$ascii = $ascii ? $ascii : $domain;
			if ( checkdnsrr( $ascii . '.', 'MX' ) || checkdnsrr( $ascii . '.', 'A' ) || checkdnsrr( $ascii . '.', 'AAAA' ) ) {
				return true;
			}
			// "Nothing found" means something only when the resolver is working.
			return checkdnsrr( 'wordpress.org.', 'MX' ) ? false : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}
}
