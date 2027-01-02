<?php
/**
 * Blocks of an e-mail as HTML and as plain text.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Tables and inline styles, because that is what Outlook and Gmail read. Tags are replaced by
 * Merge_Tags alone, which knows where an answer of a visitor may stand.
 */
class Mail_Render {

	/**
	 * @param array[] $blocks Clean blocks, in the wanted language.
	 * @param array   $ctx    { doc, entry, lang }.
	 * @param array   $look   Tokens of Mail_Themes::resolve().
	 * @param int     $width  Pixels there are for the content.
	 * @return string
	 */
	public static function html( array $blocks, array $ctx, array $look, $width = 0 ) {
		$width = $width ? $width : (int) $look['width'] - 64;
		$out   = '';
		foreach ( $blocks as $block ) {
			$out .= call_user_func( array( self::class, 'draw_' . $block['type'] ), $block, $ctx, $look, $width );
		}
		return $out;
	}

	private static function side( $align, array $ctx ) {
		$rtl = Languages::is_rtl( empty( $ctx['lang'] ) ? get_locale() : $ctx['lang'] );
		return array(
			'start'  => $rtl ? 'right' : 'left',
			'center' => 'center',
			'end'    => $rtl ? 'left' : 'right',
		)[ $align ];
	}

	/** A template of ours with tags in it: names of the form and answers are escaped on the way in. */
	private static function fill( $html, array $ctx ) {
		return Merge_Tags::replace( $html, $ctx, 'html' );
	}

	private static function rows( $inner, $align, $gap = 20 ) {
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%"><tr><td align="' . $align . '" style="padding:0 0 ' . (int) $gap . 'px;text-align:' . $align . '">' . $inner . '</td></tr></table>';
	}

	private static function draw_heading( array $b, array $ctx, array $look ) {
		if ( '' === $b['text'] ) {
			return '';
		}
		$size  = array( 1 => $look['heading'], 2 => max( 18, (int) round( $look['heading'] * 0.78 ) ), 3 => 17 )[ $b['level'] ];
		$color = $b['color'] ? $b['color'] : $look['text'];
		$style = 'margin:0 0 14px;font-family:' . $look['family'] . ";font-size:{$size}px;line-height:1.25;font-weight:700;color:$color;text-align:" . self::side( $b['align'], $ctx );
		return self::fill( '<h' . $b['level'] . ( $b['color'] ? '' : ' class="lbf-ink"' ) . ' style="' . esc_attr( $style ) . '">' . esc_html( $b['text'] ) . '</h' . $b['level'] . '>', $ctx );
	}

	private static function draw_text( array $b, array $ctx, array $look ) {
		if ( '' === trim( $b['html'] ) ) {
			return '';
		}
		$size  = array( 'small' => 13, 'normal' => 15, 'large' => 18 )[ $b['size'] ];
		$style = "font-size:{$size}px;line-height:1.6;text-align:" . self::side( $b['align'], $ctx );
		// Answers are escaped by now: these tags can only be the owner's.
		$html = str_replace(
			array( '<p>', '<ul>', '<ol>', '<li>', '<a href=' ),
			array( '<p style="margin:0 0 14px">', '<ul style="margin:0 0 14px;padding:0 24px">', '<ol style="margin:0 0 14px;padding:0 24px">', '<li style="margin:0 0 6px">', '<a class="lbf-link" style="color:' . $look['link'] . '" href=' ),
			Merge_Tags::html( $b['html'], array( 'look' => $look ) + $ctx )
		);
		return '<div style="' . esc_attr( $style ) . '">' . $html . '</div><div style="font-size:0;line-height:6px;height:6px">&nbsp;</div>';
	}

	/** The chosen answers, in the chosen order. */
	private static function answers( array $b, array $ctx ) {
		$rows = Merge_Tags::rows(
			$ctx['doc'],
			$ctx['entry'],
			array(
				'keys'  => $b['fields'],
				'empty' => $b['empty'],
				'lang'  => isset( $ctx['lang'] ) ? $ctx['lang'] : '',
			)
		);
		$place = array_flip( $b['fields'] );
		if ( $place ) {
			usort(
				$rows,
				static function ( $one, $two ) use ( $place ) {
					return $place[ $one['key'] ] - $place[ $two['key'] ];
				}
			);
		}
		return $rows;
	}

