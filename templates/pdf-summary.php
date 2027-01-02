<?php
/**
 * PDF: all answers in a table.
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
.top{background-color:<?php echo $data['color']; ?>;color:<?php echo $data['ink']; ?>}
.top td{padding:7mm 8mm;vertical-align:middle}
.top h1{color:<?php echo $data['ink']; ?>;font-size:20pt}
.answers th,.answers td{padding:2.8mm 4mm;border-bottom:.15mm solid <?php echo $data['soft']; ?>}
.answers .odd th,.answers .odd td{background-color:<?php echo $data['tint']; ?>}
</style>
<table class="top" width="100%"><tr>
<td><h1 style="color:<?php echo $data['ink']; ?>"><?php echo esc_html( $data['title'] ); ?></h1></td>
<?php if ( $data['logo'] ) : ?><td style="text-align:<?php echo $end; ?>" width="30%"><img src="<?php echo esc_attr( $data['logo'] ); ?>" style="max-height:16mm;max-width:45mm"></td><?php endif; ?>
</tr></table>
<table width="100%" style="margin:4mm 0 7mm;color:#5b6470;font-size:9pt"><tr>
<td><?php echo esc_html( $data['site'] ); ?></td>
<td style="text-align:<?php echo $end; ?>">
<?php
/* translators: 1: number of the entry, 2: date. */
echo esc_html( sprintf( __( 'Number %1$s, %2$s', 'liberonda-forms' ), $data['number'], $data['date'] ) );
?>
</td>
</tr></table>
<?php echo $data['body']; ?>
