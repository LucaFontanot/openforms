<?php
/**
 * A file in exchange for a contact: links, limits, waits, ranges, the private folder.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\After\Approval;
use Liberonda\Forms\After\Downloads;
use Liberonda\Forms\After\File_Server;
use Liberonda\Forms\After\State;
use Liberonda\Forms\After\Vault;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Mail_Optin;
use Liberonda\Forms\Settings;
use Liberonda\Forms\Submission;

global $wpdb;
add_filter( 'liberonda_forms_send_after_response', '__return_false' );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%liberonda_forms\\_r\\_%'" ); // phpcs:ignore
wp_cache_flush();

$ref  = bin2hex( random_bytes( 16 ) ) . '.bin';
$path = Vault::write( $ref, 'the guide' );
liberonda_forms_ok( '' !== $path && is_file( $path ), 'the private folder takes a file' );

function dl_doc( $ref, array $more = array() ) {
	return array(
		'title'    => 'Downloads test',
		'fields'   => array(
			array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail' ),
			array( 'key' => 'lang', 'type' => 'text', 'label' => 'Language' ),
		),
		'settings' => array(
			'download' => $more + array(
				'enabled'     => true,
				'on_screen'   => true,
				'by_mail'     => false,
				'email_field' => 'email',
				'limit'       => 2,
				'days'        => 3,
				'files'       => array(
					array( 'id' => 'd0000f1', 'kind' => 'private', 'name' => 'Guide', 'file' => 'guide.pdf', 'size' => 9, 'ref' => $ref ),
					array( 'id' => 'd0000f2', 'kind' => 'link', 'name' => 'Italian', 'url' => 'https://example.test/it.pdf', 'when' => array( 'match' => 'all', 'rules' => array( array( 'field' => 'lang', 'op' => 'is', 'value' => 'it' ) ) ) ),
				),
			),
		),
	);
}

function dl_send( $id, array $values ) {
	$answer = Submission::process(
		$id,
		array(
			'liberonda_forms_form'    => (string) $id,
			'liberonda_forms'         => $values,
			'liberonda_forms_token'   => Submission::token( $id ),
			'liberonda_forms_signals' => wp_json_encode( array( 'webdriver' => false, 'keys' => 20, 'pointer' => 3, 'paste' => 0, 'ms' => 9000 ) ),
		),
		array( 'js' => true, 'ip' => wp_rand( 11, 99 ) . '.' . wp_rand( 1, 250 ) . '.' . wp_rand( 1, 250 ) . '.8', 'user_agent' => 'test', 'source_url' => home_url( '/' ), 'user_id' => 0 )
	);
	$list   = Entries::query( array( 'form' => $id, 'status' => 'all', 'per_page' => 1 ) );
	return array( $answer, Entries::get( $list['items'][0]['id'] ) );
}

function dl_token( $link ) {
	parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $query );
	return isset( $query[ Downloads::ARG ] ) ? $query[ Downloads::ARG ] : '';
}

/** Status of the answer to "publish", as the owner. */
function dl_publish( $id ) {
	$was = get_current_user_id();
	wp_set_current_user( 1 );
	$code = liberonda_forms_rest( 'POST', "/admin/forms/$id/publish" )[0];
	wp_set_current_user( $was );
	return $code;
}

// Names of files: nothing outside the folder is ever reached.
foreach ( array( '../wp-config.php', '/etc/passwd', $ref . "\n", 'a.bin', "..\\x.bin", '', array() ) as $name ) {
	liberonda_forms_ok( ! Vault::is_name( $name ), 'not a name: ' . wp_json_encode( $name ) );
}
liberonda_forms_ok( is_file( Vault::dir() . '/.htaccess' ), 'the folder is closed on Apache' );
liberonda_forms_ok( false === strpos( $path, home_url() ), 'the path is no address' );

