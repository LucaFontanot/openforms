<?php
/**
 * Stars, hearts, thumbs or faces.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Formula;
use Liberonda\Forms\Icons;

defined( 'ABSPATH' ) || exit;

/**
 * How much somebody likes something.
 */
class Rating extends Points {

	const FACES = array( 'angry', 'frown', 'meh', 'smile', 'laugh' );

	/** Type key. */
	public function type(): string {
		return 'rating';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Rating', 'liberonda-forms' );
	}

	/** Extra settings. */
	public function settings(): array {
		$counted = array( 'symbol' => array( 'star', 'heart', 'thumb', 'icon' ) );

		return array(
			array(
				'key'     => 'symbol',
				'type'    => 'select',
				'label'   => __( 'Symbol', 'liberonda-forms' ),
				'choices' => array(
					'star'   => __( 'Stars', 'liberonda-forms' ),
					'heart'  => __( 'Hearts', 'liberonda-forms' ),
					'thumb'  => __( 'Thumbs', 'liberonda-forms' ),
					'thumbs' => __( 'Thumb up or down', 'liberonda-forms' ),
					'faces'  => __( 'Faces', 'liberonda-forms' ),
					'icon'   => __( 'Another icon', 'liberonda-forms' ),
				),
				'default' => 'star',
				'group'   => 'content',
			),
			array( 'key' => 'symbol_icon', 'type' => 'icon', 'label' => __( 'Icon', 'liberonda-forms' ), 'default' => 'flame', 'group' => 'content', 'show_if' => array( 'symbol' => 'icon' ) ),
			array( 'key' => 'points', 'type' => 'number', 'label' => __( 'How many', 'liberonda-forms' ), 'help' => __( 'From 3 to 10. Faces are always five.', 'liberonda-forms' ), 'default' => 5, 'min' => 3, 'max' => 10, 'group' => 'content', 'show_if' => $counted ),
			array( 'key' => 'half', 'type' => 'toggle', 'label' => __( 'Allow halves', 'liberonda-forms' ), 'default' => false, 'group' => 'content', 'show_if' => $counted ),
			array( 'key' => 'point_names', 'type' => 'textarea', 'label' => __( 'Names of the points', 'liberonda-forms' ), 'help' => __( 'One on each line, the lowest first. The name of the chosen point is shown.', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'content' ),
			array(
				'key'     => 'symbol_size',
				'type'    => 'select',
				'label'   => __( 'Size', 'liberonda-forms' ),
				'choices' => array(
					'small'  => __( 'Small', 'liberonda-forms' ),
					'medium' => __( 'Medium', 'liberonda-forms' ),
					'large'  => __( 'Large', 'liberonda-forms' ),
				),
				'default' => 'medium',
				'group'   => 'look',
			),
			array( 'key' => 'symbol_color', 'type' => 'color', 'label' => __( 'Colour', 'liberonda-forms' ), 'default' => '', 'group' => 'look' ),
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field                 = parent::sanitize_config( $field );
		$field['points']       = is_int( $field['points'] ) ? max( 3, min( 10, $field['points'] ) ) : $field['points'];
		$field['symbol_icon']  = \Liberonda\Forms\Schema::icon( $field['symbol_icon'] );
		$field['symbol_color'] = (string) sanitize_hex_color( $field['symbol_color'] );

		return $field;
	}

	/** How many symbols. */
	private function count( array $field ): int {
		if ( 'faces' === $field['symbol'] ) {
			return 5;
		}

		return max( 3, min( 10, $this->number_setting( $field, 'points', 5 ) ) );
	}

	/** Whether halves are offered. */
	private static function halves( array $field ): bool {
		return $field['half'] && ! in_array( $field['symbol'], array( 'thumbs', 'faces' ), true );
	}

	/**
	 * The points and their names.
	 *
	 * @param array $field Field.
	 */
	protected function points( array $field ): array {
		$names = self::lines( $field['point_names'] );
		if ( 'thumbs' === $field['symbol'] ) {
			return array(
				'0' => ! empty( $names[0] ) ? $names[0] : __( 'I do not like it', 'liberonda-forms' ),
				'1' => ! empty( $names[1] ) ? $names[1] : __( 'I like it', 'liberonda-forms' ),
			);
		}
		$count  = $this->count( $field );
		$points = array();
		$step   = self::halves( $field ) ? 0.5 : 1;
		for ( $n = $step; $n <= $count; $n += $step ) {
			$key            = Formula::decimal( $n, 1, true );
			$name           = (float) (int) $n === (float) $n && ! empty( $names[ (int) $n - 1 ] ) ? $names[ (int) $n - 1 ] : '';
			$points[ $key ] = $name;
		}

		return $points;
	}

	/** "3 of 5", with the name of the point. */
	private function said_as( array $field, $key, $name, $lang ): string {
		if ( 'thumbs' === $field['symbol'] ) {
			return $name;
		}
		/* translators: 1: points given, 2: most points. */
		$text = sprintf( __( '%1$s of %2$s', 'liberonda-forms' ), Number::show( (string) $key, $lang ), $this->count( $field ) );

		return '' === $name ? $text : $name . ' (' . $text . ')';
	}

	/**
	 * The control. Each symbol is drawn twice, empty and full; the style sheet shows how much of
	 * the full one is seen.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$symbols = array(
			'star'  => 'star',
			'heart' => 'heart',
			'thumb' => 'thumbs-up',
			'icon'  => Icons::has( $field['symbol_icon'] ) ? $field['symbol_icon'] : 'star',
		);
		$points  = $this->points( $field );
		$single  = ! isset( $symbols[ $field['symbol'] ] );
		$html    = '';
		$first   = true;
		$groups  = array();
		foreach ( $points as $key => $name ) {
			$groups[ (int) ceil( (float) $key ) ][ (string) $key ] = $name;
		}
		foreach ( $groups as $n => $inside ) {
			$inputs = '';
			foreach ( $inside as $key => $name ) {
				$key     = (string) $key;
				$say     = $this->said_as( $field, $key, $name, $ctx['lang'] );
				$inputs .= '<label class="lbf-mark-pick' . ( false !== strpos( $key, '.' ) ? ' lbf-mark-half' : '' ) . '" title="' . esc_attr( $say ) . '">' . $this->point( $field, $key, $value, $ctx, $first, $say ) . '</label>';
				$first   = false;
			}
			if ( 'thumbs' === $field['symbol'] ) {
				$icon = $n ? 'thumbs-up' : 'thumbs-down';
			} else {
				$icon = $single ? self::FACES[ $n - 1 ] : $symbols[ $field['symbol'] ];
			}
			$html .= '<span class="lbf-mark">' . Icons::svg( $icon, array( 'class' => 'lbf-mark-empty' ) ) . ( $single ? '' : Icons::svg( $icon, array( 'class' => 'lbf-mark-full' ) ) ) . $inputs . '</span>';
		}
		$color = $field['symbol_color'] ? ' style="--lbf-mark:' . esc_attr( $field['symbol_color'] ) . '"' : '';

		return '<span class="lbf-rating lbf-rating-' . esc_attr( $field['symbol_size'] ) . ( $single ? ' lbf-rating-one' : '' ) . '" data-lbf-rating' . $color . '><span class="lbf-marks">' . $html . '</span>'
			. ( '' === trim( $field['point_names'] ) && 'thumbs' !== $field['symbol'] ? '' : '<span class="lbf-mark-name" aria-hidden="true"></span>' ) . '</span>';
	}

	/**
	 * The names for the script.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		return array( 'data' => array( 'names' => (object) array_filter( $this->points( $field ), 'strlen' ) ) );
	}

	/**
	 * In words.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		$points = $this->points( $field );

		return is_scalar( $value ) && isset( $points[ (string) $value ] ) ? $this->said_as( $field, $value, $points[ (string) $value ], $lang ) : ( is_scalar( $value ) ? (string) $value : '' );
	}
}
