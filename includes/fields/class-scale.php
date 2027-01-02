<?php
/**
 * From 0 to 10.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Numbers in a row, as in "how likely are you to recommend us".
 */
class Scale extends Points {

	/** Type key. */
	public function type(): string {
		return 'scale';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Scale from 0 to 10', 'liberonda-forms' );
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'min', 'type' => 'number', 'label' => __( 'From', 'liberonda-forms' ), 'default' => 0, 'min' => 0, 'max' => 1, 'group' => 'limits' ),
			array( 'key' => 'max', 'type' => 'number', 'label' => __( 'To', 'liberonda-forms' ), 'default' => 10, 'min' => 2, 'max' => 20, 'group' => 'limits' ),
			array( 'key' => 'low_label', 'type' => 'text', 'label' => __( 'Words at the low end', 'liberonda-forms' ), 'help' => __( 'For example “Not at all likely”.', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'content' ),
			array( 'key' => 'high_label', 'type' => 'text', 'label' => __( 'Words at the high end', 'liberonda-forms' ), 'help' => __( 'For example “Extremely likely”.', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'content' ),
			array(
				'key'     => 'tones',
				'type'    => 'select',
				'label'   => __( 'Colours', 'liberonda-forms' ),
				'choices' => array(
					'plain'   => __( 'Those of the form', 'liberonda-forms' ),
					'traffic' => __( 'From red to green', 'liberonda-forms' ),
				),
				'default' => 'plain',
				'group'   => 'look',
			),
		);
	}

	/** Lowest and highest. */
	private function bounds( array $field ): array {
		$min = min( 1, $this->number_setting( $field, 'min', 0 ) );

		return array( $min, max( $min + 1, min( 20, $this->number_setting( $field, 'max', 10 ) ) ) );
	}

	/**
	 * Settings that make no scale.
	 *
	 * @param array $field Clean field.
	 */
	public function problems( array $field ): array {
		$out = parent::problems( $field );
		$min = $this->number_setting( $field, 'min', 0 );
		$max = $this->number_setting( $field, 'max', 10 );
		if ( ! $out && ( $min > 1 || $max < 2 || $max > 20 ) ) {
			/* translators: %s: field label. */
			$out['max'] = sprintf( __( 'The scale "%s" must start at 0 or 1 and end between 2 and 20.', 'liberonda-forms' ), Fields::called( $field ) );
		}

		return $out;
	}

	/**
	 * The numbers, the ends with their words.
	 *
	 * @param array $field Field.
	 */
	protected function points( array $field ): array {
		list( $min, $max ) = $this->bounds( $field );
		$points            = array_fill_keys( range( $min, $max ), '' );
		$points[ $min ]    = $field['low_label'];
		$points[ $max ]    = $field['high_label'];

		return $points;
	}

	/**
	 * The control.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		list( $min, $max ) = $this->bounds( $field );
		$html              = '';
		foreach ( $this->points( $field ) as $n => $name ) {
			// Of eleven numbers, the last two are green and the two before yellow, as this question is read everywhere.
			$share = $n / $max;
			$tone  = $share > 0.89 ? 'high' : ( $share > 0.69 ? 'middle' : 'low' );
			$html .= '<label class="lbf-point lbf-box' . ( 'traffic' === $field['tones'] ? ' lbf-tone-' . $tone : '' ) . '">' . $this->point( $field, $n, $value, $ctx, $n === $min, '' === $name ? $n : $n . ', ' . $name ) . '<span aria-hidden="true">' . (int) $n . '</span></label>';
		}
		$ends = '' === $field['low_label'] . $field['high_label'] ? '' : '<span class="lbf-scale-ends" aria-hidden="true"><span>' . esc_html( $field['low_label'] ) . '</span><span>' . esc_html( $field['high_label'] ) . '</span></span>';

		return '<span class="lbf-scale" data-lbf-rating style="--lbf-points:' . ( $max - $min + 1 ) . '"><span class="lbf-scale-points">' . $html . '</span>' . $ends . '</span>';
	}

	/**
	 * "9 / 10".
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return ! is_scalar( $value ) || '' === (string) $value ? '' : $value . ' / ' . $this->bounds( $field )[1];
	}
}
