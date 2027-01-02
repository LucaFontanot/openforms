<?php
/**
 * QR codes.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Letters;

defined( 'ABSPATH' ) || exit;

/**
 * Draws a text as a QR code (ISO 18004): byte mode, error correction M, versions 1 to 20, which
 * is 666 bytes. The code is made here, so what it says never goes to another service.
 *
 * @internal
 */
class Qr {

	/** For each version: correction bytes of a block, then blocks and data bytes of both groups. */
	const BLOCKS = array(
		1  => array( 10, 1, 16, 0, 0 ),
		2  => array( 16, 1, 28, 0, 0 ),
		3  => array( 26, 1, 44, 0, 0 ),
		4  => array( 18, 2, 32, 0, 0 ),
		5  => array( 24, 2, 43, 0, 0 ),
		6  => array( 16, 4, 27, 0, 0 ),
		7  => array( 18, 4, 31, 0, 0 ),
		8  => array( 22, 2, 38, 2, 39 ),
		9  => array( 22, 3, 36, 2, 37 ),
		10 => array( 26, 4, 43, 1, 44 ),
		11 => array( 30, 1, 50, 4, 51 ),
		12 => array( 22, 6, 36, 2, 37 ),
		13 => array( 22, 8, 37, 1, 38 ),
		14 => array( 24, 4, 40, 5, 41 ),
		15 => array( 24, 5, 41, 5, 42 ),
		16 => array( 28, 7, 45, 3, 46 ),
		17 => array( 28, 10, 46, 1, 47 ),
		18 => array( 26, 9, 43, 4, 44 ),
		19 => array( 26, 3, 44, 11, 45 ),
		20 => array( 26, 3, 41, 13, 42 ),
	);