$id   = liberonda_forms_make( dl_doc( $ref ), true );
$sent = dl_send( $id, array( 'email' => 'ada@example.test', 'lang' => 'en' ) );
$doc  = Forms::published( $id );
liberonda_forms_ok( false !== strpos( $sent[0]['confirmation']['html'], Downloads::ARG . '=' ), 'the thank-you screen has the link' );
$links = Downloads::links( $doc, $sent[1] );
liberonda_forms_eq( array( 'd0000f1' ), array_column( $links, 'id' ), 'a file is given only when its condition is met' );
liberonda_forms_eq( array( 'd0000f1', 'd0000f2' ), array_column( Downloads::links( $doc, dl_send( $id, array( 'email' => 'bo@example.test', 'lang' => 'it' ) )[1] ), 'id' ), 'by the answers' );

// Links already sent live as long as the ids of the files: they never change once saved.
$own = liberonda_forms_make( dl_doc( $ref, array( 'files' => array( array( 'id' => 'mine', 'kind' => 'link', 'name' => 'A', 'url' => 'https://example.test/a.pdf' ), array( 'kind' => 'link', 'name' => 'B', 'url' => 'https://example.test/b.pdf' ) ) ) ), true );
$ids = static function ( $doc ) {
	return array_column( $doc['settings']['download']['files'], 'id' );
};
$was = $ids( Forms::published( $own ) );
liberonda_forms_eq( 2, count( array_unique( $was ) ), 'a file without a good id gets one' );
liberonda_forms_ok( Forms::save( $own, array( 'title' => 'Another title' ) + Forms::get( $own )['doc'] ), 'saved again' );
Forms::publish( $own );
wp_cache_flush();
liberonda_forms_eq( $was, $ids( Forms::published( $own ) ), 'and keeps it, saved and published again' );
liberonda_forms_eq( $was, $ids( Liberonda\Forms\Schema::sanitize( Forms::published( $own ) ) ), 'and cleaned again' );

// The limit counts people's downloads, not the pieces of one.
$token = dl_token( $links[0]['link'] );
$found = Downloads::open( $token, 'one' );
liberonda_forms_eq( $path, isset( $found['path'] ) ? $found['path'] : null, 'the link opens the file' );
liberonda_forms_eq( 'guide.pdf', $found['name'], 'under its name' );
Downloads::open( $token, 'one' );
Downloads::open( $token, null );
liberonda_forms_eq( 1, (int) State::read( $sent[1]['id'], 'download' )['total'], 'going on with a download counts once' );
liberonda_forms_ok( isset( Downloads::open( $token, 'two' )['path'] ), 'a second one is allowed' );
liberonda_forms_eq( 410, Downloads::open( $token, 'three' )['status'], 'a third is not' );
Downloads::renew( $sent[1] );
liberonda_forms_ok( isset( Downloads::open( $token, 'three' )['path'] ), 'the owner can allow more' );

// Tokens.
liberonda_forms_eq( 404, Downloads::open( $token . 'x', 'z' )['status'], 'a changed token opens nothing' );
liberonda_forms_eq( 404, Downloads::open( '', 'z' )['status'], 'nor does an empty one' );
liberonda_forms_eq( 404, Downloads::open( Settings::sign( 'pdf', array( 'e' => (int) $sent[1]['id'], 'f' => 'd0000f1' ), 60 ), 'z' )['status'], 'nor one made for something else' );
liberonda_forms_eq( 404, Downloads::open( Settings::sign( 'download', array( 'e' => (int) $sent[1]['id'], 'f' => 'd0000f2' ), 60 ), 'z' )['status'], 'nor a file this entry did not earn' );
State::set( $sent[1]['id'], 'download', array( 'from' => time() - 4 * DAY_IN_SECONDS ) );
liberonda_forms_eq( 410, Downloads::open( $token, 'z' )['status'], 'the days end' );
State::set( $sent[1]['id'], 'download', array( 'from' => time() ) );
Entries::set_status( $sent[1]['id'], 'trash' );
liberonda_forms_eq( 404, Downloads::open( $token, 'z' )['status'], 'an entry in the trash gives nothing' );

// Waiting for a yes.
$id   = liberonda_forms_make( dl_doc( $ref, array( 'wait' => 'approved' ) ), true );
$sent = dl_send( $id, array( 'email' => 'ada@example.test' ) );
liberonda_forms_ok( false === strpos( $sent[0]['confirmation']['html'], Downloads::ARG . '=' ), 'no link while it waits' );
$token = Settings::sign( 'download', array( 'e' => (int) $sent[1]['id'], 'f' => 'd0000f1' ), 600 );
liberonda_forms_eq( 403, Downloads::open( $token, 'z' )['status'], 'even with a good token' );
Approval::decide( $sent[1]['id'], 'approved' );
liberonda_forms_ok( isset( Downloads::open( $token, 'z' )['path'] ), 'after the yes it opens' );

