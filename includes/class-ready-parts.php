<?php
/**
 * What the ready forms are made of.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Short names for the parts that many ready forms share, so that a file of data/templates/ reads
 * as the forms do. The keys are those of the document: see Schema.
 */
class Ready_Parts {

	/** A field. */
	public static function field( $key, $type, $label, array $more = array() ) {
		return array_merge(
			array(
				'key'   => $key,
				'type'  => $type,
				'label' => $label,
			),
			$more
		);
	}

	/**
	 * A field with choices.
	 *
	 * @param string $key     Key.
	 * @param string $type    Type.
	 * @param string $label   Label.
	 * @param array  $choices Value => label, or value => label and the other keys of a choice.
	 * @param array  $more    Other settings.
	 * @return array
	 */
	public static function pick( $key, $type, $label, array $choices, array $more = array() ) {
		$options = array();
		foreach ( $choices as $value => $choice ) {
			$options[] = array( 'value' => (string) $value ) + ( is_array( $choice ) ? $choice : array( 'label' => $choice ) );
		}
		return self::field( $key, $type, $label, array( 'options' => $options ) + $more );
	}

	/** A choice with an icon, and an amount for calculations. */
	public static function choice( $label, $icon = '', $amount = '', $description = '' ) {
		return array_filter( compact( 'label', 'icon', 'amount', 'description' ), 'strlen' );
	}

	/** A table: row => label, column => label. */
	public static function table( $key, $label, array $rows, array $columns, array $more = array() ) {
		$list = array();
		foreach ( $rows as $value => $text ) {
			$list[] = array(
				'value' => $value,
				'label' => $text,
			);
		}
		return self::pick( $key, 'matrix', $label, $columns, array( 'matrix_rows' => $list ) + $more );
	}

	/** First and last name. */
	public static function name( array $more = array() ) {
		return self::field( 'name', 'name', __( 'Name', 'liberonda-forms' ), $more + array( 'required' => true ) );
	}

