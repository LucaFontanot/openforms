<?php
/**
 * The screen before the first question, shown by the script.
 * $data: title (escaped), message (HTML), button (escaped), time (escaped).
 *
 * @package OpenForms
 * @version 1.0
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
?>
<div class="opf-one-welcome" data-opf-welcome hidden>
<h2 class="opf-one-title" tabindex="-1"><?php echo $data['title']; ?></h2>
<?php echo '' === $data['message'] ? '' : '<div class="opf-one-text">' . $data['message'] . '</div>'; ?>
<p class="opf-actions opf-one-go"><button type="button" class="opf-next wp-element-button wp-block-button__link" data-opf-start><?php echo $data['button']; ?></button>
<?php echo '' === $data['time'] ? '' : '<span class="opf-one-time">' . $data['time'] . '</span>'; ?></p>
</div>