	/** Centres of the small squares. */
	const ALIGN = array( 1 => array(), 2 => array( 6, 18 ), 3 => array( 6, 22 ), 4 => array( 6, 26 ), 5 => array( 6, 30 ), 6 => array( 6, 34 ), 7 => array( 6, 22, 38 ), 8 => array( 6, 24, 42 ), 9 => array( 6, 26, 46 ), 10 => array( 6, 28, 50 ), 11 => array( 6, 30, 54 ), 12 => array( 6, 32, 58 ), 13 => array( 6, 34, 62 ), 14 => array( 6, 26, 46, 66 ), 15 => array( 6, 26, 48, 70 ), 16 => array( 6, 26, 50, 74 ), 17 => array( 6, 30, 54, 78 ), 18 => array( 6, 30, 56, 82 ), 19 => array( 6, 30, 58, 86 ), 20 => array( 6, 34, 62, 90 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing

	const MOST = 666;

	private static $exp = array();
	private static $log = array();

	/**
	 * The squares of a code.
	 *
	 * @param string $text Text; what is over MOST bytes is cut.
	 * @return array[] Rows of 0 and 1.
	 */
	public static function matrix( $text ) {
		$text    = Letters::cut( $text, self::MOST );
		$length  = strlen( $text );
		$version = 1;
		foreach ( self::BLOCKS as $version => $b ) {
			$room = $b[1] * $b[2] + $b[3] * $b[4];
			if ( $length + ( $version < 10 ? 2 : 3 ) <= $room ) {
				break;
			}
		}
		$bits = '0100' . str_pad( decbin( $length ), $version < 10 ? 8 : 16, '0', STR_PAD_LEFT );
		for ( $i = 0; $i < $length; $i++ ) {
			$bits .= str_pad( decbin( ord( $text[ $i ] ) ), 8, '0', STR_PAD_LEFT );
		}
		$bits .= substr( '0000', 0, max( 0, $room * 8 - strlen( $bits ) ) );
		$bits .= str_repeat( '0', ( 8 - strlen( $bits ) % 8 ) % 8 );
		$data  = array_map( 'bindec', str_split( $bits, 8 ) );
		for ( $pad = 0xEC; count( $data ) < $room; $pad ^= 0xEC ^ 0x11 ) {
			$data[] = $pad;
		}
		$words = self::interleave( $data, $b );
		$size  = 17 + 4 * $version;
		list( $grid, $fixed ) = self::frame( $version, $size );
		self::fill( $grid, $fixed, $words, $size );
		$best  = null;
		$least = PHP_INT_MAX;
		for ( $mask = 0; $mask < 8; $mask++ ) {
			$try = self::masked( $grid, $fixed, $mask, $size );
			self::format( $try, $mask, $size );
			$bad = self::penalty( $try, $size );
			if ( $bad < $least ) {
				$least = $bad;
				$best  = $try;
			}
		}
		return $best;
	}

	/** The code as a PNG with the quiet border it needs, or '' without GD. */
	public static function png( $text, $scale = 8 ) {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			return '';
		}
		$rows  = self::matrix( $text );
		$all   = ( count( $rows ) + 8 ) * $scale;
		$image = imagecreatetruecolor( $all, $all );
		$dark  = imagecolorallocate( $image, 0, 0, 0 );
		imagefill( $image, 0, 0, imagecolorallocate( $image, 255, 255, 255 ) );
		foreach ( $rows as $y => $row ) {
			foreach ( $row as $x => $on ) {
				if ( $on ) {
					$left = ( $x + 4 ) * $scale;
					$top  = ( $y + 4 ) * $scale;
					imagefilledrectangle( $image, $left, $top, $left + $scale - 1, $top + $scale - 1, $dark );
				}
			}
		}
		ob_start();
		imagepng( $image );
		return (string) ob_get_clean();
	}

	private static function tables() {
		if ( self::$exp ) {
			return;
		}
		$x = 1;
		for ( $i = 0; $i < 255; $i++ ) {
			self::$exp[ $i ] = $x;
			self::$log[ $x ] = $i;
			$x             <<= 1;
			$x               = $x & 0x100 ? $x ^ 0x11D : $x;
		}
		for ( $i = 255; $i < 512; $i++ ) {
			self::$exp[ $i ] = self::$exp[ $i - 255 ];
		}
	}

	private static function correction( array $data, $count ) {
		self::tables();
		$poly = array( 1 );
		for ( $i = 0; $i < $count; $i++ ) {
			$next = array_fill( 0, count( $poly ) + 1, 0 );
			foreach ( $poly as $j => $c ) {
				$next[ $j ]     ^= $c;
				$next[ $j + 1 ] ^= $c ? self::$exp[ self::$log[ $c ] + $i ] : 0;
			}
			$poly = $next;
		}
		$rest = array_merge( $data, array_fill( 0, $count, 0 ) );
		foreach ( array_keys( $data ) as $i ) {
			if ( $rest[ $i ] ) {
				$lead = self::$log[ $rest[ $i ] ];
				foreach ( $poly as $j => $c ) {
					$rest[ $i + $j ] ^= self::$exp[ self::$log[ $c ] + $lead ];
				}
			}
		}
		return array_slice( $rest, count( $data ) );
	}

	private static function interleave( array $data, array $b ) {
		$blocks = array();
		$fixes  = array();
		$at     = 0;
		foreach ( array_merge( array_fill( 0, $b[1], $b[2] ), $b[3] ? array_fill( 0, $b[3], $b[4] ) : array() ) as $length ) {
			$block    = array_slice( $data, $at, $length );
			$at      += $length;
			$blocks[] = $block;
			$fixes[]  = self::correction( $block, $b[0] );
		}
		$out = array();
		foreach ( array( array( $blocks, max( $b[2], $b[4] ) ), array( $fixes, $b[0] ) ) as $set ) {
			for ( $i = 0; $i < $set[1]; $i++ ) {
				foreach ( $set[0] as $block ) {
					if ( isset( $block[ $i ] ) ) {
						$out[] = $block[ $i ];
					}
				}
			}
		}
		return $out;
	}

	/** Everything that is the same in every code of a version, and where it is. */
	private static function frame( $version, $size ) {
		$grid  = array_fill( 0, $size, array_fill( 0, $size, 0 ) );
		$fixed = $grid;
		$set   = static function ( $y, $x, $on ) use ( &$grid, &$fixed, $size ) {
			if ( $y >= 0 && $x >= 0 && $y < $size && $x < $size ) {
				$grid[ $y ][ $x ]  = $on ? 1 : 0;
				$fixed[ $y ][ $x ] = 1;
			}
		};
		for ( $i = 0; $i < $size; $i++ ) {
			$set( 6, $i, 0 === $i % 2 );
			$set( $i, 6, 0 === $i % 2 );
		}
		foreach ( array( array( 3, 3 ), array( 3, $size - 4 ), array( $size - 4, 3 ) ) as $eye ) {
			for ( $dy = -4; $dy <= 4; $dy++ ) {
				for ( $dx = -4; $dx <= 4; $dx++ ) {
					$far = max( abs( $dy ), abs( $dx ) );
					$set( $eye[0] + $dy, $eye[1] + $dx, 2 !== $far && 4 !== $far );
				}
			}
		}
		$at   = self::ALIGN[ $version ];
		$last = $at ? end( $at ) : 0;
		foreach ( $at as $cy ) {
			foreach ( $at as $cx ) {
				if ( ( 6 === $cy && 6 === $cx ) || ( 6 === $cy && $last === $cx ) || ( $last === $cy && 6 === $cx ) ) {
					continue;
				}
				for ( $dy = -2; $dy <= 2; $dy++ ) {
					for ( $dx = -2; $dx <= 2; $dx++ ) {
						$set( $cy + $dy, $cx + $dx, 1 !== max( abs( $dy ), abs( $dx ) ) );
					}
				}
			}
		}
		// Kept free for format().
		for ( $i = 0; $i < 9; $i++ ) {
			foreach ( array( array( 8, $i ), array( $i, 8 ) ) as $p ) {
				if ( ! $fixed[ $p[0] ][ $p[1] ] ) {
					$set( $p[0], $p[1], false );
				}
			}
		}
		for ( $i = 1; $i < 9; $i++ ) {
			$set( 8, $size - $i, false );
			$set( $size - $i, 8, false );
		}
		if ( $version >= 7 ) {
			$rest = $version;
			for ( $i = 0; $i < 12; $i++ ) {
				$rest = ( $rest << 1 ) ^ ( ( $rest >> 11 ) * 0x1F25 );
			}
			$bits = $version << 12 | $rest;
			for ( $i = 0; $i < 18; $i++ ) {
				$on = ( $bits >> $i ) & 1;
				$a  = $size - 11 + $i % 3;
				$c  = intdiv( $i, 3 );
				$set( $a, $c, $on );
				$set( $c, $a, $on );
			}
		}
		return array( $grid, $fixed );
	}

	private static function fill( array &$grid, array $fixed, array $words, $size ) {
		$n     = 0;
		$total = count( $words ) * 8;
		$up    = true;
		for ( $right = $size - 1; $right > 0; $right -= 2 ) {
			$right = 6 === $right ? 5 : $right;
			for ( $i = 0; $i < $size; $i++ ) {
				$y = $up ? $size - 1 - $i : $i;
				foreach ( array( $right, $right - 1 ) as $x ) {
					if ( ! $fixed[ $y ][ $x ] ) {
						$grid[ $y ][ $x ] = $n < $total ? ( $words[ $n >> 3 ] >> ( 7 - ( $n & 7 ) ) ) & 1 : 0;
						$n++;
					}
				}
			}
			$up = ! $up;
		}
	}

	private static function masked( array $grid, array $fixed, $mask, $size ) {
		for ( $y = 0; $y < $size; $y++ ) {
			for ( $x = 0; $x < $size; $x++ ) {
				if ( $fixed[ $y ][ $x ] ) {
					continue;
				}
				switch ( $mask ) {
					case 0:
						$flip = ( $y + $x ) % 2;
						break;
					case 1:
						$flip = $y % 2;
						break;
					case 2:
						$flip = $x % 3;
						break;
					case 3:
						$flip = ( $y + $x ) % 3;
						break;
					case 4:
						$flip = ( intdiv( $y, 2 ) + intdiv( $x, 3 ) ) % 2;
						break;
					case 5:
						$flip = ( $y * $x ) % 2 + ( $y * $x ) % 3;
						break;
					case 6:
						$flip = ( ( $y * $x ) % 2 + ( $y * $x ) % 3 ) % 2;
						break;
					default:
						$flip = ( ( $y + $x ) % 2 + ( $y * $x ) % 3 ) % 2;
				}
				$grid[ $y ][ $x ] ^= 0 === $flip ? 1 : 0;
			}
		}
		return $grid;
	}

	/** Correction M is 00, so the five bits are the number of the mask. */
	private static function format( array &$grid, $mask, $size ) {
		$rest = $mask;
		for ( $i = 0; $i < 10; $i++ ) {
			$rest = ( $rest << 1 ) ^ ( ( $rest >> 9 ) * 0x537 );
		}
		$bits = ( $mask << 10 | $rest ) ^ 0x5412;
		for ( $i = 0; $i < 15; $i++ ) {
			$on = ( $bits >> $i ) & 1;
			// Down the column beside the first square, then up beside the third.
			if ( $i < 8 ) {
				$grid[ $i < 6 ? $i : $i + 1 ][8] = $on;
				$grid[8][ $size - 1 - $i ]       = $on;
			} else {
				$grid[8][ 8 === $i ? 7 : 14 - $i ] = $on;
				$grid[ $size - 15 + $i ][8]        = $on;
			}
		}
		$grid[ $size - 8 ][8] = 1;
	}

	private static function penalty( array $grid, $size ) {
		$bad  = 0;
		$dark = 0;
		$rows = array();
		for ( $i = 0; $i < $size; $i++ ) {
			$rows[] = implode( '', $grid[ $i ] );
			$rows[] = implode( '', array_column( $grid, $i ) );
			$dark  += array_sum( $grid[ $i ] );
		}
		foreach ( $rows as $row ) {
			preg_match_all( '/0{5,}|1{5,}/', $row, $m );
			foreach ( $m[0] as $run ) {
				$bad += strlen( $run ) - 2;
			}
			$bad += 40 * ( preg_match_all( '/(?=10111010000)/', $row ) + preg_match_all( '/(?=00001011101)/', $row ) );
		}
		for ( $y = 1; $y < $size; $y++ ) {
			for ( $x = 1; $x < $size; $x++ ) {
				$sum  = $grid[ $y ][ $x ] + $grid[ $y - 1 ][ $x ] + $grid[ $y ][ $x - 1 ] + $grid[ $y - 1 ][ $x - 1 ];
				$bad += 0 === $sum || 4 === $sum ? 3 : 0;
			}
		}
		return $bad + 10 * (int) floor( abs( $dark * 20 - $size * $size * 10 ) / ( $size * $size ) );
	}
}
