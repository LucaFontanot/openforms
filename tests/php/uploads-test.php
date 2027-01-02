<?php
/**
 * Files: what is refused, where they are kept, pieces, links, and when they are deleted.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Entries;
use Liberonda\Forms\Fields;
use Liberonda\Forms\Merge_Tags;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Settings;
use Liberonda\Forms\Submission;
use Liberonda\Forms\Upload_Rules;
use Liberonda\Forms\Upload_Store;
use Liberonda\Forms\Uploads;

global $wpdb;
add_filter( 'liberonda_forms_send_after_response', '__return_false' );

$png   = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ); // phpcs:ignore
$field = array( 'key' => 'cv', 'type' => 'file', 'label' => 'Curriculum', 'kinds' => array( 'image', 'document' ), 'extensions' => 'dwg, php, svg, html, .htaccess, phar', 'max_files' => 2, 'max_size' => '1', 'attach' => true );
$doc   = Schema::sanitize( array( 'title' => 'Upload test', 'fields' => array( $field, array( 'key' => 'sign', 'type' => 'signature', 'label' => 'Signature' ) ) ) );
$own   = $doc['fields'][0];

// Kinds: whatever the owner writes, nothing that runs.
$ends = Upload_Rules::extensions( $own );
liberonda_forms_ok( in_array( 'pdf', $ends, true ) && in_array( 'dwg', $ends, true ), 'accepted extensions' );
foreach ( array( 'php', 'svg', 'html', 'htaccess', 'phar', 'js', 'exe' ) as $never ) {
	liberonda_forms_ok( ! in_array( $never, $ends, true ), "$never is never accepted" );
}
liberonda_forms_ok( isset( Fields::get( 'file' )->problems( $own )['extensions'] ), 'and the owner is told' );
foreach ( array( 'cv.pdf', 'Foto di casa.JPG' ) as $name ) {
	liberonda_forms_ok( Upload_Rules::named( $name, $ends ), "$name is accepted" );
}
foreach ( array( 'cv.php', 'cv.php.pdf', 'cv.pdf.php', 'cv.phtml.jpg', '.htaccess', 'cv', 'cv.exe', 'cv.pdf.' . "\0" . 'php' ) as $name ) {
	liberonda_forms_ok( ! Upload_Rules::named( $name, $ends ), 'refused: ' . addcslashes( $name, "\0" ) );
}
liberonda_forms_ok( false === strpos( Upload_Rules::name( '../../wp-config.pdf' ), '/' ) && false === strpos( Upload_Rules::name( '..\\..\\x.pdf' ), '\\' ), 'no path in a name' );

liberonda_forms_eq( 0, Liberonda\Forms\Forms::publish( liberonda_forms_make( $doc ) ), 'such a form is not published' );
$doc['fields'][0]['extensions'] = 'dwg';
$own    = $doc['fields'][0];
$id     = liberonda_forms_make( $doc, true );
$token  = Submission::token( $id );
$calm   = static function () use ( $wpdb ) {
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%liberonda_forms\\_%'" ); // phpcs:ignore
	wp_cache_flush();
};
$start  = static function ( $name, $size, array $more = array() ) use ( $id, $token ) {
	return liberonda_forms_rest( 'POST', "/upload/$id", $more + array( 'field' => 'cv', 'name' => $name, 'size' => $size, 'token' => $token ) );
};
$piece  = static function ( $upload, $offset, $bytes ) {
	$file = wp_tempnam( 'lbf' );
	file_put_contents( $file, $bytes ); // phpcs:ignore
	$request = new WP_REST_Request( 'POST', '/liberonda-forms/v1/upload/piece' );
	$request->set_body_params( array( 'upload' => $upload, 'offset' => (string) $offset ) );
	$request->set_file_params( array( 'piece' => array( 'name' => 'blob', 'type' => '', 'tmp_name' => $file, 'error' => 0, 'size' => strlen( $bytes ) ) ) );
	$response = rest_do_request( $request );
	wp_delete_file( $file );
	return array( $response->get_status(), json_decode( wp_json_encode( $response->get_data() ), true ) );
};
$rows   = static function () use ( $wpdb, $id ) {
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id = %d ORDER BY created_at, uid', $wpdb->prefix . 'liberonda_forms_files', $id ), ARRAY_A ); // phpcs:ignore
};

// Who may begin.
$calm();
liberonda_forms_eq( 403, $start( 'a.png', 10, array( 'token' => 'x' ) )[0], 'no upload without the token of a page' );
liberonda_forms_eq( 404, $start( 'a.png', 10, array( 'field' => 'sign' ) )[0], 'only fields for files' );
liberonda_forms_eq( 415, $start( 'a.php', 10 )[0], 'refused by its name' );
liberonda_forms_eq( 413, $start( 'a.png', 2 * MB_IN_BYTES )[0], 'refused by its size' );
liberonda_forms_eq( 422, $start( 'a.png', 0 )[0], 'an empty file' );
liberonda_forms_eq( array(), $rows(), 'nothing is kept of those' );
liberonda_forms_eq( '', $wpdb->last_error, 'the table was asked' );

// A picture in one piece. The pieces of a REST call made inside PHP are not uploads of a browser:
// the route must refuse them, so the way of the browser is tested in new-fields.spec.js.
list( $status, $begun ) = $start( '../My photo.png', strlen( $png ) );
liberonda_forms_eq( 200, $status, 'begun' );
liberonda_forms_ok( ! empty( $begun['upload'] ) && $begun['piece'] >= 16384, 'with a signed name and the size of a piece' );
$row = $rows()[0];
liberonda_forms_eq( 'part', $row['status'], 'not whole yet' );
liberonda_forms_ok( 1 === preg_match( '~^[0-9a-f]{32}/[0-9a-f]{32}\.dat$~', $row['path'] ), 'a name nobody can guess, without its kind' );
liberonda_forms_ok( $piece( $begun['upload'], 0, $png )[0] >= 400, 'a file that no browser uploaded is refused' );
liberonda_forms_ok( $piece( 'forged', 0, $png )[0] >= 400, 'a forged name is refused' );

// The folder is closed.
$folder = Upload_Store::folder();
foreach ( array( '.htaccess', 'index.php', 'web.config' ) as $guard ) {
	liberonda_forms_ok( is_file( "$folder/$guard" ), "$guard is there" );
}

/** Puts a whole file in place, as the last piece does. */
$whole = static function ( $name, $bytes ) use ( $id, $own ) {
	$row = Upload_Store::create( $id, 'cv', $name, strlen( $bytes ) );
	file_put_contents( Upload_Store::path( $row ), $bytes ); // phpcs:ignore
	return Uploads::finish( $row, $own );
};
liberonda_forms_eq( '', $whole( 'photo.png', '<?php echo 1;' ), 'code under the name of a picture' );
liberonda_forms_eq( '', $whole( 'photo.jpg', '<html><script>alert(1)</script></html>' ), 'a page under the name of a picture' );
liberonda_forms_eq( '', $whole( 'photo.png', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>' ), 'a drawing that can run' );
$photo = $whole( 'Photo.png', $png );
liberonda_forms_ok( 1 === preg_match( '~^[0-9a-f]{32}/Photo\.png$~', $photo ), 'a real picture' );
$uid  = substr( $photo, 0, 32 );
$path = Upload_Store::path( Upload_Store::get( $uid ) );
liberonda_forms_ok( is_file( $path ), 'is on the disk' );

// Sent with a message.
$send = static function ( array $values ) use ( $id, $calm ) {
	$calm();
	return Submission::process(
		$id,
		array(
			'liberonda_forms_form'    => (string) $id,
			'liberonda_forms_token'   => Submission::token( $id ),
			'liberonda_forms_signals' => wp_json_encode( array( 'webdriver' => false, 'keys' => 20, 'pointer' => 3, 'paste' => 0, 'ms' => 9000 ) ),
			'liberonda_forms'         => $values,
		),
		array( 'js' => true, 'ip' => wp_rand( 11, 99 ) . '.6.7.' . wp_rand( 1, 250 ), 'user_agent' => 'test', 'source_url' => home_url( '/' ), 'user_id' => 0 )
	);
};
liberonda_forms_eq( 'invalid', $send( array( 'cv' => array( str_repeat( 'a', 32 ) . '/other.png' ) ) )['status'], 'a file that is not there' );
liberonda_forms_eq( 'invalid', $send( array( 'cv' => array( $photo, $whole( 'b.png', $png ), $whole( 'c.png', $png ) ) ) )['status'], 'too many' );
$ink = 'data:image/png;base64,' . base64_encode( $png ); // phpcs:ignore
liberonda_forms_eq( 'ok', $send( array( 'cv' => array( $photo ), 'sign' => array( 'image' => $ink, 'mark' => 'm1' ) ) )['status'], 'sent' );
$entry = Entries::query( array( 'form' => $id, 'status' => 'all', 'per_page' => 1 ) )['items'][0];
liberonda_forms_eq( array( $photo ), $entry['data']['cv'], 'kept in the message' );
liberonda_forms_eq( 'kept', Upload_Store::many( array( $uid ), true )[ $uid ]['status'], 'and claimed by it' );
liberonda_forms_eq( 'invalid', $send( array( 'cv' => array( $photo ) ) )['status'], 'the file of a message cannot be sent again by another' );

// The signature is drawn anew: nothing hidden in it stays.
$sign = Uploads::read( $entry['data']['sign'] );
liberonda_forms_eq( array( 'signature.png' ), array_values( $sign ), 'a signature is a file' );
$drawn = Upload_Store::path( Upload_Store::get( (string) key( $sign ) ) );
liberonda_forms_eq( "\x89PNG", substr( (string) file_get_contents( $drawn ), 0, 4 ), 'a picture' ); // phpcs:ignore
liberonda_forms_eq( '', Liberonda\Forms\Signature_Image::clean( 'data:image/png;base64,' . base64_encode( '<?php echo 1;' ) ), 'anything else is refused' ); // phpcs:ignore

// Links, attachments, tags.
$shape = Entries::doc( $entry );
$links = Uploads::links( $entry['data']['cv'] );
liberonda_forms_eq( 'Photo.png', $links[0]['name'], 'name in a link' );
liberonda_forms_ok( false !== strpos( $links[0]['url'], 'liberonda_forms_file=' ) && false === strpos( $links[0]['url'], basename( $path ) ), 'the address does not tell the place' );
liberonda_forms_eq( array( 'Photo.png' => $path ), Uploads::attachments( $entry, $shape ), 'attached when the field says so' );
$rows_of = Merge_Tags::rows( $shape, $entry );
liberonda_forms_ok( ! empty( $rows_of[0]['files'][0]['url'] ), 'the rows have links' );
liberonda_forms_eq( array( array( 'path' => $path, 'name' => 'Photo.png' ) ), apply_filters( 'liberonda_forms_field_files', array(), $entry, 'cv' ), 'for documents and posts' );
parse_str( (string) wp_parse_url( $links[0]['url'], PHP_URL_QUERY ), $query );
liberonda_forms_eq( $uid, Settings::unsign( 'file', $query['liberonda_forms_file'] )['u'], 'signed' );
liberonda_forms_eq( null, Settings::unsign( 'file', $query['liberonda_forms_file'] . 'x' ), 'a changed address is not' );
$answer = wp_remote_get( str_replace( home_url(), 'http://wordpress', $links[0]['url'] ), array( 'headers' => array( 'Host' => (string) wp_parse_url( home_url(), PHP_URL_HOST ) . ':' . (string) wp_parse_url( home_url(), PHP_URL_PORT ) ), 'redirection' => 0 ) );
if ( ! is_wp_error( $answer ) ) {
	liberonda_forms_eq( 'nosniff', wp_remote_retrieve_header( $answer, 'x-content-type-options' ), 'no guessing of the kind' );
	liberonda_forms_ok( 0 === strpos( (string) wp_remote_retrieve_header( $answer, 'content-disposition' ), 'attachment' ), 'a download, not a page' );
	liberonda_forms_eq( $png, wp_remote_retrieve_body( $answer ), 'the same bytes' );
}

// A signature is opened only for a message that is kept, within limits.
$sign_id = liberonda_forms_make( array( 'title' => 'Signed', 'fields' => array( array( 'key' => 'who', 'type' => 'text', 'label' => 'Who', 'required' => true ), array( 'key' => 'sign', 'type' => 'signature', 'label' => 'Signature' ) ) ), true );
$inks    = static function () use ( $wpdb ) {
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE field_key = 'sign'", $wpdb->prefix . 'liberonda_forms_files' ) ); // phpcs:ignore
};
$paper   = static function ( $wide, $high ) {
	$sheet = imagecreatetruecolor( $wide, $high );
	ob_start();
	imagepng( $sheet );
	return 'data:image/png;base64,' . base64_encode( ob_get_clean() ); // phpcs:ignore
};
$signed  = static function ( array $values, array $more = array() ) use ( $sign_id ) {
	return Submission::process(
		$sign_id,
		$more + array( 'liberonda_forms_token' => Submission::token( $sign_id ), 'liberonda_forms_signals' => '{"webdriver":false,"keys":20,"pointer":3,"paste":0,"ms":9000}', 'liberonda_forms' => $values ),
		array( 'js' => true, 'ip' => wp_rand( 11, 99 ) . '.6.8.' . wp_rand( 1, 250 ), 'user_agent' => 'test', 'source_url' => home_url( '/' ) )
	);
};
$calm();
$was = $inks();
$one = array( 'image' => $paper( 600, 200 ), 'mark' => 'one' );
liberonda_forms_eq( 'invalid', $signed( array( 'who' => '', 'sign' => $one ) )['status'], 'another answer is wrong' );
liberonda_forms_eq( $was, $inks(), 'the drawing was not even opened' );
liberonda_forms_eq( 'ok', $signed( array( 'who' => 'Ada', 'sign' => $one ) )['status'], 'all is right' );
liberonda_forms_eq( $was + 1, $inks(), 'and now it is kept' );
liberonda_forms_eq( '', Liberonda\Forms\Signature_Image::clean( $paper( 601, 200 ) ), 'wider than the script draws' );
liberonda_forms_eq( '', Liberonda\Forms\Signature_Image::clean( $paper( 600, 1501 ) ), 'higher than the script draws' );
$calm();
$tries = array();
for ( $i = 0; $i < Liberonda\Forms\Signature_Image::UNKNOWN * 10 + 1; $i++ ) {
	$tries = Liberonda\Forms\Signature_Image::keep( $paper( 20, 20 ), "try $i", array( 'id' => 'f1', 'key' => 'sign' ) );
	$tries = Liberonda\Forms\Signature_Image::store( $sign_id, array( 'fields' => array( array( 'key' => 'sign', 'type' => 'signature' ) ) ), array( 'sign' => $tries ), false );
	if ( $tries ) {
		break;
	}
}
liberonda_forms_ok( isset( $tries['sign'] ), 'without the token of a page only a few drawings are opened' );
$calm();

// Room: only bytes that arrived count, for the site, one form and one network.
$tight = static function () {
	return array( 'hour' => 1000, 'waiting' => 1000 + $GLOBALS['liberonda_forms_was'], 'form' => 1, 'network' => 1 );
};
$wpdb->query( $wpdb->prepare( "UPDATE %i SET network = '' WHERE status IN ('part','temp')", $wpdb->prefix . 'liberonda_forms_files' ) ); // phpcs:ignore -- what others left is of no network of this test.
$GLOBALS['liberonda_forms_was'] = Upload_Store::waiting()['site'];
for ( $i = 0; $i < 5; $i++ ) {
	liberonda_forms_eq( 200, $start( "announced$i.png", 900000 )[0], 'announced' );
}
liberonda_forms_eq( $GLOBALS['liberonda_forms_was'], Upload_Store::waiting()['site'], 'what is only announced takes no room' );
$grow = Upload_Store::create( $id, 'cv', 'grow.png', 0 );
Upload_Store::grown( $grow['uid'], 700 );
$now  = Upload_Store::waiting( $id );
liberonda_forms_eq( array( $GLOBALS['liberonda_forms_was'] + 700, 700 ), array( $now['site'], $now['network'] ), 'what arrived does' );
add_filter( 'liberonda_forms_upload_limits', $tight );
liberonda_forms_ok( ! Liberonda\Forms\Upload_Limits::room( 301, $id, 5000 ), 'the site is full' );
liberonda_forms_ok( Liberonda\Forms\Upload_Limits::room( 300, $id, 5000 ), 'one person can always send what the field takes' );
liberonda_forms_ok( ! Liberonda\Forms\Upload_Limits::room( 300, $id, 900 ), 'one form or one network cannot take the rest' );
remove_filter( 'liberonda_forms_upload_limits', $tight );

// A file that stopped on its way goes after an hour, one that is still coming stays.
$idle = Upload_Store::create( $id, 'cv', 'idle.png', 0 );
$ago  = static function ( $uid, $hours ) {
	Upload_Store::change( $uid, array( 'created_at' => gmdate( 'Y-m-d H:i:s', time() - $hours * HOUR_IN_SECONDS ) ) );
};
$ago( $idle['uid'], 2 );
$ago( $grow['uid'], 2 );
Upload_Store::grown( $grow['uid'], 800 );
Uploads::sweep();
liberonda_forms_eq( null, Upload_Store::get( $idle['uid'] ), 'given up' );
liberonda_forms_eq( 800, Upload_Store::get( $grow['uid'] )['size'], 'still on its way' );

// Two last pieces at the same time: the second never takes the file back from its entry.
$twin = Upload_Store::create( $id, 'cv', 'twin.png', 0 );
file_put_contents( Upload_Store::path( $twin ), $png ); // phpcs:ignore
$said_first = Uploads::finish( $twin, $own );
liberonda_forms_ok( Upload_Store::claim( $twin['uid'], $id, 987654321 ), 'an entry takes it' );
liberonda_forms_eq( $said_first, Uploads::finish( $twin, $own ), 'the late one gets the same answer' );
$kept = Upload_Store::many( array( $twin['uid'] ), true )[ $twin['uid'] ];
liberonda_forms_eq( array( 'kept', 987654321 ), array( $kept['status'], $kept['entry_id'] ), 'and changes nothing' );
liberonda_forms_ok( ! Upload_Store::discard( $twin ), 'nor can it be thrown away by who read it earlier' );
Upload_Store::change( $twin['uid'], array( 'status' => 'temp' ) );
$ago( $twin['uid'], 48 );
Uploads::sweep();
liberonda_forms_ok( is_file( Upload_Store::path( $twin ) ), 'what has an entry is never swept' );

// Without script a double click brings the same file under two names: one entry, one file.
$click = static function ( $bytes ) use ( $id, $calm, $whole ) {
	$calm();
	return array( $place = $whole( 'Same.png', $bytes ), Submission::process( $id, array( 'liberonda_forms' => array( 'cv' => array( $place ) ) ), array( 'js' => false, 'ip' => '93.4.4.4', 'user_agent' => 'click', 'source_url' => home_url( '/' ) ) ) );
};
list( $first, $a ) = $click( $png );
list( $again, $b ) = $click( $png );
liberonda_forms_ok( 'ok' === $a['status'] && $first !== $again, 'sent twice' );
liberonda_forms_eq( $a['_entry'], $b['_entry'], 'the same message' );
liberonda_forms_eq( null, Upload_Store::get( substr( $again, 0, 32 ) ), 'the second file is gone' );
liberonda_forms_eq( 'kept', Upload_Store::get( substr( $first, 0, 32 ) )['status'], 'the first is not' );
ob_start();
imagepng( imagecreatetruecolor( 3, 3 ) );
$other = ob_get_clean();
liberonda_forms_ok( $a['_entry'] !== $click( $other )[1]['_entry'], 'another content under the same name is another message' );

// Deleted: what was never sent after a day, what a correction leaves out, all with the message.
$old  = $whole( 'old.png', $png );
$last = Upload_Store::path( Upload_Store::get( substr( $old, 0, 32 ) ) );
Upload_Store::change( substr( $old, 0, 32 ), array( 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 25 * HOUR_IN_SECONDS ) ) );
$new = $whole( 'new.png', $png );
Uploads::sweep();
liberonda_forms_ok( ! is_file( $last ), 'forgotten files go after a day' );
liberonda_forms_ok( null !== Upload_Store::get( substr( $new, 0, 32 ) ) && is_file( $path ), 'others stay' );
Entries::update_values( $entry['id'], array( 'sign' => '' ) );
liberonda_forms_ok( ! is_file( $drawn ), 'a file left out of a correction is deleted' );
Entries::delete( $entry['id'] );
liberonda_forms_ok( ! is_file( $path ), 'files go with their message' );
Liberonda\Forms\Forms::delete( $id );
liberonda_forms_eq( array(), $rows(), 'and with their form' );

liberonda_forms_done();
