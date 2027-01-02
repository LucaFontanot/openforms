<?php
/**
 * E-mail addresses and domains a form accepts or refuses.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Restrictions;

use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Email_Address;

defined( 'ABSPATH' ) || exit;

/**
 * The list is never printed in the page: it may hold the addresses of other people.
 *
 * @internal
 */
class Addresses {

	/**
	 * A list as it is stored: whole addresses, and domains without "@" or "*.".
	 *
	 * @param mixed $list List, or a text with one in each line.
	 * @return string[]
	 */
	public static function clean( $list ): array {
		$list = is_string( $list ) ? preg_split( '/[\s,;]+/', $list ) : $list;
		$out  = array();
		foreach ( Cleaner::lines( $list ) as $line ) {
			$line = (string) preg_replace( '/^(\*?@|\*\.)/', '', $line );
			if ( false === strpos( $line, '@' ) ) {
				$line = substr( Email_Address::stored( 'x@' . $line ), 2 );
				$good = (bool) preg_match( '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/Di', $line );
			} else {
				$line = Email_Address::stored( $line );
				$good = (bool) is_email( $line );
			}
			if ( $good ) {
				$out[ strtolower( $line ) ] = true;
			}
		}

		return array_slice( array_map( 'strval', array_keys( $out ) ), 0, 2000 );
	}

	/**
	 * Whether an address, its domain or the domain above it is in a list.
	 *
	 * @param string   $email Address.
	 * @param string[] $list  Clean list.
	 */
	public static function listed( $email, array $list ): bool {
		$email  = strtolower( Email_Address::stored( $email ) );
		$domain = (string) substr( (string) strrchr( $email, '@' ), 1 );
		foreach ( $list as $one ) {
			if ( $email === $one || $domain === $one || ( false === strpos( $one, '@' ) && substr( $domain, -strlen( $one ) - 1 ) === '.' . $one ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The e-mail fields of a form whose answer is refused.
	 *
	 * @param array $group Clean group.
	 * @param array $doc   Document.
	 * @param array $data  Answers.
	 * @return string[] Keys.
	 */
	public static function refused( array $group, array $doc, array $data ): array {
		$set = $group['emails'];
		if ( 'none' === $set['mode'] || ! $set['list'] ) {
			return array();
		}
		$out = array();
		foreach ( $doc['fields'] as $field ) {
			$value = isset( $data[ $field['key'] ] ) ? $data[ $field['key'] ] : '';
			if ( 'email' !== $field['type'] || ( '' !== $set['field'] && $set['field'] !== $field['key'] ) || ! is_string( $value ) || '' === $value ) {
				continue;
			}
			if ( self::listed( $value, $set['list'] ) !== ( 'only' === $set['mode'] ) ) {
				$out[] = $field['key'];
			}
		}

		return $out;
	}
}
