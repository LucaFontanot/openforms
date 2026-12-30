<?php
/**
 * The answers so far, filled by the script. $data: id, label (escaped).
 *
 * @package OpenForms
 * @version 1.0
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
?>
<div class="opf-live" role="region" aria-label="<?php echo $data['label']; ?>" data-opf-summary data-opf-form="<?php echo $data['id']; ?>" hidden>
<dl class="opf-answers"></dl>
</div>
