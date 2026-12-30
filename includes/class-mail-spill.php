<?php
/**
 * Messages the mail table did not accept, kept until it does.
 *
 * @package OpenForms
 */

namespace OpenForms;

use OpenForms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a row and its copy in the option change together.

/**
 * Each message waits in an option and leaves it only when its row exists.
 */
class Mail_Spill {

	const OPTION = 'opf_mail_retry';
	const LOST   = 'opf_mail_lost';
	const MAX    = 200;

	/** Most bytes of the option. */
	const MAX_BYTES = 2000000;

	/** @var string The tests use names of their own, so that nothing else takes their messages. */
	public static $option = self::OPTION;

	/** @var string Option that counts the messages given up. */
	public static $lost = self::LOST;

	/** The waiting messages, as the database has them now. */
	public static function items() {
		wp_cache_delete( self::$option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$list = get_option( self::$option, array() );
		$list = is_array( $list ) ? array_values( array_filter( $list, 'is_array' ) ) : array();
		foreach ( $list as $i => $mail ) {
			// Messages kept by an earlier version have no name yet.
			$list[ $i ] += array(
				'uid'   => md5( serialize( $mail ) . $i ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				'tries' => 0,
				'next'  => 0,
			);
		}
		return $list;
	}

	/** Change the list; the lock keeps two requests from writing over each other. */
	private static function change( callable $change ) {
		$locked = Counter::lock( 'spill' );
		$list   = array_values( $change( self::items() ) );
		if ( $list ) {
			update_option( self::$option, $list, false );
		} else {
			delete_option( self::$option );
		}
		if ( $locked ) {
			Counter::unlock( 'spill' );
		}
	}

	/** Keep a message that could not be written. */
	public static function add( array $mail ) {
		$mail['uid']   = wp_generate_password( 16, false );
		$mail['tries'] = 0;
		$mail['next']  = 0;
		$kept          = true;
		self::change(
			function ( $list ) use ( $mail, &$kept ) {
				// The option is read at every retry: it stays small, but never refuses its only message.
				$kept = count( $list ) < self::MAX && ( ! $list || strlen( serialize( array_merge( $list, array( $mail ) ) ) ) <= self::MAX_BYTES ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				if ( $kept ) {
					$list[] = $mail;
				}
				return $list;
			}
		);
		if ( ! $kept ) {
			self::give_up( $mail, __( 'An e-mail could not be queued and was not kept, because too many are already waiting. What was sent is in this entry.', 'openforms' ) );
		} elseif ( ! empty( $mail['entry_id'] ) ) {
			Entries::note( $mail['entry_id'], __( 'An e-mail could not be queued. It will be tried again.', 'openforms' ), 'event', 0 );
		}
	}

	/** A message that will never be sent is at least counted and written on its entry. */
	private static function give_up( array $mail, $note ) {
		wp_cache_delete( self::$lost, 'options' );
		update_option( self::$lost, (int) get_option( self::$lost, 0 ) + 1, false );
		if ( ! empty( $mail['entry_id'] ) ) {
			Entries::note( $mail['entry_id'], $note, 'event', 0 );
		}
	}

	/** Whether a message of this kind waits for this entry. */
	public static function has( $entry_id, $kind ) {
		foreach ( self::items() as $mail ) {
			if ( isset( $mail['entry_id'], $mail['kind'] ) && (int) $mail['entry_id'] === (int) $entry_id && $mail['kind'] === $kind ) {
				return true;
			}
		}
		return false;
	}

	/** Drop the messages for which $drop answers true. */
	private static function drop( callable $drop ) {
		if ( ! self::items() ) {
			return;
		}
		self::change(
			function ( $list ) use ( $drop ) {
				return array_filter(
					$list,
					function ( $mail ) use ( $drop ) {
						return ! $drop( $mail );
					}
				);
			}
		);
	}

	/** Drop the messages of a deleted entry. */
	public static function forget_entry( $entry_id ) {
		self::drop(
			function ( $mail ) use ( $entry_id ) {
				return isset( $mail['entry_id'] ) && (int) $mail['entry_id'] === (int) $entry_id;
			}
		);
	}

	/** Drop the messages of a deleted form. */
	public static function forget_form( $form_id ) {
		self::drop(
			function ( $mail ) use ( $form_id ) {
				return isset( $mail['form_id'] ) && (int) $mail['form_id'] === (int) $form_id;
			}
		);
	}

	/** Whether a message goes to one of these lower case addresses. */
	private static function goes_to( array $mail, array $addresses ) {
		return isset( $mail['recipient'] ) && in_array( strtolower( Email_Address::stored( $mail['recipient'] ) ), $addresses, true );
	}

	/** The messages waiting for these addresses. */
	public static function to( array $addresses ) {
		return array_values(
			array_filter(
				self::items(),
				function ( $mail ) use ( $addresses ) {
					return self::goes_to( $mail, $addresses );
				}
			)
		);
	}

	/** Drop the messages addressed to someone who asked to be erased. */
	public static function forget_recipient( array $addresses ) {
		$count = count( self::to( $addresses ) );
		if ( $count ) {
			self::drop(
				function ( $mail ) use ( $addresses ) {
					return self::goes_to( $mail, $addresses );
				}
			);
		}
		return $count;
	}

	/**
	 * Write the waiting messages into the queue. One run at a time, ending at the first one
	 * the table refuses.
	 *
	 * @param float $until Time (microtime) after which no further one is started, 0 for none.
	 */
	public static function retry( $until = 0 ) {
		if ( ! self::items() || ! Counter::lock( 'spillrun', 0 ) ) {
			return;
		}
		try {
			foreach ( self::items() as $mail ) {
				if ( ( $until && microtime( true ) >= $until ) || ! self::one( $mail ) ) {
					break;
				}
			}
		} finally {
			Counter::unlock( 'spillrun' );
		}
	}

	private static function one( array $mail ) {
		$uid = isset( $mail['uid'] ) ? $mail['uid'] : null;
		if ( null === $uid || $mail['next'] > time() ) {
			return true;
		}
		if ( ! empty( $mail['entry_id'] ) ) {
			// The entry may have changed since the message was written.
			$entry = Entries::get( (int) $mail['entry_id'] );
			if ( ! $entry ) {
				self::forget_entry( $mail['entry_id'] );
				return true;
			}
			$held = 'quarantine' === $entry['status'];
			$copy = isset( $mail['kind'] ) && 'copy' === $mail['kind'];
			// Spam and the bin are not mailed; in quarantine only a copy may wait in the queue.
			if ( 'spam' === $entry['status'] || 'trash' === $entry['status'] || ( $held && ! $copy ) ) {
				return true;
			}
			// What was over the limit stays so: only a person may send it.
			if ( ! isset( $mail['status'] ) || 'failed' !== $mail['status'] ) {
				$mail['status'] = $held ? 'held' : 'queued';
			}
		}
		return self::move( $uid, $mail );
	}

	/** Row and option in one transaction: a process killed half way leaves the message where it was. */
	private static function move( $uid, array $mail ) {
		global $wpdb;
		$locked = Counter::lock( 'spill' );
		$wpdb->query( 'START TRANSACTION' );
		$done = false;
		try {
			// It may have been erased in the meantime.
			if ( in_array( $uid, array_column( self::items(), 'uid' ), true ) && Mailer::write( $mail ) ) {
				self::drop(
					function ( $other ) use ( $uid ) {
						return isset( $other['uid'] ) && $other['uid'] === $uid;
					}
				);
				$done = true;
			}
		} finally {
			if ( $done ) {
				$wpdb->query( 'COMMIT' );
			} else {
				$wpdb->query( 'ROLLBACK' );
			}
			wp_cache_delete( self::$option, 'options' );
			if ( $locked ) {
				Counter::unlock( 'spill' );
			}
		}
		if ( ! $done ) {
			self::failed( $uid );
		}
		return $done;
	}

	/** Another attempt later, or none. */
	private static function failed( $uid ) {
		$given = null;
		self::change(
			function ( $list ) use ( $uid, &$given ) {
				foreach ( $list as $i => $mail ) {
					if ( isset( $mail['uid'] ) && $mail['uid'] === $uid ) {
						$try = (int) $mail['tries'] + 1;
						if ( $try > count( Mailer::DELAYS ) ) {
							$given = $mail;
							unset( $list[ $i ] );
						} else {
							$list[ $i ]['tries'] = $try;
							$list[ $i ]['next']  = time() + MINUTE_IN_SECONDS * Mailer::DELAYS[ $try - 1 ];
						}
					}
				}
				return $list;
			}
		);
		if ( $given ) {
			self::give_up( $given, __( 'An e-mail could not be queued after several attempts and was given up. What was sent is in this entry.', 'openforms' ) );
		}
	}
}
