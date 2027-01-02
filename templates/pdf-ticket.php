<?php
/**
 * PDF: a ticket or receipt with a code.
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
.stub{border:.5mm solid <?php echo $data['color']; ?>}
.end{border-collapse:collapse}
.head{background-color:<?php echo $data['color']; ?>;color:<?php echo $data['ink']; ?>;padding:7mm 8mm}
.head h1{color:<?php echo $data['ink']; ?>;font-size:24pt}
.number{font-size:26pt;font-weight:bold;color:<?php echo $data['color']; ?>}
.main{padding:6mm 8mm 8mm}
.tear{border-top:.5mm dashed <?php echo $data['color']; ?>;padding:5mm 8mm;vertical-align:middle}
.answers th{font-weight:normal;color:#5b6470}
.answers td{font-weight:bold;font-size:12pt}
</style>
<div class="stub">
<div class="head"><h1 style="color:<?php echo $data['ink']; ?>"><?php echo esc_html( $data['title'] ); ?></h1><?php echo esc_html( $data['site'] ); ?></div>
<div class="main"><?php echo $data['body']; ?></div>
<table class="end" width="100%"><tr>
<td class="tear"><?php if ( $data['logo'] ) : ?><img src="<?php echo esc_attr( $data['logo'] ); ?>" style="max-height:14mm;max-width:45mm"><?php endif; ?> <?php echo esc_html( $data['date'] ); ?></td>
<td class="tear number" style="text-align:<?php echo $end; ?>"><?php echo esc_html( $data['number'] ); ?></td>
</tr></table>
</div>
