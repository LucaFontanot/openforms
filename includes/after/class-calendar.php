<?php
/**
 * The appointment of an entry, for the calendar of the person.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Letters;
use Liberonda\Forms\Merge_Tags;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A file every calendar reads, and links to those that live on the web. The links hold the
 * details, so they leave the site only when the person follows one.
 */
class Calendar {

	const ARG = 'liberonda_forms_ics';

	/** Add hooks. */
	public static function init() {
		add_action( 'template_redirect', array( self::class, 'serve' ), 1 );
	}

	/** The part as stored. */
	public static function clean( array $part ) {
		$date = Clean::line( $part, 'date', 16 );
		return Clean::base( $part ) + array(
			'source'       => Cleaner::choice( Cleaner::at( $part, 'source' ), array( 'field', 'fixed' ) ),
			'date_field'   => Clean::key( $part, 'date_field' ),
			'time_field'   => Clean::key( $part, 'time_field' ),
			'date'         => preg_match( '/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2})?$/D', str_replace( 'T', ' ', $date ) ) ? str_replace( 'T', ' ', $date ) : '',
			'minutes'      => Clean::number( $part, 'minutes', 60, 5, 43200 ),
			'title'        => Clean::line( $part, 'title' ),
			'place'        => Clean::line( $part, 'place', 300 ),
			'details'      => Clean::line( $part, 'details', 1000 ),
			'web'          => Clean::flag( $part, 'web', true ),
		);
	}

	/** What translators see. */
	public static function texts( array $part ) {
		return $part['enabled'] ? array_intersect_key( $part, array_flip( array( 'title', 'place', 'details' ) ) ) : array();
	}

