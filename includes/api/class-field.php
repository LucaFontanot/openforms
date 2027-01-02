<?php
/**
 * Base class of the field types of other plugins.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Api;

use Liberonda\Forms\Field_Base;

defined( 'ABSPATH' ) || exit;

/**
 * Extend this class and register the type with Api\Fields::register().
 *
 * Public, semantically versioned: what is public or protected here is all that is promised.
 * docs/API.md explains each method. One object serves every field of the type: keep no state.
 *
 * A method that throws is replaced by the standard behaviour of a one line text field, so that
 * a fault never costs a visitor the message. The fault is written in the debug log.
 */
abstract class Field {

	/** @var Field_Base|null */
	private $base = null;

	/** Name used in documents: lowercase letters, numbers, - and _, up to 40. */
	abstract public function type(): string;

	/** Translated name. */
	abstract public function name(): string;

	/** Group in the panel: text, number, choice, date, place, consent, structure or data. */
	public function group(): string {
		return 'text';
	}

	/** Name of the icon. */
	public function icon(): string {
		return $this->type();
	}

	/** Whether it collects an answer. */
	public function is_input(): bool {
		return true;
	}

	/** Whether it has several controls, so needs a fieldset and a legend. */
	public function is_group(): bool {
		return false;
	}

	/** Whether the owner gives it a list of choices. */
	public function has_options(): bool {
		return false;
	}

	/** Parts of a composed value: part => translated name. */
	public function parts(): array {
		return array();
	}

	/** Settings shown in the editor: key, type, label, help, choices, default, advanced, translate. */
	public function settings(): array {
		return array();
	}

	/** Settings with their defaults. A setting not listed here is dropped from documents. */
	public function defaults(): array {
		return $this->base()->standard_defaults();
	}

	/** Cleans the settings of the type when a form is saved. */
	public function sanitize_config( array $field ): array {
		return $this->base()->standard_sanitize_config( $field );
	}

	/** What can be translated: path => text. */
	public function texts( array $field ): array {
		return $this->base()->standard_texts( $field );
	}

	/** What was sent into what is stored. */
	public function parse( $raw, array $field ) {
		return $this->base()->standard_parse( $raw, $field );
	}

	/** Whether nothing was answered. */
	public function is_empty( $value ): bool {
		return $this->base()->standard_is_empty( $value );
	}

	/** Errors of a value: code => message. */
	public function validate( $value, array $field, array $ctx ): array {
		return $this->base()->standard_validate( $value, $field, $ctx );
	}

	/** The HTML of the control, escaped. */
	public function control( array $field, $value, array $ctx ): string {
		return $this->base()->standard_control( $field, $value, $ctx );
	}

	/** The value as plain text for people. */
	public function format( $value, array $field, string $lang ): string {
		return $this->base()->standard_format( $value, $field, $lang );
	}

	/** Scripts it needs: registered handles or addresses. */
	public function scripts( array $field ): array {
		return array();
	}

	/** Attributes of a control, with a leading space. */
	protected function attrs( array $field, array $ctx, array $extra = array(), string $part = '' ): string {
		return $this->base()->standard_attrs( $field, $ctx, $extra, $part );
	}

	/** The text the owner wrote for an error, or the default. */
	protected function error( array $field, string $code, string $default ): string {
		return $this->base()->standard_error( $field, $code, $default );
	}

	private function base(): Field_Base {
		if ( null === $this->base ) {
			$this->base = new Field_Base( $this );
		}
		return $this->base;
	}
}
