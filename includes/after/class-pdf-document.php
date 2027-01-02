<?php
/**
 * The page of a PDF, from the blocks of the owner and the answers of an entry.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Languages;
use Liberonda\Forms\Merge_Tags;
use Liberonda\Forms\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Answers are escaped before they are here; the HTML of the owner is filtered again after the
 * answers are in it. Pictures are read from the library and handed over as bytes.
 *
 * @internal
 */
class Pdf_Document {

	const FONTS = array(
		'sans'    => 'notosans',
		'serif'   => 'notoserif',
		'display' => 'notodisplay',
	);

	/** Name => bytes. */
	private $images = array();

	private $part;
	private $ctx;

	/**
	 * The bytes of the document.
	 *
	 * @param array  $doc   Document, localised.
	 * @param array  $entry Entry.
	 * @param string $lang  Locale.
	 */
	public static function make( array $doc, array $entry, $lang ) {
		return ( new self( $doc, $entry, $lang ) )->render();
	}

	private function __construct( array $doc, array $entry, $lang ) {
		$this->part = $doc['settings']['pdf'];
		$this->ctx  = array(
			'doc'   => $doc,
			'entry' => $entry,
			'lang'  => $lang,
		);
	}

	private function line( $text ) {
		return Merge_Tags::replace( $text, $this->ctx, 'line' );
	}

	private function render() {
		$part  = $this->part;
		$lang  = $this->ctx['lang'];
		$color = '' !== $part['color'] ? $part['color'] : '#0f4a3c';
		$title = $this->line( '' !== $part['title'] ? $part['title'] : '{form:title}' );
		$logo  = $this->library( $part['logo'], 'logo' );
		$body  = '';
		foreach ( Pdf::blocks( $part, $this->ctx['doc'] ) as $block ) {
			$body .= $this->block( $block );
		}
		$data = array(
			'title'     => $title,
			'body'      => $body,
			'logo'      => $logo ? 'var:logo' : '',
			'color'     => $color,
			'ink'       => self::on( $color ),
			'tint'      => self::tint( $color, .9 ),
			'soft'      => self::tint( $color, .55 ),
			'site'      => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
			'number'    => $this->line( '{entry:id}' ),
			'date'      => $this->line( '{entry:day}' ),
			'landscape' => $part['landscape'],
			'paper'     => $part['landscape'] ? array_reverse( Pdf_Engine::PAPER[ $part['paper'] ] ) : Pdf_Engine::PAPER[ $part['paper'] ],
			'margin'    => $part['margin'],
			'rtl'       => (bool) Languages::is_rtl( $lang ),
			'lang'      => str_replace( '_', '-', $lang ),
			'entry'     => $this->ctx['entry'],
			'base'      => self::base( $color, $part['font'], (bool) Languages::is_rtl( $lang ) ),
		);
		$side  = $data['rtl'] ? 'left' : 'right';
		$small = 'font-size:8pt;color:#5b6470;';
		$head  = $this->line( $part['header'] );
		$foot  = $this->line( $part['footer'] );
		$pages = $part['numbers'] ? '{PAGENO} / {nbpg}' : '';
		return Pdf_Engine::render(
			array(
				'html'      => Templates::render( 'pdf-' . $part['template'], $data ),
				'header'    => '' !== $head ? '<div style="' . $small . 'text-align:' . $side . '">' . self::flat( $head ) . '</div>' : '',
				'footer'    => '' !== $foot . $pages ? '<table width="100%" style="' . $small . '"><tr><td>' . self::flat( $foot ) . '</td><td style="text-align:' . $side . '">' . $pages . '</td></tr></table>' : '',
				'title'     => $title,
				'lang'      => $lang,
				'paper'     => $part['paper'],
				'landscape' => $part['landscape'],
				'margin'    => $part['margin'],
				'font'      => self::FONTS[ $part['font'] ],
				'images'    => $this->images,
			)
		);
	}

