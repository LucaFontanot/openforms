<?php
/**
 * History of a form: who changed it through an AI assistant.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * The last changes of each form, kept in one option per form.
 *
 * @internal
 */
class Form_Log {

	const KEEP = 100;

	/** Add a line for the current user. */
	public static function add( $form_id, $text ) {
		$lines   = (array) get_option( 'liberonda_forms_form_log_' . (int) $form_id, array() );
		$lines[] = array(
			'user_id' => get_current_user_id(),
			'text'    => $text,
			'time'    => current_time( 'mysql', true ),
		);
		update_option( 'liberonda_forms_form_log_' . (int) $form_id, array_slice( $lines, -self::KEEP ), false );
	}

	/** Lines, newest first: { user, text, created_at (UTC) }. */
	public static function read( $form_id ) {
		$out = array();
		foreach ( array_reverse( (array) get_option( 'liberonda_forms_form_log_' . (int) $form_id, array() ) ) as $line ) {
			$user  = get_userdata( $line['user_id'] );
			$out[] = array(
				'user'       => $user ? $user->display_name : '',
				'text'       => $line['text'],
				'created_at' => $line['time'],
			);
		}
		return $out;
	}
}