$id   = liberonda_forms_make( dl_doc( $ref, array( 'wait' => 'confirmed' ) ), true );
$sent = dl_send( $id, array( 'email' => 'ada@example.test' ) );
liberonda_forms_eq( 'confirmed', Downloads::waiting( Forms::published( $id ), $sent[1] ), 'an unconfirmed address waits' );
liberonda_forms_ok( false === strpos( Downloads::screen( Forms::published( $id ), $sent[1] ), Downloads::ARG . '=' ), 'its screen has no link' );

// The page that confirms the address gives the files at once.
$doc                      = dl_doc( $ref, array( 'wait' => 'confirmed' ) );
$doc['settings']['optin'] = array( 'enabled' => true, 'field' => 'email' );
$sent                     = dl_send( liberonda_forms_make( $doc, true ), array( 'email' => 'ada@example.test' ) );
$asked                    = $wpdb->get_var( $wpdb->prepare( 'SELECT body_html FROM %i WHERE entry_id = %d AND kind = %s', $wpdb->prefix . 'liberonda_forms_mail', $sent[1]['id'], 'confirm' ) );
preg_match( '/liberonda_forms_confirm=([^"&\s]+)/', (string) $asked, $m );
$token = rawurldecode( isset( $m[1] ) ? $m[1] : '' );
liberonda_forms_ok( false === strpos( Mail_Optin::page( $token, false )['html'], Downloads::ARG . '=' ), 'not before the button is used' );
liberonda_forms_ok( false !== strpos( Mail_Optin::page( $token, true )['html'], Downloads::ARG . '=' ), 'the confirmed page has the link' );

// By e-mail, once.
$id   = liberonda_forms_make( dl_doc( $ref, array( 'by_mail' => true, 'on_screen' => false ) ), true );
$sent = dl_send( $id, array( 'email' => 'ada@example.test' ) );
$mail = static function () use ( $wpdb, $sent ) {
	return $wpdb->get_col( $wpdb->prepare( 'SELECT body_html FROM %i WHERE entry_id = %d', $wpdb->prefix . 'liberonda_forms_mail', $sent[1]['id'] ) );
};
$n    = count( $mail() );
liberonda_forms_ok( $n > 0, 'the links go by e-mail' );
Downloads::released( $sent[1], Forms::published( $id ) );
liberonda_forms_eq( $n, count( $mail() ), 'once' );

