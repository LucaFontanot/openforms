<?php
/**
 * A group of fields, or a page. $data: class, attributes, id, title, help, content (escaped), page (bool),
 * level (heading level: 2, or 3 for a section inside a page).
 *
 * @package Liberonda\Forms
 * @version 1.0
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
$liberonda_forms_class = $data['page'] ? 'lbf-page-title' : 'lbf-section-title';
$liberonda_forms_tag   = 'h' . $data['level'];
?>
<div class="<?php echo $data['class']; ?>"<?php echo $data['attributes']; ?><?php echo '' === $data['title'] && ! $data['page'] ? '' : ' role="group" aria-labelledby="' . $data['id'] . '-title"'; ?>>
<?php if ( '' !== $data['title'] ) : ?>
<<?php echo $liberonda_forms_tag; ?> class="<?php echo $liberonda_forms_class; ?>" id="<?php echo $data['id']; ?>-title"<?php echo $data['page'] ? ' tabindex="-1"' : ''; ?>><?php echo $data['title']; ?></<?php echo $liberonda_forms_tag; ?>>
<?php elseif ( $data['page'] ) : ?>
<<?php echo $liberonda_forms_tag; ?> class="lbf-page-title lbf-sr" id="<?php echo $data['id']; ?>-title" tabindex="-1"><?php echo isset( $data['unseen'] ) ? $data['unseen'] : ''; ?></<?php echo $liberonda_forms_tag; ?>>
<?php endif; ?>
<?php if ( '' !== $data['help'] ) : ?>
<div class="lbf-help"><?php echo $data['help']; ?></div>
<?php endif; ?>
<div class="lbf-fields"><?php echo $data['content']; ?></div>
</div>
