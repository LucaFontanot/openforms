<?php
/**
 * Pages, sections and fields.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Part of Renderer.
 */
trait Renderer_Fields {

	/** Pages: each has the key of the page field that starts it ('' for the first one) and its fields. */
	private static function pages( array $fields ) {
		$pages = array(
			array(
				'key'   => '',
				'field' => null,
				'items' => array(),
			),
		);
		$last  = 0;
		foreach ( $fields as $field ) {
			if ( 'page' === $field['type'] ) {
				// A page field before anything else names the first page.
				if ( ! $pages[ $last ]['items'] && ! $pages[ $last ]['field'] ) {
					array_pop( $pages );
				}
				$pages[] = array(
					'key'   => $field['key'],
					'field' => $field,
					'items' => array(),
				);
				$last    = count( $pages ) - 1;
				continue;
			}
			$pages[ $last ]['items'][] = $field;
		}
		return $pages;
	}

	/**
	 * Title of a page: the label of the field that starts it, or nothing.
	 *
	 * @param array $page   One of pages().
	 * @param int   $number From 1.
	 * @return string
	 */
	public static function page_title( array $page, $number ) {
		// The name of a new page field is not a title somebody wrote.
		if ( $page['field'] && ! in_array( $page['field']['label'], array( '', 'New page', __( 'New page', 'openforms' ) ), true ) ) {
			return $page['field']['label'];
		}
		return '';
	}

	private static function body( array $form ) {
		if ( count( $form['pages'] ) < 2 ) {
			return self::items( $form, $form['pages'][0]['items'] );
		}
		$html = '';
		foreach ( $form['pages'] as $i => $page ) {
			$html .= self::page( $form, $page, $i );
		}
		return $html;
	}

	private static function page( array $form, array $page, $i ) {
		return Templates::render(
			'section',
			array(
				'class'      => 'opf-page',
				'attributes' => ' data-opf-page="' . esc_attr( $page['key'] ) . '" data-opf-form="' . esc_attr( $form['dom'] ) . '"',
				'id'         => esc_attr( $form['dom'] . '-page-' . $i ),
				'title'      => self::text( self::page_title( $page, $i + 1 ) ),
				/* translators: 1: page number, 2: number of pages. */
				'unseen'     => esc_html( sprintf( __( 'Step %1$s of %2$s', 'openforms' ), $i + 1, count( $form['pages'] ) ) ),
				'help'       => $page['field'] ? wp_kses_post( $page['field']['help'] ) : '',
				'content'    => self::items( $form, $page['items'] ),
				'page'       => true,
				'level'      => 2,
			)
		);
	}

	/** Fields in order; a section takes those that follow it. */
	private static function items( array $form, array $items ) {
		$html    = '';
		$section = null;
		$inside  = '';
		foreach ( $items as $field ) {
			if ( 'section' === $field['type'] ) {
				$html   .= self::section( $form, $section, $inside );
				$section = $field;
				$inside  = '';
				continue;
			}
			$inside .= self::field( $form, $field );
		}
		return $html . self::section( $form, $section, $inside );
	}

	private static function section( array $form, $section, $content ) {
		if ( ! $section ) {
			return $content;
		}
		$type = Fields::get( 'section' );
		$text = $type ? $type->control( $section, '', self::context( $form, $section ) ) : '';
		return Templates::render(
			'section',
			array(
				'class'      => esc_attr( trim( 'opf-section ' . $section['class'] ) ),
				'attributes' => ' data-opf-section="' . esc_attr( $section['key'] ) . '" data-opf-form="' . esc_attr( $form['dom'] ) . '"',
				'id'         => esc_attr( $form['dom'] . '-' . $section['key'] ),
				'title'      => self::text( $section['label'] ),
				'help'       => wp_kses_post( $section['help'] ),
				'content'    => $text . $content,
				'page'       => false,
				'level'      => count( $form['pages'] ) > 1 ? 3 : 2,
			)
		);
	}

	private static function context( array $form, array $field ) {
		return array(
			'name'          => 'opf[' . $field['key'] . ']',
			'id'            => $form['dom'] . '-' . $field['key'],
			'form'          => $form['dom'],
			'lang'          => $form['lang'],
			'describedby'   => '',
			'invalid'       => false,
			'invalid_parts' => array(),
			'required'      => false,
			'label'         => $field['label'],
		);
	}

