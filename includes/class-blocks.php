<?php
/**
 * The blocks: a whole form or its parts.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Every block is printed by the renderer, so a change in the panel shows everywhere.
 */
class Blocks {

	const NAMES = array( 'form', 'field', 'step', 'section', 'condition', 'summary', 'progress', 'messages', 'submit', 'extras' );

	/** Add hooks. */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'block_categories_all', array( __CLASS__, 'category' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor' ) );
	}

	/** Register the editor script and the blocks. */
	public static function register() {
		$script = LIBERONDA_FORMS_PATH . 'assets/blocks/index.js';
		if ( is_readable( $script ) ) {
			wp_register_script(
				'liberonda_forms_blocks',
				LIBERONDA_FORMS_URL . 'assets/blocks/index.js',
				array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-data', 'wp-server-side-render' ),
				LIBERONDA_FORMS_VERSION . '.' . filemtime( $script ),
				true
			);
			wp_set_script_translations( 'liberonda_forms_blocks', 'liberonda-forms', LIBERONDA_FORMS_PATH . 'languages' );
		}
		// The preview in the editor cannot be clicked, so it never sends anything.
		wp_register_style( 'liberonda_forms_blocks', false, array(), LIBERONDA_FORMS_VERSION );
		wp_add_inline_style( 'liberonda_forms_blocks', '.lbf-editor-preview{pointer-events:none}.lbf-editor-preview [data-lbf-next],.lbf-editor-preview [data-lbf-back]{display:none}' );

		foreach ( self::NAMES as $name ) {
			register_block_type(
				LIBERONDA_FORMS_PATH . 'blocks/' . $name,
				array(
					'render_callback' => static function ( $attributes, $content, $block ) use ( $name ) {
						return self::render( $name, (array) $attributes, (string) $content, $block );
					},
				)
			);
		}
	}

	/**
	 * A category of our own in the inserter.
	 *
	 * @param array $categories Categories.
	 * @return array
	 */
	public static function category( $categories ) {
		$categories[] = array(
			'slug'  => 'liberonda-forms',
			'title' => __( 'Forms', 'liberonda-forms' ),
		);
		return $categories;
	}

