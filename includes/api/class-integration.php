<?php
/**
 * Base class of integrations: plugins that act on the entries of a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Public, semantically versioned. Extend it and register it with Api\Integrations::register().
 *
 * run() is called in the background for every accepted entry of a form where the owner switched
 * the integration on. A failure is tried again after 5 minutes, 30 minutes, 2 hours and
 * 12 hours. A run is never started twice at once and a finished one is never repeated, but a
 * process that dies after the other service accepted the data is tried again: send the entry
 * id to the service as an idempotency key when it takes one. Give your requests a timeout.
 *
 * A setting has key, type (text, textarea, number, toggle, select, and for the site also
 * secret), label and optionally help, choices (value => label), default.
 */
abstract class Integration {

	/** Name used in documents and tables: lowercase letters, numbers, - and _, up to 64. */
	abstract public function id(): string;

	/** Translated name. */
	abstract public function name(): string;

	/**
	 * Act on one entry.
	 *
	 * @param array $entry    As Api\Entries::get() gives it.
	 * @param array $form     Document of the version the entry was sent with, plus "id".
	 * @param array $settings Settings of the site, secrets included, and of this form.
	 * @return true|string|\WP_Error True or a sentence for the history of the entry when done.
	 *                               An error, or an exception, is tried again; error data
	 *                               array( 'retry' => false ) gives up at once.
	 */
	abstract public function run( array $entry, array $form, array $settings );

	/** One sentence about what it does. */
	public function description(): string {
		return '';
	}

	/** Settings of each form. They are stored in the form, so they never hold secrets. */
	public function settings(): array {
		return array();
	}

	/** Settings of the site, the place for API keys (type "secret"). */
	public function site_settings(): array {
		return array();
	}

	/** Whether the site settings are complete enough to run. */
	public function configured(): bool {
		return true;
	}

	/** One setting of the site, or its default. */
	final public function site_setting( string $key ) {
		$all = \Liberonda\Forms\Integrations::site_values( $this );
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}
}
