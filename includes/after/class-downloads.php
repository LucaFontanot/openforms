<?php
/**
 * Files given to who sends the form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Install;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Mail_Optin;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Settings;
use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * A link is signed, belongs to one entry and one file, and is checked again at every click: the
 * form may have a last day, a number of downloads, and may wait for the address to be confirmed
 * or for an administrator. The address of the file itself is never shown.
 */
class Downloads {

	const ARG = 'liberonda_forms_download';

	const MOST = 20;

	/** The same person coming back within this time goes on with the same download. */
	const SAME = 21600;

	/** Add hooks. */
	public static function init() {
		add_action( 'template_redirect', array( self::class, 'serve' ), 1 );
	}

	/** The part as stored. */
	public static function clean( array $part ) {
		$ids   = array();
		$files = array();
		foreach ( Clean::rows( $part, 'files', self::MOST ) as $file ) {
			$kind    = Cleaner::choice( Cleaner::at( $file, 'kind' ), array( 'media', 'private', 'link' ) );
			$ref     = Cleaner::at( $file, 'ref' );
			$files[] = array(
				'id'   => Cleaner::id( Cleaner::at( $file, 'id' ), 'd', $ids ),
				'kind' => $kind,
				'name' => Clean::line( $file, 'name' ),
				'file' => sanitize_file_name( Clean::line( $file, 'file' ) ),
				'size' => Clean::number( $file, 'size', 0, 0, 999999999 ),
				'ref'  => 'media' === $kind ? (string) absint( is_scalar( $ref ) ? $ref : 0 ) : ( 'private' === $kind && Vault::is_name( $ref ) ? $ref : '' ),
				'url'  => 'link' === $kind ? Clean::url( $file, 'url' ) : '',
				'when' => Cleaner::group( Cleaner::at( $file, 'when', null ) ),
			);
		}
		return Clean::base( $part ) + array(
			'files'        => $files,
			'on_screen'    => Clean::flag( $part, 'on_screen', true ),
			'by_mail'      => Clean::flag( $part, 'by_mail', true ),
			'email_field'  => Clean::key( $part, 'email_field' ),
			'wait'         => Cleaner::choice( Cleaner::at( $part, 'wait' ), array( 'none', 'confirmed', 'approved' ) ),
			'days'         => Clean::number( $part, 'days', 7, 0, 3650 ),
			'limit'        => Clean::number( $part, 'limit', 0, 0, 1000 ),
			'title'        => Clean::line( $part, 'title' ),
			'button'       => Clean::line( $part, 'button', 80 ),
			'subject'      => Clean::line( $part, 'subject' ),
			'mail_message' => Cleaner::rich( Cleaner::at( $part, 'mail_message' ) ),
			'wait_message' => Cleaner::rich( Cleaner::at( $part, 'wait_message' ) ),
		);
	}

	/** What translators see. */
	public static function texts( array $part ) {
		$out = $part['enabled'] ? array_intersect_key( $part, array_flip( array( 'title', 'button', 'subject', 'mail_message', 'wait_message' ) ) ) : array();
		foreach ( $part['enabled'] ? $part['files'] : array() as $file ) {
			$out[ 'name_' . $file['id'] ] = $file['name'];
		}
		return $out;
	}

	/** The words used where the owner wrote none. */
	public static function words() {
		return array(
			'title'        => __( 'Your download', 'liberonda-forms' ),
			'button'       => __( 'Download', 'liberonda-forms' ),
			'subject'      => __( 'Your download from {site:name}', 'liberonda-forms' ),
			'mail_message' => __( "Hello,\n\nthank you. Here is what we promised:\n\n{download}", 'liberonda-forms' ),
			'wait_confirmed' => __( 'Open the link in the e-mail we have just sent you: your download follows at once.', 'liberonda-forms' ),
			'wait_approved'  => __( 'We check every request. Your download follows by e-mail.', 'liberonda-forms' ),
		);
	}

	private static function word( array $part, $key ) {
		$words = self::words();
		return isset( $part[ $key ] ) && '' !== $part[ $key ] ? $part[ $key ] : $words[ $key ];
	}

