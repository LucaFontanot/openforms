<?php
/**
 * Google Fonts kept on the site. No request leaves: the answers are made here.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';

use Liberonda\Forms\Fonts;

liberonda_forms_isolate( 'lbffonts ' );
wp_set_current_user( get_user_by( 'login', 'admin' )->ID );

// A list and a folder of its own.
$kept = array();
add_filter( 'pre_option_liberonda_forms_fonts', function () use ( &$kept ) { return $kept; } );
add_filter( 'pre_update_option_liberonda_forms_fonts', function ( $value, $old ) use ( &$kept ) { $kept = $value; return $old; }, 10, 2 );
$folder = get_temp_dir() . 'lbffonts-' . wp_generate_password( 8, false );
add_filter( 'upload_dir', function ( $dir ) use ( $folder ) { return array_merge( $dir, array( 'basedir' => $folder, 'baseurl' => 'http://example.test/up' ) ); } );

$asked  = array();
$answer = array();
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$asked, &$answer ) {
		$asked[] = $url;
		$css     = 0 === strpos( $url, 'https://fonts.googleapis.com/css2?' );
		$sheet   = "/* vietnamese */\n@font-face { font-family: 'Bitter'; font-style: normal; font-weight: 400; src: url(https://fonts.gstatic.com/s/bitter/v.woff2) format('woff2'); }\n"
			. "/* latin */\n@font-face { font-family: 'Bitter'; font-style: normal; font-weight: 400; src: url(https://fonts.gstatic.com/s/bitter/a.woff2) format('woff2'); unicode-range: U+0000-00FF, U+0131; }\n"
			. "/* latin */\n@font-face { font-family: 'Bitter'; font-style: normal; font-weight: 700; src: url(https://evil.test/a.woff2) format('woff2'); }\n";
		$reply   = ( $css ? array( 'type' => 'text/css; charset=utf-8', 'body' => $sheet ) : array( 'type' => 'font/woff2', 'body' => 'wOF2 letters' ) );
		$reply   = array_merge( $reply, array( 'code' => 200 ), isset( $answer[ $css ? 'css' : 'font' ] ) ? $answer[ $css ? 'css' : 'font' ] : array() );
		return array( 'headers' => array( 'content-type' => $reply['type'] ), 'body' => $reply['body'], 'response' => array( 'code' => $reply['code'], 'message' => '' ), 'cookies' => array(), 'filename' => null );
	},
	10,
	3
);

liberonda_forms_ok( count( Fonts::catalogue() ) >= 120, 'at least 120 families' );
liberonda_forms_eq( 404, liberonda_forms_rest( 'POST', '/admin/fonts', array( 'family' => 'Not A Font' ) )[0], 'only families of the list' );
liberonda_forms_eq( array(), $asked, 'and nothing is asked for others' );

// Failures.
foreach ( array(
	'a page instead of a style sheet' => array( 'css' => array( 'type' => 'text/html' ) ),
	'an error'                        => array( 'css' => array( 'code' => 500 ) ),
	'a file that is not a font'       => array( 'font' => array( 'body' => '<?php echo 1;' ) ),
	'a file of another kind'          => array( 'font' => array( 'type' => 'text/html' ) ),
) as $what => $answer ) {
	list( $status, $data ) = liberonda_forms_rest( 'POST', '/admin/fonts', array( 'family' => 'Bitter' ) );
	liberonda_forms_ok( 502 === $status && ! empty( $data['message'] ), 'the panel is told of ' . $what );
	liberonda_forms_ok( ! Fonts::installed() && ! glob( $folder . '/liberonda-forms/fonts/*' ), 'and nothing is kept: ' . $what );
}
liberonda_forms_ok( isset( $kept['failed']['Bitter'] ), 'the failure is remembered' );

// It works.
$answer = array();
$asked  = array();
list( $status, $data ) = liberonda_forms_rest( 'POST', '/admin/fonts', array( 'family' => 'Bitter' ) );
liberonda_forms_eq( 200, $status, 'installed' );
liberonda_forms_eq( array( 'fonts.googleapis.com', 'fonts.gstatic.com' ), array_map( function ( $url ) { return wp_parse_url( $url, PHP_URL_HOST ); }, $asked ), 'one style sheet, one file, two hosts' );
$sheet = (string) file_get_contents( $folder . '/liberonda-forms/fonts/bitter.css' );
liberonda_forms_ok( 1 === substr_count( $sheet, '@font-face' ) && false === strpos( $sheet, '//' ), 'the sheet names only files of the site' );
liberonda_forms_ok( false !== strpos( $sheet, 'unicode-range:U+0000-00FF, U+0131' ), 'with the letters each file holds' );
liberonda_forms_ok( empty( $kept['failed'] ), 'the failure is forgotten' );
$asked = array();
Fonts::install( 'Bitter' );
liberonda_forms_eq( array(), $asked, 'asked only once' );

// On the page.
liberonda_forms_eq( array( 'bitter' ), array_keys( Fonts::sheets( array( 'font' => 'Bitter' ), array( 'label_font' => "Bitter, serif" ) ) ), 'the sheet of a family in use, once' );
liberonda_forms_eq( array(), Fonts::sheets( array( 'font' => 'Roboto' ) ), 'nothing for a family that is not here' );
liberonda_forms_eq( "'Bitter', Georgia, serif", Fonts::family( 'Bitter' ), 'with letters of the device behind it' );

// After a form is saved.
$id = liberonda_forms_make( array( 'title' => 'lbffonts Form', 'design' => array( 'font' => 'Bitter', 'label_font' => 'Poppins' ), 'fields' => array() ) );
liberonda_forms_ok( (bool) wp_next_scheduled( Fonts::EVENT, array( array( 'Poppins' ) ) ), 'a family that is missing is fetched in the background' );
wp_clear_scheduled_hook( Fonts::EVENT, array( array( 'Poppins' ) ) );
liberonda_forms_eq( 409, liberonda_forms_rest( 'DELETE', '/admin/fonts', array( 'family' => 'Bitter' ) )[0], 'a family in use stays' );
Liberonda\Forms\Forms::delete( $id );
liberonda_forms_eq( array( 'Bitter' ), liberonda_forms_rest( 'DELETE', '/admin/fonts', array( 'unused' => true ) )[1]['removed'], 'unused families go' );
liberonda_forms_eq( array(), glob( $folder . '/liberonda-forms/fonts/*' ), 'with their files' );

wp_set_current_user( 0 );
liberonda_forms_ok( liberonda_forms_rest( 'POST', '/admin/fonts', array( 'family' => 'Bitter' ) )[0] >= 401, 'not for visitors' );

@rmdir( $folder . '/liberonda-forms/fonts' );
@rmdir( $folder . '/liberonda-forms' );
@rmdir( $folder );
liberonda_forms_done();
