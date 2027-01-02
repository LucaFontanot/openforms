<?php
/**
 * How a form takes payments.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\After\Clean;
use Liberonda\Forms\Calculations;
use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Mail_Blocks;
use Liberonda\Forms\Money;

defined( 'ABSPATH' ) || exit;

/**
 * The group settings.payment of a document.
 *
 * @internal
 */
class Form_Settings {

	const NAME = 'payment';

	/** What a subscription can be counted in. */
	const UNITS = array( 'day', 'week', 'month', 'year' );

	/** The group, every key with a safe value. */
	public static function clean( array $raw ) {
		$out = Clean::base( $raw ) + array(
			'source'       => Cleaner::choice( Cleaner::at( $raw, 'source' ), array( 'fixed', 'total', 'choice' ) ),
			'label'        => Clean::line( $raw, 'label' ),
			'amount'       => self::amount( Cleaner::at( $raw, 'amount' ) ),
			// Empty: the currency the form counts in.
			'currency'     => self::currency_code( Cleaner::at( $raw, 'currency' ) ),
			'choices'      => self::amounts( Cleaner::at( $raw, 'choices', array() ) ),
			'other'        => Clean::flag( $raw, 'other', true ),
			'min'          => self::amount( Cleaner::at( $raw, 'min' ) ),
			'max'          => self::amount( Cleaner::at( $raw, 'max' ) ),
			'providers'    => self::providers( Cleaner::at( $raw, 'providers', array() ) ),
			'codes'        => self::codes( Cleaner::at( $raw, 'codes', array() ) ),
			'tax'          => Clean::flag( $raw, 'tax' ),
			'tax_rate'     => self::percent( Cleaner::at( $raw, 'tax_rate' ) ),
			'tax_label'    => Clean::line( $raw, 'tax_label' ),
			'tax_included' => Clean::flag( $raw, 'tax_included', true ),
			'repeat'       => Cleaner::choice( Cleaner::at( $raw, 'repeat' ), array( 'off', 'always', 'choice' ) ),
			'every'        => Clean::number( $raw, 'every', 1, 1, 52 ),
			'unit'         => Cleaner::choice( Cleaner::at( $raw, 'unit', 'month' ), array( 'month', 'day', 'week', 'year' ) ),
			// Payments after which it ends by itself; 0 for one that goes on.
			'times'        => Clean::number( $raw, 'times', 0, 0, 120 ),
			// What was asked to happen after sending waits for the money.
			'hold'         => Clean::flag( $raw, 'hold', true ),
			'days'         => Clean::number( $raw, 'days', 3, 1, 60 ),
			'bank_days'    => Clean::number( $raw, 'bank_days', 14, 1, 90 ),
			'remind'       => Clean::number( $raw, 'remind', 0, 0, 720 ),
			'email_field'  => Clean::key( $raw, 'email_field' ),
			'unpaid'       => Cleaner::choice( Cleaner::at( $raw, 'unpaid' ), array( 'keep', 'trash' ) ),
			'note_message' => Mail_Blocks::rich( Cleaner::at( $raw, 'note_message' ) ),
		);
		// Longer than a year is more than any provider allows.
		$out['every'] = min( $out['every'], array( 'day' => 52, 'week' => 52, 'month' => 12, 'year' => 1 )[ $out['unit'] ] );
		return $out;
	}

	/** Its texts. */
	public static function texts( array $group ) {
		return empty( $group['enabled'] ) ? array() : array_filter( array_intersect_key( $group, array_flip( array( 'label', 'tax_label', 'note_message' ) ) ), 'strlen' );
	}

	/** The group of a document, on or off. */
	public static function of( array $doc ) {
		return isset( $doc['settings'][ self::NAME ] ) && is_array( $doc['settings'][ self::NAME ] ) ? $doc['settings'][ self::NAME ] : array();
	}

	/** Whether the form takes payments at all. */
	public static function on( array $doc ) {
		return ! empty( self::of( $doc )['enabled'] );
	}

	/** The currency of a form. */
	public static function currency( array $doc ) {
		$set = self::of( $doc );
		return ! empty( $set['currency'] ) && 'total' !== $set['source'] ? $set['currency'] : Calculations::currency( $doc );
	}

	/** The payment field of a form, or null. */
	public static function field( array $doc ) {
		foreach ( $doc['fields'] as $field ) {
			if ( 'payment' === $field['type'] ) {
				return $field;
			}
		}
		return null;
	}

	private static function currency_code( $code ) {
		$code = is_string( $code ) ? strtoupper( trim( $code ) ) : '';
		return isset( Money::currencies()[ $code ] ) ? $code : '';
	}

	/** An amount as it was typed, or '' when nobody could read it. */
	private static function amount( $value ) {
		$value = str_replace( ',', '.', Cleaner::line( $value ) );
		return preg_match( '/^\d{1,8}(\.\d{1,2})?$/D', $value ) ? $value : '';
	}

	private static function percent( $value ) {
		$points = Units::points( Cleaner::line( $value ) );
		return $points ? rtrim( rtrim( Units::decimal( $points, 'EUR' ), '0' ), '.' ) : '';
	}

	private static function amounts( $list ) {
		$list = array_map( array( self::class, 'amount' ), array_filter( is_array( $list ) ? $list : array(), 'is_scalar' ) );
		return array_slice( array_values( array_unique( array_filter( $list, 'strlen' ) ) ), 0, 12 );
	}

	private static function providers( $list ) {
		$list = array_filter( is_array( $list ) ? $list : array(), 'is_string' );
		return array_values( array_intersect( array_unique( $list ), array_keys( Gateways::CLASSES ) ) );
	}

	private static function codes( $list ) {
		$out   = array();
		$taken = array();
		$seen  = array();
		foreach ( array_slice( is_array( $list ) ? $list : array(), 0, 200 ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$code = Codes::plain( Cleaner::at( $item, 'code' ) );
			if ( '' !== $code && isset( $seen[ $code ] ) ) {
				continue;
			}
			$seen[ $code ] = true;
			$kind          = Cleaner::choice( Cleaner::at( $item, 'kind' ), array( 'percent', 'fixed' ) );
			$out[]         = array(
				'id'      => Cleaner::id( Cleaner::at( $item, 'id' ), 'k', $taken ),
				'code'    => $code,
				'kind'    => $kind,
				'value'   => 'percent' === $kind ? self::percent( Cleaner::at( $item, 'value' ) ) : self::amount( Cleaner::at( $item, 'value' ) ),
				'limit'   => Clean::number( $item, 'limit', 0, 0, 1000000 ),
				'minimum' => self::amount( Cleaner::at( $item, 'minimum' ) ),
				'from'    => self::day( Cleaner::at( $item, 'from' ) ),
				'until'   => self::day( Cleaner::at( $item, 'until' ) ),
			);
		}
		return $out;
	}

	private static function day( $value ) {
		$value = Cleaner::line( $value );
		return preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $value : '';
	}
}
