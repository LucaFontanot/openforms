<?php
/**
 * Pages, sections and fields.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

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
		if ( $page['field'] && ! in_array( $page['field']['label'], array( '', 'New page', __( 'New page', 'liberonda-forms' ) ), true ) ) {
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
				'class'      => 'lbf-page',
				'attributes' => ' data-lbf-page="' . esc_attr( $page['key'] ) . '" data-lbf-form="' . esc_attr( $form['dom'] ) . '"',
				'id'         => esc_attr( $form['dom'] . '-page-' . $i ),
				'title'      => self::text( self::page_title( $page, $i + 1 ) ),
				/* translators: 1: page number, 2: number of pages. */
				'unseen'     => esc_html( sprintf( __( 'Step %1$s of %2$s', 'liberonda-forms' ), $i + 1, count( $form['pages'] ) ) ),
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
				'class'      => esc_attr( trim( 'lbf-section ' . $section['class'] ) ),
				'attributes' => ' data-lbf-section="' . esc_attr( $section['key'] ) . '" data-lbf-form="' . esc_attr( $form['dom'] ) . '"',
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
		$settings = $form['doc']['settings'];
		$row      = isset( $form['row'] ) ? $form['row'] : null;
		return array(
			// Without the name of the field, its boxes say which of them must be filled in.
			'part_marks'    => $settings['required_mark'] && 'hidden' === ( '' !== $field['label_position'] ? $field['label_position'] : $settings['label_position'] ),
			'name'          => 'liberonda_forms[' . ( $row ? $row['key'] . '][' . $row['id'] . '][' : '' ) . $field['key'] . ']',
			'id'            => $form['dom'] . '-' . ( $row ? $row['key'] . '-' . $row['id'] . '-' : '' ) . $field['key'],
			'form'          => $form['dom'],
			'lang'          => $form['lang'],
			'describedby'   => '',
			'invalid'       => false,
			'invalid_parts' => array(),
			// Part => message (escaped), for the boxes that show it under themselves.
			'part_errors'   => array(),
			'required'      => false,
			'label'         => $field['label'],
			// For a field that shows a part of the form itself: the bill.
			'doc'           => $form['doc'],
		);
	}

	/** Whether the field, or the page or section around it, can be hidden or switched off. */
	private static function conditional( array $form, $key ) {
		$changes = array( 'show', 'hide', 'disable' );
		if ( isset( $form['row'] ) ) {
			$row = $form['row'];
			return array_intersect( array_column( $row['fields'][ $key ]['logic'], 'action' ), $changes ) || self::conditional( array_diff_key( $form, array( 'row' => 1 ) ), $row['key'] );
		}
		$fields  = $form['doc']['fields'];
		$parents = Logic::parents( $fields );
		$check   = array();
		foreach ( $fields as $i => $field ) {
			if ( $field['key'] === $key ) {
				$check = array_merge( $parents[ $i ], array( $key ) );
			}
		}
		foreach ( $check as $name ) {
			if ( array_intersect( array_column( $form['fields'][ $name ]['logic'], 'action' ), $changes ) ) {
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
		 * Only code on the site can add this filter. No wp_kses(): it would remove the controls, SVG and data attributes of a form.
		 *
		 * @param string $html    Field, wrapper included.
		 * @param array  $field   The field in the language of the page.
		 * @param int    $form_id Form.
		 */
		$filtered = Submission::filtered( 'liberonda_forms_field_html', $html, $field, (int) $form['id'] );
		return is_string( $filtered ) ? $filtered : $html;
	}

	/** Whether all there is to choose is always on the page: there is no single box for a label to stand in. */
	private static function opened( array $field ) {
		return ( 'date' === $field['type'] && 'inline' === $field['date_look'] ) || ( 'time' === $field['type'] && 'buttons' === $field['time_look'] );
	}

	private static function field_html( array $form, array $field, $show_label ) {
		$type = Fields::get( $field['type'] );
		if ( ! $type || 'page' === $field['type'] ) {
			return '';
		}
		// Nobody has to pay here: the place of the bill is only for who builds the form.
		if ( 'payment' === $field['type'] && ! $form['preview'] && ! Payments\Form_Settings::on( $form['doc'] ) ) {
			return '';
		}
		$ctx    = self::context( $form, $field );
		$result = $form['result'];
		$value  = 'hidden' === $field['type'] ? $field['default'] : Start_Values::printed( $field['default'], array( 'title' => $form['doc']['title'] ) );
		if ( $result && isset( $result['values'] ) && array_key_exists( $field['key'], $result['values'] ) ) {
			$value = $result['values'][ $field['key'] ];
		}
		if ( 'password' === $field['type'] ) {
			$value = '';
		}
		// The name of a control without "liberonda_forms[" and "]".
		$wrap = ' data-lbf-field="' . esc_attr( substr( $ctx['name'], 16, -1 ) ) . '" data-lbf-form="' . esc_attr( $form['dom'] ) . '"';
		if ( $type->silent( $field ) ) {
			return '<div class="lbf-field lbf-t-hidden"' . $wrap . ' hidden>' . $type->control( $field, $value, $ctx ) . '</div>';
		}
		if ( ! $type->is_input() ) {
			$own = Design::field( $field['style'] );
			return '<div class="' . esc_attr( trim( 'lbf-field lbf-t-' . $field['type'] . ' lbf-w-' . $field['width'] . ' ' . $field['class'] . ' ' . $own['class'] ) ) . '"' . self::style( $own ) . $wrap . '>' . $type->control( $field, '', $ctx ) . '</div>';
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
			$ctx['invalid']       = empty( $error['line'] );
			// Of a telephone number the box to put right is the number, not its country.
			$ctx['invalid_parts'] = 'phone' === $field['type'] && ! $parts ? array( 'number' ) : array_keys( $parts );
			$ctx['part_errors']   = self::under_boxes( $type, $field, $parts, $ctx );
			$rest                 = array_diff( array_merge( array( $error['message'] ), array_values( array_diff_key( $parts, $ctx['part_errors'] ) ) ), array_intersect_key( $parts, $ctx['part_errors'] ) );
			$message              = empty( $error['line'] ) ? implode( '<br>', array_map( array( __CLASS__, 'text' ), array_unique( $rest ) ) ) : '';
			if ( '' !== $message ) {
				$ids[] = $ctx['id'] . '-error';
			}
		}
		$line = self::line( $form, $field, $ids );
		$ctx['describedby'] = implode( ' ', $ids );
		// Without the script a rule cannot hide the field, so the browser must not insist on it.
		$marked = $field['required'] && ! self::conditional( $form, $field['key'] );
		// Nor on a row that nobody may need.
		$ctx['required'] = $marked && ( ! isset( $form['row'] ) || $form['row']['needed'] );
		if ( 'repeater' === $field['type'] ) {
			$ctx['rows'] = self::rows( $form, $field, $value, $ctx );
		}
		// The browser counts an emoji as two characters and would cut before the server's limit: the
		// server, and the script, count characters.
		$control = preg_replace( '/(<(?:input|textarea)\b[^<>]*?)\smaxlength="\d+"/', '$1', $type->control( $field, $value, $ctx ) );

		$position = '' !== $field['label_position'] ? $field['label_position'] : $form['doc']['settings']['label_position'];
		$float    = 'top' === $position && 'top' !== $field['label_position'] ? Design::floating( $form['design'], $field['style'] ) : '';
		$position = '' === $float ? $position : 'inside';
		if ( 'inside' === $position && ( ! in_array( $field['type'], self::INSIDE, true ) || ! empty( $field['confirm'] ) || ! empty( $field['other'] ) || self::opened( $field ) ) ) {
			$position = 'top';
			$float    = '';
		}
		// Beside a label, a narrow field would have no room left.
		if ( 'side' === $position && ! in_array( $field['width'], array( 'full', 'two-thirds', 'three-quarters', 'five-sixths' ), true ) ) {
			$position = 'top';
		}
		$classes  = 'lbf-field lbf-t-' . $field['type'] . ' lbf-w-' . $field['width'];
		$classes .= ( in_array( $position, array( 'top', 'hidden' ), true ) || $group || $consent ) ? '' : ' lbf-l-' . $position;
		$classes .= '' === $field['class'] ? '' : ' ' . $field['class'];
		$classes .= '' === $float ? '' : ' lbf-float lbf-float-' . $float;
		$classes .= $show_label && 'hidden' !== $position ? '' : ' lbf-no-label';
		$look     = self::dressed( $field, $control, $ctx['id'], '' !== $float, Design::expand( $form['design'] ) );
		$classes .= $look['class'];

		return $line . Templates::render(
			'field',
			array(
				'class'            => esc_attr( $classes ),
				'attributes'       => $look['style'] . $wrap,
				'group'            => $group,
				'id'               => esc_attr( $ctx['id'] ),
				'label'            => self::text( '' !== $field['label'] ? $field['label'] : $type->name() ),
				// A group cannot be marked as required: where no control of it says so, its name does.
				'said'             => $group && $marked && ! preg_match( '/<(?:input|select|textarea)\b[^<>]*\srequired\b/', $control ) ? ' <span class="lbf-sr">' . esc_html__( '(required)', 'liberonda-forms' ) . '</span>' : '',
				'mark'             => $marked && $form['doc']['settings']['required_mark'] ? ' <span class="lbf-required" aria-hidden="true">*</span>' : '',
				'icon'             => $look['icon'],
				'tooltip'          => $look['tooltip'],
				'control'          => $look['control'],
				'help'             => $help,
				'help_above'       => 'above' === $field['help_position'],
				'inside'           => 'inside' === $position,
				'error'            => $message,
				'label_in_control' => $consent,
			)
		);
	}

	/**
	 * The messages that stand under the box they mean. The control says which boxes it has; those
	 * of a telephone number are drawn as one.
	 */
	private static function under_boxes( $type, array $field, array $parts, array $ctx ) {
		if ( ! $parts || 'phone' === $field['type'] ) {
			return array();
		}
		$parts = array_map( array( __CLASS__, 'text' ), $parts );
		$html  = $type->control( $field, '', array( 'part_errors' => $parts ) + $ctx );
		foreach ( array_keys( $parts ) as $part ) {
			if ( false === strpos( $html, ' id="' . esc_attr( $ctx['id'] . '-' . $part ) . '-error"' ) ) {
				unset( $parts[ $part ] );
			}
		}
		return $parts;
	}

	/**
	 * The line above the first of the products of which one at least must be chosen. When none is,
	 * the line itself is the error. Each of them points to it.
	 */
	private static function line( array $form, array $field, array &$ids ) {
		$group = Fields\Product::one_of( $form['doc']['fields'] );
		if ( ! isset( $group[ $field['key'] ] ) ) {
			return '';
		}
		$id    = $form['dom'] . '-one-of';
		$ids[] = $id;
		if ( key( $group ) !== $field['key'] ) {
			return '';
		}
		$wrong = false;
		foreach ( $form['result'] && isset( $form['result']['errors'] ) ? $form['result']['errors'] : array() as $error ) {
			$wrong = $wrong || ! empty( $error['line'] );
		}
		return '<div class="lbf-field lbf-w-full lbf-one-of" data-lbf-form="' . esc_attr( $form['dom'] ) . '"><span class="' . ( $wrong ? 'lbf-error' : 'lbf-help' ) . '" id="' . esc_attr( $id ) . '">'
			. self::text( rtrim( Fields\Product::none_chosen( $field ), '. ' ) ) . ( $form['doc']['settings']['required_mark'] ? ' <span class="lbf-required" aria-hidden="true">*</span>' : '' ) . '</span></div>';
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