	private static function draw_answers( array $b, array $ctx, array $look ) {
		$rows = self::answers( $b, $ctx );
		if ( ! $rows ) {
			return '';
		}
		$align = self::side( 'start', $ctx );
		$out   = '';
		$last  = count( $rows ) - 1;
		foreach ( $rows as $i => $row ) {
			$label = Merge_Tags::safe( $row['label'] );
			$value = '' === $row['text'] ? '<span class="lbf-soft" style="color:' . $look['soft'] . '">' . esc_html__( 'No answer', 'liberonda-forms' ) . '</span>' : ( empty( $row['files'] ) ? nl2br( Merge_Tags::safe( $row['text'] ) ) : Merge_Tags::linked( $row['files'], 'html' ) );
			$value = empty( $row['table'] ) ? $value : Repeater\View::html( $row['table'], $look );
			$rule  = $i < $last ? 'border-bottom:1px solid ' . $look['line'] . ';' : '';
			if ( 'table' === $b['layout'] ) {
				$cell = "padding:11px 0;vertical-align:top;text-align:$align;font-size:15px;line-height:1.5;$rule";
				$out .= '<tr><th class="lbf-soft lbf-line" width="36%" align="' . $align . '" valign="top" style="' . esc_attr( $cell . 'padding-' . ( 'left' === $align ? 'right' : 'left' ) . ':16px;font-weight:400;color:' . $look['soft'] ) . '">' . $label . '</th>'
					. '<td class="lbf-ink lbf-line" align="' . $align . '" valign="top" style="' . esc_attr( $cell . 'color:' . $look['text'] ) . '">' . $value . '</td></tr>';
			} elseif ( 'cards' === $b['layout'] ) {
				$out .= '<tr><td class="lbf-tint lbf-ink" bgcolor="' . $look['tint'] . '" align="' . $align . '" style="' . esc_attr( 'padding:12px 16px;border-radius:' . min( 10, (int) $look['radius'] ) . 'px;background:' . $look['tint'] . ';color:' . $look['text'] . ";text-align:$align;font-size:15px;line-height:1.5" ) . '">'
					. '<span class="lbf-soft" style="font-size:13px;color:' . $look['soft'] . '">' . $label . '</span><br>' . $value . '</td></tr>'
					. ( $i < $last ? '<tr><td height="8" style="font-size:0;line-height:8px;height:8px">&nbsp;</td></tr>' : '' );
			} else {
				$out .= '<tr><td class="lbf-ink" align="' . $align . '" style="' . esc_attr( 'padding:0 0 12px;color:' . $look['text'] . ";text-align:$align;font-size:15px;line-height:1.5" ) . '"><strong>' . $label . '</strong><br>' . $value . '</td></tr>';
			}
		}
		return '<table class="lbf-answers" role="' . ( 'table' === $b['layout'] ? 'table' : 'presentation' ) . '" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:' . ( 'cards' === $b['layout'] ? 'separate' : 'collapse' ) . '">' . $out . '</table><div style="font-size:0;line-height:20px;height:20px">&nbsp;</div>';
	}

	private static function draw_button( array $b, array $ctx, array $look ) {
		if ( '' === $b['label'] || '' === $b['url'] ) {
			return '';
		}
		$align = self::side( $b['align'], $ctx );
		$html  = self::fill( self::rows( self::button( array( 'url' => esc_attr( $b['url'] ) ) + $b, $align, $look ), $align, 24 ), $ctx );
		// A button that leads nowhere, because the answer was left empty, is no button.
		return preg_match( '/<a[^>]* href="[^"]+"/', $html ) ? $html : '';
	}

