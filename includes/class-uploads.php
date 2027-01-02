<?php
/**
 * Files that visitors send.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * An answer holds "{random name}/{name for people}" for each file. A file arrives before the
 * form is sent, waits a day at most, and belongs to one entry from when that is saved until it
 * is deleted.
 */
class Uploads {

	/** Bytes of one piece on the way. */
	const PIECE = 1048576;

	/** Seconds in which an upload that began can go on. */
	const TTL = 82800;

	/** Add hooks. */
	public static function init() {
		Rest_Uploads::init();
		add_action( 'init', array( self::class, 'serve' ), 1 );
		add_action( 'liberonda_forms_daily_event', Hooks::safe( array( self::class, 'sweep' ) ) );
		add_action( 'liberonda_forms_entry_deleted', array( self::class, 'forget_entry' ) );
		add_action( 'liberonda_forms_entry_updated', array( self::class, 'forget_removed' ), 10, 2 );
		add_action( 'liberonda_forms_form_deleted', array( Upload_Store::class, 'forget_form' ) );
		add_action( 'liberonda_forms_entry_created', array( self::class, 'to_library' ), 5, 2 );
		add_filter( 'liberonda_forms_field_files', array( self::class, 'of_field' ), 10, 3 );
	}

	/** Daily, removes what was never sent. */
	public static function sweep() {
		Upload_Store::sweep();
	}

	/** What an answer says: random name => name for people. */
	public static function read( $value ): array {
		$out = array();
		foreach ( (array) $value as $item ) {
			if ( is_string( $item ) && preg_match( '~^([0-9a-f]{32})/(.+)$~Ds', $item, $m ) ) {
				$out[ $m[1] ] = $m[2];
			}
		}
		return $out;
	}

	/** Whether a type keeps files. */
	public static function holds_files( array $field ): bool {
		return in_array( $field['type'], array( 'file', 'signature' ), true );
	}

	/**
	 * Largest file of a field, in bytes.
	 *
	 * @param array $field Field.
	 * @return int
	 */
	public static function largest( array $field ): int {
		$type  = Fields::get( 'file' );
		$limit = max( 0.01, (float) $type->number_setting( $field, 'max_size', 10 ) ) * MB_IN_BYTES;
		/**
		 * Most bytes any visitor may send in one file, whatever a form says.
		 *
		 * @param int $bytes Bytes.
		 */
		return (int) min( $limit, max( 1, (int) Submission::filtered( 'liberonda_forms_max_upload_bytes', 512 * MB_IN_BYTES ) ) );
	}

	/**
	 * A whole file: its content is looked at, a large picture is made smaller.
	 *
	 * @param array $row   Row.
	 * @param array $field Field.
	 * @return string Its place in the answer, or "" when it is refused and gone.
	 */
	public static function finish( array $row, array $field ): string {
		$path = Upload_Store::path( $row );
		$mime = $path ? Upload_Rules::content( $path, $row['name'] ) : '';
		if ( '' === $mime ) {
			Upload_Store::discard( $row );
			return '';
		}
		self::shrink( $path, $mime, (int) Fields::get( 'file' )->number_setting( $field, 'max_side', 0 ) );
		clearstatcache( true, $path );
		if ( ! Upload_Store::arrived( $row['uid'], $mime, (int) filesize( $path ) ) ) {
			// The last piece came twice, and the other one was faster.
			$now = Upload_Store::many( array( $row['uid'] ), true );
			if ( ! isset( $now[ $row['uid'] ] ) || ! in_array( $now[ $row['uid'] ]['status'], array( 'temp', 'kept' ), true ) ) {
				return '';
			}
		}
		return $row['uid'] . '/' . $row['name'];
	}

