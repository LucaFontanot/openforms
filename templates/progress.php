<?php
/**
 * Progress through the pages, shown by the script. $data: id, type (bar|percent|steps|dots|tabs), titles (escaped), label (escaped).
 *
 * @package OpenForms
 * @version 1.1
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
?>
<div class="opf-progress" data-opf-progress="<?php echo $data['type']; ?>" data-opf-form="<?php echo $data['id']; ?>" hidden>
<?php if ( in_array( $data['type'], array( 'steps', 'dots', 'tabs' ), true ) ) : ?>
<ol class="opf-steps<?php echo 'steps' === $data['type'] ? '' : ' opf-steps-' . $data['type']; ?>" aria-label="<?php echo $data['label']; ?>">
<?php foreach ( $data['titles'] as $opf_title ) : ?>
<li><?php echo $opf_title; ?></li>
<?php endforeach; ?>
</ol>
<?php else : ?>
<p class="opf-progress-text" data-opf-progress-text></p>
<div class="opf-progress-track" role="progressbar" aria-label="<?php echo $data['label']; ?>" aria-valuemin="1" aria-valuemax="<?php echo count( $data['titles'] ); ?>" aria-valuenow="1"><span class="opf-progress-fill"></span></div>
<?php endif; ?>
</div>
