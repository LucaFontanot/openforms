<?php
/**
 * A PDF of every entry.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Merge_Tags;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Settings;
use Liberonda\Forms\Spam\Counter;
use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Made the first time somebody needs it, an e-mail or a person, and kept for some days in the
 * closed folder. It is always the document of the version the entry was sent with.
 */
class Pdf {

	const ARG = 'liberonda_forms_pdf';

	const BLOCKS = array( 'text', 'heading', 'answers', 'signature', 'qr', 'image', 'line', 'space', 'break' );

	const MOST = 60;

	/** Entries in one ZIP. */
	const ZIP = 100;

	/** Add hooks. */
	public static function init() {
		add_action( 'template_redirect', array( self::class, 'serve' ), 1 );
		add_filter( 'liberonda_forms_mail_attachments', array( self::class, 'attach' ), 10, 4 );
		add_action( 'admin_post_liberonda_forms_pdf', array( self::class, 'panel_file' ) );
		add_action( 'admin_post_liberonda_forms_pdf_zip', array( self::class, 'panel_zip' ) );
		add_action( 'liberonda_forms_entry_deleted', array( self::class, 'forget' ), 10, 2 );
		add_action( 'liberonda_forms_entry_updated', array( self::class, 'forget' ), 10, 2 );
		add_action( 'liberonda_forms_form_deleted', array( self::class, 'forget_form' ) );
	}

	/** The documents of an entry that is gone or has other answers now. */
	public static function forget( $entry_id, $entry ) {
		if ( is_array( $entry ) && isset( $entry['form_id'] ) ) {
			Vault::delete_like( self::start( $entry['form_id'], $entry_id ) );
		}
	}

	/** The documents of all the entries of a deleted form. */
	public static function forget_form( $form_id ) {
		Vault::delete_like( self::start( $form_id ) );
	}

	/** The part as stored. */
	public static function clean( array $part ) {
		$ids    = array();
		$blocks = array();
		foreach ( Clean::rows( $part, 'blocks', self::MOST ) as $row ) {
			$blocks[] = array(
				'id'    => Cleaner::id( Cleaner::at( $row, 'id' ), 'p', $ids ),
				'type'  => Cleaner::choice( Cleaner::at( $row, 'type' ), self::BLOCKS ),
				'text'  => Clean::line( $row, 'text', 600 ),
				'html'  => Cleaner::rich( Cleaner::at( $row, 'html' ) ),
				'align' => Cleaner::choice( Cleaner::at( $row, 'align' ), array( 'start', 'center', 'end' ) ),
				'size'  => Cleaner::choice( Cleaner::at( $row, 'size', 'medium' ), array( 'medium', 'small', 'large' ) ),
				'field' => Clean::key( $row, 'field' ),
				'keys'  => Clean::keys( $row, 'keys' ),
				'image' => Clean::number( $row, 'image', 0, 0, PHP_INT_MAX ),
			);
		}
		$attach = array();
		foreach ( (array) Cleaner::at( $part, 'attach', array() ) as $id ) {
			if ( is_string( $id ) && preg_match( '/^[A-Za-z0-9_-]{1,40}$/D', $id ) ) {
				$attach[] = $id;
			}
		}
		return Clean::base( $part ) + array(
			'template'  => Cleaner::choice( Cleaner::at( $part, 'template', 'summary' ), Pdf_Starters::NAMES ),
			'paper'     => Cleaner::choice( Cleaner::at( $part, 'paper', 'A4' ), array_keys( Pdf_Engine::PAPER ) ),
			'landscape' => Clean::flag( $part, 'landscape' ),
			'margin'    => Clean::number( $part, 'margin', 18, 8, 50 ),
			'color'     => Clean::color( $part, 'color' ),
			'font'      => Cleaner::choice( Cleaner::at( $part, 'font', 'sans' ), array_keys( Pdf_Document::FONTS ) ),
			'logo'      => Clean::number( $part, 'logo', 0, 0, PHP_INT_MAX ),
			'title'     => Clean::line( $part, 'title', 300 ),
			'header'    => Clean::line( $part, 'header', 300 ),
			'footer'    => Clean::line( $part, 'footer', 300 ),
			'numbers'   => Clean::flag( $part, 'numbers', true ),
			'name'      => Clean::line( $part, 'name', 150 ),
			'attach'    => array_slice( array_values( array_unique( $attach ) ), 0, 50 ),
			'on_screen' => Clean::flag( $part, 'on_screen', true ),
			'wait'      => Cleaner::choice( Cleaner::at( $part, 'wait' ), array( 'none', 'confirmed', 'approved' ) ),
			'days'      => Clean::number( $part, 'days', 30, 0, 3650 ),
			'blocks'    => $blocks,
		);
	}

