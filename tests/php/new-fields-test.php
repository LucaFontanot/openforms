<?php
/**
 * Slider, rating, scale, table, order, switch, colour, quantity and what stands between the fields.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Answers;
use Liberonda\Forms\Fields;
use Liberonda\Forms\Renderer;
use Liberonda\Forms\Schema;

$choices = array(
	array( 'label' => 'Bad', 'value' => 'bad' ),
	array( 'label' => 'Good', 'value' => 'good' ),
);
$lines   = array(
	array( 'label' => 'Food', 'value' => 'food' ),
	array( 'label' => 'Staff', 'value' => 'staff' ),
);
$given   = array(
	'slider'    => array( 'min' => '0', 'max' => '10', 'step' => '0.5', 'suffix' => ' km' ),
	'range'     => array( 'min' => '0', 'max' => '100', 'step' => '10' ),
	'rating'    => array( 'points' => 5, 'half' => true ),
	'scale'     => array( 'low_label' => 'Never', 'high_label' => 'Surely' ),
	'matrix'    => array( 'matrix_rows' => $lines, 'options' => $choices, 'row_answer' => 'one' ),
	'ranking'   => array( 'options' => $choices ),
	'toggle'    => array( 'on_text' => 'Wanted' ),
	'color'     => array( 'swatches' => "#ff0000 Red\n#00ff00 Green", 'only_swatches' => true ),
	'quantity'  => array( 'min' => '1', 'max' => '5' ),
	'product'   => array( 'price' => '19.90', 'currency' => 'EUR' ),
	'heading'   => array(),
	'paragraph' => array( 'content' => '<p>Read <strong>this</strong><script>alert(1)</script></p>' ),
	'alert'     => array( 'content' => 'Careful' ),
	'video'     => array( 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' ),
	'map'       => array( 'map_point' => '41.8902, 12.4922' ),
	'divider'   => array(),
	'spacer'    => array(),
	'button'    => array( 'link_url' => 'https://example.com/more' ),
);
$fields  = array();
foreach ( $given as $name => $more ) {
	$type = Fields::get( $name );
	liberonda_forms_ok( null !== $type, "$name is there" );
	foreach ( $type->settings() as $setting ) {
		liberonda_forms_ok( in_array( isset( $setting['group'] ) ? $setting['group'] : '', array( 'content', 'choices', 'format', 'limits', 'look', 'advanced' ), true ), "$name.{$setting['key']} has a group" );
	}
	$fields[] = array( 'key' => "f_$name", 'type' => $name, 'label' => ucfirst( $name ), 'required' => $type->is_input() ) + $more;
}
$doc = Schema::sanitize( array( 'title' => 'New fields', 'language' => 'en_US', 'fields' => $fields ) );
liberonda_forms_eq( $doc, Schema::sanitize( $doc ), 'cleaning twice changes nothing' );
$of = array_column( $doc['fields'], null, 'key' );

/** Codes of the errors of one answer. */
$wrong = static function ( $name, $raw ) use ( $of ) {
	$field = $of[ "f_$name" ] + array( 'lang' => 'en_US' );
	$type  = Fields::get( $name );
	return array_keys( $type->validate( $type->parse( $raw, $field ), $field, array( 'required' => true, 'values' => array(), 'lang' => 'en_US' ) ) );
};
$good  = array(
	'slider'   => array( '2.5', '0', '10' ),
	'range'    => array( array( 'from' => '20', 'to' => '50' ), array( 'from' => '50', 'to' => '20' ) ),
	'rating'   => array( '5', '3.5' ),
	'scale'    => array( '0', '10' ),
	'matrix'   => array( array( 'food' => 'good', 'staff' => 'bad' ) ),
	'ranking'  => array( array( 'good', 'bad' ), array( 'pos' => array( '2', '1' ) ) ),
	'toggle'   => array( '1' ),
	'color'    => array( '#ff0000', '#F00' ),
	'quantity' => array( '1', '5' ),
	'product'  => array( '1' ),
);
$bad   = array(
	'slider'   => array( '2.3', '11', '-1', 'x', '' ),
	'range'    => array( array( 'from' => '20' ), array( 'from' => '15', 'to' => '50' ), array( 'from' => '0', 'to' => '200' ), 'x' ),
	'rating'   => array( '6', '3.7', '' ),
	'scale'    => array( '11', '-1', '5.5', '' ),
	'matrix'   => array( array( 'food' => 'good' ), array( 'food' => 'good', 'staff' => 'evil' ), array() ),
	'ranking'  => array( array( 'good' ), array( 'good', 'good' ), array( 'good', 'evil' ), array( 'pos' => array( '1', '1' ) ), array() ),
	'toggle'   => array( '', '0', 'x' ),
	'color'    => array( '#0000ff', 'red', '' ),
	'quantity' => array( '6', '0', '1.5', '-2', '' ),
	'product'  => array( '', 'x' ),
);
foreach ( $good as $name => $list ) {
	foreach ( $list as $raw ) {
		liberonda_forms_eq( array(), $wrong( $name, $raw ), "$name takes " . wp_json_encode( $raw ) );
	}
}
foreach ( $bad as $name => $list ) {
	foreach ( $list as $raw ) {
		liberonda_forms_ok( array() !== $wrong( $name, $raw ), "$name refuses " . wp_json_encode( $raw ) );
	}
}

