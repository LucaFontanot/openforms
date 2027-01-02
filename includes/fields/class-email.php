<?php
/**
 * E-mail address.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Email_Address;
use Liberonda\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * E-mail address, typed twice when asked.
 */
class Email extends Input {

	use Affixed;
	use Composed;

	/** Type key. */
	public function type(): string {
		return 'email';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'E-mail', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'text';
	}

	/** Icon name. */
	public function icon(): string {
		return 'email';
	}

	/** The second box can be renamed. */
	public function boxes(): array {
		return array( 'confirm' => __( 'Write the address again', 'liberonda-forms' ) );
	}

	/** Extra settings. */
	public function settings(): array {
		$settings            = $this->box_settings( false );
		$settings[0]['show_if'] = array( 'confirm' => true );
		$settings[0]['label']   = __( 'Name of the second box', 'liberonda-forms' );

		return array_merge(
			array(
				array( 'key' => 'confirm', 'type' => 'toggle', 'label' => __( 'Ask to type it twice', 'liberonda-forms' ), 'default' => false, 'group' => 'content' ),
				array( 'key' => 'suggest_domain', 'type' => 'toggle', 'label' => __( 'Point out mistyped addresses', 'liberonda-forms' ), 'help' => __( 'For example “Did you mean anna@gmail.com?” when gmial.com is written.', 'liberonda-forms' ), 'default' => true, 'group' => 'content' ),
				self::unique_setting(),
				array( 'key' => 'block_free', 'type' => 'toggle', 'label' => __( 'Refuse free addresses such as Gmail', 'liberonda-forms' ), 'help' => __( 'To hear from companies only.', 'liberonda-forms' ), 'default' => false, 'group' => 'limits' ),
				array( 'key' => 'allowed_domains', 'type' => 'textarea', 'label' => __( 'Accept only these domains', 'liberonda-forms' ), 'help' => __( 'One in each line, such as example.com. Leave empty to accept all.', 'liberonda-forms' ), 'default' => '', 'group' => 'limits' ),
				array( 'key' => 'blocked_domains', 'type' => 'textarea', 'label' => __( 'Refuse these domains', 'liberonda-forms' ), 'help' => __( 'One in each line.', 'liberonda-forms' ), 'default' => '', 'group' => 'limits' ),
			),
			$settings,
			self::affix_settings()
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field = parent::sanitize_config( $field );
		foreach ( array( 'allowed_domains', 'blocked_domains' ) as $list ) {
			$field[ $list ] = implode( "\n", self::domains( $field, $list ) );
		}

		return $field;
	}

	/**
	 * Domains of a list, in the form addresses are stored in.
	 *
	 * @param array  $field Field.
	 * @param string $list  Setting.
	 * @return string[]
	 */
	private static function domains( array $field, $list ): array {
		$out = array();
		foreach ( preg_split( '/[\s,;]+/', isset( $field[ $list ] ) ? (string) $field[ $list ] : '' ) as $one ) {
			$one    = ltrim( Schema::line( $one ), '@*.' );
			$stored = '' === $one ? '' : Email_Address::stored( 'a@' . $one );
			if ( is_email( $stored ) ) {
				$out[] = strtolower( substr( $stored, 2 ) );
			}
		}

		return array_slice( array_values( array_unique( $out ) ), 0, 1000 );
	}

	/** Whether a domain is one of a list, or stands under one. */
	private static function listed( $domain, array $list ): bool {
		foreach ( $list as $one ) {
			if ( $domain === $one || substr( $domain, -strlen( $one ) - 1 ) === '.' . $one ) {
				return true;
			}
		}

		return false;
	}

	/** Errors the owner may rewrite. */
	public function error_codes(): array {
		return parent::error_codes() + array( 'domain' => __( 'Message when the domain is not accepted', 'liberonda-forms' ) ) + self::unique_error();
	}

	/**
	 * The address in its stored form.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return Email_Address::stored( self::clean( self::main( $raw ) ) );
	}

	/**
	 * A plausible address, equal to its copy.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		if ( ! is_email( $value ) && Email_Address::compatibility( $value ) ) {
			return array( 'invalid' => $this->error( $field, 'invalid', __( 'Write the address with ordinary letters: full-width letters cannot be used.', 'liberonda-forms' ) ) );
		}
		if ( strlen( $value ) > 254 || ! is_email( $value ) ) {
			return array( 'invalid' => $this->error( $field, 'invalid', __( 'Write an e-mail address, for example name@example.com.', 'liberonda-forms' ) ) );
		}

		if ( ! empty( $field['confirm'] ) && 0 !== strcasecmp( Email_Address::stored( self::clean( isset( $ctx['confirm'] ) ? $ctx['confirm'] : '' ) ), $value ) ) {
			return array( 'confirm' => $this->error( $field, 'confirm', __( 'Write the same address in both boxes.', 'liberonda-forms' ) ) );
		}

		$domain  = strtolower( (string) substr( strrchr( $value, '@' ), 1 ) );
		$allowed = self::domains( $field, 'allowed_domains' );
		if ( ( $allowed && ! self::listed( $domain, $allowed ) ) || self::listed( $domain, self::domains( $field, 'blocked_domains' ) ) ) {
			return array( 'domain' => $this->error( $field, 'domain', __( 'Addresses of this domain are not accepted. Use another one.', 'liberonda-forms' ) ) );
		}
		if ( ! empty( $field['block_free'] ) && ! $allowed && self::listed( $domain, self::free_domains() ) ) {
			return array( 'domain' => $this->error( $field, 'domain', __( 'Write your work address, not a personal one.', 'liberonda-forms' ) ) );
		}

		return array();
	}

	/** Domains where anybody can open an address. */
	private static function free_domains(): array {
		static $list = null;
		if ( null === $list ) {
			$list = require __DIR__ . '/../data/free-mail.php';
		}

		/**
		 * Domains refused by "Refuse free addresses".
		 *
		 * @param string[] $list Domains.
		 */
		return (array) \Liberonda\Forms\Submission::filtered( 'liberonda_forms_free_mail_domains', $list );
	}

	/**
	 * The question about a mistyped domain.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		return empty( $field['suggest_domain'] ) ? array() : array(
			'data'  => array( 'suggest' => true ),
			'words' => array(
				/* translators: %s: an e-mail address. */
				'didYouMean' => __( 'Did you mean %s?', 'liberonda-forms' ),
			),
		);
	}

	/** Script. */
	public function scripts( array $field ): array {
		return empty( $field['suggest_domain'] ) ? array() : array( 'suggest' );
	}

	/**
	 * One input, or two.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$value = Email_Address::readable( $value );
		$box   = function ( array $field, array $ctx ) use ( $value ) {
			return self::affixed(
				$field,
				$ctx,
				function ( array $ctx ) use ( $field, $value ) {
					return $this->input( 'email', $field, $value, $ctx, array( 'autocomplete' => 'email', 'inputmode' => 'email', 'maxlength' => 254, 'spellcheck' => 'false' ) );
				}
			);
		};
		if ( empty( $field['confirm'] ) ) {
			return $box( $field, $ctx );
		}

		return $box( $field, array_merge( $ctx, array( 'name' => $ctx['name'] . '[value]' ) ) )
			. self::again( $field, $ctx, __( 'Write the address again', 'liberonda-forms' ), $box );
	}

	/**
	 * The address as people write it.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return Email_Address::readable( $value );
	}
}
