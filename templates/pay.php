<?php
/**
 * The page of a payment: what is to be paid, how, and whether it was.
 * $data: lang, rtl, site, home, name, heading, text, alert, html and note (safe HTML), rows
 * ({ kind, label, amount }), number, action, ways ({ id, label }), other, form ({ action, fields }),
 * refresh, test.
 *
 * @package Liberonda\Forms
 * @version 1.0
 */

defined( 'ABSPATH' ) || exit;

$data = isset( $data ) && is_array( $data ) ? $data : get_defined_vars();
?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $data['lang'] ); ?>" dir="<?php echo empty( $data['rtl'] ) ? 'ltr' : 'rtl'; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<?php if ( '' !== $data['refresh'] ) : ?>
<meta http-equiv="refresh" content="10;url=<?php echo esc_url( $data['refresh'] ); ?>">
<?php endif; ?>
<title><?php echo esc_html( $data['heading'] . ' - ' . $data['site'] ); ?></title>
<?php
wp_register_style( 'liberonda_forms_pay_page', false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- No file.
ob_start();
?>
	:root { --line: #d4d7dc; --soft: #f4f5f7; --accent: #1d4ed8; --on: #fff; --warn: #fff4d6; --warn-text: #5c3d00; }
	@media (prefers-color-scheme: dark) { :root { --line: #474b52; --soft: #24272c; --accent: #9db8ff; --on: #10131a; --warn: #4a3a10; --warn-text: #ffe9b0; } }
	* { box-sizing: border-box; }
	body { margin: 0; padding: 2rem 1.25rem; font: 1.0625rem/1.6 system-ui, sans-serif; overflow-wrap: anywhere; }
	main { max-width: 32rem; margin-inline: auto; }
	h1 { font-size: 1.75rem; line-height: 1.2; margin: 0 0 .75rem; }
	p { margin: 0 0 1rem; }
	table { width: 100%; border-collapse: collapse; margin-block: 1.25rem; }
	th, td { padding-block: .5rem; text-align: start; font-weight: 400; vertical-align: top; }
	td { text-align: end; padding-inline-start: 1rem; white-space: nowrap; font-variant-numeric: tabular-nums; }
	tr.total > * { border-block-start: 1px solid var(--line); font-weight: 600; font-size: 1.125rem; }
	button { display: block; width: 100%; min-height: 3rem; margin-block: .625rem; padding: .625rem 1rem; border: 1px solid var(--accent); border-radius: .5rem; background: var(--accent); color: var(--on); font: inherit; font-weight: 600; cursor: pointer; }
	button.other { background: transparent; color: inherit; border-color: var(--line); }
	a { color: var(--accent); }
	dt { font-size: .9375rem; }
	dd { margin: 0 0 .625rem; font-weight: 600; }
	:focus-visible { outline: 3px solid var(--accent); outline-offset: 2px; }
	.alert, .test { padding: .75rem 1rem; border-radius: .5rem; background: var(--warn); color: var(--warn-text); }
	.box { padding: 1rem; border-radius: .5rem; background: var(--soft); margin-block: 1rem; }
	.box > :last-child { margin-block-end: 0; }
	.small { font-size: .9375rem; }
	h2 { font-size: 1.125rem; margin: 1.5rem 0 .25rem; }
<?php
wp_add_inline_style( 'liberonda_forms_pay_page', ob_get_clean() );
wp_print_styles( 'liberonda_forms_pay_page' );
?>
</head>
<body>
<main>
<?php if ( $data['test'] ) : ?>
	<p class="test"><?php esc_html_e( 'Test mode: no money moves.', 'liberonda-forms' ); ?></p>
<?php endif; ?>
	<h1><?php echo esc_html( $data['heading'] ); ?></h1>
<?php if ( '' !== $data['alert'] ) : ?>
	<p class="alert" role="alert"><?php echo esc_html( $data['alert'] ); ?></p>
<?php endif; ?>
<?php if ( '' !== $data['text'] ) : ?>
	<p><?php echo esc_html( $data['text'] ); ?></p>
<?php endif; ?>
<?php if ( '' !== $data['html'] ) : ?>
	<div class="box"><?php echo wp_kses_post( $data['html'] ); ?></div>
<?php endif; ?>
<?php if ( $data['rows'] ) : ?>
	<table aria-label="<?php echo esc_attr( '' !== $data['name'] ? $data['name'] : $data['heading'] ); ?>">
	<?php foreach ( $data['rows'] as $row ) : ?>
		<tr class="<?php echo esc_attr( $row['kind'] ); ?>"><th scope="row"><?php echo esc_html( $row['label'] ); ?></th><td><?php echo esc_html( $row['amount'] ); ?></td></tr>
	<?php endforeach; ?>
	</table>
<?php endif; ?>
<?php if ( '' !== $data['note'] ) : ?>
	<div><?php echo wp_kses_post( $data['note'] ); ?></div>
<?php endif; ?>
<?php if ( $data['form'] ) : ?>
	<form id="lbf-pay" method="post" action="<?php echo esc_url( $data['form']['action'] ); ?>">
	<?php foreach ( $data['form']['fields'] as $name => $value ) : ?>
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
	<?php endforeach; ?>
		<button type="submit"><?php esc_html_e( 'Go to the payment page', 'liberonda-forms' ); ?></button>
	</form>
	<?php wp_print_inline_script_tag( "document.getElementById( 'lbf-pay' ).submit();" ); ?>
<?php elseif ( $data['ways'] ) : ?>
	<?php if ( $data['other'] ) : ?>
	<h2><?php esc_html_e( 'Pay in another way', 'liberonda-forms' ); ?></h2>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( $data['action'] ); ?>">
	<?php foreach ( $data['ways'] as $way ) : ?>
		<button type="submit" name="liberonda_forms_way" value="<?php echo esc_attr( $way['id'] ); ?>"<?php echo $data['other'] ? ' class="other"' : ''; ?>><?php echo esc_html( $way['label'] ); ?></button>
	<?php endforeach; ?>
	</form>
<?php endif; ?>
	<p class="small"><?php echo esc_html( sprintf( /* translators: %s: number of a payment. */ __( 'Reference: %s', 'liberonda-forms' ), $data['number'] ) ); ?></p>
	<p class="small"><a href="<?php echo esc_url( $data['home'] ); ?>"><?php echo esc_html( $data['site'] ); ?></a></p>
</main>
</body>
</html>
