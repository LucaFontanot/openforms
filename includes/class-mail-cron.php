<?php
/**
 * Whether WP-Cron can be trusted with the mail, and what to do when it cannot.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the mail queue.

/**
 * Many sites cannot call themselves: there WP-Cron never runs and mail would wait for ever.
 */
class Mail_Cron {

	/** When a real request of wp-cron.php was last seen. */
	const SEEN = 'liberonda_forms_cron_seen';

	/** Seconds after which a waiting message is worth a warning. */
	const LATE = 15 * MINUTE_IN_SECONDS;

	/** Add hooks. */
	public static function init() {
		add_action( 'init', array( self::class, 'seen' ), 1 );
		add_action( 'admin_init', array( self::class, 'panel' ) );
		add_action( 'wp', array( self::class, 'view' ) );
		add_filter( 'site_status_tests', array( self::class, 'tests' ) );
	}

	/** Write down that wp-cron.php was reached over the web; WP-CLI and direct calls prove nothing. */
	public static function seen() {
		$script = isset( $_SERVER['SCRIPT_FILENAME'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_FILENAME'] ) ) ) : '';
		if ( wp_doing_cron() && 'cli' !== PHP_SAPI && 'wp-cron.php' === $script && (int) get_option( self::SEEN ) < time() - 10 * MINUTE_IN_SECONDS ) {
			update_option( self::SEEN, time(), false );
		}
	}

	private static function proven() {
		return (int) get_option( self::SEEN ) > time() - DAY_IN_SECONDS;
	}

	private static function disabled() {
		return (bool) Submission::filtered( 'liberonda_forms_cron_disabled', defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON );
	}

	/** Whether an event of the mail queue should have run more than a minute ago. */
	private static function behind() {
		foreach ( (array) _get_cron_array() as $time => $hooks ) {
			if ( isset( $hooks['liberonda_forms_mail_event'] ) && $time < time() - MINUTE_IN_SECONDS ) {
				return true;
			}
		}
		return false;
	}

	/** Whether the mail may be left to WP-Cron instead of being sent by this request. */
	public static function background() {
		$alternate = defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON;
		// The events can be lost with the option that holds them; the rows that wait cannot.
		return ! self::disabled() && ! $alternate && ! wp_doing_cron() && self::proven() && ! self::behind() && ! self::late( MINUTE_IN_SECONDS );
	}

	/** Ask the site to call wp-cron.php, without waiting for the answer. */
	public static function ask() {
		if ( self::proven() || wp_doing_cron() || get_transient( 'liberonda_forms_cron_asked' ) ) {
			return;
		}
		set_transient( 'liberonda_forms_cron_asked', 1, 5 * MINUTE_IN_SECONDS );
		// The same request spawn_cron() would make, so that a site's own changes apply.
		$request = apply_filters( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
			'cron_request',
			array(
				'url'  => site_url( 'wp-cron.php' ),
				'key'  => 'liberonda_forms',
				'args' => array(
					'timeout'   => 0.01,
					'blocking'  => false,
					'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
				),
			),
			'liberonda_forms'
		);
		wp_remote_post( $request['url'], $request['args'] );
	}

	/** Messages that have been due, or claimed past their time, for longer than $seconds. */
	public static function late( $seconds = self::LATE ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('queued','sending') AND next_at <= %s", Install::table( 'mail' ), gmdate( 'Y-m-d H:i:s', time() - $seconds ) ) );
	}

	/** Of the last week: messages given up, not confirmed, and refused by some of their addresses. */
	private static function given_up() {
		global $wpdb;
		$since  = gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS );
		$unsure = $wpdb->esc_like( Mail_Delivery::UNSURE ) . '%';
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(status = 'failed' AND attempts > 0 AND last_error NOT LIKE %s AND next_at > %s) AS given_up, SUM(status = 'failed' AND last_error LIKE %s AND next_at > %s) AS maybe, SUM(status = 'sent' AND last_error LIKE %s AND sent_at > %s) AS partly FROM %i WHERE kind <> 'test'", $unsure, $since, $unsure, $since, $wpdb->esc_like( Mail_Delivery::PARTLY ) . '%', $since, Install::table( 'mail' ) ), ARRAY_A );
		return array( (int) ( $row['given_up'] ?? 0 ), (int) ( $row['maybe'] ?? 0 ), (int) ( $row['partly'] ?? 0 ) );
	}

	/**
	 * Runs of integrations: late, and failed in the last week. A run is late when it is overdue,
	 * or a day old: all its attempts fit in less, and one that waits for its plugin is put off
	 * by an hour each time. One that waits for its entry to leave the quarantine is not late.
	 */
	private static function jobs() {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(status IN ('queued','running') AND next_at <> %s AND (next_at <= %s OR created_at <= %s)) AS slow, SUM(status = 'failed' AND next_at > %s) AS dropped FROM %i", Integrations::PARKED, gmdate( 'Y-m-d H:i:s', time() - self::LATE ), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ), Install::table( 'jobs' ) ), ARRAY_A );
		return array( (int) ( $row['slow'] ?? 0 ), (int) ( $row['dropped'] ?? 0 ) );
	}

	/** Messages left behind go out when this request ends. */
	public static function catch_up() {
		if ( self::late( MINUTE_IN_SECONDS ) || Mail_Spill::items() ) {
			Mailer::later();
		}
		Integrations::catch_up();
	}

	/** Whether there is mail or a job that could be run now. */
	public static function due() {
		global $wpdb;
		$now = current_time( 'mysql', true );
		if ( ! get_transient( Mailer::DOWN ) && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE status IN ('queued','sending') AND next_at <= %s LIMIT 1", Install::table( 'mail' ), $now ) ) ) {
			return true;
		}
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE status IN ('queued','running') AND next_at <= %s LIMIT 1", Install::table( 'jobs' ), $now ) ) ) {
			return true;
		}
		return self::kept_aside();
	}

