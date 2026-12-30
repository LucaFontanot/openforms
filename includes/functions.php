<?php
/**
 * Public template functions.
 *
 * @package OpenForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prints a whole form.
 *
 * @param int   $id   Form id.
 * @param array $args See OpenForms\Renderer::form().
 */
function openforms_form( $id, $args = array() ) {
	if ( class_exists( 'OpenForms\\Renderer' ) ) {
		echo OpenForms\Renderer::form( (int) $id, (array) $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
	}
}

/**
 * Prints one part of a form.
 *
 * @param int    $id   Form id.
 * @param string $part Part name: form, field, step, section, condition, summary, progress, messages or submit.
 * @param array  $args See OpenForms\Renderer::part().
 */
function openforms_part( $id, $part, $args = array() ) {
	if ( class_exists( 'OpenForms\\Renderer' ) ) {
		echo OpenForms\Renderer::part( (int) $id, (string) $part, (array) $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
	}
}
