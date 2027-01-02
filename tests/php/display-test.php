<?php
/**
 * The ways a form shows: settings, pages, rules, buttons, layers, one question at a time.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Display;
use Liberonda\Forms\Display\Layers;
use Liberonda\Forms\Display\Options;
use Liberonda\Forms\Display\Places;
use Liberonda\Forms\Display\Rules;
use Liberonda\Forms\Display\Screen;
use Liberonda\Forms\Display\Window;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Renderer;
use Liberonda\Forms\Schema;

function display_doc( array $display = array(), array $settings = array() ) {
	return array(
		'title'    => 'Display <test>',
		'fields'   => array(
			array( 'key' => 'name', 'type' => 'text', 'label' => 'Name', 'required' => true ),
			array( 'key' => 'mail', 'type' => 'email', 'label' => 'E-mail' ),
			array( 'key' => 'how', 'type' => 'radio', 'label' => 'How', 'options' => array( array( 'value' => 'a', 'label' => 'A way' ), array( 'value' => 'b', 'label' => 'B way' ) ) ),
		),
		'settings' => $settings + array( 'display' => $display ),
	);
}

/* Settings. */

$usual = Options::clean( array() );
liberonda_forms_eq( 'form', $usual['mode'], 'a form is a form until the owner chooses' );
liberonda_forms_eq( 'none', $usual['layer']['way'], 'nothing opens over the page by itself' );
liberonda_forms_eq( false, $usual['page'], 'no address of its own by itself' );
liberonda_forms_eq( 'links', $usual['where']['pages'], 'no page is taken' );
liberonda_forms_eq( 'none', $usual['move'], 'pages do not move' );
liberonda_forms_eq( 'slide', Options::clean( array( 'mode' => 'one' ) )['move'], 'questions move' );
liberonda_forms_eq( 'none', Options::clean( array( 'mode' => 'one', 'move' => 'none' ) )['move'], 'unless the owner says no' );
liberonda_forms_eq( $usual, Options::clean( $usual ), 'cleaning twice changes nothing' );

$odd = Options::clean(
	array(
		'mode'            => 'zebra',
		'layer'           => array( 'way' => 'slide', 'place' => 'center', 'picture' => '-4', 'button_at' => '"><script>' ),
		'opens'           => array( 'percent' => 900, 'idle_for' => 1 ),
		'where'           => array( 'pages' => 'some', 'only' => array( array( 'kind' => 'post', 'value' => '12x' ), array( 'kind' => 'front', 'value' => 'y' ) ) ),
		'who'             => 'nobody',
		'stops'           => array( 'from' => '2027-01-01T08:30', 'until' => 'soon' ),
		'welcome_message' => '<p>Hi<script>alert(1)</script></p>',
	)
);
liberonda_forms_eq( 'form', $odd['mode'], 'an unknown mode is the usual one' );
liberonda_forms_eq( 'end', $odd['layer']['place'], 'a place of another way is not kept' );
liberonda_forms_eq( 0, $odd['layer']['picture'], 'a picture is an id' );
liberonda_forms_eq( 'corner-end', $odd['layer']['button_at'], 'a class is one of the known' );
liberonda_forms_eq( array( 100, 5 ), array( $odd['opens']['percent'], $odd['opens']['idle_for'] ), 'numbers stay within reason' );
liberonda_forms_eq( '', $odd['where']['only'][1]['value'], 'the home page has no value' );
liberonda_forms_eq( array( '2027-01-01 08:30', '' ), array( $odd['stops']['from'], $odd['stops']['until'] ), 'a moment is a moment or nothing' );
liberonda_forms_ok( false === strpos( $odd['welcome_message'], '<script' ), 'no script in a text' );
liberonda_forms_eq( 3, count( $odd['who']['devices'] ), 'every device by itself' );

$doc = Schema::sanitize( display_doc( array( 'layer' => array( 'way' => 'popup' ), 'layer_title' => 'Hello', 'welcome_title' => 'Unused' ) ) );
liberonda_forms_eq( 'popup', $doc['settings']['display']['layer']['way'], 'the document keeps the group' );
liberonda_forms_eq( array( 'layer_title' => 'Hello' ), Options::texts( $doc['settings']['display'] ), 'only texts in use are translated' );

