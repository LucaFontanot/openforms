<?php
/**
 * One field. $data: class, attributes, group (bool), id, label, mark, control, help, error (escaped), label_in_control (bool),
 * icon (beside the label, safe SVG or empty), tooltip (escaped, or empty), help_above (bool), inside (bool: the label is in the box).
 *
 * @package OpenForms
 * @version 1.1
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.

$opf_help  = '' === $data['help'] ? '' : '<span class="opf-help" id="' . $data['id'] . '-help">' . $data['help'] . '</span>';
$opf_error = '' === $data['error'] ? '' : '<span class="opf-error" id="' . $data['id'] . '-error">' . $data['error'] . '</span>';
$opf_above = empty( $data['help_above'] ) ? '' : $opf_help;
$opf_below = '' === $opf_above ? $opf_help : '';
$opf_icon  = isset( $data['icon'] ) ? $data['icon'] : '';
$opf_tip   = isset( $data['tooltip'] ) ? $data['tooltip'] : '';
?>
<div class="<?php echo $data['class']; ?>"<?php echo $data['attributes']; ?>>
<?php if ( $data['group'] ) : ?>
<fieldset>
<legend class="opf-label"><?php echo $opf_icon . $data['label'] . $data['mark'] . ( isset( $data['said'] ) ? $data['said'] : '' ); ?></legend>
<?php echo $opf_tip . $opf_above . $data['control'] . $opf_below . $opf_error; ?>
</fieldset>
<?php elseif ( $data['label_in_control'] ) : ?>
<?php echo $opf_above . $data['control'] . $opf_tip . $opf_below . $opf_error; ?>
<?php elseif ( '' !== $opf_above && ! empty( $data['inside'] ) ) : ?>
<?php echo $opf_above; ?>
<span class="opf-inbox"><label class="opf-label" for="<?php echo $data['id']; ?>"><?php echo $opf_icon . $data['label'] . $data['mark']; ?></label>
<?php echo $opf_tip . $data['control']; ?></span>
<?php echo $opf_error; ?>
<?php else : ?>
<label class="opf-label" for="<?php echo $data['id']; ?>"><?php echo $opf_icon . $data['label'] . $data['mark']; ?></label>
<?php echo $opf_tip . $opf_above . $data['control'] . $opf_below . $opf_error; ?>
<?php endif; ?>
</div>
