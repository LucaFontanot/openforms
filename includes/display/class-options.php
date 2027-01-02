<?php
/**
 * How a form shows: what the owner can choose, cleaned.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Display;

use Liberonda\Forms\After\Clean;
use Liberonda\Forms\Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * The group "display" of the settings of a form. Texts stand on their own, not in the groups, so
 * that they can be translated.
 */
class Options {

	const WAYS   = array( 'none', 'popup', 'slide', 'bar', 'panel', 'screen' );
	const PLACES = array(
		'popup' => array( 'center', 'top', 'bottom' ),
		'slide' => array( 'end', 'start' ),
		'bar'   => array( 'bottom', 'top' ),
		'panel' => array( 'end', 'start' ),
	);

	/**
	 * Every key with a safe value.
	 *
	 * @param array $in Anything.
	 * @return array
	 */
	public static function clean( array $in ): array {
		return array(
			'mode'            => Cleaner::choice( Cleaner::at( $in, 'mode' ), array( 'form', 'one' ) ),
			'one'             => self::one( (array) Cleaner::at( $in, 'one', array() ) ),
			'move'            => Cleaner::choice( Cleaner::at( $in, 'move', 'one' === Cleaner::at( $in, 'mode' ) ? 'slide' : 'none' ), array( 'none', 'fade', 'slide' ) ),
			'review'          => Clean::flag( $in, 'review' ),
			'page'            => Clean::flag( $in, 'page' ),
			'layer'           => self::layer( (array) Cleaner::at( $in, 'layer', array() ) ),
			'opens'           => self::opens( (array) Cleaner::at( $in, 'opens', array() ) ),
			'where'           => self::where( (array) Cleaner::at( $in, 'where', array() ) ),
			'who'             => self::who( (array) Cleaner::at( $in, 'who', array() ) ),
			'stops'           => self::stops( (array) Cleaner::at( $in, 'stops', array() ) ),
			'welcome_title'   => Clean::line( $in, 'welcome_title' ),
			'welcome_message' => Cleaner::rich( Cleaner::at( $in, 'welcome_message' ) ),
			'welcome_button'  => Clean::line( $in, 'welcome_button', 60 ),
			'review_title'    => Clean::line( $in, 'review_title' ),
			'review_message'  => Cleaner::rich( Cleaner::at( $in, 'review_message' ) ),
			'layer_title'     => Clean::line( $in, 'layer_title' ),
			'layer_message'   => Cleaner::rich( Cleaner::at( $in, 'layer_message' ) ),
			'button_text'     => Clean::line( $in, 'button_text', 60 ),
		);
	}

	/** One question at a time. */
	private static function one( array $in ) {
		return array(
			'fill'    => Cleaner::choice( Cleaner::at( $in, 'fill' ), array( 'box', 'window' ) ),
			'welcome' => Clean::flag( $in, 'welcome' ),
			'time'    => Clean::flag( $in, 'time', true ),
			'numbers' => Clean::flag( $in, 'numbers', true ),
			'letters' => Clean::flag( $in, 'letters', true ),
			'onward'  => Clean::flag( $in, 'onward', true ),
			'side'    => Cleaner::choice( Cleaner::at( $in, 'side' ), array( 'none', 'start', 'end', 'behind' ) ),
			'picture' => self::id( $in, 'picture' ),
			'color'   => Clean::color( $in, 'color' ),
			'shade'   => Clean::number( $in, 'shade', 40, 0, 90 ),
		);
	}

	/** What opens over or beside the page. */
	private static function layer( array $in ) {
		$way = Cleaner::choice( Cleaner::at( $in, 'way' ), self::WAYS );
		return array(
			'way'         => $way,
			'place'       => Cleaner::choice( Cleaner::at( $in, 'place' ), isset( self::PLACES[ $way ] ) ? self::PLACES[ $way ] : array( '' ) ),
			'size'        => Cleaner::choice( Cleaner::at( $in, 'size', 'm' ), array( 'm', 's', 'l' ) ),
			'enter'       => Cleaner::choice( Cleaner::at( $in, 'enter' ), array( 'rise', 'fade', 'zoom', 'none' ) ),
			'veil'        => Clean::flag( $in, 'veil', true ),
			'outside'     => Clean::flag( $in, 'outside', true ),
			'picture'     => self::id( $in, 'picture' ),
			'side'        => Cleaner::choice( Cleaner::at( $in, 'side' ), array( 'start', 'end', 'top' ) ),
			'button'      => Clean::flag( $in, 'button' ),
			'button_at'   => Cleaner::choice( Cleaner::at( $in, 'button_at' ), array( 'corner-end', 'corner-start', 'edge-end', 'edge-start' ) ),
			'button_icon' => \Liberonda\Forms\Schema::icon( Cleaner::at( $in, 'button_icon' ) ),
		);
	}

