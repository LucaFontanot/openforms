<?php
/**
 * The e-mail designer: what an e-mail of a form holds, and how it is put together.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * An e-mail is either a text ("message", as ever) or a list of blocks. Both get the look of
 * Mail_Themes and leave through the queue of Mailer.
 */
class Mail_Design {

	/** Longest delay, in the unit it is written in. */
	const MAX_DELAY = array(
		'minutes' => 1440,
		'hours'   => 720,
		'days'    => 365,
	);

	/** Add hooks. */
	public static function init() {
		Form_Parts::add(
			'mail',
			static function ( array $raw ) {
				return Mail_Themes::clean( $raw, Mail_Themes::LOOK + Mail_Themes::FOOTER + array( 'form_colors' => false ) );
			},
			static function ( array $group ) {
				return array(
					'footer'  => $group['footer'],
					'address' => $group['address'],
				);
			}
		);
		Mail_Optin::init();
		Mail_Server::init();
		Rest_Mail::init();
		add_action( 'liberonda_forms_entry_status_changed', array( self::class, 'status_changed' ), 10, 2 );
		foreach ( array( 'approved', 'rejected' ) as $answer ) {
			add_action(
				'liberonda_forms_entry_' . $answer,
				static function ( $entry, $doc ) use ( $answer ) {
					self::answered( (int) $entry['id'], (array) $doc, $answer );
				},
				10,
				2
			);
		}
	}

