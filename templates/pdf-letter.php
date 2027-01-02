<?php
/**
 * PDF: a letter on the paper of the owner.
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
.rule{border-top:.6mm solid <?php echo $data['color']; ?>;width:22mm;margin:0 0 12mm}
.answers th{color:#5b6470;font-weight:normal}
.answers th,.answers td{border-bottom:.15mm solid <?php echo $data['soft']; ?>}
</style>
<table width="100%"><tr>
<td style="vertical-align:middle"><?php if ( $data['logo'] ) : ?><img src="<?php echo esc_attr( $data['logo'] ); ?>" style="max-height:20mm;max-width:70mm"><?php endif; ?></td>
<td style="text-align:<?php echo $end; ?>;vertical-align:middle;font-size:11pt"><strong><?php echo esc_html( $data['site'] ); ?></strong></td>
</tr></table>
<div style="height:7mm"></div>
<div class="rule"></div>
<?php echo $data['body']; ?>
