<?php
/**
 * One field. $data: class, attributes, group (bool), id, label, mark, control, help, error (escaped), label_in_control (bool),
 * icon (beside the label, safe SVG or empty), tooltip (escaped, or empty), help_above (bool), inside (bool: the label is in the box).
 *
 * @package Liberonda\Forms
 * @version 1.0
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.

$liberonda_forms_help  = '' === $data['help'] ? '' : '<span class="lbf-help" id="' . $data['id'] . '-help">' . $data['help'] . '</span>';
$liberonda_forms_error = '' === $data['error'] ? '' : '<span class="lbf-error" id="' . $data['id'] . '-error">' . $data['error'] . '</span>';
$liberonda_forms_above = empty( $data['help_above'] ) ? '' : $liberonda_forms_help;
$liberonda_forms_below = '' === $liberonda_forms_above ? $liberonda_forms_help : '';
$liberonda_forms_icon  = isset( $data['icon'] ) ? $data['icon'] : '';
$liberonda_forms_tip   = isset( $data['tooltip'] ) ? $data['tooltip'] : '';
?>
<div class="<?php echo $data['class']; ?>"<?php echo $data['attributes']; ?>>
<?php if ( $data['group'] ) : ?>
<fieldset>
<legend class="lbf-label"><?php echo $liberonda_forms_icon . $data['label'] . $data['mark'] . ( isset( $data['said'] ) ? $data['said'] : '' ); ?></legend>
<?php echo $liberonda_forms_tip . $liberonda_forms_above . $data['control'] . $liberonda_forms_below . $liberonda_forms_error; ?>
</fieldset>
<?php elseif ( $data['label_in_control'] ) : ?>
<?php echo $liberonda_forms_above . $data['control'] . $liberonda_forms_tip . $liberonda_forms_below . $liberonda_forms_error; ?>
<?php elseif ( '' !== $liberonda_forms_above && ! empty( $data['inside'] ) ) : ?>
<?php echo $liberonda_forms_above; ?>
<span class="lbf-inbox"><label class="lbf-label" for="<?php echo $data['id']; ?>"><?php echo $liberonda_forms_icon . $data['label'] . $data['mark']; ?></label>
<?php echo $liberonda_forms_tip . $data['control']; ?></span>
<?php echo $liberonda_forms_error; ?>
<?php else : ?>
<label class="lbf-label" for="<?php echo $data['id']; ?>"><?php echo $liberonda_forms_icon . $data['label'] . $data['mark']; ?></label>
<?php echo $liberonda_forms_tip . $liberonda_forms_above . $data['control'] . $liberonda_forms_below . $liberonda_forms_error; ?>
<?php endif; ?>
</div>
