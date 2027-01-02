<?php
/**
 * An entry with made-up answers, to look at an e-mail before anybody has written.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing of it is stored.
 */
class Mail_Sample {

	/**
	 * @param array  $doc  Clean form.
	 * @param int    $form Form id.
	 * @param string $lang Locale.
	 * @return array Entry as Entries::get() gives it.
	 */
	public static function entry( array $doc, $form, $lang ) {
		$data = array();
		foreach ( $doc['fields'] as $field ) {
			$type = Fields::get( $field['type'] );
			if ( $type && $type->is_input() ) {
				$data[ $field['key'] ] = self::value( $field, $type );
			}
		}
		// The sums are those of the answers above, as a visitor would see them.
		$data = array_filter( Calculations::resolve( $doc, $data )[0], array( self::class, 'given' ) );
		return array(
			'id'         => 1024,
			'form_id'    => (int) $form,
			'version'    => 0,
			'status'     => 'new',
			'lang'       => $lang,
			'user_id'    => 0,
			'source_url' => home_url( '/' ),
			'created_at' => current_time( 'mysql', true ),
			'data'       => $data,
			'meta'       => array(),
		);
	}

	/** A calculation without a result says nothing, as in a real message. */
	private static function given( $value ) {
		return '' !== $value && array() !== $value;
	}

	private static function value( array $field, $type ) {
		$made = self::made( $field, $type );
		if ( null !== $made ) {
			return $made;
		}
		$soon   = time() + 9 * DAY_IN_SECONDS;
		$parts  = array(
			'first' => 'Maria',
			'last'  => 'Rossi',
		);
		$fixed  = array(
			'email'     => 'maria.rossi@example.com',
			'phone'     => '+393331234567',
			'name'      => $parts,
			'url'       => 'https://www.example.com/',
			'date'      => gmdate( 'Y-m-d', $soon ),
			'time'      => '15:30',
			'daterange' => array(
				'from' => gmdate( 'Y-m-d', $soon ),
				'to'   => gmdate( 'Y-m-d', $soon + 4 * DAY_IN_SECONDS ),
			),
			'address'   => array(
				'line1'    => 'Via Garibaldi 12',
				'city'     => 'Torino',
				'postcode' => '10122',
				'country'  => 'IT',
			),
			'country'   => 'IT',
			'state'     => 'TO',
			'postcode'  => '10122',
			'yesno'     => 'yes',
			'privacy'   => '1',
			'terms'     => '1',
			'username'  => 'maria.rossi',
			'password'  => 'set',
			'textarea'  => __( "Hello, I would like to know more about your services.\nCan you call me one of these days?", 'liberonda-forms' ),
		);
		$values = self::options( $field );
		if ( $values ) {
			if ( ! in_array( $field['type'], array( 'checkboxes', 'multiselect' ), true ) ) {
				return $values[0];
			}
			$most = (int) $type->number_setting( $field, 'max_choices', 0 );
			$many = max( 2, (int) $type->number_setting( $field, 'min_choices', 0 ) );
			return array_slice( $values, 0, $most > 0 ? min( $most, $many ) : $many );
		}
		if ( isset( $fixed[ $field['type'] ] ) ) {
			return $fixed[ $field['type'] ];
		}
		return 'hidden' === $field['type'] && ! empty( $field['default'] ) && is_string( $field['default'] ) ? $field['default'] : __( 'Sample answer', 'liberonda-forms' );
	}

	/** Answers that depend on the limits and choices of the field, as they are stored. Null for the other types. */
	private static function made( array $field, $type ) {
		switch ( $field['type'] ) {
			case 'number':
				return self::near( $field, $type, 3 );
			case 'currency':
				return self::near( $field, $type, 120 );
			case 'quantity':
				return self::near( $field, $type, 2, 0 );
			case 'product':
				return 'once' === $field['sold'] ? '1' : self::near( $field, $type, 2, 0 );
			case 'slider':
				return $type->parse( self::along( $field, $type, 0.6 ), $field );
			case 'range':
				return $type->parse(
					array(
						'from' => self::along( $field, $type, 0.2 ),
						'to'   => self::along( $field, $type, 0.7 ),
					),
					$field
				);
			case 'scale':
				$min = min( 1, (int) $type->number_setting( $field, 'min', 0 ) );
				$max = max( $min + 1, min( 20, (int) $type->number_setting( $field, 'max', 10 ) ) );
				return (string) (int) round( $min + ( $max - $min ) * 0.8 );
			case 'rating':
				return 'thumbs' === $field['symbol'] ? '1' : (string) (int) round( 0.8 * ( 'faces' === $field['symbol'] ? 5 : self::points( $field, $type ) ) );
			case 'matrix':
				return self::matrix( $field, $type );
			case 'ranking':
				return self::options( $field );
			case 'color':
				// The first swatch, because a field may accept nothing else.
				return $type->parse( preg_match( '/^\s*(#[0-9a-f]{6}|#[0-9a-f]{3})\b/im', $field['swatches'], $m ) ? $m[1] : '#1d4ed8', $field );
			case 'toggle':
				return '1';
			case 'repeater':
				return self::rows( $field );
			case 'serial':
				return self::serial( $field, $type );
			case 'file':
				return self::files( $field, $type );
			case 'signature':
				return 'type' === $field['sign_with'] ? 'Maria Rossi' : md5( $field['key'] ) . '/signature.png';
			case 'calculation':
				return '';
			case 'payment':
				return array(
					'amount'   => '49.00',
					'code'     => '',
					'repeat'   => '',
					'provider' => '',
				);
		}
		return null;
	}