// Shown in mails and lists.
$said = static function ( $name, $value ) use ( $of ) {
	return Fields::get( $name )->format( $value, $of[ "f_$name" ], 'en_US' );
};
liberonda_forms_eq( "2.5\u{a0}km", $said( 'slider', '2.5' ), 'a number with its unit' );
liberonda_forms_eq( 'Wanted', $said( 'toggle', '1' ), 'words of a switch' );
liberonda_forms_ok( false !== strpos( $said( 'matrix', array( 'food' => 'good', 'staff' => 'bad' ) ), 'Food' ) && false !== strpos( $said( 'matrix', array( 'food' => 'good' ) ), 'Good' ), 'a table in words' );
liberonda_forms_ok( strpos( $said( 'ranking', array( 'good', 'bad' ) ), 'Good' ) < strpos( $said( 'ranking', array( 'good', 'bad' ) ), 'Bad' ), 'an order in words' );

// On the page: nothing outside is asked, nothing runs.
$id   = liberonda_forms_make( array( 'title' => 'New fields', 'language' => 'en_US', 'fields' => $fields ), true );
// Square brackets are written as entities, to keep shortcodes out.
$html = html_entity_decode( Renderer::form( $id ), ENT_QUOTES );
foreach ( array( 'slider', 'range', 'rating', 'scale', 'matrix', 'ranking', 'toggle', 'color', 'quantity', 'product' ) as $name ) {
	liberonda_forms_ok( false !== strpos( $html, "liberonda_forms[f_$name]" ), "$name works without the script" );
}
liberonda_forms_ok( false === strpos( $html, '<iframe' ) && 0 === preg_match( '~<(img|script|link|video)[^>]+(youtube|openstreetmap|google)~i', $html ), 'video and map load nothing before a click' );
// An older WordPress takes the tag away and leaves the words that were in it, as plain text.
liberonda_forms_ok( false !== strpos( $html, 'Read <strong>this</strong>' ) && 0 === preg_match( '~<script[^>]*>\s*alert|javascript:~i', $html ), 'no script in a text or an address' );
$link = array( 'type' => 'button', 'key' => 'go', 'label' => 'Go', 'link_url' => 'javascript:alert(1)' );
$link = Schema::sanitize( array( 'fields' => array( $link ) ) );
liberonda_forms_ok( false === stripos( Fields::get( 'button' )->control( $link['fields'][0], '', array( 'lang' => 'en_US', 'id' => 'x', 'name' => 'x', 'form' => 'x' ) ), 'javascript' ), 'a link that runs is no link' );
liberonda_forms_ok( in_array( 'error', array_column( Liberonda\Forms\Forms::check( $link ), 'level' ), true ), 'and stops the publication' );
liberonda_forms_ok( substr_count( $html, 'lbf-box' ) >= 8, 'the controls follow the design' );

