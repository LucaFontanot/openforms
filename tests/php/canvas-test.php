<?php
/**
 * What the editor draws without saving: the form, its looks, the styles of the theme; saved designs;
 * the preview of a draft that was only posted.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';

use OpenForms\Design_Library;
use OpenForms\Forms;

opf_isolate( 'opfcanvas ' );
$admin = get_user_by( 'login', 'admin' )->ID;
wp_set_current_user( $admin );

$doc = array(
	'title'    => 'Canvas',
	'fields'   => array(
		array(
			'id'    => 'f1',
			'key'   => 'who',
			'type'  => 'text',
			'label' => 'Who <script>alert(1)</script>',
		),
	),
	'settings' => array( 'submit' => 'Go' ),
	'design'   => array( 'accent' => '#123456' ),
);

// The form as visitors see it, from a document nobody saved.
$before             = count( Forms::all( array() ) );
list( $code, $out ) = opf_rest( 'POST', '/admin/render', array( 'doc' => $doc ) );
opf_eq( 200, $code, 'drawn' );
opf_ok( false !== strpos( $out['html'], 'opf-field' ) && false !== strpos( $out['html'], 'Go' ), 'the real markup' );
opf_ok( false === stripos( $out['html'], '<script' ), 'no script in a drawing' );
opf_ok( false !== strpos( $out['style'], '#123456' ), 'the look of the document' );
opf_eq( $before, count( Forms::all( array() ) ), 'nothing is saved' );

$templates          = array_keys( Forms::templates() );
list( $code, $out ) = opf_rest( 'POST', '/admin/render', array( 'template' => $templates[0] ) );
opf_ok( 200 === $code && '' !== $out['html'], 'a ready form' );
opf_eq( 400, opf_rest( 'POST', '/admin/render', array( 'template' => 'nobody' ) )[0], 'no such ready form' );
opf_eq( 400, opf_rest( 'POST', '/admin/render', array() )[0], 'nothing to draw' );
$id                 = opf_form( $doc );
list( $code, $out ) = opf_rest( 'POST', '/admin/render', array( 'form' => $id ) );
opf_ok( 200 === $code && false !== strpos( $out['html'], 'Go' ), 'a stored form' );

// Looks.
list( $code, $out ) = opf_rest(
	'POST',
	'/admin/render/looks',
	array(
		'designs' => array(
			'a' => array( 'preset' => 'soft' ),
			'b' => array( 'accent' => 'red;}</style>' ),
		),
	)
);
opf_eq( 200, $code, 'looks' );
opf_eq( array( 'a', 'b' ), array_keys( $out['looks'] ), 'one answer for each, by name' );
opf_ok( false !== strpos( $out['looks']['a']['class'], 'opf-p-soft' ), 'class of the ready look' );
opf_ok( false === strpos( $out['looks']['b']['style'], '</style>' ), 'a bad value does not reach the attribute' );
list( $code, $out ) = opf_rest( 'GET', '/admin/render/theme' );
opf_eq( array( 'css', 'faces', 'files', 'forms' ), array_keys( $out ), 'styles of the theme' );
opf_ok( false === strpos( $out['css'], ':root' ), 'written for a drawing that stands apart' );

// Saved designs.
$had = get_option( Design_Library::OPTION, array() );
delete_option( Design_Library::OPTION );
opf_eq( 400, opf_rest( 'POST', '/admin/designs', array( 'name' => ' ', 'design' => array( 'accent' => '#111111' ) ) )[0], 'a design needs a name' );
opf_eq( 400, opf_rest( 'POST', '/admin/designs', array( 'name' => 'Mine', 'design' => array( 'nobody' => '1' ) ) )[0], 'a design needs something' );
list( $code, $out ) = opf_rest( 'POST', '/admin/designs', array( 'name' => 'Mine <b>x</b>', 'design' => array( 'accent' => '#111111', 'nobody' => '1' ) ) );
opf_eq( array( 200, 1, 'Mine x' ), array( $code, count( $out['saved'] ), $out['saved'][0]['name'] ), 'saved, as plain text' );
opf_eq( array( 'accent' => '#111111' ), $out['saved'][0]['design'], 'only what the table knows' );
$out = opf_rest( 'POST', '/admin/designs', array( 'name' => 'Mine x', 'design' => array( 'accent' => '#222222' ) ) )[1];
opf_eq( array( 1, '#222222' ), array( count( $out['saved'] ), $out['saved'][0]['design']['accent'] ), 'same name, replaced' );
$out = opf_rest( 'DELETE', '/admin/designs/' . $out['saved'][0]['id'] )[1];
opf_eq( array(), $out['saved'], 'deleted' );

// Who may.
$user = wp_insert_user( array( 'user_login' => 'opfcanvas' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
wp_set_current_user( $user );
foreach ( array( array( 'POST', '/admin/render' ), array( 'POST', '/admin/render/looks' ), array( 'GET', '/admin/render/theme' ), array( 'POST', '/admin/designs' ), array( 'DELETE', '/admin/designs/abcdefgh' ) ) as $route ) {
	opf_eq( 403, opf_rest( $route[0], $route[1], array( 'doc' => $doc, 'name' => 'X' ) )[0], 'refused to others: ' . $route[1] );
}
wp_set_current_user( 0 );
opf_eq( 401, opf_rest( 'POST', '/admin/render', array( 'doc' => $doc ) )[0], 'refused to visitors' );
get_userdata( $user )->add_cap( 'opf_manage_settings' );
wp_set_current_user( $user );
opf_eq( 200, opf_rest( 'POST', '/admin/render', array( 'doc' => $doc ) )[0], 'who sets the design of the site sees a sample' );
opf_eq( 403, opf_rest( 'POST', '/admin/render', array( 'form' => $id ) )[0], 'but not the forms' );

wp_set_current_user( $admin );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $user );
if ( $had ) {
	update_option( Design_Library::OPTION, $had, false );
} else {
	delete_option( Design_Library::OPTION );
}
opf_done();
