<?php
/**
 * The screen before the first question, shown by the script.
 * $data: title (escaped), message (HTML), button (escaped), time (escaped).
 *
 * @package Liberonda\Forms
 * @version 1.0
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
?>
<div class="lbf-one-welcome" data-lbf-welcome hidden>
<h2 class="lbf-one-title" tabindex="-1"><?php echo $data['title']; ?></h2>
<?php echo '' === $data['message'] ? '' : '<div class="lbf-one-text">' . $data['message'] . '</div>'; ?>
<p class="lbf-actions lbf-one-go"><button type="button" class="lbf-next wp-element-button wp-block-button__link" data-lbf-start><?php echo $data['button']; ?></button>
<?php echo '' === $data['time'] ? '' : '<span class="lbf-one-time">' . $data['time'] . '</span>'; ?></p>
</div>