// Texts of the rows are translated.
$two                 = $doc;
$two['languages']    = array( 'en_US', 'it_IT' );
$two['translations'] = array( 'it_IT' => array( 'field.f_matrix.matrix_rows.food' => 'Cibo' ) );
$there               = array_column( Schema::localize( Schema::sanitize( $two ), 'it_IT' )['fields'], null, 'key' );
liberonda_forms_eq( 'Cibo', $there['f_matrix']['matrix_rows'][0]['label'], 'a row in another language' );
liberonda_forms_eq( 'food', $there['f_matrix']['matrix_rows'][0]['value'], 'with the same value' );

// A form made with an add-on whose type had a name that is now taken.
add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
class Liberonda_Forms_Test_Rating extends Liberonda\Forms\Fields\Text {
	public function type(): string {
		return 'rating';
	}
}
class Liberonda_Forms_Test_Slider extends Liberonda\Forms\Fields\Slider {}
$mine = Fields::get( 'rating' );
Fields::register( new Liberonda_Forms_Test_Rating() );
liberonda_forms_ok( $mine === Fields::get( 'rating' ), 'the type of Liberonda Forms stays' );
$slider = Fields::get( 'slider' );
Fields::register( new Liberonda_Forms_Test_Slider() );
liberonda_forms_ok( Fields::get( 'slider' ) instanceof Liberonda_Forms_Test_Slider, 'unless the other one extends it' );
Fields::register( $slider );
$before = array( 'title' => 'Old', 'fields' => array( array( 'key' => 'stars', 'type' => 'rating', 'label' => 'Stars', 'max' => 7, 'hint' => 'seven <b>is</b> best' ), array( 'key' => 'only', 'type' => 'rating', 'max' => 7 ), array( 'key' => 'kind', 'type' => 'toggle', 'on_text' => 'On', 'maxlength' => 5 ), array( 'key' => 'text', 'type' => 'text', 'left_over' => array( 'x' => 1 ) ) ) );
$old    = Schema::sanitize( $before );
liberonda_forms_eq( array( 'max' => 7, 'hint' => 'seven <b>is</b> best' ), $old['fields'][0]['left_over'], 'its settings are kept' );
liberonda_forms_eq( array( 'max' => 7 ), $old['fields'][1]['left_over'], 'also those with a common name' );
liberonda_forms_ok( ! isset( $old['fields'][2]['left_over'] ) && ! isset( $old['fields'][3]['left_over'] ), 'not those of a field that changed its kind, nor for other types' );
liberonda_forms_eq( $old, Schema::sanitize( $old ), 'a second save loses nothing' );
liberonda_forms_eq( 2, count( array_keys( array_column( Liberonda\Forms\Forms::check( $old ), 'code' ), 'type_taken', true ) ), 'the owner is told' );
$opened = liberonda_forms_make( $before, true );
liberonda_forms_ok( false !== strpos( html_entity_decode( Renderer::form( $opened ), ENT_QUOTES ), 'liberonda_forms[stars]' ), 'and the form still opens' );
// Answers the add-on had stored, of any shape, are shown without a fault.
foreach ( Liberonda\Forms\Fields::ADDED as $name ) {
	$field = Schema::sanitize( array( 'fields' => array( array( 'key' => 'k', 'type' => $name ) ) ) )['fields'][0];
	foreach ( array( 6, 2.5, true, null, 'words', array( 'a', 'b' ), array( 'x' => array( 'y' ) ) ) as $value ) {
		try {
			$text = Fields::get( $name )->format( $value, $field, 'en_US' );
			liberonda_forms_ok( is_string( $text ), "$name shows " . wp_json_encode( $value ) );
		} catch ( Throwable $e ) {
			liberonda_forms_ok( false, "$name fails on " . wp_json_encode( $value ) . ': ' . $e->getMessage() );
		}
	}
}

liberonda_forms_done();
