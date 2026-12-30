<?php
/**
 * Buttons. $data: id, attributes, copy (escaped checkbox), back, next, submit (escaped texts), pages (bool).
 *
 * @package OpenForms
 * @version 1.0
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
$opf_button = 'wp-element-button wp-block-button__link';
?>
<div class="opf-actions"<?php echo $data['attributes']; ?>>
<?php echo $data['copy']; ?>
<?php if ( $data['pages'] ) : ?>
<button type="button" class="opf-back <?php echo $opf_button; ?>" data-opf-back hidden><?php echo $data['back']; ?></button>
<button type="button" class="opf-next <?php echo $opf_button; ?>" data-opf-next hidden><?php echo $data['next']; ?></button>
<?php endif; ?>
<button type="submit" class="opf-submit <?php echo $opf_button; ?>" form="<?php echo $data['id']; ?>"><?php echo $data['submit']; ?></button>
</div>