	/** What makes it open: a click on a part of the page, or by itself at the first thing that happens. */
	private static function opens( array $in ) {
		return array(
			'click'      => Clean::flag( $in, 'click' ),
			'click_what' => Clean::line( $in, 'click_what' ),
			'after'      => Clean::flag( $in, 'after' ),
			'seconds'    => Clean::number( $in, 'seconds', 8, 0, 3600 ),
			'scroll'     => Clean::flag( $in, 'scroll' ),
			'percent'    => Clean::number( $in, 'percent', 50, 1, 100 ),
			'leave'      => Clean::flag( $in, 'leave' ),
			'idle'       => Clean::flag( $in, 'idle' ),
			'idle_for'   => Clean::number( $in, 'idle_for', 30, 5, 3600 ),
			'seen'       => Clean::flag( $in, 'seen' ),
			'seen_what'  => Clean::line( $in, 'seen_what' ),
			'phone'      => Cleaner::choice( Cleaner::at( $in, 'phone' ), array( 'gentle', 'same', 'never' ) ),
		);
	}

	/** On which pages. */
	private static function where( array $in ) {
		return array(
			'pages' => Cleaner::choice( Cleaner::at( $in, 'pages' ), array( 'links', 'all', 'some' ) ),
			'only'  => self::places( $in, 'only' ),
			'not'   => self::places( $in, 'not' ),
		);
	}

	/** Rows that name pages; one without a value names nothing and is kept, half written, for the editor. */
	private static function places( array $in, $key ) {
		$out = array();
		foreach ( Clean::rows( $in, $key, 50 ) as $row ) {
			$kind  = Cleaner::choice( Cleaner::at( $row, 'kind' ), array( 'address', 'post', 'type', 'term', 'front' ) );
			$value = Clean::line( $row, 'value', 300 );
			if ( in_array( $kind, array( 'post', 'term' ), true ) ) {
				$value = (string) max( 0, (int) Cleaner::whole( $value ) );
			}
			$out[] = array(
				'kind'  => $kind,
				'value' => 'front' === $kind || '0' === $value ? '' : ( 'type' === $kind ? sanitize_key( $value ) : $value ),
			);
		}
		return $out;
	}

	/** To whom. */
	private static function who( array $in ) {
		$from = array();
		foreach ( Clean::rows( $in, 'from', 20 ) as $row ) {
			$from[] = array(
				'kind'  => Cleaner::choice( Cleaner::at( $row, 'kind' ), array( 'site', 'utm_source', 'utm_medium', 'utm_campaign' ) ),
				'value' => Clean::line( $row, 'value' ),
			);
		}
		return array(
			'devices' => array_values( array_intersect( array( 'desktop', 'tablet', 'phone' ), (array) Cleaner::at( $in, 'devices', array( 'desktop', 'tablet', 'phone' ) ) ) ),
			'people'  => Cleaner::choice( Cleaner::at( $in, 'people' ), array( 'all', 'out', 'in' ) ),
			'from'    => $from,
		);
	}

	/** When it stays closed. */
	private static function stops( array $in ) {
		return array(
			'sent'   => Clean::flag( $in, 'sent', true ),
			'closed' => Clean::number( $in, 'closed', 3, 0, 100 ),
			'again'  => Cleaner::choice( Cleaner::at( $in, 'again' ), array( 'days', 'visit', 'always' ) ),
			'days'   => Clean::number( $in, 'days', 7, 1, 365 ),
			'from'   => self::moment( $in, 'from' ),
			'until'  => self::moment( $in, 'until' ),
		);
	}

	private static function id( array $in, $key ) {
		return max( 0, (int) Cleaner::whole( Cleaner::at( $in, $key, 0 ) ) );
	}

	/** A day, or a day and an hour, of the site. */
	private static function moment( array $in, $key ) {
		$value = str_replace( 'T', ' ', Clean::line( $in, $key ) );
		return preg_match( '/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2})?$/D', $value ) ? $value : '';
	}

	/**
	 * Texts visitors can meet, for the translators: those of a way that is off are not asked for.
	 *
	 * @param array $part Clean group.
	 * @return array Key => text.
	 */
	public static function texts( array $part ): array {
		$keys = array();
		if ( 'one' === $part['mode'] && $part['one']['welcome'] ) {
			array_push( $keys, 'welcome_title', 'welcome_message', 'welcome_button' );
		}
		if ( $part['review'] ) {
			array_push( $keys, 'review_title', 'review_message' );
		}
		if ( 'none' !== $part['layer']['way'] ) {
			array_push( $keys, 'layer_title', 'layer_message', 'button_text' );
		}
		return array_filter( array_intersect_key( $part, array_flip( $keys ) ), 'strlen' );
	}

	/**
	 * The group of a document; the usual values when it has none.
	 *
	 * @param array $doc Document.
	 * @return array
	 */
	public static function of( array $doc ): array {
		$part = isset( $doc['settings']['display'] ) ? $doc['settings']['display'] : null;
		return is_array( $part ) && isset( $part['layer'], $part['stops'] ) ? $part : self::clean( (array) $part );
	}
}