/* Pages. */

foreach ( array(
	array( '/shop/*', '/shop/', true ),
	array( '/shop/*', '/shop/shoes/?a=1', true ),
	array( '/shop/*', '/shopping/', false ),
	array( 'shop', '/shop/', true ),
	array( home_url( '/shop' ), '/shop/', true ),
	array( '/a.c', '/abc', false ),
) as $case ) {
	liberonda_forms_eq( $case[2], Places::address( $case[0], $case[1] ), "address {$case[0]} and {$case[1]}" );
}
liberonda_forms_eq( false, Places::here( $usual['where'] ), 'only from links: on no page' );
liberonda_forms_eq( true, Places::here( array( 'pages' => 'all' ) + $usual['where'] ), 'on every page' );
liberonda_forms_eq( false, Places::complete( array( array( 'kind' => 'post', 'value' => '' ) ) ), 'a row without a page names nothing' );
liberonda_forms_eq( true, Places::complete( array( array( 'kind' => 'front', 'value' => '' ) ) ), 'the home page needs no value' );

/* Rules for the script. */

$rules = Rules::of( Options::clean( array( 'opens' => array( 'after' => true, 'seconds' => 5, 'click' => true, 'click_what' => '.offer', 'seen' => true ), 'stops' => array( 'again' => 'visit' ) ) ) );
liberonda_forms_eq( array( 'after' => 5 ), $rules['auto'], 'a trigger without its value does not count' );
liberonda_forms_eq( '.offer', $rules['click'], 'the part that opens it' );
liberonda_forms_eq( 'visit', $rules['stop']['again'], 'how often' );
liberonda_forms_ok( ! isset( $rules['who'] ), 'everybody is not written' );
$until = Rules::of( Options::clean( array( 'stops' => array( 'until' => '2027-03-01' ) ) ) )['stop']['until'];
liberonda_forms_eq( '2027-03-01 23:59:59', wp_date( 'Y-m-d H:i:s', $until ), 'a last day is there to its end' );

/* A button. */

$popup = liberonda_forms_make( display_doc( array( 'layer' => array( 'way' => 'popup' ), 'button_text' => 'Ask <us>', 'layer_title' => 'Questions?' ) ), true );
$html  = do_shortcode( '[liberonda_forms id="' . $popup . '" display="slide" button="Write & ask" class="wide"]' );
liberonda_forms_ok( false !== strpos( $html, 'href="#lbf-open-' . $popup . '"' ), 'the button leads to the form' );
liberonda_forms_ok( false !== strpos( $html, 'data-lbf-way="slide"' ), 'in the way asked for' );
liberonda_forms_ok( false !== strpos( $html, 'wide' ), 'with the class' );
liberonda_forms_ok( false === strpos( $html, '<form' ), 'the form is not in its place' );
$html = Display::button( $popup, 'zebra' );
liberonda_forms_ok( false === strpos( $html, 'data-lbf-way' ), 'an unknown way is the one of the form' );
liberonda_forms_ok( false === strpos( $html, '<us>' ), 'its text is escaped' );
liberonda_forms_eq( '', Display::button( 999999999 ), 'no form, no button' );

/* The layer at the end of the page. */

ob_start();
Layers::footer();
$foot = ob_get_clean();
liberonda_forms_ok( false !== strpos( $foot, 'data-lbf-layer="' . $popup . '"' ), 'the layer is printed once asked' );
liberonda_forms_ok( 1 === preg_match( '#<noscript class="lbf-layer-plain"><div id="lbf-open-' . $popup . '".*<form .*</noscript>#s', $foot ), 'the form waits inside noscript' );
preg_match( '#<script[^>]*id="lbf-layers"[^>]*>(.*?)</script>#s', $foot, $found );
$data = isset( $found[1] ) ? json_decode( $found[1], true ) : array();
liberonda_forms_eq( $popup, isset( $data[0]['id'] ) ? $data[0]['id'] : 0, 'its data is there' );
liberonda_forms_ok( ! isset( $data[0]['comes'] ), 'it does not open by itself' );
liberonda_forms_ok( ! empty( $data[0]['scripts'] ), 'its scripts are held back' );
ob_start();
Layers::footer();
liberonda_forms_eq( '', ob_get_clean(), 'a page that asks for nothing gets nothing' );
Layers::look( '<a href="#lbf-open-' . $popup . '">x</a>' );
ob_start();
Layers::footer();
liberonda_forms_ok( '' !== ob_get_clean(), 'a link in a text asks for it' );
Layers::look( '<a href="#lbf-open-' . $popup . '-more">x</a>' );
ob_start();
Layers::footer();
liberonda_forms_eq( '', ob_get_clean(), 'another anchor does not' );

