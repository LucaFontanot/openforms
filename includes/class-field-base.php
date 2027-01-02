<?php
/**
 * The standard behaviour behind the field types of other plugins.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Api\Field as Plugin_Field;
use Liberonda\Forms\Fields\Field;

defined( 'ABSPATH' ) || exit;

/**
 * Api\Field promises only a few methods, so it does not extend the class of the built-in types:
 * it asks this object, which behaves as a built-in type that has the answers of the plugin.
 *
 * @internal
 */
final class Field_Base extends Field {

	/** @var Plugin_Field */
	private $type;

	public function __construct( Plugin_Field $type ) {
		$this->type = $type;
	}

	public function type(): string {
		return $this->type->type();
	}

	public function name(): string {
		return $this->type->name();
	}

	public function has_options(): bool {
		return $this->type->has_options();
	}

	public function parts(): array {
		return $this->type->parts();
	}

	public function settings(): array {
		return $this->type->settings();
	}

	public function defaults(): array {
		return $this->type->defaults();
	}

	public function is_empty( $value ): bool {
		return $this->type->is_empty( $value );
	}

	public function standard_defaults(): array {
		return parent::defaults();
	}

	public function standard_sanitize_config( array $field ): array {
		return parent::sanitize_config( $field );
	}

	public function standard_texts( array $field ): array {
		return parent::texts( $field );
	}

	public function standard_parse( $raw, array $field ) {
		return parent::parse( $raw, $field );
	}

	public function standard_is_empty( $value ): bool {
		return parent::is_empty( $value );
	}

	public function standard_validate( $value, array $field, array $ctx ): array {
		return parent::validate( $value, $field, $ctx );
	}

	public function standard_control( array $field, $value, array $ctx ): string {
		return parent::control( $field, $value, $ctx );
	}

	public function standard_format( $value, array $field, string $lang ): string {
		return parent::format( $value, $field, $lang );
	}

	public function standard_attrs( array $field, array $ctx, array $extra, string $part ): string {
		return parent::attrs( $field, $ctx, $extra, $part );
	}

	public function standard_error( array $field, string $code, string $message ): string {
		return parent::error( $field, $code, $message );
	}
}
