<?php
/**
 * Elementor widget: a whole form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Compat;

use Liberonda\Forms\Blocks;
use Liberonda\Forms\Display;
use Liberonda\Forms\Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Loaded only when Elementor is there, as it extends one of its classes.
 */
class Elementor_Form extends \Elementor\Widget_Base {

	/** Widget name. */
	public function get_name() {
		return 'liberonda_forms';
	}

	/** Title in the panel. */
	public function get_title() {
		return esc_html__( 'Form', 'liberonda-forms' );
	}

	/** Icon in the panel. */
	public function get_icon() {
		return 'eicon-form-horizontal';
	}

	/** Words that find the widget. */
	public function get_keywords() {
		return array( 'form', 'contact', 'liberonda_forms' );
	}

	/** The style sheet, also where the widget is drawn after the page: in the editor. */
	public function get_style_depends() {
		return array( 'liberonda_forms' );
	}

	/**
	 * Never from Elementor's cache of widgets: printing a form also queues its script and style,
	 * and depends on the request (errors, confirmation, copies on the page).
	 */
	protected function is_dynamic_content(): bool {
		return true;
	}

	/** The choice of the form. */
	protected function register_controls() {
		$this->start_controls_section( 'liberonda_forms', array( 'label' => esc_html__( 'Form', 'liberonda-forms' ) ) );
		$this->form_control();
		$this->add_control(
			'display',
			array(
				'label'   => esc_html__( 'Show', 'liberonda-forms' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array_map( 'esc_html', array( '' => __( 'The form, here', 'liberonda-forms' ) ) + Display::ways() ),
				'default' => '',
			)
		);
		$this->add_control(
			'button',
			array(
				'label'       => esc_html__( 'Text of the button', 'liberonda-forms' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => esc_html__( 'Open the form', 'liberonda-forms' ),
				'condition'   => array( 'display!' => '' ),
			)
		);
		$this->end_controls_section();
	}

	/** Adds the list of forms. */
	protected function form_control() {
		$choices = array( '' => esc_html__( 'Choose a form…', 'liberonda-forms' ) );
		foreach ( Blocks::forms() as $form ) {
			// Elementor puts these labels in the page as they are.
			$choices[ $form['id'] ] = esc_html( $form['title'] );
		}
		$this->add_control(
			'form_id',
			array(
				'label'   => esc_html__( 'Form', 'liberonda-forms' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => $choices,
				'default' => '',
			)
		);
	}

	/** Prints the widget. */
	protected function render() {
		$id = absint( $this->get_settings_for_display( 'form_id' ) );
		$way = sanitize_key( (string) $this->get_settings_for_display( 'display' ) );
		if ( $id && '' !== $way ) {
			$this->show( Display::button( $id, $way, sanitize_text_field( (string) $this->get_settings_for_display( 'button' ) ) ) );
			return;
		}
		$this->show( $id ? Renderer::form( $id ) : '' );
	}

	/**
	 * Prints what the renderer gave. In the editor the form is only to be looked at, as nothing
	 * may be sent from there, and a widget with nothing to show says why.
	 *
	 * @param string $html HTML from the renderer.
	 * @param string $note What the editor shows in place of nothing.
	 */
	protected function show( $html, $note = '' ) {
		if ( ! self::editing() ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
			return;
		}
		if ( '' !== $note || '' === trim( $html ) ) {
			if ( '' === $note ) {
				$note = absint( $this->get_settings_for_display( 'form_id' ) )
					? __( 'Nothing to show here: check the form and the part chosen.', 'liberonda-forms' )
					: __( 'Choose which form to show here.', 'liberonda-forms' );
			}
			echo '<p class="lbf-notice" style="border:1px dashed currentColor;padding:8px;opacity:.7">' . esc_html( $note ) . '</p>';
			return;
		}
		echo '<div inert>' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the renderer.
	}

	/** Whether this is Elementor's editor: its first preview or a widget drawn again. */
	private static function editing() {
		if ( ! class_exists( '\Elementor\Plugin' ) || empty( \Elementor\Plugin::$instance ) ) {
			return false;
		}
		return \Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode();
	}
}