	/** The files an entry gets: those that exist and whose condition is met. */
	public static function files( array $doc, array $entry ) {
		$part = $doc['settings']['download'];
		$out  = array();
		foreach ( After::active( $doc, 'download', $entry ) ? $part['files'] : array() as $file ) {
			if ( ( 'link' === $file['kind'] ? '' !== $file['url'] : ! in_array( $file['ref'], array( '', '0' ), true ) ) && After::fits( $file['when'], $doc, $entry ) ) {
				$said         = 'name_' . $file['id'];
				$file['name'] = isset( $part[ $said ] ) && '' !== $part[ $said ] ? $part[ $said ] : $file['name'];
				$file['name'] = '' !== $file['name'] ? $file['name'] : ( '' !== $file['file'] ? $file['file'] : __( 'File', 'liberonda-forms' ) );
				$out[]        = $file;
			}
		}
		return $out;
	}

	/** Last moment of the links of an entry; 0 when there is none. */
	private static function until( array $part, array $entry ) {
		if ( ! $part['days'] ) {
			return 0;
		}
		$state = State::read( $entry['id'], 'download', array() );
		$from  = isset( $state['from'] ) ? (int) $state['from'] : strtotime( $entry['created_at'] . ' UTC' );
		return $from + $part['days'] * DAY_IN_SECONDS;
	}

	/** Links for an entry: list of files, each with link, button and until. Empty when they are no longer valid. */
	public static function links( array $doc, array $entry ) {
		$out    = array();
		$files  = self::files( $doc, $entry );
		$part   = $doc['settings']['download'];
		$button = self::word( $part, 'button' );
		if ( ! empty( $entry['sample'] ) ) {
			$until = $part['days'] ? time() + $part['days'] * DAY_IN_SECONDS : 0;
			return array_map(
				static function ( $file ) use ( $button, $until ) {
					return $file + array( 'link' => '#' ) + compact( 'button', 'until' );
				},
				$files
			);
		}
		if ( empty( $entry['id'] ) || ! $files ) {
			return $out;
		}
		$until = self::until( $part, $entry );
		$ttl   = $until ? $until - time() : 10 * YEAR_IN_SECONDS;
		foreach ( $ttl > 0 ? $files : array() as $file ) {
			$out[] = $file + compact( 'button', 'until' ) + array(
				'link' => add_query_arg(
					self::ARG,
					Settings::sign(
						'download',
						array(
							'e' => (int) $entry['id'],
							'f' => $file['id'],
						),
						$ttl
					),
					home_url( '/' )
				),
			);
		}
		return $out;
	}

	/** Why the files of an entry are not given yet: '', "confirmed" or "approved". */
	public static function waiting( array $doc, array $entry, $name = 'download' ) {
		$wait = $doc['settings'][ $name ]['wait'];
		if ( 'confirmed' === $wait && Mail_Optin::CONFIRMED !== Mail_Optin::state( $entry['id'] ) ) {
			return $wait;
		}
		return 'approved' === $wait && 'approved' !== Approval::state( $entry['id'] ) ? $wait : '';
	}

	/** What the thank-you screen says: the links, or why they are still to come. */
	public static function screen( array $doc, array $entry ) {
		$part = $doc['settings']['download'];
		if ( ! $part['on_screen'] || ! self::files( $doc, $entry ) ) {
			return '';
		}
		$html = '<h3 class="lbf-after-title">' . esc_html( self::word( $part, 'title' ) ) . '</h3>';
		if ( 'none' !== $part['wait'] && ( ! empty( $entry['sample'] ) || self::waiting( $doc, $entry ) ) ) {
			$words = self::words();
			return '<div class="lbf-after-files">' . $html . wpautop( '' !== $part['wait_message'] ? wp_kses_post( $part['wait_message'] ) : esc_html( $words[ 'wait_' . $part['wait'] ] ) ) . '</div>';
		}
		$links = self::links( $doc, $entry );
		return $links ? '<div class="lbf-after-files">' . $html . File_Card::screen( $links, $links[0]['button'], $links[0]['until'] ) . '</div>' : '';
	}

	/** Sends the files at once, or waits. */
	public static function run( array $entry, array $doc ) {
		if ( ! self::waiting( $doc, $entry ) ) {
			self::released( $entry, $doc );
		}
	}