	/** What the panel needs to know. */
	public static function panel_data() {
		$themes = array();
		foreach ( Mail_Themes::all() as $slug => $theme ) {
			$themes[] = array( 'id' => $slug ) + $theme;
		}
		return array(
			'themes'   => $themes,
			'fonts'    => Mail_Themes::FONTS,
			'social'   => Mail_Themes::SOCIAL,
			'icons'    => LIBERONDA_FORMS_URL . 'assets/mail/',
			'brand'    => Mail_Themes::site(),
			'starters' => Mail_Starters::all(),
			'optin'    => Mail_Optin::defaults(),
			'site'     => wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ),
			'email'    => (string) get_option( 'admin_email' ),
			'from'     => array(
				'name'  => (string) Settings::get( 'mail.from_name' ),
				'email' => (string) Settings::get( 'mail.from_email' ),
			),
			'domain'   => Mail_Check::site_domain(),
		);
	}

	/**
	 * The parts of an e-mail that the designer added, cleaned.
	 *
	 * @param array $item Notification from anywhere.
	 * @return array
	 */
	public static function options( array $item ) {
		$attach = (array) Cleaner::at( $item, 'attach', array() );
		$delay  = (array) Cleaner::at( $item, 'delay', array() );
		$unit   = Cleaner::choice( Cleaner::at( $delay, 'unit' ), array_keys( self::MAX_DELAY ) );
		$amount = Cleaner::whole( Cleaner::at( $delay, 'amount', 1 ) );
		$time   = Cleaner::line( Cleaner::at( $delay, 'time' ) );
		$from   = Cleaner::line( Cleaner::at( $item, 'from_email' ) );
		return array(
			'preheader'  => Cleaner::line( Cleaner::at( $item, 'preheader' ) ),
			'format'     => Cleaner::choice( Cleaner::at( $item, 'format' ), array( 'text', 'blocks' ) ),
			'blocks'     => Mail_Blocks::clean( Cleaner::at( $item, 'blocks', array() ) ),
			'look'       => Mail_Themes::clean( Cleaner::at( $item, 'look', array() ) ),
			'from_name'  => Cleaner::line( Cleaner::at( $item, 'from_name' ) ),
			'from_email' => is_email( $from ) ? $from : '',
			'priority'   => Cleaner::choice( Cleaner::at( $item, 'priority' ), array( 'normal', 'high', 'low' ) ),
			'language'   => Cleaner::choice( Cleaner::at( $item, 'language' ), array( 'form', 'visitor' ) ),
			// The moment it belongs to: the message arrived, or somebody accepted or refused it, or it
			// waits for a place or got one, or its payment is awaited, arrived, failed or went back.
			'event'      => Cleaner::choice( Cleaner::at( $item, 'event' ), array( 'sent', 'approved', 'rejected', 'waiting', 'placed', 'unpaid', 'paid', 'failed', 'refunded' ) ),
			// Whether it waits until the person has confirmed the address.
			'confirmed'  => rest_sanitize_boolean( Cleaner::at( $item, 'confirmed', false ) ),
			'attach'     => array(
				'uploads' => rest_sanitize_boolean( Cleaner::at( $attach, 'uploads', false ) ),
				'csv'     => rest_sanitize_boolean( Cleaner::at( $attach, 'csv', false ) ),
				'files'   => array_slice( array_values( array_unique( array_filter( array_map( 'absint', (array) Cleaner::at( $attach, 'files', array() ) ) ) ) ), 0, 10 ),
			),
			'delay'      => array(
				'mode'   => Cleaner::choice( Cleaner::at( $delay, 'mode' ), array( 'now', 'after', 'date' ) ),
				'amount' => min( self::MAX_DELAY[ $unit ], null === $amount ? 1 : $amount ),
				'unit'   => $unit,
				'field'  => Cleaner::line( Cleaner::at( $delay, 'field' ) ),
				'side'   => Cleaner::choice( Cleaner::at( $delay, 'side' ), array( 'before', 'after' ) ),
				'time'   => preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/D', $time ) ? $time : '09:00',
			),
		);
	}

	/** Texts to translate, beside subject and message. */
	public static function texts( array $item ) {
		$out    = array();
		$prefix = 'notification.' . $item['id'] . '.';
		if ( ! empty( $item['preheader'] ) ) {
			$out[ $prefix . 'preheader' ] = $item['preheader'];
		}
		if ( ! empty( $item['blocks'] ) && self::has_blocks( $item ) ) {
			foreach ( Mail_Blocks::texts( $item['blocks'] ) as $key => $text ) {
				$out[ $prefix . 'blocks.' . $key ] = $text;
			}
		}
		return $out;
	}

	/** The e-mail with translated texts in place. */
	public static function localize( array $item, array $paths ) {
		$prefix = 'notification.' . $item['id'] . '.';
		if ( isset( $paths[ $prefix . 'preheader' ] ) ) {
			$item['preheader'] = $paths[ $prefix . 'preheader' ];
		}
		if ( ! empty( $item['blocks'] ) ) {
			$item['blocks'] = Mail_Blocks::localize( $item['blocks'], $paths, $prefix . 'blocks.' );
		}
		return $item;
	}

	/** Whether the blocks are what is sent. */
	public static function has_blocks( array $item ) {
		return isset( $item['format'] ) && 'blocks' === $item['format'] && ! empty( $item['blocks'] );
	}

	/** Every text of an e-mail in which a {tag} may stand. */
	public static function words( array $item ) {
		return array_merge(
			array( $item['subject'], $item['message'], isset( $item['preheader'] ) ? $item['preheader'] : '' ),
			Mail_Blocks::words( isset( $item['blocks'] ) ? $item['blocks'] : array() )
		);
	}

	/** Field keys an e-mail names in its settings, outside of texts. */
	public static function keys( array $item ) {
		$keys = Mail_Blocks::keys( isset( $item['blocks'] ) ? $item['blocks'] : array() );
		if ( isset( $item['delay'] ) && 'date' === $item['delay']['mode'] && '' !== $item['delay']['field'] ) {
			$keys[] = $item['delay']['field'];
		}
		return $keys;
	}

	/**
	 * Subject and bodies of an e-mail. Call it inside Languages::in().
	 *
	 * @param array      $n     Notification, in the wanted language.
	 * @param array      $doc   Form, in the wanted language.
	 * @param array      $entry Entry.
	 * @param string     $lang  Locale.
	 * @param array|null $brand Brand of the site; the stored one when null.
	 * @return array subject, preheader, html, text.
	 */
	public static function compose( array $n, array $doc, array $entry, $lang, $brand = null ) {
		$ctx     = array(
			'doc'   => $doc,
			'entry' => $entry,
			'lang'  => $lang,
		);
		$look    = Mail_Themes::resolve( $doc, isset( $n['look'] ) ? $n['look'] : array(), $brand );
		$subject = Entries::cut( Merge_Tags::replace( isset( $n['subject'] ) ? $n['subject'] : '', $ctx, 'line' ), 200 );
		$first   = Entries::cut( Merge_Tags::replace( isset( $n['preheader'] ) ? $n['preheader'] : '', $ctx, 'line' ), 200 );
		if ( self::has_blocks( $n ) ) {
			$content = Mail_Render::html( $n['blocks'], $ctx, $look );
			$text    = Mail_Render::text( $n['blocks'], $ctx, $look );
		} else {
			$message = isset( $n['message'] ) && '' !== $n['message'] ? $n['message'] : '{all_fields}';
			$content = Merge_Tags::html( $message, array( 'look' => $look ) + $ctx );
			$text    = Merge_Tags::text( $message, $ctx );
		}
		$broken = Extras::unchecked( $entry );
		if ( $broken ) {
			$content .= '<p><strong>' . esc_html( Extras::warning( $broken ) ) . '</strong></p>';
			$text    .= "\n\n" . Extras::warning( $broken );
		}
		$foot = array_filter( array( $look['footer'], $look['address'] ), 'strlen' );
		return array(
			'subject'   => $subject,
			'preheader' => $first,
			'html'      => Mailer::page( $subject, $content, $lang, '', $look, $first ),
			'text'      => $text . ( $foot ? "\n\n-- \n" . implode( "\n", $foot ) : '' ),
		);
	}

	/**
	 * When an e-mail leaves.
	 *
	 * @param array $n     Notification.
	 * @param array $entry Entry.
	 * @return int|null Unix time, 0 for now, null when the date it counts from is missing.
	 */
	public static function due( array $n, array $entry ) {
		$delay = isset( $n['delay'] ) ? $n['delay'] : array( 'mode' => 'now' );
		if ( 'after' === $delay['mode'] ) {
			$units = array(
				'minutes' => MINUTE_IN_SECONDS,
				'hours'   => HOUR_IN_SECONDS,
				'days'    => DAY_IN_SECONDS,
			);
			return time() + (int) $delay['amount'] * $units[ $delay['unit'] ];
		}
		if ( 'date' !== $delay['mode'] ) {
			return 0;
		}
		$value = isset( $entry['data'][ $delay['field'] ] ) ? $entry['data'][ $delay['field'] ] : '';
		// A period begins with its first day.
		$value = is_array( $value ) ? reset( $value ) : $value;
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}/', $value, $m ) ) {
			return null;
		}
		$date = date_create_immutable( $m[0] . ' ' . $delay['time'], wp_timezone() );
		if ( ! $date ) {
			return null;
		}
		$steps = array(
			'minutes' => ' minutes',
			'hours'   => ' hours',
			'days'    => ' days',
		);
		$date  = $date->modify( ( 'before' === $delay['side'] ? '-' : '+' ) . (int) $delay['amount'] . $steps[ $delay['unit'] ] );
		// A reminder of yesterday helps nobody.
		return $date->getTimestamp() < time() ? null : $date->getTimestamp();
	}

	/** Somebody accepted or refused an entry: the e-mails of that answer leave, those of the other one do not. */
	private static function answered( $entry_id, array $doc, $answer ) {
		global $wpdb;
		$entry = Entries::get( $entry_id );
		if ( ! $entry ) {
			return;
		}
		$other = 'approved' === $answer ? 'rejected' : 'approved';
		foreach ( (array) ( isset( $doc['notifications'] ) ? $doc['notifications'] : array() ) as $n ) {
			if ( isset( $n['event'] ) && $other === $n['event'] ) {
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'failed', last_error = %s WHERE entry_id = %d AND source = %s AND kind = 'notification' AND status = 'queued' AND attempts = 0 AND next_at > %s", Install::table( 'mail' ), __( 'Not sent: the answer to the entry changed before this e-mail left.', 'liberonda-forms' ), $entry_id, $n['id'], current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB
			}
		}
		Notifications::send( $entry, $doc, '', $answer );
	}

	/** An e-mail that waits for its hour does not leave while its entry is spam or in the bin. */
	public static function status_changed( $entry_id, $status ) {
		global $wpdb;
		$gone = in_array( $status, array( 'spam', 'trash', 'quarantine' ), true );
		$from = $gone ? 'queued' : 'held';
		$to   = $gone ? 'held' : 'queued';
		$sql  = "UPDATE %i SET status = %s WHERE entry_id = %d AND kind = 'notification' AND status = %s";
		$args = array( Install::table( 'mail' ), $to, (int) $entry_id, $from );
		if ( $gone ) {
			$sql   .= ' AND attempts = 0 AND next_at > %s';
			$args[] = current_time( 'mysql', true );
		}
		$wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB
	}
}
