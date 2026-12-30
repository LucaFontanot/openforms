<?php
/**
 * The anti-bot, for other plugins.
 *
 * @package OpenForms
 */

namespace OpenForms\Api;

use OpenForms\Entries as Store;
use OpenForms\Forms as Form_Store;
use OpenForms\Spam\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Public, semantically versioned. PHP code is trusted: no method looks at the current user.
 */
class Spam {

	/**
	 * Scores answers as the form would, without saving or counting them. Does not check the
	 * current user.
	 *
	 * @param int   $form_id Published form.
	 * @param array $values  Field key => value.
	 * @param array $meta    ip.
	 * @return array|\WP_Error score (0 to 100), reasons (code, points, text), action (accept,
	 *                         challenge or quarantine); opf_not_found.
	 */
	public static function check( $form_id, array $values, array $meta = array() ) {
		if ( ! Args::single( $meta, array( 'ip' ) ) ) {
			return Args::bad();
		}
		$doc = Form_Store::published( Args::id( $form_id ) );
		if ( ! $doc ) {
			return new \WP_Error( 'opf_not_found', __( 'This form is not published.', 'openforms' ), array( 'status' => 404 ) );
		}
		$doc['id'] = (int) $form_id;
		return Guard::assess(
			$doc,
			$values,
			array(),
			array(
				'form_id' => (int) $form_id,
				'source'  => 'api',
				'ip'      => isset( $meta['ip'] ) ? (string) $meta['ip'] : '',
			)
		);
	}

	/**
	 * Says what an entry was, and teaches the word filter. "spam" moves it to spam. "good" lets
	 * it out of quarantine (e-mails are sent) or out of spam. Does not check the current user.
	 *
	 * @param int    $entry_id Entry.
	 * @param string $verdict  "spam" or "good".
	 * @return true|\WP_Error opf_not_found, opf_invalid or opf_status.
	 */
	public static function learn( $entry_id, $verdict ) {
		if ( ! in_array( $verdict, array( 'spam', 'good' ), true ) ) {
			return new \WP_Error( 'opf_invalid', __( 'The verdict is "spam" or "good".', 'openforms' ), array( 'status' => 400 ) );
		}
		if ( ! Store::get( Args::id( $entry_id ) ) ) {
			return new \WP_Error( 'opf_not_found', __( 'This entry does not exist.', 'openforms' ), array( 'status' => 404 ) );
		}
		return Store::judge( (int) $entry_id, 'spam' === $verdict ) ? true : new \WP_Error( 'opf_status', __( 'The status could not be changed.', 'openforms' ), array( 'status' => 400 ) );
	}
}
