<?php
/**
 * One field. $data: class, attributes, group (bool), id, label, mark, control, help, error (escaped), label_in_control (bool).
 *
 * @package OpenForms
 * @version 1.0
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.

$opf_help  = '' === $data['help'] ? '' : '<span class="opf-help" id="' . $data['id'] . '-help">' . $data['help'] . '</span>';
$opf_error = '' === $data['error'] ? '' : '<span class="opf-error" id="' . $data['id'] . '-error">' . $data['error'] . '</span>';
?>
<div class="<?php echo $data['class']; ?>"<?php echo $data['attributes']; ?>>
<?php if ( $data['group'] ) : ?>
<fieldset>
<legend class="opf-label"><?php echo $data['label'] . $data['mark'] . ( isset( $data['said'] ) ? $data['said'] : '' ); ?></legend>
<?php echo $data['control'] . $opf_help . $opf_error; ?>
</fieldset>
<?php else : ?>
<?php if ( ! $data['label_in_control'] ) : ?>
<label class="opf-label" for="<?php echo $data['id']; ?>"><?php echo $data['label'] . $data['mark']; ?></label>
<?php endif; ?>
<?php echo $data['control'] . $opf_help . $opf_error; ?>
<?php endif; ?>
</div>
