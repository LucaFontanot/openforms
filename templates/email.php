<?php
/**
 * HTML of an e-mail.
 *
 * $data: title, content, footer, lang, rtl, preheader, look (tokens of the chosen design:
 * header, colours, family, width, radius, image, site, footer, address, networks, dark).
 *
 * @package Liberonda\Forms
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;

$data   = isset( $data ) && is_array( $data ) ? $data : get_defined_vars();
$look   = $data['look'];
$dark   = $look['dark'];
$dir    = empty( $data['rtl'] ) ? 'ltr' : 'rtl';
$align  = empty( $data['rtl'] ) ? 'left' : 'right';
$header = $look['header'];
$filled = 'band' === $header || 'ink' === $header;
// The band of a design is its own colour, or that of the text.
$paint = 'ink' === $header ? $look['text'] : $look['accent'];
$on    = Liberonda\Forms\Mail_Themes::on( $paint );
$paper = $look['background'] === $look['card'];
$inert = static function ( $text ) {
	return str_replace( array( '[', ']' ), array( '&#091;', '&#093;' ), esc_html( $text ) );
};
$font  = 'font-family:' . $look['family'] . ';';
$pad   = 32;
$name  = '';
if ( $look['image'] ) {
	$name = '<img src="' . esc_url( $look['image']['url'] ) . '" width="' . (int) $look['image']['width'] . '" alt="' . esc_attr( $look['image']['alt'] ? $look['image']['alt'] : $look['site'] ) . '" style="display:inline-block;border:0;max-width:100%;height:auto">';
} elseif ( 'none' !== $header ) {
	$sizes = array(
		'studio' => 'font-size:17px;font-weight:700;color:' . ( $look['is_dark'] ? '#ffffff' : $look['text'] ),
		'band'   => 'font-size:21px;font-weight:700;color:' . $on,
		'ink'    => 'font-size:30px;font-weight:700;color:' . $on,
		'centre' => 'font-size:22px;font-weight:700;color:' . $look['foot'],
		'letter' => 'font-size:18px;font-style:italic;color:' . $look['link'],
	);
	$name  = '<span class="' . ( $filled ? '' : ( 'centre' === $header ? 'lbf-foot' : ( 'letter' === $header ? 'lbf-link' : 'lbf-ink' ) ) ) . '" style="line-height:1.3;' . esc_attr( isset( $sizes[ $header ] ) ? $sizes[ $header ] : 'font-size:17px;font-weight:700;color:' . $look['text'] ) . '">' . $inert( $look['site'] ) . '</span>';
}
$frame = 'max-width:' . (int) $look['width'] . 'px;border-radius:' . (int) $look['radius'] . 'px;background:' . $look['card'] . ';' . ( 'ledger' === $header ? 'border:1px solid ' . $look['line'] . ';' : '' );
?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $data['lang'] ); ?>" dir="<?php echo esc_attr( $dir ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title><?php echo $inert( $data['title'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></title>
<?php /* An e-mail: no queue of WordPress reaches it. */ ?>
<style>
	.lbf-answers th { text-align: <?php echo esc_attr( $align ); ?>; }
	.lbf-card a { color: <?php echo esc_attr( $look['link'] ); ?>; }
	@media (max-width: 599px) {
		.lbf-pad { padding-left: 20px !important; padding-right: 20px !important; }
		.lbf-col { display: block !important; width: 100% !important; box-sizing: border-box; padding-left: 0 !important; padding-right: 0 !important; }
	}
	@media (prefers-color-scheme: dark) {
		.lbf-bg { background: <?php echo esc_attr( $dark['background'] ); ?> !important; }
		.lbf-card, .lbf-body { background: <?php echo esc_attr( $dark['card'] ); ?> !important; color: <?php echo esc_attr( $dark['text'] ); ?> !important; }
		.lbf-ink, .lbf-answers th, .lbf-answers td { color: <?php echo esc_attr( $dark['text'] ); ?> !important; }
		.lbf-soft, .lbf-answers th.lbf-soft, .lbf-foot, .lbf-foot a { color: <?php echo esc_attr( $dark['soft'] ); ?> !important; }
		.lbf-line { border-color: <?php echo esc_attr( $dark['line'] ); ?> !important; }
		.lbf-tint { background: <?php echo esc_attr( $dark['tint'] ); ?> !important; }
		.lbf-body a.lbf-link, .lbf-link { color: <?php echo esc_attr( $dark['link'] ); ?> !important; }
	}
