<?php
/**
 * A page that is a form: nothing of the theme but its fonts and colours.
 * $liberonda_forms_html: the form of an address of its own, when it is not the content of a page.
 *
 * @package Liberonda\Forms
 */

defined( 'ABSPATH' ) || exit;

?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php
if ( isset( $liberonda_forms_html ) ) {
	ob_start();
	?>
body.lbf-window{margin:0;min-height:100vh;min-height:100svh}
.lbf-window>main{display:flow-root;max-width:none;margin:0;padding:0}
.lbf-window>main>:not(.lbf-one){max-width:42rem;margin-inline:auto;padding-inline:clamp(1rem,5vw,2rem)}
.lbf-window>main>.lbf-window-title{margin-block:clamp(1.5rem,8vh,5rem) 1.5rem}
.lbf-window>main>.lbf-whole:not(.lbf-one){margin-block-end:clamp(2rem,8vh,5rem)}
	<?php
	\Liberonda\Forms\Assets::inline_style( 'liberonda_forms_window', ob_get_clean() );
}
?>
<?php wp_head(); ?>
</head>
<body <?php body_class( 'lbf-window' ); ?>>
<?php wp_body_open(); ?>
<main>
<?php
if ( isset( $liberonda_forms_html ) ) {
	echo $liberonda_forms_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The renderer.
} else {
	while ( have_posts() ) {
		the_post();
		the_content();
	}
}
?>
</main>
<?php wp_footer(); ?>
</body>
</html>
