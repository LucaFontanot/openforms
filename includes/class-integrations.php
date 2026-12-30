<?php
/**
 * Runs the integrations of other plugins, as surely as mail.
 *
 * @package OpenForms
 */

namespace OpenForms;

use OpenForms\Api\Integration;
use OpenForms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a queue of its own, claimed row by row.

/**
 * A run is written down when the entry is accepted and made after the visitor has the answer.
 *
 * @internal Other plugins use OpenForms\Api\Integrations.
 */
class Integrations {

	/** Runs the table did not accept. */
	const SPILL = 'opf_job_retry';

	/** Prefix of the site settings of one integration. */
	const OPTION = 'opf_integration_';

	/** next_at of a run that waits for its entry to leave spam, quarantine or the trash. */
	const PARKED = '9999-12-31 00:00:00';

	const INLINE_LIMIT  = 5;
	const INLINE_BUDGET = 10;

	/** @var Integration[]|null */
	private static $types = null;

	private static $pending = false;

	/** Add hooks. */
	public static function init() {
		add_action( 'opf_mail_event', array( self::class, 'cron' ), 20 );
		add_action( 'admin_init', array( self::class, 'catch_up' ) );
		add_action( 'openforms_entry_status_changed', array( self::class, 'status_changed' ), 10, 2 );
	}

