<?php
/**
 * PDF: a framed certificate.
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
.b-text p{font-size:13pt}
.b-heading.s-large h2{font-size:38pt;margin:4mm 0 5mm}
.name{text-align:center;font-size:27pt;color:<?php echo $data['color']; ?>;margin:0 0 3mm}
</style>
<div style="position:fixed;left:-<?php echo (int) $data['margin'] - 9; ?>mm;top:-<?php echo (int) $data['margin'] - 3; ?>mm;width:<?php echo (float) $data['paper'][0] - 20; ?>mm;height:<?php echo (float) $data['paper'][1] - 20; ?>mm;border:.9mm solid <?php echo $data['color']; ?>"></div>
<div style="position:fixed;left:-<?php echo (int) $data['margin'] - 12; ?>mm;top:-<?php echo (int) $data['margin'] - 6; ?>mm;width:<?php echo (float) $data['paper'][0] - 25; ?>mm;height:<?php echo (float) $data['paper'][1] - 25; ?>mm;border:.2mm solid <?php echo $data['color']; ?>"></div>
<div style="text-align:center;height:<?php echo $data['landscape'] ? 24 : 40; ?>mm"><?php if ( $data['logo'] ) : ?><img src="<?php echo esc_attr( $data['logo'] ); ?>" style="max-height:20mm;max-width:60mm"><?php endif; ?></div>
<h1 class="name"><?php echo esc_html( $data['title'] ); ?></h1>
<table align="center" width="50"><tr><td style="border-top:.4mm solid <?php echo $data['color']; ?>;width:40mm">&nbsp;</td></tr></table>
<?php echo $data['body']; ?>
<p style="text-align:center;margin-top:8mm;color:#5b6470"><?php echo esc_html( $data['site'] ); ?></p>
