<?php
/**
 * Messages. $data: id (of the form), box (start of the id of this box), title, errors (list of href and text), notice, confirmation, note (escaped).
 *
 * @package OpenForms
 * @version 1.0
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
?>
<div class="opf-messages" id="<?php echo $data['box']; ?>-opf-messages" tabindex="-1" data-opf-messages data-opf-form="<?php echo $data['id']; ?>">
<?php if ( '' !== $data['confirmation'] ) : ?>
<div class="opf-confirmation" role="status" tabindex="-1" autofocus><?php echo $data['confirmation']; ?></div>
<?php endif; ?>
<?php if ( '' !== $data['title'] ) : ?>
<div class="opf-summary-errors" role="alert" tabindex="-1" autofocus>
<h2 class="opf-errors-title"><?php echo $data['title']; ?></h2>
<?php if ( $data['errors'] ) : ?>
<ul>
<?php foreach ( $data['errors'] as $opf_item ) : ?>
<li><a href="#<?php echo $opf_item['href']; ?>"><?php echo $opf_item['text']; ?></a></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</div>
<?php endif; ?>
<?php echo $data['note']; ?>
</div>