	/** The address that answers go to. */
	public static function email( array $more = array() ) {
		return self::field( 'email', 'email', __( 'E-mail', 'liberonda-forms' ), $more + array( 'required' => true, 'width' => 'half', 'icon' => 'mail' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	}

	/** A number to call. */
	public static function phone( array $more = array() ) {
		return self::field( 'phone', 'phone', __( 'Phone', 'liberonda-forms' ), $more + array( 'width' => 'half' ) );
	}

	/** A longer answer. */
	public static function words( $key, $label, array $more = array() ) {
		return self::field( $key, 'textarea', $label, $more + array( 'rows' => 4 ) );
	}

	/** Fields that are filled in as often as needed. */
	public static function group( $key, $label, array $fields, array $more = array() ) {
		return self::field( $key, 'repeater', $label, array( 'fields' => $fields ) + $more );
	}

	/** A title inside the form. */
	public static function title( $key, $label ) {
		return self::field( $key, 'heading', $label );
	}

	/** Text inside the form. */
	public static function note( $key, $text, $tone = '' ) {
		$more = array( 'content' => '<p>' . $text . '</p>' );
		return '' === $tone ? self::field( $key, 'paragraph', '', $more ) : self::field( $key, 'alert', '', $more + array( 'tone' => $tone ) );
	}

	/**
	 * What somebody must know about health, asked only after a yes and with a consent of its own.
	 *
	 * @param string $question Yes or no question that tells no detail.
	 * @param string $label    What is asked after a yes.
	 * @param string $consent  Purpose, as the person accepts it.
	 * @param array  $also     Rule that must be true as well.
	 * @return array[] Three fields.
	 */
	public static function health( $question, $label, $consent, array $also = array() ) {
		$first = $also ? array( 'logic' => array( self::action( 'show', $also ) ) ) : array();
		$then  = self::show( 'has_health', '1' );
		return array(
			self::field( 'has_health', 'toggle', $question, $first ),
			self::words( 'health', $label, array( 'required' => true, 'rows' => 2, 'sensitive' => true, 'logic' => $then ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			self::field( 'health_consent', 'privacy', $consent, array( 'required' => true, 'logic' => $then ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		);
	}

	/** Settings of a product that belongs to a group of which at least one must be chosen. */
	const ONE_OF = array( 'one_of' => true );


	/** One rule of a condition. */
	public static function rule( $field, $value, $op = 'is' ) {
		return compact( 'field', 'op', 'value' );
	}

	/** A condition: all of the rules. */
	public static function all( array ...$rules ) {
		return array(
			'match' => 'all',
			'rules' => $rules,
		);
	}

	/** What makes a field appear: one answer, or one of several. */
	public static function show( $field, $value ) {
		return array( self::action( 'show', self::rule( $field, $value, is_array( $value ) ? 'in' : 'is' ) ) );
	}

	/** Something a field does when a rule is true. */
	public static function action( $action, array $rule, $value = '' ) {
		return array(
			'action' => $action,
			'when'   => self::all( $rule ),
			'value'  => $value,
		);
	}

	/** Paragraphs. */
	private static function paragraphs( array $lines ) {
		return '<p>' . implode( '</p><p>', $lines ) . '</p>';
	}

	/**
	 * The document of a ready form.
	 *
	 * @param array $form name, preset, fields, submit, subject (of the e-mail to the owner), thanks, and when it differs:
	 *                    lead (first line of that e-mail), letter { subject, title, lines, theme, answers, confirmed } to the person,
	 *                    settings, screen (of the last message), confirmations before it, consent (false: no box for the privacy policy),
	 *                    examples (true: legal or health texts, see Ready_Forms::gallery(); never part of the document).
	 * @return array
	 */
	public static function doc( array $form ) {
		$fields = $form['fields'];
		if ( ! isset( $form['consent'] ) || $form['consent'] ) {
			$fields[] = self::field( 'privacy', 'privacy', __( 'I have read the [privacy policy](privacy).', 'liberonda-forms' ), array( 'required' => true ) );
		}
		$mails = array( self::to_owner( $form, $fields ) );
		if ( isset( $form['letter'] ) ) {
			$mails[] = self::to_person( $form['letter'], $fields );
		}
		return array(
			'title'         => $form['name'],
			'fields'        => $fields,
			'design'        => array( 'preset' => $form['preset'] ),
			'settings'      => array( 'submit' => $form['submit'] ) + ( isset( $form['settings'] ) ? $form['settings'] : array() ),
			'notifications' => $mails,
			'confirmations' => array_merge(
				isset( $form['confirmations'] ) ? $form['confirmations'] : array(),
				array( array( 'message' => self::paragraphs( (array) $form['thanks'] ) ) + ( isset( $form['screen'] ) ? $form['screen'] : array() ) )
			),
		);
	}

	private static function to_owner( array $form, array $fields ) {
		return array(
			'id'        => 'n00000a',
			'name'      => __( 'To me', 'liberonda-forms' ),
			'to'        => array( '{site:email}' ),
			'reply_to'  => in_array( 'email', array_column( $fields, 'key' ), true ) ? 'email' : '',
			'subject'   => $form['subject'],
			'preheader' => __( 'Received on {entry:date}', 'liberonda-forms' ),
			'format'    => 'blocks',
			'blocks'    => array(
				array(
					'id'   => 'b000001',
					'type' => 'heading',
					'text' => '{form:title}',
				),
				array(
					'id'   => 'b000002',
					'type' => 'text',
					'html' => self::paragraphs( array( isset( $form['lead'] ) ? $form['lead'] : __( 'Somebody filled in this form on {entry:date}.', 'liberonda-forms' ) ) ),
				),
				array(
					'id'     => 'b000003',
					'type'   => 'answers',
					'layout' => 'table',
				),
				array(
					'id'    => 'b000004',
					'type'  => 'button',
					'label' => __( 'Open the entry', 'liberonda-forms' ),
					'url'   => '{entry:link}',
				),
			),
		);
	}

	private static function to_person( array $letter, array $fields ) {
		$places = array_flip( array_column( $fields, 'key' ) );
		$needed = ! empty( $fields[ $places['email'] ]['required'] );
		$hello  = isset( $places['name'] ) ? __( 'Hello {field:name},', 'liberonda-forms' ) : __( 'Hello,', 'liberonda-forms' );
		$blocks = array(
			array(
				'type' => 'heading',
				'text' => $letter['title'],
			),
			array(
				'type' => 'text',
				'html' => self::paragraphs( array_merge( array( $hello ), $letter['lines'] ) ),
			),
		);
		if ( ! empty( $letter['answers'] ) ) {
			$blocks[] = array(
				'type'   => 'answers',
				'layout' => 'cards',
			) + ( is_array( $letter['answers'] ) ? array( 'fields' => $letter['answers'] ) : array() );
		}
		$blocks[] = array(
			'type' => 'signature',
			'name' => '{site:name}',
			'role' => '{site:email}',
		);
		foreach ( $blocks as $i => $block ) {
			$blocks[ $i ] = array( 'id' => sprintf( 'b00001%x', $i ) ) + $block;
		}
		return array(
			'id'      => 'n00000b',
			'name'    => __( 'To the person', 'liberonda-forms' ),
			'to'      => array( '{field:email}' ),
			// Without an address there is nobody to write to.
			'when'    => $needed ? null : self::all( self::rule( 'email', '', 'filled' ) ),
			'subject' => $letter['subject'],
			'format'  => 'blocks',
			'blocks'  => $blocks,
			'look'    => array( 'theme' => isset( $letter['theme'] ) ? $letter['theme'] : 'letter' ),
			// Sent when the address is confirmed.
			'confirmed' => ! empty( $letter['confirmed'] ),
		);
	}
}
