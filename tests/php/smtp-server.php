<?php
/**
 * The mail servers that misbehave, shared by smtp-test.php and smtp-cases-test.php.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Mail_Cron;
use Liberonda\Forms\Mailer;

global $wpdb;
$table = $wpdb->prefix . 'liberonda_forms_mail';
$run   = strtolower( wp_generate_password( 6, false ) );
$dir   = sys_get_temp_dir() . "/lbf-smtp-$run";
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
add_filter( 'liberonda_forms_send_after_response', '__return_false' );
$given_up = array();
add_action(
	'liberonda_forms_mail_failed',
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
	return Mailer::queue( array( 'recipient' => "$name-$run@lbfsmtp.test", 'subject' => "smtp $name", 'body_text' => 'x' ) );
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

/** Stops the servers and removes what the suite made. */
$clean = function () use ( $servers, $dir, $wpdb, $table ) {
	foreach ( $servers as $server ) {
		posix_kill( $server[0], 9 );
	}
	array_map( 'unlink', glob( "$dir/*" ) );
	rmdir( $dir );
	delete_transient( Mailer::DOWN );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE recipient LIKE %s', $table, '%' . $wpdb->esc_like( '@lbfsmtp.test' ) ) );
};
