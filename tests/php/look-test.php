<?php
/**
 * What visitors read: titles of pages, required groups, colours of fields, the offer of a copy.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';

use Liberonda\Forms\Design;
use Liberonda\Forms\Renderer;
use Liberonda\Forms\Submission;

add_filter( 'liberonda_forms_send_after_response', '__return_false' );
add_filter( 'pre_wp_mail', '__return_true' );
liberonda_forms_isolate( 'lbflook ' );

$group = static function ( $key, $type, $more = array() ) {
	return $more + array(
		'key'      => $key,
		'type'     => $type,
		'label'    => ucfirst( $key ),
		'required' => true,
	);
};
$id    = liberonda_forms_make(
	array(
		'title'  => 'lbflook Form',
		'fields' => array(
			$group( 'one', 'name' ),
			$group( 'both', 'name', array( 'name_required' => 'both' ) ),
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
liberonda_forms_ok( 1 === preg_match( '~One(?: <span class="lbf-required"[^>]*>\*</span>)? <span class="lbf-sr">\(required\)</span></legend>~', $html ), 'a name with no required part says so in its name' );
liberonda_forms_ok( 0 === preg_match( '~Both(?: <span class="lbf-required"[^>]*>\*</span>)? <span class="lbf-sr">~', $html ), 'not where the inputs say it' );
liberonda_forms_ok( false === strpos( $html, 'New page' ) && 1 === preg_match( '~lbf-page-title lbf-sr"[^>]*>Step 1 of 3<~', $html ) && false === strpos( $html, '>Step 2<' ), 'a page nobody named shows no title' );
liberonda_forms_ok( false !== strpos( $html, '>About you</h2>' ), 'a written title is shown' );

liberonda_forms_ok( false !== strpos( Design::attributes( array( 'field_background' => '#111111' ) )['style'], '--lbf-field_color:#fff' ), 'light text on a dark field' );
liberonda_forms_ok( false !== strpos( Design::attributes( array( 'field_background' => '#fafafa' ) )['style'], '--lbf-field_color:#000' ), 'dark text on a light field' );
liberonda_forms_ok( false === strpos( Design::attributes( array( 'field_background' => '#111111', 'text' => '#eeeeee' ) )['style'], 'field_color' ), 'the text the owner chose stays' );

$r = Submission::process(
	$id,
	array(
		'liberonda_forms'         => array(
			'one'  => array( 'first' => 'A' ),
			'both' => array(
				'first' => 'A',
				'last'  => 'B',
			),
			'mail' => 'a@lbflook.test',
		),
		'liberonda_forms_token'   => Submission::token( $id ),
		'liberonda_forms_signals' => '{"keys":9,"ms":9000}',
	),
	array(
		'js'         => true,
		'ip'         => '93.41.' . wp_rand( 1, 250 ) . '.2',
		'user_agent' => 'h',
	)
);
liberonda_forms_eq( array( 'ok', '' ), array( $r['status'], isset( $r['copy'] ) ? $r['copy'] : null ), 'a copy that always goes is not offered again' );
liberonda_forms_done();
