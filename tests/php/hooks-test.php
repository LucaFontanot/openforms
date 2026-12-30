<?php
/**
 * Fields and data of other plugins in a submission: openforms_extra_errors and openforms_entry_meta.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';

use OpenForms\Entries;
use OpenForms\Privacy;
use OpenForms\Submission;

global $wpdb;
add_filter( 'openforms_send_after_response', '__return_false' );
opf_isolate( 'opfhooks ' );
$run  = strtolower( wp_generate_password( 6, false ) );
$mail = "h$run@opfhooks.test";
$id   = opf_form(
	array(
		'title'  => 'opfhooks Form',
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
	'openforms_extra_errors',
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
	'openforms_entry_meta',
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
	'openforms_entry_created',
	function ( $entry ) use ( &$created ) {
		$created[] = $entry;
	}
);

$post  = function ( $message, array $more = array() ) use ( $id, $mail ) {
	return $more + array(
		'opf'          => array(
			'email'   => $mail,
			'message' => $message,
		),
		'opf_token'    => Submission::token( $id ),
		'opf_signals'  => '{"keys":9,"ms":9000}',
		'opf_instance' => "opf-$id",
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
	opf_eq( array( 'invalid', 422, array(), array( 'my-box-1' => 'Tick this.', "opf-$id-form" => 'no' ) ), array( $r['status'], Submission::http_status(), $r['errors'], isset( $r['extra'] ) ? $r['extra'] : null ), "$road: refused with the message by its id" );
	opf_eq( $js ? null : 'one', isset( $r['values']['message'] ) ? $r['values']['message'] : null, "$road: answers kept for the page without script only" );
}
opf_eq( 0, $total(), 'nothing stored' );
opf_eq( array( 'errors', 'errors' ), array_column( $asked, 0 ), 'and no meta asked for' );
list( , $form_id, $request, $context ) = $asked ? $asked[0] : array( 0, 0, array(), array() );
$context += array(
	'instance' => null,
	'js'       => null,
	'source'   => null,
	'user_id'  => null,
	'lang'     => '',
);
opf_eq( array( $id, "opf-$id", true, 'rest', 0 ), array( $form_id, $context['instance'], $context['js'], $context['source'], $context['user_id'] ), 'form and context' );
opf_ok( isset( $request['my_box'] ) && '' !== $context['lang'], 'request and language' );
opf_eq( 'post', isset( $asked[1] ) ? $asked[1][3]['source'] : null, 'without script the source is post' );
$send( $post( 'x', array( 'opf_instance' => '"><s' ) ) );
opf_eq( "opf-$id", $asked ? end( $asked )[3]['instance'] : null, 'a junk instance counts as the first copy' );

// Field errors come first: other plugins are not asked.
$asked = array();
$send( $post( '' ) );
opf_eq( array(), $asked, 'not asked while the fields are wrong' );

// Stored with the entry, given to the hook, once per stored message.
$want  = array();
$meant = array(
	'opengdpr' => array(
		'text'   => $text,
		'ticked' => array( 'news' => true ),
	),
);
$give  = $meant + array( 'broken' => 'not an array' );
$asked = array();
$try   = $post( 'stored', array( 'opf_try' => bin2hex( random_bytes( 16 ) ) ) );
$r     = $send( $try );
$entry = Entries::get( $r['_entry'] );
opf_eq( $meant, isset( $entry['meta'] ) ? $entry['meta'] : null, 'stored under the key of the plugin' );
opf_eq( $meant, $created ? end( $created )['meta'] ?? null : null, 'and given to openforms_entry_created' );
opf_eq( array(), Entries::notes( $entry['id'] ), 'it is no note' );
$asked   = array();
$created = array();
$send( $try );
unset( $try['opf_token'] );
$send( $try );
opf_eq( array( array(), array(), 1 ), array( $asked, $created, $total() ), 'a repeated submission asks nothing again' );

// Quarantine keeps it; the release gives it, unchanged.
$give    = array( 'opengdpr' => array( 'text' => 'seen then' ) );
$created = array();
$r       = $send( $post( 'x http://a.com/1 http://b.com/2 http://c.com/3' ), false );
$give    = array( 'opengdpr' => array( 'text' => 'changed later' ) );
opf_eq( array( 'quarantine', array() ), array( Entries::get( $r['_entry'] )['status'], $created ), 'held, hook not yet' );
Entries::release( $r['_entry'] );
opf_eq( array( 'opengdpr' => array( 'text' => 'seen then' ) ), isset( $created[0]['meta'] ) ? $created[0]['meta'] : null, 'released with what was seen' );

// Trusted code (the public API) runs both, and says so.
$asked = array();
$want  = array();
$r     = Submission::process(
	$id,
	array( 'opf' => array( 'message' => 'from code' ) ),
	array(
		'trusted'   => true,
		'source'    => 'api',
		'skip_spam' => true,
	)
);
opf_eq( array( 'ok', array( 'errors', 'meta' ), 'api' ), array( $r['status'], array_column( $asked, 0 ), isset( $asked[0] ) ? $asked[0][3]['source'] : null ), 'api road' );

// A fault of another plugin never costs the message.
foreach ( array( 'errors', 'meta', 'junk' ) as $mode ) {
	$break = $mode;
	$r     = $send( $post( "broken $mode" ) );
	opf_eq( 'ok', $r['status'], "accepted with a broken plugin ($mode)" );
}
$break = '';

// Too large: refused with a note, never cut.
$give  = array( 'a' => array( 'text' => str_repeat( 'è', 8200 ) ) );
$r     = $send( $post( 'large' ) );
$entry = Entries::get( $r['_entry'] );
opf_eq( array( 'ok', array() ), array( $r['status'], isset( $entry['meta'] ) ? $entry['meta'] : null ), 'accepted without it' );
opf_ok( false !== strpos( implode( ' ', array_column( Entries::notes( $entry['id'] ), 'text' ) ), '16 KB' ), 'with a note' );
$give  = array( 'a' => array( 'text' => str_repeat( 'è', 8000 ) ) );
$entry = Entries::get( $send( $post( 'fits' ) )['_entry'] );
opf_eq( 16000, isset( $entry['meta']['a']['text'] ) ? strlen( $entry['meta']['a']['text'] ) : 0, 'counted as written, not as escaped' );

// Export, erasure and deletion.
$give = $meant;
$r    = $send( $post( 'private' ) );
$out  = wp_json_encode( Privacy::export( $mail )['data'], JSON_UNESCAPED_UNICODE );
opf_ok( false !== strpos( $out, 'Ho letto l’informativa' ) && false !== strpos( $out, 'opengdpr' ), 'in the export of the person' );
Privacy::erase( $mail );
opf_eq( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE entry_id = %d AND kind = 'meta'", $wpdb->prefix . 'opf_notes', $r['_entry'] ) ), 'gone with the entry' );

// Round trip of a box: the id of the error, built from the instance a plugin is given, is the id
// of its box, in the copy that was sent. Copies opf-N and opf-N-2 are not mixed up.
remove_all_filters( 'openforms_extra_errors' );
add_filter(
	'openforms_extra_html',
	static function ( $html, $form_id, $context ) {
		return $html . '<p><input type="checkbox" id="' . esc_attr( $context['instance'] ) . '-box" name="opfx" value="1"></p>';
	},
	10,
	3
);
add_filter(
	'openforms_extra_errors',
	static function ( $errors, $form_id, $request, $context ) {
		return array( $context['instance'] . '-box' => 'Tick it.' );
	},
	10,
	4
);
$shown = static function () use ( $id ) {
	OpenForms\Renderer::reset();
	$html = OpenForms\Renderer::form( $id ) . OpenForms\Renderer::form( $id );
	$page = new DOMDocument();
	@$page->loadHTML( '<?xml encoding="utf-8">' . $html ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	return new DOMXPath( $page );
};
foreach ( array( 0, 1 ) as $at ) {
	$doms   = array( "opf-$id", "opf-$id-2" );
	$before = array( $_SERVER['REQUEST_METHOD'] ?? null, $_POST );
	// Shown, then sent: one call for both, as one theme prints both responses of a page.
	foreach ( array( false, true ) as $back ) {
		if ( $back ) {
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST                     = wp_slash( array( 'opf_form' => (string) $id, 'opf_instance' => $sent, 'opf_code' => OpenForms\Renderer::code() ) + $post( "round $at" ) );
			Submission::handle_post();
		}
		$x    = $shown();
		$sent = $x->query( '//input[@name="opf_instance"]' )->item( $at )->getAttribute( 'value' );
	}
	list( $_SERVER['REQUEST_METHOD'], $_POST ) = $before;
	$box = $doms[ $at ] . '-box';
	opf_eq( 'true', $x->query( "//input[@id='$box']" )->item( 0 )->getAttribute( 'aria-invalid' ), "copy $at, no script: the box is marked" );
	opf_eq( "$box-error", $x->query( "//input[@id='$box']" )->item( 0 )->getAttribute( 'aria-describedby' ), "copy $at: tied to its message" );
	opf_eq( 1, $x->query( "//*[@id='$box-error']" )->length, "copy $at: the message is beside it" );
	opf_eq( 1, $x->query( "//a[@href='#$box']" )->length, "copy $at: the summary links to it" );
	opf_eq( 1, $x->query( '//*[@aria-invalid="true"][@name="opfx"]' )->length, "copy $at: the other copy is left alone" );
}
// A page made before an update names a copy that is no longer printed: the first one answers.
$before                    = array( $_SERVER['REQUEST_METHOD'] ?? null, $_POST );
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST                     = wp_slash( array( 'opf_form' => (string) $id, 'opf_instance' => "opf-$id-99" ) + $post( 'round old' ) );
Submission::handle_post();
$x                         = $shown();
list( $_SERVER['REQUEST_METHOD'], $_POST ) = $before;
opf_eq( 'true', $x->query( "//input[@id='opf-$id-box']" )->item( 0 )->getAttribute( 'aria-invalid' ), 'a page of older code gets its errors back' );
opf_eq( 1, $x->query( '//*[@aria-invalid="true"][@name="opfx"]' )->length, 'a page of older code: once' );
// The script posts the id of the form it sends.
foreach ( array( "opf-$id", "opf-$id-2" ) as $dom ) {
	$r = $send( $post( 'script', array( 'opf_instance' => $dom ) ) );
	opf_eq( array( "$dom-box" => 'Tick it.' ), $r['extra'] ?? null, "$dom with the script" );
}

// A listener that throws in any filter on the visitor's road: the form is drawn, the message is stored.
remove_all_filters( 'openforms_extra_html' );
remove_all_filters( 'openforms_extra_errors' );
$want  = array();
$give  = array();
$break = '';
$other = opf_form(
	array(
		'title'  => 'opfhooks Broken',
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
	add_filter( "openforms_$name", $throw );
}
$html = do_shortcode( '[openforms id="' . $other . '"]' );
opf_ok( false !== strpos( $html, 'Alpha' ) && false !== strpos( $html, 'opf-' . $other ), 'drawn although every listener throws' );
$ask = function ( $address ) use ( $other ) {
	return Submission::process(
		$other,
		array(
			'opf'         => array( 'email' => $address, 'pick' => 'a' ),
			'opf_token'   => Submission::token( $other ),
			'opf_signals' => '{"keys":9,"ms":9000}',
		),
		array( 'js' => true, 'ip' => '93.42.' . wp_rand( 1, 250 ) . '.1', 'user_agent' => 'h' )
	);
};
opf_eq( 'invalid', $ask( "h$run@gmail.com" )['status'], 'the own list of free addresses still counts' );
$ask( $mail );
$kept = Entries::query( array( 'form' => $other, 'status' => 'all' ) );
opf_eq( 1, $kept['total'], 'the message is stored' );
opf_eq( array( 30 * MB_IN_BYTES, true ), array( OpenForms\Uploads::largest( array( 'type' => 'file', 'max_size' => 30 ) ), OpenForms\Services\Phone::allowed( "+39000$run" ) ), 'the usual limits hold' );
$local = OpenForms\Submission::filtered( 'openforms_allow_private_hosts', false, 'localhost', 'http://localhost/' );
opf_eq( false, $local, 'private addresses stay closed' );
foreach ( $hooks as $name ) {
	remove_filter( "openforms_$name", $throw );
}
opf_eq( array(), array_diff( array( 'openforms_template', 'openforms_country', 'openforms_field_options', 'openforms_free_mail_domains', 'openforms_max_upload_bytes', 'openforms_texts_per_number' ), array_keys( $fired ) ), 'the listeners were really asked' );
opf_done();