	/** Whether the field, or the page or section around it, can be hidden or switched off. */
	private static function conditional( array $form, $key ) {
		$fields  = $form['doc']['fields'];
		$parents = Logic::parents( $fields );
		$check   = array();
		foreach ( $fields as $i => $field ) {
			if ( $field['key'] === $key ) {
				$check = array_merge( $parents[ $i ], array( $key ) );
			}
		}
		foreach ( $check as $name ) {
			if ( array_intersect( array_column( $form['fields'][ $name ]['logic'], 'action' ), array( 'show', 'hide', 'disable' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** One field, wrapper included, as add-ons may change it. */
	private static function field( array $form, array $field, $show_label = true ) {
		$html = self::field_html( $form, $field, $show_label );
		if ( '' === $html ) {
			return '';
		}
		/**
		 * The HTML of one field. A result that is not a string is ignored.
		 *
		 * @param string $html    Field, wrapper included.
		 * @param array  $field   The field in the language of the page.
		 * @param int    $form_id Form.
		 */
		$filtered = Submission::filtered( 'openforms_field_html', $html, $field, (int) $form['id'] );
		return is_string( $filtered ) ? $filtered : $html;
	}

	private static function field_html( array $form, array $field, $show_label ) {
		$type = Fields::get( $field['type'] );
		if ( ! $type || 'page' === $field['type'] ) {
			return '';
		}
		$ctx    = self::context( $form, $field );
		$result = $form['result'];
		$value  = $field['default'];
		if ( $result && isset( $result['values'] ) && array_key_exists( $field['key'], $result['values'] ) ) {
			$value = $result['values'][ $field['key'] ];
		}
		if ( 'password' === $field['type'] ) {
			$value = '';
		}
		$wrap = ' data-opf-field="' . esc_attr( $field['key'] ) . '" data-opf-form="' . esc_attr( $form['dom'] ) . '"';
		if ( 'hidden' === $field['type'] ) {
			return '<div class="opf-field opf-t-hidden"' . $wrap . ' hidden>' . $type->control( $field, $value, $ctx ) . '</div>';
		}
		if ( ! $type->is_input() ) {
			return '<div class="' . esc_attr( trim( 'opf-field opf-t-' . $field['type'] . ' opf-w-' . $field['width'] . ' ' . $field['class'] ) ) . '"' . $wrap . '>' . $type->control( $field, '', $ctx ) . '</div>';
		}

		$consent = 'consent' === $type->group();
		$group   = $type->is_group();
		$error   = $result && isset( $result['errors'][ $field['key'] ] ) ? $result['errors'][ $field['key'] ] : null;
		$help    = wp_kses_post( $field['help'] );
		$ids     = array();
		if ( '' !== $help ) {
			$ids[] = $ctx['id'] . '-help';
		}
		$message = '';
		if ( $error ) {
			$parts                = isset( $error['parts'] ) ? (array) $error['parts'] : array();
			$ids[]                = $ctx['id'] . '-error';
			$ctx['invalid']       = true;
			$ctx['invalid_parts'] = array_keys( $parts );
			$message              = implode( '<br>', array_map( array( __CLASS__, 'text' ), array_unique( array_merge( array( $error['message'] ), array_values( $parts ) ) ) ) );
		}
		$ctx['describedby'] = implode( ' ', $ids );
		// Without the script a rule cannot hide the field, so the browser must not insist on it.
		$ctx['required'] = $field['required'] && ! self::conditional( $form, $field['key'] );
		// The browser counts an emoji as two characters and would cut before the server's limit: the
		// server, and the script, count characters.
		$control = preg_replace( '/(<(?:input|textarea)\b[^<>]*?)\smaxlength="\d+"/', '$1', $type->control( $field, $value, $ctx ) );

		$position = '' !== $field['label_position'] ? $field['label_position'] : $form['doc']['settings']['label_position'];
		if ( 'inside' === $position && ( ! in_array( $field['type'], self::INSIDE, true ) || ! empty( $field['confirm'] ) || ! empty( $field['other'] ) ) ) {
			$position = 'top';
		}
		// Beside a label, a narrow field would have no room left.
		if ( 'side' === $position && ! in_array( $field['width'], array( 'full', 'two-thirds' ), true ) ) {
			$position = 'top';
		}
		$classes  = 'opf-field opf-t-' . $field['type'] . ' opf-w-' . $field['width'];
		$classes .= ( 'top' === $position || $group || $consent ) ? '' : ' opf-l-' . $position;
		$classes .= '' === $field['class'] ? '' : ' ' . $field['class'];
		$classes .= $show_label ? '' : ' opf-no-label';

		return Templates::render(
			'field',
			array(
				'class'            => esc_attr( $classes ),
				'attributes'       => $wrap,
				'group'            => $group,
				'id'               => esc_attr( $ctx['id'] ),
				'label'            => self::text( '' !== $field['label'] ? $field['label'] : $type->name() ),
				// A group cannot be marked as required: where no control of it says so, its name does.
				'said'             => $group && $ctx['required'] && ! preg_match( '/<(?:input|select|textarea)\b[^<>]*\srequired\b/', $control ) ? ' <span class="opf-sr">' . esc_html__( '(required)', 'openforms' ) . '</span>' : '',
				'mark'             => $ctx['required'] && $form['doc']['settings']['required_mark'] ? ' <span class="opf-required" aria-hidden="true">*</span>' : '',
				'control'          => $control,
				'help'             => $help,
				'error'            => $message,
				'label_in_control' => $consent,
			)
		);
	}

	/** What a part prints that a copy holds only once: field keys, and the names of the others. */
	private static function once( array $form, $part, array $args ) {
		if ( in_array( $part, array( 'messages', 'progress', 'summary', 'extras' ), true ) ) {
			return array( ':' . $part );
		}
		if ( ! in_array( $part, array( 'field', 'step', 'section' ), true ) ) {
			return array();
		}
		// What it would print in an empty copy.
		$none = array(
			'printed' => array(),
			'dry'     => true,
		);
		self::one( $form, $part, $args, $none );
		return array_keys( $none['printed'] );
	}

	/** A field, a page or a section placed on its own. */
	private static function one( array $form, $part, array $args, array &$seen ) {
		$wanted = isset( $args['field'] ) ? (string) $args['field'] : '';
		if ( 'step' === $part ) {
			foreach ( $form['pages'] as $i => $page ) {
				if ( '' === $wanted || $page['key'] === $wanted || ( $page['field'] && $page['field']['id'] === $wanted ) ) {
					$page['items'] = self::unprinted( $page['items'], $seen );
					return $page['items'] && empty( $seen['dry'] ) ? self::page( $form, $page, $i ) : '';
				}
			}
			return '';
		}
		$fields = $form['doc']['fields'];
		foreach ( $fields as $i => $field ) {
			if ( $field['id'] !== $wanted && $field['key'] !== $wanted ) {
				continue;
			}
			if ( 'section' === $part && 'section' === $field['type'] ) {
				$inside = array();
				for ( $n = $i + 1; isset( $fields[ $n ] ) && ! in_array( $fields[ $n ]['type'], array( 'section', 'page' ), true ); $n++ ) {
					$inside[] = $fields[ $n ];
				}
				$items = self::unprinted( $inside, $seen );
				if ( ! empty( $seen['dry'] ) ) {
					return '';
				}
				$html = '';
				foreach ( $items as $item ) {
					$html .= self::field( $form, $item );
				}
				return self::section( $form, $field, $html );
			}
			// Twice the same control would send the answer twice, and the empty one could win.
			return self::unprinted( array( $field ), $seen ) && empty( $seen['dry'] ) ? self::field( $form, $field, ! isset( $args['show_label'] ) || $args['show_label'] ) : '';
		}
		return '';
	}

	private static function unprinted( array $items, array &$seen ) {
		$left = array();
		foreach ( $items as $item ) {
			if ( ! isset( $seen['printed'][ $item['key'] ] ) ) {
				$seen['printed'][ $item['key'] ] = 0;
				$left[]                          = $item;
			}
		}
		return $left;
	}
}
