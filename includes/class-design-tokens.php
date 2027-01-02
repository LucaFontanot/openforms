<?php
/**
 * The table of everything that can be styled.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * One table for the engine, the panel, the blocks and the assistants. A new row needs a rule in
 * src/public/design and nothing else.
 */
class Design_Tokens {

	/** Ready shadows: CSS => name. */
	private static function shadows() {
		return array(
			'none'                                   => __( 'None', 'liberonda-forms' ),
			'0 1px 2px rgba(15,23,42,0.12)'          => __( 'Thin', 'liberonda-forms' ),
			'0 4px 12px rgba(15,23,42,0.12)'         => __( 'Soft', 'liberonda-forms' ),
			'0 12px 32px rgba(15,23,42,0.16)'        => __( 'Wide', 'liberonda-forms' ),
			'0 24px 64px rgba(15,23,42,0.24)'        => __( 'Deep', 'liberonda-forms' ),
			'inset 0 1px 3px rgba(15,23,42,0.18)'    => __( 'Pressed in', 'liberonda-forms' ),
			'4px 4px 0 #111111'                      => __( 'Hard edge', 'liberonda-forms' ),
		);
	}

	private static function weights() {
		return array(
			'300' => _x( 'Light', 'weight of the letters', 'liberonda-forms' ),
			'400' => __( 'Regular', 'liberonda-forms' ),
			'500' => __( 'Medium', 'liberonda-forms' ),
			'600' => __( 'Semibold', 'liberonda-forms' ),
			'700' => __( 'Bold', 'liberonda-forms' ),
			'800' => __( 'Extra bold', 'liberonda-forms' ),
			'900' => __( 'Black', 'liberonda-forms' ),
		);
	}

	private static function cases() {
		return array(
			'none'       => __( 'As written', 'liberonda-forms' ),
			'uppercase'  => __( 'Capitals', 'liberonda-forms' ),
			'capitalize' => __( 'First letters', 'liberonda-forms' ),
		);
	}