	/** Give the editor the forms and their fields. */
	public static function editor() {
		wp_add_inline_script(
			'liberonda_forms_blocks',
			'window.liberondaFormsBlocks = ' . wp_json_encode(
				array(
					'forms'     => self::forms(),
					'manage'    => current_user_can( 'liberonda_forms_manage_forms' ) ? admin_url( 'admin.php?page=liberonda-forms' ) : '',
					'canManage' => current_user_can( 'liberonda_forms_manage_forms' ),
					// The block for the boxes of other plugins is offered only when one adds some.
					'extras'    => (bool) has_filter( 'liberonda_forms_extra_html' ),
				) + self::looks(),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/**
	 * What the panel "Look" of a block offers: ready looks and single choices. Pictures and icons
	 * are chosen in the form.
	 *
	 * @return array tokens, presets.
	 */
	public static function looks(): array {
		$fonts = array_map(
			static function ( $font ) {
				return array( $font['value'], $font['label'] );
			},
			Fonts::system()
		);
		foreach ( array_keys( Fonts::installed() ) as $family ) {
			$fonts[] = array( $family, $family );
		}
		$tokens = array();
		foreach ( Design::tokens() as $row ) {
			if ( in_array( $row['type'], array( 'image', 'icon' ), true ) ) {
				continue;
			}
			$choices = 'font' === $row['type'] ? $fonts : array();
			foreach ( $row['choices'] as $value => $label ) {
				$choices[] = array( (string) $value, $label );
			}
			$tokens[] = array(
				'key'         => $row['key'],
				'group'       => $row['group'],
				'label'       => $row['label'],
				'type'        => $row['type'],
				'choices'     => $choices,
				'placeholder' => $row['placeholder'],
			);
		}
		return array(
			'tokens'  => $tokens,
			'presets' => array_map(
				static function ( $preset ) {
					return array( $preset['id'], $preset['label'] );
				},
				Design::presets()
			),
		);
	}

	/**
	 * The forms to choose from. Who cannot manage them sees only what is public: the published
	 * forms as published, never a draft or a change not yet published.
	 *
	 * @return array[]
	 */
	public static function forms() {
		$manage = current_user_can( 'liberonda_forms_manage_forms' );
		$list   = array();
		foreach ( Forms::all( array() ) as $form ) {
			$doc = $manage ? $form['doc'] : Forms::published( $form['id'] );
			if ( ! $doc ) {
				continue;
			}
			$fields = array();
			foreach ( $doc['fields'] as $field ) {
				$type     = Fields::get( $field['type'] );
				$fields[] = array(
					'id'       => $field['id'],
					'key'      => $field['key'],
					'type'     => $field['type'],
					'width'    => $field['width'],
					'label'    => '' !== $field['label'] ? $field['label'] : ( $type ? $type->name() : $field['key'] ),
					'required' => (bool) $field['required'],
					'input'    => $type ? $type->is_input() : false,
					'options'  => $field['options'] ? array_values( wp_list_pluck( $field['options'], 'value' ) ) : array(),
				);
			}
			$list[] = array(
				'id'       => $form['id'],
				'title'    => $manage ? $form['title'] : $doc['title'],
				'status'   => $manage ? $form['status'] : 'published',
				'progress' => $doc['settings']['progress'],
				'fields'   => $fields,
			);
		}
		return $list;
	}

	private static function render( $name, array $attributes, $content, $block ) {
		$context = is_object( $block ) ? (array) $block->context : array();
		$id      = ! empty( $context['liberonda-forms/formId'] ) && 'form' !== $name ? (int) $context['liberonda-forms/formId'] : (int) ( isset( $attributes['formId'] ) ? $attributes['formId'] : 0 );
		if ( ! $id ) {
			return in_array( $name, array( 'form', 'condition' ), true ) ? $content : '';
		}
		$design = isset( $attributes['design'] ) ? (array) $attributes['design'] : array();
		if ( 'form' !== $name && ! empty( $context['liberonda-forms/design'] ) ) {
			$design = array_merge( (array) $context['liberonda-forms/design'], $design );
		}
		$class = 'wp-block-liberonda-forms-' . $name;
		if ( ! empty( $attributes['className'] ) ) {
			$class .= ' ' . $attributes['className'];
		}
		if ( ! empty( $attributes['align'] ) ) {
			$class .= ' align' . $attributes['align'];
		}
		$args = array(
			'design'     => $design,
			'class'      => $class,
			'content'    => $content,
			'field'      => isset( $attributes['fieldId'] ) ? $attributes['fieldId'] : '',
			'show_label' => ! isset( $attributes['showLabel'] ) || $attributes['showLabel'],
			'when'       => isset( $attributes['when'] ) ? $attributes['when'] : null,
		);

		$editing = self::editing();
		if ( $editing ) {
			// The working copy, so that a form not yet published can be laid out.
			$form = current_user_can( 'liberonda_forms_manage_forms' ) ? Forms::get( $id ) : null;
			if ( $form ) {
				$args['preview'] = $form['doc'];
			}
			// Each preview is its own page.
			Renderer::reset();
		}

		if ( 'form' === $name && empty( $attributes['parts'] ) ) {
			if ( ! empty( $attributes['display'] ) ) {
				return Display::button( $id, (string) $attributes['display'], isset( $attributes['button'] ) ? sanitize_text_field( $attributes['button'] ) : '', $class, $editing );
			}
			$args['whole'] = ! $editing;
			return Renderer::form( $id, $args );
		}
		if ( 'form' === $name ) {
			$html = Renderer::part( $id, 'form', $args );
			return '' === $html ? $content : '<div class="' . Seal::html( esc_attr( $class ) ) . '">' . $html . '</div>';
		}
		return Renderer::part( $id, $name, $args );
	}

	/** Whether the editor is asking for a preview. */
	private static function editing() {
		return defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_posts' )
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
			&& isset( $_GET['context'] ) && 'edit' === $_GET['context'];
	}
}
