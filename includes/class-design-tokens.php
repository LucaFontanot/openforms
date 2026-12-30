<?php
/**
 * The table of everything that can be styled.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

/**
 * One table for the engine, the panel, the blocks and the assistants. A new row needs a rule in
 * src/public/design and nothing else.
 */
class Design_Tokens {

	/** Ready shadows: CSS => name. */
	private static function shadows() {
		return array(
			'none'                                   => __( 'None', 'openforms' ),
			'0 1px 2px rgba(15,23,42,0.12)'          => __( 'Thin', 'openforms' ),
			'0 4px 12px rgba(15,23,42,0.12)'         => __( 'Soft', 'openforms' ),
			'0 12px 32px rgba(15,23,42,0.16)'        => __( 'Wide', 'openforms' ),
			'0 24px 64px rgba(15,23,42,0.24)'        => __( 'Deep', 'openforms' ),
			'inset 0 1px 3px rgba(15,23,42,0.18)'    => __( 'Pressed in', 'openforms' ),
			'4px 4px 0 #111111'                      => __( 'Hard edge', 'openforms' ),
		);
	}

	private static function weights() {
		return array(
			'300' => _x( 'Light', 'weight of the letters', 'openforms' ),
			'400' => __( 'Regular', 'openforms' ),
			'500' => __( 'Medium', 'openforms' ),
			'600' => __( 'Semibold', 'openforms' ),
			'700' => __( 'Bold', 'openforms' ),
			'800' => __( 'Extra bold', 'openforms' ),
			'900' => __( 'Black', 'openforms' ),
		);
	}

