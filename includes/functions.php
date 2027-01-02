<?php
/**
 * Public template functions.
 *
 * @package Liberonda\Forms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prints a whole form.
 *
 * @param int   $id   Form id.
 * @param array $args See Liberonda\Forms\Renderer::form().
 */
function liberonda_forms_form( $id, $args = array() ) {
	if ( class_exists( 'Liberonda\\Forms\\Renderer' ) ) {
		echo Liberonda\Forms\Renderer::form( (int) $id, (array) $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
	}
}

/**
 * Prints one part of a form.
 *
 * @param int    $id   Form id.
 * @param string $part Part name: form, field, step, section, condition, summary, progress, messages or submit.
 * @param array  $args See Liberonda\Forms\Renderer::part().
 */
function liberonda_forms_part( $id, $part, $args = array() ) {
	if ( class_exists( 'Liberonda\\Forms\\Renderer' ) ) {
		echo Liberonda\Forms\Renderer::part( (int) $id, (string) $part, (array) $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
	}
}