	/**
	 * What was waited for has happened: the days count from now, and the e-mail goes, once. It is
	 * marked as done only when the e-mail is in the queue: until then it counts as failed, so what a
	 * stopped process leaves behind can be done again.
	 */
	public static function released( array $entry, array $doc ) {
		$id = (int) $entry['id'];
		if ( self::waiting( $doc, $entry ) || ! self::files( $doc, $entry ) || null !== State::read( $id, 'download_sent' ) ) {
			return;
		}
		if ( ! Counter::lock( 'download' . $id, 10 ) ) {
			State::failed( $id, 'download' );
			return;
		}
		try {
			if ( null !== State::read( $id, 'download_sent' ) ) {
				return;
			}
			State::failed( $id, 'download' );
			State::change(
				$id,
				static function ( array $all ) {
					$all['download'] = array( 'from' => time() ) + ( isset( $all['download'] ) ? (array) $all['download'] : array() );
					return $all;
				}
			);
			if ( $doc['settings']['download']['by_mail'] && ! self::queued( $id ) ) {
				self::mail( $entry, $doc );
			}
			State::once( $id, 'download_sent' );
		} finally {
			Counter::unlock( 'download' . $id );
		}
	}

	/** Whether the e-mail with the links of an entry was written already. */
	private static function queued( $entry_id ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE entry_id = %d AND kind = 'download' LIMIT 1", Install::table( 'mail' ), $entry_id ) );
	}

	/** The e-mail with the links. */
	public static function mail( array $entry, array $doc, $asked = false ) {
		$to = Clean::address( $doc, $entry, $doc['settings']['download']['email_field'] );
		return Letter::send(
			$entry,
			$doc,
			$to,
			'download',
			static function ( array $local ) {
				$part    = $local['settings']['download'];
				$message = self::word( $part, 'mail_message' );
				return array(
					'subject' => self::word( $part, 'subject' ),
					'html'    => false === strpos( $message, '{download' ) ? $message . "\n\n{download}" : $message,
				);
			},
			$asked
		);
	}

	/** Gives the links of an entry new days and a new count, from the panel. */
	public static function renew( array $entry ) {
		State::change(
			$entry['id'],
			static function ( array $all ) {
				$old             = isset( $all['download'] ) ? (array) $all['download'] : array();
				$all['download'] = array(
					'from'  => time(),
					'log'   => isset( $old['log'] ) ? $old['log'] : array(),
					'total' => isset( $old['total'] ) ? $old['total'] : 0,
				);
				return $all;
			}
		);
	}

	/**
	 * Counts one download of an entry, unless it goes on with one already counted.
	 *
	 * @return bool False when no more are allowed.
	 */
	public static function count( $entry_id, $file_id, $limit, $who ) {
		$allowed = false;
		$who     = substr( Counter::hash( $file_id . '|' . $who ), 0, 16 );
		// What could not be counted is not given: the limit holds also while the site is busy.
		$counted = State::change(
			$entry_id,
			static function ( array $all ) use ( $file_id, $limit, $who, &$allowed ) {
				$state = isset( $all['download'] ) ? (array) $all['download'] : array();
				$seen  = isset( $state['seen'] ) ? (array) $state['seen'] : array();
				$seen  = array_filter(
					$seen,
					static function ( $time ) {
						return $time > time() - self::SAME;
					}
				);
				if ( isset( $seen[ $who ] ) ) {
					$allowed = true;
					return null;
				}
				$n = isset( $state['count'][ $file_id ] ) ? (int) $state['count'][ $file_id ] : 0;
				if ( $limit && $n >= $limit ) {
					return null;
				}
				$state['count'][ $file_id ] = $n + 1;
				$state['total']             = ( isset( $state['total'] ) ? (int) $state['total'] : 0 ) + 1;
				$state['seen']              = array_slice( $seen + array( $who => time() ), -50, null, true );
				$state['log'][]             = array( $file_id, time() );
				$state['log']               = array_slice( $state['log'], -50 );
				$all['download']            = $state;
				return $all;
			}
		);
		return $counted || $allowed;
	}

