<?php
/**
 * Messages the mail table refused: none lost, none doubled, none sent when it should not be.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';

use OpenForms\Copy;
use OpenForms\Entries;
use OpenForms\Mail_Spill;
use OpenForms\Mailer;
use OpenForms\Privacy;
use OpenForms\Submission;

global $wpdb;
add_filter( 'openforms_send_after_response', '__return_false' );
opf_isolate( 'opfspill ' );
// Names of this run only: no other process takes these messages.
Mail_Spill::$option = 'opf_mail_retry_test';
Mail_Spill::$lost   = 'opf_mail_lost_test';
$table              = $wpdb->prefix . 'opf_mail';
$run                = strtolower( wp_generate_password( 6, false ) );
$broken             = function ( callable $work ) use ( $table, $wpdb ) {
	$break  = function ( $query ) use ( $table ) {
		return false !== strpos( $query, "INSERT INTO `$table`" ) ? 'BROKEN' : $query;
	};
	$silent = $wpdb->suppress_errors( true );
	add_filter( 'query', $break );
	$out = $work();
	remove_filter( 'query', $break );
	$wpdb->suppress_errors( $silent );
	return $out;
};
$clean              = function () {
	delete_option( Mail_Spill::$option );
	delete_option( Mail_Spill::$lost );
};
$form               = function ( array $settings = array() ) {
	return opf_form(
		array(
			'title'         => 'opfspill Form',
			'fields'        => array(
				array( 'key' => 'email', 'type' => 'email', 'label' => 'E' ),
				array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M' ),
			),
			'settings'      => $settings,
			'notifications' => array( array( 'id' => 'n111111', 'name' => 'o', 'enabled' => true, 'to' => array( '{site:email}' ), 'subject' => 's', 'message' => '{all_fields}' ) ),
		),
		true
	);
};
$newest             = function ( $id ) {
	return Entries::query( array( 'form' => $id, 'status' => 'all', 'per_page' => 1 ) )['items'][0];
};
$send               = function ( $id, $email, $message ) use ( $newest ) {
	Submission::process( $id, array( 'opf' => array( 'email' => $email, 'message' => $message ), 'opf_token' => Submission::token( $id ), 'opf_signals' => '{"keys":9,"ms":9000}' ), array( 'js' => true, 'ip' => '93.40.1.1' ) );
	return $newest( $id );
};
$rows               = function ( $id ) use ( $wpdb, $table ) {
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id = %d ORDER BY id', $table, $id ), ARRAY_A );
};
$of                 = function ( $entry ) use ( $wpdb, $table ) {
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE entry_id = %d ORDER BY id', $table, $entry['id'] ), ARRAY_A );
};
$notes              = function ( $entry ) {
	return implode( ' ', array_column( Entries::notes( $entry['id'] ), 'text' ) );
};
$clean();

// A run killed half way keeps what it had not written, and writes nothing twice.
$id = $form();
$broken(
	function () use ( $send, $id, $run ) {
		for ( $i = 0; $i < 5; $i++ ) {
			$send( $id, "e$i-$run@opfspill.test", "message $i" );
		}
	}
);
opf_eq( 5, count( Mail_Spill::items() ), 'five kept' );
$nth = 0;
$die = function ( $query ) use ( &$nth, $table ) {
	if ( false !== strpos( $query, "INSERT INTO `$table`" ) && 3 === ++$nth ) {
		throw new Error( 'killed' );
	}
	return $query;
};
add_filter( 'query', $die );
try {
	Mail_Spill::retry();
} catch ( Error $e ) {
	unset( $e );
}
remove_filter( 'query', $die );
opf_eq( array( 3, 2 ), array( count( Mail_Spill::items() ), count( $rows( $id ) ) ), 'killed at the third: three wait, two written' );
Mail_Spill::retry();
Mail_Spill::retry();
opf_eq( array( 0, 5 ), array( count( Mail_Spill::items() ), count( $rows( $id ) ) ), 'five rows, no doubles' );

// A run started while one is writing.
$clean();
$id = $form();
$broken(
	function () use ( $send, $id, $run ) {
		$send( $id, "two-$run@opfspill.test", 'two at once' );
	}
);
// Another process holds the lock of the runs, as a run of its own would.
$other = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
$name  = 'opf_' . md5( DB_NAME . $wpdb->prefix . 'spillrun' );
$other->get_var( $other->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) );
Mail_Spill::retry();
opf_eq( 0, count( $rows( $id ) ), 'while another run is on, this one writes nothing' );
$other->get_var( $other->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
Mail_Spill::retry();
Mail_Spill::retry();
opf_eq( 1, count( $rows( $id ) ), 'then once' );

// Beyond the cap nothing disappears without a word.
$clean();
$entry = $send( $id, "cap-$run@opfspill.test", 'the cap' );
$broken(
	function () use ( $entry, $run ) {
		for ( $i = 0; $i < Mail_Spill::MAX + 5; $i++ ) {
			Mailer::queue( array( 'entry_id' => $i < Mail_Spill::MAX ? 0 : $entry['id'], 'recipient' => "z$i-$run@opfspill.test", 'subject' => "$i", 'body_text' => 'x' ) );
		}
	}
);
opf_eq( array( Mail_Spill::MAX, 5 ), array( count( Mail_Spill::items() ), (int) get_option( Mail_Spill::$lost ) ), 'five over the cap are counted' );
opf_ok( false !== strpos( $notes( $entry ), 'too many' ), 'and written on the entry' );
opf_ok( false !== strpos( OpenForms\Mail_Cron::test_mail()['description'], 'given up' ), 'and shown in Site Health' );

// After the last attempt, a note.
$clean();
$entry = $send( $id, "give-$run@opfspill.test", 'given up' );
$broken(
	function () use ( $entry, $run ) {
		Mailer::queue( array( 'entry_id' => $entry['id'], 'recipient' => "g-$run@opfspill.test", 'subject' => 's', 'body_text' => 'x' ) );
		Mail_Spill::retry();
		Mail_Spill::retry();
		opf_eq( 1, Mail_Spill::items()[0]['tries'], 'the next attempt waits' );
		for ( $i = 0; $i < 10 && Mail_Spill::items(); $i++ ) {
			$list            = Mail_Spill::items();
			$list[0]['next'] = 0;
			update_option( Mail_Spill::$option, $list, false );
			Mail_Spill::retry();
		}
	}
);
opf_eq( array( 0, 1 ), array( count( Mail_Spill::items() ), (int) get_option( Mail_Spill::$lost ) ), 'given up after a limit' );
opf_ok( false !== strpos( $notes( $entry ), 'given up' ), 'with a note' );

// A copy that waits counts as a copy on its way.
$clean();
$id    = $form( array( 'copy' => array( 'mode' => 'always' ) ) );
$entry = $broken(
	function () use ( $send, $id, $run ) {
		return $send( $id, "c-$run@opfspill.test", 'copy please' );
	}
);
opf_ok( Copy::request( $entry, Entries::doc( $entry ), '93.1.1.1' ), 'asked again: it is coming' );
Mail_Spill::retry();
opf_eq( 1, count( array_keys( array_column( $rows( $id ), 'kind' ), 'copy', true ) ), 'one copy' );

// In quarantine the copy stays held; released before the retry, it is sent.
$clean();
$id     = $form( array( 'copy' => array( 'mode' => 'always' ) ) );
$entry  = $broken(
	function () use ( $id, $run, $newest ) {
		Submission::process( $id, array( 'opf' => array( 'email' => "d-$run@opfspill.test", 'message' => 'x http://a.com/1 http://b.com/2 http://c.com/3' ) ), array( 'js' => false, 'ip' => '93.1.1.2' ) );
		return $newest( $id );
	}
);
$copy   = array( 'entry_id' => $entry['id'], 'form_id' => $entry['form_id'], 'kind' => 'copy', 'status' => 'held', 'recipient' => "d-$run@opfspill.test", 'subject' => 's', 'body_text' => 'x' );
opf_eq( 'quarantine', $entry['status'], 'held entry' );
Mail_Spill::retry();
opf_eq( array( 'held' ), array_column( $rows( $id ), 'status' ), 'in quarantine the copy stays held' );
$wpdb->delete( $table, array( 'form_id' => $id ) );
$broken(
	function () use ( $copy ) {
		Mailer::queue( $copy );
	}
);
Entries::release( $entry['id'] );
Mail_Spill::retry();
opf_eq( array(), array_values( array_diff( array_column( $rows( $id ), 'status' ), array( 'queued', 'sent', 'sending' ) ) ), 'released: nothing stays held' );
opf_ok( in_array( 'copy', array_column( $rows( $id ), 'kind' ), true ), 'and the copy goes' );

// The bin is not mailed.
$entry = $send( $id, "bin-$run@opfspill.test", 'to the bin' );
$wpdb->delete( $table, array( 'entry_id' => $entry['id'] ) );
$broken(
	function () use ( $entry, $run ) {
		Mailer::queue( array( 'entry_id' => $entry['id'], 'form_id' => $entry['form_id'], 'recipient' => "bin-$run@opfspill.test", 'subject' => 's', 'body_text' => 'x' ) );
	}
);
Entries::set_status( $entry['id'], 'trash' );
Mail_Spill::retry();
opf_eq( 0, count( $of( $entry ) ), 'nothing from the bin' );
Entries::set_status( $entry['id'], 'read' );
Mail_Spill::retry();
opf_eq( 1, count( $of( $entry ) ), 'restored: sent' );

// Export, erasure by recipient, deletion of the entry and of the form.
$clean();
$id  = $form();
$who = "luisa-$run@opfspill.test";
$broken(
	function () use ( $who ) {
		Mailer::queue( array( 'recipient' => $who, 'subject' => 'SEGRETO', 'body_text' => 'x' ) );
	}
);
opf_ok( false !== strpos( wp_json_encode( Privacy::export( $who )['data'] ), 'SEGRETO' ), 'the export shows what waits for her' );
Privacy::erase( $who );
opf_eq( 0, count( Mail_Spill::items() ), 'erasure by recipient reaches it' );
$entry = $broken(
	function () use ( $send, $id, $run ) {
		return $send( $id, "del-$run@opfspill.test", 'delete me' );
	}
);
Entries::delete( $entry['id'] );
opf_eq( 0, count( Mail_Spill::items() ), 'deleting the entry reaches it' );
$broken(
	function () use ( $send, $id, $run ) {
		$send( $id, "form-$run@opfspill.test", 'delete the form' );
	}
);
OpenForms\Forms::delete( $id );
Mail_Spill::retry();
opf_eq( array( 0, 0 ), array( count( Mail_Spill::items() ), count( $rows( $id ) ) ), 'nothing of a deleted form is written' );

$clean();
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE recipient LIKE %s', $table, '%' . $wpdb->esc_like( '@opfspill.test' ) ) ); // phpcs:ignore
opf_done();
