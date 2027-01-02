<?php
/**
 * Files that go with an e-mail.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * The queue holds what to attach, never a path: files are looked for when the e-mail leaves,
 * and only in the folders of the site that are meant for them.
 */
class Mail_Attachments {

	/** Bytes of all files of one e-mail. Most mail servers refuse more than 20 to 25 MB, and encoding adds a third. */
	const MAX_BYTES = 15728640;

	/** Files made for one e-mail and deleted after it. Their names begin with this. */
	const TEMPORARY = 'lbf-mail-';

	/** What the queue keeps. */
	public static function stored( $attach ) {
		$attach = is_array( $attach ) ? $attach : array();
		$out    = array();
		if ( ! empty( $attach['uploads'] ) ) {
			// "fields": only of the fields that ask for it.
			$out['uploads'] = 'fields' === $attach['uploads'] ? 'fields' : 'all';
		}
		if ( ! empty( $attach['csv'] ) ) {
			$out['csv'] = true;
		}
		$files = isset( $attach['files'] ) ? array_slice( array_values( array_filter( array_map( 'absint', (array) $attach['files'] ) ) ), 0, 10 ) : array();
		if ( $files ) {
			$out['files'] = $files;
		}
		return $out ? (string) wp_json_encode( $out ) : '';
	}

	/**
	 * The files of a row of the queue, ready for wp_mail().
	 *
	 * @param array $row Row.
	 * @return array files (name => path), made (paths to delete), missing (names).
	 */
	public static function open( array $row ) {
		$out    = array(
			'files'   => array(),
			'made'    => array(),
			'missing' => array(),
		);
		$wanted = json_decode( isset( $row['attach'] ) ? (string) $row['attach'] : '', true );
		$wanted = is_array( $wanted ) ? $wanted : array();
		$entry  = empty( $row['entry_id'] ) ? null : Entries::get( (int) $row['entry_id'] );
		$doc    = $entry ? Entries::doc( $entry ) : array();
		$found  = array();
		foreach ( isset( $wanted['files'] ) ? (array) $wanted['files'] : array() as $id ) {
			$path = 'attachment' === get_post_type( $id ) ? (string) get_attached_file( $id ) : '';
			if ( $path ) {
				$found[] = array( wp_basename( $path ), $path );
			} else {
				$out['missing'][] = '#' . (int) $id;
			}
		}
		try {
			if ( $entry && ! empty( $wanted['uploads'] ) && class_exists( Uploads::class ) ) {
				$asked = $doc;
				foreach ( 'fields' === $wanted['uploads'] ? array() : $asked['fields'] as $i => $field ) {
					$asked['fields'][ $i ]['attach'] = true;
				}
				$found = array_merge( $found, self::named( Uploads::attachments( $entry, $asked ) ) );
			}
			if ( $entry && ! empty( $wanted['csv'] ) ) {
				$path = self::csv( $entry, $doc );
				if ( $path ) {
					$out['made'][] = $path;
					$found[]       = array( 'entry-' . (int) $entry['id'] . '.csv', $path );
				}
			}
			if ( $entry && in_array( $row['kind'], array( 'notification', 'copy' ), true ) ) {
				/**
				 * Files of an e-mail about an entry. Runs when the e-mail leaves, in the background or
				 * after the visitor has the answer.
				 *
				 * @param array $files Name => path. Paths outside the uploads folder are left out, except
				 *                     temporary files whose name begins with "lbf-mail-": those are
				 *                     deleted once the e-mail has left.
				 * @param array $entry Entry.
				 * @param array $doc   Form.
				 * @param array $mail  { id, kind, notification: id of the e-mail in the form }.
				 */
				$more = apply_filters(
					'liberonda_forms_mail_attachments',
					array(),
					Entries::shared( $entry ),
					$doc,
					array(
						'id'           => (int) $row['id'],
						'kind'         => (string) $row['kind'],
						'notification' => isset( $row['source'] ) ? (string) $row['source'] : '',
					)
				);
				$more = self::named( $more );
				foreach ( $more as $file ) {
					if ( self::temporary( $file[1] ) ) {
						$out['made'][] = $file[1];
					}
				}
				$found = array_merge( $found, $more );
			}
		} catch ( \Throwable $e ) {
			// An e-mail without its file is worth more than none.
			Submission::log( $e );
			$out['missing'][] = __( 'a file made by a plugin', 'liberonda-forms' );
		}
		$room = self::MAX_BYTES;
		foreach ( $found as list( $name, $path ) ) {
			$name = sanitize_file_name( $name );
			$real = self::allowed( $path );
			$size = $real ? (int) filesize( $real ) : 0;
			if ( ! $real || $size > $room ) {
				$out['missing'][] = $name;
				continue;
			}
			$room -= $size;
			$out['files'][ self::free( $name, $out['files'] ) ] = $real;
		}
		return $out;
	}