	/** Makes a picture no larger than wanted. One that cannot be read stays as it is. */
	private static function shrink( $path, $mime, $side ) {
		if ( ! $side || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return;
		}
		$now = wp_getimagesize( $path );
		// Opening a very large one could take all the memory of the server.
		if ( ! $now || max( $now[0], $now[1] ) <= $side || $now[0] * $now[1] > 60000000 ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$extension = array(
			'image/jpeg' => '.jpg',
			'image/png'  => '.png',
			'image/webp' => '.webp',
		)[ $mime ];
		$beside    = dirname( $path ) . '/' . bin2hex( random_bytes( 16 ) ) . $extension;
		$editor    = wp_get_image_editor( $path, array( 'mime_type' => $mime ) );
		if ( is_wp_error( $editor ) || is_wp_error( $editor->maybe_exif_rotate() ) || is_wp_error( $editor->resize( $side, $side ) ) ) {
			return;
		}
		$saved = $editor->save( $beside, $mime );
		if ( ! is_wp_error( $saved ) && is_file( $saved['path'] ) ) {
			rename( $saved['path'], $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Within our own folder.
		}
	}

	/**
	 * Files that came with a form posted without the script take their place in the answers.
	 *
	 * @param int   $form_id Form.
	 * @param array $post    Unslashed POST data.
	 * @param array $files   $_FILES.
	 * @return array POST data. What was refused is there as "!reason:name".
	 */
	public static function receive( $form_id, array $post, array $files ): array {
		$sent = isset( $files['liberonda_forms'] ) && isset( $files['liberonda_forms']['name'] ) && is_array( $files['liberonda_forms']['name'] ) ? $files['liberonda_forms'] : array();
		$doc  = $sent ? Forms::published( $form_id ) : null;
		if ( ! $doc ) {
			return $post;
		}
		if ( ! isset( $post['liberonda_forms'] ) || ! is_array( $post['liberonda_forms'] ) ) {
			$post['liberonda_forms'] = array();
		}
		foreach ( $doc['fields'] as $field ) {
			$key = $field['key'];
			if ( 'file' !== $field['type'] || ! isset( $sent['name'][ $key ] ) ) {
				continue;
			}
			$given = isset( $post['liberonda_forms'][ $key ] ) ? array_values( array_filter( (array) $post['liberonda_forms'][ $key ], 'is_string' ) ) : array();
			$room  = max( 0, Fields::get( 'file' )->most( $field ) - count( $given ) );
			$names = array_slice( (array) $sent['name'][ $key ], 0, 100, true );
			foreach ( $names as $i => $name ) {
				$at = static function ( $what ) use ( $sent, $key, $i ) {
					$list = isset( $sent[ $what ][ $key ] ) ? (array) $sent[ $what ][ $key ] : array();
					return isset( $list[ $i ] ) && is_scalar( $list[ $i ] ) ? $list[ $i ] : '';
				};
				if ( ! is_string( $name ) || UPLOAD_ERR_NO_FILE === (int) $at( 'error' ) ) {
					continue;
				}
				if ( $room-- <= 0 ) {
					$given[] = '!many:' . Upload_Rules::name( $name );
					break;
				}
				$given[] = self::take( $form_id, $field, $name, (string) $at( 'tmp_name' ), (int) $at( 'error' ) );
			}
			$post['liberonda_forms'][ $key ] = $given;
		}
		return $post;
	}

	/** One file of a normal form. */
	private static function take( $form_id, array $field, $given, $source, $error ): string {
		$name = Upload_Rules::name( $given );
		if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ) {
			return '!size:' . $name;
		}
		if ( UPLOAD_ERR_OK !== $error || ! is_uploaded_file( $source ) ) {
			return '!failed:' . $name;
		}
		$size = (int) filesize( $source );
		if ( '' === $name || ! Upload_Rules::named( $name, Upload_Rules::extensions( $field ) ) ) {
			return '!kind:' . $name;
		}
		if ( $size > self::largest( $field ) ) {
			return '!size:' . $name;
		}
		if ( ! $size || ! Upload_Limits::allowed( $size, $form_id, $field ) ) {
			return '!failed:' . $name;
		}
		$row = Upload_Store::create( $form_id, $field['key'], $name, $size );
		// Not wp_handle_upload(): the file goes to the private folder, under a name nobody can guess, after our own checks.
		if ( ! $row || ! move_uploaded_file( $source, Upload_Store::path( $row ) ) ) { // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found
			if ( $row ) {
				Upload_Store::remove( $row );
			}
			return '!failed:' . $name;
		}
		$value = self::finish( $row, $field );
		return '' === $value ? '!kind:' . $name : $value;
	}

	/**
	 * The files of the answers that can no longer be saved with a new entry: sent with another
	 * one, or too old.
	 *
	 * @param int   $form_id Form.
	 * @param array $doc     Document.
	 * @param array $data    Answers.
	 * @return string[] Keys of the fields.
	 */
	public static function gone( $form_id, array $doc, array $data ): array {
		$out = array();
		foreach ( $doc['fields'] as $field ) {
			if ( ! self::holds_files( $field ) || empty( $data[ $field['key'] ] ) ) {
				continue;
			}
			$uids = array_map( 'strval', array_keys( self::read( $data[ $field['key'] ] ) ) );
			$rows = Upload_Store::many( $uids, true );
			foreach ( $uids as $uid ) {
				if ( Signature_Image::held( $uid ) ) {
					continue;
				}
				if ( ! isset( $rows[ $uid ] ) || 'temp' !== $rows[ $uid ]['status'] || ! in_array( $rows[ $uid ]['form_id'], array( 0, (int) $form_id ), true ) ) {
					$out[] = $field['key'];
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Gives the files of the answers to the entry that was just saved.
	 *
	 * @param array $entry Entry.
	 * @param array $doc   Document.
	 */
	public static function claim( array $entry, array $doc ) {
		foreach ( $doc['fields'] as $field ) {
			if ( self::holds_files( $field ) && ! empty( $entry['data'][ $field['key'] ] ) ) {
				foreach ( array_keys( self::read( $entry['data'][ $field['key'] ] ) ) as $uid ) {
					Upload_Store::claim( (string) $uid, (int) $entry['form_id'], (int) $entry['id'] );
				}
			}
		}
	}

	/**
	 * The answers with files told by name, size and content. A signature needs none of this: its
	 * random name is made from the drawing.
	 *
	 * @param array $doc  Document.
	 * @param array $data Answers.
	 * @return array
	 */
	public static function told( array $doc, array $data ): array {
		foreach ( $doc['fields'] as $field ) {
			if ( 'file' !== $field['type'] || empty( $data[ $field['key'] ] ) ) {
				continue;
			}
			$told = array();
			foreach ( self::read( $data[ $field['key'] ] ) as $uid => $name ) {
				$row    = Upload_Store::get( (string) $uid );
				$path   = $row ? Upload_Store::path( $row ) : '';
				$told[] = $path && is_file( $path ) ? array( $name, filesize( $path ), hash_file( 'sha256', $path ) ) : array( $uid );
			}
			$data[ $field['key'] ] = $told;
		}
		return $data;
	}

	/**
	 * Removes the files of a message that was stored before, when they came a second time.
	 *
	 * @param array $doc  Document.
	 * @param array $data Answers of the copy.
	 * @param array $old  Answers of the stored message, whose files stay.
	 */
	public static function drop( array $doc, array $data, array $old ) {
		foreach ( $doc['fields'] as $field ) {
			$key = $field['key'];
			if ( ! self::holds_files( $field ) || empty( $data[ $key ] ) ) {
				continue;
			}
			$left = self::read( isset( $old[ $key ] ) ? $old[ $key ] : '' );
			foreach ( Upload_Store::many( array_map( 'strval', array_keys( array_diff_key( self::read( $data[ $key ] ), $left ) ) ), true ) as $row ) {
				if ( 0 === $row['entry_id'] ) {
					Upload_Store::discard( $row );
				}
			}
		}
	}

	/** Files go with their entry. */
	public static function forget_entry( $entry_id ) {
		foreach ( Upload_Store::of_entry( (int) $entry_id ) as $row ) {
			if ( ! Upload_Store::remove( $row ) ) {
				// The daily event tries again.
				Upload_Store::change(
					$row['uid'],
					array(
						'status'   => 'temp',
						'entry_id' => 0,
					)
				);
			}
		}
	}

	/** Files taken out of an entry in the panel go too. */
	public static function forget_removed( $entry_id, $entry ) {
		$rows = Upload_Store::of_entry( (int) $entry_id );
		if ( ! $rows ) {
			return;
		}
		$full = Entries::get( (int) $entry_id );
		$left = array();
		foreach ( $full ? $full['data'] : array() as $value ) {
			$left += self::read( $value );
		}
		foreach ( $full ? array_diff_key( $rows, $left ) : array() as $row ) {
			Upload_Store::remove( $row );
		}
	}

	/** An address that gives out one file until it expires. */
	private static function link( array $row, $ttl, $inline = false ): string {
		return add_query_arg(
			'liberonda_forms_file',
			Settings::sign(
				'file',
				array(
					'u' => $row['uid'],
					'i' => $inline ? 1 : 0,
				),
				$ttl
			),
			home_url( '/' )
		);
	}

	/**
	 * The files of an answer, to show or to link.
	 *
	 * @param mixed    $value Stored answer.
	 * @param int|null $ttl   Seconds the links work; null for those of e-mails.
	 * @return array[] { name, size, mime, image: address of the picture or "", url }. Files that are gone have no url.
	 */
	public static function links( $value, $ttl = null ): array {
		if ( null === $ttl ) {
			/**
			 * Days for which the links to files in e-mails work.
			 *
			 * @param int $days Days.
			 */
			$ttl = max( 1, (int) Submission::filtered( 'liberonda_forms_file_link_days', 30 ) ) * DAY_IN_SECONDS;
		}
		$named = self::read( $value );
		$rows  = Upload_Store::many( array_map( 'strval', array_keys( $named ) ) );
		$out   = array();
		foreach ( $named as $uid => $name ) {
			$row   = isset( $rows[ $uid ] ) && 'part' !== $rows[ $uid ]['status'] ? $rows[ $uid ] : null;
			$out[] = array(
				'name'  => $name,
				'size'  => $row ? $row['size'] : 0,
				'mime'  => $row ? $row['mime'] : '',
				'image' => $row && Upload_Rules::drawable( $row['mime'] ) ? self::link( $row, $ttl, true ) : '',
				'url'   => $row ? self::link( $row, $ttl ) : '',
			);
		}
		return $out;
	}

	/**
	 * The files to attach to the mail for the owner: of the fields that say so, and not sensitive.
	 *
	 * @param array $entry Entry.
	 * @param array $doc   Document.
	 * @return array Name for people => full path. Never more than 15 MB together: many servers refuse larger mail.
	 */
	public static function attachments( array $entry, array $doc ): array {
		$out  = array();
		$left = 15 * MB_IN_BYTES;
		foreach ( $doc['fields'] as $field ) {
			if ( ! self::holds_files( $field ) || empty( $field['attach'] ) || ! empty( $field['sensitive'] ) || empty( $entry['data'][ $field['key'] ] ) ) {
				continue;
			}
			foreach ( Upload_Store::many( array_map( 'strval', array_keys( self::read( $entry['data'][ $field['key'] ] ) ) ) ) as $row ) {
				$path = Upload_Store::path( $row );
				if ( 'part' === $row['status'] || ! $path || ! is_readable( $path ) || $row['size'] > $left ) {
					continue;
				}
				$left -= $row['size'];
				$name  = $row['name'];
				for ( $n = 2; isset( $out[ $name ] ); $n++ ) {
					$name = pathinfo( $row['name'], PATHINFO_FILENAME ) . '-' . $n . '.' . Upload_Rules::extension( $row['name'] );
				}
				$out[ $name ] = $path;
			}
		}
		return $out;
	}

	/** The files of one field, for the documents and posts made of an entry. */
	public static function of_field( $files, $entry, $key ) {
		$files = (array) $files;
		foreach ( Upload_Store::many( array_map( 'strval', array_keys( self::read( isset( $entry['data'][ $key ] ) ? $entry['data'][ $key ] : array() ) ) ) ) as $row ) {
			if ( 'part' !== $row['status'] ) {
				$files[] = array(
					'path' => Upload_Store::path( $row ),
					'name' => $row['name'],
				);
			}
		}
		return $files;
	}

	/** Copies to the media library, for the fields that say so, once the message is accepted. */
	public static function to_library( $entry, $doc ) {
		foreach ( is_array( $doc ) && isset( $doc['fields'] ) ? $doc['fields'] : array() as $field ) {
			if ( 'file' !== $field['type'] || empty( $field['media'] ) || ! empty( $field['sensitive'] ) || empty( $entry['data'][ $field['key'] ] ) ) {
				continue;
			}
			foreach ( Upload_Store::many( array_map( 'strval', array_keys( self::read( $entry['data'][ $field['key'] ] ) ) ), true ) as $row ) {
				if ( 'kept' === $row['status'] && ! $row['media_id'] ) {
					self::copy_to_library( $row );
				}
			}
		}
	}

	private static function copy_to_library( array $row ) {
		// Only what WordPress itself would take: this copy is public.
		$allowed = wp_check_filetype( $row['name'], get_allowed_mime_types() );
		if ( empty( $allowed['type'] ) || $row['size'] > 64 * MB_IN_BYTES ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$copy = wp_tempnam( $row['name'] );
		if ( ! $copy || ! copy( Upload_Store::path( $row ), $copy ) ) {
			return;
		}
		$id = media_handle_sideload(
			array(
				'name'     => $row['name'],
				'tmp_name' => $copy,
			),
			0
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $copy );
			return;
		}
		Upload_Store::change( $row['uid'], array( 'media_id' => (int) $id ) );
	}

	/** Gives out a file to whoever has a signed address of it. */
	public static function serve() {
		// phpcs:ignore WordPress.Security.NonceVerification -- the address is signed.
		$token = isset( $_GET['liberonda_forms_file'] ) && is_string( $_GET['liberonda_forms_file'] ) ? wp_unslash( $_GET['liberonda_forms_file'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared with its signature.
		if ( '' === $token ) {
			return;
		}
		$data = strlen( $token ) < 1000 ? Settings::unsign( 'file', $token ) : null;
		$row  = $data ? Upload_Store::get( (string) $data['u'] ) : null;
		$path = $row && 'part' !== $row['status'] ? Upload_Store::path( $row ) : '';
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( ! $path || ! is_readable( $path ) ) {
			wp_die( esc_html__( 'This file is no longer there, or the link has expired. Open the entry in the panel to get a new one.', 'liberonda-forms' ), '', array( 'response' => 404 ) );
		}
		$inline = ! empty( $data['i'] ) && Upload_Rules::drawable( $row['mime'] );
		$plain  = (string) preg_replace( '/[^A-Za-z0-9._ -]+/', '_', remove_accents( $row['name'] ) );
		header( 'Content-Type: ' . ( $inline ? $row['mime'] : 'application/octet-stream' ) );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . $plain . "\"; filename*=UTF-8''" . rawurlencode( $row['name'] ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; sandbox" );
		header( 'Referrer-Policy: no-referrer' );
		header( 'Cross-Origin-Resource-Policy: same-origin' );
		header( 'Content-Length: ' . filesize( $path ) );
		// What was printed before would spoil the file.
		while ( ob_get_level() && ob_end_clean() ) {
			continue;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get';
		if ( 'head' !== $method ) {
			readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		exit;
	}
}
