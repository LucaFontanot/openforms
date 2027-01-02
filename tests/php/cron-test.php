<?php
/**
 * Mail leaves whether WP-Cron runs or not. Real requests over HTTP.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Entries;
use Liberonda\Forms\Mail_Cron;
use Liberonda\Forms\Mailer;
use Liberonda\Forms\Submission;

global $wpdb;
$table = $wpdb->prefix . 'liberonda_forms_mail';
$run   = strtolower( wp_generate_password( 6, false ) );
$seen  = get_option( Mail_Cron::SEEN );
$stand = WPMU_PLUGIN_DIR . "/lbf-test-cron-$run.php";

// A stand-in that changes only the requests of this run: how the site reaches itself and the mail server.
file_put_contents(
	$stand,
	'<?php
add_action( "liberonda_forms_register_integrations", function () {
	Liberonda\Forms\Api\Integrations::register( new class() extends Liberonda\Forms\Api\Integration {
		public function id(): string { return "lbfcron' . $run . '"; }
		public function name(): string { return "Cron probe"; }
		public function run( array $entry, array $form, array $settings ) { return true; }
	} );
} );
$mode = isset( $_SERVER["HTTP_X_LIBERONDA_FORMS_CRON"] ) ? $_SERVER["HTTP_X_LIBERONDA_FORMS_CRON"] : "";
if ( 0 === strpos( $mode, "' . $run . ' " ) ) {
	list( , $loop, $cron, $smtp ) = explode( " ", $mode );
	add_filter( "liberonda_forms_cron_disabled", function () use ( $cron ) { return "disabled" === $cron; } );
	add_filter( "cron_request", function ( $request ) use ( $loop, $mode ) {
		$request["url"] = str_replace( home_url(), "works" === $loop ? "http://wordpress" : "http://127.0.0.1:9", $request["url"] );
		$request["args"]["headers"] = array( "Host" => wp_parse_url( home_url(), PHP_URL_HOST ) . ":" . wp_parse_url( home_url(), PHP_URL_PORT ), "X-Liberonda-Forms-Cron" => $mode );
		return $request;
	}, 99 );
	if ( "slow" === $smtp ) {
		// Never longer than the case: WP-Cron would wait for minutes and then work through the queue of a later run.
		add_action( "phpmailer_init", function ( $mailer ) { $mailer->Host = "10.255.255.1"; $mailer->Timeout = min( $mailer->Timeout, 8 ); }, PHP_INT_MAX );
	}
}
'
);
sleep( 3 ); // The web server notices new files after a moment.

$form = liberonda_forms_make(
	array(
		'title'         => 'lbfcron Form',
		'fields'        => array( array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M' ) ),
		'notifications' => array( array( 'id' => 'n111111', 'name' => 'o', 'enabled' => true, 'to' => array( "owner-$run@lbfcron.test" ), 'subject' => 'cron {field:message}', 'message' => 'x' ) ),
	),
	true
);

/** One request to the site as a browser or WP-Cron would make it. */
$request = function ( $path, $mode, $body = null ) use ( $run ) {
	$host  = wp_parse_url( home_url(), PHP_URL_HOST ) . ':' . wp_parse_url( home_url(), PHP_URL_PORT );
	$start = microtime( true );
	$out   = wp_remote_request(
		'http://wordpress' . $path,
		array(
			'method'  => null === $body ? 'GET' : 'POST',
			'body'    => $body,
			'timeout' => 60,
			'headers' => array(
				'Host'       => $host,
				'X-Liberonda-Forms-Cron' => "$run $mode",
			),
		)
	);
	return array( microtime( true ) - $start, is_wp_error( $out ) ? $out->get_error_message() : wp_remote_retrieve_response_code( $out ), is_wp_error( $out ) ? '' : wp_remote_retrieve_body( $out ) );
};
$submit  = function ( $text, $mode ) use ( $request, $form ) {
	$out = $request(
		"/?rest_route=/liberonda-forms/v1/submit/$form",
		$mode,
		array(
			'liberonda_forms'         => array( 'message' => $text ),
			'liberonda_forms_token'   => Submission::token( $form ),
			'liberonda_forms_signals' => '{"keys":30,"pointer":3,"ms":20000}',
		)
	);
	$ok = 200 === $out[1] && false !== strpos( $out[2], '"status":"ok"' );
	liberonda_forms_ok( $ok, "submission $text is answered: {$out[1]}" );
	return $out[0];
};
$status  = function ( $text ) use ( $wpdb, $table ) {
	return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE subject = %s', $table, "cron $text" ) );
};
$wait    = function ( $text, $seconds = 12 ) use ( $status ) {
	for ( $i = 0; $i < $seconds * 10 && 'sent' !== $status( $text ); $i++ ) {
		usleep( 100000 );
	}
	return $status( $text );
};
/** Another process may have set it, and this one remembers that there was none. */
$up      = function () {
	foreach ( array( 'notoptions', 'alloptions', '_transient_' . Mailer::DOWN, '_transient_timeout_' . Mailer::DOWN ) as $key ) {
		wp_cache_delete( $key, 'options' );
	}
	delete_transient( Mailer::DOWN );
};
/** The events of the queue as wanted, in one write: nothing can be written in between. */
$events  = function ( array $wanted ) {
	wp_cache_delete( 'cron', 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	$cron = (array) _get_cron_array();
	foreach ( $cron as $time => $hooks ) {
		unset( $cron[ $time ]['liberonda_forms_mail_event'] );
		if ( ! $cron[ $time ] ) {
			unset( $cron[ $time ] );
		}
	}
	foreach ( $wanted as $kind => $in ) {
		$args = 'now' === $kind ? array( 'now' ) : array();
		$cron[ time() + $in ]['liberonda_forms_mail_event'][ md5( serialize( $args ) ) ] = array( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			'schedule' => 'now' === $kind ? false : 'liberonda_forms_five_minutes',
			'args'     => $args,
		) + ( 'now' === $kind ? array() : array( 'interval' => 5 * MINUTE_IN_SECONDS ) );
	}
	ksort( $cron );
	_set_cron_array( $cron );
};
/** An empty queue, no event of ours due, no lock of WP-Cron, a mail server thought reachable: the start of every case. */
$reset   = function ( $proof ) use ( $up, $events ) {
	Mailer::run( 500 );
	$up();
	// The public queue route runs at most once in a while: closed, so no other traffic sends the rows of a case.
	set_transient( 'liberonda_forms_queue_ran', 1, 5 * MINUTE_IN_SECONDS );
	$events( array( 'recurring' => HOUR_IN_SECONDS ) );
	delete_transient( 'doing_cron' );
	delete_transient( 'liberonda_forms_cron_asked' );
	if ( $proof ) {
		update_option( Mail_Cron::SEEN, time(), false );
	} else {
		delete_option( Mail_Cron::SEEN );
	}
};
$proof   = function () {
	wp_cache_delete( Mail_Cron::SEEN, 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	return (bool) get_option( Mail_Cron::SEEN );
};
$report  = function ( $label, $seconds, $state ) {
	echo sprintf( "case %-46s visitor %5.1f s, mail %s\n", $label, $seconds, $state );
};

try {
	// The first message after installation: no proof yet, so it leaves with the request.
	$reset( false );
	$time = $submit( 'first', 'works on ok' );
	$report( 'first message, loopback works', $time, $status( 'first' ) );
	liberonda_forms_eq( 'sent', $wait( 'first' ), 'sent at once without proof' );
	$entry_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE form_id = %d', $wpdb->prefix . 'liberonda_forms_entries', $form ) );
	for ( $i = 0; $i < 50 && ! $proof(); $i++ ) {
		usleep( 100000 );
	}
	liberonda_forms_ok( $proof(), 'and the proof was asked for and arrived' );

	// Proven: WP-Cron does it and the visitor does not wait.
	delete_transient( 'doing_cron' );
	$time = $submit( 'handed', 'works on ok' );
	$state = $wait( 'handed' );
	$report( 'loopback works, proven', $time, $state );
	liberonda_forms_eq( 'sent', $state, 'sent by WP-Cron' );

	// Blocked from the start.
	$reset( false );
	$time = $submit( 'blocked', 'blocked on ok' );
	$report( 'loopback blocked, no proof', $time, $status( 'blocked' ) );
	liberonda_forms_eq( 'sent', $wait( 'blocked' ), 'blocked: sent with the request' );
	liberonda_forms_ok( ! $proof(), 'blocked: no proof' );

	// Blocked after having worked: the first waits, the next request sends both.
	$reset( true );
	$time = $submit( 'broke1', 'blocked on ok' );
	$report( 'loopback stops working, first message', $time, $status( 'broke1' ) );
	liberonda_forms_eq( 'queued', $status( 'broke1' ), 'left to WP-Cron while the proof is fresh' );
	// One write that keeps the recurring event: between two, a page view would put its own copy back.
	$events( array( 'recurring' => HOUR_IN_SECONDS, 'now' => -2 * MINUTE_IN_SECONDS ) );
	sleep( 1 );
	wp_cache_delete( 'cron', 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	liberonda_forms_ok( (int) wp_next_scheduled( 'liberonda_forms_mail_event', array( 'now' ) ) < time() - MINUTE_IN_SECONDS && wp_next_scheduled( 'liberonda_forms_mail_event', array( 'now' ) ), 'the overdue event is there' );
	$time = $submit( 'broke2', 'blocked on ok' );
	$report( 'loopback stopped, event overdue: next message', $time, $status( 'broke1' ) . ' and ' . $status( 'broke2' ) );
	liberonda_forms_eq( array( 'sent', 'sent' ), array( $wait( 'broke1' ), $wait( 'broke2' ) ), 'an overdue event: both leave with the request' );
	// The events were lost altogether: the rows say that mail waits.
	$reset( true );
	$submit( 'wiped1', 'blocked on ok' );
	$events( array() );
	$wpdb->update( $table, array( 'next_at' => gmdate( 'Y-m-d H:i:s', time() - 10 * MINUTE_IN_SECONDS ) ), array( 'subject' => 'cron wiped1' ) );
	$time = $submit( 'wiped2', 'blocked on ok' );
	$report( 'events lost: next message', $time, $status( 'wiped1' ) . ' and ' . $status( 'wiped2' ) );
	liberonda_forms_eq( array( 'sent', 'sent' ), array( $wait( 'wiped1' ), $wait( 'wiped2' ) ), 'events lost: the queue comes back by itself' );
	wp_cache_delete( 'cron', 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	liberonda_forms_ok( (bool) wp_next_scheduled( 'liberonda_forms_mail_event' ), 'and it is scheduled again' );

	// DISABLE_WP_CRON, with and without a system cron.
	$reset( false );
	$time = $submit( 'disabled', 'works disabled ok' );
	$report( 'DISABLE_WP_CRON, no system cron', $time, $status( 'disabled' ) );
	liberonda_forms_eq( 'sent', $wait( 'disabled' ), 'disabled: sent with the request' );
	$reset( false );
	$request( '/wp-cron.php', 'works disabled ok' );
	liberonda_forms_ok( $proof(), 'a system cron that calls wp-cron.php is seen' );
	$time = $submit( 'system', 'works disabled ok' );
	$report( 'DISABLE_WP_CRON, system cron', $time, $status( 'system' ) );
	liberonda_forms_eq( 'sent', $wait( 'system' ), 'disabled with system cron: still sent at once' );

	// A mail server that never answers.
	foreach ( array(
		'slow, no proof'  => array( false, 'blocked on slow' ),
		'slow, DISABLE'   => array( false, 'works disabled slow' ),
		'slow, handed on' => array( true, 'works on slow' ),
	) as $label => $case ) {
		$reset( $case[0] );
		$text = "s$run" . md5( $label );
		$time = $submit( $text, $case[1] );
		sleep( $case[0] ? 2 : 0 );
		$report( $label, $time, $status( $text ) );
		liberonda_forms_ok( $case[0] ? $time < 3 : $time < 16, "$label: the visitor waited " . round( $time, 1 ) . ' s' );
		liberonda_forms_ok( 'sent' !== $status( $text ), "$label: kept for later" );
		if ( $case[0] ) {
			// The WP-Cron it was handed to has to be over before the next case.
			for ( $i = 0; $i < 300 && 'sending' === $status( $text ); $i++ ) {
				usleep( 100000 );
			}
			liberonda_forms_eq( 'queued', $status( $text ), "$label: WP-Cron gave up and keeps the message" );
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE subject = %s', $table, "cron $text" ) );
	}

	// An integration is days late, WP-Cron is off and the loopback does not answer: the panel starts it.
	$reset( false );
	$wpdb->insert(
		$wpdb->prefix . 'liberonda_forms_jobs',
		array(
			'entry_id'    => $entry_id,
			'form_id'     => $form,
			'integration' => "lbfcron$run",
			'status'      => 'queued',
			'attempts'    => 0,
			'last_error'  => '',
			'next_at'     => gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS ),
			'created_at'  => gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS ),
		)
	);
	$out = wp_remote_get(
		'http://wordpress/wp-admin/index.php',
		array(
			'timeout'     => 60,
			'redirection' => 0,
			'headers'     => array(
				'Host'       => wp_parse_url( home_url(), PHP_URL_HOST ) . ':' . wp_parse_url( home_url(), PHP_URL_PORT ),
				'X-Liberonda-Forms-Cron' => "$run blocked disabled ok",
				'Cookie'     => AUTH_COOKIE . '=' . wp_generate_auth_cookie( 1, time() + 300, 'auth' ) . '; ' . LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie( 1, time() + 300, 'logged_in' ),
			),
		)
	);
	$done = '';
	for ( $i = 0; $i < 100 && 'done' !== $done; $i++ ) {
		usleep( 100000 );
		$done = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE integration = %s', $wpdb->prefix . 'liberonda_forms_jobs', "lbfcron$run" ) );
	}
	liberonda_forms_eq( array( 200, 'done' ), array( wp_remote_retrieve_response_code( $out ), $done ), 'a visit to the panel makes a late run of an integration' );

	// WP-Cron and a visitor's request sending at the same moment: one copy each.
	$reset( false );
	add_filter( 'liberonda_forms_send_after_response', '__return_false' );
	for ( $i = 0; $i < 6; $i++ ) {
		Mailer::queue( array( 'recipient' => "both$i-$run@lbfcron.test", 'subject' => "cron both$i", 'body_text' => 'x' ) );
	}
	wp_schedule_single_event( time() - 1, 'liberonda_forms_mail_event', array( 'now' ) );
	$host = wp_parse_url( home_url(), PHP_URL_HOST ) . ':' . wp_parse_url( home_url(), PHP_URL_PORT );
	$head = array(
		'Host'       => $host,
		'X-Liberonda-Forms-Cron' => "$run blocked on ok",
	);
	\WpOrg\Requests\Requests::request_multiple(
		array(
			array(
				'url'     => 'http://wordpress/wp-cron.php',
				'headers' => $head,
			),
			array(
				'url'     => "http://wordpress/?rest_route=/liberonda-forms/v1/submit/$form",
				'headers' => $head,
				'type'    => 'POST',
				'data'    => array(
					'liberonda_forms'         => array( 'message' => 'together' ),
					'liberonda_forms_token'   => Submission::token( $form ),
					'liberonda_forms_signals' => '{"keys":30,"ms":20000}',
				),
			),
		),
		array( 'timeout' => 60 )
	);
	Mailer::run( 100 );
	$copies = array();
	for ( $i = 0; $i < 6; $i++ ) {
		$list     = json_decode( wp_remote_retrieve_body( wp_remote_get( 'http://mail:8025/api/v1/search?query=' . rawurlencode( "addressed:\"both$i-$run@lbfcron.test\"" ) ) ), true );
		$copies[] = count( isset( $list['messages'] ) ? $list['messages'] : array() );
	}
	liberonda_forms_eq( array( 1, 1, 1, 1, 1, 1 ), $copies, 'one copy of each' );

	// The panel and Site Health.
	$reset( false );
	Mailer::queue( array( 'recipient' => "late-$run@lbfcron.test", 'subject' => 'cron late', 'body_text' => 'x' ) );
	$wpdb->update( $table, array( 'next_at' => gmdate( 'Y-m-d H:i:s', time() - 20 * MINUTE_IN_SECONDS ) ), array( 'subject' => 'cron late' ) );
	$health = Mail_Cron::test_mail();
	liberonda_forms_ok( 'recommended' === $health['status'] && false !== strpos( $health['description'], 'WP-Cron' ), 'Site Health gives the reason' );
	wp_set_current_user( 1 );
	$log = liberonda_forms_rest( 'GET', '/admin/mail' )[1];
	$row = array_values(
		array_filter(
			$log['items'],
			function ( $item ) {
				return 'cron late' === $item['subject'];
			}
		)
	);
	liberonda_forms_ok( $row && false !== strpos( $row[0]['last_error'], 'WP-Cron' ), 'the mail log gives the reason' );
	remove_filter( 'liberonda_forms_send_after_response', '__return_false' );
	Mail_Cron::panel();
	Mailer::on_shutdown();
	liberonda_forms_eq( 'sent', $status( 'late' ), 'a visit to the panel sends what was left behind' );
} finally {
	// Left set, it would hold back the mail of whatever runs next.
	$up();
	delete_transient( 'liberonda_forms_queue_ran' );
	unlink( $stand );
	if ( $seen ) {
		update_option( Mail_Cron::SEEN, $seen, false );
	} else {
		delete_option( Mail_Cron::SEEN );
	}
	wp_unschedule_hook( 'liberonda_forms_mail_event' );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE recipient LIKE %s', $table, '%' . $wpdb->esc_like( '@lbfcron.test' ) ) );
	$wpdb->delete( $wpdb->prefix . 'liberonda_forms_jobs', array( 'integration' => "lbfcron$run" ) );
}
liberonda_forms_done();
