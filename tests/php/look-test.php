<?php
/**
 * What visitors read: titles of pages, required groups, colours of fields, the offer of a copy.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';

use OpenForms\Design;
use OpenForms\Renderer;
use OpenForms\Submission;

add_filter( 'openforms_send_after_response', '__return_false' );
add_filter( 'pre_wp_mail', '__return_true' );
opf_isolate( 'opflook ' );

$group = static function ( $key, $type, $more = array() ) {
	return $more + array(
		'key'      => $key,
		'type'     => $type,
		'label'    => ucfirst( $key ),
		'required' => true,
	);
};
$id    = opf_form(
	array(
		'title'  => 'opflook Form',
		'fields' => array(
			$group( 'one', 'name' ),
			$group( 'both', 'name', array( 'require_both' => true ) ),
			array(
				'key'   => 'p1',
				'type'  => 'page',
				'label' => 'New page',
			),
			array(
				'key'  => 'mail',
				'type' => 'email',
				'label' => 'E',
			),
			array(
				'key'   => 'p2',
				'type'  => 'page',
				'label' => 'About you',
			),
			array(
				'key'   => 'more',
				'type'  => 'text',
				'label' => 'More',
			),
		),
		'settings' => array( 'copy' => array( 'mode' => 'always' ) ),
	),
	true
);
Renderer::reset();
$html = Renderer::form( $id );
opf_ok( 1 === preg_match( '~One(?: <span class="opf-required"[^>]*>\*</span>)? <span class="opf-sr">\(required\)</span></legend>~', $html ), 'a name with no required part says so in its name' );
opf_ok( 0 === preg_match( '~Both(?: <span class="opf-required"[^>]*>\*</span>)? <span class="opf-sr">~', $html ), 'not where the inputs say it' );
opf_ok( false === strpos( $html, 'New page' ) && 1 === preg_match( '~opf-page-title opf-sr"[^>]*>Step 1 of 3<~', $html ) && false === strpos( $html, '>Step 2<' ), 'a page nobody named shows no title' );
opf_ok( false !== strpos( $html, '>About you</h2>' ), 'a written title is shown' );

opf_ok( false !== strpos( Design::attributes( array( 'field_background' => '#111111' ) )['style'], '--opf-field_color:#fff' ), 'light text on a dark field' );
opf_ok( false !== strpos( Design::attributes( array( 'field_background' => '#fafafa' ) )['style'], '--opf-field_color:#000' ), 'dark text on a light field' );
opf_ok( false === strpos( Design::attributes( array( 'field_background' => '#111111', 'text' => '#eeeeee' ) )['style'], 'field_color' ), 'the text the owner chose stays' );

$r = Submission::process(
	$id,
	array(
		'opf'         => array(
			'one'  => array( 'first' => 'A' ),
			'both' => array(
				'first' => 'A',
				'last'  => 'B',
			),
			'mail' => 'a@opflook.test',
		),
		'opf_token'   => Submission::token( $id ),
		'opf_signals' => '{"keys":9,"ms":9000}',
	),
	array(
		'js'         => true,
		'ip'         => '93.41.' . wp_rand( 1, 250 ) . '.2',
		'user_agent' => 'h',
	)
);
opf_eq( array( 'ok', '' ), array( $r['status'], isset( $r['copy'] ) ? $r['copy'] : null ), 'a copy that always goes is not offered again' );
opf_done();