</style>
</head>
<body class="lbf-bg" style="margin:0;padding:0;background:<?php echo esc_attr( $look['background'] ); ?>;-webkit-text-size-adjust:100%">
<?php if ( ! empty( $data['preheader'] ) ) : ?>
<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all"><?php echo $inert( $data['preheader'] ) . str_repeat( ' &#847;&zwnj;&nbsp;', 60 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
<?php endif; ?>
<table class="lbf-bg" role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:<?php echo esc_attr( $look['background'] ); ?>">
	<tr>
		<td align="center" style="padding:<?php echo $paper ? '20px 0' : '28px 12px'; ?>">
			<?php if ( 'centre' === $header ) : ?>
				<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" style="<?php echo esc_attr( $font ); ?>padding:8px 0 24px;text-align:center"><?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput -- built above from escaped parts. ?></td></tr></table>
			<?php endif; ?>
			<!--[if mso]><table role="presentation" width="<?php echo (int) $look['width']; ?>" align="center" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
			<table class="lbf-card lbf-line" role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" dir="<?php echo esc_attr( $dir ); ?>" style="<?php echo esc_attr( $frame ); ?>">
				<?php if ( 'ribbon' === $header ) : ?>
					<tr><td height="6" bgcolor="<?php echo esc_attr( $look['accent'] ); ?>" style="font-size:0;line-height:6px;height:6px;border-radius:<?php echo (int) $look['radius']; ?>px <?php echo (int) $look['radius']; ?>px 0 0;background:<?php echo esc_attr( $look['accent'] ); ?>">&nbsp;</td></tr>
				<?php endif; ?>
				<?php if ( $name && 'centre' !== $header ) : ?>
					<tr>
						<td class="lbf-pad" align="<?php echo esc_attr( $align ); ?>"<?php echo $filled ? ' bgcolor="' . esc_attr( $paint ) . '"' : ''; ?> style="<?php
							echo esc_attr( $font . 'text-align:' . $align . ';padding:' . ( $filled ? '26px ' . $pad . 'px;background:' . $paint . ';border-radius:' . (int) $look['radius'] . 'px ' . (int) $look['radius'] . 'px 0 0' : '26px ' . $pad . 'px 0' ) . ( 'side' === $header ? ';border-' . $align . ':8px solid ' . $look['accent'] : '' ) );
						?>"><?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput -- built above from escaped parts. ?></td>
					</tr>
					<?php if ( 'ledger' === $header || 'ticket' === $header ) : ?>
						<tr><td class="lbf-pad" style="padding:20px <?php echo (int) $pad; ?>px 0"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td class="lbf-line" height="1" style="font-size:0;line-height:0;border-top:<?php echo esc_attr( 'ledger' === $header ? '4px double ' . $look['link'] : '2px dashed ' . Liberonda\Forms\Mail_Themes::mix( $look['accent'], $look['card'], 0.5 ) ); ?>">&nbsp;</td></tr></table></td></tr>
					<?php elseif ( 'studio' === $header ) : ?>
						<tr><td class="lbf-pad" style="padding:14px <?php echo (int) $pad; ?>px 0"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td width="56" height="8" bgcolor="<?php echo esc_attr( $look['accent'] ); ?>" style="font-size:0;line-height:8px;height:8px;background:<?php echo esc_attr( $look['accent'] ); ?>">&nbsp;</td></tr></table></td></tr>
					<?php endif; ?>
				<?php endif; ?>
				<tr>
					<td class="lbf-body lbf-pad" align="<?php echo esc_attr( $align ); ?>" style="<?php
						echo esc_attr( 'padding:' . ( 'none' === $header && ! $name ? 28 : 24 ) . 'px ' . $pad . 'px 16px;' . $font . 'font-size:15px;line-height:1.6;color:' . $look['text'] . ';text-align:' . $align . ';word-break:break-word;border-radius:' . (int) $look['radius'] . 'px' . ( 'side' === $header ? ';border-' . $align . ':8px solid ' . $look['accent'] : '' ) );
					?>">
						<?php echo wp_kses_post( $data['content'] ); ?>
					</td>
				</tr>
			</table>
			<!--[if mso]></td></tr></table><![endif]-->
			<?php if ( ! empty( $data['footer'] ) || '' !== $look['footer'] || '' !== $look['address'] || $look['networks'] ) : ?>
				<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:<?php echo (int) $look['width']; ?>px">
					<tr>
						<td class="lbf-foot lbf-pad" align="center" style="<?php echo esc_attr( 'padding:22px ' . $pad . 'px 8px;' . $font . 'font-size:13px;line-height:1.6;text-align:center;color:' . $look['foot'] ); ?>">
							<?php
							$lines = array_filter( array( isset( $data['footer'] ) ? $data['footer'] : '', $look['footer'], $look['address'] ), 'strlen' );
							echo implode( '<br>', array_map( $inert, $lines ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by $inert.
							if ( $look['networks'] ) {
								echo '<div style="padding-top:12px">' . Liberonda\Forms\Mail_Render::networks( $look, $look['foot'] ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped there.
							}
							?>
						</td>
					</tr>
				</table>
			<?php endif; ?>
		</td>
	</tr>
</table>
</body>
</html>
