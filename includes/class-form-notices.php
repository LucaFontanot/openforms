<?php
/**
 * What other plugins have to say about a form, in the editor.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Advice only: it never stops publishing.
 *
 * @internal
 */
class Form_Notices {

	const PER_PLUGIN = 5;

	const MOST = 20;

	/**
	 * The notes of other plugins, as issues of a form.
	 *
	 * @param array $doc     Clean document.
	 * @param int   $form_id Form, 0 when it is not known.
	 * @return array[] level "advice", code "plugin", message, field "", plugin, and url when there is one.
	 */
	public static function issues( array $doc, $form_id ) {
		/**
		 * Filters the notes shown about a form in the editor.
		 *
		 * @param array $notices Each { plugin, message, url? }: plain text; url only inside wp-admin.
		 * @param array $doc     The document of the form.
		 * @param int   $form_id Its id, 0 when not known.
		 */
		$notices = Submission::filtered( 'liberonda_forms_form_notices', array(), $doc, (int) $form_id );
		$count   = array();
		$out     = array();
		foreach ( is_array( $notices ) ? $notices : array() as $notice ) {
			$plugin  = is_array( $notice ) && isset( $notice['plugin'] ) ? self::plain( $notice['plugin'], 60 ) : '';
			$message = is_array( $notice ) && isset( $notice['message'] ) ? self::plain( $notice['message'], 500 ) : '';
			if ( '' === $plugin || '' === $message || ( isset( $count[ $plugin ] ) && $count[ $plugin ] >= self::PER_PLUGIN ) ) {
				continue;
			}
			$count[ $plugin ] = isset( $count[ $plugin ] ) ? $count[ $plugin ] + 1 : 1;

			$item = array(
				'level'   => 'advice',
				'code'    => 'plugin',
				'message' => $message,
				'field'   => '',
				'plugin'  => $plugin,
			);
			$url  = isset( $notice['url'] ) && is_string( $notice['url'] ) ? $notice['url'] : '';
			// "..": an address that only begins like the panel's.
			if ( 0 === strpos( $url, admin_url() ) && false === strpos( rawurldecode( $url ), '..' ) ) {
				$item['url'] = esc_url_raw( $url );
			}
			$out[] = $item;
			if ( count( $out ) >= self::MOST ) {
				break;
			}
		}
		return $out;
	}

	/** One line without markup, not too long. */
	private static function plain( $text, $length ) {
		return is_string( $text ) ? Entries::cut( Schema::line( wp_strip_all_tags( $text, true ) ), $length ) : '';
	}
}
