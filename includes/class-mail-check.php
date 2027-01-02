<?php
/**
 * Whether e-mails of this site are likely to arrive, and what went wrong when they do not.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * DNS is asked only when somebody presses the button in the settings.
 */
class Mail_Check {

	/** Names under which the usual services publish their DKIM key. */
	const SELECTORS = array( 'default', 'google', 'selector1', 'selector2', 'k1', 'k2', 's1', 's2', 'mail', 'dkim', 'brevo', 'mandrill', 'mx', 'smtp', 'a1', 'ovhmo-selector-1' );

	/** Domain of the site, without www. */
	public static function site_domain() {
		return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	}

	/**
	 * Look at the sender address.
	 *
	 * @return array from, domain, checks: { id, level good|warn|bad|unknown, title, text, record }.
	 */
	public static function run() {
		$from   = Mail_Delivery::sender();
		$domain = strtolower( substr( (string) strrchr( $from, '@' ), 1 ) );
		$site   = self::site_domain();
		$checks = array( self::sender( $from, $domain, $site ) );
		if ( '' !== $domain && ! preg_match( '/(^|\.)(test|example|invalid|local|localhost)$/D', $domain ) ) {
			$checks[] = self::spf( $domain );
			$checks[] = self::dkim( $domain );
			$checks[] = self::dmarc( $domain );
		}
		return array(
			'from'   => $from,
			'domain' => $domain,
			'checks' => $checks,
		);
	}

	private static function row( $id, $level, $title, $text, $record = '' ) {
		return compact( 'id', 'level', 'title', 'text', 'record' );
	}

	private static function sender( $from, $domain, $site ) {
		if ( '' === $from ) {
			return self::row( 'sender', 'bad', __( 'There is no sender address', 'liberonda-forms' ), __( 'Write an address of your own domain as the sender.', 'liberonda-forms' ) );
		}
		if ( in_array( $domain, array( 'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.it', 'outlook.com', 'hotmail.com', 'hotmail.it', 'live.com', 'icloud.com', 'libero.it', 'virgilio.it', 'aol.com', 'gmx.com', 'gmx.de' ), true ) ) {
			/* translators: %s: domain. */
			return self::row( 'sender', 'bad', __( 'The sender is a free mailbox', 'liberonda-forms' ), sprintf( __( 'Your site may not send in the name of %s, so many providers throw these messages away. Use an address of your own domain, and put the free mailbox in "Reply to".', 'liberonda-forms' ), $domain ) );
		}
		$same = $domain === $site || '.' . $site === substr( $domain, -strlen( $site ) - 1 ) || '.' . $domain === substr( $site, -strlen( $domain ) - 1 );
		if ( ! $same ) {
			/* translators: 1: domain of the sender, 2: domain of the site. */
			return self::row( 'sender', 'warn', __( 'The sender has another domain than the site', 'liberonda-forms' ), sprintf( __( 'Messages come from %1$s while the site is %2$s. That works only if %1$s allows this server, or your own mail server, to send for it.', 'liberonda-forms' ), $domain, $site ) );
		}
		/* translators: %s: e-mail address. */
		return self::row( 'sender', 'good', __( 'The sender belongs to your site', 'liberonda-forms' ), sprintf( __( 'Messages come from %s.', 'liberonda-forms' ), $from ) );
	}

