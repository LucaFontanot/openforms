<?php
/**
 * Runs the integrations, as surely as mail.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Api\Integration;
use Liberonda\Forms\Services\Connection;
use Liberonda\Forms\Services\Feeds;
use Liberonda\Forms\Services\Library;
use Liberonda\Forms\Services\Places;
use Liberonda\Forms\Services\Rest_Services;
use Liberonda\Forms\Services\Runner;
use Liberonda\Forms\Services\Service;
use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a queue of its own, claimed row by row.

/**
 * A run is written down when the entry is accepted and made after the visitor has the answer.
 *
 * @internal Other plugins use Liberonda\Forms\Api\Integrations.
 */
class Integrations {

	/** Runs the table did not accept. */
	const SPILL = Integration_Spill::OPTION;

	/** Prefix of the site settings of one integration. */
	const OPTION = 'liberonda_forms_integration_';

	/** next_at of a run that waits for its entry to leave spam, quarantine or the trash. */
	const PARKED = '9999-12-31 00:00:00';

	const INLINE_LIMIT  = 5;
	const INLINE_BUDGET = 10;

	/** @var Integration[]|null Of other plugins. */
	private static $types = null;

	private static $pending = false;

	/** Add hooks. */
	public static function init() {
		add_action( 'liberonda_forms_mail_event', array( self::class, 'cron' ), 20 );
		add_action( 'admin_init', array( self::class, 'catch_up' ) );
		add_action( 'liberonda_forms_entry_status_changed', array( self::class, 'status_changed' ), 10, 2 );
	}

