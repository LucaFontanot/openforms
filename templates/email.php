<?php
/**
 * HTML of an e-mail.
 *
 * @package OpenForms
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;

$data  = isset( $data ) && is_array( $data ) ? $data : get_defined_vars();
$dir   = empty( $data['rtl'] ) ? 'ltr' : 'rtl';
$align = empty( $data['rtl'] ) ? 'left' : 'right';
?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $data['lang'] ); ?>" dir="<?php echo esc_attr( $dir ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title><?php echo str_replace( array( '[', ']' ), array( '&#091;', '&#093;' ), esc_html( $data['title'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></title>
<style>
	.opf-answers th { text-align: <?php echo esc_attr( $align ); ?>; }
	@media (prefers-color-scheme: dark) {
		.opf-bg { background: #14181a !important; }
		.opf-card, .opf-card td, .opf-card th, .opf-card p { background: #1f2427 !important; color: #e8e8e8 !important; }
		.opf-card a { color: #9ecbff !important; }
	}
</style>
</head>
<body class="opf-bg" style="margin:0;padding:0;background:#f2f2f2">
<table class="opf-bg" role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f2f2">
	<tr>
		<td align="center" style="padding:24px 12px">
			<table class="opf-card" role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="<?php echo esc_attr( $dir ); ?>" style="max-width:600px;background:#ffffff;border-radius:6px">
				<tr>
					<td align="<?php echo esc_attr( $align ); ?>" style="padding:24px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1d1d1d;text-align:<?php echo esc_attr( $align ); ?>;word-break:break-word">
						<?php echo wp_kses_post( $data['content'] ); ?>
					</td>
				</tr>
			</table>
			<?php if ( ! empty( $data['footer'] ) ) : ?>
				<p style="font-family:Arial,Helvetica,sans-serif;font-size:12px;color:#6b6b6b"><?php echo esc_html( $data['footer'] ); ?></p>
			<?php endif; ?>
		</td>
	</tr>
</table>
</body>
</html>