	/**
	 * Text records of a name.
	 *
	 * @return string[]|null Null when the server could not ask.
	 */
	private static function records( $name ) {
		/**
		 * Answers a DNS question for text records before it is asked.
		 *
		 * @param string[]|null $records Null asks the DNS.
		 * @param string        $name    Name.
		 */
		$given = apply_filters( 'liberonda_forms_dns_records', null, $name );
		if ( is_array( $given ) ) {
			return $given;
		}
		if ( ! function_exists( 'dns_get_record' ) || ! Submission::filtered( 'liberonda_forms_dns_check', true, $name ) ) {
			return null;
		}
		$found = @dns_get_record( $name, DNS_TXT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a name without records is a warning in some versions.
		if ( ! is_array( $found ) ) {
			return null;
		}
		$out = array();
		foreach ( $found as $record ) {
			$out[] = isset( $record['entries'] ) ? implode( '', (array) $record['entries'] ) : ( isset( $record['txt'] ) ? $record['txt'] : '' );
		}
		return $out;
	}

	private static function unknown( $id, $name ) {
		/* translators: %s: SPF, DKIM or DMARC. */
		return self::row( $id, 'unknown', sprintf( __( '%s could not be read', 'liberonda-forms' ), $name ), __( 'This server did not get an answer from the DNS. Try again later.', 'liberonda-forms' ) );
	}

	private static function spf( $domain ) {
		$records = self::records( $domain );
		if ( null === $records ) {
			return self::unknown( 'spf', 'SPF' );
		}
		$found = array_values( preg_grep( '/^v=spf1(\s|$)/i', $records ) );
		if ( ! $found ) {
			return self::row( 'spf', 'bad', __( 'SPF is missing', 'liberonda-forms' ), __( 'SPF is a line in the DNS of your domain that lists who may send mail for it. Without it, providers trust your messages less. Ask whoever manages the domain to add the line your mail service gives you.', 'liberonda-forms' ) );
		}
		if ( count( $found ) > 1 ) {
			return self::row( 'spf', 'bad', __( 'There is more than one SPF line', 'liberonda-forms' ), __( 'Only one is allowed: with two, providers ignore both. Join them into one.', 'liberonda-forms' ), implode( "\n", $found ) );
		}
		if ( preg_match( '/\+all\b/i', $found[0] ) ) {
			return self::row( 'spf', 'warn', __( 'SPF lets anybody send', 'liberonda-forms' ), __( 'The line ends with "+all", so it protects nothing. It should end with "~all" or "-all".', 'liberonda-forms' ), $found[0] );
		}
		return self::row( 'spf', 'good', __( 'SPF is there', 'liberonda-forms' ), __( 'Check that it names the service that sends your mail.', 'liberonda-forms' ), $found[0] );
	}

	private static function dkim( $domain ) {
		$asked = false;
		foreach ( self::SELECTORS as $selector ) {
			$records = self::records( $selector . '._domainkey.' . $domain );
			$asked   = $asked || null !== $records;
			foreach ( (array) $records as $record ) {
				if ( preg_match( '/(^|;)\s*p=[A-Za-z0-9+\/]/', $record ) ) {
					/* translators: %s: name of a DKIM key. */
					return self::row( 'dkim', 'good', __( 'A DKIM key is there', 'liberonda-forms' ), sprintf( __( 'Your mail service can sign messages with the key "%s".', 'liberonda-forms' ), $selector ) );
				}
			}
		}
		return $asked
			? self::row( 'dkim', 'warn', __( 'No DKIM key was found', 'liberonda-forms' ), __( 'DKIM signs your messages, so that nobody can change them on the way. Its key can have any name and only the usual ones were tried, so it may still be there. Your mail service tells you which lines to add.', 'liberonda-forms' ) )
			: self::unknown( 'dkim', 'DKIM' );
	}

	private static function dmarc( $domain ) {
		$name    = $domain;
		$records = self::records( '_dmarc.' . $name );
		$found   = array_values( preg_grep( '/^v=DMARC1/i', (array) $records ) );
		// A subdomain without its own rule follows that of the domain above it.
		while ( ! $found && substr_count( $name, '.' ) > 1 ) {
			$name    = substr( $name, strpos( $name, '.' ) + 1 );
			$records = self::records( '_dmarc.' . $name );
			$found   = array_values( preg_grep( '/^v=DMARC1/i', (array) $records ) );
		}
		if ( ! $found ) {
			return null === $records ? self::unknown( 'dmarc', 'DMARC' ) : self::row( 'dmarc', 'warn', __( 'DMARC is missing', 'liberonda-forms' ), __( 'DMARC tells providers what to do with messages that only pretend to come from you. Gmail and Yahoo ask for it. Start with this line, then make it stricter.', 'liberonda-forms' ), '_dmarc.' . $domain . '  TXT  "v=DMARC1; p=none"' );
		}
		return self::row( 'dmarc', 'good', __( 'DMARC is there', 'liberonda-forms' ), preg_match( '/;\s*p=none/i', $found[0] ) ? __( 'It only watches for now ("p=none"). When SPF and DKIM are in order you can make it "quarantine".', 'liberonda-forms' ) : __( 'Messages that only pretend to come from you are stopped.', 'liberonda-forms' ), $found[0] );
	}

	/**
	 * What an error of a mail server means and what to do, or '' when it speaks for itself.
	 *
	 * @param string $error Error as stored.
	 * @return string
	 */
	public static function explain( $error ) {
		$kinds = array(
			'/could not authenticate|authentication (?:failed|unsuccessful)|\b535\b|username and password not accepted/i' => __( 'The mail server refused the user or the password. Write the password again in the settings; Gmail and Microsoft need an app password or the permission of an administrator.', 'liberonda-forms' ),
			'/could not instantiate mail/i'           => __( 'This hosting does not send mail by itself. Enter your own mail server in the settings.', 'liberonda-forms' ),
			'/could not connect|connection refused|connect\(\) failed|failed to connect|timed? ?out/i' => __( 'The mail server did not answer. Check its name, port and encryption, and ask the hosting whether that port is open.', 'liberonda-forms' ),
			'/certificate|ssl|tls/i'                  => __( 'The secure connection failed. Try the other encryption with its port: STARTTLS with 587, or SSL with 465.', 'liberonda-forms' ),
			'/spf|dkim|dmarc|\b5\.7\.(?:1|26)\b/i'    => __( 'The receiving server does not trust the sender. Run the check of the sender in the settings.', 'liberonda-forms' ),
			'/mailbox (?:is )?full|over quota|\b552\b|5\.2\.2/i' => __( 'The mailbox is full. The person has to make room first.', 'liberonda-forms' ),
			'/user unknown|no such user|does not exist|\b550\b|5\.1\.1/i' => __( 'The receiving server says that this address does not exist. Check how it is written.', 'liberonda-forms' ),
			'/sender address|from address|5\.7\.60|not owned|send as/i' => __( 'The mail server does not let this user send with your sender address. Use the address of that mailbox as the sender.', 'liberonda-forms' ),
			'/greylist|try again later|\b45[0-2]\b/i' => __( 'The receiving server asks to try later. It is tried again by itself.', 'liberonda-forms' ),
		);
		foreach ( $kinds as $pattern => $text ) {
			if ( preg_match( $pattern, (string) $error ) ) {
				return $text;
			}
		}
		return '';
	}
}
