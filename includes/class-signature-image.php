<?php
/**
 * The picture of a signature.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * Makes a harmless PNG of what a browser drew.
 */
class Signature_Image {

	/** Largest picture, in bytes and in points. The script draws on a sheet of this width and this height at most. */
	const BYTES = 400000;
	const WIDE  = 600;
	const HIGH  = 1500;

	/** Drawings one network may leave in an hour, with the token of a page and without. */
	const HOUR    = 60;
	const UNKNOWN = 5;

	/** Drawings of this request that are not on the disk yet: name of the row => PNG. */
	private static $held = array();

	/**
	 * From the text a browser sends to the bytes of a clean PNG.
	 *
	 * @param string $data "data:image/png;base64,…".
	 * @return string Empty when it is not a picture.
	 */
	public static function clean( $data ): string {
		return self::draw( self::unpack( $data ) );
	}

	/** The PNG in the text, looked at but not opened: this costs no more than reading the text. */
	private static function unpack( $data ): string {
		if ( strlen( $data ) > self::BYTES * 4 / 3 + 100 || ! preg_match( '~^data:image/png;base64,([A-Za-z0-9+/]+={0,2})$~D', $data, $m ) ) {
			return '';
		}
		return self::strip( (string) base64_decode( $m[1], true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- a picture drawn in the browser.
	}

	/** Drawn again point by point: nothing but the points is left. */
	private static function draw( $png ): string {
		if ( '' === $png || ! function_exists( 'imagecreatefromstring' ) ) {
			return $png;
		}
		$image = @imagecreatefromstring( $png ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a broken picture is refused below.
		if ( ! $image ) {
			return '';
		}
		$wide  = imagesx( $image );
		$high  = imagesy( $image );
		$sheet = imagecreatetruecolor( $wide, $high );
		imagefill( $sheet, 0, 0, imagecolorallocate( $sheet, 255, 255, 255 ) );
		imagecopy( $sheet, $image, 0, 0, 0, 0, $wide, $high );
		imagetruecolortopalette( $sheet, false, 64 );
		ob_start();
		imagepng( $sheet, null, 9 );
		return (string) ob_get_clean();
	}

	/** Only the parts of a PNG that hold the picture, each with a right checksum. */
	private static function strip( $png ): string {
		if ( 0 !== strpos( $png, "\x89PNG\r\n\x1a\n" ) ) {
			return '';
		}
		$out    = substr( $png, 0, 8 );
		$length = strlen( $png );
		$first  = true;
		$drawn  = false;
		for ( $at = 8; $at + 12 <= $length; ) {
			$size = unpack( 'N', substr( $png, $at, 4 ) )[1];
			$name = substr( $png, $at + 4, 4 );
			if ( $size > $length || $at + 12 + $size > $length ) {
				return '';
			}
			$chunk = substr( $png, $at, 12 + $size );
			if ( pack( 'N', crc32( substr( $chunk, 4, -4 ) ) ) !== substr( $chunk, -4 ) ) {
				return '';
			}
			if ( $first ) {
				$sides = 'IHDR' === $name && 13 === $size ? unpack( 'Nw/Nh', substr( $chunk, 8, 8 ) ) : null;
				if ( ! $sides || $sides['w'] < 1 || $sides['h'] < 1 || $sides['w'] > self::WIDE || $sides['h'] > self::HIGH ) {
					return '';
				}
				$first = false;
			}
			if ( in_array( $name, array( 'IHDR', 'PLTE', 'tRNS', 'IDAT', 'IEND' ), true ) ) {
				$out  .= $chunk;
				$drawn = $drawn || 'IDAT' === $name;
			}
			if ( 'IEND' === $name ) {
				return $drawn ? $out : '';
			}
			$at += 12 + $size;
		}
		return '';
	}

	/**
	 * The place a drawing will have. It is opened and written by store(), when the message is
	 * going to be kept. The same drawing sent again finds itself.
	 *
	 * @param string $data  As the browser sends it.
	 * @param string $mark  Name the browser gave to this drawing.
	 * @param array  $field Field.
	 * @return string Its place in the answer, "" when it is no picture.
	 */
	public static function keep( $data, $mark, array $field ): string {
		$uid = substr( hash_hmac( 'sha256', $field['id'] . '|' . $field['key'] . '|' . $mark . '|' . $data, Settings::secret() ), 0, 32 );
		$row = Upload_Store::get( $uid );
		if ( ! $row || 'part' === $row['status'] ) {
			$png = self::unpack( $data );
			if ( '' === $png ) {
				return '';
			}
			self::$held[ $uid ] = $png;
		}
		return $uid . '/signature.png';
	}

	/** Whether a drawing of this request still has to be written. */
	public static function held( $uid ): bool {
		return isset( self::$held[ $uid ] );
	}

	/**
	 * Opens and writes the drawings among the answers.
	 *
	 * @param int   $form_id Form.
	 * @param array $doc     Document.
	 * @param array $data    Answers.
	 * @param bool  $known   Whether the token of a page came with them.
	 * @param bool  $trusted Whether code of the site sends: it has no limits.
	 * @return array Field key => error.
	 */
	public static function store( $form_id, array $doc, array $data, $known, $trusted = false ): array {
		$errors = array();
		foreach ( $doc['fields'] as $field ) {
			if ( 'signature' !== $field['type'] || empty( $data[ $field['key'] ] ) ) {
				continue;
			}
			foreach ( array_map( 'strval', array_keys( Uploads::read( $data[ $field['key'] ] ) ) ) as $uid ) {
				if ( ! self::held( $uid ) ) {
					continue;
				}
				if ( ! $trusted && ! self::allowed( $form_id, strlen( self::$held[ $uid ] ), $known ) ) {
					$errors[ $field['key'] ] = array( 'message' => __( 'Too many files are arriving. Please try again later.', 'liberonda-forms' ) );
				} elseif ( ! self::write( $form_id, $field['key'], $uid ) ) {
					$errors[ $field['key'] ] = array( 'message' => __( 'The signature did not arrive. Sign again.', 'liberonda-forms' ) );
				} else {
					unset( self::$held[ $uid ] );
				}
			}
		}
		return $errors;
	}

	private static function allowed( $form_id, $bytes, $known ): bool {
		$ip   = Counter::client_ip();
		$most = ( $known ? self::HOUR : self::UNKNOWN ) * ( Counter::is_private( $ip ) ? 10 : 1 );
		return Counter::attempt( ( $known ? 'sign_' : 'signx_' ) . Counter::hash( Counter::network( $ip ) ), $most ) && Upload_Limits::room( $bytes, $form_id );
	}

	private static function write( $form_id, $key, $uid ): bool {
		$png = self::draw( self::$held[ $uid ] );
		if ( '' === $png ) {
			return false;
		}
		$row = Upload_Store::create( $form_id, $key, 'signature.png', strlen( $png ), $uid );
		// The other half of a double click may have made the row a moment ago.
		$rows = $row ? array( $uid => $row ) : Upload_Store::many( array( $uid ), true );
		$path = isset( $rows[ $uid ] ) ? Upload_Store::path( $rows[ $uid ] ) : '';
		if ( ! $path ) {
			return false;
		}
		if ( 'part' !== $rows[ $uid ]['status'] ) {
			return true;
		}
		if ( strlen( $png ) !== file_put_contents( $path, $png, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return false;
		}
		Upload_Store::arrived( $uid, 'image/png', strlen( $png ) );
		return true;
	}
}
