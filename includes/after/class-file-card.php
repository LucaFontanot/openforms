<?php
/**
 * How a file to download looks: in an e-mail, on a page and in plain text.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Mail_Render;
use Liberonda\Forms\Merge_Tags;

defined( 'ABSPATH' ) || exit;

/**
 * Each file has its name, its kind, its size and a large button; under them, until when the links
 * work. A file is { name, link } and, where they are known, file (its name on the disk), size, url.
 *
 * @internal
 */
class File_Card {

	/** Kind of a file, as people call it: PDF, ZIP. '' when it cannot be told. */
	public static function kind( array $file ) {
		$name = ! empty( $file['file'] ) ? $file['file'] : ( ! empty( $file['url'] ) ? (string) wp_parse_url( $file['url'], PHP_URL_PATH ) : '' );
		$end  = pathinfo( $name, PATHINFO_EXTENSION );
		$page = array( 'php', 'html', 'htm', 'asp', 'aspx', 'jsp' );
		return preg_match( '/^[a-z0-9]{2,5}$/i', $end ) && ! in_array( strtolower( $end ), $page, true ) ? strtoupper( $end ) : '';
	}

	private static function size( array $file ) {
		return empty( $file['size'] ) ? '' : (string) size_format( $file['size'], $file['size'] < MB_IN_BYTES ? 0 : 1 );
	}

	/** "PDF, 2.4 MB", or what is known of it. */
	private static function about( array $file ) {
		return implode( ', ', array_filter( array( self::kind( $file ), self::size( $file ) ), 'strlen' ) );
	}

	/** Until when the links work; '' when they have no end. */
	private static function until( $until, $count ) {
		if ( ! $until ) {
			return '';
		}
		$day = wp_date( get_option( 'date_format' ), $until );
		/* translators: %s: a date. */
		return sprintf( _n( 'The link works until %s.', 'The links work until %s.', $count, 'liberonda-forms' ), $day );
	}

	/**
	 * For an e-mail, in its look.
	 *
	 * @param array[] $files  Files.
	 * @param string  $button Words of the button.
	 * @param int     $until  Last moment of the links, 0 for none.
	 * @param array   $look   Tokens of Mail_Themes::resolve().
	 * @param bool    $rtl    Whether the e-mail is read from the right.
	 * @return string
	 */
	public static function mail( array $files, $button, $until, array $look, $rtl = false ) {
		$align = $rtl ? 'right' : 'left';
		$gap   = '<div style="font-size:0;line-height:12px;height:12px">&nbsp;</div>';
		$out   = '';
		foreach ( $files as $file ) {
			$name  = Merge_Tags::safe( $file['name'] );
			$about = self::about( $file );
			$cell  = 'padding:18px 20px 20px;border-radius:' . min( 10, (int) $look['radius'] ) . 'px;background:' . $look['tint'] . ';color:' . $look['text'] . ';text-align:' . $align;
			$link  = array(
				'label' => $button,
				'url'   => esc_url( $file['link'] ),
				'color' => '',
				'style' => 'filled',
				'wide'  => true,
			);
			$out  .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:separate"><tr><td class="lbf-tint lbf-ink" bgcolor="' . $look['tint'] . '" align="' . $align . '" style="' . esc_attr( $cell ) . '">'
				. '<div class="lbf-ink" style="' . esc_attr( 'margin:0;font-size:18px;line-height:1.35;font-weight:700;color:' . $look['text'] ) . '">' . $name . '</div>'
				. ( '' !== $about ? '<div class="lbf-soft" style="' . esc_attr( 'margin:2px 0 0;font-size:14px;line-height:1.5;color:' . $look['soft'] ) . '">' . esc_html( $about ) . '</div>' : '' )
				. '<div style="font-size:0;line-height:14px;height:14px">&nbsp;</div>'
				// Read aloud, one button is told from the next.
				. Mail_Render::button( $link, $align, $look, ' aria-label="' . esc_attr( $button ) . ': ' . $name . '"' )
				. '</td></tr></table>' . $gap;
		}
		$ends = self::until( $until, count( $files ) );
		return $out . ( $out && '' !== $ends ? '<div class="lbf-soft" style="' . esc_attr( 'margin:0 0 20px;font-size:14px;line-height:1.5;color:' . $look['soft'] ) . '">' . esc_html( $ends ) . '</div>' : '' );
	}

	/** For the thank-you screen and the page of a confirmed address. */
	public static function screen( array $files, $button, $until ) {
		$list = '';
		foreach ( $files as $file ) {
			$name  = Merge_Tags::safe( $file['name'] );
			$kind  = self::kind( $file );
			$size  = self::size( $file );
			$list .= '<li>' . ( '' !== $kind ? '<span class="lbf-after-kind">' . esc_html( $kind ) . '</span>' : '' )
				. '<span class="lbf-after-file"><strong>' . $name . '</strong>' . ( '' !== $size ? ' <small>' . esc_html( $size ) . '</small>' : '' ) . '</span>'
				. '<a class="lbf-after-button wp-element-button" href="' . esc_url( $file['link'] ) . '" rel="nofollow">' . esc_html( $button ) . '<span class="lbf-sr"> ' . $name . '</span></a></li>';
		}
		$ends = self::until( $until, count( $files ) );
		return $list ? '<ul>' . $list . '</ul>' . ( '' !== $ends ? '<p class="lbf-after-until">' . esc_html( $ends ) . '</p>' : '' ) : '';
	}

	/** For who reads plain text: the address has a line of its own, so that it can be opened. */
	public static function text( array $files, $until ) {
		$out = array();
		foreach ( $files as $file ) {
			$about = self::about( $file );
			$out[] = $file['name'] . ( '' !== $about ? ' (' . $about . ')' : '' ) . ":\n" . $file['link'];
		}
		if ( $out ) {
			$out[] = self::until( $until, count( $files ) );
		}
		return implode( "\n\n", array_filter( $out, 'strlen' ) );
	}

	/** Moves the files out of the paragraph they stand in: a card is no part of a sentence. */
	public static function apart( $html ) {
		return (string) preg_replace_callback(
			'~(<p(?:\s[^>]*)?>)((?:(?!</?p[\s>]).)*\{(?:download|pdf)\}(?:(?!</?p[\s>]).)*)</p>~s',
			static function ( $m ) {
				$out = '';
				foreach ( preg_split( '/(\{(?:download|pdf)\})/', $m[2], -1, PREG_SPLIT_DELIM_CAPTURE ) as $i => $part ) {
					if ( $i % 2 ) {
						$out .= $part;
						continue;
					}
					// A tag that opens on one side and closes on the other cannot be parted.
					if ( preg_match( '~<(?!br\s*/?>)~i', $part ) ) {
						return $m[0];
					}
					$part = preg_replace( '~^(?:\s|<br\s*/?>)+|(?:\s|<br\s*/?>)+$~i', '', $part );
					$out .= preg_match( '/^[.,;:!]*$/', $part ) ? '' : $m[1] . $part . '</p>';
				}
				return $out;
			},
			$html
		);
	}
}
