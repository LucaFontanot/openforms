<?php
/**
 * A person changes or withdraws what they sent.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Answers;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Merge_Tags;

defined( 'ABSPATH' ) || exit;

/**
 * Every action asks again: is the person logged in, is the entry theirs, does the form allow it
 * today, was the button on our page. A changed entry that somebody decided about waits for a new answer.
 *
 * @internal
 */
class Front_Actions {

	/** Fields with a control simple enough to change here; an address or a consent is not changed. */
	const TYPES = array( 'text', 'textarea', 'number', 'url', 'phone', 'date', 'time', 'select', 'radio', 'checkboxes', 'multiselect' );

	/** Messages for the fields, after a try that failed. */
	private static $errors = array();

	/** What the person typed. */
	private static $typed = array();

	/** The entry when it belongs to who is logged in and may still be changed, else null. */
	private static function mine( $id ) {
		$user  = get_current_user_id();
		$entry = $user ? Entries::get( (int) $id ) : null;
		return $entry && (int) $entry['user_id'] === $user && in_array( $entry['status'], array( 'new', 'read', 'archived' ), true ) ? $entry : null;
	}

	/** Fields that may be changed. */
	private static function fields( array $set ) {
		$out = array();
		foreach ( $set['fields'] as $key => $field ) {
			if ( in_array( $field['type'], self::TYPES, true ) && in_array( $key, $set['part']['edit_fields'], true ) ) {
				$out[ $key ] = $field;
			}
		}
		return $out;
	}

