<?php
/**
 * Buttons. $data: id, attributes, copy (escaped checkbox), back, next, submit (escaped texts), pages (bool),
 * icon (safe SVG or empty) and icon_first (bool) of the send button.
 *
 * @package OpenForms
 * @version 1.1
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
$opf_button = 'wp-element-button wp-block-button__link';
$opf_submit = $data['submit'];
if ( ! empty( $data['icon'] ) ) {
	$opf_submit = '<span class="opf-button-text">' . $opf_submit . '</span>';
	$opf_submit = $data['icon_first'] ? $data['icon'] . $opf_submit : $opf_submit . $data['icon'];
}
?>
<div class="opf-actions"<?php echo $data['attributes']; ?>>
<?php echo $data['copy']; ?>
<?php if ( $data['pages'] ) : ?>
<button type="button" class="opf-back <?php echo $opf_button; ?>" data-opf-back hidden><?php echo $data['back']; ?></button>
<button type="button" class="opf-next <?php echo $opf_button; ?>" data-opf-next hidden><?php echo $data['next']; ?></button>
<?php endif; ?>
<button type="submit" class="opf-submit <?php echo $opf_button; ?>" form="<?php echo $data['id']; ?>"><?php echo $opf_submit; ?></button>
</div>