/* One question at a time. */

$one  = liberonda_forms_make( display_doc( array( 'mode' => 'one', 'review' => true, 'page' => true, 'one' => array( 'welcome' => true, 'fill' => 'window', 'side' => 'start', 'color' => '#112233' ) ) ), true );
// Brackets are sealed, so that no shortcode of a theme reads them.
$html = str_replace( array( '&#091;', '&#093;' ), array( '[', ']' ), Renderer::form( $one ) );
liberonda_forms_ok( false !== strpos( $html, 'lbf-one-start' ), 'the side is a class' );
liberonda_forms_ok( false !== strpos( $html, 'data-lbf-welcome hidden' ), 'the welcome waits for the script' );
liberonda_forms_ok( false !== strpos( $html, 'data-lbf-page="liberonda_forms_review"' ), 'the last look is a page' );
liberonda_forms_eq( 1, substr_count( $html, '<form ' ), 'one form' );
foreach ( array( 'name', 'mail', 'how' ) as $key ) {
	liberonda_forms_ok( false !== strpos( $html, 'name="liberonda_forms[' . $key . ']' ), "without the script $key is there" );
}
$html = Renderer::form( $one, array( 'whole' => false ) );
liberonda_forms_ok( false === strpos( $html, 'data-lbf-show' ) && false === strpos( $html, 'liberonda_forms_review' ), 'the editor draws the plain form' );
liberonda_forms_eq( array( 'steps', 'one' ), Screen::parts( Forms::published( $one ) ), 'the files it needs' );
liberonda_forms_eq( 3, Screen::questions( Forms::published( $one ) ), 'the questions are counted' );

/* Problems the owner is told of. */

$told = array();
$add  = static function ( $level, $code ) use ( &$told ) {
	$told[] = $code;
};
Display::issues( Schema::sanitize( display_doc( array( 'layer' => array( 'way' => 'popup' ), 'where' => array( 'pages' => 'some' ), 'opens' => array( 'click' => true ) ) ) ), $add );
liberonda_forms_eq( array( 'display_nowhere', 'display_selector' ), $told, 'half written settings are named' );
$told = array();
Display::issues( Schema::sanitize( display_doc( array( 'where' => array( 'pages' => 'some' ) ) ) ), $add );
liberonda_forms_eq( array(), $told, 'not when nothing opens' );

/* The address of its own, and the panel. */

liberonda_forms_eq( home_url( '/?liberonda_form=' . $one ), Window::url( $one ), 'the address' );
$answer = wp_remote_get( 'http://wordpress/?liberonda_form=' . $one, array( 'headers' => array( 'Host' => wp_parse_url( home_url(), PHP_URL_HOST ) . ( wp_parse_url( home_url(), PHP_URL_PORT ) ? ':' . wp_parse_url( home_url(), PHP_URL_PORT ) : '' ) ) ) );
if ( ! is_wp_error( $answer ) ) {
	liberonda_forms_eq( 200, wp_remote_retrieve_response_code( $answer ), 'the address answers' );
	liberonda_forms_ok( false !== strpos( wp_remote_retrieve_body( $answer ), 'noindex' ), 'and is not for search engines' );
}
$panel = Display::panel_data();
liberonda_forms_eq( $usual, $panel['defaults'], 'the panel knows the usual values' );
liberonda_forms_ok( in_array( 'page', array_column( $panel['types'], 0 ), true ), 'and the kinds of pages' );

liberonda_forms_done();