	/** Answers a form of ours. */
	public static function handle() {
		if ( empty( $_POST['liberonda_forms_entry_action'] ) || empty( $_POST['liberonda_forms_entry'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked below.
			return;
		}
		$id    = absint( $_POST['liberonda_forms_entry'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$nonce = isset( $_POST['liberonda_forms_entry_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['liberonda_forms_entry_nonce'] ) ) : '';
		$entry = wp_verify_nonce( $nonce, 'liberonda_forms_entry_' . $id ) ? self::mine( $id ) : null;
		$set   = $entry ? Front_Entries::allowed( $entry['form_id'] ) : null;
		$back  = remove_query_arg( array( 'liberonda_forms_edit', 'liberonda_forms_done' ) );
		if ( ! $set || ! $set['part']['own'] ) {
			wp_safe_redirect( add_query_arg( 'liberonda_forms_done', 'no', $back ), 303, 'Liberonda Forms' );
			exit;
		}
		$done = 'no';
		if ( 'withdraw' === $_POST['liberonda_forms_entry_action'] && $set['part']['withdraw'] ) {
			if ( Entries::set_status( $id, 'trash' ) ) {
				Entries::note( $id, __( 'Withdrawn by the person who sent it.', 'liberonda-forms' ), 'event' );
				$done = 'gone';
			}
		} elseif ( 'edit' === $_POST['liberonda_forms_entry_action'] && $set['part']['edit'] ) {
			$raw  = isset( $_POST['liberonda_forms_value'] ) && is_array( $_POST['liberonda_forms_value'] ) ? wp_unslash( $_POST['liberonda_forms_value'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field type cleans its own.
			$done = self::save( $entry, $set, $raw ) ? 'saved' : '';
		}
		if ( '' !== $done ) {
			wp_safe_redirect( add_query_arg( 'liberonda_forms_done', $done, $back ), 303, 'Liberonda Forms' );
			exit;
		}
	}

	/** Writes the changed answers. False when some are wrong. */
	public static function save( array $entry, array $set, array $raw ) {
		self::$errors = array();
		$values       = array();
		foreach ( self::fields( $set ) as $key => $field ) {
			$many           = in_array( $field['type'], array( 'checkboxes', 'multiselect' ), true );
			$value          = isset( $raw[ $key ] ) ? $raw[ $key ] : ( $many ? array() : '' );
			$value          = $many ? array_values( array_filter( (array) $value, 'is_string' ) ) : ( is_scalar( $value ) ? trim( (string) $value ) : '' );
			$values[ $key ] = $value;
			if ( ! empty( $field['required'] ) && in_array( $value, array( '', array() ), true ) ) {
				self::$errors[ $key ] = __( 'Please fill in this field.', 'liberonda-forms' );
			}
		}
		self::$typed = $values;
		if ( self::$errors || ! $values ) {
			return false;
		}
		// Before the answers change: nothing that was accepted for the old ones is given for the new.
		$state = Approval::state( $entry['id'] );
		if ( '' !== $state ) {
			Approval::again( $entry['id'] );
		}
		$done = Answers::edit( $entry, $values );
		if ( is_wp_error( $done ) ) {
			if ( '' !== $state ) {
				Approval::restore( $entry['id'], $state );
			}
			$data         = (array) $done->get_error_data();
			self::$errors = isset( $data['errors'] ) ? (array) $data['errors'] : array( '' => $done->get_error_message() );
			return false;
		}
		if ( '' !== $state ) {
			// Once more, for an answer given to the old words while the new ones were written.
			Approval::again( $entry['id'] );
		}
		return true;
	}

	/** What the last action did. */
	public static function message() {
		$words = array(
			'saved' => __( 'Your changes are saved.', 'liberonda-forms' ),
			'gone'  => __( 'Your entry was withdrawn.', 'liberonda-forms' ),
			'no'    => __( 'This cannot be done any more. Reload the page and try again.', 'liberonda-forms' ),
		);
		$done  = isset( $_GET['liberonda_forms_done'] ) ? sanitize_key( wp_unslash( $_GET['liberonda_forms_done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $words[ $done ] ) ? '<p class="lbf-entries-said" role="status">' . esc_html( $words[ $done ] ) . '</p>' : '';
	}

	/** The buttons of one entry. */
	public static function buttons( array $entry, array $part ) {
		$out = '';
		if ( $part['edit'] && $part['edit_fields'] ) {
			$out .= '<a href="' . esc_url( add_query_arg( 'liberonda_forms_edit', (int) $entry['id'], remove_query_arg( 'liberonda_forms_done' ) ) ) . '">' . esc_html__( 'Change', 'liberonda-forms' ) . '</a> ';
		}
		if ( $part['withdraw'] ) {
			// Asks first without a script: the button is inside a fold.
			$out .= '<details><summary>' . esc_html__( 'Withdraw', 'liberonda-forms' ) . '</summary><form method="post">' . self::hidden( $entry['id'], 'withdraw' )
				. '<button class="lbf-after-button wp-element-button">' . esc_html__( 'Yes, withdraw it', 'liberonda-forms' ) . '</button></form></details>';
		}
		return $out;
	}

	private static function hidden( $id, $action ) {
		return '<input type="hidden" name="liberonda_forms_entry_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="liberonda_forms_entry" value="' . (int) $id . '">'
			. '<input type="hidden" name="liberonda_forms_entry_nonce" value="' . esc_attr( wp_create_nonce( 'liberonda_forms_entry_' . (int) $id ) ) . '">';
	}

	/** The form to change an entry, or '' when none was asked for. */
	public static function form( $form_id, array $set ) {
		$id    = isset( $_GET['liberonda_forms_edit'] ) ? absint( $_GET['liberonda_forms_edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$entry = $id && $set['part']['edit'] ? self::mine( $id ) : null;
		if ( ! $entry || (int) $entry['form_id'] !== (int) $form_id ) {
			return '';
		}
		$out = '';
		foreach ( self::fields( $set ) as $key => $field ) {
			$value = array_key_exists( $key, self::$typed ) ? self::$typed[ $key ] : ( isset( $entry['data'][ $key ] ) ? $entry['data'][ $key ] : '' );
			$out  .= self::control( $key, $field, $value );
		}
		if ( ! $out ) {
			return '';
		}
		$fail = self::$errors ? '<p class="lbf-entries-said is-wrong" role="alert">' . esc_html( isset( self::$errors[''] ) ? self::$errors[''] : __( 'Please check the fields marked below.', 'liberonda-forms' ) ) . '</p>' : '';
		return '<div class="lbf-entries" dir="' . ( Languages::is_rtl( get_locale() ) ? 'rtl' : 'ltr' ) . '">' . $fail . '<form class="lbf-entries-edit" method="post">' . self::hidden( $id, 'edit' ) . $out
			. '<p class="lbf-after-buttons"><button class="lbf-after-button wp-element-button">' . esc_html__( 'Save changes', 'liberonda-forms' ) . '</button> <a href="' . esc_url( remove_query_arg( array( 'liberonda_forms_edit', 'liberonda_forms_done' ) ) ) . '">' . esc_html__( 'Cancel', 'liberonda-forms' ) . '</a></p></form></div>';
	}

	private static function control( $key, array $field, $value ) {
		$id    = 'lbf-edit-' . $key;
		$name  = 'liberonda_forms_value[' . $key . ']';
		$label = Merge_Tags::safe( Merge_Tags::label( $field['label'] ) );
		$wrong = isset( self::$errors[ $key ] ) ? '<p class="lbf-error" id="' . $id . '-e">' . esc_html( self::$errors[ $key ] ) . '</p>' : '';
		$attr  = ' id="' . $id . '" class="lbf-control"' . ( $wrong ? ' aria-invalid="true" aria-describedby="' . $id . '-e"' : '' ) . ( ! empty( $field['required'] ) ? ' required' : '' );
		$list  = isset( $field['options'] ) ? $field['options'] : array();
		$many  = in_array( $field['type'], array( 'checkboxes', 'multiselect' ), true );
		if ( $many || 'radio' === $field['type'] ) {
			$out = '';
			foreach ( $list as $option ) {
				$on   = in_array( (string) $option['value'], array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) ), true );
				$out .= '<label><input type="' . ( $many ? 'checkbox' : 'radio' ) . '" name="' . esc_attr( $name . ( $many ? '[]' : '' ) ) . '" value="' . esc_attr( $option['value'] ) . '"' . checked( $on, true, false ) . '> ' . Merge_Tags::safe( $option['label'] ) . '</label>';
			}
			return '<fieldset><legend>' . $label . '</legend>' . $out . $wrong . '</fieldset>';
		}
		$text = is_scalar( $value ) ? (string) $value : '';
		if ( 'select' === $field['type'] ) {
			$out = '<option value=""></option>';
			foreach ( $list as $option ) {
				$out .= '<option value="' . esc_attr( $option['value'] ) . '"' . selected( (string) $option['value'], $text, false ) . '>' . Merge_Tags::safe( $option['label'] ) . '</option>';
			}
			$out = '<select name="' . esc_attr( $name ) . '"' . $attr . '>' . $out . '</select>';
		} elseif ( 'textarea' === $field['type'] ) {
			$out = '<textarea rows="5" name="' . esc_attr( $name ) . '"' . $attr . '>' . esc_textarea( $text ) . '</textarea>';
		} else {
			$types = array( 'phone' => 'tel', 'date' => 'date', 'time' => 'time', 'url' => 'url' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			$out   = '<input type="' . ( isset( $types[ $field['type'] ] ) ? $types[ $field['type'] ] : 'text' ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $text ) . '"' . $attr . '>';
		}
		return '<p><label for="' . $id . '">' . $label . '</label>' . $out . '</p>' . $wrong;
	}
}
