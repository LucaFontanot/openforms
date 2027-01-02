<?php
/**
 * Places of single choices.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Restrictions;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Fields;
use Liberonda\Forms\Install;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables, read as they are now.

/**
 * A place is taken by an entry in the inbox that holds the choice. So spam, the trash, a deleted
 * entry and a changed answer give their places back with nothing else to write. An entry on the
 * waiting list has a mark and takes none.
 *
 * @internal
 */
class Places {

	/**
	 * The fields of a document whose choices have places.
	 *
	 * @param array $doc Document.
	 * @return array Field key => waiting, show, limits (value => places).
	 */
	public static function sets( array $doc ): array {
		$out   = array();
		$types = array_column( $doc['fields'], 'type', 'key' );
		foreach ( Group::of( $doc )['places'] as $item ) {
			if ( $item['options'] && isset( $types[ $item['field'] ] ) && Fields::get( $types[ $item['field'] ] ) instanceof Fields\Choice ) {
				$out[ $item['field'] ] = array(
					'waiting' => $item['waiting'],
					'show'    => $item['show'],
					'limits'  => array_column( $item['options'], 'places', 'value' ),
				);
			}
		}

		return $out;
	}

	/**
	 * The choices with places that are in some answers.
	 *
	 * @param array $sets From sets().
	 * @param array $data Answers.
	 * @return array[] Each with field key and value.
	 */
	public static function chosen( array $sets, array $data ): array {
		$out = array();
		foreach ( $sets as $key => $set ) {
			foreach ( isset( $data[ $key ] ) ? (array) $data[ $key ] : array() as $value ) {
				if ( is_scalar( $value ) && isset( $set['limits'][ (string) $value ] ) ) {
					$out[] = array( (string) $key, (string) $value );
				}
			}
		}

		return $out;
	}

	/**
	 * How many took a place and how many wait.
	 *
	 * @param int   $form_id Form.
	 * @param array $sets    From sets().
	 * @param int   $except  Entry that does not count: the one that is asked about.
	 * @return array Field key => stored value => array( taken, waiting ).
	 */
	public static function counts( $form_id, array $sets, $except = 0 ): array {
		global $wpdb;
		if ( ! $sets ) {
			return array();
		}
		$in = implode( ',', array_fill( 0, count( $sets ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- literals with their placeholders.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT v.field_key, BINARY v.value AS value, COUNT(DISTINCT e.id) AS number, COUNT(DISTINCT w.entry_id) AS waiting
				FROM %i v INNER JOIN %i e ON e.id = v.entry_id LEFT JOIN %i w ON w.entry_id = e.id AND w.kind = 'waiting'
				WHERE v.form_id = %d AND v.field_key IN ($in) AND e.status IN ('new','read','archived') AND e.id <> %d
				GROUP BY v.field_key, BINARY v.value",
				array_merge( array( Install::table( 'values' ), Install::table( 'entries' ), Install::table( 'marks' ), $form_id ), array_map( 'strval', array_keys( $sets ) ), array( $except ) )
			),
			ARRAY_A
		);
		// phpcs:enable
		$out = array();
		foreach ( $rows as $row ) {
			$out[ $row['field_key'] ][ $row['value'] ] = array( (int) $row['number'] - (int) $row['waiting'], (int) $row['waiting'] );
		}

		return $out;
	}

	/**
	 * Places left of one choice, whoever waits for them.
	 *
	 * @param array  $sets   From sets().
	 * @param array  $counts From counts().
	 * @param string $key    Field.
	 * @param string $value  Choice.
	 */
	public static function free( array $sets, array $counts, $key, $value ): int {
		list( $taken ) = self::count( $counts, $key, $value );
		return max( 0, $sets[ $key ]['limits'][ $value ] - $taken );
	}

	/** Whether somebody new gets no place: none is left, or others wait for it already. */
	public static function full( array $sets, array $counts, $key, $value ): bool {
		list( , $waiting ) = self::count( $counts, $key, $value );
		return ! self::free( $sets, $counts, $key, $value ) || ( $waiting && 'off' !== $sets[ $key ]['waiting'] );
	}

	/** How many took a choice and how many wait for it. */
	public static function count( array $counts, $key, $value ): array {
		$stored = Entries::cut( Entries::storable( 'values', 'value', $value ), 190 );
		return isset( $counts[ $key ][ $stored ] ) ? $counts[ $key ][ $stored ] : array( 0, 0 );
	}

	/**
	 * The choices in some answers that have no place for this entry.
	 *
	 * @param int   $form_id Form.
	 * @param array $doc     Document.
	 * @param array $data    Answers.
	 * @param int   $except  The entry itself, when it is stored.
	 * @return array[] Each with field key, value and whether there is a waiting list.
	 */
	public static function missing( $form_id, array $doc, array $data, $except = 0 ): array {
		$sets   = self::sets( $doc );
		$chosen = self::chosen( $sets, $data );
		$counts = $chosen ? self::counts( $form_id, $sets, $except ) : array();
		$out    = array();
		foreach ( $chosen as list( $key, $value ) ) {
			if ( self::full( $sets, $counts, $key, $value ) ) {
				$out[] = array( $key, $value, 'off' !== $sets[ $key ]['waiting'] );
			}
		}

		return $out;
	}

	/**
	 * What the page shows of each choice.
	 *
	 * @param int   $form_id Form.
	 * @param array $doc     Document.
	 * @return array Field key => value => left (null when the owner does not show it), full, list.
	 */
	public static function shown( $form_id, array $doc ): array {
		$sets   = self::sets( $doc );
		$counts = self::counts( $form_id, $sets );
		$out    = array();
		foreach ( $sets as $key => $set ) {
			foreach ( array_keys( $set['limits'] ) as $value ) {
				$value = (string) $value;
				$full  = self::full( $sets, $counts, $key, $value );

				$out[ $key ][ $value ] = array(
					'left' => ! $set['show'] ? null : ( $full ? 0 : self::free( $sets, $counts, $key, $value ) ),
					'full' => $full,
					'list' => 'off' !== $set['waiting'],
				);
			}
		}

		return $out;
	}

	/**
	 * What to write next to a choice, '' for nothing.
	 *
	 * @param array $one One item of shown().
	 */
	public static function words( array $one ): string {
		if ( $one['full'] ) {
			return $one['list'] ? __( 'full, waiting list', 'liberonda-forms' ) : __( 'full', 'liberonda-forms' );
		}

		/* translators: %d: number of places. */
		return null === $one['left'] ? '' : sprintf( _n( '%d left', '%d left', $one['left'], 'liberonda-forms' ), $one['left'] );
	}

	/**
	 * The name of a choice in the language of a document.
	 *
	 * @param array  $doc   Document.
	 * @param string $key   Field.
	 * @param string $value Choice.
	 */
	public static function label( array $doc, $key, $value ): string {
		foreach ( $doc['fields'] as $field ) {
			if ( $field['key'] === $key ) {
				foreach ( Fields\Choice::choices( $field ) as $option ) {
					if ( (string) $option['value'] === (string) $value && isset( $option['label'] ) && '' !== $option['label'] ) {
						return (string) $option['label'];
					}
				}
			}
		}

		return (string) $value;
	}
}