	/** Styles every template starts from. */
	private static function base( $color, $font, $rtl ) {
		$start = $rtl ? 'right' : 'left';
		$end   = $rtl ? 'left' : 'right';
		$dark = self::mix( $color, 0, .25 );
		$head = 'display' === $font ? 'notodisplay' : self::FONTS[ $font ];
		return "body{color:#1f2937;line-height:1.5}h1,h2,h3{font-family:$head;color:$dark;line-height:1.2;margin:0}h1{font-size:24pt}h2{font-size:14pt;margin:5mm 0 2mm}h3{font-size:12pt;margin:4mm 0 1mm}p{margin:0 0 3mm}a{color:$dark}"
			. ".a-end,.a-end p,.a-end h2{text-align:$end}.answers th,.answers td{text-align:$start}"
			. '.b{margin:0 0 4mm}.a-center,.a-center p,.a-center h2{text-align:center}.s-large h2{font-size:26pt}.s-small h2{font-size:11pt}.b-text.s-large p{font-size:14pt}.b-text.s-small p{font-size:8.5pt}'
			. '.answers{width:100%;border-collapse:collapse}.answers th{width:34%;vertical-align:top;font-weight:bold;padding:2.2mm 4mm 2.2mm 0}.answers td{vertical-align:top;padding:2.2mm 0}'
			. "hr{color:$color;height:.3mm;border:0}.sign{margin-top:12mm}.sign-top{width:46%;height:22mm;vertical-align:bottom;padding-bottom:1.5mm}.sign-line{border-top:.25mm solid #1f2937;padding-top:1.5mm;font-size:8.5pt;color:#5b6470}";
	}

	/** A line for the edge of the page, where the library reads words in braces as its own. */
	private static function flat( $text ) {
		return str_replace( array( '{', '}' ), array( '&#123;', '&#125;' ), esc_html( $text ) );
	}

	/** Black or white, whichever is read better on a colour. */
	private static function on( $color ) {
		list( $r, $g, $b ) = self::rgb( $color );
		return ( .299 * $r + .587 * $g + .114 * $b ) > 150 ? '#111827' : '#ffffff';
	}

	private static function rgb( $color ) {
		return array( hexdec( substr( $color, 1, 2 ) ), hexdec( substr( $color, 3, 2 ) ), hexdec( substr( $color, 5, 2 ) ) );
	}

	/** A colour mixed with white. */
	private static function tint( $color, $white ) {
		return self::mix( $color, 255, $white );
	}

	/** A colour with a share of white (255) or black (0). */
	private static function mix( $color, $with, $share ) {
		$out = '#';
		foreach ( self::rgb( $color ) as $part ) {
			$out .= str_pad( dechex( (int) round( $part + ( $with - $part ) * $share ) ), 2, '0', STR_PAD_LEFT );
		}
		return $out;
	}

	/** Puts a picture of the media library among the images; false when there is none. */
	private function library( $id, $name ) {
		$id   = (int) $id;
		$path = $id && wp_attachment_is_image( $id ) ? (string) get_attached_file( $id ) : '';
		$bytes = $path ? Uploaded::small( $path ) : '';
		if ( '' === $bytes ) {
			return false;
		}
		$this->images[ $name ] = $bytes;
		return true;
	}

	/** HTML of the owner: safe tags, and pictures of this site only. */
	private function html( $html ) {
		$html = wp_kses_post( $html );
		return (string) preg_replace_callback(
			'/<img\b[^>]*>/i',
			function ( $m ) {
				$src  = preg_match( '/\ssrc=(["\'])(.*?)\1/i', $m[0], $s ) ? html_entity_decode( $s[2], ENT_QUOTES, 'UTF-8' ) : '';
				$id   = $src ? attachment_url_to_postid( preg_replace( '/-\d+x\d+(?=\.\w+$)/', '', $src ) ) : 0;
				$name = 'own' . $id;
				$wide = preg_match( '/\swidth=["\'](\d{1,4})["\']/i', $m[0], $w ) ? ' width="' . (int) $w[1] . '"' : '';
				return $id && $this->library( $id, $name ) ? '<img src="var:' . $name . '"' . $wide . '>' : '';
			},
			$html
		);
	}