	/** What translators see. */
	public static function texts( array $part ) {
		if ( ! $part['enabled'] ) {
			return array();
		}
		$out = array_intersect_key( $part, array_flip( array( 'title', 'header', 'footer', 'name' ) ) );
		foreach ( $part['blocks'] as $block ) {
			$out[ 'block_' . $block['id'] . '_text' ] = $block['text'];
			$out[ 'block_' . $block['id'] . '_html' ] = $block['html'];
		}
		return $out;
	}

	/** The blocks with their translated words; those of the template while the owner has none. */
	public static function blocks( array $part, array $doc ) {
		$blocks = $part['blocks'];
		if ( ! $blocks ) {
			$all    = Pdf_Starters::all();
			$filled = self::clean( array( 'blocks' => $all[ $part['template'] ]['blocks'] ) );
			$types  = array_column( $doc['fields'], 'key', 'type' );
			$name   = isset( $types['name'] ) ? $types['name'] : ( isset( $types['text'] ) ? $types['text'] : 'name' );
			foreach ( $filled['blocks'] as $i => $block ) {
				$filled['blocks'][ $i ]['text'] = str_replace( '{field:name}', '{field:' . $name . '}', $block['text'] );
			}
			return $filled['blocks'];
		}
		foreach ( $blocks as $i => $block ) {
			foreach ( array( 'text', 'html' ) as $key ) {
				$said = 'block_' . $block['id'] . '_' . $key;
				if ( isset( $part[ $said ] ) && '' !== $part[ $said ] ) {
					$blocks[ $i ][ $key ] = $part[ $said ];
				}
			}
		}
		return $blocks;
	}

	private static function lang( array $entry ) {
		return ! empty( $entry['lang'] ) ? $entry['lang'] : get_locale();
	}

	/** The name of the file, without anything a disk would refuse. */
	public static function name( array $doc, array $entry ) {
		$part = $doc['settings']['pdf'];
		$name = Merge_Tags::replace(
			'' !== $part['name'] ? $part['name'] : '{form:title} {entry:id}',
			array(
				'doc'   => $doc,
				'entry' => $entry,
				'lang'  => self::lang( $entry ),
			),
			'line'
		);
		$name = trim( (string) preg_replace( '/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', $name ), " .\t" );
		return ( '' === $name ? 'document' : mb_substr( $name, 0, 120 ) ) . '.pdf';
	}

	/**
	 * The finished document.
	 *
	 * @param array $entry Entry.
	 * @param array $doc   Form with the part "pdf" on.
	 * @return array { path, name }. Throws when it cannot be made.
	 */
	public static function file( array $entry, array $doc ) {
		$lang = self::lang( $entry );
		return Languages::in(
			$lang,
			static function () use ( $entry, $doc, $lang ) {
				$local = Schema::localize( $doc, $lang );
				$ref   = self::ref( $entry, $doc );
				$path  = Vault::path( $ref );
				if ( ! $path ) {
					$path = Vault::write( $ref, Pdf_Document::make( $local, $entry, $lang ) );
				}
				if ( ! $path ) {
					throw new \RuntimeException( 'The PDF could not be written.' );
				}
				return array(
					'path' => $path,
					'name' => self::name( $local, $entry ),
				);
			}
		);
	}

	/** The link of an entry: list of one { name, link }, or empty. */
	public static function links( array $doc, array $entry ) {
		if ( ! After::active( $doc, 'pdf', $entry ) ) {
			return array();
		}
		$sample = ! empty( $entry['sample'] );
		if ( ! $sample && ( empty( $entry['id'] ) || Downloads::waiting( $doc, $entry, 'pdf' ) ) ) {
			return array();
		}
		$days = $doc['settings']['pdf']['days'];
		return array(
			array(
				'name'   => self::name( $doc, $entry ),
				'file'   => 'file.pdf',
				'button' => __( 'Download the PDF', 'liberonda-forms' ),
				'until'  => $days ? time() + $days * DAY_IN_SECONDS : 0,
				'link'   => $sample ? '#' : add_query_arg( self::ARG, Settings::sign( 'pdf', array( 'e' => (int) $entry['id'] ), $days ? $days * DAY_IN_SECONDS : 10 * YEAR_IN_SECONDS ), home_url( '/' ) ),
			),
		);
	}

	/** What the thank-you screen says. */
	public static function screen( array $doc, array $entry ) {
		$html = '';
		foreach ( $doc['settings']['pdf']['on_screen'] ? self::links( $doc, $entry ) : array() as $link ) {
			$html .= '<p class="lbf-after-pdf"><a class="lbf-after-button wp-element-button" href="' . esc_url( $link['link'] ) . '" rel="nofollow">' . esc_html__( 'Download the PDF', 'liberonda-forms' ) . '</a></p>';
		}
		return $html;
	}