// How the files look: name, kind, size, button, last day; in plain text the address on its own line.
$id   = liberonda_forms_make( dl_doc( $ref, array( 'by_mail' => true, 'button' => 'Get it', 'mail_message' => "Here you are: {download}\n\nBye" ) ), true );
$sent = dl_send( $id, array( 'email' => 'cy@example.test', 'lang' => 'it' ) );
$made = $wpdb->get_row( $wpdb->prepare( "SELECT body_html, body_text FROM %i WHERE entry_id = %d AND kind = 'download'", $wpdb->prefix . 'liberonda_forms_mail', $sent[1]['id'] ), ARRAY_A );
$last = wp_date( get_option( 'date_format' ), (int) State::read( $sent[1]['id'], 'download' )['from'] + 3 * DAY_IN_SECONDS );
$look = Liberonda\Forms\Mail_Themes::resolve( Forms::published( $id ) );
liberonda_forms_eq( 2, substr_count( $made['body_html'], '>Get it</a>' ), 'the e-mail has a button for each file' );
liberonda_forms_eq( 2, preg_match_all( '/bgcolor="' . $look['accent'] . '"[^>]*><a aria-label="Get it: (?:Guide|Italian)" href="[^"]+' . Downloads::ARG . '=/', $made['body_html'] ), 'in the colour of the e-mail, each with a name of its own' );
liberonda_forms_ok( false !== strpos( $made['body_html'], 'PDF, 9 B' ), 'with kind and size' );
liberonda_forms_ok( false !== strpos( $made['body_html'], "The links work until $last." ), 'and the last day' );
liberonda_forms_ok( ! preg_match( '~<p[^>]*>(?:(?!</p>).)*<table~s', $made['body_html'] ), 'no card inside a paragraph' );
liberonda_forms_ok( false !== strpos( $made['body_html'], '<p>Here you are:</p>' ), 'the words around it stay' );
liberonda_forms_eq( 1, preg_match( '~Guide \(PDF, 9 B\):\nhttp\S+\n\nItalian \(PDF\):\nhttp\S+\n\nThe links work until ' . preg_quote( $last, '~' ) . '\.~', $made['body_text'] ), 'plain text says the same' );
$seen = $sent[0]['confirmation']['html'];
liberonda_forms_eq( array( 2, 2, 1 ), array( substr_count( $seen, 'lbf-after-button' ), substr_count( $seen, '<span class="lbf-after-kind">PDF</span>' ), substr_count( $seen, "The links work until $last." ) ), 'so does the thank-you screen' );
$said = dl_doc( $ref );
$said['confirmations'] = array( array( 'message' => '<p>Yours: {download}</p>' ) );
$seen = dl_send( liberonda_forms_make( $said, true ), array( 'email' => 'dee@example.test' ) )[0]['confirmation']['html'];
liberonda_forms_eq( array( 1, 0 ), array( substr_count( $seen, 'lbf-after-button' ), substr_count( $seen, 'lbf-after-title' ) ), 'in a message of the owner it is drawn where it was put, once' );
$open = dl_doc( $ref, array( 'days' => 0 ) );
liberonda_forms_ok( false === strpos( dl_send( liberonda_forms_make( $open, true ), array( 'email' => 'eve@example.test' ) )[0]['confirmation']['html'], 'lbf-after-until' ), 'no last day when there is none' );
$odd = dl_doc( $ref, array( 'by_mail' => true ) );
$odd['settings']['download']['files'][0]['name'] = '[gallery] <b>"x"';
$odd = dl_send( liberonda_forms_make( $odd, true ), array( 'email' => 'fay@example.test' ) );
liberonda_forms_ok( false === strpos( $odd[0]['confirmation']['html'], '[gallery]' ) && false === strpos( $odd[0]['confirmation']['html'], '<b>' ), 'a name is only a name' );
liberonda_forms_eq( array( 'PDF', 'ZIP', '', '' ), array_map( array( Liberonda\Forms\After\File_Card::class, 'kind' ), array( array( 'file' => 'a.pdf' ), array( 'url' => 'https://example.test/x/b.zip?v=2' ), array( 'url' => 'https://example.test/get.php' ), array( 'url' => 'https://example.test/' ) ) ), 'the kind, where it can be told' );

// Nobody gets a promise without a file: such a form is saved, never published.
$wrong = static function ( array $files ) use ( $ref ) {
	$out = array();
	foreach ( Forms::check( Liberonda\Forms\Schema::sanitize( dl_doc( $ref, array( 'files' => $files ) ) ) ) as $issue ) {
		if ( 'after_download' === $issue['code'] ) {
			$out[] = $issue['level'];
		}
	}
	return $out;
};
$media = wp_insert_attachment( array( 'post_title' => 'dl', 'post_mime_type' => 'application/pdf' ), wp_upload_dir()['basedir'] . '/lbf-no-such-file.pdf' );
liberonda_forms_eq( array( 'error' ), $wrong( array() ), 'no file' );
liberonda_forms_eq( array( 'error' ), $wrong( array( array( 'kind' => 'private', 'name' => 'A', 'ref' => bin2hex( random_bytes( 16 ) ) . '.bin' ) ) ), 'a private file that was deleted' );
liberonda_forms_eq( array( 'error' ), $wrong( array( array( 'kind' => 'media', 'name' => 'A', 'ref' => (string) $media ) ) ), 'a file of the library that is not on the disk' );
liberonda_forms_eq( array( 'error' ), $wrong( array( array( 'kind' => 'link', 'name' => 'A', 'url' => '' ), array( 'kind' => 'private', 'name' => 'B', 'ref' => $ref ) ) ), 'a link without address, also beside a good file' );
liberonda_forms_eq( array(), $wrong( array( array( 'kind' => 'private', 'name' => 'B', 'ref' => $ref ) ) ), 'a file that is there' );
wp_delete_attachment( $media, true );
$guide = liberonda_forms_make( Liberonda\Forms\Ready_Forms::doc( 'guide' ) );
liberonda_forms_eq( 422, dl_publish( $guide ), 'the ready form with a guide is made, not published' );
$doc                                  = Forms::get( $guide )['doc'];
$doc['settings']['download']['files'] = array( array( 'kind' => 'private', 'name' => 'Guide', 'file' => 'guide.pdf', 'size' => 9, 'ref' => $ref ) );
Forms::save( $guide, $doc );
liberonda_forms_eq( 200, dl_publish( $guide ), 'until it has the guide' );
$sent = dl_send( $guide, array( 'first_name' => 'Ada', 'email' => 'gil@example.test', 'privacy' => '1' ) );
liberonda_forms_eq( array( 'download' ), $wpdb->get_col( $wpdb->prepare( "SELECT kind FROM %i WHERE entry_id = %d AND recipient = 'gil@example.test'", $wpdb->prefix . 'liberonda_forms_mail', $sent[1]['id'] ) ), 'and the person gets one e-mail' );