	private function block( array $block ) {
		$align = in_array( $block['align'], array( 'center', 'end' ), true ) ? $block['align'] : 'start';
		$open  = '<div class="b b-' . $block['type'] . ' a-' . $align . ' s-' . $block['size'] . '">';
		switch ( $block['type'] ) {
			case 'heading':
				$text = $this->line( $block['text'] );
				return '' === $text ? '' : $open . '<h2>' . Merge_Tags::safe( $text ) . '</h2></div>';
			case 'text':
				return $open . $this->html( Merge_Tags::html( $block['html'], $this->ctx ) ) . '</div>';
			case 'answers':
				return $this->answers( $block, $open );
			case 'signature':
				return $this->signature( $block, $open );
			case 'qr':
				$text = $this->line( $block['text'] );
				$name = 'qr' . $block['id'];
				if ( '' === $text ) {
					return '';
				}
				$this->images[ $name ] = Qr::png( $text );
				$size                  = array( 'small' => 26, 'medium' => 38, 'large' => 55 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				return $open . '<img src="var:' . $name . '" style="width:' . $size[ $block['size'] ] . 'mm"></div>';
			case 'image':
				$name = 'pic' . $block['id'];
				$size = array( 'small' => 30, 'medium' => 60, 'large' => 100 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				return $this->library( $block['image'], $name ) ? $open . '<img src="var:' . $name . '" style="width:' . $size[ $block['size'] ] . '%"></div>' : '';
			case 'line':
				return '<div class="b b-line"><hr></div>';
			case 'break':
				return '<pagebreak />';
			default:
				$size = array( 'small' => 6, 'medium' => 14, 'large' => 30 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				return '<div style="height:' . $size[ $block['size'] ] . 'mm"></div>';
		}
	}

	/** The answers; a drawn one, such as a signature, as a picture. */
	private function answers( array $block, $open ) {
		$opts = array( 'skip' => array( 'password', 'hidden' ) );
		if ( $block['keys'] ) {
			$opts['keys'] = $block['keys'];
		}
		$rows = '';
		foreach ( Merge_Tags::rows( $this->ctx['doc'], $this->ctx['entry'], $opts ) as $i => $row ) {
			$value   = empty( $row['table'] ) ? nl2br( Merge_Tags::safe( $row['text'] ) ) : \Liberonda\Forms\Repeater\View::html( $row['table'] );
			$picture = $row['sensitive'] ? '' : Uploaded::picture( $this->ctx['entry'], $row['key'] );
			if ( '' !== $picture ) {
				$this->images[ 'a' . $block['id'] . $i ] = $picture;
				$value                                   = '<img src="var:a' . $block['id'] . $i . '" style="max-width:60mm;max-height:35mm">';
			}
			$rows .= '<tr class="' . ( $i % 2 ? 'odd' : 'even' ) . '"><th>' . Merge_Tags::safe( $row['label'] ) . '</th><td>' . $value . '</td></tr>';
		}
		return $rows ? $open . '<table class="answers" autosize="1">' . $rows . '</table></div>' : '';
	}

	/** A line to sign on, with the signature drawn in the form above it when there is one. */
	private function signature( array $block, $open ) {
		$picture = $block['field'] ? Uploaded::picture( $this->ctx['entry'], $block['field'] ) : '';
		$name    = 'sign' . $block['id'];
		if ( '' !== $picture ) {
			$this->images[ $name ] = $picture;
		}
		$place = '' !== $picture ? '<img src="var:' . $name . '" style="max-height:20mm">' : '&nbsp;';
		$who   = '' !== $block['text'] ? Merge_Tags::safe( $this->line( $block['text'] ) ) : esc_html__( 'Signature', 'liberonda-forms' );
		// Borders on cells: a block inside a cell is only as wide as its words.
		return $open . '<table class="sign" width="100%">'
			. '<tr><td class="sign-top">' . Merge_Tags::safe( $this->line( '{entry:day}' ) ) . '</td><td width="8%"></td><td class="sign-top">' . $place . '</td></tr>'
			. '<tr><td class="sign-line">' . esc_html__( 'Date', 'liberonda-forms' ) . '</td><td></td><td class="sign-line">' . $who . '</td></tr>'
			. '</table></div>';
	}
}