	/** Answers the private address. */
	public static function serve() {
		if ( ! isset( $_GET[ self::ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is signed.
			return;
		}
		$token = is_string( $_GET[ self::ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$found = self::open( $token );
		if ( isset( $found['path'] ) ) {
			File_Server::send( $found['path'], $found['name'], 'application/pdf', true );
		}
		Page::show( $found['title'], $found['text'], $found['status'], get_locale() );
	}

	/** What a token opens: { path, name } or { title, text, status }. */
	public static function open( $token ) {
		$no    = static function ( $title, $text, $status ) {
			return compact( 'title', 'text', 'status' );
		};
		$data  = strlen( $token ) < 2000 ? Settings::unsign( 'pdf', $token ) : null;
		$entry = $data ? Entries::get( (int) $data['e'] ) : null;
		$doc   = $entry && ! in_array( $entry['status'], array( 'spam', 'trash', 'quarantine' ), true ) ? Entries::doc( $entry ) : null;
		if ( ! $doc || ! After::active( $doc, 'pdf', $entry ) || Downloads::waiting( $doc, $entry, 'pdf' ) ) {
			return $no( __( 'This link is no longer valid.', 'liberonda-forms' ), __( 'The document is not there any more. Ask the site for it.', 'liberonda-forms' ), 404 );
		}
		// Making one costs the server a second: few people at a time.
		if ( ! Counter::lock( 'pdf' . (int) $entry['id'], 15 ) ) {
			return $no( __( 'The site is busy.', 'liberonda-forms' ), __( 'Try again in a minute.', 'liberonda-forms' ), 503 );
		}
		try {
			return self::file( $entry, $doc );
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			return $no( __( 'The document could not be made.', 'liberonda-forms' ), __( 'Please tell the site.', 'liberonda-forms' ), 500 );
		} finally {
			Counter::unlock( 'pdf' . (int) $entry['id'] );
		}
	}

	/**
	 * The document for an e-mail. When making it ended the whole process, for want of memory or
	 * time, it is not tried again for a day: the e-mail is worth more than its file.
	 */
	private static function once( array $entry, array $doc ) {
		$id = (int) $entry['id'];
		// A process that dies gives its lock back, so a mark without a lock is of one that died.
		if ( ! Counter::lock( 'pdf' . $id, 30 ) ) {
			throw new \RuntimeException( esc_html__( 'the site was busy making it.', 'liberonda-forms' ) );
		}
		try {
			if ( ! self::made( $entry, $doc ) ) {
				if ( (int) State::read( $id, 'pdf_try', 0 ) > time() - DAY_IN_SECONDS ) {
					throw new \RuntimeException( esc_html__( 'the last time, making it stopped the process. The server may need more memory (memory_limit) or time (max_execution_time).', 'liberonda-forms' ) );
				}
				State::set( $id, 'pdf_try', time() );
				try {
					return self::file( $entry, $doc );
				} finally {
					State::set( $id, 'pdf_try', 0 );
				}
			}
			return self::file( $entry, $doc );
		} finally {
			Counter::unlock( 'pdf' . $id );
		}
	}

	/** How the names of all the documents of a form, or of one entry, begin: it is how they are found. */
	private static function start( $form_id, $entry_id = 0 ) {
		$form = substr( Vault::name_for( 'pdf|form|' . (int) $form_id ), 0, 12 );
		return $entry_id ? $form . substr( Vault::name_for( 'pdf|entry|' . (int) $entry_id ), 0, 10 ) : $form;
	}

	/** Name in the folder of the document of an entry as it is now. */
	private static function ref( array $entry, array $doc ) {
		$made_of = Vault::name_for( 'pdf|' . $entry['id'] . '|' . md5( wp_json_encode( array( $entry['data'], $entry['updated_at'], $doc, Pdf_Fonts::more(), LIBERONDA_FORMS_VERSION ) ) ) );
		return self::start( $entry['form_id'], $entry['id'] ) . substr( $made_of, 0, 10 ) . '.bin';
	}

	/** Whether that document is there already. */
	private static function made( array $entry, array $doc ) {
		return (bool) Vault::path( self::ref( $entry, $doc ) );
	}

	/** Adds the document to the e-mails the owner chose. */
	public static function attach( $files, $entry, $doc, $mail ) {
		if ( ! is_array( $entry ) || ! is_array( $doc ) || empty( $mail['notification'] ) || empty( $doc['settings']['pdf'] ) || ! in_array( (string) $mail['notification'], $doc['settings']['pdf']['attach'], true ) || ! After::active( $doc, 'pdf', $entry ) ) {
			return $files;
		}
		try {
			$made = self::once( $entry, $doc );
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			/* translators: %s: reason. */
			Entries::note( $entry['id'], sprintf( __( 'An e-mail about this entry goes without its PDF: %s', 'liberonda-forms' ), $e->getMessage() ), 'event', 0 );
			return $files;
		}
		$path = $made['path'];
		if ( defined( 'LIBERONDA_FORMS_PRIVATE_DIR' ) && LIBERONDA_FORMS_PRIVATE_DIR ) {
			// The mailer sends files of the uploads, or of the temporary folder under this name.
			$temp = trailingslashit( get_temp_dir() ) . 'lbf-mail-' . bin2hex( random_bytes( 8 ) );
			$path = copy( $path, $temp ) ? $temp : $path;
		}
		$files                  = is_array( $files ) ? $files : array();
		$files[ $made['name'] ] = $path;
		return $files;
	}

	/** The form of an entry for somebody of the site: with the PDF of today when it had none then. */
	public static function panel_doc( array $entry ) {
		$doc = Entries::doc( $entry );
		if ( ! $doc || ! empty( $doc['settings']['pdf']['enabled'] ) ) {
			return $doc;
		}
		$form = Forms::get( (int) $entry['form_id'] );
		if ( empty( $form['doc']['settings']['pdf']['enabled'] ) ) {
			return null;
		}
		$doc['settings']['pdf'] = $form['doc']['settings']['pdf'];
		return $doc;
	}

	private static function may() {
		check_admin_referer( 'liberonda_forms_pdf' );
		if ( ! current_user_can( 'liberonda_forms_read_entries' ) ) {
			wp_die( esc_html__( 'You may not see entries.', 'liberonda-forms' ), '', array( 'response' => 403 ) );
		}
	}

	/** The button on the page of an entry. */
	public static function panel_file() {
		self::may();
		$entry = Entries::get( isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in may().
		$doc   = $entry ? self::panel_doc( $entry ) : null;
		if ( ! $doc ) {
			wp_die( esc_html__( 'This entry has no PDF.', 'liberonda-forms' ), '', array( 'response' => 404 ) );
		}
		try {
			$file = self::file( $entry, $doc );
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			wp_die( esc_html( __( 'The document could not be made.', 'liberonda-forms' ) . ' ' . $e->getMessage() ), '', array( 'response' => 500 ) );
		}
		File_Server::send( $file['path'], $file['name'], 'application/pdf', true );
	}

	/** Many documents in one file. */
	public static function panel_zip() {
		self::may();
		$ids = isset( $_REQUEST['ids'] ) ? wp_parse_id_list( sanitize_text_field( wp_unslash( $_REQUEST['ids'] ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in may().
		try {
			$path = self::zip( $ids );
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			wp_die( esc_html( $e->getMessage() ), '', array( 'response' => 500 ) );
		}
		register_shutdown_function( 'wp_delete_file', $path );
		File_Server::send( $path, 'entries-' . wp_date( 'Y-m-d' ) . '.zip', 'application/zip' );
	}

	/** Path of a ZIP with the documents of some entries. */
	public static function zip( array $ids ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			throw new \RuntimeException( esc_html__( 'This server cannot make ZIP files: the PHP extension "zip" is missing.', 'liberonda-forms' ) );
		}
		$path = Vault::dir() . '/' . bin2hex( random_bytes( 16 ) ) . '.tmp';
		$zip  = new \ZipArchive();
		if ( true !== $zip->open( $path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			throw new \RuntimeException( esc_html__( 'The folder for private files cannot be written.', 'liberonda-forms' ) );
		}
		$n = 0;
		foreach ( array_slice( $ids, 0, self::ZIP ) as $id ) {
			$entry = Entries::get( $id );
			$doc   = $entry ? self::panel_doc( $entry ) : null;
			if ( ! $doc ) {
				continue;
			}
			if ( function_exists( 'set_time_limit' ) ) {
				set_time_limit( 30 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions
			}
			$file = self::file( $entry, $doc );
			// The number first: two people may have the same name.
			$zip->addFile( $file['path'], $id . ' ' . $file['name'] );
			++$n;
		}
		if ( ! $n ) {
			$zip->close();
			wp_delete_file( $path );
			throw new \RuntimeException( esc_html__( 'None of these entries has a PDF: turn it on in the tab "After sending" of the form.', 'liberonda-forms' ) );
		}
		$zip->close();
		return $path;
	}

	/** What the editor needs to know. */
	public static function panel_data() {
		return array(
			'starters' => Pdf_Starters::all(),
			'missing'  => Pdf_Engine::missing(),
			'fonts'    => Pdf_Fonts::more(),
			'large'    => Pdf_Fonts::large( get_locale() ),
			'nonce'    => wp_create_nonce( 'liberonda_forms_pdf' ),
			'post'     => admin_url( 'admin-post.php' ),
		);
	}
}
