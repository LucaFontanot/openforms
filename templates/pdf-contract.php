<?php
/**
 * PDF: a contract to sign.
 *
 * Tables and floats only: the library knows neither flex nor grid. $data: title, body, logo,
 * color, ink (read on color), tint, soft, site, number, date, landscape, paper, margin, rtl, base.
 *
 * @package Liberonda\Forms
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- body and base are safe HTML and CSS; colours are checked codes.
$end = $data['rtl'] ? 'left' : 'right';
?>
<?php /* A PDF: mPDF reads this HTML, no queue of WordPress reaches it. */ ?>
<style><?php echo $data['base']; ?>
h1{font-size:21pt;padding-bottom:4mm;border-bottom:.3mm solid <?php echo $data['color']; ?>}
h2{font-size:12.5pt}
.b-text p{text-align:justify}
.a-center p{text-align:center}
.answers{border:.2mm solid <?php echo $data['soft']; ?>}
.answers th,.answers td{padding:2.4mm 4mm;border:.2mm solid <?php echo $data['soft']; ?>}
</style>
<table width="100%"><tr>
<td style="font-size:9pt;color:#5b6470">
<?php
/* translators: %s: number of the entry. */
echo esc_html( $data['site'] . ', ' . sprintf( __( 'document %s', 'liberonda-forms' ), $data['number'] ) );
?>
</td>
<td style="text-align:<?php echo $end; ?>"><?php if ( $data['logo'] ) : ?><img src="<?php echo esc_attr( $data['logo'] ); ?>" style="max-height:16mm;max-width:55mm"><?php endif; ?></td>
</tr></table>
<h1 style="margin:6mm 0 6mm"><?php echo esc_html( $data['title'] ); ?></h1>
<?php echo $data['body']; ?>