	/** As Api\Integrations::register(). */
	public static function register( $class ) {
		if ( is_string( $class ) && class_exists( $class ) && is_subclass_of( $class, Integration::class ) ) {
			$reflection = new \ReflectionClass( $class );
			$class      = $reflection->isInstantiable() ? new $class() : null;
		}
		if ( ! $class instanceof Integration ) {
			return new \WP_Error( 'liberonda_forms_integration_class', __( 'An integration must be a class that extends Liberonda\Forms\Api\Integration.', 'liberonda-forms' ), array( 'status' => 400 ) );
		}
		$id = $class->id();
		if ( ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $id ) ) {
			return new \WP_Error( 'liberonda_forms_integration_id', __( 'The id of an integration has up to 64 lowercase letters, numbers, - and _.', 'liberonda-forms' ), array( 'status' => 400 ) );
		}
		if ( ! did_action( 'init' ) && ! did_action( 'liberonda_forms_register_integrations' ) ) {
			add_action(
				'liberonda_forms_register_integrations',
				static function () use ( $class ) {
					self::register( $class );
				}
			);
			return true;
		}
		self::load();
		if ( isset( self::$types[ $id ] ) ) {
			/* translators: %s: id of an integration. */
			return new \WP_Error( 'liberonda_forms_registered', sprintf( __( 'An integration named "%s" is already registered.', 'liberonda-forms' ), $id ), array( 'status' => 409 ) );
		}
		self::$types[ $id ] = $class;
		return true;
	}

	private static function load() {
		if ( null === self::$types ) {
			self::$types = array();
			Hooks::action( 'liberonda_forms_register_integrations' );
		}
	}

	/** @return Integration[] By id: those of other plugins first, which may take the name of a service. */
	public static function all() {
		self::load();
		return self::$types + Library::all();
	}

	/** @return Integration|null */
	public static function get( $id ) {
		self::load();
		return is_string( $id ) && isset( self::$types[ $id ] ) ? self::$types[ $id ] : Library::get( $id );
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
		) + ( $integration instanceof Connection ? Rest_Services::summary( $integration ) : array() );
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
			if ( $integration instanceof Service || ( ! $integration && ! empty( $item['feeds'] ) ) ) {
				$out[ $id ] = array(
					'enabled'  => ! isset( $item['enabled'] ) || rest_sanitize_boolean( $item['enabled'] ),
					'settings' => array(),
					'feeds'    => Feeds::clean( isset( $item['feeds'] ) ? $item['feeds'] : array(), $integration ),
				);
				continue;
			}
			$out[ $id ] = array(
				'enabled'  => ! empty( $item['enabled'] ) && rest_sanitize_boolean( $item['enabled'] ),
				// A plugin that is switched off keeps what the owner wrote.
				'settings' => $integration ? Integration_Settings::values( Integration_Settings::schema( $integration, 'settings' ), $settings ) : (array) Schema::deep( $settings ),
			);
		}
		return $out;
	}

	/** Site settings with defaults, secrets included. */
	public static function site_values( Integration $integration ) {
		$schema = Integration_Settings::schema( $integration, 'site_settings' );
		return Integration_Settings::values( $schema, Integration_Settings::opened( $schema, (array) get_option( self::OPTION . $integration->id(), array() ) ) );
	}

	/** Change some site settings. */
	public static function save_site( Integration $integration, array $partial ) {
		$schema  = Integration_Settings::schema( $integration, 'site_settings' );
		$unknown = array_diff( array_keys( $partial ), array_column( $schema, 'key' ) );
		if ( $unknown ) {
			/* translators: %s: names of settings. */
			return new \WP_Error( 'liberonda_forms_unknown_key', sprintf( __( 'These settings do not exist: %s.', 'liberonda-forms' ), implode( ', ', $unknown ) ), array( 'status' => 400 ) );
		}
		$lists = array_column( wp_list_filter( $schema, array( 'type' => 'channels' ) ), 'key' );
		foreach ( $partial as $key => $value ) {
			// An array would be cleaned to an empty text and wipe what is stored.
			if ( null !== $value && ! is_scalar( $value ) && ! in_array( $key, $lists, true ) ) {
				return new \WP_Error( 'liberonda_forms_invalid', __( 'A setting is a text, a number or a yes or no.', 'liberonda-forms' ), array( 'status' => 400 ) );
			}
		}
		$before = self::site_values( $integration );
		$after  = Integration_Settings::values( $schema, array_merge( $before, Integration_Settings::kept( $schema, $partial, $before ) ) );
		$moved  = $integration instanceof Connection ? Places::moved( $integration, $schema, $partial, $before, $after ) : false;
		if ( is_wp_error( $moved ) ) {
			return $moved;
		}
		update_option( self::OPTION . $integration->id(), Integration_Settings::sealed( $schema, $after ), false );
		if ( $integration instanceof Connection && $after !== $before ) {
			// Another key may lead to another account.
			$integration->remember(
				array(
					'account' => null,
					'error'   => null,
					'tested'  => null,
					'changed' => microtime( true ),
				) + ( $moved ? array_fill_keys( array( 'access', 'refresh', 'until' ), null ) : array() )
			);
		}
		return true;
	}

	/** Write down the runs of an accepted entry. */
	public static function queue( array $entry, array $doc ) {
		$any = false;
		// A check of another plugin threw: nothing leaves the site until a person says so.
		$unchecked = ! empty( $entry['meta']['liberonda_forms']['unchecked'] );
		foreach ( Runner::wanted( $entry, $doc ) as list( $run, $skipped ) ) {
			Integration_Spill::keep( array( (int) $entry['id'], (int) $entry['form_id'], $run, $unchecked, $skipped ) );
			$any = $any || '' === $skipped;
		}
		if ( $any && ! $unchecked ) {
			self::later();
		}
	}

	/** Forget what waits for a deleted entry. */
	public static function forget_entry( $entry_id ) {
		Integration_Spill::forget( 0, (int) $entry_id );
	}

	/** As forget_entry(), for a whole form. */
	public static function forget_form( $form_id ) {
		Integration_Spill::forget( 1, (int) $form_id );
	}

	/** Make the runs once the visitor has the answer. */
	public static function later() {
		if ( ! self::$pending && Submission::filtered( 'liberonda_forms_send_after_response', true ) ) {
			self::$pending = true;
			// After the mail, which closes the connection when it has something to send.
			add_action( 'shutdown', array( self::class, 'on_shutdown' ), 110 );
		}
	}

	/** The same decision as for mail: WP-Cron only when it is known to run. */
	public static function on_shutdown() {
		self::$pending = false;
		if ( Submission::filtered( 'liberonda_forms_mail_in_background', Mail_Cron::background() ) ) {
			wp_schedule_single_event( time(), 'liberonda_forms_mail_event', array( 'now' ) );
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
		if ( Integration_Spill::waiting() || $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE status IN ('queued','running') AND next_at <= %s LIMIT 1", Install::table( 'jobs' ), $late ) ) ) {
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
		Integration_Spill::retry();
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
		$integration = self::get( Runner::parts( $job['integration'] )[0] );
		if ( ! $integration || ! self::ask( $integration, 'configured', false ) ) {
			// Its plugin is switched off or not set up: wait for it.
			return self::postpone( $job, gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS ) );
		}
		if ( in_array( $entry['status'], array( 'spam', 'quarantine', 'trash' ), true ) || Mail_Optin::holds( $entry ) ) {
			return self::postpone( $job, self::PARKED );
		}
		$doc  = Entries::doc( $entry );
		$site = self::site_values( $integration );
		if ( ! $doc ) {
			return self::finish( $job, $integration, new \WP_Error( 'liberonda_forms_no_form', __( 'The form of this entry is gone.', 'liberonda-forms' ), array( 'retry' => false ) ), array() );
		}
		$form = isset( $doc['integrations'][ $job['integration'] ]['settings'] ) ? (array) $doc['integrations'][ $job['integration'] ]['settings'] : array();
		// Whatever it prints must not become part of an answer.
		$level = ob_get_level();
		ob_start();
		$thrown = null;
		try {
			$result = Languages::in(
				empty( $doc['language'] ) ? get_locale() : $doc['language'],
				static function () use ( $integration, $entry, $doc, $site, $form, $job ) {
					if ( $integration instanceof Service ) {
						return Runner::make( $integration, $job['integration'], $entry, array( 'id' => $entry['form_id'] ) + $doc );
					}
					$settings = array_merge( $site, Integration_Settings::values( Integration_Settings::schema( $integration, 'settings' ), $form ) );
					return $integration->run( Api\Entries::shape( $entry ), array( 'id' => $entry['form_id'] ) + $doc, $settings );
				}
			);
		} catch ( \Throwable $e ) {
			$thrown = $e;
			$result = new \WP_Error( 'liberonda_forms_exception', $e->getMessage() );
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
		$secrets = self::secrets( $integration, $site );
		if ( $thrown && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'Liberonda Forms: ' . Redactor::redact( $thrown->getMessage(), $secrets ) . ' in ' . $thrown->getFile() . ':' . $thrown->getLine() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
		return self::finish( $job, $integration, $result, $secrets, $doc );
	}

	/** Values that must not be written anywhere else. */
	private static function secrets( Integration $integration, array $site ) {
		if ( $integration instanceof Connection ) {
			return $integration->hidden();
		}
		$out = array();
		foreach ( Integration_Settings::schema( $integration, 'site_settings' ) as $item ) {
			if ( 'secret' === $item['type'] && ! empty( $site[ $item['key'] ] ) ) {
				$out[] = (string) $site[ $item['key'] ];
			}
		}
		return $out;
	}

	private static function finish( array $job, Integration $integration, $result, array $secrets, array $doc = array() ) {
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
		$name = Runner::label( $job['integration'], $doc );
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
			$note = sprintf( __( 'Sent to %s.', 'liberonda-forms' ), $name );
		} elseif ( $retry ) {
			/* translators: %s: name of an integration. */
			$note = sprintf( __( 'Not sent to %s. It will be tried again.', 'liberonda-forms' ), $name );
		} else {
			/* translators: %s: name of an integration. */
			$note = sprintf( __( 'Not sent to %s. It will not be tried again.', 'liberonda-forms' ), $name );
		}
		Entries::note( (int) $job['entry_id'], trim( $note . ' ' . $text ), 'event', 0 );
		Hooks::action( 'liberonda_forms_integration_finished', (int) $job['entry_id'], $job['integration'], $ok ? 'done' : ( $retry ? 'queued' : 'failed' ), $text );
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
			$name  = Runner::label( $run['integration'] );
			$out[] = array(
				/* translators: %s: name of an integration. */
				'name'  => sprintf( __( 'Sent to %s (UTC)', 'liberonda-forms' ), $name ),
				'value' => (string) $run['done_at'],
			);
		}
		return $out;
	}
}