// Pieces of a file.
liberonda_forms_eq( array( 0, 4 ), File_Server::range( 'bytes=0-4', 10 ), 'first bytes' );
liberonda_forms_eq( array( 5, 9 ), File_Server::range( 'bytes=5-', 10 ), 'from one on' );
liberonda_forms_eq( array( 7, 9 ), File_Server::range( 'bytes=-3', 10 ), 'last bytes' );
liberonda_forms_eq( array( 5, 9 ), File_Server::range( 'bytes=5-999', 10 ), 'past the end' );
liberonda_forms_eq( false, File_Server::range( 'bytes=10-', 10 ), 'outside' );
liberonda_forms_eq( false, File_Server::range( 'bytes=5-2', 10 ), 'backwards' );
liberonda_forms_eq( null, File_Server::range( 'bytes=0-1,3-4', 10 ), 'several: the whole file' );
liberonda_forms_eq( null, File_Server::range( '', 10 ), 'none' );
$name = File_Server::disposition( "a\"\r\nX: y/../è.pdf", false );
liberonda_forms_ok( ! preg_match( '/[\r\n]/', $name ) && 0 === strpos( $name, 'attachment; filename="' ), 'a name cannot add a header' );

// The daily run, on every system: what no form names goes once it is old.
$lost = Vault::write( bin2hex( random_bytes( 16 ) ) . '.bin', 'nobody asks for it' );
$half = Vault::dir() . '/' . bin2hex( random_bytes( 8 ) ) . '.tmp';
$new  = Vault::write( bin2hex( random_bytes( 16 ) ) . '.bin', 'just made' );
file_put_contents( $half, 'half' );
foreach ( array( $path, $lost, $half ) as $file ) {
	touch( $file, time() - ( Vault::KEEP + 1 ) * DAY_IN_SECONDS );
}
$fail = static function ( $query ) {
	return false !== strpos( $query, 'doc LIKE' ) ? 'BROKEN' : $query;
};
$quiet = $wpdb->suppress_errors( true );
add_filter( 'query', $fail );
Vault::sweep();
remove_filter( 'query', $fail );
$wpdb->suppress_errors( $quiet );
clearstatcache();
liberonda_forms_ok( is_file( $path ) && is_file( $lost ), 'a database that does not answer costs no file' );
Vault::sweep();
clearstatcache();
liberonda_forms_eq( array( true, false, false, true ), array_map( 'is_file', array( $path, $lost, $half, $new ) ), 'the file of a form and a new one stay' );
wp_delete_file( $new );
$after = Liberonda\Forms\Hooks::safe(
	static function () {
		throw new Error( 'Undefined constant' );
	}
);
$after();
liberonda_forms_ok( true, 'a failure does not stop the events that follow' );

Vault::delete( $ref );
liberonda_forms_ok( ! is_file( $path ), 'the file is gone' );
liberonda_forms_done();
