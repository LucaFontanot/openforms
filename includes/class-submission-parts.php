<?php
/**
 * Where the modules take part in receiving a message.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * The one place where Submission meets restrictions, drafts, payments and statistics. What decides
 * whether a message may come in fails closed: an error there is an error of the submission. What
 * happens after the message is stored can never harm it.
 *
 * @internal
 */
class Submission_Parts {

	/** Modules that may keep the delivery of a stored entry for later, in this order. */
	const WAITING = array( 'Restrictions', 'Payments\\Payments' );

	/** Calls a module, or gives the default back when it is not there. */
	private static function ask( $module, $method, array $args, $default ) {
		$class = __NAMESPACE__ . '\\' . $module;
		return class_exists( $class ) && method_exists( $class, $method ) ? call_user_func_array( array( $class, $method ), $args ) : $default;
	}

	/**
	 * Why this person may not send the form now: text for the visitor, empty when they may.
	 *
	 * @param int   $form_id Form.
	 * @param array $local   Form in the language of the visitor.
	 * @param array $data    Answers; empty when they could not be read.
	 * @param array $post    The request, untrusted.
	 * @param array $meta    As in Submission::process().
	 */
	public static function refusal( $form_id, array $local, array $data, array $post, array $meta ): string {
		return (string) self::ask( 'Restrictions', 'refusal', array( $form_id, $local, $data, $post, $meta ), '' );
	}

	/** Errors of single answers, as Unique::errors(): key => array( message ). */
	public static function errors( $form_id, array $local, array $data, array $post, array $meta ): array {
		return self::ask( 'Restrictions', 'errors', array( $form_id, $local, $data, $post, $meta ), array() )
			+ self::ask( 'Payments\\Payments', 'errors', array( $form_id, $local, $data, $post, $meta ), array() );
	}

	/** Whether messages of this form must be stored one at a time. */
	public static function one_by_one( array $doc ): bool {
		return self::ask( 'Restrictions', 'one_by_one', array( $doc ), false ) || self::ask( 'Payments\\Payments', 'one_by_one', array( $doc ), false );
	}

	/** The entry was stored; still under the lock of the form. */
	public static function stored( array $entry, array $doc, array $post, array $meta ) {
		self::safely( 'Restrictions', 'stored', array( $entry, $doc, $post, $meta ) );
		self::safely( 'Payments\\Payments', 'stored', array( $entry, $doc, $post, $meta ) );
	}

	/** The entry is complete and the lock is open again. */
	public static function finished( array $entry, array $doc, array $post, array $meta ) {
		self::safely( 'Drafts', 'finished', array( $entry, $doc, $post, $meta ) );
		self::safely( 'Stats', 'finished', array( $entry, $doc, $post, $meta ) );
	}

	/**
	 * Whether the e-mails and the services of an entry wait for something: a place, a payment.
	 * The module that said so calls Submission::deliver() again when it is there.
	 */
	public static function waits( array $entry, array $doc ): bool {
		foreach ( self::WAITING as $module ) {
			if ( self::safely( $module, 'waits', array( $entry, $doc ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** What the visitor is told, when a module has something else to say. */
	public static function answer( array $out, array $local, array $entry ): array {
		foreach ( self::WAITING as $module ) {
			$new = self::safely( $module, 'answer', array( $out, $local, $entry ) );
			$out = is_array( $new ) ? $new : $out;
		}
		return $out;
	}

	private static function safely( $module, $method, array $args ) {
		try {
			return self::ask( $module, $method, $args, null );
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			return null;
		}
	}
}
