<?php
/**
 * Messages. $data: id (of the form), box (start of the id of this box), title, errors (list of href and text), notice, confirmation, note (escaped).
 *
 * @package Liberonda\Forms
 * @version 1.0
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
?>
<div class="lbf-messages" id="<?php echo $data['box']; ?>-lbf-messages" tabindex="-1" data-lbf-messages data-lbf-form="<?php echo $data['id']; ?>">
<?php if ( '' !== $data['confirmation'] ) : ?>
<div class="lbf-confirmation" role="status" tabindex="-1" autofocus><?php echo $data['confirmation']; ?></div>
<?php endif; ?>
<?php if ( '' !== $data['title'] ) : ?>
<div class="lbf-summary-errors" role="alert" tabindex="-1" autofocus>
<h2 class="lbf-errors-title"><?php echo $data['title']; ?></h2>
<?php if ( $data['errors'] ) : ?>
<ul>
<?php foreach ( $data['errors'] as $liberonda_forms_item ) : ?>
<li><a href="#<?php echo $liberonda_forms_item['href']; ?>"><?php echo $liberonda_forms_item['text']; ?></a></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</div>
<?php endif; ?>
<?php echo $data['note']; ?>
</div>
