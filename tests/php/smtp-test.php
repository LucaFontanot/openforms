<?php
/**
 * Mail against servers that misbehave: how long a visitor waits and how often a message leaves.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';

use OpenForms\Mail_Cron;
use OpenForms\Mailer;

global $wpdb;
$table = $wpdb->prefix . 'opf_mail';
$run   = strtolower( wp_generate_password( 6, false ) );
$dir   = sys_get_temp_dir() . "/opf-smtp-$run";
mkdir( $dir );

// A mail server that does what its mode says. It counts the messages it has received in full.
file_put_contents(
	"$dir/server.php",
	'<?php
list( , $mode, $file ) = $argv;
$server = stream_socket_server( "tcp://127.0.0.1:0" );
file_put_contents( "$file.port", substr( strrchr( stream_socket_get_name( $server, false ), ":" ), 1 ) );
$held = array();
$end  = time() + 600;
while ( time() < $end && ( $client = @stream_socket_accept( $server, 5 ) ) !== false || time() < $end ) {
	if ( ! $client ) {
		continue;
	}
	if ( "silent" === $mode ) {
		$held[] = $client;
		continue;
	}
	$say = function ( $line ) use ( $client, $mode ) {
		if ( "drip" === $mode ) {
			sleep( 3 );
		}
		@fwrite( $client, "$line\r\n" );
	};
	$say( "220 test" );
	$data = false;
	while ( false !== ( $line = fgets( $client ) ) ) {
		if ( $data ) {
			if ( "." !== rtrim( $line ) ) {
				continue;
			}
			$data = false;
			file_put_contents( "$file.count", "x", FILE_APPEND );
			if ( "mute" === $mode ) {
				sleep( 20 );
				break;
			}
			if ( "late" === $mode ) {
				sleep( 6 );
			}
			$say( "reject" === $mode ? "451 not now" : "250 taken" );
			continue;
		}
		$word = strtoupper( substr( $line, 0, 4 ) );
		if ( "RCPT" === $word && "ccbad" === $mode && false !== strpos( $line, "bad-" ) ) {
			$say( "550 no such user" );
		} elseif ( "DATA" === $word ) {
			$data = true;
			$say( "354 go" );
		} elseif ( "QUIT" === $word ) {
			$say( "221 bye" );
			break;
		} else {
			$say( "250 ok" );
		}
	}
	fclose( $client );
}
'
);
$servers = array();
foreach ( array( 'ok', 'silent', 'drip', 'late', 'mute', 'reject', 'ccbad' ) as $mode ) {
	$pid = (int) shell_exec( 'php ' . escapeshellarg( "$dir/server.php" ) . " $mode " . escapeshellarg( "$dir/$mode" ) . ' > /dev/null 2>&1 & echo $!' );
	for ( $i = 0; $i < 50 && ! is_file( "$dir/$mode.port" ); $i++ ) {
		usleep( 100000 );
	}
	$servers[ $mode ] = array( $pid, (int) file_get_contents( "$dir/$mode.port" ) );
}

$mode   = 'ok';
$during = null;
$use    = function ( $mailer ) use ( &$mode, &$during, $servers ) {
	$mailer->Host = '127.0.0.1';
	$mailer->Port = $servers[ $mode ][1];
	if ( $during ) {
		$during();
	}
};
add_action( 'phpmailer_init', $use, PHP_INT_MAX );
add_filter( 'openforms_send_after_response', '__return_false' );
$given_up = array();
add_action(
	'openforms_mail_failed',
	function ( $id, $mail, $error, $final ) use ( &$given_up ) {
		if ( $final ) {
			$given_up[] = $id;
		}
	},
	10,
	4
);

$count  = function ( $of ) use ( $dir ) {
	clearstatcache();
	return is_file( "$dir/$of.count" ) ? filesize( "$dir/$of.count" ) : 0;
};
$row    = function ( $id ) {
	$row = Mailer::get( $id );
	return array( $row['status'], (int) $row['attempts'] );
};
$queue  = function ( $name ) use ( $run ) {
	// Left by a server that did not answer, it would hold this one back.
	delete_transient( Mailer::DOWN );
	return Mailer::queue( array( 'recipient' => "$name-$run@opfsmtp.test", 'subject' => "smtp $name", 'body_text' => 'x' ) );
};
$set    = function ( $id, array $values, $ago = 0 ) use ( $wpdb, $table ) {
	$wpdb->update( $table, $values + array( 'next_at' => gmdate( 'Y-m-d H:i:s', time() - $ago ) ), array( 'id' => $id ) );
};
$send   = function ( $of, $budget ) use ( &$mode, $queue ) {
	$mode = $of;
	delete_transient( Mailer::DOWN );
	$id    = $queue( "$of$budget" );
	$start = microtime( true );
	Mailer::run( 1, $budget );
	$time = microtime( true ) - $start;
	printf( "case %-7s budget %d: waited %5.1f s, %s\n", $of, $budget, $time, implode( ' ', (array) Mailer::get( $id )['status'] ) );
	return array( $id, $time );
};

try {
	list( $id, $time ) = $send( 'ok', 4 );
	opf_eq( array( 'sent', 1 ), $row( $id ), 'a good server takes it' );
	opf_eq( 'PHPMailer\\PHPMailer\\SMTP', get_class( $GLOBALS['phpmailer']->getSMTPInstance() ), 'the site gets its own connection object back' );

	list( $id, $time ) = $send( 'silent', 4 );
	opf_ok( $time < 7, 'a server that says nothing: the visitor waited ' . round( $time, 1 ) . ' s' );
	opf_eq( array( 'queued', 1 ), $row( $id ), 'and it is tried again later' );

	list( $id, $time ) = $send( 'drip', 4 );
	opf_ok( $time < 14, 'a server that answers bit by bit: the visitor waited ' . round( $time, 1 ) . ' s' );
	opf_eq( array( 'queued', 1 ), $row( $id ), 'tried again later' );
	opf_eq( 0, $count( 'drip' ), 'nothing was handed over' );

	list( $id, $time ) = $send( 'late', 4 );
	opf_eq( array( 'sent', 1 ), $row( $id ), 'a slow yes after the message is waited for' );
	opf_eq( 1, $count( 'late' ), 'one copy' );

	list( $id, $time ) = $send( 'mute', 4 );
	opf_ok( $time < 15, 'no answer after the message: the visitor waited ' . round( $time, 1 ) . ' s' );
	opf_eq( array( 'failed', 1 ), $row( $id ), 'what may have arrived is not sent again by itself' );
	opf_ok( false !== strpos( (string) Mailer::get( $id )['last_error'], 'may have been delivered' ), 'and says why' );
	opf_ok( in_array( $id, $given_up, true ), 'the hook hears that it is given up' );
	$set( $id, array(), 60 );
	$mode = 'ok';
	$had  = $count( 'ok' );
	Mailer::run( 1 );
	opf_eq( array( 1, $had ), array( $count( 'mute' ), $count( 'ok' ) ), 'one copy, also after another run' );

	list( $id, $time ) = $send( 'reject', 4 );
	opf_eq( array( 'queued', 1 ), $row( $id ), 'a clear no after the message is tried again' );

	list( $id, $time ) = $send( 'silent', 0 );
	opf_eq( array( 'queued', 1 ), $row( $id ), 'where nobody waits it is tried too' );
	opf_ok( $time > 30 && $time < 75, 'and bounded: ' . round( $time, 1 ) . ' s' );

	// S4: what is changed for one message is put back, and several hosts share one limit.
	$shared              = $GLOBALS['phpmailer'];
	$shared->Timeout     = 300;
	$send( 'ok', 4 );
	opf_eq( 300, $GLOBALS['phpmailer']->Timeout, 'S4: the time limit of the shared mailer is put back' );
	$own = new class() extends \PHPMailer\PHPMailer\SMTP {};
	$GLOBALS['phpmailer']->setSMTPInstance( $own );
	$own->Timelimit = 300;
	$mode           = 'ok';
	$id             = $queue( 'own-class' );
	Mailer::run( 1, 4 );
	opf_eq( array( 'sent', 300, 300 ), array( Mailer::get( $id )['status'], $own->Timeout, $own->Timelimit ), "S4: and those of a plugin's own SMTP class" );
	$GLOBALS['phpmailer']->setSMTPInstance( new \PHPMailer\PHPMailer\SMTP() );
	$three = function ( $mailer ) use ( $servers ) {
		$mailer->Host = str_repeat( '127.0.0.1:' . $servers['silent'][1] . ';', 3 );
	};
	add_action( 'phpmailer_init', $three, PHP_INT_MAX );
	list( $id, $time ) = $send( 'silent', 4 );
	remove_action( 'phpmailer_init', $three, PHP_INT_MAX );
	opf_ok( $time < 5.5, 'S4: three silent hosts, one limit: ' . round( $time, 1 ) . ' s' );

	// S1: a plugin that sends from pre_wp_mail with a mailer of its own.
	$instead = static function ( $pre, $atts ) {
		require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
		require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
		require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		$own = new \PHPMailer\PHPMailer\PHPMailer( true );
		$own->setFrom( 'site@opfsmtp.test' );
		$own->addAddress( $atts['to'] );
		$own->Subject = $atts['subject'];
		$own->Body    = 'x';
		do_action_ref_array( 'phpmailer_init', array( &$own ) );
		return $own->send();
	};
	$kept                 = $GLOBALS['phpmailer'];
	$GLOBALS['phpmailer'] = null;
	add_filter( 'pre_wp_mail', $instead, 10, 2 );
	$mode = 'ok';
	$had  = $count( 'ok' );
	$id   = $queue( 'instead' );
	try {
		Mailer::run( 1, 4 );
	} catch ( \Throwable $e ) {
		echo 'S1: ', $e->getMessage(), "\n";
	}
	remove_filter( 'pre_wp_mail', $instead, 10 );
	$GLOBALS['phpmailer'] = $kept;
	opf_eq( array( 'sent', 1 ), $row( $id ), 'S1: a mailer of another plugin, and none of the site: sent once' );
	opf_eq( 1, $count( 'ok' ) - $had, 'S1: one copy' );

	// S1: whatever dies after the message left does not send it again.
	$seen = '';
	$dies = static function () use ( &$id, &$seen ) {
		$seen = (string) Mailer::get( $id )['last_error'];
		throw new \Error( 'after the mail left' );
	};
	add_action( 'wp_mail_succeeded', $dies );
	$id = $queue( 'dies-after' );
	Mailer::run( 1, 4 );
	remove_action( 'wp_mail_succeeded', $dies );
	opf_eq( array( 'sent', 1 ), $row( $id ), 'S1: an error after the mail left' );
	opf_ok( false !== strpos( $seen, 'may have been delivered' ), 'S1: the row said so before the answer of the server was in' );
	$id = $queue( 'killed-handed' );
	$set( $id, array( 'status' => 'sending', 'attempts' => 1, 'last_error' => $seen ), 20 * MINUTE_IN_SECONDS );
	Mailer::run( 1 );
	opf_eq( array( 'failed', 1 ), $row( $id ), 'S1: killed after handing over: not sent again' );

	// S2: another mail sent while ours is finishing is none of our business.
	foreach ( array( 'mute' => 'wp_mail_failed', 'ok' => 'wp_mail_succeeded' ) as $of => $hook ) {
		$alert = null;
		$tell  = function () use ( &$alert, &$mode, $run ) {
			if ( null !== $alert ) {
				return;
			}
			$alert = '';
			$mode  = 'ok';
			wp_mail( "admin-$run@opfsmtp.test", 'alert', 'something happened' );
			$alert = (string) $GLOBALS['phpmailer']->AltBody;
		};
		add_action( $hook, $tell );
		$mode = $of;
		$id   = $queue( "nested-$of" );
		$had  = $count( 'ok' );
		Mailer::run( 1, 4 );
		remove_action( $hook, $tell );
		opf_eq( array( 'mute' === $of ? 'failed' : 'sent', 1 ), $row( $id ), "S2: $hook sends a mail of its own" );
		opf_eq( '', $alert, "S2: which gets no text of ours ($hook)" );
	}

	// S3: one address takes it and one does not.
	$mode = 'ccbad';
	$had  = $count( 'ccbad' );
	$id   = Mailer::queue(
		array(
			'recipient' => "good-$run@opfsmtp.test",
			'subject'   => 'smtp partly',
			'body_text' => 'x',
			'headers'   => array( "Cc: bad-$run@opfsmtp.test" ),
		)
	);
	Mailer::run( 1, 4 );
	opf_eq( array( 'sent', 1 ), $row( $id ), 'S3: not sent again' );
	opf_eq( 1, $count( 'ccbad' ) - $had, 'S3: one copy' );
	opf_ok( false !== strpos( (string) Mailer::get( $id )['last_error'], "bad-$run@opfsmtp.test" ), 'S3: the row names the refused address' );
	$log = Mailer::log( array( 'status' => 'sent', 'per_page' => 1 ) );
	opf_ok( false !== strpos( $log['items'][0]['last_error'], 'refused' ), 'S3: the mail log says so' );
	$health = Mail_Cron::test_mail()['description'];
	opf_ok( false !== strpos( $health, 'refused' ), 'S3: and Site Health' );
	opf_ok( false !== strpos( $health, 'may have been delivered' ), 'Site Health says which may have arrived' );

	// Another plugin sends a mail from inside phpmailer_init: the mailer then holds its message, not ours.
	$within = function () use ( $run ) {
		static $done = false;
		if ( ! $done ) {
			$done = true;
			wp_mail( "admin-$run@opfsmtp.test", 'alert from inside', 'x' );
		}
	};
	add_action( 'phpmailer_init', $within, 5 );
	$mode = 'ok';
	$id   = $queue( 'inside' );
	Mailer::run( 1, 4 );
	remove_action( 'phpmailer_init', $within, 5 );
	opf_eq( array( 'queued', 1 ), $row( $id ), 'a mail sent from phpmailer_init: ours did not leave and is tried again' );

	// A replaced wp_mail(): no answer and a throw may follow a message that left; a no is a no.
	$kept    = $GLOBALS['phpmailer'];
	$answers = array();
	// The mailer of WordPress has a class of its own only in the newer ones.
	if ( is_readable( ABSPATH . WPINC . '/class-wp-phpmailer.php' ) ) {
		require_once ABSPATH . WPINC . '/class-wp-phpmailer.php';
	}
	class_alias( class_exists( 'WP_PHPMailer', false ) ? 'WP_PHPMailer' : 'PHPMailer\\PHPMailer\\PHPMailer', 'Opf_Test_Mailer' );
	foreach ( array( 'null', 'false' ) as $answer ) {
		$GLOBALS['phpmailer'] = new class( true ) extends \Opf_Test_Mailer {
			public $answer;
			#[\ReturnTypeWillChange]
			public function send() {
				remove_all_actions( 'wp_mail_succeeded' );
				return 'null' === $this->answer ? null : false;
			}
		};
		$GLOBALS['phpmailer']->answer = $answer;
		$id                           = $queue( "says-$answer" );
		Mailer::run( 1, 4 );
		$answers[ $answer ] = $row( $id );
	}
	$GLOBALS['phpmailer'] = $kept;
	opf_eq( array( 'failed', 1 ), $answers['null'], 'no answer: may have been delivered, not sent again' );
	opf_eq( array( 'queued', 1 ), $answers['false'], 'a clear false is tried again' );
	$throws = static function () {
		throw new \Error( 'gateway gone' );
	};
	$says   = static function () {
		do_action( 'wp_mail_failed', new \WP_Error( 'x', 'refused' ) );
		return false;
	};
	foreach ( array( 'throws' => $throws, 'refuses' => $says ) as $name => $instead ) {
		add_filter( 'pre_wp_mail', $instead );
		$id = $queue( $name );
		Mailer::run( 1, 4 );
		remove_filter( 'pre_wp_mail', $instead );
		$answers[ $name ] = $row( $id );
		$answers['why']   = (string) Mailer::get( $id )['last_error'];
		if ( 'throws' === $name ) {
			opf_ok( false !== strpos( $answers['why'], 'may have been delivered' ), 'and the row says so' );
		}
	}
	opf_eq( array( 'failed', 1 ), $answers['throws'], 'a throw and nothing told whether it left: not sent again' );
	opf_eq( array( 'queued', 1 ), $answers['refuses'], 'an error from wp_mail_failed is tried again' );

	// Another run took the row back and claimed it again while this one was sending.
	foreach ( array( 'ok', 'reject' ) as $of ) {
		$mode   = $of;
		$id     = $queue( "claim-$of" );
		$during = function () use ( $wpdb, $table, $id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET attempts = attempts + 1 WHERE id = %d', $table, $id ) );
		};
		Mailer::run( 1 );
		$during = null;
		opf_eq( array( 'sending', 2 ), $row( $id ), "the row of a later claim is left alone ($of)" );
		$wpdb->delete( $table, array( 'id' => $id ) );
	}

	// A process that was killed while it was sending.
	$mode = 'ok';
	$last = $queue( 'killed-last' );
	$set( $last, array( 'status' => 'sending', 'attempts' => 5 ), 20 * MINUTE_IN_SECONDS );
	$four = $queue( 'killed-four' );
	$set( $four, array( 'status' => 'sending', 'attempts' => 4 ), 20 * MINUTE_IN_SECONDS );
	opf_ok( Mail_Cron::late() >= 2, 'a row left in "sending" counts as waiting' );
	$given_up = array();
	Mailer::run( 5 );
	opf_eq( array( 'failed', 5 ), $row( $last ), 'the fifth attempt was the last' );
	opf_eq( array( 'sent', 5 ), $row( $four ), 'after the fourth there is a fifth' );
	opf_ok( in_array( $last, $given_up, true ), 'the hook hears of the one given up' );
	$health = Mail_Cron::test_mail();
	opf_ok( 'recommended' === $health['status'] && false !== strpos( $health['description'], 'could not be sent' ), 'Site Health says that mail was given up' );

	// WP-Cron is trusted only while nothing is left waiting.
	$seen = get_option( Mail_Cron::SEEN );
	update_option( Mail_Cron::SEEN, time(), false );
	add_filter( 'openforms_cron_disabled', '__return_false' );
	// No event is overdue, because there is none: as after the option that holds them was written over.
	add_filter( 'pre_option_cron', static function () {
		return array( 'version' => 2 );
	} );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE recipient LIKE %s', $table, '%' . $wpdb->esc_like( '@opfsmtp.test' ) ) );
	$old = $queue( 'left' );
	$set( $old, array(), 10 * MINUTE_IN_SECONDS );
	opf_ok( ! Mail_Cron::background(), 'mail left waiting: this request sends' );
	if ( $seen ) {
		update_option( Mail_Cron::SEEN, $seen, false );
	} else {
		delete_option( Mail_Cron::SEEN );
	}
} finally {
	foreach ( $servers as $server ) {
		posix_kill( $server[0], 9 );
	}
	array_map( 'unlink', glob( "$dir/*" ) );
	rmdir( $dir );
	delete_transient( Mailer::DOWN );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE recipient LIKE %s', $table, '%' . $wpdb->esc_like( '@opfsmtp.test' ) ) );
}
opf_done();
