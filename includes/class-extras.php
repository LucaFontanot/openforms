<?php
/**
 * What other plugins add to a submission: their errors and the data they keep with the entry.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * A fault of another plugin never costs the visitor the message.
 */
class Extras {

	/** Most bytes of the data of all plugins together, as JSON. */
	const MAX_BYTES = 16384;

	/** When a check of another plugin last broke: { time, hooks }. */
	const BROKEN = 'liberonda_forms_unchecked';

	/**
	 * apply_filters() in which every listener is asked by itself: one that throws or answers
	 * with something that is no list takes nothing away from the others, and is reported. The
	 * message is kept, but nobody may believe that its check took place.
	 */
	private static function ask( $hook, $form_id, array $request, array $context, array &$broken ) {
		global $wp_filter;
		$found  = array();
		$failed = false;
		$asked  = array();
		$hooked = isset( $wp_filter[ $hook ] ) ? $wp_filter[ $hook ] : null;
		// Asked from inside a listener, the listeners are wrapped already: theirs is another answer.
		static $wrapped = null;
		$wrapped        = $wrapped ? $wrapped : new \SplObjectStorage();
		foreach ( $hooked ? $hooked->callbacks : array() as $priority => $listeners ) {
			foreach ( $listeners as $key => $listener ) {
				$current = $listener['function'];
				$call    = $current instanceof \Closure && isset( $wrapped[ $current ] ) ? $wrapped[ $current ] : $current;
				$wrapper = static function ( ...$args ) use ( $call, &$found, &$failed ) {
					if ( $args ) {
						$args[0] = $found;
					}
					try {
						$answer = call_user_func_array( $call, $args );
						if ( is_array( $answer ) ) {
							// What an earlier listener said stays; a key can be said again.
							$found = $answer + $found;
						} else {
							$failed = true;
						}
					} catch ( \Throwable $e ) {
						Submission::log( $e );
						$failed = true;
					}
					return $found;
				};
				// In its own place, so that priorities and remove_filter() work as ever.
				$wrapped[ $wrapper ]                                = $call;
				$hooked->callbacks[ $priority ][ $key ]['function'] = $wrapper;
				$asked[] = array( $priority, $key, $current, $wrapper );
			}
		}
		try {
			$last = apply_filters( $hook, array(), (int) $form_id, $request, $context ); // phpcs:ignore WordPress.NamingConventions -- every name starts with liberonda_forms_.
			// Also for a listener that was added while the others were asked.
			if ( is_array( $last ) ) {
				$found += $last;
			} else {
				$failed = true;
			}
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			$failed = true;
		} finally {
			foreach ( $asked as list( $priority, $key, $call, $wrapper ) ) {
				unset( $wrapped[ $wrapper ] );
				if ( isset( $hooked->callbacks[ $priority ][ $key ] ) && $hooked->callbacks[ $priority ][ $key ]['function'] === $wrapper ) {
					$hooked->callbacks[ $priority ][ $key ]['function'] = $call;
				}
			}
		}
		if ( $failed ) {
			$broken[] = $hook;
		}
		return $found;
	}

	/** Hooks whose listeners failed when the entry was received. */
	public static function unchecked( array $entry ) {
		return isset( $entry['meta']['liberonda_forms']['unchecked'] ) ? (array) $entry['meta']['liberonda_forms']['unchecked'] : array();
	}

	/** One sentence about a check that broke, for the history and the notification. */
	public static function warning( array $hooks ) {
		/* translators: %s: names of hooks. */
		return sprintf( __( 'A check of another plugin failed when this entry was received (%s), so it may not have taken place. What that plugin records, such as a consent of Liberonda Privacy, can be missing for this entry.', 'liberonda-forms' ), implode( ', ', $hooks ) );
	}

	/** Remember it for Site Health. */
	public static function broke( array $hooks ) {
		update_option(
			self::BROKEN,
			array(
				'time'  => time(),
				'hooks' => $hooks,
			),
			false
		);
	}