	/** Mail or jobs that the tables did not take and that can be tried again. */
	private static function kept_aside() {
		foreach ( Mail_Spill::items() as $mail ) {
			if ( $mail['next'] <= time() ) {
				return true;
			}
		}
		return (bool) get_option( Integrations::SPILL );
	}

	/** A few seconds of what is waiting, each queue under its own lock. */
	public static function work( $jobs = true ) {
		ignore_user_abort( true );
		$until = microtime( true ) + Mailer::INLINE_BUDGET;
		if ( Spam\Counter::lock( 'mailrun', 0 ) ) {
			try {
				Mailer::run( Mailer::INLINE_LIMIT, Mailer::INLINE_BUDGET );
			} finally {
				Spam\Counter::unlock( 'mailrun' );
			}
		}
		$left = $until - microtime( true );
		if ( $jobs && $left >= 1 && Spam\Counter::lock( 'jobrun', 0 ) ) {
			try {
				Integrations::run( Integrations::INLINE_LIMIT, (int) ceil( $left ) );
			} finally {
				Spam\Counter::unlock( 'jobrun' );
			}
		}
	}

	/** A page view: at most once in 5 minutes it looks, when the page is done, for what waits. */
	public static function view() {
		if ( time() - (int) get_option( 'liberonda_forms_view_at' ) < 5 * MINUTE_IN_SECONDS ) {
			return;
		}
		// Autoloaded: the check above costs no query.
		update_option( 'liberonda_forms_view_at', time(), true );
		add_action( 'shutdown', array( self::class, 'view_work' ), 120 );
	}

	/** Only for a site where nothing else came to send it: waiting for more than 15 minutes. */
	public static function view_work() {
		global $wpdb;
		try {
			$late = gmdate( 'Y-m-d H:i:s', time() - self::LATE );
			if ( self::late() || self::kept_aside() || $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'queued' AND next_at <= %s LIMIT 1", Install::table( 'jobs' ), $late ) ) ) {
				// A page view is a visitor: integrations only where nobody waits for them.
				$here = After_Response::can_run_here();
				self::work( $here );
				if ( ! $here ) {
					After_Response::knock();
				}
			}
		} catch ( \Throwable $e ) {
			Submission::log( $e );
		}
	}