	/** As Api\Integrations::register(). */
	public static function register( $class ) {
		if ( is_string( $class ) && class_exists( $class ) && is_subclass_of( $class, Integration::class ) ) {
			$reflection = new \ReflectionClass( $class );
			$class      = $reflection->isInstantiable() ? new $class() : null;
		}
		if ( ! $class instanceof Integration ) {
			return new \WP_Error( 'opf_integration_class', __( 'An integration must be a class that extends OpenForms\Api\Integration.', 'openforms' ), array( 'status' => 400 ) );
		}
		$id = $class->id();
		if ( ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $id ) ) {
			return new \WP_Error( 'opf_integration_id', __( 'The id of an integration has up to 64 lowercase letters, numbers, - and _.', 'openforms' ), array( 'status' => 400 ) );
		}
		if ( ! did_action( 'init' ) && ! did_action( 'openforms_register_integrations' ) ) {
			add_action(
				'openforms_register_integrations',
				static function () use ( $class ) {
					self::register( $class );
				}
			);
			return true;
		}
		self::load();
		if ( isset( self::$types[ $id ] ) ) {
			/* translators: %s: id of an integration. */
			return new \WP_Error( 'opf_registered', sprintf( __( 'An integration named "%s" is already registered.', 'openforms' ), $id ), array( 'status' => 409 ) );
		}
		self::$types[ $id ] = $class;
		return true;
	}

	private static function load() {
		if ( null === self::$types ) {
			self::$types = array();
			Hooks::action( 'openforms_register_integrations' );
		}
	}

	/** @return Integration[] By id. */
	public static function all() {
		self::load();
		return self::$types;
	}

	/** @return Integration|null */
	public static function get( $id ) {
		self::load();
		return is_string( $id ) && isset( self::$types[ $id ] ) ? self::$types[ $id ] : null;
	}

	/** Call a method of another plugin; its fault is not ours. */
	public static function ask( Integration $integration, $method, $fallback ) {
		try {
			return $integration->$method();
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			return $fallback;
		}
	}

	/** What the panel and the API show of one integration. */
	public static function describe( Integration $integration ) {
		return array(
			'id'            => $integration->id(),
			'name'          => (string) self::ask( $integration, 'name', $integration->id() ),
			'description'   => (string) self::ask( $integration, 'description', '' ),
			'settings'      => Integration_Settings::schema( $integration, 'settings' ),
			'site_settings' => Integration_Settings::schema( $integration, 'site_settings' ),
			'configured'    => (bool) self::ask( $integration, 'configured', false ),
		);
	}

	/** Cleans the "integrations" key of a form document: id => { enabled, settings }. */
	public static function sanitize_config( $raw ) {
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id => $item ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $id ) ) {
				continue;
			}
			$item        = (array) $item;
			$settings    = isset( $item['settings'] ) ? (array) $item['settings'] : array();
			$integration = self::get( $id );
			$out[ $id ]  = array(
				'enabled'  => ! empty( $item['enabled'] ) && rest_sanitize_boolean( $item['enabled'] ),
				// A plugin that is switched off keeps what the owner wrote.
				'settings' => $integration ? Integration_Settings::values( Integration_Settings::schema( $integration, 'settings' ), $settings ) : (array) Schema::deep( $settings ),
			);
		}
		return $out;
	}

	/** Site settings with defaults, secrets included. */
	public static function site_values( Integration $integration ) {
		return Integration_Settings::values( Integration_Settings::schema( $integration, 'site_settings' ), (array) get_option( self::OPTION . $integration->id(), array() ) );
	}

	/** Change some site settings. */
	public static function save_site( Integration $integration, array $partial ) {
		$schema  = Integration_Settings::schema( $integration, 'site_settings' );
		$unknown = array_diff( array_keys( $partial ), array_column( $schema, 'key' ) );
		if ( $unknown ) {
			/* translators: %s: names of settings. */
			return new \WP_Error( 'opf_unknown_key', sprintf( __( 'These settings do not exist: %s.', 'openforms' ), implode( ', ', $unknown ) ), array( 'status' => 400 ) );
		}
		foreach ( $partial as $value ) {
			// An array would be cleaned to an empty text and wipe what is stored.
			if ( null !== $value && ! is_scalar( $value ) ) {
				return new \WP_Error( 'opf_invalid', __( 'A setting is a text, a number or a yes or no.', 'openforms' ), array( 'status' => 400 ) );
			}
		}
		update_option( self::OPTION . $integration->id(), Integration_Settings::values( $schema, array_merge( self::site_values( $integration ), $partial ) ), false );
		return true;
	}

	/** Write down the runs of an accepted entry. */
	public static function queue( array $entry, array $doc ) {
		$wanted = isset( $doc['integrations'] ) ? (array) $doc['integrations'] : array();
		$any    = false;
		// A check of another plugin threw: nothing leaves the site until a person says so.
		$unchecked = ! empty( $entry['meta']['openforms']['unchecked'] );
		foreach ( $wanted as $id => $item ) {
			if ( empty( $item['enabled'] ) ) {
				continue;
			}
			$job = array( (int) $entry['id'], (int) $entry['form_id'], (string) $id, $unchecked );
			if ( ! self::insert( $job ) ) {
				self::spill( array_merge( self::spilled(), array( $job ) ) );
			}
			$any = true;
		}
		if ( $any && ! $unchecked ) {
			self::later();
		}
	}

	/** True when the run is in the table, written now or before. */
	private static function insert( array $job ) {
		global $wpdb;
		$now    = current_time( 'mysql', true );
		$held   = ! empty( $job[3] );
		$status = $held ? 'failed' : 'queued';
		$why    = $held ? __( 'Not sent: a check of another plugin failed for this entry. Look at it, then use "Try again".', 'openforms' ) : '';
		$hidden = $wpdb->suppress_errors( true );
		// The unique key makes a second request for the same run change nothing.
		$done = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (entry_id, form_id, integration, status, attempts, last_error, next_at, created_at) VALUES (%d, %d, %s, %s, 0, %s, %s, %s)", Install::table( 'jobs' ), $job[0], $job[1], $job[2], $status, $why, $now, $now ) );
		$wpdb->suppress_errors( $hidden );
		return false !== $done;
	}

	private static function spilled() {
		return array_values( array_filter( (array) get_option( 'opf_job_retry', array() ), 'is_array' ) );
	}

	private static function spill( array $jobs ) {
		if ( $jobs ) {
			update_option( 'opf_job_retry', array_slice( array_values( $jobs ), -1000 ), false );
		} else {
			delete_option( 'opf_job_retry' );
		}
	}

	private static function retry_spilled() {
		if ( ! self::spilled() || ! Counter::lock( 'jobspill', 0 ) ) {
			return;
		}
		self::spill(
			array_filter(
				self::spilled(),
				static function ( $job ) {
					return ! self::insert( $job );
				}
			)
		);
		Counter::unlock( 'jobspill' );
	}

	/** Forget what waits for a deleted entry. */
	public static function forget_entry( $entry_id ) {
		self::forget( 0, (int) $entry_id );
	}

	/** As forget_entry(), for a whole form. */
	public static function forget_form( $form_id ) {
		self::forget( 1, (int) $form_id );
	}

	private static function forget( $position, $id ) {
		$jobs = self::spilled();
		if ( $jobs ) {
			self::spill(
				array_filter(
					$jobs,
					static function ( $job ) use ( $position, $id ) {
						return (int) $job[ $position ] !== $id;
					}
				)
			);
		}
	}

	/** Make the runs once the visitor has the answer. */
	public static function later() {
		if ( ! self::$pending && Submission::filtered( 'openforms_send_after_response', true ) ) {
			self::$pending = true;
			// After the mail, which closes the connection when it has something to send.
			add_action( 'shutdown', array( self::class, 'on_shutdown' ), 110 );
		}
	}

	/** The same decision as for mail: WP-Cron only when it is known to run. */
	public static function on_shutdown() {
		self::$pending = false;
		if ( Submission::filtered( 'openforms_mail_in_background', Mail_Cron::background() ) ) {
			wp_schedule_single_event( time(), 'opf_mail_event', array( 'now' ) );
			spawn_cron();
			return;
		}
		ignore_user_abort( true );
		$here = After_Response::can_run_here();
		if ( $here && function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( $here && function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}
		Mail_Cron::ask();
		if ( ! $here ) {
			After_Response::knock();
			return;
		}
		if ( Counter::lock( 'jobrun', 0 ) ) {
			try {
				self::run( self::INLINE_LIMIT, self::INLINE_BUDGET );
			} finally {
				Counter::unlock( 'jobrun' );
			}
		}
	}

	/** A run that waited for its entry can go again. */
	public static function status_changed( $entry_id, $status ) {
		global $wpdb;
		if ( in_array( $status, array( 'new', 'read', 'archived' ), true ) && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE entry_id = %d AND next_at = %s LIMIT 1', Install::table( 'jobs' ), $entry_id, self::PARKED ) ) ) {
			self::unpark();
			self::later();
		}
	}

	/** Runs whose entry is back in the inbox are due again. */
	private static function unpark() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE %i j JOIN %i e ON e.id = j.entry_id SET j.next_at = %s WHERE j.status = 'queued' AND j.next_at = %s AND e.status IN ('new','read','archived')", Install::table( 'jobs' ), Install::table( 'entries' ), current_time( 'mysql', true ), self::PARKED ) );
	}

	/** Runs that are overdue are made when this request ends. */
	public static function catch_up() {
		global $wpdb;
		$late = gmdate( 'Y-m-d H:i:s', time() - MINUTE_IN_SECONDS );
		if ( self::spilled() || $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE status IN ('queued','running') AND next_at <= %s LIMIT 1", Install::table( 'jobs' ), $late ) ) ) {
			self::later();
		}
	}

	/** Cron entry point. */
	public static function cron() {
		self::run( 50 );
	}

	/**
	 * Make the due runs.
	 *
	 * @param int $limit  Most runs.
	 * @param int $budget Seconds after which no further run is started, 0 for no limit.
	 * @return int How many were done.
	 */
	public static function run( $limit = 20, $budget = 0 ) {
		global $wpdb;
		self::retry_spilled();
		$table = Install::table( 'jobs' );
		$now   = current_time( 'mysql', true );
		self::unpark();
		// A process that died while running leaves its row behind; it counts as a failed attempt.
		// One that is only slow still holds the lock of its run.
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'running' AND next_at <= %s", $table, $now ) ) as $id ) {
			if ( Counter::lock( 'job' . (int) $id, 0 ) ) {
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = IF(attempts > %d, 'failed', 'queued') WHERE id = %d AND status = 'running' AND next_at <= %s", $table, count( Mailer::DELAYS ), $id, $now ) );
				Counter::unlock( 'job' . (int) $id );
			}
		}
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'queued' AND next_at <= %s ORDER BY next_at, id LIMIT %d", $table, $now, $limit ) );
		$done  = 0;
		$start = microtime( true );
		foreach ( $ids as $id ) {
			if ( $budget && microtime( true ) - $start >= $budget ) {
				break;
			}
			$done += self::one( (int) $id ) ? 1 : 0;
		}
		return $done;
	}

	private static function one( $id ) {
		// Held for as long as the run lasts; the database frees it if the process dies.
		if ( ! Counter::lock( 'job' . $id, 0 ) ) {
			return false;
		}
		try {
			return self::attempt( $id );
		} finally {
			Counter::unlock( 'job' . $id );
		}
	}

	/** Put a claimed run back without counting the attempt. */
	private static function postpone( array $job, $until ) {
		global $wpdb;
		$wpdb->update(
			Install::table( 'jobs' ),
			array(
				'status'   => 'queued',
				'attempts' => (int) $job['attempts'] - 1,
				'next_at'  => $until,
			),
			array( 'id' => (int) $job['id'] )
		);
		return false;
	}

	private static function attempt( $id ) {
		global $wpdb;
		$table = Install::table( 'jobs' );
		$now   = current_time( 'mysql', true );
		$until = gmdate( 'Y-m-d H:i:s', time() + 10 * MINUTE_IN_SECONDS );
		// A single statement, so two processes never make the same run.
		if ( 1 !== $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'running', attempts = attempts + 1, next_at = %s WHERE id = %d AND status = 'queued' AND next_at <= %s", $table, $until, $id, $now ) ) ) {
			return false;
		}
		$job   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
		$entry = $job ? Entries::get( (int) $job['entry_id'] ) : null;
		if ( ! $entry ) {
			$wpdb->delete( $table, array( 'id' => $id ) );
			return false;
		}
		$integration = self::get( $job['integration'] );
		if ( ! $integration || ! self::ask( $integration, 'configured', false ) ) {
			// Its plugin is switched off or not set up: wait for it.
			return self::postpone( $job, gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS ) );
		}
		if ( in_array( $entry['status'], array( 'spam', 'quarantine', 'trash' ), true ) ) {
			return self::postpone( $job, self::PARKED );
		}
		$doc  = Entries::doc( $entry );
		$site = self::site_values( $integration );
		if ( ! $doc ) {
			return self::finish( $job, $integration, new \WP_Error( 'opf_no_form', __( 'The form of this entry is gone.', 'openforms' ), array( 'retry' => false ) ), array() );
		}
		$form = isset( $doc['integrations'][ $job['integration'] ]['settings'] ) ? (array) $doc['integrations'][ $job['integration'] ]['settings'] : array();
		// Whatever it prints must not become part of an answer.
		$level = ob_get_level();
		ob_start();
		$thrown = null;
		try {
			$result = Languages::in(
				empty( $doc['language'] ) ? get_locale() : $doc['language'],
				static function () use ( $integration, $entry, $doc, $site, $form ) {
					$settings = array_merge( $site, Integration_Settings::values( Integration_Settings::schema( $integration, 'settings' ), $form ) );
					return $integration->run( Api\Entries::shape( $entry ), array( 'id' => $entry['form_id'] ) + $doc, $settings );
				}
			);
		} catch ( \Throwable $e ) {
			$thrown = $e;
			$result = new \WP_Error( 'opf_exception', $e->getMessage() );
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
		$secrets = self::secrets( $integration, $site );
		if ( $thrown && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'OpenForms: ' . Redactor::redact( $thrown->getMessage(), $secrets ) . ' in ' . $thrown->getFile() . ':' . $thrown->getLine() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
		return self::finish( $job, $integration, $result, $secrets );
	}

	/** Values that must not be written anywhere else. */
	private static function secrets( Integration $integration, array $site ) {
		$out = array();
		foreach ( Integration_Settings::schema( $integration, 'site_settings' ) as $item ) {
			if ( 'secret' === $item['type'] && ! empty( $site[ $item['key'] ] ) ) {
				$out[] = (string) $site[ $item['key'] ];
			}
		}
		return $out;
	}

	private static function finish( array $job, Integration $integration, $result, array $secrets ) {
		global $wpdb;
		$ok    = true === $result || null === $result || is_string( $result );
		$retry = false;
		$text  = is_string( $result ) ? $result : '';
		if ( ! $ok ) {
			$text  = is_wp_error( $result ) ? $result->get_error_message() : '';
			$data  = is_wp_error( $result ) ? (array) $result->get_error_data() : array();
			$retry = ( ! isset( $data['retry'] ) || $data['retry'] ) && (int) $job['attempts'] <= count( Mailer::DELAYS );
		}
		// A service may repeat the key it was given.
		$text = Redactor::redact( wp_strip_all_tags( Redactor::redact( $text, $secrets ) ), $secrets );
		$text = Entries::cut( trim( $text ), 500 );
		$name = (string) self::ask( $integration, 'name', $job['integration'] );
		$wpdb->update(
			Install::table( 'jobs' ),
			array(
				'status'     => $ok ? 'done' : ( $retry ? 'queued' : 'failed' ),
				'last_error' => $ok ? '' : Entries::storable( 'jobs', 'last_error', $text ),
				'next_at'    => gmdate( 'Y-m-d H:i:s', time() + ( $retry ? MINUTE_IN_SECONDS * Mailer::DELAYS[ (int) $job['attempts'] - 1 ] : 0 ) ),
				'done_at'    => $ok ? current_time( 'mysql', true ) : null,
			),
			array( 'id' => (int) $job['id'] )
		);
		if ( $ok ) {
			/* translators: %s: name of an integration. */
			$note = sprintf( __( 'Sent to %s.', 'openforms' ), $name );
		} elseif ( $retry ) {
			/* translators: %s: name of an integration. */
			$note = sprintf( __( 'Not sent to %s. It will be tried again.', 'openforms' ), $name );
		} else {
			/* translators: %s: name of an integration. */
			$note = sprintf( __( 'Not sent to %s. It will not be tried again.', 'openforms' ), $name );
		}
		Entries::note( (int) $job['entry_id'], trim( $note . ' ' . $text ), 'event', 0 );
		Hooks::action( 'openforms_integration_finished', (int) $job['entry_id'], $job['integration'], $ok ? 'done' : ( $retry ? 'queued' : 'failed' ), $text );
		return $ok;
	}

	/** Runs of an entry. */
	public static function runs( $entry_id ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT integration, status, attempts, last_error, next_at, done_at FROM %i WHERE entry_id = %d ORDER BY id', Install::table( 'jobs' ), $entry_id ), ARRAY_A );
		foreach ( $rows as $i => $row ) {
			$rows[ $i ]['attempts'] = (int) $row['attempts'];
		}
		return $rows;
	}

	/** Start a failed run again. */
	public static function retry( $entry_id, $id ) {
		global $wpdb;
		$done = $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'queued', attempts = 0, next_at = %s WHERE entry_id = %d AND integration = %s AND status = 'failed'", Install::table( 'jobs' ), current_time( 'mysql', true ), $entry_id, $id ) );
		if ( $done ) {
			self::later();
		}
		return (bool) $done;
	}

	/** What the export of personal data says about an entry: where it was sent. */
	public static function personal_data( $entry_id ) {
		$out = array();
		foreach ( self::runs( $entry_id ) as $run ) {
			if ( 'done' !== $run['status'] ) {
				continue;
			}
			$integration = self::get( $run['integration'] );
			$name        = $integration ? (string) self::ask( $integration, 'name', $run['integration'] ) : $run['integration'];
			$out[]       = array(
				/* translators: %s: name of an integration. */
				'name'  => sprintf( __( 'Sent to %s (UTC)', 'openforms' ), $name ),
				'value' => (string) $run['done_at'],
			);
		}
		return $out;
	}
}
