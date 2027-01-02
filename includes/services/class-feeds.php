<?php
/**
 * What a form sends to a service.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Logic;

defined( 'ABSPATH' ) || exit;

/**
 * A form can send to the same service several times: two lists, two channels, each with its own
 * condition. One of these is a feed. It lives in the document as integrations.{id}.feeds.
 *
 * @internal
 */
class Feeds {

	const MOST = 20;

	/** Between the id of a service and the id of a feed, in the table of runs. */
	const MARK = ':';

	/**
	 * Clean the feeds of one service.
	 *
	 * @param mixed        $raw     From anywhere.
	 * @param Service|null $service Null when its class is not there: everything is kept.
	 */
	public static function clean( $raw, $service ) {
		$out   = array();
		$taken = array();
		foreach ( array_slice( is_array( $raw ) ? $raw : array(), 0, self::MOST ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$actions = $service ? array_keys( $service->actions() ) : array();
			$action  = Cleaner::line( Cleaner::at( $item, 'action' ) );
			$action  = $actions ? Cleaner::choice( $action, $actions ) : $action;
			$fields  = $service ? $service->action( $action )['fields'] : null;
			$out[]   = array(
				'id'        => Cleaner::id( Cleaner::at( $item, 'id' ), 's', $taken ),
				'name'      => Entries::cut( Cleaner::line( Cleaner::at( $item, 'name' ) ), 100 ),
				'enabled'   => rest_sanitize_boolean( Cleaner::at( $item, 'enabled', true ) ),
				'action'    => $action,
				'when'      => Cleaner::group( Cleaner::at( $item, 'when', null ) ),
				'consent'   => Cleaner::line( Cleaner::at( $item, 'consent' ) ),
				'sensitive' => rest_sanitize_boolean( Cleaner::at( $item, 'sensitive', false ) ),
				'order'     => min( 99, max( 0, (int) ( is_scalar( Cleaner::at( $item, 'order', 10 ) ) ? Cleaner::at( $item, 'order', 10 ) : 10 ) ) ),
				'values'    => self::values( (array) Cleaner::at( $item, 'values', array() ), $fields ),
				'custom'    => self::rows( Cleaner::at( $item, 'custom', array() ) ),
			);
		}
		return $out;
	}

	private static function values( array $raw, $fields ) {
		if ( null === $fields ) {
			return (array) Cleaner::deep( $raw );
		}
		$out = array();
		foreach ( $fields as $field ) {
			$name    = $field['name'];
			$default = isset( $field['default'] ) ? $field['default'] : null;
			$value   = array_key_exists( $name, $raw ) ? $raw[ $name ] : $default;
			switch ( $field['type'] ) {
				case 'flag':
					$out[ $name ] = rest_sanitize_boolean( is_scalar( $value ) ? $value : false );
					break;
				case 'many':
					$out[ $name ] = array_slice( Cleaner::lines( $value ), 0, 100 );
					break;
				case 'area':
					$out[ $name ] = Cleaner::text( $value );
					break;
				default:
					$out[ $name ] = Cleaner::line( $value );
					if ( isset( $field['choices'] ) && ! isset( $field['choices'][ $out[ $name ] ] ) ) {
						$out[ $name ] = (string) ( null !== $default ? $default : key( $field['choices'] ) );
					}
			}
		}
		return $out;
	}

	private static function rows( $raw ) {
		$out = array();
		foreach ( array_slice( is_array( $raw ) ? $raw : array(), 0, 100 ) as $row ) {
			$row   = (array) $row;
			$name  = Cleaner::line( Cleaner::at( $row, 'name' ) );
			$value = Cleaner::text( Cleaner::at( $row, 'value' ) );
			// A row somebody is still writing is kept.
			if ( '' !== $name || '' !== $value ) {
				$out[] = array(
					'name'  => $name,
					'value' => $value,
				);
			}
		}
		return $out;
	}

	/** The feed a run belongs to: "mailchimp:s1a2b3". */
	public static function find( array $doc, $run ) {
		list( $id, $feed ) = array_pad( explode( self::MARK, $run, 2 ), 2, '' );
		foreach ( isset( $doc['integrations'][ $id ]['feeds'] ) ? (array) $doc['integrations'][ $id ]['feeds'] : array() as $item ) {
			if ( $item['id'] === $feed ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * The feeds of a form that an entry goes to.
	 *
	 * @return array[] { run, order, why: empty, or the reason it is not sent }.
	 */
	public static function due( array $entry, array $doc ) {
		$out = array();
		foreach ( isset( $doc['integrations'] ) ? (array) $doc['integrations'] : array() as $id => $item ) {
			if ( empty( $item['enabled'] ) || empty( $item['feeds'] ) ) {
				continue;
			}
			foreach ( (array) $item['feeds'] as $feed ) {
				if ( ! empty( $feed['enabled'] ) ) {
					$out[] = array(
						'run'   => $id . self::MARK . $feed['id'],
						'order' => $feed['order'],
						'why'   => self::refusal( $feed, $entry, $doc ),
					);
				}
			}
		}
		// usort() moves equals about before PHP 8.
		foreach ( $out as $i => $item ) {
			$out[ $i ]['at'] = $i;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $a['order'] === $b['order'] ? $a['at'] - $b['at'] : $a['order'] - $b['order'];
			}
		);
		return $out;
	}

	/** Why an entry does not go to a feed, or empty. */
	public static function refusal( array $feed, array $entry, array $doc ) {
		$values = Entries::values( $doc, (array) $entry['data'] );
		if ( '' !== $feed['consent'] ) {
			$given = isset( $values[ $feed['consent'] ] ) ? $values[ $feed['consent'] ] : '';
			// A field that no longer exists gives no consent.
			if ( in_array( $given, array( '', false, 0, '0', 'no', null, array() ), true ) ) {
				return __( 'Not sent: the consent box was not ticked.', 'liberonda-forms' );
			}
		}
		if ( ! empty( $feed['when'] ) && ! Logic::test( $feed['when'], $values, $doc['fields'] ) ) {
			return __( 'Not sent: the condition was not met.', 'liberonda-forms' );
		}
		return '';
	}

	/** Values the owner still has to fill in: names. */
	public static function missing( Service $service, array $feed ) {
		$out = array();
		foreach ( $service->action( $feed['action'] )['fields'] as $field ) {
			$value = isset( $feed['values'][ $field['name'] ] ) ? $feed['values'][ $field['name'] ] : '';
			if ( ! empty( $field['required'] ) && ( '' === $value || array() === $value ) ) {
				$out[] = $field['label'];
			}
		}
		return $out;
	}

	/** What the panel says about the feeds of a form: Form_Check::issues(). */
	public static function issues( array $doc, callable $add ) {
		$keys = array_column( $doc['fields'], 'key' );
		foreach ( $doc['integrations'] as $id => $item ) {
			$service = Library::get( $id );
			if ( ! $service || empty( $item['enabled'] ) ) {
				continue;
			}
			foreach ( isset( $item['feeds'] ) ? $item['feeds'] : array() as $feed ) {
				if ( ! $feed['enabled'] ) {
					continue;
				}
				$name    = $service->name() . ( '' !== $feed['name'] ? ': ' . $feed['name'] : '' );
				$missing = self::missing( $service, $feed );
				if ( $missing ) {
					/* translators: 1: name of an integration, 2: names of values. */
					$add( 'warning', 'feed_incomplete', sprintf( __( 'The integration "%1$s" sends nothing until you fill in: %2$s.', 'liberonda-forms' ), $name, implode( ', ', $missing ) ) );
				}
				if ( ! $service->configured() ) {
					/* translators: %s: name of an integration. */
					$add( 'warning', 'feed_off', sprintf( __( 'The integration "%s" sends nothing: the service is not connected to this site.', 'liberonda-forms' ), $name ) );
				}
				if ( '' !== $feed['consent'] && ! in_array( $feed['consent'], $keys, true ) ) {
					/* translators: %s: name of an integration. */
					$add( 'warning', 'feed_consent', sprintf( __( 'The integration "%s" waits for the consent of a field that no longer exists, and sends nothing.', 'liberonda-forms' ), $name ) );
				}
			}
		}
	}

	/** Send an entry to one feed. */
	public static function deliver( Service $service, array $entry, array $doc, array $feed, $test = false ) {
		$missing = self::missing( $service, $feed );
		if ( $missing ) {
			/* translators: %s: names of values. */
			return new \WP_Error( 'liberonda_forms_feed_incomplete', sprintf( __( 'Not complete in the form: %s.', 'liberonda-forms' ), implode( ', ', $missing ) ), array( 'retry' => false ) );
		}
		$delivery = new Delivery( $service, $entry, $doc, $feed, $test );
		foreach ( $service->action( $feed['action'] )['fields'] as $field ) {
			if ( ! empty( $field['required'] ) && in_array( $field['type'], array( 'text', 'area', 'tags' ), true ) && '' === $delivery->get( $field['name'] ) ) {
				/* translators: %s: name of a value. */
				return new \WP_Error( 'liberonda_forms_feed_empty', sprintf( __( 'Nothing to send as "%s": the answer is empty or marked as sensitive.', 'liberonda-forms' ), $field['label'] ), array( 'retry' => false ) );
			}
		}
		$answer = $service->send( $delivery );
		self::learn( $service, $answer );
		return $answer;
	}

	/** Whether the keys work is seen at every use. */
	public static function learn( Connection $service, $answer ) {
		if ( ! is_wp_error( $answer ) ) {
			$service->remember( array( 'error' => null ) );
		} elseif ( 'liberonda_forms_service_auth' === $answer->get_error_code() ) {
			$service->remember( array( 'error' => Library::clean_error( $service, $answer->get_error_message() ) ) );
		}
	}
}
