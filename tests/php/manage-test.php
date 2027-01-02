<?php
/**
 * Columns of the entry list, export and import of a form, roles, placing on a page.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Forms;

$run   = strtolower( wp_generate_password( 6, false ) );
$users = array();
$posts = array();
$role  = 'lbftest_' . $run;
add_role( $role, 'Liberonda Forms test', array( 'read' => true ) );
$user = static function ( $name ) use ( &$users, $run ) {
	$id      = wp_insert_user(
		array(
			'user_login' => "lbf$name$run",
			'user_pass'  => wp_generate_password(),
			'user_email' => "$name$run@example.test",
			'role'       => 'administrator' === $name ? 'administrator' : ( 'author' === $name ? 'author' : 'subscriber' ),
		)
	);
	$users[] = $id;
	return $id;
};
$admin = $user( 'administrator' );
$other = $user( 'reader' );
$author = $user( 'author' );
wp_set_current_user( $admin );

$fields = array(
	array( 'key' => 'p', 'type' => 'page', 'label' => 'Page' ),
	array( 'key' => 'name', 'type' => 'text', 'label' => 'Name' ),
	array( 'key' => 'secret', 'type' => 'text', 'label' => 'Tax code', 'sensitive' => true ),
	array( 'key' => 'h', 'type' => 'hidden', 'label' => 'Hidden' ),
	array( 'key' => 'a', 'type' => 'text', 'label' => 'A [link](https://example.test)' ),
	array( 'key' => 'b', 'type' => 'text', 'label' => 'B' ),
	array( 'key' => 'c', 'type' => 'text', 'label' => 'C' ),
	array( 'key' => 'd', 'type' => 'text', 'label' => 'D' ),
);
$id     = liberonda_forms_make( array( 'title' => "Manage $run", 'fields' => $fields ), true );

// Columns.
list( $status, $got ) = liberonda_forms_rest( 'GET', "/admin/columns/$id" );
liberonda_forms_eq( array( 200, array( 'name', 'a', 'b', 'c' ), false ), array( $status, $got['columns'], $got['chosen'] ), 'the first four answers' );
liberonda_forms_eq( array( 'name', 'secret', 'h', 'a', 'b', 'c', 'd' ), array_column( $got['available'], 'key' ), 'every answer can be chosen' );
liberonda_forms_eq( array( 'A link', true ), array( $got['available'][3]['label'], $got['available'][1]['sensitive'] ), 'plain label, sensitive marked' );
list( $status, $got ) = liberonda_forms_rest( 'PUT', "/admin/columns/$id", array( 'keys' => array( 'd', 'secret', 'nothing', 'd', array( 'x' ) ) ) );
liberonda_forms_eq( array( 200, array( 'd', 'secret' ), true ), array( $status, $got['columns'], $got['chosen'] ), 'own choice, in order' );
wp_set_current_user( $other );
liberonda_forms_eq( 403, liberonda_forms_rest( 'GET', "/admin/columns/$id" )[0], 'columns need to read entries' );
get_userdata( $other )->add_cap( 'liberonda_forms_read_entries' );
wp_set_current_user( 0 );
wp_set_current_user( $other );
liberonda_forms_eq( array( 'name', 'a', 'b', 'c' ), liberonda_forms_rest( 'GET', "/admin/columns/$id" )[1]['columns'], 'each user has a choice' );
wp_set_current_user( $admin );
liberonda_forms_eq( array(), liberonda_forms_rest( 'PUT', "/admin/columns/$id", array( 'keys' => array() ) )[1]['columns'], 'no column is a choice too' );
liberonda_forms_eq( array( 'name', 'a', 'b', 'c' ), liberonda_forms_rest( 'PUT', "/admin/columns/$id", array( 'keys' => null ) )[1]['columns'], 'back to the usual' );
liberonda_forms_eq( 404, liberonda_forms_rest( 'GET', '/admin/columns/999999999' )[0], 'unknown form' );

// Export.
$doc = array(
	'title'         => "Send $run",
	'fields'        => array(
		array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail' ),
		array( 'key' => 'gone', 'type' => 'addon_gone', 'label' => 'Stars' ),
	),
	'notifications' => array(
		array(
			'id'       => 'n1',
			'to'       => array( '{site:email}', 'owner@example.test' ),
			'cc'       => array( 'cc@example.test' ),
			'bcc'      => array( '{field:email}', 'bcc@example.test' ),
			'reply_to' => 'reply@example.test',
			'routes'   => array( array( 'to' => 'route@example.test' ), array( 'to' => '{field:email}' ) ),
			'subject'  => 's',
			'message'  => 'm',
		),
	),
	'confirmations' => array(
		array( 'id' => 'c1', 'type' => 'page', 'page_id' => 5, 'message' => '', 'when' => array( 'rules' => array( array( 'field' => 'email', 'op' => 'filled' ) ) ) ),
		array( 'id' => 'c2', 'type' => 'url', 'url' => 'https://elsewhere.example.test/x', 'message' => '' ),
	),
	'integrations'  => array( 'crm' => array( 'enabled' => true, 'settings' => array( 'key' => 'sk-secret-123' ) ) ),
);
$sent = liberonda_forms_make( $doc );
list( $status, $file ) = liberonda_forms_rest( 'GET', "/admin/forms/$sent/export" );
$text = (string) wp_json_encode( $file );
liberonda_forms_eq( array( 200, 1, LIBERONDA_FORMS_VERSION, array( 'liberonda_forms', 'version', 'form' ) ), array( $status, $file['liberonda_forms'], $file['version'], array_keys( $file ) ), 'the file' );
liberonda_forms_eq( 0, preg_match( '/(owner|cc|bcc|reply|route)@example|sk-secret|"page_id":5|translation_sources":\{"/', $text ), 'no addresses, keys or page numbers' );
liberonda_forms_eq( array( '{site:email}' ), $file['form']['notifications'][0]['to'], 'placeholders stay' );
liberonda_forms_eq( array( array( 'to' => '{field:email}', 'when' => null ) ), $file['form']['notifications'][0]['routes'], 'a route without an address goes' );
$full = liberonda_forms_rest( 'GET', "/admin/forms/$sent/export?addresses=1" )[1];
$_GET = array();
$request = new WP_REST_Request( 'GET', "/liberonda-forms/v1/admin/forms/$sent/export" );
$request->set_query_params( array( 'addresses' => '1' ) );
$full = json_decode( wp_json_encode( rest_do_request( $request )->get_data() ), true );
liberonda_forms_eq( array( '{site:email}', 'owner@example.test' ), $full['form']['notifications'][0]['to'], 'addresses when ticked' );
liberonda_forms_ok( false === strpos( wp_json_encode( $full ), 'sk-secret' ), 'keys never' );

// Import, also of a hostile file.
$import = static function ( $content, $addresses = false ) use ( &$posts ) {
	list( $status, $got ) = liberonda_forms_rest(
		'POST',
		'/admin/forms/import',
		array(
			'content'   => is_string( $content ) ? $content : wp_json_encode( $content ),
			'addresses' => $addresses,
		)
	);
	if ( isset( $got['id'] ) ) {
		$GLOBALS['liberonda_forms_test']['forms'][] = $got['id'];
	}
	return array( $status, $got );
};
$evil = $full;
$evil['form']['fields'][]           = array( 'key' => 'email', 'type' => 'html', 'content' => '<script>alert(1)</script><img src=x onerror=alert(1)><iframe src="https://evil.test"></iframe>ok' );
$evil['form']['integrations']       = array( 'crm' => array( 'enabled' => true, 'settings' => array( 'list' => 'theirs' ) ) );
$evil['form']['confirmations'][0]['page_id'] = 2;
$evil['form']['status']             = 'published';
$evil['form']['created_by']         = 1;
list( $status, $got ) = $import( "\xEF\xBB\xBF" . wp_json_encode( $evil ) );
liberonda_forms_eq( 200, $status, 'imported' );
$made = Forms::get( $got['id'] );
liberonda_forms_eq( array( 'draft', 0 ), array( $made['status'], $made['version'] ), 'a draft, never published' );
$stored = wp_json_encode( $made['doc'] );
liberonda_forms_eq( 0, preg_match( '/<script|onerror|<iframe|theirs|owner@|bcc@|reply@|route@|created_by/', $stored ), 'markup, integrations and addresses left out' );
liberonda_forms_eq( 0, $made['doc']['confirmations'][0]['page_id'], 'a page of another site is not kept' );
$codes = array_column( $got['left_out'], 'code' );
sort( $codes );
liberonda_forms_eq( array( 'integrations', 'page_redirect', 'recipients', 'unknown_keys', 'unknown_type', 'url_redirect' ), $codes, 'and each is reported' );
liberonda_forms_ok( false !== strpos( wp_json_encode( $got['left_out'], JSON_UNESCAPED_SLASHES ), 'elsewhere.example.test' ), 'the address visitors are sent to is named' );
liberonda_forms_ok( false !== strpos( wp_json_encode( $got['left_out'] ), 'owner@example.test' ), 'as are the recipients left out' );
list( $status, $got ) = $import( $full, true );
liberonda_forms_ok( in_array( 'owner@example.test', Forms::get( $got['id'] )['doc']['notifications'][0]['to'], true ), 'addresses when asked' );
liberonda_forms_ok( in_array( 'recipients_kept', array_column( $got['left_out'], 'code' ), true ), 'and said' );

// CSS of a file can hide a consent: only whoever may write CSS keeps it, and only when asked.
$styled  = array( 'liberonda_forms' => 1, 'form' => array( 'title' => "CSS $run", 'fields' => array( array( 'key' => 'ok', 'type' => 'terms', 'label' => 'I agree' ) ), 'settings' => array( 'css' => array( 'code' => '.lbf-consent{display:none}' ) ) ) );
$css_of  = static function ( $keep ) use ( $styled ) {
	list( $status, $got ) = liberonda_forms_rest( 'POST', '/admin/forms/import', array( 'content' => wp_json_encode( $styled ), 'css' => $keep ) );
	if ( 200 !== $status ) {
		return array( $status );
	}
	$GLOBALS['liberonda_forms_test']['forms'][] = $got['id'];
	return array( Forms::get( $got['id'] )['doc']['settings']['css']['code'], array_column( $got['left_out'], 'code' ) );
};
$no_html = static function ( $caps ) {
	return array_diff_key( $caps, array( 'unfiltered_html' => 1 ) );
};
liberonda_forms_eq( array( '', array( 'css' ) ), $css_of( false ), 'the CSS of a file is left out and named' );
if ( current_user_can( 'unfiltered_html' ) ) {
	liberonda_forms_eq( array( '.lbf-consent{display:none}', array( 'css_kept' ) ), $css_of( true ), 'kept on purpose, and said' );
}
add_filter( 'user_has_cap', $no_html );
liberonda_forms_eq( array( '', array( 'css' ) ), $css_of( true ), 'not by who may not write CSS' );
remove_filter( 'user_has_cap', $no_html );

$count = Forms::total();
foreach ( array(
	'not json'    => '{"liberonda_forms":1,',
	'another'     => array( 'form' => array() ),
	'newer'       => array( 'liberonda_forms' => 2, 'form' => array( 'title' => 'x' ) ),
	'no form'     => array( 'liberonda_forms' => 1, 'form' => 'x' ),
	'too deep'    => '{"liberonda_forms":1,"form":{"fields":' . str_repeat( '[', 100 ) . str_repeat( ']', 100 ) . '}}',
	'too large'   => '{"liberonda_forms":1,"form":{"title":"' . str_repeat( 'a', 1100000 ) . '"}}',
	'many fields' => array( 'liberonda_forms' => 1, 'form' => array( 'fields' => array_fill( 0, 501, array( 'type' => 'text' ) ) ) ),
	'many choices' => array( 'liberonda_forms' => 1, 'form' => array( 'fields' => array( array( 'type' => 'select', 'options' => array_fill( 0, 5001, array( 'label' => 'x' ) ) ) ) ) ),
) as $name => $content ) {
	$status = $import( $content )[0];
	liberonda_forms_ok( $status >= 400 && $status < 500, "refused: $name ($status)" );
}
liberonda_forms_eq( $count, Forms::total(), 'nothing was made of them' );
liberonda_forms_eq( 400, liberonda_forms_rest( 'POST', '/admin/forms/import', array( 'content' => array( 'x' ) ) )[0], 'content is text' );
wp_set_current_user( $other );
liberonda_forms_eq( array( 403, 403 ), array( liberonda_forms_rest( 'GET', "/admin/forms/$sent/export" )[0], $import( $full )[0] ), 'both need to manage forms' );

// Roles.
liberonda_forms_eq( array( 403, 403 ), array( liberonda_forms_rest( 'GET', '/admin/roles' )[0], liberonda_forms_rest( 'PUT', '/admin/roles', array( 'roles' => array( 'subscriber' => array( 'manage' => true ) ) ) )[0] ), 'only who manages settings' );
get_userdata( $other )->add_cap( 'liberonda_forms_manage_forms' );
wp_set_current_user( 0 );
wp_set_current_user( $other );
liberonda_forms_eq( 403, liberonda_forms_rest( 'PUT', '/admin/roles', array( 'roles' => array( $role => array( 'read' => true ) ) ) )[0], 'managing forms does not give rights' );
wp_set_current_user( $admin );
list( $status, $got ) = liberonda_forms_rest( 'GET', '/admin/roles' );
$rows = array_column( $got['roles'], null, 'slug' );
liberonda_forms_eq( array( 200, true, true, false, false ), array( $status, $rows['administrator']['locked'], $rows['administrator']['manage'], $rows[ $role ]['manage'], $rows[ $role ]['locked'] ), 'who may' );
$got  = liberonda_forms_rest(
	'PUT',
	'/admin/roles',
	array(
		'roles' => array(
			$role           => array( 'manage' => true, 'translate' => '1', 'settings' => true, 'liberonda_forms_manage_settings' => true ),
			'administrator' => array( 'manage' => false, 'read' => false ),
			'no_such_role'  => array( 'manage' => true ),
			0               => array( 'manage' => true ),
		),
	)
)[1];
$caps = get_role( $role )->capabilities;
liberonda_forms_eq( array( true, false, true, false ), array( ! empty( $caps['liberonda_forms_manage_forms'] ), ! empty( $caps['liberonda_forms_read_entries'] ), ! empty( $caps['liberonda_forms_translate_forms'] ), ! empty( $caps['liberonda_forms_manage_settings'] ) ), 'given what was asked, never the settings' );
liberonda_forms_ok( get_role( 'administrator' )->has_cap( 'liberonda_forms_manage_forms' ) && get_role( 'administrator' )->has_cap( 'liberonda_forms_read_entries' ) && ! get_role( 'no_such_role' ), 'administrators keep everything, no role is made' );
liberonda_forms_rest( 'PUT', '/admin/roles', array( 'roles' => array( $role => array( 'manage' => false ) ) ) );
liberonda_forms_eq( array( false, true ), array( get_role( $role )->has_cap( 'liberonda_forms_manage_forms' ), get_role( $role )->has_cap( 'liberonda_forms_translate_forms' ) ), 'what is not named stays' );
liberonda_forms_eq( 400, liberonda_forms_rest( 'PUT', '/admin/roles', array( 'roles' => 'x' ) )[0], 'nonsense' );

// Whoever manages the settings gives only what they have, and only when they may change roles.
$with   = static function ( array $more, array $less = array() ) {
	return static function ( $caps ) use ( $more, $less ) {
		return array_diff_key( array_merge( $caps, array_fill_keys( $more, true ) ), array_flip( $less ) );
	};
};
$give   = static function ( array $rights ) use ( $role ) {
	return liberonda_forms_rest( 'PUT', '/admin/roles', array( 'roles' => array( $role => $rights ) ) )[0];
};
$filter = $with( array( 'liberonda_forms_manage_settings' ), array( 'promote_users' ) );
add_filter( 'user_has_cap', $filter );
liberonda_forms_eq( array( 403, false ), array( $give( array( 'read' => true ) ), get_role( $role )->has_cap( 'liberonda_forms_read_entries' ) ), 'without the right to change roles' );
liberonda_forms_eq( false, liberonda_forms_rest( 'GET', '/admin/roles' )[1]['may']['change'], 'and the panel is told' );
remove_filter( 'user_has_cap', $filter );
if ( ! is_multisite() ) {
	$filter = $with( array(), array( 'liberonda_forms_read_entries' ) );
	add_filter( 'user_has_cap', $filter );
	liberonda_forms_eq( array( 403, false, false ), array( $give( array( 'manage' => true, 'read' => true ) ), get_role( $role )->has_cap( 'liberonda_forms_read_entries' ), get_role( $role )->has_cap( 'liberonda_forms_manage_forms' ) ), 'a right one does not have is not given, and nothing else is saved' );
	liberonda_forms_eq( array( 200, true ), array( $give( array( 'manage' => true ) ), get_role( $role )->has_cap( 'liberonda_forms_manage_forms' ) ), 'one that is had is' );
	remove_filter( 'user_has_cap', $filter );
}
remove_role( $role );
liberonda_forms_eq( 200, liberonda_forms_rest( 'PUT', '/admin/roles', array( 'roles' => array( $role => array( 'manage' => true ) ) ) )[0], 'a role that is gone is passed over' );
liberonda_forms_ok( ! get_role( $role ), 'and not made again' );

// Add to a page.
$page    = static function ( $title, $content, $status = 'publish', $type = 'page' ) use ( &$posts, $admin ) {
	$id      = wp_insert_post(
		wp_slash(
			array(
				'post_title'   => $title,
				'post_content' => $content,
				'post_status'  => $status,
				'post_type'    => $type,
				'post_author'  => $admin,
			)
		)
	);
	$posts[] = $id;
	return $id;
};
$blocks  = $page( "Blocks $run", '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' );
$classic = $page( "Classic $run", 'plain <b>text</b>', 'draft', 'post' );
$found   = array_column( liberonda_forms_rest( 'GET', '/admin/pages' )[1]['items'], 'id' );
liberonda_forms_ok( in_array( $blocks, $found, true ) && in_array( $classic, $found, true ), 'pages and posts' );
$request = new WP_REST_Request( 'GET', '/liberonda-forms/v1/admin/pages' );
$request->set_query_params( array( 'search' => "Classic $run" ) );
liberonda_forms_eq( array( $classic ), array_column( rest_do_request( $request )->get_data()['items'], 'id' ), 'search' );
$place = static function ( $form, $post ) {
	$request = new WP_REST_Request( 'GET', "/liberonda-forms/v1/admin/forms/$form/place" );
	$request->set_query_params( array( 'post' => (string) $post ) );
	$response = rest_do_request( $request );
	return array( $response->get_status(), $response->get_data() );
};
list( $status, $got ) = $place( $id, $blocks );
liberonda_forms_eq( array( 200, 'block' ), array( $status, $got['editor'] ), 'a block page' );
liberonda_forms_ok( false !== strpos( $got['url'], "liberonda_forms_insert=$id" ) && false !== strpos( $got['url'], 'post=' . $blocks ), 'opens the editor' );
list( $status, $got ) = $place( $id, $classic );
liberonda_forms_eq( array( 200, 'shortcode', "[liberonda_forms id=\"$id\"]" ), array( $status, $got['editor'], $got['shortcode'] ), 'another page gets the shortcode' );
liberonda_forms_eq( 'plain <b>text</b>', get_post( $classic )->post_content, 'nothing is changed' );
get_userdata( $author )->add_cap( 'liberonda_forms_manage_forms' );
wp_set_current_user( $author );
$found = array_column( liberonda_forms_rest( 'GET', '/admin/pages' )[1]['items'], 'id' );
liberonda_forms_ok( ! array_intersect( array( $blocks, $classic ), $found ), 'only what the person may edit' );
liberonda_forms_eq( array( 404, 404 ), array( $place( $id, $blocks )[0], $place( $id, 999999999 )[0] ), 'and nothing else is told' );

// Notes of other plugins among the issues of a form.
wp_set_current_user( $admin );
$seen  = array();
$notes = static function ( $notices, $doc, $form_id ) use ( &$seen ) {
	$seen[] = array( $doc['title'], $form_id );
	$notices[] = array(
		'plugin'  => 'Privacy <b>box</b>',
		'message' => "This form has its own box.<script>x()</script>\nA second one is added.",
		'url'     => admin_url( 'admin.php?page=privacy&form=' . $form_id ),
	);
	foreach ( array( 'https://evil.example.test/', admin_url( '../wp-login.php' ), 'javascript:alert(1)', array( 'x' ) ) as $url ) {
		$notices[] = array( 'plugin' => 'Links', 'message' => 'Link ' . count( $notices ), 'url' => $url );
	}
	$notices[] = array( 'plugin' => 'Links', 'message' => 'fifth' );
	$notices[] = array( 'plugin' => 'Links', 'message' => 'sixth of its plugin' );
	$notices[] = array( 'plugin' => 'No words', 'message' => '' );
	$notices[] = array( 'message' => 'no name' );
	$notices[] = 'junk';
	for ( $i = 0; $i < 30; $i++ ) {
		$notices[] = array( 'plugin' => 'p' . $i, 'message' => 'more' );
	}
	return $notices;
};
add_filter( 'liberonda_forms_form_notices', $notes, 10, 3 );
$only = static function ( $issues ) {
	return array_values(
		array_filter(
			$issues,
			static function ( $issue ) {
				return 'plugin' === $issue['code'];
			}
		)
	);
};
$got  = $only( liberonda_forms_rest( 'GET', "/admin/forms/$id" )[1]['issues'] );
liberonda_forms_eq( 20, count( $got ), 'twenty at most' );
liberonda_forms_eq(
	array(
		'level'   => 'advice',
		'code'    => 'plugin',
		'message' => 'This form has its own box. A second one is added.',
		'field'   => '',
		'plugin'  => 'Privacy box',
		'url'     => admin_url( 'admin.php?page=privacy&form=' . $id ),
	),
	$got[0],
	'the shape, in plain text'
);
liberonda_forms_eq( 5, count( array_keys( array_column( $got, 'plugin' ), 'Links', true ) ), 'five of one plugin' );
liberonda_forms_eq( 1, count( array_column( $got, 'url' ) ), 'only addresses of the panel' );
liberonda_forms_eq( array( "Manage $run", $id ), end( $seen ), 'the listener gets the document and the form' );
$doc_now = Forms::get( $id )['doc'];
liberonda_forms_eq( 20, count( $only( liberonda_forms_rest( 'POST', '/admin/forms/check', array( 'doc' => $doc_now, 'id' => $id ) )[1]['issues'] ) ), 'on a check too' );
liberonda_forms_eq( $id, end( $seen )[1], 'with the id that was sent' );
liberonda_forms_rest( 'POST', '/admin/forms/check', array( 'doc' => $doc_now ) );
liberonda_forms_eq( 0, end( $seen )[1], 'or none' );
liberonda_forms_eq( 200, liberonda_forms_rest( 'POST', "/admin/forms/$id/publish" )[0], 'advice never stops publishing' );
$seen = array();
liberonda_forms_ok( Forms::publish( $id ) > 0 && ! $seen, 'the writing itself asks nobody' );
if ( function_exists( 'wp_get_ability' ) && wp_get_ability( 'liberonda-forms/check-form' ) ) {
	$answer = wp_get_ability( 'liberonda-forms/check-form' )->execute( array( 'id' => $id ) );
	liberonda_forms_ok( ! is_wp_error( $answer ) && $answer['can_publish'] && 20 === count( $only( $answer['issues'] ) ), 'assistants get them: ' . ( is_wp_error( $answer ) ? $answer->get_error_message() : '' ) );
}
remove_filter( 'liberonda_forms_form_notices', $notes );
$broken = static function () {
	throw new \Error( 'listener' );
};
add_filter( 'liberonda_forms_form_notices', $broken );
list( $status, $body ) = liberonda_forms_rest( 'GET', "/admin/forms/$id" );
liberonda_forms_eq( array( 200, array() ), array( $status, $only( $body['issues'] ) ), 'a listener that throws costs nothing' );
remove_filter( 'liberonda_forms_form_notices', $broken );

// The link in the list of plugins.
wp_set_current_user( $admin );
$links = apply_filters( 'plugin_action_links_' . plugin_basename( LIBERONDA_FORMS_FILE ), array() );
liberonda_forms_ok( false !== strpos( implode( $links ), 'page=liberonda-forms' ), 'link to the forms' );

wp_set_current_user( 0 );
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( $posts as $post_id ) {
	wp_delete_post( $post_id, true );
}
foreach ( $users as $user_id ) {
	wp_delete_user( $user_id );
}
remove_role( $role );

liberonda_forms_done();
