<?php
/**
 * A form that opens over or beside the page. The script shows and hides everything but the
 * noscript, which is the whole form for browsers without it.
 * $data: id, class, style, name, title, message, picture, side, text, strip, button, icon, form (all escaped).
 *
 * @package Liberonda\Forms
 * @version 1.0
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller.
$liberonda_forms_cross = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';
?>
<?php if ( $data['button'] ) : ?>
<button type="button" class="lbf-layer-button lbf-layer-<?php echo $data['button']; ?>"<?php echo $data['style']; ?> data-lbf-layer-button="<?php echo $data['id']; ?>" hidden><?php echo $data['icon']; ?><span><?php echo $data['text']; ?></span></button>
<?php endif; ?>
<div class="lbf-layer <?php echo $data['class']; ?>"<?php echo $data['style']; ?> data-lbf-layer="<?php echo $data['id']; ?>" hidden>
<div class="lbf-layer-box" aria-label="<?php echo $data['name']; ?>" tabindex="-1">
<button type="button" class="lbf-layer-close" data-lbf-layer-close aria-label="<?php esc_attr_e( 'Close', 'liberonda-forms' ); ?>"><?php echo $liberonda_forms_cross; ?></button>
<?php if ( '' !== $data['picture'] ) : ?>
<template class="lbf-layer-picture" data-lbf-side="<?php echo $data['side']; ?>"><?php echo $data['picture']; ?></template>
<?php endif; ?>
<div class="lbf-layer-in">
<?php if ( '' !== $data['title'] || '' !== $data['message'] ) : ?>
<div class="lbf-layer-head">
<?php echo '' === $data['title'] ? '' : '<h2>' . $data['title'] . '</h2>'; ?>
<?php echo $data['message']; ?>
</div>
<?php endif; ?>
<div class="lbf-layer-form"></div>
</div>
</div>
<div class="lbf-layer-strip" role="region" aria-label="<?php echo $data['name']; ?>" hidden><p><?php echo $data['strip']; ?></p><button type="button" data-lbf-layer-more><?php echo $data['text']; ?></button><button type="button" class="lbf-layer-close" data-lbf-layer-close aria-label="<?php esc_attr_e( 'Close', 'liberonda-forms' ); ?>"><?php echo $liberonda_forms_cross; ?></button></div>
</div>
<noscript class="lbf-layer-plain"><div id="liberonda-forms-<?php echo $data['id']; ?>" style="max-width:40rem;margin:2rem auto;padding:0 1rem"><?php echo $data['form']; ?></div></noscript>
