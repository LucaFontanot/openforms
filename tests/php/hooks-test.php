<?php
/**
 * Fields and data of other plugins in a submission: liberonda_forms_extra_errors and liberonda_forms_entry_meta.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';

use Liberonda\Forms\Entries;
use Liberonda\Forms\Privacy;
use Liberonda\Forms\Submission;

global $wpdb;
add_filter( 'liberonda_forms_send_after_response', '__return_false' );
liberonda_forms_isolate( 'lbfhooks ' );
$run  = strtolower( wp_generate_password( 6, false ) );
$mail = "h$run@lbfhooks.test";
$id   = liberonda_forms_make(
	array(
		'title'  => 'lbfhooks Form',
		'fields' => array(
			array( 'key' => 'email', 'type' => 'email', 'label' => 'E' ),
			array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M', 'required' => true ),
		),
	),
	true
);

$asked = array();
$want  = array();
$give  = array();
$break = '';
add_filter(
	'liberonda_forms_extra_errors',
	function ( $errors, $form_id, $request, $context ) use ( &$asked, &$want, &$break ) {
		$asked[] = array( 'errors', $form_id, $request, $context );
		if ( 'errors' === $break ) {
			throw new Error( 'broken plugin' );
		}
		return 'junk' === $break ? 'junk' : $errors + $want;
	},
	10,
	4
);
add_filter(
	'liberonda_forms_entry_meta',
	function ( $meta, $form_id, $request, $context ) use ( &$asked, &$give, &$break ) {
		$asked[] = array( 'meta', $form_id, $request, $context );
		if ( 'meta' === $break ) {
			throw new Error( 'broken plugin' );
		}
		return 'junk' === $break ? 'junk' : $meta + $give;
	},
	10,
	4
);
$created = array();
add_action(
	'liberonda_forms_entry_created',
	function ( $entry ) use ( &$created ) {
		$created[] = $entry;
	}
);

$post  = function ( $message, array $more = array() ) use ( $id, $mail ) {
	return $more + array(
		'liberonda_forms'          => array(
			'email'   => $mail,
			'message' => $message,
		),
		'liberonda_forms_token'    => Submission::token( $id ),
		'liberonda_forms_signals'  => '{"keys":9,"ms":9000}',
		'liberonda_forms_instance' => "lbf-$id",
		'my_box'       => '1',
	);
};
$send  = function ( array $request, $js = true ) use ( $id ) {
	return Submission::process(
		$id,
		$request,
		array(
			'js'         => $js,
			'ip'         => '93.41.' . wp_rand( 1, 250 ) . '.1',
			'user_agent' => 'h',
		)
	);
};
$total = function () use ( $id ) {
	return Entries::query(
		array(
			'form'   => $id,
			'status' => 'all',
		)
	)['total'];
};
$text  = 'Ho letto l’informativa: è vera — 😀';

// Errors of another plugin keep the message out, on both roads.
$want = array(
	'my-box-1'    => 'Tick <b>this</b>.',
	'bad id"><x'  => 'no',
	'other.field' => '',
);
foreach ( array( true, false ) as $js ) {
	$r    = $send( $post( 'one' ), $js );
	$road = $js ? 'script' : 'no script';
	liberonda_forms_eq( array( 'invalid', 422, array(), array( 'my-box-1' => 'Tick this.', "lbf-$id-form" => 'no' ) ), array( $r['status'], Submission::http_status(), $r['errors'], isset( $r['extra'] ) ? $r['extra'] : null ), "$road: refused with the message by its id" );
	liberonda_forms_eq( $js ? null : 'one', isset( $r['values']['message'] ) ? $r['values']['message'] : null, "$road: answers kept for the page without script only" );
}
liberonda_forms_eq( 0, $total(), 'nothing stored' );
liberonda_forms_eq( array( 'errors', 'errors' ), array_column( $asked, 0 ), 'and no meta asked for' );
list( , $form_id, $request, $context ) = $asked ? $asked[0] : array( 0, 0, array(), array() );
$context += array(
	'instance' => null,
	'js'       => null,
	'source'   => null,
	'user_id'  => null,
	'lang'     => '',
);
liberonda_forms_eq( array( $id, "lbf-$id", true, 'rest', 0 ), array( $form_id, $context['instance'], $context['js'], $context['source'], $context['user_id'] ), 'form and context' );
liberonda_forms_ok( isset( $request['my_box'] ) && '' !== $context['lang'], 'request and language' );
liberonda_forms_eq( 'post', isset( $asked[1] ) ? $asked[1][3]['source'] : null, 'without script the source is post' );
$send( $post( 'x', array( 'liberonda_forms_instance' => '"><s' ) ) );
liberonda_forms_eq( "lbf-$id", $asked ? end( $asked )[3]['instance'] : null, 'a junk instance counts as the first copy' );

// Field errors come first: other plugins are not asked.
$asked = array();
$send( $post( '' ) );
liberonda_forms_eq( array(), $asked, 'not asked while the fields are wrong' );

// Stored with the entry, given to the hook, once per stored message.
$want  = array();
$meant = array(
	'liberonda-privacy' => array(
		'text'   => $text,
		'ticked' => array( 'news' => true ),
	),
);
$give  = $meant + array( 'broken' => 'not an array' );
$asked = array();
$try   = $post( 'stored', array( 'liberonda_forms_try' => bin2hex( random_bytes( 16 ) ) ) );
$r     = $send( $try );
$entry = Entries::get( $r['_entry'] );
liberonda_forms_eq( $meant, isset( $entry['meta'] ) ? $entry['meta'] : null, 'stored under the key of the plugin' );
liberonda_forms_eq( $meant, $created ? end( $created )['meta'] ?? null : null, 'and given to liberonda_forms_entry_created' );
liberonda_forms_eq( array(), Entries::notes( $entry['id'] ), 'it is no note' );
$asked   = array();
$created = array();
$send( $try );
unset( $try['liberonda_forms_token'] );
$send( $try );
liberonda_forms_eq( array( array(), array(), 1 ), array( $asked, $created, $total() ), 'a repeated submission asks nothing again' );

// Quarantine keeps it; the release gives it, unchanged.
$give    = array( 'liberonda-privacy' => array( 'text' => 'seen then' ) );
$created = array();
$r       = $send( $post( 'x http://a.com/1 http://b.com/2 http://c.com/3' ), false );
$give    = array( 'liberonda-privacy' => array( 'text' => 'changed later' ) );
liberonda_forms_eq( array( 'quarantine', array() ), array( Entries::get( $r['_entry'] )['status'], $created ), 'held, hook not yet' );
Entries::release( $r['_entry'] );
liberonda_forms_eq( array( 'liberonda-privacy' => array( 'text' => 'seen then' ) ), isset( $created[0]['meta'] ) ? $created[0]['meta'] : null, 'released with what was seen' );

// Trusted code (the public API) runs both, and says so.
$asked = array();
$want  = array();
$r     = Submission::process(
	$id,
	array( 'liberonda_forms' => array( 'message' => 'from code' ) ),
	array(
		'trusted'   => true,
		'source'    => 'api',
		'skip_spam' => true,
	)
);
liberonda_forms_eq( array( 'ok', array( 'errors', 'meta' ), 'api' ), array( $r['status'], array_column( $asked, 0 ), isset( $asked[0] ) ? $asked[0][3]['source'] : null ), 'api road' );

// A fault of another plugin never costs the message.
foreach ( array( 'errors', 'meta', 'junk' ) as $mode ) {
	$break = $mode;
	$r     = $send( $post( "broken $mode" ) );
	liberonda_forms_eq( 'ok', $r['status'], "accepted with a broken plugin ($mode)" );
}
$break = '';

// Too large: refused with a note, never cut.
$give  = array( 'a' => array( 'text' => str_repeat( 'è', 8200 ) ) );
$r     = $send( $post( 'large' ) );
$entry = Entries::get( $r['_entry'] );
liberonda_forms_eq( array( 'ok', array() ), array( $r['status'], isset( $entry['meta'] ) ? $entry['meta'] : null ), 'accepted without it' );
liberonda_forms_ok( false !== strpos( implode( ' ', array_column( Entries::notes( $entry['id'] ), 'text' ) ), '16 KB' ), 'with a note' );
$give  = array( 'a' => array( 'text' => str_repeat( 'è', 8000 ) ) );
$entry = Entries::get( $send( $post( 'fits' ) )['_entry'] );
liberonda_forms_eq( 16000, isset( $entry['meta']['a']['text'] ) ? strlen( $entry['meta']['a']['text'] ) : 0, 'counted as written, not as escaped' );

// Export, erasure and deletion.
$give = $meant;
$r    = $send( $post( 'private' ) );
$out  = wp_json_encode( Privacy::export( $mail )['data'], JSON_UNESCAPED_UNICODE );
liberonda_forms_ok( false !== strpos( $out, 'Ho letto l’informativa' ) && false !== strpos( $out, 'liberonda-privacy' ), 'in the export of the person' );
Privacy::erase( $mail );
liberonda_forms_eq( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE entry_id = %d AND kind = 'meta'", $wpdb->prefix . 'liberonda_forms_notes', $r['_entry'] ) ), 'gone with the entry' );

// Round trip of a box: the id of the error, built from the instance a plugin is given, is the id
// of its box, in the copy that was sent. Copies lbf-N and lbf-N-2 are not mixed up.
remove_all_filters( 'liberonda_forms_extra_errors' );
add_filter(
	'liberonda_forms_extra_html',
	static function ( $html, $form_id, $context ) {
		return $html . '<p><input type="checkbox" id="' . esc_attr( $context['instance'] ) . '-box" name="lbfx" value="1"></p>';
	},
	10,
	3
);
add_filter(
	'liberonda_forms_extra_errors',
	static function ( $errors, $form_id, $request, $context ) {
		return array( $context['instance'] . '-box' => 'Tick it.' );
	},
	10,
	4
);
$shown = static function () use ( $id ) {
	Liberonda\Forms\Renderer::reset();
	$html = Liberonda\Forms\Renderer::form( $id ) . Liberonda\Forms\Renderer::form( $id );
	$page = new DOMDocument();
	@$page->loadHTML( '<?xml encoding="utf-8">' . $html ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	return new DOMXPath( $page );
};
foreach ( array( 0, 1 ) as $at ) {
	$doms   = array( "lbf-$id", "lbf-$id-2" );
	$before = array( $_SERVER['REQUEST_METHOD'] ?? null, $_POST );
	// Shown, then sent: one call for both, as one theme prints both responses of a page.
	foreach ( array( false, true ) as $back ) {
		if ( $back ) {
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST                     = wp_slash( array( 'liberonda_forms_form' => (string) $id, 'liberonda_forms_instance' => $sent, 'liberonda_forms_code' => Liberonda\Forms\Renderer::code() ) + $post( "round $at" ) );
			Submission::handle_post();
		}
		$x    = $shown();
		$sent = $x->query( '//input[@name="liberonda_forms_instance"]' )->item( $at )->getAttribute( 'value' );
	}
	list( $_SERVER['REQUEST_METHOD'], $_POST ) = $before;
	$box = $doms[ $at ] . '-box';
	liberonda_forms_eq( 'true', $x->query( "//input[@id='$box']" )->item( 0 )->getAttribute( 'aria-invalid' ), "copy $at, no script: the box is marked" );
	liberonda_forms_eq( "$box-error", $x->query( "//input[@id='$box']" )->item( 0 )->getAttribute( 'aria-describedby' ), "copy $at: tied to its message" );
	liberonda_forms_eq( 1, $x->query( "//*[@id='$box-error']" )->length, "copy $at: the message is beside it" );
	liberonda_forms_eq( 1, $x->query( "//a[@href='#$box']" )->length, "copy $at: the summary links to it" );
	liberonda_forms_eq( 1, $x->query( '//*[@aria-invalid="true"][@name="lbfx"]' )->length, "copy $at: the other copy is left alone" );
}
// A page made before an update names a copy that is no longer printed: the first one answers.
$before                    = array( $_SERVER['REQUEST_METHOD'] ?? null, $_POST );
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST                     = wp_slash( array( 'liberonda_forms_form' => (string) $id, 'liberonda_forms_instance' => "lbf-$id-99" ) + $post( 'round old' ) );
Submission::handle_post();
$x                         = $shown();
list( $_SERVER['REQUEST_METHOD'], $_POST ) = $before;
liberonda_forms_eq( 'true', $x->query( "//input[@id='lbf-$id-box']" )->item( 0 )->getAttribute( 'aria-invalid' ), 'a page of older code gets its errors back' );
liberonda_forms_eq( 1, $x->query( '//*[@aria-invalid="true"][@name="lbfx"]' )->length, 'a page of older code: once' );
// The script posts the id of the form it sends.
foreach ( array( "lbf-$id", "lbf-$id-2" ) as $dom ) {
	$r = $send( $post( 'script', array( 'liberonda_forms_instance' => $dom ) ) );
	liberonda_forms_eq( array( "$dom-box" => 'Tick it.' ), $r['extra'] ?? null, "$dom with the script" );
}

// A listener that throws in any filter on the visitor's road: the form is drawn, the message is stored.
remove_all_filters( 'liberonda_forms_extra_html' );
remove_all_filters( 'liberonda_forms_extra_errors' );
$want  = array();
$give  = array();
$break = '';
$other = liberonda_forms_make(
	array(
		'title'  => 'lbfhooks Broken',
		'fields' => array(
			array( 'key' => 'email', 'type' => 'email', 'label' => 'E', 'block_free' => true ),
			array( 'key' => 'pick', 'type' => 'select', 'label' => 'P', 'choices_from' => 'list', 'source_list' => "a | Alpha\nb | Beta" ),
			array( 'key' => 'tel', 'type' => 'phone', 'label' => 'T' ),
			array( 'key' => 'doc', 'type' => 'file', 'label' => 'F' ),
			array( 'key' => 'who', 'type' => 'text', 'label' => 'W', 'default' => '{user:meta.nickname}' ),
		),
	),
	true
);
$fired = array();
$throw = function () use ( &$fired ) {
	$fired[ current_filter() ] = true;
	throw new Error( 'broken plugin' );
};
$hooks = array( 'template', 'country', 'field_options', 'free_mail_domains', 'user_meta_allowed', 'max_upload_bytes', 'file_link_days', 'upload_limits', 'captcha_hosts', 'mail_attachments', 'allow_private_hosts', 'texts_per_number' );
foreach ( $hooks as $name ) {
	add_filter( "liberonda_forms_$name", $throw );
}
$html = do_shortcode( '[liberonda_forms id="' . $other . '"]' );
liberonda_forms_ok( false !== strpos( $html, 'Alpha' ) && false !== strpos( $html, 'lbf-' . $other ), 'drawn although every listener throws' );
$ask = function ( $address ) use ( $other ) {
	return Submission::process(
		$other,
		array(
			'liberonda_forms'         => array( 'email' => $address, 'pick' => 'a' ),
			'liberonda_forms_token'   => Submission::token( $other ),
			'liberonda_forms_signals' => '{"keys":9,"ms":9000}',
		),
		array( 'js' => true, 'ip' => '93.42.' . wp_rand( 1, 250 ) . '.1', 'user_agent' => 'h' )
	);
};
liberonda_forms_eq( 'invalid', $ask( "h$run@gmail.com" )['status'], 'the own list of free addresses still counts' );
$ask( $mail );
$kept = Entries::query( array( 'form' => $other, 'status' => 'all' ) );
liberonda_forms_eq( 1, $kept['total'], 'the message is stored' );
liberonda_forms_eq( array( 30 * MB_IN_BYTES, true ), array( Liberonda\Forms\Uploads::largest( array( 'type' => 'file', 'max_size' => 30 ) ), Liberonda\Forms\Services\Phone::allowed( "+39000$run" ) ), 'the usual limits hold' );
$local = Liberonda\Forms\Submission::filtered( 'liberonda_forms_allow_private_hosts', false, 'localhost', 'http://localhost/' );
liberonda_forms_eq( false, $local, 'private addresses stay closed' );
foreach ( $hooks as $name ) {
	remove_filter( "liberonda_forms_$name", $throw );
}
liberonda_forms_eq( array(), array_diff( array( 'liberonda_forms_template', 'liberonda_forms_country', 'liberonda_forms_field_options', 'liberonda_forms_free_mail_domains', 'liberonda_forms_max_upload_bytes', 'liberonda_forms_texts_per_number' ), array_keys( $fired ) ), 'the listeners were really asked' );
liberonda_forms_done();
