<?php
/**
 * A whole form. $data: class, style, lang, dir, id, attributes, hidden, messages, progress, body, actions, json (all escaped).
 *
 * @package Liberonda\Forms
 * @version 1.0
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
?>
<div class="<?php echo $data['class']; ?>"<?php echo $data['wrapper']; ?>>
<form id="<?php echo $data['id']; ?>"<?php echo $data['attributes']; ?>>
<?php echo $data['hidden'] . $data['messages'] . $data['progress']; ?>
<div class="lbf-fields lbf-body"><?php echo $data['body']; ?></div>
<?php echo $data['actions']; ?>
</form>
<?php echo $data['json']; ?>
</div>