	/**
	 * A button alone.
	 *
	 * @param array  $b     label, url (escaped), color, style, wide.
	 * @param string $align left, center or right.
	 * @param array  $look  Tokens.
	 * @param string $more  More attributes of the link, escaped.
	 * @return string
	 */
	public static function button( array $b, $align, array $look, $more = '' ) {
		$color  = $b['color'] ? $b['color'] : $look['accent'];
		$filled = 'filled' === $b['style'];
		$ink    = $filled ? Mail_Themes::on( $color ) : Mail_Themes::readable( $color, $look['card'] );
		$edge   = $filled ? $color : $ink;
		$cell   = 'border-radius:' . $look['corner'] . ";border:2px solid $edge;" . ( $filled ? "background:$color;" : '' );
		$link   = 'display:inline-block;padding:12px 26px;font-family:' . $look['family'] . ";font-size:16px;line-height:1.25;font-weight:700;color:$ink;text-decoration:none;border-radius:" . $look['corner'] . ( $b['wide'] ? ';width:100%;padding:13px 0' : '' );
		// The cell is the button: Outlook does not draw the padding of a link.
		return '<table role="presentation" ' . ( $b['wide'] ? 'width="100%" ' : '' ) . 'align="' . $align . '" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" ' . ( $filled ? 'bgcolor="' . $color . '" ' : '' ) . 'style="' . esc_attr( $cell ) . '"><a' . $more . ( $filled ? '' : ' class="lbf-link"' ) . ' href="' . $b['url'] . '" style="' . esc_attr( $link ) . '">' . esc_html( $b['label'] ) . '</a></td></tr></table>';
	}

	private static function draw_image( array $b, array $ctx, array $look, $width ) {
		$image = Mail_Themes::image( $b['image'], (int) round( $width * $b['width'] / 100 ) );
		if ( ! $image ) {
			return '';
		}
		$align = self::side( $b['align'], $ctx );
		$html  = self::picture( $image, '' !== $b['alt'] ? $b['alt'] : $image['alt'], 'max-width:100%;height:auto;border-radius:' . min( 8, (int) $look['radius'] ) . 'px' );
		$html  = '' !== $b['url'] ? '<a href="' . esc_attr( $b['url'] ) . '">' . $html . '</a>' : $html;
		return self::fill( self::rows( $html, $align ), $ctx );
	}

	private static function picture( array $image, $alt, $style ) {
		return '<img src="' . esc_url( $image['url'] ) . '" width="' . (int) $image['width'] . '" alt="' . esc_attr( $alt ) . '" style="' . esc_attr( 'display:inline-block;border:0;' . $style ) . '">';
	}

	private static function draw_divider( array $b, array $ctx, array $look ) {
		$color = $b['color'] ? $b['color'] : ( 'thick' === $b['style'] ? $look['accent'] : $look['line'] );
		$rule  = array( 'solid' => '1px solid', 'dashed' => '2px dashed', 'thick' => '4px solid' )[ $b['style'] ];
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%"><tr><td height="1" class="' . ( $b['color'] || 'thick' === $b['style'] ? '' : 'lbf-line' ) . '" style="font-size:0;line-height:0;border-top:' . esc_attr( "$rule $color" ) . '">&nbsp;</td></tr><tr><td height="20" style="font-size:0;line-height:20px;height:20px">&nbsp;</td></tr></table>';
	}

	private static function draw_spacer( array $b ) {
		return '<div style="font-size:0;line-height:' . $b['height'] . 'px;height:' . $b['height'] . 'px">&nbsp;</div>';
	}

	private static function draw_signature( array $b, array $ctx, array $look ) {
		$lines = '';
		foreach ( array( 'name' => 'font-weight:700', 'role' => 'soft', 'details' => 'soft' ) as $key => $style ) {
			if ( '' !== $b[ $key ] ) {
				$lines .= ( $lines ? '<br>' : '' ) . ( 'soft' === $style ? '<span class="lbf-soft" style="color:' . $look['soft'] . '">' : '<span class="lbf-ink" style="font-weight:700;color:' . $look['text'] . '">' ) . esc_html( $b[ $key ] ) . '</span>';
			}
		}
		$photo = Mail_Themes::image( $b['image'], 64 );
		if ( ! $lines && ! $photo ) {
			return '';
		}
		$align = self::side( 'start', $ctx );
		$far   = 'left' === $align ? 'right' : 'left';
		$html  = '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>'
			. ( $photo ? '<td width="64" valign="top" style="padding-' . $far . ':16px">' . self::picture( $photo, '', 'border-radius:8px;height:auto' ) . '</td>' : '' )
			. '<td valign="middle" align="' . $align . '" style="font-size:14px;line-height:1.5;text-align:' . $align . '">' . $lines . '</td></tr></table>';
		return self::fill( self::rows( $html, $align ), $ctx );
	}

	private static function draw_social( array $b, array $ctx, array $look ) {
		$links = self::networks( $look, $look['link'] );
		return $links ? self::rows( $links, self::side( $b['align'], $ctx ) ) : '';
	}

