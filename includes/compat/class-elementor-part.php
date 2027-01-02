<?php
/**
 * Elementor widget: one part of a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Compat;

use Liberonda\Forms\Forms;
use Liberonda\Forms\Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * A field, a step, a section, the messages, the progress, the answers or the button.
 */
class Elementor_Part extends Elementor_Form {

	/** Widget name. */
	public function get_name() {
		return 'liberonda_forms_part';
	}

	/** Title in the panel. */
	public function get_title() {
		return esc_html__( 'Part of a form', 'liberonda-forms' );
	}

	/** Icon in the panel. */
	public function get_icon() {
		return 'eicon-form-vertical';
	}

	/** Which form, which part, which field. */
	protected function register_controls() {
		$this->start_controls_section( 'liberonda_forms', array( 'label' => esc_html__( 'Part of a form', 'liberonda-forms' ) ) );
		$this->form_control();
		$this->add_control(
			'part',
			array(
				'label'   => esc_html__( 'Part', 'liberonda-forms' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'field',
				'options' => ( has_filter( 'liberonda_forms_extra_html' ) ? array( 'extras' => esc_html__( 'Boxes of other plugins', 'liberonda-forms' ) ) : array() ) + array(
					'field'    => esc_html__( 'Field', 'liberonda-forms' ),
					'step'     => esc_html__( 'Step', 'liberonda-forms' ),
					'section'  => esc_html__( 'Section', 'liberonda-forms' ),
					'messages' => esc_html__( 'Messages', 'liberonda-forms' ),
					'progress' => esc_html__( 'Progress', 'liberonda-forms' ),
					'summary'  => esc_html__( 'Answers', 'liberonda-forms' ),
					'submit'   => esc_html__( 'Button', 'liberonda-forms' ),
				),
			)
		);
		$this->add_control(
			'key',
			array(
				'label'       => esc_html__( 'Field key', 'liberonda-forms' ),
				'description' => esc_html__( 'For a field, a step or a section: the key shown in the form editor. Empty for the first step.', 'liberonda-forms' ),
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
			'messages' => __( 'Messages', 'liberonda-forms' ),
			'progress' => __( 'Progress', 'liberonda-forms' ),
			'summary'  => __( 'Answers', 'liberonda-forms' ),
			'extras'   => __( 'Boxes of other plugins', 'liberonda-forms' ),
		);
		if ( $id && isset( $names[ $part ] ) && Forms::published( $id ) ) {
			/* translators: 1: part name, 2: form title. */
			$note = sprintf( __( '%1$s of “%2$s”', 'liberonda-forms' ), $names[ $part ], Forms::published( $id )['title'] );
		}
		$this->show( $id ? Renderer::part( $id, $part, array( 'field' => sanitize_key( $settings['key'] ) ) ) : '', $note );
	}
}
