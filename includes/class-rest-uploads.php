<?php
/**
 * Files on their way.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * A file is announced, arrives in pieces and is looked at when whole. Only the browser that
 * announced it has the signed token that goes with each piece.
 */
class Rest_Uploads {

	/** Add hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** Register the routes. */
	public static function routes() {
		// Public: visitors send files. Each step checks the token of the form, sizes, types and limits by network.
		Rest::route( '/upload/(?P<form>\d{1,10})', 'POST', array( self::class, 'start' ), Rest::ANYONE );
		Rest::route( '/upload/piece', 'POST', array( self::class, 'piece' ), Rest::ANYONE );
		Rest::route( '/upload/remove', 'POST', array( self::class, 'remove' ), Rest::ANYONE );
	}

	private static function respond( array $data, $status = 200 ) {
		$response = new \WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store, private, max-age=0' );
		return $response;
	}

	private static function refuse( $code, $message, $status ) {
		return self::respond(
			array(
				'status'  => 'error',
				'code'    => $code,
				'message' => $message,
			),
			$status
		);
	}

	private static function text( \WP_REST_Request $request, $name ) {
		$value = $request->get_param( $name );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/** The file field of a form, in the language of the page. */
	private static function field( $form_id, $key, $lang ) {
		$doc = Forms::published( $form_id );
		foreach ( $doc ? Schema::localize( $doc, Languages::pick( $doc, preg_match( '/^[A-Za-z_-]{2,20}$/D', $lang ) ? $lang : Languages::current() ) )['fields'] : array() as $field ) {
			if ( $field['key'] === $key && 'file' === $field['type'] ) {
				return $field;
			}
		}
		return null;
	}

	/** Bytes of a piece: what this server lets through, with room for the rest of the request. */
	private static function piece_size() {
		$most = Uploads::PIECE;
		foreach ( array( 'upload_max_filesize', 'post_max_size' ) as $name ) {
			$limit = wp_convert_hr_to_bytes( (string) ini_get( $name ) );
			$most  = $limit > 0 ? min( $most, $limit - 8192 ) : $most;
		}
		return max( 16384, (int) $most );
	}

	/** POST upload/{form}: field, name, size, token of the page. */
	public static function start( \WP_REST_Request $request ) {
		$form_id = (int) $request['form'];
		$token   = self::text( $request, 'token' );
		$read    = $token && strlen( $token ) < 1000 ? Settings::unsign( 'token', $token ) : null;
		if ( ! $read || (int) $read['f'] !== $form_id ) {
			return self::refuse( 'token', __( 'The page was open for too long. Reload it and try again.', 'liberonda-forms' ), 403 );
		}
		$lang  = self::text( $request, 'lang' );
		$field = self::field( $form_id, self::text( $request, 'field' ), $lang );
		if ( ! $field ) {
			return self::refuse( 'field', __( 'This form is not available.', 'liberonda-forms' ), 404 );
		}
		return Languages::in(
			preg_match( '/^[A-Za-z_-]{2,20}$/D', $lang ) ? $lang : Languages::current(),
			function () use ( $request, $form_id, $field ) {
				$type = Fields::get( 'file' );
				$name = Upload_Rules::name( self::text( $request, 'name' ) );
				$size = Cleaner::whole( self::text( $request, 'size' ) );
				if ( '' === $name || ! Upload_Rules::named( $name, Upload_Rules::extensions( $field ) ) ) {
					return self::refuse( 'kind', $type->refusal( 'kind', $field ), 415 );
				}
				if ( ! $size ) {
					return self::refuse( 'empty', __( 'This file is empty.', 'liberonda-forms' ), 422 );
				}
				if ( $size > Uploads::largest( $field ) ) {
					return self::refuse( 'size', $type->refusal( 'size', $field ), 413 );
				}
				if ( ! Upload_Limits::allowed( $size, $form_id, $field ) ) {
					return self::busy();
				}
				// What is only announced takes no room.
				$row = Upload_Store::create( $form_id, $field['key'], $name, 0 );
				if ( ! $row ) {
					return self::refuse( 'disk', __( 'The file could not be saved. Please try again later.', 'liberonda-forms' ), 500 );
				}
				return self::respond(
					array(
						'status' => 'ok',
						'upload' => Settings::sign(
							'upload',
							array(
								'u' => $row['uid'],
								'f' => $form_id,
								'k' => $field['key'],
								's' => $size,
								'm' => Upload_Limits::full( $field ),
							),
							Uploads::TTL
						),
						'piece'  => self::piece_size(),
					)
				);
			}
		);
	}

	private static function busy() {
		return self::refuse( 'limit', __( 'Too many files are arriving. Please try again later.', 'liberonda-forms' ), 429 );
	}

	/** The row a token speaks of. */
	private static function row( \WP_REST_Request $request ) {
		$token = self::text( $request, 'upload' );
		$data  = $token && strlen( $token ) < 1000 ? Settings::unsign( 'upload', $token ) : null;
		$row   = $data ? Upload_Store::get( (string) $data['u'] ) : null;
		return $row && 0 === $row['entry_id'] && in_array( $row['status'], array( 'part', 'temp' ), true ) ? array( $data, $row ) : null;
	}

	/** POST upload/piece: upload, offset and the piece as a file. */
	public static function piece( \WP_REST_Request $request ) {
		$found = self::row( $request );
		$files = $request->get_file_params();
		$gone  = __( 'This file is no longer there. Choose it again.', 'liberonda-forms' );
		if ( ! $found ) {
			return self::refuse( 'gone', $gone, 410 );
		}
		list( $data, $row ) = $found;
		$whole              = (int) $data['s'];
		if ( 'temp' === $row['status'] ) {
			// The answer to the last piece was lost on the way.
			return self::respond( self::done( $row ) );
		}
		$piece = isset( $files['piece'] ) && is_array( $files['piece'] ) && isset( $files['piece']['tmp_name'] ) && is_string( $files['piece']['tmp_name'] ) ? $files['piece'] : null;
		$path  = Upload_Store::path( $row );
		if ( ! $piece || UPLOAD_ERR_OK !== (int) $piece['error'] || ! is_uploaded_file( $piece['tmp_name'] ) || ! $path ) {
			return self::refuse( 'piece', __( 'A part of the file did not arrive.', 'liberonda-forms' ), 400 );
		}
		if ( ! Upload_Limits::room( (int) filesize( $piece['tmp_name'] ), (int) $data['f'], isset( $data['m'] ) ? (int) $data['m'] : 0 ) ) {
			return self::busy();
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions -- pieces are added at the end of one file, with a lock.
		$file = fopen( $path, 'cb' );
		if ( ! $file || ! flock( $file, LOCK_EX ) ) {
			return self::refuse( 'disk', __( 'The file could not be saved. Please try again later.', 'liberonda-forms' ), 500 );
		}
		$has   = (int) fstat( $file )['size'];
		$at    = Cleaner::whole( self::text( $request, 'offset' ) );
		$size  = (int) filesize( $piece['tmp_name'] );
		$wrong = $at !== $has || ! $size || $size > self::piece_size() || $has + $size > $whole;
		if ( ! $wrong ) {
			fseek( $file, $has );
			$from    = fopen( $piece['tmp_name'], 'rb' );
			$written = $from ? stream_copy_to_stream( $from, $file ) : 0;
			if ( $written !== $size ) {
				// A full disk: as if the piece had not come.
				ftruncate( $file, $has );
				$written = 0;
			}
			if ( $from ) {
				fclose( $from );
			}
			$has += (int) $written;
			fflush( $file );
			Upload_Store::grown( $row['uid'], $has );
		}
		flock( $file, LOCK_UN );
		fclose( $file );
		// phpcs:enable
		if ( $wrong && $has < $whole ) {
			// It says where to go on from: a piece may have come twice, or not at all.
			return self::respond(
				array(
					'status' => 'more',
					'offset' => $has,
				),
				$at !== $has ? 200 : 400
			);
		}
		if ( $has < $whole ) {
			return self::respond(
				array(
					'status' => 'more',
					'offset' => $has,
				)
			);
		}
		$field = self::field( (int) $data['f'], (string) $data['k'], self::text( $request, 'lang' ) );
		if ( ! $field ) {
			Upload_Store::discard( $row );
			return self::refuse( 'gone', $gone, 410 );
		}
		$value = Uploads::finish( $row, $field );
		return '' === $value
			? self::refuse( 'kind', Fields::get( 'file' )->refusal( 'kind', $field ), 415 )
			: self::respond( self::done( Upload_Store::get( $row['uid'] ) ) );
	}

	private static function done( array $row ) {
		return array(
			'status' => 'ok',
			'value'  => $row['uid'] . '/' . $row['name'],
			'name'   => $row['name'],
			'size'   => $row['size'],
		);
	}

	/** POST upload/remove: the visitor changed their mind. */
	public static function remove( \WP_REST_Request $request ) {
		$found = self::row( $request );
		if ( $found ) {
			Upload_Store::discard( $found[1] );
		}
		return new \WP_REST_Response( null, 204 );
	}
}