	/**
	 * Errors of inputs that are not fields of the form.
	 *
	 * @param int   $form_id Form.
	 * @param array $request Unslashed body, untrusted.
	 * @param array $context { lang, js, source, instance, user_id }.
	 * @return array Id of the element => message, plain text.
	 */
	public static function errors( $form_id, array $request, array $context, array &$broken = array() ) {
		$found = self::ask( 'liberonda_forms_extra_errors', $form_id, $request, $context, $broken );
		$out   = array();
		$whole = 0;
		foreach ( $found as $id => $message ) {
			// The id goes into a link and the message onto the page.
			$message = is_string( $message ) ? trim( wp_strip_all_tags( $message ) ) : '';
			if ( '' === $message || count( $out ) >= 50 ) {
				continue;
			}
			if ( ! preg_match( '/^[A-Za-z][A-Za-z0-9_:.\-]{0,127}$/D', (string) $id ) ) {
				// An error stops the message whatever its id: it is said of the form as a whole.
				$id = 'lbf-' . (int) $form_id . '-form' . ( ++$whole > 1 ? "-$whole" : '' );
			}
			$out[ $id ] = $message;
		}
		return $out;
	}

	/**
	 * Data to keep with the entry, one array for each plugin.
	 *
	 * @return array { data, whether it was refused for its size }.
	 */
	public static function meta( $form_id, array $request, array $context, array &$broken = array() ) {
		$found = self::ask( 'liberonda_forms_entry_meta', $form_id, $request, $context, $broken );
		$out   = array();
		foreach ( $found as $name => $data ) {
			// "liberonda_forms" is what this plugin says itself.
			if ( is_array( $data ) && $data && 'liberonda_forms' !== $name && preg_match( '/^[a-z0-9_-]{1,64}$/iD', (string) $name ) ) {
				$out[ $name ] = $data;
			}
		}
		if ( ! $out ) {
			return array( array(), false );
		}
		$json = wp_json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) ) {
			Submission::log( new \RuntimeException( 'liberonda_forms_entry_meta cannot be written as JSON' ) );
			return array( array(), false );
		}
		// Never cut: half a record of what somebody saw would be a false one.
		if ( strlen( $json ) > self::MAX_BYTES ) {
			return array( array(), true );
		}
		return array( json_decode( $json, true ), false );
	}

	/** Kept as a hidden note: it goes wherever the entry goes, quarantine and deletion included. */
	public static function store( $entry_id, array $data ) {
		global $wpdb;
		$row = array(
			'entry_id'   => (int) $entry_id,
			'user_id'    => 0,
			'kind'       => 'meta',
			'text'       => wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			'created_at' => current_time( 'mysql', true ),
		);
		if ( ! $wpdb->insert( Install::table( 'notes' ), $row ) ) {
			// A table that cannot hold every character takes the escaped form.
			$row['text'] = wp_json_encode( $data );
			$wpdb->insert( Install::table( 'notes' ), $row );
		}
	}

	/** The stored data of an entry. */
	public static function read( $entry_id ) {
		global $wpdb;
		$data = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT text FROM %i WHERE entry_id = %d AND kind = 'meta' LIMIT 1", Install::table( 'notes' ), $entry_id ) ), true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * The stored data of several entries, in one query.
	 *
	 * @return array Entry id => data.
	 */
	public static function read_many( array $ids ) {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT entry_id, text FROM %i WHERE kind = 'meta' AND entry_id IN ( $marks )", array_merge( array( Install::table( 'notes' ) ), $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$data                          = json_decode( (string) $row['text'], true );
			$out[ (int) $row['entry_id'] ] = is_array( $data ) ? $data : array();
		}
		return $out;
	}

	/**
	 * The data as lines a person can read.
	 *
	 * @return array Name => value, one for each plugin.
	 */
	public static function readable( array $data ) {
		$out = array();
		foreach ( $data as $name => $part ) {
			$lines = array();
			$walk  = static function ( $value, $path ) use ( &$walk, &$lines ) {
				if ( is_array( $value ) ) {
					foreach ( $value as $key => $item ) {
						$walk( $item, '' === $path ? (string) $key : $path . '.' . $key );
					}
					return;
				}
				$lines[] = $path . ': ' . ( is_bool( $value ) ? ( $value ? 'true' : 'false' ) : (string) $value );
			};
			$walk( $part, '' );
			$out[ $name ] = implode( "\n", $lines );
		}
		return $out;
	}
}
