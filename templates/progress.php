<?php
/**
 * Progress through the pages, shown by the script. $data: id, type (bar|percent|steps|dots|tabs), titles (escaped), label (escaped).
 *
 * @package Liberonda\Forms
 * @version 1.0
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
?>
<div class="lbf-progress" data-lbf-progress="<?php echo $data['type']; ?>" data-lbf-form="<?php echo $data['id']; ?>" hidden>
<?php if ( in_array( $data['type'], array( 'steps', 'dots', 'tabs' ), true ) ) : ?>
<ol class="lbf-steps<?php echo 'steps' === $data['type'] ? '' : ' lbf-steps-' . $data['type']; ?>" aria-label="<?php echo $data['label']; ?>">
<?php foreach ( $data['titles'] as $liberonda_forms_title ) : ?>
<li><?php echo $liberonda_forms_title; ?></li>
<?php endforeach; ?>
</ol>
<?php else : ?>
<p class="lbf-progress-text" data-lbf-progress-text></p>
<div class="lbf-progress-track" role="progressbar" aria-label="<?php echo $data['label']; ?>" aria-valuemin="1" aria-valuemax="<?php echo count( $data['titles'] ); ?>" aria-valuenow="1"><span class="lbf-progress-fill"></span></div>
<?php endif; ?>
</div>
