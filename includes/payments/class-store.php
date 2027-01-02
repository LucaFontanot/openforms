<?php
/**
 * The table of payments.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Install;
use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * One row for every amount asked for: what is owed, who takes it, and where it stands.
 *
 * @internal
 */
class Store {

	/** Where a payment can stand. */
	const STATES = array( 'waiting', 'processing', 'paid', 'partly', 'refunded', 'failed', 'expired', 'review' );

	/** Nothing arrived yet, and the person can still pay. */
	const OPEN = array( 'waiting', 'failed' );

	/** The money arrived, all or part of it still here. */
	const DONE = array( 'paid', 'partly' );

	/** Columns with numbers. */
	const NUMBERS = array( 'id', 'entry_id', 'form_id', 'parent_id', 'amount', 'refunded', 'held' );

	/** Columns that name something of the provider. */
	const NAMES = array( 'ref', 'charge', 'subscription' );

	/** Full name of the table. */
	public static function table() {
		return Install::table( 'payments' );
	}

	/** The definition, for Install::upgrade(). */
	public static function schema( $collate ) {
		$table = self::table();
		return "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL auto_increment,
  uid char(24) NOT NULL,
  entry_id bigint(20) unsigned NOT NULL default 0,
  form_id bigint(20) unsigned NOT NULL default 0,
  parent_id bigint(20) unsigned NOT NULL default 0,
  kind varchar(20) NOT NULL default 'once',
  provider varchar(40) NOT NULL default '',
  mode varchar(10) NOT NULL default 'live',
  state varchar(20) NOT NULL default 'waiting',
  currency char(3) NOT NULL default 'EUR',
  amount bigint(20) NOT NULL default 0,
  refunded bigint(20) NOT NULL default 0,
  ref varchar(190) NOT NULL default '',
  charge varchar(190) NOT NULL default '',
  subscription varchar(190) NOT NULL default '',
  sub_state varchar(20) NOT NULL default '',
  code varchar(40) NOT NULL default '',
  held tinyint(3) unsigned NOT NULL default 0,
  details longtext NOT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  paid_at datetime default NULL,
  expires_at datetime default NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uid (uid),
  KEY entry_id (entry_id),
  KEY ref (ref(100)),
  KEY charge (charge(100)),
  KEY subscription (subscription(100)),
  KEY state (state,created_at),
  KEY form_state (form_id,state),
  KEY code (form_id,code)
) $collate;";
	}

	/** A name nobody can guess: it opens the page of the payment. */
	private static function uid() {
		return bin2hex( random_bytes( 12 ) );
	}

	/** Write a new row and give it back; null when the table refused it. */
	public static function add( array $values ) {
		global $wpdb;
		$now    = current_time( 'mysql', true );
		$values = array_merge(
			array(
				'uid'        => self::uid(),
				'details'    => array(),
				'created_at' => $now,
				'updated_at' => $now,
			),
			$values
		);
		$uid    = $values['uid'];

		$values['details'] = self::packed( $values['details'] );
		return $wpdb->insert( self::table(), $values ) ? self::find( $uid ) : null;
	}

	private static function packed( array $details ) {
		return (string) wp_json_encode( $details, JSON_UNESCAPED_SLASHES );
	}

	/** A row as the rest of the code reads it. */
	private static function read( $row ) {
		if ( ! $row ) {
			return null;
		}
		foreach ( self::NUMBERS as $name ) {
			$row[ $name ] = (int) $row[ $name ];
		}
		$details        = json_decode( (string) $row['details'], true );
		$row['details'] = is_array( $details ) ? $details : array();
		return $row;
	}

	/** By its public name. */
	public static function find( $uid ) {
		global $wpdb;
		if ( ! is_string( $uid ) || ! preg_match( '/^[0-9a-f]{24}$/D', $uid ) ) {
			return null;
		}
		return self::read( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uid = %s', self::table(), $uid ), ARRAY_A ) );
	}

	/** By number. */
	public static function get( $id ) {
		global $wpdb;
		return self::read( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A ) );
	}

	/** The payment an entry asked for. */
	public static function of_entry( $entry_id ) {
		global $wpdb;
		return $entry_id ? self::read( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE entry_id = %d AND parent_id = 0 ORDER BY id LIMIT 1', self::table(), $entry_id ), ARRAY_A ) ) : null;
	}

	/** Every row of an entry: the payment, its renewals, what was paid twice. */
	public static function rows_of( $entry_id ) {
		global $wpdb;
		return array_map( array( self::class, 'read' ), $entry_id ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE entry_id = %d ORDER BY id', self::table(), $entry_id ), ARRAY_A ) : array() );
	}

	/**
	 * By a name the provider gave. An attempt that was given up for another one is found too:
	 * people pay in the tab they left open.
	 *
	 * @param string $provider Provider.
	 * @param string $column   ref, charge or subscription.
	 * @param string $name     Name.
	 */
	public static function by( $provider, $column, $name ) {
		global $wpdb;
		$name = is_scalar( $name ) ? (string) $name : '';
		if ( '' === $name || strlen( $name ) > 190 || ! in_array( $column, self::NAMES, true ) ) {
			return null;
		}
		$row = self::read( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE %i = %s AND provider = %s ORDER BY parent_id, id LIMIT 1', self::table(), $column, $name, $provider ), ARRAY_A ) );
		if ( ! $row && 'ref' === $column ) {
			$like = '%' . $wpdb->esc_like( '"ref":' . wp_json_encode( $name, JSON_UNESCAPED_SLASHES ) ) . '%';
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE details LIKE %s ORDER BY id LIMIT 5', self::table(), $like ), ARRAY_A ) as $found ) {
				$found = self::read( $found );
				foreach ( isset( $found['details']['attempts'] ) ? $found['details']['attempts'] : array() as $attempt ) {
					// Two providers may use the same name.
					if ( $attempt['ref'] === $name && $attempt['provider'] === $provider ) {
						return $found;
					}
				}
			}
		}
		return $row;
	}

	/** By the first letters of its public name, for providers that keep a short number only. */
	public static function starting( $start ) {
		global $wpdb;
		if ( ! is_string( $start ) || ! preg_match( '/^[0-9a-f]{16}$/D', $start ) ) {
			return null;
		}
		return self::read( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uid LIKE %s LIMIT 1', self::table(), $start . '%' ), ARRAY_A ) );
	}

	/**
	 * Change a row.
	 *
	 * @param int   $id     Row.
	 * @param array $values Columns.
	 * @param array $from   States it must be in; empty for any.
	 * @return bool Whether this call changed it.
	 */
	public static function change( $id, array $values, array $from = array() ) {
		global $wpdb;
		if ( isset( $values['details'] ) ) {
			$values['details'] = self::packed( $values['details'] );
		}
		$values['updated_at'] = current_time( 'mysql', true );

		$sets = array();
		$args = array( self::table() );
		foreach ( $values as $name => $value ) {
			$args[] = $name;
			if ( null === $value ) {
				$sets[] = '%i = NULL';
			} else {
				$sets[] = '%i = ' . ( is_int( $value ) ? '%d' : '%s' );
				$args[] = $value;
			}
		}
		$args[] = $id;
		$where  = '';
		if ( $from ) {
			$where = ' AND state IN (' . implode( ',', array_fill( 0, count( $from ), '%s' ) ) . ')';
			$args  = array_merge( $args, $from );
		}
		return 0 < (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET ' . implode( ', ', $sets ) . ' WHERE id = %d' . $where, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- placeholders only.
	}

	/**
	 * Do something with a payment while no other request does.
	 *
	 * @param array    $row  Row.
	 * @param callable $work Gets the row as it is now.
	 * @return mixed What it returns, or an error.
	 */
	public static function alone( array $row, callable $work ) {
		$lock = 'pay' . $row['id'];
		if ( ! Counter::lock( $lock, 10 ) ) {
			return new \WP_Error( 'liberonda_forms_pay_busy', __( 'This payment is being changed right now. Try again in a moment.', 'liberonda-forms' ), array( 'status' => 409 ) );
		}
		try {
			$now = self::get( $row['id'] );
			return $now ? $work( $now ) : new \WP_Error( 'liberonda_forms_not_found', __( 'Not found.', 'liberonda-forms' ), array( 'status' => 404 ) );
		} finally {
			Counter::unlock( $lock );
		}
	}

	/**
	 * Take the delivery of an entry. One request in the life of a payment gets it.
	 *
	 * @return bool Whether it is this one.
	 */
	public static function claim( $id ) {
		global $wpdb;
		return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET held = 2 WHERE id = %d AND held = 1 AND state IN ('paid','partly')", self::table(), $id ) );
	}

	/** Payments that belong to another one: renewals, and what was paid twice. */
	public static function children( $id ) {
		global $wpdb;
		return array_map( array( self::class, 'read' ), (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE parent_id = %d ORDER BY id', self::table(), $id ), ARRAY_A ) );
	}

	/** Subscriptions that go on and were not looked at since a time. */
	public static function going( $before, $limit = 20 ) {
		global $wpdb;
		return array_map( array( self::class, 'read' ), (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE sub_state IN ('active','paused') AND parent_id = 0 AND updated_at <= %s ORDER BY updated_at LIMIT %d", self::table(), $before, $limit ), ARRAY_A ) );
	}

	/**
	 * Open payments whose provider should be asked again: often at first, every six hours later.
	 */
	public static function waiting( $limit = 20 ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$sql = "SELECT * FROM %i WHERE state IN ('waiting','failed','processing') AND parent_id = 0
			AND TIMESTAMPDIFF(SECOND, updated_at, %s) >= LEAST(21600, GREATEST(290, TIMESTAMPDIFF(SECOND, created_at, %s) / 12))
			ORDER BY updated_at LIMIT %d";
		return array_map( array( self::class, 'read' ), (array) $wpdb->get_results( $wpdb->prepare( $sql, self::table(), $now, $now, $limit ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- a literal.
	}

	/** Paid, and something that had to follow did not happen: a request was cut off, a provider was down. */
	public static function unfinished( $before, $limit = 10 ) {
		global $wpdb;
		$sql = "SELECT * FROM %i WHERE state IN ('paid','partly') AND parent_id = 0 AND entry_id > 0 AND updated_at <= %s
			AND (held = 1 OR (kind = 'subscription' AND subscription = '' AND paid_at >= %s)) ORDER BY updated_at LIMIT %d";
		return array_map( array( self::class, 'read' ), (array) $wpdb->get_results( $wpdb->prepare( $sql, self::table(), $before, gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ), $limit ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- a literal.
	}

	/** Payments that came to nothing and whose entry is gone. */
	public static function purge( $before ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE entry_id = 0 AND state IN ('failed','expired') AND created_at <= %s", self::table(), $before ) );
	}

	/**
	 * The entry was deleted. Money that moved stays in the books, without anything that leads to
	 * the person; a payment nobody started goes.
	 */
	public static function forget( $entry_id ) {
		global $wpdb;
		foreach ( self::rows_of( $entry_id ) as $row ) {
			if ( empty( $row['details']['attempts'] ) && in_array( $row['state'], array( 'waiting', 'failed', 'expired' ), true ) ) {
				$wpdb->delete( self::table(), array( 'id' => $row['id'] ) );
				continue;
			}
			$keep = array_flip( array( 'title', 'lang', 'attempts', 'refunds', 'got', 'told' ) );
			$kept = array_intersect_key( $row['details'], $keep );
			if ( isset( $row['details']['bill']['repeat'] ) ) {
				$kept['bill'] = array( 'repeat' => $row['details']['bill']['repeat'] );
			}
			self::change(
				$row['id'],
				array(
					'entry_id' => 0,
					'held'     => 2,
					'details'  => $kept,
				)
			);
		}
	}

	/** How often a discount code is taken. One that waits for its payment keeps its place. */
	public static function used( $form_id, $code ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE form_id = %d AND code = %s AND parent_id = 0 AND state NOT IN ('expired')", self::table(), $form_id, $code ) );
	}

	/** Rows of some states made or due before a time, the oldest first. */
	public static function due( array $states, $column, $before, $limit = 20 ) {
		global $wpdb;
		$args = array_merge( array( self::table() ), $states, array( $column, $column, $before, $column, $limit ) );
		$in   = implode( ',', array_fill( 0, count( $states ), '%s' ) );
		return array_map( array( self::class, 'read' ), (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE state IN ($in) AND %i IS NOT NULL AND %i <= %s ORDER BY %i LIMIT %d", $args ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- placeholders only.
	}
}
