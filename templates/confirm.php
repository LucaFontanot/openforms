<?php
/**
 * The page behind the link that confirms an e-mail address.
 *
 * $data: state (ask, done or gone), title, address, button, message (HTML), look, lang, rtl.
 *
 * @package Liberonda\Forms
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;

$look = $data['look'];
$show = static function ( $text ) {
	return str_replace( array( '[', ']' ), array( '&#091;', '&#093;' ), esc_html( $text ) );
};
?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $data['lang'] ); ?>" dir="<?php echo empty( $data['rtl'] ) ? 'ltr' : 'rtl'; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title><?php echo $show( $data['title'] . ' - ' . $look['site'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></title>
<?php
wp_register_style( 'liberonda_forms_confirm_page', false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- No file.
ob_start();
?>
	body { margin: 0; min-height: 100vh; display: grid; place-items: center; box-sizing: border-box; padding: 1.5rem; background: <?php echo esc_attr( $look['background'] ); ?>; color: <?php echo esc_attr( $look['text'] ); ?>; font: 1.0625rem/1.6 <?php echo wp_strip_all_tags( $look['family'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- one of our own lists of fonts. ?>; }
	main { width: 100%; max-width: 30rem; box-sizing: border-box; padding: 2.5rem; background: <?php echo esc_attr( $look['card'] ); ?>; border-radius: <?php echo (int) $look['radius']; ?>px; overflow-wrap: anywhere; }
	h1 { margin: 1.5rem 0 .75rem; font-size: 1.75rem; line-height: 1.2; }
	button { font: inherit; font-weight: 700; margin-top: 1rem; padding: .8rem 1.6rem; border: 0; border-radius: <?php echo esc_attr( $look['corner'] ); ?>; background: <?php echo esc_attr( $look['accent'] ); ?>; color: <?php echo esc_attr( $look['on'] ); ?>; cursor: pointer; }
	button:focus-visible, a:focus-visible { outline: 3px solid <?php echo esc_attr( $look['link'] ); ?>; outline-offset: 3px; }
	a { color: <?php echo esc_attr( $look['link'] ); ?>; }
	img { max-width: 100%; height: auto; }
	h3 { margin: 1.5rem 0 .5rem; font-size: 1.125rem; }
	.lbf-after-files { margin: 1.5rem 0; }
	.lbf-after-files ul { list-style: none; margin: 0; padding: 0; }
	.lbf-after-files li { display: flex; flex-wrap: wrap; align-items: center; gap: .9rem 1rem; margin: 0 0 .75rem; padding: 1rem 1.15rem; border-radius: <?php echo (int) min( 10, $look['radius'] ); ?>px; background: <?php echo esc_attr( $look['tint'] ); ?>; }
	.lbf-after-kind { flex: none; display: flex; align-items: end; justify-content: center; box-sizing: border-box; width: 3rem; height: 3.6rem; padding: 0 0 .6rem; background: <?php echo esc_attr( $look['card'] ); ?>; clip-path: polygon(0 0, 68% 0, 100% 27%, 100% 100%, 0 100%); font-size: .75rem; font-weight: 700; line-height: 1; }
	.lbf-after-file { flex: 1 1 0; min-width: 8rem; line-height: 1.35; }
	.lbf-after-file strong { display: block; font-size: 1.125rem; }
	.lbf-after-file small, .lbf-after-until { color: <?php echo esc_attr( $look['soft'] ); ?>; font-size: .9375rem; }
	.lbf-after-until { margin: 0; }
	.lbf-after-button { flex: 1 1 100%; box-sizing: border-box; padding: .8rem 1.4rem; border-radius: <?php echo esc_attr( $look['corner'] ); ?>; background: <?php echo esc_attr( $look['accent'] ); ?>; color: <?php echo esc_attr( $look['on'] ); ?>; font-weight: 700; text-align: center; text-decoration: none; }
	.lbf-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
<?php
wp_add_inline_style( 'liberonda_forms_confirm_page', ob_get_clean() );
wp_print_styles( 'liberonda_forms_confirm_page' );
?>
</head>
<body>
<main>
	<?php if ( $look['image'] ) : ?>
		<img src="<?php echo esc_url( $look['image']['url'] ); ?>" width="<?php echo (int) $look['image']['width']; ?>" alt="<?php echo esc_attr( $look['site'] ); ?>">
	<?php else : ?>
		<strong><?php echo $show( $look['site'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></strong>
	<?php endif; ?>
	<h1><?php echo $show( $data['title'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></h1>
	<?php if ( 'ask' === $data['state'] ) : ?>
		<p><?php echo $show( $data['address'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
		<form method="post"><button type="submit"><?php echo $show( $data['button'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></button></form>
	<?php elseif ( 'done' === $data['state'] ) : ?>
		<div role="status"><?php echo wp_kses_post( $data['message'] ); ?></div>
		<p><a href="<?php echo esc_url( $look['home'] ); ?>"><?php echo $show( $look['site'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a></p>
	<?php else : ?>
		<p><a href="<?php echo esc_url( $look['home'] ); ?>"><?php echo $show( $look['site'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a></p>
	<?php endif; ?>
</main>
</body>
</html>
