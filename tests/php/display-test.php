<?php
/**
 * The ways a form shows: settings, pages, rules, buttons, layers, one question at a time.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';

use OpenForms\Display;
use OpenForms\Display\Layers;
use OpenForms\Display\Options;
use OpenForms\Display\Places;
use OpenForms\Display\Rules;
use OpenForms\Display\Screen;
use OpenForms\Display\Window;
use OpenForms\Forms;
use OpenForms\Renderer;
use OpenForms\Schema;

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
opf_eq( 'form', $usual['mode'], 'a form is a form until the owner chooses' );
opf_eq( 'none', $usual['layer']['way'], 'nothing opens over the page by itself' );
opf_eq( false, $usual['page'], 'no address of its own by itself' );
opf_eq( 'links', $usual['where']['pages'], 'no page is taken' );
opf_eq( 'none', $usual['move'], 'pages do not move' );
opf_eq( 'slide', Options::clean( array( 'mode' => 'one' ) )['move'], 'questions move' );
opf_eq( 'none', Options::clean( array( 'mode' => 'one', 'move' => 'none' ) )['move'], 'unless the owner says no' );
opf_eq( $usual, Options::clean( $usual ), 'cleaning twice changes nothing' );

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
opf_eq( 'form', $odd['mode'], 'an unknown mode is the usual one' );
opf_eq( 'end', $odd['layer']['place'], 'a place of another way is not kept' );
opf_eq( 0, $odd['layer']['picture'], 'a picture is an id' );
opf_eq( 'corner-end', $odd['layer']['button_at'], 'a class is one of the known' );
opf_eq( array( 100, 5 ), array( $odd['opens']['percent'], $odd['opens']['idle_for'] ), 'numbers stay within reason' );
opf_eq( '', $odd['where']['only'][1]['value'], 'the home page has no value' );
opf_eq( array( '2027-01-01 08:30', '' ), array( $odd['stops']['from'], $odd['stops']['until'] ), 'a moment is a moment or nothing' );
opf_ok( false === strpos( $odd['welcome_message'], '<script' ), 'no script in a text' );
opf_eq( 3, count( $odd['who']['devices'] ), 'every device by itself' );

$doc = Schema::sanitize( display_doc( array( 'layer' => array( 'way' => 'popup' ), 'layer_title' => 'Hello', 'welcome_title' => 'Unused' ) ) );
opf_eq( 'popup', $doc['settings']['display']['layer']['way'], 'the document keeps the group' );
opf_eq( array( 'layer_title' => 'Hello' ), Options::texts( $doc['settings']['display'] ), 'only texts in use are translated' );

/* Pages. */

foreach ( array(
	array( '/shop/*', '/shop/', true ),
	array( '/shop/*', '/shop/shoes/?a=1', true ),
	array( '/shop/*', '/shopping/', false ),
	array( 'shop', '/shop/', true ),
	array( home_url( '/shop' ), '/shop/', true ),
	array( '/a.c', '/abc', false ),
) as $case ) {
	opf_eq( $case[2], Places::address( $case[0], $case[1] ), "address {$case[0]} and {$case[1]}" );
}
opf_eq( false, Places::here( $usual['where'] ), 'only from links: on no page' );
opf_eq( true, Places::here( array( 'pages' => 'all' ) + $usual['where'] ), 'on every page' );
opf_eq( false, Places::complete( array( array( 'kind' => 'post', 'value' => '' ) ) ), 'a row without a page names nothing' );
opf_eq( true, Places::complete( array( array( 'kind' => 'front', 'value' => '' ) ) ), 'the home page needs no value' );

/* Rules for the script. */

$rules = Rules::of( Options::clean( array( 'opens' => array( 'after' => true, 'seconds' => 5, 'click' => true, 'click_what' => '.offer', 'seen' => true ), 'stops' => array( 'again' => 'visit' ) ) ) );
opf_eq( array( 'after' => 5 ), $rules['auto'], 'a trigger without its value does not count' );
opf_eq( '.offer', $rules['click'], 'the part that opens it' );
opf_eq( 'visit', $rules['stop']['again'], 'how often' );
opf_ok( ! isset( $rules['who'] ), 'everybody is not written' );
$until = Rules::of( Options::clean( array( 'stops' => array( 'until' => '2027-03-01' ) ) ) )['stop']['until'];
opf_eq( '2027-03-01 23:59:59', wp_date( 'Y-m-d H:i:s', $until ), 'a last day is there to its end' );

/* A button. */

$popup = opf_form( display_doc( array( 'layer' => array( 'way' => 'popup' ), 'button_text' => 'Ask <us>', 'layer_title' => 'Questions?' ) ), true );
$html  = do_shortcode( '[openforms id="' . $popup . '" display="slide" button="Write & ask" class="wide"]' );
opf_ok( false !== strpos( $html, 'href="#openforms-' . $popup . '"' ), 'the button leads to the form' );
opf_ok( false !== strpos( $html, 'data-opf-way="slide"' ), 'in the way asked for' );
opf_ok( false !== strpos( $html, 'wide' ), 'with the class' );
opf_ok( false === strpos( $html, '<form' ), 'the form is not in its place' );
$html = Display::button( $popup, 'zebra' );
opf_ok( false === strpos( $html, 'data-opf-way' ), 'an unknown way is the one of the form' );
opf_ok( false === strpos( $html, '<us>' ), 'its text is escaped' );
opf_eq( '', Display::button( 999999999 ), 'no form, no button' );