	/** Answers the address of a file. */
	public static function serve() {
		if ( ! isset( $_GET[ self::ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is signed.
			return;
		}
		$token = is_string( $_GET[ self::ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$head  = isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === $_SERVER['REQUEST_METHOD'];
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$found = self::open( $token, $head ? null : Counter::client_ip() . '|' . $agent );
		if ( isset( $found['path'] ) ) {
			File_Server::send( $found['path'], $found['name'], $found['mime'] );
		}
		if ( isset( $found['url'] ) ) {
			File_Server::own_headers();
			wp_redirect( $found['url'], 302, 'Liberonda Forms' ); // phpcs:ignore WordPress.Security.SafeRedirect -- an address the owner wrote in the form.
			exit;
		}
		Page::show( $found['title'], $found['text'], $found['status'], $found['lang'] );
	}

	/**
	 * What a token opens.
	 *
	 * @param string      $token Token.
	 * @param string|null $who   Who asks, for the count; null to count nothing.
	 * @return array { path, name, mime }, { url } or { title, text, status, lang }.
	 */
	public static function open( $token, $who ) {
		$data  = strlen( $token ) < 2000 ? Settings::unsign( 'download', $token ) : null;
		$entry = $data ? Entries::get( (int) $data['e'] ) : null;
		$lang  = $entry && $entry['lang'] ? $entry['lang'] : get_locale();
		return Languages::in(
			$lang,
			static function () use ( $data, $entry, $who, $lang ) {
				$no  = static function ( $title, $text, $status ) use ( $lang ) {
					return compact( 'title', 'text', 'status', 'lang' );
				};
				$old = $no( __( 'This link is no longer valid.', 'liberonda-forms' ), __( 'It has expired or was already used. Ask the site for a new one, or fill in the form again.', 'liberonda-forms' ), 410 );
				if ( ! $entry || in_array( $entry['status'], array( 'spam', 'trash' ), true ) ) {
					return array( 'status' => 404 ) + $old;
				}
				if ( 'quarantine' === $entry['status'] ) {
					return $no( __( 'Almost there', 'liberonda-forms' ), __( 'Your request is being checked. Try this link again later.', 'liberonda-forms' ), 403 );
				}
				$doc  = Schema::localize( Entries::doc( $entry ), $lang );
				$file = null;
				foreach ( $doc ? self::files( $doc, $entry ) : array() as $one ) {
					$file = $one['id'] === $data['f'] ? $one : $file;
				}
				if ( ! $file ) {
					return array( 'status' => 404 ) + $old;
				}
				$wait = self::waiting( $doc, $entry );
				if ( $wait ) {
					$words = self::words();
					return $no( __( 'Almost there', 'liberonda-forms' ), $words[ 'wait_' . $wait ], 403 );
				}
				// The token may be older than days that were made fewer.
				$until = self::until( $doc['settings']['download'], $entry );
				if ( $until && $until < time() ) {
					return $old;
				}
				$found = self::source( $file );
				if ( ! $found ) {
					return $no( __( 'The file is not there.', 'liberonda-forms' ), __( 'It was moved or deleted. Please tell the site.', 'liberonda-forms' ), 404 );
				}
				if ( null !== $who && ! self::count( $entry['id'], $file['id'], $doc['settings']['download']['limit'], $who ) ) {
					return $old;
				}
				return $found;
			}
		);
	}

	/** Whether a file can be given: it was chosen and is still there. */
	public static function exists( array $file ) {
		$chosen = 'link' === $file['kind'] ? '' !== $file['url'] : ! in_array( $file['ref'], array( '', '0' ), true );
		return $chosen && null !== self::source( $file );
	}

	/** Where a file is: { path, name, mime } or { url }; null when it is gone. */
	private static function source( array $file ) {
		if ( 'link' === $file['kind'] ) {
			return array( 'url' => $file['url'] );
		}
		if ( 'private' === $file['kind'] ) {
			$path = Vault::path( $file['ref'] );
			$type = wp_check_filetype( $file['file'] );
			return $path ? array(
				'path' => $path,
				'name' => '' !== $file['file'] ? $file['file'] : $file['name'],
				'mime' => $type['type'] ? $type['type'] : 'application/octet-stream',
			) : null;
		}
		$id   = (int) $file['ref'];
		$path = 'attachment' === get_post_type( $id ) ? (string) get_attached_file( $id ) : '';
		if ( $path && is_file( $path ) ) {
			return array(
				'path' => $path,
				'name' => wp_basename( $path ),
				'mime' => (string) get_post_mime_type( $id ),
			);
		}
		// The library of some sites lives on another server.
		$url = $path ? wp_get_attachment_url( $id ) : '';
		return $url && wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ? array( 'url' => $url ) : null;
	}
}
