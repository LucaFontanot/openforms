<?php
/**
 * A page that is a form: nothing of the theme but its fonts and colours.
 * $opf_html: the form of an address of its own, when it is not the content of a page.
 *
 * @package OpenForms
 */

defined( 'ABSPATH' ) || exit;

?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if ( isset( $opf_html ) ) { ?>
<style>
body.opf-window{margin:0;min-height:100vh;min-height:100svh}
.opf-window>main{display:flow-root;max-width:none;margin:0;padding:0}
.opf-window>main>:not(.opf-one){max-width:42rem;margin-inline:auto;padding-inline:clamp(1rem,5vw,2rem)}
.opf-window>main>.opf-window-title{margin-block:clamp(1.5rem,8vh,5rem) 1.5rem}
.opf-window>main>.opf-whole:not(.opf-one){margin-block-end:clamp(2rem,8vh,5rem)}
</style>
<?php } ?>
<?php wp_head(); ?>
</head>
<body <?php body_class( 'opf-window' ); ?>>
<?php wp_body_open(); ?>
<main>
<?php
if ( isset( $opf_html ) ) {
	echo $opf_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The renderer.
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
