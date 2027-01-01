<?php
/**
 * A form that opens over or beside the page. The script shows and hides everything but the
 * noscript, which is the whole form for browsers without it.
 * $data: id, class, style, name, title, message, picture, side, text, strip, button, icon, form (all escaped).
 *
 * @package OpenForms
 * @version 1.0
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller.
$opf_cross = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';
?>
<?php if ( $data['button'] ) : ?>
<button type="button" class="opf-layer-button opf-layer-<?php echo $data['button']; ?>"<?php echo $data['style']; ?> data-opf-layer-button="<?php echo $data['id']; ?>" hidden><?php echo $data['icon']; ?><span><?php echo $data['text']; ?></span></button>
<?php endif; ?>
<div class="opf-layer <?php echo $data['class']; ?>"<?php echo $data['style']; ?> data-opf-layer="<?php echo $data['id']; ?>" hidden>
<div class="opf-layer-box" aria-label="<?php echo $data['name']; ?>" tabindex="-1">
<button type="button" class="opf-layer-close" data-opf-layer-close aria-label="<?php esc_attr_e( 'Close', 'openforms' ); ?>"><?php echo $opf_cross; ?></button>
<?php if ( '' !== $data['picture'] ) : ?>
<template class="opf-layer-picture" data-opf-side="<?php echo $data['side']; ?>"><?php echo $data['picture']; ?></template>
<?php endif; ?>
<div class="opf-layer-in">
<?php if ( '' !== $data['title'] || '' !== $data['message'] ) : ?>
<div class="opf-layer-head">
<?php echo '' === $data['title'] ? '' : '<h2>' . $data['title'] . '</h2>'; ?>
<?php echo $data['message']; ?>
</div>
<?php endif; ?>
<div class="opf-layer-form"></div>
</div>
</div>
<div class="opf-layer-strip" role="region" aria-label="<?php echo $data['name']; ?>" hidden><p><?php echo $data['strip']; ?></p><button type="button" data-opf-layer-more><?php echo $data['text']; ?></button><button type="button" class="opf-layer-close" data-opf-layer-close aria-label="<?php esc_attr_e( 'Close', 'openforms' ); ?>"><?php echo $opf_cross; ?></button></div>
</div>
<noscript class="opf-layer-plain"><div id="openforms-<?php echo $data['id']; ?>" style="max-width:40rem;margin:2rem auto;padding:0 1rem"><?php echo $data['form']; ?></div></noscript>
