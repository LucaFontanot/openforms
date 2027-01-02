<?php
/**
 * What happens after a form is sent.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Form_Parts;
use Liberonda\Forms\Logic;
use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Starts the parts of the tab "After sending" and runs them for every accepted entry. Each part
 * is off until the owner turns it on in the form, and may have a condition of its own.
 */
class After {

	/** Part of the settings => class with clean(), texts() and, where something runs at once, run(). */
	const PARTS = array(
		'download' => Downloads::class,
		'pdf'      => Pdf::class,
		'calendar' => Calendar::class,
		'account'  => Accounts::class,
		'post'     => Posts::class,
		'approval' => Approval::class,
		'front'    => Front_Entries::class,
	);

	/** In this order: an account must be there before a post of its owner. */
	const RUNS = array( 'account', 'post', 'download' );

	/** Add hooks. */
	public static function init() {
		foreach ( self::PARTS as $name => $class ) {
			Form_Parts::add( $name, array( $class, 'clean' ), array( $class, 'texts' ) );
			$class::init();
		}
		Vault::init();
		Rest_After::init();
		add_action( 'liberonda_forms_entry_created', array( self::class, 'created' ), 5, 2 );
		add_action( 'liberonda_forms_entry_confirmed', array( self::class, 'confirmed' ), 10, 1 );
		add_action( 'liberonda_forms_entry_approved', array( self::class, 'approved' ), 5, 1 );
		add_action( 'init', array( self::class, 'script' ), 6 );
	}

	/** The script of the thank-you screen and of the tables, queued only where it is used. */
	public static function script() {
		$url = \Liberonda\Forms\Assets::url( 'after' );
		if ( $url ) {
			wp_register_script( 'liberonda_forms_after', $url, array(), null, array( 'strategy' => 'defer', 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion, WordPress.Arrays.ArrayDeclarationSpacing
		}
	}

	/** Whether a part is on for an entry. $doc is the version the entry was sent with. */
	public static function active( array $doc, $name, array $entry ) {
		$part = isset( $doc['settings'][ $name ] ) ? $doc['settings'][ $name ] : array();
		return ! empty( $part['enabled'] ) && self::fits( isset( $part['when'] ) ? $part['when'] : null, $doc, $entry );
	}

	/** Whether the answers meet a condition; no condition is always met. */
	public static function fits( $when, array $doc, array $entry ) {
		return empty( $when ) || Logic::test( $when, Entries::values( $doc, $entry['data'] ), $doc['fields'] );
	}

	/** The parts that act at once. One that fails leaves the others, and the message, alone. */
	public static function created( $entry, $doc ) {
		try {
			if ( Approval::needed( (array) $doc, (array) $entry ) ) {
				Approval::wait( (int) $entry['id'] );
			}
		} catch ( \Throwable $e ) {
			Submission::log( $e );
		}
		foreach ( self::RUNS as $name ) {
			self::attempt( $name, 'run', (array) $entry, (array) $doc );
		}
		Secrets::drop( isset( $entry['id'] ) ? (int) $entry['id'] : 0 );
	}

	/** The sender opened the link that proves the address. Takes an id or an entry. */
	public static function confirmed( $entry ) {
		$entry = Entries::get( is_array( $entry ) ? (int) $entry['id'] : (int) $entry );
		if ( $entry ) {
			foreach ( array( 'account', 'download' ) as $name ) {
				self::attempt( $name, 'released', $entry, Entries::doc( $entry ) );
			}
		}
	}

	/**
	 * Tries the steps that failed once more.
	 *
	 * @return bool Whether there were any.
	 */
	public static function again( array $entry ) {
		$steps = State::failures( $entry['id'] );
		if ( ! $steps ) {
			return false;
		}
		// In the usual order, whichever failed first.
		foreach ( array_intersect( self::RUNS, $steps ) as $name ) {
			self::attempt( $name, 'released', $entry, Entries::doc( $entry ) );
		}
		return true;
	}

	/** An administrator said yes: what waited for it happens now. */
	public static function approved( $entry ) {
		$entry = Entries::get( is_array( $entry ) ? (int) $entry['id'] : (int) $entry );
		if ( $entry ) {
			foreach ( array( 'account', 'post', 'download' ) as $name ) {
				self::attempt( $name, 'released', $entry, Entries::doc( $entry ) );
			}
		}
	}

	private static function attempt( $name, $method, array $entry, array $doc ) {
		try {
			if ( self::active( $doc, $name, $entry ) ) {
				call_user_func( array( self::PARTS[ $name ], $method ), $entry, $doc );
			}
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			State::failed( $entry['id'], $name );
			/* translators: %s: what was being done, for example "download". */
			Entries::note( $entry['id'], sprintf( __( 'After sending: "%s" did not work because of an error on the site.', 'liberonda-forms' ), $name ), 'event', 0 );
		}
	}

	/** What the editor needs to know. */
	public static function panel_data() {
		if ( ! current_user_can( 'liberonda_forms_manage_forms' ) ) {
			// The list of entries offers the PDFs to those who read them.
			return current_user_can( 'liberonda_forms_read_entries' ) ? array(
				'pdf' => array(
					'nonce' => wp_create_nonce( 'liberonda_forms_pdf' ),
					'post'  => admin_url( 'admin-post.php' ),
				),
			) : array();
		}
		return array(
			'roles'      => Roles_Allowed::names(),
			'accounts'   => current_user_can( 'create_users' ),
			'types'      => Posts::types(),
			'users'      => Posts::authors(),
			'pdf'        => Pdf::panel_data(),
			'defaults'   => array(
				'download' => Downloads::words(),
				'approval' => Approval::words(),
				'account'  => Accounts::words(),
			),
			'max_file'   => (int) wp_max_upload_size(),
			'can_upload' => current_user_can( 'upload_files' ),
		);
	}
}
