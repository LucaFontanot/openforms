<?php
/**
 * An example page on which the panel shows a layer.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Display;

use Liberonda\Forms\Assets;

defined( 'ABSPATH' ) || exit;

/**
 * The colours and letters of the theme around grey lines instead of words: the form is what
 * counts. Preview::show() has checked who asks.
 */
class Sample {

	/**
	 * Prints the page.
	 *
	 * @param int   $id  Form.
	 * @param array $doc Clean document.
	 */
	public static function show( $id, array $doc ) {
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php ob_start(); ?>
.lbf-sample{max-width:64rem;margin:0 auto;padding:clamp(1rem,4vw,3rem);opacity:.45}
.lbf-sample i{display:block;height:.8em;margin:0 0 .9em;border-radius:.4em;background:currentColor;opacity:.22}
.lbf-sample nav{display:flex;gap:1.5rem;justify-content:flex-end;margin-bottom:3.5rem}
.lbf-sample nav i{width:4rem}.lbf-sample nav i:first-child{width:8rem;margin-inline-end:auto}
.lbf-sample .t{width:60%;height:2.2em}.lbf-sample .p{height:14rem;border-radius:.6rem;margin:2rem 0}
		<?php Assets::inline_style( 'liberonda_forms_sample', ob_get_clean() ); ?>
		<?php wp_head(); ?>
</head>
<body <?php body_class( 'lbf-preview' ); ?>>
<div class="lbf-sample" aria-hidden="true"><nav><i></i><i></i><i></i><i></i></nav><i class="t"></i><i></i><i></i><i style="width:80%"></i><i class="p"></i><i></i><i></i><i style="width:55%"></i><i class="p"></i><i></i><i></i><i style="width:70%"></i></div>
		<?php
		Layers::preview( $id, $doc );
		wp_footer();
		?>
</body>
</html>
		<?php
	}
}
