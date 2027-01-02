<?php
/**
 * Keeps a fault of another plugin's field type away from the visitor.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Api\Field as Plugin_Field;
use Liberonda\Forms\Fields\Field;

defined( 'ABSPATH' ) || exit;

/**
 * Stands in the registry for a type of another plugin. Every call is passed on; when it throws
 * or gives something that cannot be stored, the standard behaviour of a text field answers.
 *
 * @internal
 */
final class Field_Guard extends Field {

	/** @var Plugin_Field */
	private $inner;

	/** @var string */
	private $type;

	public function __construct( Plugin_Field $inner ) {
		$this->inner = $inner;
		$this->type  = $inner->type();
	}

	private function ask( $method, array $args, callable $fallback ) {
		try {
			return call_user_func_array( array( $this->inner, $method ), $args );
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			return $fallback();
		}
	}

	public function type(): string {
		return $this->type;
	}

	public function name(): string {
		return $this->ask( 'name', array(), function () {
			return $this->type;
		} );
	}

	public function group(): string {
		return $this->ask( 'group', array(), function () {
			return parent::group();
		} );
	}

	public function icon(): string {
		return $this->ask( 'icon', array(), static function () {
			return 'text';
		} );
	}

	public function is_input(): bool {
		return $this->ask( 'is_input', array(), static function () {
			return true;
		} );
	}

	public function is_group(): bool {
		return $this->ask( 'is_group', array(), static function () {
			return false;
		} );
	}

	public function has_options(): bool {
		return $this->ask( 'has_options', array(), static function () {
			return false;
		} );
	}

	public function parts(): array {
		return $this->ask( 'parts', array(), static function () {
			return array();
		} );
	}

	public function settings(): array {
		return $this->ask( 'settings', array(), static function () {
			return array();
		} );
	}

	public function defaults(): array {
		return $this->ask( 'defaults', array(), static function () {
			return array();
		} );
	}

	public function sanitize_config( array $field ): array {
		return $this->ask( 'sanitize_config', array( $field ), static function () use ( $field ) {
			return (array) Schema::deep( $field );
		} );
	}

	public function texts( array $field ): array {
		return $this->ask( 'texts', array( $field ), static function () use ( $field ) {
			return Schema::common_texts( $field );
		} );
	}

	public function parse( $raw, array $field ) {
		$fallback = function () use ( $raw, $field ) {
			return parent::parse( $raw, $field );
		};
		$value    = $this->ask( 'parse', array( $raw, $field ), $fallback );
		// What cannot be written as JSON would lose the whole message when it is stored.
		return self::storable( $value ) && false !== wp_json_encode( $value ) ? $value : $fallback();
	}

	private static function storable( $value ) {
		if ( is_array( $value ) ) {
			return count( array_filter( $value, array( self::class, 'is_storable' ) ) ) === count( $value );
		}
		return null === $value || is_scalar( $value );
	}

	/** For array_filter(), which would drop a false or an empty text. */
	private static function is_storable( $value ) {
		return self::storable( $value );
	}

	public function is_empty( $value ): bool {
		return $this->ask( 'is_empty', array( $value ), function () use ( $value ) {
			return parent::is_empty( $value );
		} );
	}

	public function validate( $value, array $field, array $ctx ): array {
		return $this->ask( 'validate', array( $value, $field, $ctx ), function () use ( $value, $field, $ctx ) {
			return parent::validate( $value, $field, $ctx );
		} );
	}

	public function control( array $field, $value, array $ctx ): string {
		return $this->ask( 'control', array( $field, $value, $ctx ), function () use ( $field, $value, $ctx ) {
			return parent::control( $field, $value, $ctx );
		} );
	}

	public function format( $value, array $field, string $lang ): string {
		return $this->ask( 'format', array( $value, $field, $lang ), function () use ( $value, $field, $lang ) {
			return parent::format( $value, $field, $lang );
		} );
	}

	public function scripts( array $field ): array {
		return $this->ask( 'scripts', array( $field ), static function () {
			return array();
		} );
	}
}
