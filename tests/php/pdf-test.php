<?php
/**
 * Documents: every template, languages, nothing fetched, links, the ZIP, QR codes.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';

use OpenForms\After\Pdf;
use OpenForms\After\Pdf_Document;
use OpenForms\After\Pdf_Starters;
use OpenForms\After\Qr;
use OpenForms\After\Screen;
use OpenForms\After\State;
use OpenForms\After\Uploaded;
use OpenForms\After\Vault;
use OpenForms\Entries;
use OpenForms\Forms;
use OpenForms\Schema;
use OpenForms\Settings;

$asked = array();
add_filter(
	'pre_http_request',
	static function ( $no, $args, $url ) use ( &$asked ) {
		$asked[] = $url;
		return new WP_Error( 'closed', 'closed' );
	},
	1,
	3
);

function pdf_doc( array $part = array() ) {
	return array(
		'title'    => 'PDF test',
		'fields'   => array(
			array( 'key' => 'name', 'type' => 'text', 'label' => 'Name' ),
			array( 'key' => 'text', 'type' => 'textarea', 'label' => 'Text' ),
			array( 'key' => 'secret', 'type' => 'text', 'label' => 'Secret', 'sensitive' => true ),
		),
		'settings' => array( 'pdf' => $part + array( 'enabled' => true, 'template' => 'summary' ) ),
	);
}

$entry = array(
	'id'         => 0,
	'form_id'    => 0,
	'lang'       => 'en_US',
	'status'     => 'new',
	'user_id'    => 0,
	'source_url' => '',
	'created_at' => '2031-02-03 10:00:00',
	'updated_at' => '2031-02-03 10:00:00',
	'data'       => array( 'name' => 'Ada', 'text' => 'Hello', 'secret' => 'hush' ),
	'meta'       => array(),
);

foreach ( array_keys( Pdf_Starters::all() ) as $name ) {
	$doc   = Schema::sanitize( pdf_doc( array( 'template' => $name ) ) );
	$bytes = Pdf_Document::make( $doc, $entry, 'en_US' );
	opf_ok( 0 === strpos( $bytes, '%PDF-' ) && strlen( $bytes ) > 5000, "template $name" );
}

// Scripts whose letters change shape or go the other way.
$doc = Schema::sanitize( pdf_doc() );
foreach ( array(
	'ar'    => 'مرحبا بالعالم، شكرا لكم',
	'he_IL' => 'שלום עולם, תודה רבה',
	'th'    => 'สวัสดีชาวโลก ขอบคุณ',
	'hi_IN' => 'नमस्ते दुनिया, धन्यवाद क्षेत्र',
	'bn_BD' => 'ওহে বিশ্ব, ধন্যবাদ',
	'ta_IN' => 'வணக்கம் உலகம், நன்றி',
	'ka_GE' => 'გამარჯობა მსოფლიო',
	'ru_RU' => 'Привет, мир. Ελληνικά',
) as $lang => $text ) {
	try {
		$bytes = Pdf_Document::make( $doc, array( 'lang' => $lang, 'data' => array( 'text' => $text ) + $entry['data'] ) + $entry, $lang );
		opf_ok( 0 === strpos( $bytes, '%PDF-' ), "letters of $lang" );
	} catch ( Throwable $e ) {
		opf_ok( false, "letters of $lang: " . $e->getMessage() );
	}
}

// Markup that asks for things: nothing leaves the server, no file of it is read.
$evil = '<img src="http://169.254.169.254/latest/"><img src="file:///etc/passwd"><img src="/etc/passwd"><link rel="stylesheet" href="http://example.test/a.css"><style>@import url(http://example.test/b.css);body{background:url(http://example.test/c.png)}</style><annotation file="/etc/passwd" content="x"></annotation><barcode code="1" type="QR"/>';
$doc  = Schema::sanitize( pdf_doc( array( 'blocks' => array( array( 'id' => 'b1', 'type' => 'text', 'html' => '<p>{field:text}</p>' . $evil ), array( 'id' => 'b2', 'type' => 'answers' ) ) ) ) );
$made = Pdf_Document::make( $doc, array( 'data' => array( 'text' => $evil ) + $entry['data'] ) + $entry, 'en_US' );
opf_ok( 0 === strpos( $made, '%PDF-' ), 'hostile markup makes a plain document' );
opf_ok( false === strpos( $made, 'EmbeddedFile' ), 'without files of the server inside' );
opf_eq( array(), $asked, 'and asks nobody for anything' );

// Links, names and the ZIP, with a real entry.
$id  = opf_form( pdf_doc( array( 'name' => '../{field:name}/x' ) ), true );
$doc = Forms::published( $id );
global $wpdb;
$wpdb->insert(
	$wpdb->prefix . 'opf_entries',
	array( 'form_id' => $id, 'version' => 1, 'source_url' => '', 'spam_reasons' => '[]', 'status' => 'new', 'data' => wp_json_encode( $entry['data'] ), 'created_at' => current_time( 'mysql', true ), 'updated_at' => current_time( 'mysql', true ) )
);
$real = Entries::get( (int) $wpdb->insert_id );
opf_ok( $real && Entries::doc( $real ), 'the entry of the test is there' );
opf_ok( ! preg_match( '#[/\\\\]#', Pdf::name( $doc, $real ) ), 'a name has no folders' );
$token = Settings::sign( 'pdf', array( 'e' => (int) $real['id'] ), 60 );
$found = Pdf::open( $token );
opf_ok( isset( $found['path'] ) && is_file( $found['path'] ), 'the link opens the document' );
$again = Pdf::open( $token );
opf_eq( $found['path'], $again['path'], 'made once' );
opf_eq( 404, Pdf::open( $token . 'x' )['status'], 'a changed link does not' );
opf_eq( 404, Pdf::open( Settings::sign( 'download', array( 'e' => (int) $real['id'] ), 60 ) )['status'], 'nor one of another kind' );
$zip  = Pdf::zip( array( (int) $real['id'], 999999999 ) );
$open = new ZipArchive();
opf_ok( true === $open->open( $zip ) && 1 === $open->numFiles, 'the ZIP has the one document there is' ); // phpcs:ignore WordPress.NamingConventions
$open->close();
wp_delete_file( $zip );

// With an e-mail: a document whose making killed the process is left out, and the entry says so.
Vault::delete( basename( $found['path'] ) );
$with = $doc;
$with['settings']['pdf']['attach'] = array( 'n1' );
$mail = array( 'id' => 1, 'kind' => 'notification', 'notification' => 'n1' );
State::set( $real['id'], 'pdf_try', time() );
opf_eq( array(), Pdf::attach( array(), $real, $with, $mail ), 'after an attempt that died the e-mail goes without' );
opf_ok( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE entry_id = %d AND kind = 'event' AND text LIKE %s", $wpdb->prefix . 'opf_notes', $real['id'], '%PDF%' ) ) > 0, 'and the entry says so' );
State::set( $real['id'], 'pdf_try', time() - 2 * DAY_IN_SECONDS );
$files = Pdf::attach( array(), $real, $with, $mail );
opf_eq( 1, count( $files ), 'a day later it is tried again' );
opf_eq( 0, State::read( $real['id'], 'pdf_try' ), 'and an attempt that ended leaves no mark' );
foreach ( $files as $path ) {
	Vault::delete( basename( $path ) );
}

// Pictures: measured before they are opened.
$path  = wp_tempnam( 'opf' );
$photo = imagecreatetruecolor( 3200, 1800 );
imagejpeg( $photo, $path );
$size = getimagesizefromstring( Uploaded::small( $path ) );
opf_eq( array( Uploaded::SIDE, 900, IMAGETYPE_JPEG ), array( $size[0], $size[1], $size[2] ), 'a large photo is made smaller' );
imagepng( imagecreatetruecolor( 40, 20 ), $path );
opf_eq( file_get_contents( $path ), Uploaded::small( $path ), 'a small one stays as it is' );
$head = 'IHDR' . pack( 'NN', 60000, 60000 ) . "\x08\x06\x00\x00\x00";
file_put_contents( $path, "\x89PNG\r\n\x1a\n" . pack( 'N', 13 ) . $head . pack( 'N', crc32( $head ) ) );
ini_set( 'memory_limit', '512M' );
opf_eq( '', Uploaded::small( $path ), 'one there is no memory for is left out' );
file_put_contents( $path, 'no picture' );
opf_eq( '', Uploaded::small( $path ), 'so is what is no picture' );
wp_delete_file( $path );

// The preview shows a signature, not a word.
$signed = Schema::sanitize( array( 'fields' => array( array( 'key' => 'sign', 'type' => 'signature', 'label' => 'Sign here', 'sign_with' => 'draw' ) ) ) + pdf_doc() );
$sample = Screen::sample( $signed, 'en_US' );
opf_ok( 0 === strpos( Uploaded::picture( $sample, 'sign' ), '<svg' ), 'a sample signature is drawn' );
opf_eq( '', Uploaded::picture( array( 'sample' => false ) + $sample, 'sign' ), 'never in a real entry' );
opf_ok( 0 === strpos( Pdf_Document::make( $signed, $sample, 'en_US' ), '%PDF-' ), 'and the document is made' );

// A draft shows no picture its editor may not open, unless the saved form has it already.
$writer = wp_insert_user( array( 'user_login' => 'pdf' . wp_rand(), 'user_pass' => wp_generate_password( 24 ), 'role' => 'subscriber' ) );
get_user_by( 'id', $writer )->add_cap( 'opf_manage_forms' );
$parent = wp_insert_post( array( 'post_title' => 'Private', 'post_status' => 'private', 'post_author' => 0 ) );
$upload = wp_upload_bits( 'opf-closed.png', null, Qr::png( 'closed' ) );
$media  = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_status' => 'inherit', 'post_author' => 0 ), $upload['file'], $parent );
$draft  = pdf_doc( array( 'logo' => $media ) );
$stored = opf_form( $draft );
$read   = array();
$spy    = static function ( $path, $id ) use ( &$read ) {
	$read[] = (int) $id;
	return $path;
};
wp_set_current_user( $writer );
add_filter( 'get_attached_file', $spy, 10, 2 );
opf_eq( 200, opf_rest( 'POST', '/admin/after/preview', array( 'doc' => $draft ) )[0], 'the preview is made' );
opf_ok( ! in_array( $media, $read, true ), 'without the picture of a private post' );
opf_eq( 200, opf_rest( 'POST', '/admin/after/preview', array( 'doc' => $draft, 'form' => $stored ) )[0], 'made for the saved form' );
opf_ok( in_array( $media, $read, true ), 'with the picture that form has' );
remove_filter( 'get_attached_file', $spy, 10 );
wp_set_current_user( 0 );
wp_delete_attachment( $media, true );
wp_delete_post( $parent, true );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $writer );

Entries::set_status( $real['id'], 'trash' );
opf_eq( 404, Pdf::open( $token )['status'], 'an entry in the trash has no document' );

// QR codes: the fixed parts, and the same bits every time.
// Bytes that fit with correction M, table 7 of ISO 18004: 14 (version 1), 26 (2), 180 (9), 213 (10), 666 (20).
foreach ( array( 1 => 21, 14 => 21, 15 => 25, 26 => 25, 27 => 29, 180 => 53, 181 => 57, 200 => 57, 213 => 57, 214 => 61, 666 => 97 ) as $length => $size ) {
	$code = Qr::matrix( str_repeat( 'a', $length ) );
	opf_eq( $size, count( $code ), "size for $length letters" );
	foreach ( array( array( 0, 0 ), array( 0, $size - 7 ), array( $size - 7, 0 ) ) as $corner ) {
		$row = '';
		for ( $i = 0; $i < 7; $i++ ) {
			$row .= $code[ $corner[0] + 3 ][ $corner[1] + $i ] ? '1' : '0';
		}
		opf_eq( '1011101', $row, 'the squares in the corners' );
	}
	$line = '';
	for ( $i = 8; $i < $size - 8; $i++ ) {
		$line .= $code[6][ $i ] ? '1' : '0';
	}
	opf_ok( 0 === strpos( str_repeat( '10', 100 ), $line ), 'the line that counts' );
}
opf_ok( 0 === strpos( Qr::png( 'x' ), "\x89PNG" ), 'as a picture' );
// No document outlives its answers: neither an edit, nor the deletion, nor that of the form.
$id   = opf_form( pdf_doc(), true );
$doc  = Forms::published( $id );
$bin  = static function () {
	return array_map( 'basename', (array) glob( Vault::dir() . '/*.bin' ) );
};
$make = static function ( $of ) use ( $doc ) {
	return basename( Pdf::file( Entries::get( $of ), $doc )['path'] );
};
$one  = Entries::create( array( 'form_id' => $id, 'data' => array( 'name' => 'Ada', 'text' => 'Hello' ) ) );
$two  = Entries::create( array( 'form_id' => $id, 'data' => array( 'name' => 'Bo', 'text' => 'Hello' ) ) );
$rest = $make( $two );
$old  = $make( $one );
opf_ok( Vault::is_name( $old ) && in_array( $old, $bin(), true ), 'a document has a name of the folder' );
Entries::update_values( $one, array( 'text' => 'Changed' ) );
opf_ok( ! in_array( $old, $bin(), true ), 'an edit takes the older document away' );
$new = $make( $one );
opf_ok( $new !== $old, 'the next one has the new answers' );
// A change of the entry alone, such as its status, makes another document.
$wpdb->update( $wpdb->prefix . 'opf_entries', array( 'updated_at' => '2031-01-01 00:00:00' ), array( 'id' => $one ) );
$last = $make( $one );
opf_eq( 2, count( array_intersect( array( $new, $last ), $bin() ) ), 'two documents of one entry' );
Entries::delete( $one );
opf_eq( array(), array_values( array_intersect( array( $new, $last ), $bin() ) ), 'a deleted entry leaves none behind' );
opf_ok( in_array( $rest, $bin(), true ), 'those of other entries stay' );
Forms::delete( $id );
opf_ok( ! in_array( $rest, $bin(), true ), 'until their form goes' );
opf_done();