	/** Links to the networks of the site. Where pictures are switched off, their names are read. */
	public static function networks( array $look, $color ) {
		$out = '';
		foreach ( $look['networks'] as $name => $url ) {
			$label = 'website' === $name ? preg_replace( '/^www\./', '', (string) wp_parse_url( $url, PHP_URL_HOST ) ) : Mail_Themes::SOCIAL[ $name ];
			$image = array(
				'url'   => LIBERONDA_FORMS_URL . 'assets/mail/' . $name . '.png',
				'width' => 32,
			);
			$out  .= '<a href="' . esc_url( $url ) . '" title="' . esc_attr( $label ) . '" style="display:inline-block;margin:0 4px 8px;text-decoration:none">' . self::picture( $image, $label, "height:32px;font-size:13px;line-height:32px;vertical-align:middle;color:$color" ) . '</a>';
		}
		return $out;
	}

	private static function draw_columns( array $b, array $ctx, array $look, $width ) {
		$count  = count( $b['columns'] );
		$shares = 3 === $count ? array( 'equal' => array( 33, 34, 33 ), 'start' => array( 50, 25, 25 ), 'end' => array( 25, 25, 50 ) ) : array( 'equal' => array( 50, 50 ), 'start' => array( 64, 36 ), 'end' => array( 36, 64 ) );
		$align  = self::side( 'start', $ctx );
		$far    = 'left' === $align ? 'right' : 'left';
		$cells  = '';
		foreach ( $b['columns'] as $i => $column ) {
			$share  = $shares[ $b['split'] ][ $i ];
			$gap    = $i < $count - 1 ? 20 : 0;
			$cells .= '<td class="lbf-col" width="' . $share . '%" valign="top" align="' . $align . '" style="vertical-align:top;padding-' . $far . ':' . $gap . 'px">' . self::html( $column, $ctx, $look, (int) floor( $width * $share / 100 ) - $gap ) . '</td>';
		}
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%"><tr>' . $cells . '</tr></table>';
	}

	/** The same blocks for whoever reads plain text. */
	public static function text( array $blocks, array $ctx, array $look ) {
		$out = array();
		foreach ( $blocks as $b ) {
			$say = static function ( $text ) use ( $ctx ) {
				return trim( Merge_Tags::replace( $text, $ctx, 'text' ) );
			};
			switch ( $b['type'] ) {
				case 'heading':
					$out[] = $say( $b['text'] );
					break;
				case 'text':
					$out[] = Merge_Tags::text( self::spelled( $b['html'] ), $ctx );
					break;
				case 'answers':
					$out[] = Merge_Tags::table( self::answers( $b, $ctx ), 'text' );
					break;
				case 'button':
					$url   = '' === $b['label'] || '' === $b['url'] ? '' : esc_url_raw( $say( $b['url'] ) );
					$out[] = $url ? $say( $b['label'] ) . ': ' . $url : '';
					break;
				case 'signature':
					$out[] = implode( "\n", array_filter( array( $say( $b['name'] ), $say( $b['role'] ), $say( $b['details'] ) ), 'strlen' ) );
					break;
				case 'divider':
					$out[] = '----------';
					break;
				case 'social':
					$links = array();
					foreach ( $look['networks'] as $name => $url ) {
						$links[] = Mail_Themes::SOCIAL[ $name ] . ': ' . $url;
					}
					$out[] = implode( "\n", $links );
					break;
				case 'columns':
					foreach ( $b['columns'] as $column ) {
						$out[] = self::text( $column, $ctx, $look );
					}
			}
		}
		return implode( "\n\n", array_filter( $out, 'strlen' ) );
	}

	/** Links with their address behind the words, and list items with a dash. */
	private static function spelled( $html ) {
		$html = preg_replace_callback(
			'~<a\s[^>]*href="([^"]+)"[^>]*>(.*?)</a>~is',
			static function ( $m ) {
				// A file says its name, kind and address on lines of its own.
				if ( preg_match( '/^\{(?:download|pdf)\}$/', $m[1] ) ) {
					return $m[2] . ":\n" . $m[1] . "\n";
				}
				return trim( wp_strip_all_tags( $m[2] ) ) === $m[1] ? $m[2] : $m[2] . ' (' . $m[1] . ')';
			},
			$html
		);
		return str_replace( '<li>', '- ', (string) $html );
	}
}
