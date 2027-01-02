<?php
/**
 * Which place a stored secret was entered for.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

defined( 'ABSPATH' ) || exit;

/**
 * A key is for the server it was entered for. Whoever may change an address, but never sees the
 * keys, could otherwise have them sent to a server of his own.
 *
 * @internal
 */
class Places {

	/** The host in what somebody typed as an address, or nothing. */
	public static function host( $text ) {
		return preg_match( '~^\s*(?:https?://)?([a-z0-9](?:[a-z0-9.-]*[a-z0-9])?)/?(?:/.*)?\s*$~iD', (string) $text, $found ) ? strtolower( $found[1] ) : '';
	}

	/** Whether every address with known endings has one of them. */
	private static function fitting( Connection $service, array $schema, array $partial, array $after ) {
		foreach ( $schema as $item ) {
			if ( empty( $item['hosts'] ) || ! array_key_exists( $item['key'], $partial ) || '' === trim( $after[ $item['key'] ] ) ) {
				continue;
			}
			/**
			 * How an address of a service may end.
			 *
			 * @param string[] $hosts   Ends without a leading full stop, or whole hosts.
			 * @param string   $service Id of the service.
			 */
			$hosts = (array) apply_filters( 'liberonda_forms_service_hosts', $item['hosts'], $service->id() );
			$host  = self::host( $after[ $item['key'] ] );
			foreach ( $hosts as $end ) {
				if ( '' !== $host && ( $host === $end || substr( $host, -strlen( ".$end" ) ) === ".$end" ) ) {
					continue 2;
				}
			}
			$text = sprintf(
				/* translators: 1: name of a setting, 2: name of a service, 3: ends of addresses, 4: name of a filter, 5: web address. */
				__( '%1$s: the addresses of %2$s that this plugin knows end in %3$s. If yours is another one and is right, it can be added with the filter %4$s: %5$s', 'liberonda-forms' ),
				$item['label'],
				$service->name(),
				implode( ', ', $item['hosts'] ),
				'liberonda_forms_service_hosts',
				Address::DOCS
			);
			return new \WP_Error( 'liberonda_forms_host', $text, array( 'status' => 422 ) );
		}
		return true;
	}

	/**
	 * Compare settings before they are saved.
	 *
	 * @param Connection $service Service.
	 * @param array      $schema  Its settings.
	 * @param array      $partial What was sent: a secret in it was typed again, or taken away.
	 * @param array      $before  Values as they are.
	 * @param array      $after   Values as they would be.
	 * @return bool|\WP_Error Whether requests go to a new place; an error when a secret would go along.
	 */
	public static function moved( Connection $service, array $schema, array $partial, array $before, array $after ) {
		$fits = self::fitting( $service, $schema, $partial, $after );
		if ( is_wp_error( $fits ) ) {
			return $fits;
		}
		$old = $before;
		foreach ( $schema as $item ) {
			// A choice only leads to servers of the service, written in its code.
			if ( in_array( $item['type'], array( 'select', 'toggle' ), true ) ) {
				$old[ $item['key'] ] = $after[ $item['key'] ];
			}
		}
		if ( ! array_diff( $service->places( $after ), $service->places( $old ) ) ) {
			return false;
		}
		$again = array();
		foreach ( $schema as $item ) {
			// "stays" is a secret that signs and is never sent itself.
			if ( 'secret' === $item['type'] && empty( $item['stays'] ) && '' !== (string) $before[ $item['key'] ] && ! array_key_exists( $item['key'], $partial ) ) {
				$again[] = $item['label'];
			}
		}
		/* translators: %s: names of settings. */
		return $again ? new \WP_Error( 'liberonda_forms_secret_again', sprintf( __( 'The address is new. What is secret is only sent to the place it was entered for, so enter it again or remove it: %s.', 'liberonda-forms' ), implode( ', ', $again ) ), array( 'status' => 422 ) ) : true;
	}
}