/* The layer at the end of the page. */

ob_start();
Layers::footer();
$foot = ob_get_clean();
opf_ok( false !== strpos( $foot, 'data-opf-layer="' . $popup . '"' ), 'the layer is printed once asked' );
opf_ok( 1 === preg_match( '#<noscript class="opf-layer-plain"><div id="openforms-' . $popup . '".*<form .*</noscript>#s', $foot ), 'the form waits inside noscript' );
preg_match( '#id="opf-layers">(.*?)</script>#s', $foot, $found );
$data = isset( $found[1] ) ? json_decode( $found[1], true ) : array();
opf_eq( $popup, isset( $data[0]['id'] ) ? $data[0]['id'] : 0, 'its data is there' );
opf_ok( ! isset( $data[0]['comes'] ), 'it does not open by itself' );
opf_ok( ! empty( $data[0]['scripts'] ), 'its scripts are held back' );
ob_start();
Layers::footer();
opf_eq( '', ob_get_clean(), 'a page that asks for nothing gets nothing' );
Layers::look( '<a href="#openforms-' . $popup . '">x</a>' );
ob_start();
Layers::footer();
opf_ok( '' !== ob_get_clean(), 'a link in a text asks for it' );
Layers::look( '<a href="#openforms-' . $popup . '-more">x</a>' );
ob_start();
Layers::footer();
opf_eq( '', ob_get_clean(), 'another anchor does not' );

/* One question at a time. */

$one  = opf_form( display_doc( array( 'mode' => 'one', 'review' => true, 'page' => true, 'one' => array( 'welcome' => true, 'fill' => 'window', 'side' => 'start', 'color' => '#112233' ) ) ), true );
// Brackets are sealed, so that no shortcode of a theme reads them.
$html = str_replace( array( '&#091;', '&#093;' ), array( '[', ']' ), Renderer::form( $one ) );
opf_ok( false !== strpos( $html, 'opf-one-start' ), 'the side is a class' );
opf_ok( false !== strpos( $html, 'data-opf-welcome hidden' ), 'the welcome waits for the script' );
opf_ok( false !== strpos( $html, 'data-opf-page="opf_review"' ), 'the last look is a page' );
opf_eq( 1, substr_count( $html, '<form ' ), 'one form' );
foreach ( array( 'name', 'mail', 'how' ) as $key ) {
	opf_ok( false !== strpos( $html, 'name="opf[' . $key . ']' ), "without the script $key is there" );
}
$html = Renderer::form( $one, array( 'whole' => false ) );
opf_ok( false === strpos( $html, 'data-opf-show' ) && false === strpos( $html, 'opf_review' ), 'the editor draws the plain form' );
opf_eq( array( 'steps', 'one' ), Screen::parts( Forms::published( $one ) ), 'the files it needs' );
opf_eq( 3, Screen::questions( Forms::published( $one ) ), 'the questions are counted' );

/* Problems the owner is told of. */

$told = array();
$add  = static function ( $level, $code ) use ( &$told ) {
	$told[] = $code;
};
Display::issues( Schema::sanitize( display_doc( array( 'layer' => array( 'way' => 'popup' ), 'where' => array( 'pages' => 'some' ), 'opens' => array( 'click' => true ) ) ) ), $add );
opf_eq( array( 'display_nowhere', 'display_selector' ), $told, 'half written settings are named' );
$told = array();
Display::issues( Schema::sanitize( display_doc( array( 'where' => array( 'pages' => 'some' ) ) ) ), $add );
opf_eq( array(), $told, 'not when nothing opens' );

/* The address of its own, and the panel. */

opf_eq( home_url( '/?openform=' . $one ), Window::url( $one ), 'the address' );
$answer = wp_remote_get( 'http://wordpress/?openform=' . $one, array( 'headers' => array( 'Host' => wp_parse_url( home_url(), PHP_URL_HOST ) . ( wp_parse_url( home_url(), PHP_URL_PORT ) ? ':' . wp_parse_url( home_url(), PHP_URL_PORT ) : '' ) ) ) );
if ( ! is_wp_error( $answer ) ) {
	opf_eq( 200, wp_remote_retrieve_response_code( $answer ), 'the address answers' );
	opf_ok( false !== strpos( wp_remote_retrieve_body( $answer ), 'noindex' ), 'and is not for search engines' );
}
$panel = Display::panel_data();
opf_eq( $usual, $panel['defaults'], 'the panel knows the usual values' );
opf_ok( in_array( 'page', array_column( $panel['types'], 0 ), true ), 'and the kinds of pages' );

opf_done();
