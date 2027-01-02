<?php
/**
 * The answers so far, filled by the script. $data: id, label (escaped).
 *
 * @package Liberonda\Forms
 * @version 1.0
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
?>
<div class="lbf-live" role="region" aria-label="<?php echo $data['label']; ?>" data-lbf-summary data-lbf-form="<?php echo $data['id']; ?>" hidden>
<dl class="lbf-answers"></dl>
</div>