	/**
	 * The appointment of an entry.
	 *
	 * @param array $doc   Document, localised.
	 * @param array $entry Entry.
	 * @return array|null { title, place, details, from, to, day }: moments, or days when "day".
	 */
	public static function event( array $doc, array $entry ) {
		if ( ! After::active( $doc, 'calendar', $entry ) ) {
			return null;
		}
		$part = $doc['settings']['calendar'];
		$ctx  = array(
			'doc'   => $doc,
			'entry' => $entry,
			'lang'  => $entry['lang'],
		);
		$last = '';
		if ( 'fixed' === $part['source'] ) {
			$first = $part['date'];
		} else {
			$value = isset( $entry['data'][ $part['date_field'] ] ) ? $entry['data'][ $part['date_field'] ] : '';
			if ( is_array( $value ) ) {
				$last  = isset( $value['to'] ) ? (string) $value['to'] : '';
				$value = isset( $value['from'] ) ? $value['from'] : reset( $value );
			}
			$time  = isset( $entry['data'][ $part['time_field'] ] ) ? $entry['data'][ $part['time_field'] ] : '';
			$first = is_string( $value ) ? substr( str_replace( 'T', ' ', $value ), 0, 16 ) : '';
			if ( 10 === strlen( $first ) && is_string( $time ) && preg_match( '/^\d{2}:\d{2}/', $time ) ) {
				$first .= ' ' . substr( $time, 0, 5 );
			}
		}
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})( \d{2}:\d{2})?$/D', $first, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		$zone  = wp_timezone();
		$whole = empty( $m[4] );
		$from  = date_create_immutable( $first, $zone );
		if ( ! $from ) {
			return null;
		}
		if ( $whole ) {
			// The day after the last one, as calendars write it.
			$end = preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $last ) && $last >= $first ? date_create_immutable( $last, $zone ) : $from;
			$to  = $end->modify( '+1 day' );
		} else {
			$to = $from->modify( '+' . $part['minutes'] . ' minutes' );
		}
		return array(
			'title'   => Merge_Tags::replace( '' !== $part['title'] ? $part['title'] : '{form:title}', $ctx, 'line' ),
			'place'   => Merge_Tags::replace( $part['place'], $ctx, 'line' ),
			'details' => Merge_Tags::replace( $part['details'], $ctx, 'text' ),
			'from'    => $from,
			'to'      => $to,
			'day'     => $whole,
		);
	}

	/** A line of the file: its characters made safe, folded at 75 bytes without cutting a letter. */
	private static function line( $name, $text ) {
		$text = str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\\;', '\\,', '\\n', '\\n', '' ), (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text ) );
		$line = $name . ':' . $text;
		$out  = '';
		while ( strlen( $line ) > 73 ) {
			$piece = Letters::cut( $line, 73 );
			$out  .= $piece . "\r\n ";
			$line  = substr( $line, strlen( $piece ) );
		}
		return $out . $line . "\r\n";
	}

	private static function moment( \DateTimeImmutable $time, $day ) {
		return $day ? $time->format( 'Ymd' ) : $time->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
	}

	/** The file. */
	public static function ics( array $event, $entry_id ) {
		$kind = $event['day'] ? ';VALUE=DATE' : '';
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Liberonda Forms//EN\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\nBEGIN:VEVENT\r\n"
			. self::line( 'UID', 'liberonda-forms-' . (int) $entry_id . '@' . $host )
			. 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ) . "\r\n"
			. "DTSTART$kind:" . self::moment( $event['from'], $event['day'] ) . "\r\n"
			. "DTEND$kind:" . self::moment( $event['to'], $event['day'] ) . "\r\n"
			. self::line( 'SUMMARY', $event['title'] )
			. ( '' !== $event['place'] ? self::line( 'LOCATION', $event['place'] ) : '' )
			. ( '' !== $event['details'] ? self::line( 'DESCRIPTION', $event['details'] ) : '' )
			. "END:VEVENT\r\nEND:VCALENDAR\r\n";
	}

	/** Links of an entry: list of { name, link }. */
	public static function links( array $doc, array $entry ) {
		$sample = ! empty( $entry['sample'] );
		$event  = $sample || ! empty( $entry['id'] ) ? self::event( $doc, $entry ) : null;
		if ( ! $event && ! ( $sample && After::active( $doc, 'calendar', $entry ) ) ) {
			return array();
		}
		$out = array(
			array(
				'name' => __( 'Calendar file', 'liberonda-forms' ),
				'link' => $sample ? '#' : add_query_arg( self::ARG, Settings::sign( 'ics', array( 'e' => (int) $entry['id'] ), YEAR_IN_SECONDS ), home_url( '/' ) ),
			),
		);
		if ( ! $doc['settings']['calendar']['web'] ) {
			return $out;
		}
		if ( $sample ) {
			$google  = '#';
			$outlook = '#';
		} else {
			$iso     = static function ( $time ) use ( $event ) {
				return $event['day'] ? $time->format( 'Y-m-d' ) : $time->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
			};
			$google  = 'https://calendar.google.com/calendar/render?' . http_build_query(
				array(
					'action'   => 'TEMPLATE',
					'text'     => $event['title'],
					'dates'    => self::moment( $event['from'], $event['day'] ) . '/' . self::moment( $event['to'], $event['day'] ),
					'details'  => $event['details'],
					'location' => $event['place'],
				),
				'',
				'&',
				PHP_QUERY_RFC3986
			);
			$outlook = 'https://outlook.live.com/calendar/0/deeplink/compose?' . http_build_query(
				array(
					'path'     => '/calendar/action/compose',
					'rru'      => 'addevent',
					'subject'  => $event['title'],
					'startdt'  => $iso( $event['from'] ),
					'enddt'    => $iso( $event['to'] ),
					'allday'   => $event['day'] ? 'true' : 'false',
					'body'     => $event['details'],
					'location' => $event['place'],
				),
				'',
				'&',
				PHP_QUERY_RFC3986
			);
		}
		array_unshift( $out, array( 'name' => 'Google', 'link' => $google ), array( 'name' => 'Outlook', 'link' => $outlook ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		return $out;
	}

	/** What the thank-you screen says. */
	public static function screen( array $doc, array $entry ) {
		$html = '';
		foreach ( self::links( $doc, $entry ) as $link ) {
			$html .= '<a class="lbf-after-link" href="' . esc_url( $link['link'] ) . '" rel="nofollow noopener noreferrer"' . ( 0 === strpos( $link['link'], home_url() ) ? '' : ' target="_blank"' ) . '>' . esc_html( $link['name'] ) . '</a> ';
		}
		return $html ? '<div class="lbf-after-calendar"><h3 class="lbf-after-title">' . esc_html__( 'Add it to your calendar', 'liberonda-forms' ) . '</h3><p>' . $html . '</p></div>' : '';
	}

	/** Answers the address of the file. */
	public static function serve() {
		if ( ! isset( $_GET[ self::ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is signed.
			return;
		}
		$token = is_string( $_GET[ self::ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$file  = self::open( $token );
		if ( '' === $file ) {
			Page::show( __( 'This link is no longer valid.', 'liberonda-forms' ), __( 'The appointment is not there any more.', 'liberonda-forms' ), 404, get_locale() );
		}
		File_Server::own_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="appointment.ics"' );
		echo $file; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a calendar file, escaped as such.
		exit;
	}

	/** The file a token opens, or ''. */
	public static function open( $token ) {
		$data  = strlen( $token ) < 2000 ? Settings::unsign( 'ics', $token ) : null;
		$entry = $data ? Entries::get( (int) $data['e'] ) : null;
		if ( ! $entry || in_array( $entry['status'], array( 'spam', 'trash' ), true ) ) {
			return '';
		}
		return Languages::in(
			$entry['lang'] ? $entry['lang'] : get_locale(),
			static function () use ( $entry ) {
				$doc   = Entries::doc( $entry );
				$event = $doc ? self::event( Schema::localize( $doc, $entry['lang'] ), $entry ) : null;
				return $event ? self::ics( $event, $entry['id'] ) : '';
			}
		);
	}
}