	/** A visit to the panel. */
	public static function panel() {
		if ( wp_doing_ajax() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		self::ask();
		self::catch_up();
	}

	/** Why messages wait, in plain words. */
	public static function reason() {
		return __( 'Waiting because the scheduled tasks of the site (WP-Cron) do not run. Ask your host to let the site call wp-cron.php, or to run it from the server.', 'liberonda-forms' );
	}

	/** Two tests for Site Health. */
	public static function tests( $tests ) {
		$tests['direct']['liberonda_forms_mail']    = array(
			'label' => __( 'Liberonda Forms e-mail', 'liberonda-forms' ),
			'test'  => array( self::class, 'test_mail' ),
		);
		$tests['direct']['liberonda_forms_address'] = array(
			'label' => __( 'Liberonda Forms visitor addresses', 'liberonda-forms' ),
			'test'  => array( self::class, 'test_address' ),
		);
		$tests['direct']['liberonda_forms_checks']  = array(
			'label' => __( 'Liberonda Forms checks of other plugins', 'liberonda-forms' ),
			'test'  => array( self::class, 'test_checks' ),
		);
		return $tests;
	}

	/** Whether a check of another plugin broke in the last month. */
	public static function test_checks() {
		$broke = (array) get_option( Extras::BROKEN, array() );
		if ( empty( $broke['time'] ) || $broke['time'] < time() - MONTH_IN_SECONDS ) {
			return self::result( 'liberonda_forms_checks', 'good', __( 'Checks of other plugins on forms work', 'liberonda-forms' ), __( 'No check has failed lately.', 'liberonda-forms' ) );
		}
		/* translators: %s: date and time. */
		$when = sprintf( __( 'Last time: %s. The entries concerned have a note.', 'liberonda-forms' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $broke['time'] ) );
		return self::result( 'liberonda_forms_checks', 'recommended', __( 'A check of another plugin fails on entries', 'liberonda-forms' ), Extras::warning( (array) $broke['hooks'] ) . ' ' . $when );
	}

	private static function result( $test, $status, $label, $text ) {
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => 'Liberonda Forms',
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $text ) . '</p>',
			'test'        => $test,
		);
	}

	/** Whether messages of forms are stuck or were lost. */
	public static function test_mail() {
		$problems = array();
		$late     = self::late();
		if ( $late ) {
			/* translators: %d: number of messages. */
			$problems[] = sprintf( _n( '%d e-mail has been waiting for more than 15 minutes.', '%d e-mails have been waiting for more than 15 minutes.', $late, 'liberonda-forms' ), $late ) . ' ' . self::reason();
		}
		$waiting = count( Mail_Spill::items() );
		if ( $waiting ) {
			/* translators: %d: number of messages. */
			$problems[] = sprintf( _n( '%d e-mail could not be written into the queue and waits to be tried again.', '%d e-mails could not be written into the queue and wait to be tried again.', $waiting, 'liberonda-forms' ), $waiting );
		}
		$lost = (int) get_option( Mail_Spill::$lost, 0 );
		if ( $lost ) {
			/* translators: %d: number of messages. */
			$problems[] = sprintf( _n( '%d e-mail could not be queued and was given up. Its entry has a note.', '%d e-mails could not be queued and were given up. Their entries have a note.', $lost, 'liberonda-forms' ), $lost );
		}
		list( $given_up, $maybe, $partly ) = self::given_up();
		if ( $given_up ) {
			/* translators: %d: number of messages. */
			$problems[] = sprintf( _n( '%d e-mail could not be sent in the last 7 days and was given up. The mail log says why and can send it again.', '%d e-mails could not be sent in the last 7 days and were given up. The mail log says why and can send them again.', $given_up, 'liberonda-forms' ), $given_up );
		}
		if ( $maybe ) {
			/* translators: %d: number of messages. */
			$problems[] = sprintf( _n( '%d e-mail may have been delivered: the server did not confirm it, so it was not sent again.', '%d e-mails may have been delivered: the server did not confirm them, so they were not sent again.', $maybe, 'liberonda-forms' ), $maybe );
		}
		if ( $partly ) {
			/* translators: %d: number of messages. */
			$problems[] = sprintf( _n( '%d e-mail did not reach all its addresses: the server refused some. The mail log names them.', '%d e-mails did not reach all their addresses: the server refused some. The mail log names them.', $partly, 'liberonda-forms' ), $partly );
		}
		list( $slow, $dropped ) = self::jobs();
		if ( $slow ) {
			/* translators: %d: number of runs. */
			$problems[] = sprintf( _n( '%d run of integrations is late: the other service has not received the entry yet.', '%d runs of integrations are late: the other services have not received the entries yet.', $slow, 'liberonda-forms' ), $slow );
		}
		if ( $dropped ) {
			/* translators: %d: number of runs. */
			$problems[] = sprintf( _n( '%d run of integrations failed in the last 7 days. The entry says why and can try again.', '%d runs of integrations failed in the last 7 days. Their entries say why and can try again.', $dropped, 'liberonda-forms' ), $dropped );
		}
		return $problems
			? self::result( 'liberonda_forms_mail', 'recommended', __( 'Some entries were not passed on', 'liberonda-forms' ), implode( ' ', $problems ) )
			: self::result( 'liberonda_forms_mail', 'good', __( 'E-mails of forms are being sent', 'liberonda-forms' ), __( 'No message is waiting.', 'liberonda-forms' ) );
	}

	/** Behind an undeclared proxy every visitor has the same private address. */
	public static function test_address() {
		return Counter::proxy_suspected()
			? self::result( 'liberonda_forms_address', 'recommended', __( 'Forms cannot tell visitors apart by network', 'liberonda-forms' ), __( 'Visitors seem to arrive from a private address, so there is no limit by network on entries. If the site is behind a proxy, say where the address of the visitor is with the filter liberonda_forms_client_ip.', 'liberonda-forms' ) )
			: self::result( 'liberonda_forms_address', 'good', __( 'Forms see the address of visitors', 'liberonda-forms' ), __( 'Limits by network are in place.', 'liberonda-forms' ) );
	}
}