	/**
	 * The table.
	 *
	 * @return array[] Each with key, group, label, type (color, length, number, choice, font, shadow,
	 *                 image, icon, text), min, max, step, unit, choices (value => label), scope
	 *                 (both: form and single field, form: only the form), placeholder (what shows
	 *                 when it is not set), from (key whose value is used when this one is not set).
	 */
	public static function all(): array {
		$rows = array(
			// Form.
			array( 'accent', 'form', __( 'Main colour', 'liberonda-forms' ), 'color' ),
			array( 'text', 'form', __( 'Text colour', 'liberonda-forms' ), 'color' ),
			array( 'font', 'form', __( 'Font', 'liberonda-forms' ), 'font' ),
			array( 'font_size', 'form', __( 'Text size', 'liberonda-forms' ), 'length', 'min' => 10, 'max' => 32, 'placeholder' => '16px' ),
			array( 'line_height', 'form', __( 'Line height', 'liberonda-forms' ), 'number', 'min' => 1, 'max' => 2.5, 'step' => 0.05, 'placeholder' => '1.5' ),
			array( 'max_width', 'form', __( 'Widest', 'liberonda-forms' ), 'length', 'min' => 240, 'max' => 1600, 'step' => 10, 'scope' => 'form', 'placeholder' => '100%' ),
			array( 'align', 'form', __( 'Position on the page', 'liberonda-forms' ), 'choice', 'choices' => array( 'start' => __( 'Start', 'liberonda-forms' ), 'center' => __( 'Centre', 'liberonda-forms' ), 'end' => __( 'End', 'liberonda-forms' ) ), 'scope' => 'form', 'placeholder' => 'start' ),
			array( 'padding', 'form', __( 'Space around the fields', 'liberonda-forms' ), 'length', 'max' => 120, 'scope' => 'form' ),
			array( 'row_gap', 'form', __( 'Space between rows', 'liberonda-forms' ), 'length', 'max' => 80, 'scope' => 'form', 'from' => 'gap' ),
			array( 'column_gap', 'form', __( 'Space between columns', 'liberonda-forms' ), 'length', 'max' => 80, 'scope' => 'form', 'from' => 'gap' ),
			array( 'gap', 'form', __( 'Space between fields', 'liberonda-forms' ), 'length', 'max' => 80, 'scope' => 'form', 'placeholder' => '20px' ),
			array( 'scheme', 'form', __( 'Light or dark', 'liberonda-forms' ), 'choice', 'choices' => array( 'auto' => __( 'As the page', 'liberonda-forms' ), 'light' => __( 'Light', 'liberonda-forms' ), 'dark' => __( 'Dark', 'liberonda-forms' ) ), 'scope' => 'form', 'placeholder' => 'auto' ),
			array( 'background', 'form', __( 'Background', 'liberonda-forms' ), 'color', 'scope' => 'form' ),
			array( 'background_gradient', 'form', __( 'Second colour of the background', 'liberonda-forms' ), 'color', 'scope' => 'form' ),
			array( 'gradient_angle', 'form', __( 'Direction of the two colours', 'liberonda-forms' ), 'number', 'max' => 360, 'step' => 5, 'unit' => 'deg', 'scope' => 'form', 'placeholder' => '135' ),
			array( 'background_image', 'form', __( 'Background picture', 'liberonda-forms' ), 'image', 'scope' => 'form' ),
			array( 'background_size', 'form', __( 'Size of the picture', 'liberonda-forms' ), 'choice', 'choices' => array( 'cover' => __( 'Fill', 'liberonda-forms' ), 'contain' => __( 'Whole picture', 'liberonda-forms' ), 'auto' => __( 'Repeat', 'liberonda-forms' ) ), 'scope' => 'form', 'placeholder' => 'cover' ),
			array( 'background_position', 'form', __( 'Position of the picture', 'liberonda-forms' ), 'choice', 'choices' => array( 'center' => __( 'Centre', 'liberonda-forms' ), 'top' => __( 'Top', 'liberonda-forms' ), 'bottom' => __( 'Bottom', 'liberonda-forms' ), 'left' => __( 'Left', 'liberonda-forms' ), 'right' => __( 'Right', 'liberonda-forms' ) ), 'scope' => 'form', 'placeholder' => 'center' ),
			array( 'overlay', 'form', __( 'Colour over the picture', 'liberonda-forms' ), 'color', 'scope' => 'form' ),
			array( 'overlay_opacity', 'form', __( 'Strength of that colour', 'liberonda-forms' ), 'number', 'max' => 100, 'step' => 5, 'unit' => '%', 'scope' => 'form', 'placeholder' => '50' ),
			array( 'backdrop_blur', 'form', __( 'Blur what is behind', 'liberonda-forms' ), 'length', 'max' => 40, 'scope' => 'form' ),
			array( 'form_border', 'form', __( 'Border of the form', 'liberonda-forms' ), 'color', 'scope' => 'form' ),
			array( 'form_border_width', 'form', __( 'Border thickness', 'liberonda-forms' ), 'length', 'max' => 12, 'scope' => 'form' ),
			array( 'form_radius', 'form', __( 'Round corners', 'liberonda-forms' ), 'length', 'max' => 60, 'scope' => 'form', 'from' => 'radius' ),
			array( 'form_shadow', 'form', __( 'Shadow', 'liberonda-forms' ), 'shadow', 'scope' => 'form' ),
			array( 'animation', 'form', __( 'How the form appears', 'liberonda-forms' ), 'choice', 'choices' => array( 'none' => __( 'At once', 'liberonda-forms' ), 'fade' => __( 'Fading in', 'liberonda-forms' ), 'slide' => __( 'Sliding up', 'liberonda-forms' ) ), 'scope' => 'form', 'placeholder' => 'none' ),

			// Labels.
			array( 'label_color', 'label', __( 'Colour', 'liberonda-forms' ), 'color', 'from' => 'text' ),
			array( 'label_font', 'label', __( 'Font', 'liberonda-forms' ), 'font', 'from' => 'font' ),
			array( 'label_size', 'label', __( 'Size', 'liberonda-forms' ), 'length', 'min' => 10, 'max' => 32, 'from' => 'font_size' ),
			array( 'label_weight', 'label', __( 'Weight', 'liberonda-forms' ), 'choice', 'choices' => self::weights(), 'placeholder' => '600' ),
			array( 'label_case', 'label', __( 'Letters', 'liberonda-forms' ), 'choice', 'choices' => self::cases(), 'placeholder' => 'none' ),
			array( 'label_spacing', 'label', __( 'Space between letters', 'liberonda-forms' ), 'length', 'min' => -2, 'max' => 6, 'step' => 0.1 ),
			array( 'label_gap', 'label', __( 'Distance from the box', 'liberonda-forms' ), 'length', 'max' => 32, 'placeholder' => '6px' ),
			array( 'label_float', 'label', __( 'Label that moves up while typing', 'liberonda-forms' ), 'choice', 'choices' => array( 'none' => __( 'No', 'liberonda-forms' ), 'inside' => __( 'Inside the box', 'liberonda-forms' ), 'border' => __( 'On the border', 'liberonda-forms' ) ), 'placeholder' => 'none' ),
			array( 'required_color', 'label', __( 'Mark of required fields', 'liberonda-forms' ), 'color', 'from' => 'error' ),

			// Help.
			array( 'help_color', 'help', __( 'Colour', 'liberonda-forms' ), 'color', 'from' => 'text' ),
			array( 'help_size', 'help', __( 'Size', 'liberonda-forms' ), 'length', 'min' => 10, 'max' => 24, 'placeholder' => '14px' ),
			array( 'help_style', 'help', __( 'Slant', 'liberonda-forms' ), 'choice', 'choices' => array( 'normal' => __( 'Upright', 'liberonda-forms' ), 'italic' => __( 'Italic', 'liberonda-forms' ) ), 'placeholder' => 'normal' ),
			array( 'tooltip_background', 'help', __( 'Tooltip background', 'liberonda-forms' ), 'color' ),
			array( 'tooltip_text', 'help', __( 'Tooltip text', 'liberonda-forms' ), 'color' ),

			// Boxes.
			array( 'field_variant', 'box', __( 'Style of the boxes', 'liberonda-forms' ), 'choice', 'choices' => array( 'outlined' => __( 'Outlined', 'liberonda-forms' ), 'filled' => __( 'Filled', 'liberonda-forms' ), 'underlined' => __( 'Underlined', 'liberonda-forms' ), 'material' => __( 'Material, with a moving label', 'liberonda-forms' ) ), 'placeholder' => 'outlined' ),
			array( 'field_background', 'box', __( 'Background', 'liberonda-forms' ), 'color' ),
			array( 'field_text', 'box', __( 'Text', 'liberonda-forms' ), 'color', 'from' => 'text' ),
			array( 'placeholder_color', 'box', __( 'Example text', 'liberonda-forms' ), 'color', 'from' => 'field_text' ),
			array( 'border', 'box', __( 'Border', 'liberonda-forms' ), 'color' ),
			array( 'border_width', 'box', __( 'Border thickness', 'liberonda-forms' ), 'length', 'max' => 10, 'placeholder' => '1px' ),
			array( 'border_style', 'box', __( 'Line', 'liberonda-forms' ), 'choice', 'choices' => array( 'solid' => __( 'Solid', 'liberonda-forms' ), 'dashed' => __( 'Dashed', 'liberonda-forms' ), 'dotted' => __( 'Dotted', 'liberonda-forms' ) ), 'placeholder' => 'solid' ),
			array( 'radius', 'box', __( 'Round corners', 'liberonda-forms' ), 'length', 'max' => 40, 'placeholder' => '6px' ),
			array( 'field_padding', 'box', __( 'Space inside', 'liberonda-forms' ), 'length', 'max' => 40 ),
			array( 'field_padding_x', 'box', __( 'Space at the sides', 'liberonda-forms' ), 'length', 'max' => 60, 'from' => 'field_padding' ),
			array( 'field_padding_y', 'box', __( 'Space above and below', 'liberonda-forms' ), 'length', 'max' => 40, 'from' => 'field_padding' ),
			array( 'field_height', 'box', __( 'Height', 'liberonda-forms' ), 'length', 'min' => 28, 'max' => 100, 'placeholder' => '44px' ),
			array( 'field_font', 'box', __( 'Font', 'liberonda-forms' ), 'font', 'from' => 'font' ),
			array( 'field_size', 'box', __( 'Text size', 'liberonda-forms' ), 'length', 'min' => 10, 'max' => 32, 'from' => 'font_size' ),
			array( 'field_shadow', 'box', __( 'Shadow', 'liberonda-forms' ), 'shadow' ),

			// Box in use.
			array( 'focus_border', 'focus', __( 'Border', 'liberonda-forms' ), 'color', 'from' => 'accent' ),
			array( 'focus_ring', 'focus', __( 'Ring', 'liberonda-forms' ), 'color', 'from' => 'accent' ),
			array( 'focus_ring_width', 'focus', __( 'Ring thickness', 'liberonda-forms' ), 'length', 'min' => 2, 'max' => 8, 'placeholder' => '2px' ),
			array( 'focus_background', 'focus', __( 'Background', 'liberonda-forms' ), 'color', 'from' => 'field_background' ),

			// Errors.
			array( 'error', 'error', __( 'Colour', 'liberonda-forms' ), 'color' ),
			array( 'error_background', 'error', __( 'Background of the box', 'liberonda-forms' ), 'color', 'from' => 'field_background' ),
			array( 'error_size', 'error', __( 'Text size', 'liberonda-forms' ), 'length', 'min' => 10, 'max' => 24, 'placeholder' => '14px' ),

			// Choices.
			array( 'choice_variant', 'choice', __( 'Style of the choices', 'liberonda-forms' ), 'choice', 'choices' => array( 'plain' => __( 'Plain', 'liberonda-forms' ), 'boxes' => __( 'Boxes', 'liberonda-forms' ), 'pills' => __( 'Pills', 'liberonda-forms' ), 'cards' => __( 'Cards', 'liberonda-forms' ) ), 'placeholder' => 'plain' ),
			array( 'choice_color', 'choice', __( 'Mark when chosen', 'liberonda-forms' ), 'color', 'from' => 'accent' ),
			array( 'choice_size', 'choice', __( 'Size of the mark', 'liberonda-forms' ), 'length', 'min' => 12, 'max' => 40, 'placeholder' => '18px' ),
			array( 'choice_gap', 'choice', __( 'Space between choices', 'liberonda-forms' ), 'length', 'max' => 40 ),
			array( 'choice_background', 'choice', __( 'Background', 'liberonda-forms' ), 'color', 'from' => 'field_background' ),
			array( 'choice_border', 'choice', __( 'Border', 'liberonda-forms' ), 'color', 'from' => 'border' ),
			array( 'choice_text', 'choice', __( 'Text', 'liberonda-forms' ), 'color', 'from' => 'text' ),
			array( 'choice_checked_background', 'choice', __( 'Background when chosen', 'liberonda-forms' ), 'color' ),
			array( 'choice_checked_text', 'choice', __( 'Text when chosen', 'liberonda-forms' ), 'color', 'from' => 'choice_text' ),

			// Buttons.
			array( 'button_background', 'button', __( 'Background', 'liberonda-forms' ), 'color', 'scope' => 'form', 'from' => 'accent' ),
			array( 'button_gradient', 'button', __( 'Second colour of the background', 'liberonda-forms' ), 'color', 'scope' => 'form' ),
			array( 'button_angle', 'button', __( 'Direction of the two colours', 'liberonda-forms' ), 'number', 'max' => 360, 'step' => 5, 'unit' => 'deg', 'scope' => 'form', 'placeholder' => '90' ),
			array( 'button_text', 'button', __( 'Text', 'liberonda-forms' ), 'color', 'scope' => 'form' ),
			array( 'button_font', 'button', __( 'Font', 'liberonda-forms' ), 'font', 'scope' => 'form', 'from' => 'font' ),
			array( 'button_size', 'button', __( 'Text size', 'liberonda-forms' ), 'length', 'min' => 10, 'max' => 36, 'scope' => 'form', 'from' => 'font_size' ),
			array( 'button_weight', 'button', __( 'Weight', 'liberonda-forms' ), 'choice', 'choices' => self::weights(), 'scope' => 'form' ),
			array( 'button_case', 'button', __( 'Letters', 'liberonda-forms' ), 'choice', 'choices' => self::cases(), 'scope' => 'form', 'placeholder' => 'none' ),
			array( 'button_spacing', 'button', __( 'Space between letters', 'liberonda-forms' ), 'length', 'min' => -2, 'max' => 6, 'step' => 0.1, 'scope' => 'form' ),
			array( 'button_border', 'button', __( 'Border', 'liberonda-forms' ), 'color', 'scope' => 'form', 'from' => 'button_background' ),
			array( 'button_border_width', 'button', __( 'Border thickness', 'liberonda-forms' ), 'length', 'max' => 10, 'scope' => 'form' ),
			array( 'button_radius', 'button', __( 'Round corners', 'liberonda-forms' ), 'length', 'max' => 60, 'scope' => 'form', 'from' => 'radius' ),
			array( 'button_padding_x', 'button', __( 'Space at the sides', 'liberonda-forms' ), 'length', 'max' => 80, 'scope' => 'form' ),
			array( 'button_padding_y', 'button', __( 'Space above and below', 'liberonda-forms' ), 'length', 'max' => 40, 'scope' => 'form' ),
			array( 'button_width', 'button', __( 'Width', 'liberonda-forms' ), 'choice', 'choices' => array( 'auto' => __( 'As wide as its text', 'liberonda-forms' ), 'full' => __( 'Full width', 'liberonda-forms' ) ), 'scope' => 'form', 'placeholder' => 'auto' ),
			array( 'button_align', 'button', __( 'Position', 'liberonda-forms' ), 'choice', 'choices' => array( 'start' => __( 'Start', 'liberonda-forms' ), 'center' => __( 'Centre', 'liberonda-forms' ), 'end' => __( 'End', 'liberonda-forms' ), 'space-between' => __( 'Apart', 'liberonda-forms' ) ), 'scope' => 'form', 'placeholder' => 'start' ),
			array( 'button_shadow', 'button', __( 'Shadow', 'liberonda-forms' ), 'shadow', 'scope' => 'form' ),
			array( 'button_icon', 'button', __( 'Icon of the send button', 'liberonda-forms' ), 'icon', 'scope' => 'form' ),
			array( 'button_icon_position', 'button', __( 'Place of the icon', 'liberonda-forms' ), 'choice', 'choices' => array( 'start' => __( 'Before the text', 'liberonda-forms' ), 'end' => __( 'After the text', 'liberonda-forms' ) ), 'scope' => 'form', 'placeholder' => 'end' ),
			array( 'back_text', 'button', __( 'Text of the Back button', 'liberonda-forms' ), 'color', 'scope' => 'form', 'from' => 'text' ),

			// Buttons under the pointer.
			array( 'button_hover_background', 'button_hover', __( 'Background', 'liberonda-forms' ), 'color', 'scope' => 'form', 'from' => 'button_background' ),
			array( 'button_hover_text', 'button_hover', __( 'Text', 'liberonda-forms' ), 'color', 'scope' => 'form', 'from' => 'button_text' ),
			array( 'button_hover_border', 'button_hover', __( 'Border', 'liberonda-forms' ), 'color', 'scope' => 'form', 'from' => 'button_hover_background' ),
			array( 'button_hover_lift', 'button_hover', __( 'Rise', 'liberonda-forms' ), 'length', 'max' => 12, 'scope' => 'form' ),
			array( 'button_hover_shadow', 'button_hover', __( 'Shadow', 'liberonda-forms' ), 'shadow', 'scope' => 'form', 'from' => 'button_shadow' ),

			// Progress.
			array( 'progress_color', 'progress', __( 'Done', 'liberonda-forms' ), 'color', 'scope' => 'form', 'from' => 'accent' ),
			array( 'progress_track', 'progress', __( 'Still to do', 'liberonda-forms' ), 'color', 'scope' => 'form' ),
			array( 'progress_height', 'progress', __( 'Thickness', 'liberonda-forms' ), 'length', 'min' => 2, 'max' => 32, 'scope' => 'form', 'placeholder' => '8px' ),
			array( 'progress_radius', 'progress', __( 'Round corners', 'liberonda-forms' ), 'length', 'max' => 32, 'scope' => 'form', 'placeholder' => '16px' ),

			// Titles of sections and steps.
			array( 'section_color', 'section', __( 'Colour', 'liberonda-forms' ), 'color', 'scope' => 'form', 'from' => 'text' ),
			array( 'section_font', 'section', __( 'Font', 'liberonda-forms' ), 'font', 'scope' => 'form', 'from' => 'font' ),
			array( 'section_size', 'section', __( 'Size', 'liberonda-forms' ), 'length', 'min' => 12, 'max' => 64, 'scope' => 'form', 'placeholder' => '20px' ),
			array( 'section_weight', 'section', __( 'Weight', 'liberonda-forms' ), 'choice', 'choices' => self::weights(), 'scope' => 'form' ),
			array( 'section_case', 'section', __( 'Letters', 'liberonda-forms' ), 'choice', 'choices' => self::cases(), 'scope' => 'form', 'placeholder' => 'none' ),
			array( 'section_line', 'section', __( 'Line under the title', 'liberonda-forms' ), 'color', 'scope' => 'form' ),

			// Messages.
			array( 'success_background', 'message', __( 'Sent: background', 'liberonda-forms' ), 'color', 'scope' => 'form' ),
			array( 'success_border', 'message', __( 'Sent: border', 'liberonda-forms' ), 'color', 'scope' => 'form', 'from' => 'accent' ),
			array( 'success_text', 'message', __( 'Sent: text', 'liberonda-forms' ), 'color', 'scope' => 'form', 'from' => 'text' ),
			array( 'alert_background', 'message', __( 'Errors: background', 'liberonda-forms' ), 'color', 'scope' => 'form' ),
			array( 'alert_border', 'message', __( 'Errors: border', 'liberonda-forms' ), 'color', 'scope' => 'form', 'from' => 'error' ),
			array( 'alert_text', 'message', __( 'Errors: text', 'liberonda-forms' ), 'color', 'scope' => 'form', 'from' => 'text' ),

			// Icons in the boxes.
			array( 'icon_color', 'icon', __( 'Colour', 'liberonda-forms' ), 'color', 'from' => 'field_text' ),
			array( 'icon_size', 'icon', __( 'Size', 'liberonda-forms' ), 'length', 'min' => 12, 'max' => 40, 'placeholder' => '20px' ),
			array( 'icon_separator', 'icon', __( 'Line beside the icon', 'liberonda-forms' ), 'color' ),
		);
		$out  = array();
		foreach ( $rows as $row ) {
			$type  = $row[3];
			$given = array_diff_key( $row, array( 0, 1, 2, 3 ) );
			$out[] = $given + array(
				'key'         => $row[0],
				'group'       => $row[1],
				'label'       => $row[2],
				'type'        => $type,
				'min'         => 0,
				'max'         => 100,
				'step'        => 1,
				'unit'        => 'length' === $type ? 'px' : '',
				'choices'     => 'shadow' === $type ? self::shadows() : array(),
				'scope'       => 'both',
				'placeholder' => '',
				'from'        => '',
			);
		}
		return $out;
	}

	/**
	 * Key => type, without translating the names.
	 *
	 * @return string[]
	 */
	public static function types(): array {
		static $types = null;
		if ( null === $types ) {
			$types = array_column( self::all(), 'type', 'key' );
		}
		return $types;
	}

	/**
	 * The rows by key. The names are those of the language of the first call: for the engine only.
	 *
	 * @return array[]
	 */
	public static function rows(): array {
		static $rows = null;
		if ( null === $rows ) {
			$rows = array_column( self::all(), null, 'key' );
		}
		return $rows;
	}
}
