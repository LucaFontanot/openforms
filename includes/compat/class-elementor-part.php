<?php
/**
 * Elementor widget: one part of a form.
 *
 * @package OpenForms
 */

namespace OpenForms\Compat;

use OpenForms\Forms;
use OpenForms\Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * A field, a step, a section, the messages, the progress, the answers or the button.
 */
class Elementor_Part extends Elementor_Form {

	/** Widget name. */
	public function get_name() {
		return 'openforms-part';
	}

	/** Title in the panel. */
	public function get_title() {
		return esc_html__( 'Part of a form', 'openforms' );
	}

	/** Icon in the panel. */
	public function get_icon() {
		return 'eicon-form-vertical';
	}

	/** Which form, which part, which field. */
	protected function register_controls() {
		$this->start_controls_section( 'opf', array( 'label' => esc_html__( 'Part of a form', 'openforms' ) ) );
		$this->form_control();
		$this->add_control(
			'part',
			array(
				'label'   => esc_html__( 'Part', 'openforms' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'field',
				'options' => ( has_filter( 'openforms_extra_html' ) ? array( 'extras' => esc_html__( 'Boxes of other plugins', 'openforms' ) ) : array() ) + array(
					'field'    => esc_html__( 'Field', 'openforms' ),
					'step'     => esc_html__( 'Step', 'openforms' ),
					'section'  => esc_html__( 'Section', 'openforms' ),
					'messages' => esc_html__( 'Messages', 'openforms' ),
					'progress' => esc_html__( 'Progress', 'openforms' ),
					'summary'  => esc_html__( 'Answers', 'openforms' ),
					'submit'   => esc_html__( 'Button', 'openforms' ),
				),
			)
		);
		$this->add_control(
			'key',
			array(
				'label'       => esc_html__( 'Field key', 'openforms' ),
				'description' => esc_html__( 'For a field, a step or a section: the key shown in the form editor. Empty for the first step.', 'openforms' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'condition'   => array( 'part' => array( 'field', 'step', 'section' ) ),
			)
		);
		$this->end_controls_section();
	}

	/** Prints the widget. */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$id       = absint( $settings['form_id'] );
		$part     = sanitize_key( $settings['part'] );
		$note     = '';
		// These are filled while the visitor types, so the editor says what they are.
		$names = array(
			'messages' => __( 'Messages', 'openforms' ),
			'progress' => __( 'Progress', 'openforms' ),
			'summary'  => __( 'Answers', 'openforms' ),
			'extras'   => __( 'Boxes of other plugins', 'openforms' ),
		);
		if ( $id && isset( $names[ $part ] ) && Forms::published( $id ) ) {
			/* translators: 1: part name, 2: form title. */
			$note = sprintf( __( '%1$s of “%2$s”', 'openforms' ), $names[ $part ], Forms::published( $id )['title'] );
		}
		$this->show( $id ? Renderer::part( $id, $part, array( 'field' => sanitize_key( $settings['key'] ) ) ) : '', $note );
	}
}
