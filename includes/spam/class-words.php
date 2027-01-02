<?php
/**
 * The filter that learns from the owner's choices.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Spam;

use Liberonda\Forms\Install;
use Liberonda\Forms\Letters;
use Liberonda\Forms\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Naive Bayes on hashed words: the table never holds readable text.
 */
class Words extends Signal {

	const MIN_EXAMPLES = 10;
	const TOTAL        = '__total';

	/** Distinct words of a text, in any script. */
	public static function tokens( $text ) {
		$text  = (string) $text;
		$text  = Letters::lower( mb_substr( $text, 0, 20000 ) );
		$parts = preg_split( '/[^\p{L}\p{M}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		foreach ( (array) $parts as $part ) {
			// These scripts put no spaces between words: pairs of characters stand for them.
			if ( preg_match( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}]/u', $part ) ) {
				$chars = preg_split( '//u', $part, -1, PREG_SPLIT_NO_EMPTY );
				for ( $i = 0, $n = max( 1, count( $chars ) - 1 ); $i < $n; $i++ ) {
					$out[ $chars[ $i ] . ( isset( $chars[ $i + 1 ] ) ? $chars[ $i + 1 ] : '' ) ] = true;
				}
			} elseif ( preg_match( '/^.{3,40}$/u', $part ) ) {
				$out[ $part ] = true;
			}
			if ( count( $out ) >= 500 ) {
				break;
			}
		}
		return array_map( 'strval', array_keys( $out ) );
	}

	private static function hash( $word ) {
		return substr( hash_hmac( 'sha256', $word, Settings::secret() ), 0, 16 );
	}

	/** Hashes made with another secret match nothing and only distort the totals: forget them. */
	private static function current() {
		global $wpdb;
		$mark = self::hash( 'key' );
		$kept = get_option( 'liberonda_forms_words_key' );
		if ( $kept !== $mark ) {
			if ( $kept ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Install::table( 'words' ) ) );
			}
			update_option( 'liberonda_forms_words_key', $mark, false );
		}
	}

	/** Names the secret the hashes are made with. */
	public static function mark() {
		return self::hash( 'key' );
	}

	/** Teach the filter one example, or with a weight of -1 take it back. */
	public static function learn( $text, $is_spam, $weight = 1 ) {
		global $wpdb;
		$tokens = self::tokens( $text );
		if ( ! $tokens ) {
			return;
		}
		self::current();
		$rows = array_map( array( self::class, 'hash' ), $tokens );
		$rows[] = self::TOTAL;
		if ( $weight < 0 ) {
			$column = $is_spam ? 'spam' : 'ham';
			$in     = implode( ',', array_fill( 0, count( $rows ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- only placeholders are interpolated.
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET %i = IF(%i > 0, %i - 1, 0) WHERE word IN ($in)", array_merge( array( Install::table( 'words' ), $column, $column, $column ), $rows ) ) );
			return;
		}
		foreach ( array_chunk( $rows, 200 ) as $chunk ) {
			$values = array();
			$args   = array( Install::table( 'words' ) );
			foreach ( $chunk as $word ) {
				$values[] = '(%s, %d, %d)';
				array_push( $args, $word, $is_spam ? 1 : 0, $is_spam ? 0 : 1 );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- only placeholders are joined.
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (word, spam, ham) VALUES ' . implode( ',', $values ) . ' ON DUPLICATE KEY UPDATE spam = spam + VALUES(spam), ham = ham + VALUES(ham)', $args ) );
		}
	}

	/** Chance between 0 and 1 that a text is spam, null while there are too few examples. */
	public static function probability( $text ) {
		global $wpdb;
		$tokens = self::tokens( $text );
		if ( ! $tokens ) {
			return null;
		}
		self::current();
		$table = Install::table( 'words' );
		$total = $wpdb->get_row( $wpdb->prepare( 'SELECT spam, ham FROM %i WHERE word = %s', $table, self::TOTAL ), ARRAY_A );
		if ( ! $total || $total['spam'] < self::MIN_EXAMPLES || $total['ham'] < self::MIN_EXAMPLES ) {
			return null;
		}
		$hashes = array_map( array( self::class, 'hash' ), $tokens );
		$in     = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- only placeholders are interpolated.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT spam, ham FROM %i WHERE word IN ($in)", array_merge( array( $table ), $hashes ) ), ARRAY_A );
		$odds = array();
		foreach ( (array) $rows as $row ) {
			$n = $row['spam'] + $row['ham'];
			if ( $n < 2 ) {
				continue;
			}
			$s = min( 1, $row['spam'] / $total['spam'] );
			$h = min( 1, $row['ham'] / $total['ham'] );
			// A word seen only a few times stays close to "no idea".
			$p      = ( 0.5 + $n * ( $s / max( 0.000001, $s + $h ) ) ) / ( 1 + $n );
			$odds[] = log( $p / ( 1 - $p ) );
		}
		usort(
			$odds,
			function ( $a, $b ) {
				return abs( $b ) <=> abs( $a );
			}
		);
		$odds = array_slice( $odds, 0, 15 );
		return count( $odds ) < 3 ? null : 1 / ( 1 + exp( -max( -30, min( 30, array_sum( $odds ) ) ) ) );
	}

	/** {@inheritDoc} */
	public function check( array $ctx ) {
		if ( ! Settings::get( 'spam.learn' ) ) {
			return array();
		}
		$p = self::probability( $ctx['text'] );
		if ( null === $p ) {
			return array();
		}
		if ( $p >= 0.8 ) {
			return array( $this->reason( 'words', $p >= 0.95 ? 25 : 20, __( 'It reads like entries you marked as spam.', 'liberonda-forms' ) ) );
		}
		if ( $p <= 0.05 ) {
			return array( $this->reason( 'words_good', -10, __( 'It reads like entries you accepted.', 'liberonda-forms' ) ) );
		}
		return array();
	}
}