	/** Two rows, or as many as are needed at least. */
	private static function rows( array $field ) {
		$row = array();
		foreach ( Repeater\Rows::fields( $field ) as $inner ) {
			$type = Fields::get( $inner['type'] );
			if ( $type && $type->is_input() ) {
				$row[ $inner['key'] ] = self::value( $inner, $type );
			}
		}
		list( $least, $most ) = Repeater\Rows::bounds( array( 'rows_from' => '' ) + $field );
		return array_fill( 0, max( 1, min( $most, max( 2, $least ) ) ), $row );
	}

	/** The values that can be chosen, those of the site included. */
	private static function options( array $field ) {
		$options = empty( $field['choices_from'] ) ? ( isset( $field['options'] ) ? (array) $field['options'] : array() ) : Fields\Option_Sources::options( $field );
		return array_values( array_filter( array_map( 'strval', array_column( $options, 'value' ) ), 'strlen' ) );
	}

	/** The number closest to a wanted one that the limits and the step allow. */
	private static function near( array $field, $type, $wanted, $least = null ) {
		$min  = $type->number_setting( $field, 'min', $least );
		$max  = $type->number_setting( $field, 'max' );
		$step = (float) $type->number_setting( $field, 'step', 0 );
		$base = null === $min ? 0.0 : (float) $min;
		$last = null === $max ? null : (float) $max;
		$n    = max( (float) $wanted, $base );
		$n    = null === $last ? $n : min( $n, max( $base, $last ) );
		if ( $step > 0 ) {
			$n = $base + ceil( ( $n - $base ) / $step - 1e-9 ) * $step;
			$n = null !== $last && $n > $last ? $n - $step : $n;
		}
		return Formula::decimal( $n, (int) $type->number_setting( $field, 'decimals', 'currency' === $field['type'] ? 2 : 0 ) );
	}

	/** A stop of a slider, at a share of the line. */
	private static function along( array $field, $type, $share ) {
		$min  = (float) $type->number_setting( $field, 'min', 0 );
		$max  = (float) $type->number_setting( $field, 'max', $min + 100 );
		$step = (float) $type->number_setting( $field, 'step', 1 );
		$n    = $max > $min && $step > 0 ? $min + floor( ( $max - $min ) * $share / $step + 1e-9 ) * $step : $min;
		return Formula::decimal( $n, 6 );
	}

	/** A number as the field writes it; asking the field for the next one would use it up. */
	private static function serial( array $field, $type ) {
		$fill = array(
			'{year}'  => wp_date( 'Y' ),
			'{month}' => wp_date( 'm' ),
		);
		$n    = max( 1, (int) $type->number_setting( $field, 'start_at', 1 ) ) + 41;
		return strtr( $field['prefix'], $fill ) . str_pad( (string) $n, max( 1, min( 12, (int) $type->number_setting( $field, 'padding', 5 ) ) ), '0', STR_PAD_LEFT ) . strtr( $field['suffix'], $fill );
	}

	private static function points( array $field, $type ) {
		return max( 3, min( 10, (int) $type->number_setting( $field, 'points', 5 ) ) );
	}

	/** Every row answered, not all in the same way. */
	private static function matrix( array $field, $type ) {
		$columns = 'rating' === $field['row_answer'] ? array_map( 'strval', range( self::points( $field, $type ), 2 ) ) : self::options( $field );
		$out     = array();
		foreach ( $columns ? array_values( $field['matrix_rows'] ) : array() as $i => $row ) {
			$picked               = $columns[ $i % count( $columns ) ];
			$out[ $row['value'] ] = 'many' === $field['row_answer'] ? array( $picked ) : $picked;
		}
		return $out;
	}

	/** Names of files the field accepts. Nothing is on the disk, so they are shown without a link. */
	private static function files( array $field, $type ) {
		$allowed = Upload_Rules::extensions( $field );
		$usual   = array_values( array_intersect( array( 'pdf', 'jpg', 'docx', 'png' ), $allowed ) );
		$ending  = $usual ? $usual[0] : ( $allowed ? $allowed[0] : 'pdf' );
		$out     = array();
		$count   = max( 1, min( $type->most( $field ), (int) $type->number_setting( $field, 'min_files', 0 ) ) );
		for ( $n = 1; $n <= $count; $n++ ) {
			$out[] = md5( $field['key'] . $n ) . '/' . ( in_array( $ending, array( 'jpg', 'png' ), true ) ? 'photo' : 'document' ) . ( $n > 1 ? '-' . $n : '' ) . '.' . $ending;
		}
		return $out;
	}
}
