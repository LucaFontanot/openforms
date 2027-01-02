<?php
/**
 * Buttons. $data: id, attributes, copy (escaped checkbox), back, next, submit (escaped texts), pages (bool),
 * icon (safe SVG or empty) and icon_first (bool) of the send button.
 *
 * @package Liberonda\Forms
 * @version 1.1
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
$liberonda_forms_button = 'wp-element-button wp-block-button__link';
$liberonda_forms_submit = $data['submit'];
if ( ! empty( $data['icon'] ) ) {
	$liberonda_forms_submit = '<span class="lbf-button-text">' . $liberonda_forms_submit . '</span>';
	$liberonda_forms_submit = $data['icon_first'] ? $data['icon'] . $liberonda_forms_submit : $liberonda_forms_submit . $data['icon'];
}
?>
<div class="lbf-actions"<?php echo $data['attributes']; ?>>
<?php echo $data['copy']; ?>
<?php if ( $data['pages'] ) : ?>
<button type="button" class="lbf-back <?php echo $liberonda_forms_button; ?>" data-lbf-back hidden><?php echo $data['back']; ?></button>
<button type="button" class="lbf-next <?php echo $liberonda_forms_button; ?>" data-lbf-next hidden><?php echo $data['next']; ?></button>
<?php endif; ?>
<button type="submit" class="lbf-submit <?php echo $liberonda_forms_button; ?>" form="<?php echo $data['id']; ?>"><?php echo $liberonda_forms_submit; ?></button>
</div>