	private static function cases() {
		return array(
			'none'       => __( 'As written', 'openforms' ),
			'uppercase'  => __( 'Capitals', 'openforms' ),
			'capitalize' => __( 'First letters', 'openforms' ),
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
			array( 'accent', 'form', __( 'Main colour', 'openforms' ), 'color' ),
			array( 'text', 'form', __( 'Text colour', 'openforms' ), 'color' ),
			array( 'font', 'form', __( 'Font', 'openforms' ), 'font' ),
			array( 'font_size', 'form', __( 'Text size', 'openforms' ), 'length', 'min' => 10, 'max' => 32, 'placeholder' => '16px' ),
			array( 'line_height', 'form', __( 'Line height', 'openforms' ), 'number', 'min' => 1, 'max' => 2.5, 'step' => 0.05, 'placeholder' => '1.5' ),
			array( 'max_width', 'form', __( 'Widest', 'openforms' ), 'length', 'min' => 240, 'max' => 1600, 'step' => 10, 'scope' => 'form', 'placeholder' => '100%' ),
			array( 'align', 'form', __( 'Position on the page', 'openforms' ), 'choice', 'choices' => array( 'start' => __( 'Start', 'openforms' ), 'center' => __( 'Centre', 'openforms' ), 'end' => __( 'End', 'openforms' ) ), 'scope' => 'form', 'placeholder' => 'start' ),
			array( 'padding', 'form', __( 'Space around the fields', 'openforms' ), 'length', 'max' => 120, 'scope' => 'form' ),
			array( 'row_gap', 'form', __( 'Space between rows', 'openforms' ), 'length', 'max' => 80, 'scope' => 'form', 'from' => 'gap' ),
			array( 'column_gap', 'form', __( 'Space between columns', 'openforms' ), 'length', 'max' => 80, 'scope' => 'form', 'from' => 'gap' ),
			array( 'gap', 'form', __( 'Space between fields', 'openforms' ), 'length', 'max' => 80, 'scope' => 'form', 'placeholder' => '20px' ),
			array( 'scheme', 'form', __( 'Light or dark', 'openforms' ), 'choice', 'choices' => array( 'auto' => __( 'As the page', 'openforms' ), 'light' => __( 'Light', 'openforms' ), 'dark' => __( 'Dark', 'openforms' ) ), 'scope' => 'form', 'placeholder' => 'auto' ),
			array( 'background', 'form', __( 'Background', 'openforms' ), 'color', 'scope' => 'form' ),
			array( 'background_gradient', 'form', __( 'Second colour of the background', 'openforms' ), 'color', 'scope' => 'form' ),
			array( 'gradient_angle', 'form', __( 'Direction of the two colours', 'openforms' ), 'number', 'max' => 360, 'step' => 5, 'unit' => 'deg', 'scope' => 'form', 'placeholder' => '135' ),
			array( 'background_image', 'form', __( 'Background picture', 'openforms' ), 'image', 'scope' => 'form' ),
			array( 'background_size', 'form', __( 'Size of the picture', 'openforms' ), 'choice', 'choices' => array( 'cover' => __( 'Fill', 'openforms' ), 'contain' => __( 'Whole picture', 'openforms' ), 'auto' => __( 'Repeat', 'openforms' ) ), 'scope' => 'form', 'placeholder' => 'cover' ),
			array( 'background_position', 'form', __( 'Position of the picture', 'openforms' ), 'choice', 'choices' => array( 'center' => __( 'Centre', 'openforms' ), 'top' => __( 'Top', 'openforms' ), 'bottom' => __( 'Bottom', 'openforms' ), 'left' => __( 'Left', 'openforms' ), 'right' => __( 'Right', 'openforms' ) ), 'scope' => 'form', 'placeholder' => 'center' ),
			array( 'overlay', 'form', __( 'Colour over the picture', 'openforms' ), 'color', 'scope' => 'form' ),
			array( 'overlay_opacity', 'form', __( 'Strength of that colour', 'openforms' ), 'number', 'max' => 100, 'step' => 5, 'unit' => '%', 'scope' => 'form', 'placeholder' => '50' ),
			array( 'backdrop_blur', 'form', __( 'Blur what is behind', 'openforms' ), 'length', 'max' => 40, 'scope' => 'form' ),
			array( 'form_border', 'form', __( 'Border of the form', 'openforms' ), 'color', 'scope' => 'form' ),
			array( 'form_border_width', 'form', __( 'Border thickness', 'openforms' ), 'length', 'max' => 12, 'scope' => 'form' ),
			array( 'form_radius', 'form', __( 'Round corners', 'openforms' ), 'length', 'max' => 60, 'scope' => 'form', 'from' => 'radius' ),
			array( 'form_shadow', 'form', __( 'Shadow', 'openforms' ), 'shadow', 'scope' => 'form' ),
			array( 'animation', 'form', __( 'How the form appears', 'openforms' ), 'choice', 'choices' => array( 'none' => __( 'At once', 'openforms' ), 'fade' => __( 'Fading in', 'openforms' ), 'slide' => __( 'Sliding up', 'openforms' ) ), 'scope' => 'form', 'placeholder' => 'none' ),

			// Labels.
			array( 'label_color', 'label', __( 'Colour', 'openforms' ), 'color', 'from' => 'text' ),
			array( 'label_font', 'label', __( 'Font', 'openforms' ), 'font', 'from' => 'font' ),
			array( 'label_size', 'label', __( 'Size', 'openforms' ), 'length', 'min' => 10, 'max' => 32, 'from' => 'font_size' ),
			array( 'label_weight', 'label', __( 'Weight', 'openforms' ), 'choice', 'choices' => self::weights(), 'placeholder' => '600' ),
			array( 'label_case', 'label', __( 'Letters', 'openforms' ), 'choice', 'choices' => self::cases(), 'placeholder' => 'none' ),
			array( 'label_spacing', 'label', __( 'Space between letters', 'openforms' ), 'length', 'min' => -2, 'max' => 6, 'step' => 0.1 ),
			array( 'label_gap', 'label', __( 'Distance from the box', 'openforms' ), 'length', 'max' => 32, 'placeholder' => '6px' ),
			array( 'label_float', 'label', __( 'Label that moves up while typing', 'openforms' ), 'choice', 'choices' => array( 'none' => __( 'No', 'openforms' ), 'inside' => __( 'Inside the box', 'openforms' ), 'border' => __( 'On the border', 'openforms' ) ), 'placeholder' => 'none' ),
			array( 'required_color', 'label', __( 'Mark of required fields', 'openforms' ), 'color', 'from' => 'error' ),

			// Help.
			array( 'help_color', 'help', __( 'Colour', 'openforms' ), 'color', 'from' => 'text' ),
			array( 'help_size', 'help', __( 'Size', 'openforms' ), 'length', 'min' => 10, 'max' => 24, 'placeholder' => '14px' ),
			array( 'help_style', 'help', __( 'Slant', 'openforms' ), 'choice', 'choices' => array( 'normal' => __( 'Upright', 'openforms' ), 'italic' => __( 'Italic', 'openforms' ) ), 'placeholder' => 'normal' ),
			array( 'tooltip_background', 'help', __( 'Tooltip background', 'openforms' ), 'color' ),
			array( 'tooltip_text', 'help', __( 'Tooltip text', 'openforms' ), 'color' ),

			// Boxes.
			array( 'field_variant', 'box', __( 'Style of the boxes', 'openforms' ), 'choice', 'choices' => array( 'outlined' => __( 'Outlined', 'openforms' ), 'filled' => __( 'Filled', 'openforms' ), 'underlined' => __( 'Underlined', 'openforms' ), 'material' => __( 'Material, with a moving label', 'openforms' ) ), 'placeholder' => 'outlined' ),
			array( 'field_background', 'box', __( 'Background', 'openforms' ), 'color' ),
			array( 'field_text', 'box', __( 'Text', 'openforms' ), 'color', 'from' => 'text' ),
			array( 'placeholder_color', 'box', __( 'Example text', 'openforms' ), 'color', 'from' => 'field_text' ),
			array( 'border', 'box', __( 'Border', 'openforms' ), 'color' ),
			array( 'border_width', 'box', __( 'Border thickness', 'openforms' ), 'length', 'max' => 10, 'placeholder' => '1px' ),
			array( 'border_style', 'box', __( 'Line', 'openforms' ), 'choice', 'choices' => array( 'solid' => __( 'Solid', 'openforms' ), 'dashed' => __( 'Dashed', 'openforms' ), 'dotted' => __( 'Dotted', 'openforms' ) ), 'placeholder' => 'solid' ),
			array( 'radius', 'box', __( 'Round corners', 'openforms' ), 'length', 'max' => 40, 'placeholder' => '6px' ),
			array( 'field_padding', 'box', __( 'Space inside', 'openforms' ), 'length', 'max' => 40 ),
			array( 'field_padding_x', 'box', __( 'Space at the sides', 'openforms' ), 'length', 'max' => 60, 'from' => 'field_padding' ),
			array( 'field_padding_y', 'box', __( 'Space above and below', 'openforms' ), 'length', 'max' => 40, 'from' => 'field_padding' ),
			array( 'field_height', 'box', __( 'Height', 'openforms' ), 'length', 'min' => 28, 'max' => 100, 'placeholder' => '44px' ),
			array( 'field_font', 'box', __( 'Font', 'openforms' ), 'font', 'from' => 'font' ),
			array( 'field_size', 'box', __( 'Text size', 'openforms' ), 'length', 'min' => 10, 'max' => 32, 'from' => 'font_size' ),
			array( 'field_shadow', 'box', __( 'Shadow', 'openforms' ), 'shadow' ),

			// Box in use.
			array( 'focus_border', 'focus', __( 'Border', 'openforms' ), 'color', 'from' => 'accent' ),
			array( 'focus_ring', 'focus', __( 'Ring', 'openforms' ), 'color', 'from' => 'accent' ),
			array( 'focus_ring_width', 'focus', __( 'Ring thickness', 'openforms' ), 'length', 'min' => 2, 'max' => 8, 'placeholder' => '2px' ),
			array( 'focus_background', 'focus', __( 'Background', 'openforms' ), 'color', 'from' => 'field_background' ),

			// Errors.
			array( 'error', 'error', __( 'Colour', 'openforms' ), 'color' ),
			array( 'error_background', 'error', __( 'Background of the box', 'openforms' ), 'color', 'from' => 'field_background' ),
			array( 'error_size', 'error', __( 'Text size', 'openforms' ), 'length', 'min' => 10, 'max' => 24, 'placeholder' => '14px' ),

			// Choices.
			array( 'choice_variant', 'choice', __( 'Style of the choices', 'openforms' ), 'choice', 'choices' => array( 'plain' => __( 'Plain', 'openforms' ), 'boxes' => __( 'Boxes', 'openforms' ), 'pills' => __( 'Pills', 'openforms' ), 'cards' => __( 'Cards', 'openforms' ) ), 'placeholder' => 'plain' ),
			array( 'choice_color', 'choice', __( 'Mark when chosen', 'openforms' ), 'color', 'from' => 'accent' ),
			array( 'choice_size', 'choice', __( 'Size of the mark', 'openforms' ), 'length', 'min' => 12, 'max' => 40, 'placeholder' => '18px' ),
			array( 'choice_gap', 'choice', __( 'Space between choices', 'openforms' ), 'length', 'max' => 40 ),
			array( 'choice_background', 'choice', __( 'Background', 'openforms' ), 'color', 'from' => 'field_background' ),
			array( 'choice_border', 'choice', __( 'Border', 'openforms' ), 'color', 'from' => 'border' ),
			array( 'choice_text', 'choice', __( 'Text', 'openforms' ), 'color', 'from' => 'text' ),
			array( 'choice_checked_background', 'choice', __( 'Background when chosen', 'openforms' ), 'color' ),
			array( 'choice_checked_text', 'choice', __( 'Text when chosen', 'openforms' ), 'color', 'from' => 'choice_text' ),

			// Buttons.
			array( 'button_background', 'button', __( 'Background', 'openforms' ), 'color', 'scope' => 'form', 'from' => 'accent' ),
			array( 'button_gradient', 'button', __( 'Second colour of the background', 'openforms' ), 'color', 'scope' => 'form' ),
			array( 'button_angle', 'button', __( 'Direction of the two colours', 'openforms' ), 'number', 'max' => 360, 'step' => 5, 'unit' => 'deg', 'scope' => 'form', 'placeholder' => '90' ),
			array( 'button_text', 'button', __( 'Text', 'openforms' ), 'color', 'scope' => 'form' ),
			array( 'button_font', 'button', __( 'Font', 'openforms' ), 'font', 'scope' => 'form', 'from' => 'font' ),
			array( 'button_size', 'button', __( 'Text size', 'openforms' ), 'length', 'min' => 10, 'max' => 36, 'scope' => 'form', 'from' => 'font_size' ),
			array( 'button_weight', 'button', __( 'Weight', 'openforms' ), 'choice', 'choices' => self::weights(), 'scope' => 'form' ),
			array( 'button_case', 'button', __( 'Letters', 'openforms' ), 'choice', 'choices' => self::cases(), 'scope' => 'form', 'placeholder' => 'none' ),
			array( 'button_spacing', 'button', __( 'Space between letters', 'openforms' ), 'length', 'min' => -2, 'max' => 6, 'step' => 0.1, 'scope' => 'form' ),
			array( 'button_border', 'button', __( 'Border', 'openforms' ), 'color', 'scope' => 'form', 'from' => 'button_background' ),
			array( 'button_border_width', 'button', __( 'Border thickness', 'openforms' ), 'length', 'max' => 10, 'scope' => 'form' ),
			array( 'button_radius', 'button', __( 'Round corners', 'openforms' ), 'length', 'max' => 60, 'scope' => 'form', 'from' => 'radius' ),
			array( 'button_padding_x', 'button', __( 'Space at the sides', 'openforms' ), 'length', 'max' => 80, 'scope' => 'form' ),
			array( 'button_padding_y', 'button', __( 'Space above and below', 'openforms' ), 'length', 'max' => 40, 'scope' => 'form' ),
			array( 'button_width', 'button', __( 'Width', 'openforms' ), 'choice', 'choices' => array( 'auto' => __( 'As wide as its text', 'openforms' ), 'full' => __( 'Full width', 'openforms' ) ), 'scope' => 'form', 'placeholder' => 'auto' ),
			array( 'button_align', 'button', __( 'Position', 'openforms' ), 'choice', 'choices' => array( 'start' => __( 'Start', 'openforms' ), 'center' => __( 'Centre', 'openforms' ), 'end' => __( 'End', 'openforms' ), 'space-between' => __( 'Apart', 'openforms' ) ), 'scope' => 'form', 'placeholder' => 'start' ),
			array( 'button_shadow', 'button', __( 'Shadow', 'openforms' ), 'shadow', 'scope' => 'form' ),
			array( 'button_icon', 'button', __( 'Icon of the send button', 'openforms' ), 'icon', 'scope' => 'form' ),
			array( 'button_icon_position', 'button', __( 'Place of the icon', 'openforms' ), 'choice', 'choices' => array( 'start' => __( 'Before the text', 'openforms' ), 'end' => __( 'After the text', 'openforms' ) ), 'scope' => 'form', 'placeholder' => 'end' ),
			array( 'back_text', 'button', __( 'Text of the Back button', 'openforms' ), 'color', 'scope' => 'form', 'from' => 'text' ),

			// Buttons under the pointer.
			array( 'button_hover_background', 'button_hover', __( 'Background', 'openforms' ), 'color', 'scope' => 'form', 'from' => 'button_background' ),
			array( 'button_hover_text', 'button_hover', __( 'Text', 'openforms' ), 'color', 'scope' => 'form', 'from' => 'button_text' ),
			array( 'button_hover_border', 'button_hover', __( 'Border', 'openforms' ), 'color', 'scope' => 'form', 'from' => 'button_hover_background' ),
			array( 'button_hover_lift', 'button_hover', __( 'Rise', 'openforms' ), 'length', 'max' => 12, 'scope' => 'form' ),
			array( 'button_hover_shadow', 'button_hover', __( 'Shadow', 'openforms' ), 'shadow', 'scope' => 'form', 'from' => 'button_shadow' ),

			// Progress.
			array( 'progress_color', 'progress', __( 'Done', 'openforms' ), 'color', 'scope' => 'form', 'from' => 'accent' ),
			array( 'progress_track', 'progress', __( 'Still to do', 'openforms' ), 'color', 'scope' => 'form' ),
			array( 'progress_height', 'progress', __( 'Thickness', 'openforms' ), 'length', 'min' => 2, 'max' => 32, 'scope' => 'form', 'placeholder' => '8px' ),
			array( 'progress_radius', 'progress', __( 'Round corners', 'openforms' ), 'length', 'max' => 32, 'scope' => 'form', 'placeholder' => '16px' ),

			// Titles of sections and steps.
			array( 'section_color', 'section', __( 'Colour', 'openforms' ), 'color', 'scope' => 'form', 'from' => 'text' ),
			array( 'section_font', 'section', __( 'Font', 'openforms' ), 'font', 'scope' => 'form', 'from' => 'font' ),
			array( 'section_size', 'section', __( 'Size', 'openforms' ), 'length', 'min' => 12, 'max' => 64, 'scope' => 'form', 'placeholder' => '20px' ),
			array( 'section_weight', 'section', __( 'Weight', 'openforms' ), 'choice', 'choices' => self::weights(), 'scope' => 'form' ),
			array( 'section_case', 'section', __( 'Letters', 'openforms' ), 'choice', 'choices' => self::cases(), 'scope' => 'form', 'placeholder' => 'none' ),
			array( 'section_line', 'section', __( 'Line under the title', 'openforms' ), 'color', 'scope' => 'form' ),

			// Messages.
			array( 'success_background', 'message', __( 'Sent: background', 'openforms' ), 'color', 'scope' => 'form' ),
			array( 'success_border', 'message', __( 'Sent: border', 'openforms' ), 'color', 'scope' => 'form', 'from' => 'accent' ),
			array( 'success_text', 'message', __( 'Sent: text', 'openforms' ), 'color', 'scope' => 'form', 'from' => 'text' ),
			array( 'alert_background', 'message', __( 'Errors: background', 'openforms' ), 'color', 'scope' => 'form' ),
			array( 'alert_border', 'message', __( 'Errors: border', 'openforms' ), 'color', 'scope' => 'form', 'from' => 'error' ),
			array( 'alert_text', 'message', __( 'Errors: text', 'openforms' ), 'color', 'scope' => 'form', 'from' => 'text' ),

			// Icons in the boxes.
			array( 'icon_color', 'icon', __( 'Colour', 'openforms' ), 'color', 'from' => 'field_text' ),
			array( 'icon_size', 'icon', __( 'Size', 'openforms' ), 'length', 'min' => 12, 'max' => 40, 'placeholder' => '20px' ),
			array( 'icon_separator', 'icon', __( 'Line beside the icon', 'openforms' ), 'color' ),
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