	/** Delete what was made for the e-mail. */
	public static function close( array $files ) {
		foreach ( $files['made'] as $path ) {
			if ( self::temporary( $path ) ) {
				wp_delete_file( $path );
			}
		}
	}

	/** Say on the entry which files did not go. */
	public static function note( array $row, array $missing ) {
		if ( $missing && ! empty( $row['entry_id'] ) ) {
			/* translators: 1: subject of an e-mail, 2: names of files. */
			Entries::note( (int) $row['entry_id'], sprintf( __( 'The e-mail "%1$s" left without these files, which are missing or too large: %2$s', 'liberonda-forms' ), Entries::readable( $row['subject'] ), implode( ', ', $missing ) ), 'event', 0 );
		}
	}

	/** Lists of paths, with or without names, as pairs. */
	private static function named( $files ) {
		$out = array();
		foreach ( is_array( $files ) ? $files : array() as $name => $path ) {
			if ( is_string( $path ) && '' !== $path ) {
				$out[] = array( is_string( $name ) ? $name : wp_basename( $path ), $path );
			}
		}
		return $out;
	}

	private static function free( $name, array $taken ) {
		$name = '' !== $name ? $name : 'file';
		$free = $name;
		for ( $i = 2; isset( $taken[ $free ] ); $i++ ) {
			$free = $i . '-' . $name;
		}
		return $free;
	}

	private static function temporary( $path ) {
		$real = realpath( $path );
		return $real && 0 === strpos( basename( $real ), self::TEMPORARY ) && dirname( $real ) === realpath( get_temp_dir() );
	}

	/** The real path of a file that may leave the site, or ''. */
	private static function allowed( $path ) {
		$real = false === strpos( $path, '://' ) ? realpath( $path ) : false;
		if ( ! $real || ! is_file( $real ) || ! is_readable( $real ) || preg_match( '/\.(?:php\d?|phtml|phar)$|^\.ht/i', basename( $real ) ) ) {
			return '';
		}
		if ( self::temporary( $real ) ) {
			return $real;
		}
		$root = realpath( wp_upload_dir( null, false )['basedir'] );
		return $root && 0 === strpos( $real, $root . DIRECTORY_SEPARATOR ) ? $real : '';
	}

	/** The entry as a file for a spreadsheet; sensitive answers stay hidden, as in every e-mail. */
	private static function csv( array $entry, array $doc ) {
		$path = tempnam( get_temp_dir(), self::TEMPORARY );
		$file = $path ? fopen( $path, 'w' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions -- a temporary file, deleted at once.
		if ( ! $file ) {
			return '';
		}
		$names  = array( __( 'Number', 'liberonda-forms' ), __( 'Date (UTC)', 'liberonda-forms' ) );
		$values = array( $entry['id'], $entry['created_at'] );
		foreach ( Merge_Tags::rows( $doc, $entry, array( 'empty' => true ) ) as $row ) {
			$names[]  = $row['label'];
			$values[] = $row['text'];
		}
		fwrite( $file, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		foreach ( array( $names, $values ) as $line ) {
			fputcsv( $file, array_map( array( Exporter::class, 'cell' ), $line ), ',', '"', '' );
		}
		fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $path;
	}
}
