<?php
/**
 * How much may arrive.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * Files come before the form is sent, from anybody who opened its page. These limits keep one
 * network, or one form, from taking the room of all.
 */
class Upload_Limits {

	/** Limits of the site: files an hour, and bytes that may wait. */
	private static function limits(): array {
		$usual = array( 'hour' => 120, 'waiting' => 2 * GB_IN_BYTES, 'form' => GB_IN_BYTES, 'network' => 512 * MB_IN_BYTES );
		/**
		 * Files one network may send in an hour, and bytes that may wait for a form to be sent: over the
		 * whole site, for one form and from one network. Only bytes that arrived count.
		 *
		 * @param array $limits { hour, waiting, form, network }.
		 */
		return (array) Submission::filtered( 'liberonda_forms_upload_limits', $usual ) + $usual;
	}

	/**
	 * Whether one more file may arrive now.
	 *
	 * @param int   $bytes   Its size.
	 * @param int   $form_id Form.
	 * @param array $field   Field.
	 * @return bool
	 */
	public static function allowed( $bytes, $form_id, array $field ): bool {
		$ip = Counter::client_ip();
		// Behind a proxy that hides them, all visitors look like one.
		$hour = (int) self::limits()['hour'] * ( Counter::is_private( $ip ) ? 10 : 1 );
		if ( ! Counter::attempt( 'upload_' . Counter::hash( Counter::network( $ip ) ), $hour ) ) {
			return false;
		}
		Upload_Store::sweep( 20 );
		return self::room( $bytes, $form_id, self::full( $field ) );
	}

	/** Bytes of a file field that holds all it may. */
	public static function full( array $field ): int {
		return Uploads::largest( $field ) * max( 1, Fields::get( 'file' )->most( $field ) );
	}

	/**
	 * Whether there is room for more bytes.
	 *
	 * @param int $bytes   Bytes.
	 * @param int $form_id Form.
	 * @param int $full    What the owner lets one person send: never too much for one network or one form.
	 * @return bool
	 */
	public static function room( $bytes, $form_id, $full = 0 ): bool {
		$limits = self::limits();
		$now    = Upload_Store::waiting( $form_id );
		$many   = Counter::is_private( Counter::client_ip() ) ? 10 : 1;
		return $now['site'] + $bytes <= (float) $limits['waiting']
			&& $now['form'] + $bytes <= max( (float) $limits['form'], $full )
			&& $now['network'] + $bytes <= max( (float) $limits['network'] * $many, $full );
	}
}
