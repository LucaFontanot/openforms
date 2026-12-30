<?php
/**
 * Columns of the entry list, export and import of a form, roles, placing on a page.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';

use OpenForms\Forms;

$run   = strtolower( wp_generate_password( 6, false ) );
$users = array();
$posts = array();
$role  = 'opftest_' . $run;
add_role( $role, 'OpenForms test', array( 'read' => true ) );
$user = static function ( $name ) use ( &$users, $run ) {
	$id      = wp_insert_user(
		array(
			'user_login' => "opf$name$run",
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
$id     = opf_form( array( 'title' => "Manage $run", 'fields' => $fields ), true );

// Columns.
list( $status, $got ) = opf_rest( 'GET', "/admin/columns/$id" );
opf_eq( array( 200, array( 'name', 'a', 'b', 'c' ), false ), array( $status, $got['columns'], $got['chosen'] ), 'the first four answers' );
opf_eq( array( 'name', 'secret', 'h', 'a', 'b', 'c', 'd' ), array_column( $got['available'], 'key' ), 'every answer can be chosen' );
opf_eq( array( 'A link', true ), array( $got['available'][3]['label'], $got['available'][1]['sensitive'] ), 'plain label, sensitive marked' );
list( $status, $got ) = opf_rest( 'PUT', "/admin/columns/$id", array( 'keys' => array( 'd', 'secret', 'nothing', 'd', array( 'x' ) ) ) );
opf_eq( array( 200, array( 'd', 'secret' ), true ), array( $status, $got['columns'], $got['chosen'] ), 'own choice, in order' );
wp_set_current_user( $other );
opf_eq( 403, opf_rest( 'GET', "/admin/columns/$id" )[0], 'columns need to read entries' );
get_userdata( $other )->add_cap( 'opf_read_entries' );
wp_set_current_user( 0 );
wp_set_current_user( $other );
opf_eq( array( 'name', 'a', 'b', 'c' ), opf_rest( 'GET', "/admin/columns/$id" )[1]['columns'], 'each user has a choice' );
wp_set_current_user( $admin );
opf_eq( array(), opf_rest( 'PUT', "/admin/columns/$id", array( 'keys' => array() ) )[1]['columns'], 'no column is a choice too' );
opf_eq( array( 'name', 'a', 'b', 'c' ), opf_rest( 'PUT', "/admin/columns/$id", array( 'keys' => null ) )[1]['columns'], 'back to the usual' );
opf_eq( 404, opf_rest( 'GET', '/admin/columns/999999999' )[0], 'unknown form' );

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
$sent = opf_form( $doc );
list( $status, $file ) = opf_rest( 'GET', "/admin/forms/$sent/export" );
$text = (string) wp_json_encode( $file );
opf_eq( array( 200, 1, OPENFORMS_VERSION, array( 'openforms', 'version', 'form' ) ), array( $status, $file['openforms'], $file['version'], array_keys( $file ) ), 'the file' );
opf_eq( 0, preg_match( '/(owner|cc|bcc|reply|route)@example|sk-secret|"page_id":5|translation_sources":\{"/', $text ), 'no addresses, keys or page numbers' );
opf_eq( array( '{site:email}' ), $file['form']['notifications'][0]['to'], 'placeholders stay' );
opf_eq( array( array( 'to' => '{field:email}', 'when' => null ) ), $file['form']['notifications'][0]['routes'], 'a route without an address goes' );
$full = opf_rest( 'GET', "/admin/forms/$sent/export?addresses=1" )[1];
$_GET = array();
$request = new WP_REST_Request( 'GET', "/openforms/v1/admin/forms/$sent/export" );
$request->set_query_params( array( 'addresses' => '1' ) );
$full = json_decode( wp_json_encode( rest_do_request( $request )->get_data() ), true );
opf_eq( array( '{site:email}', 'owner@example.test' ), $full['form']['notifications'][0]['to'], 'addresses when ticked' );
opf_ok( false === strpos( wp_json_encode( $full ), 'sk-secret' ), 'keys never' );

// Import, also of a hostile file.
$import = static function ( $content, $addresses = false ) use ( &$posts ) {
	list( $status, $got ) = opf_rest(
		'POST',
		'/admin/forms/import',
		array(
			'content'   => is_string( $content ) ? $content : wp_json_encode( $content ),
			'addresses' => $addresses,
		)
	);
	if ( isset( $got['id'] ) ) {
		$GLOBALS['opf_test']['forms'][] = $got['id'];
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
opf_eq( 200, $status, 'imported' );
$made = Forms::get( $got['id'] );
opf_eq( array( 'draft', 0 ), array( $made['status'], $made['version'] ), 'a draft, never published' );
$stored = wp_json_encode( $made['doc'] );
opf_eq( 0, preg_match( '/<script|onerror|<iframe|theirs|owner@|bcc@|reply@|route@|created_by/', $stored ), 'markup, integrations and addresses left out' );
opf_eq( 0, $made['doc']['confirmations'][0]['page_id'], 'a page of another site is not kept' );
$codes = array_column( $got['left_out'], 'code' );
sort( $codes );
opf_eq( array( 'integrations', 'page_redirect', 'recipients', 'unknown_keys', 'unknown_type', 'url_redirect' ), $codes, 'and each is reported' );
opf_ok( false !== strpos( wp_json_encode( $got['left_out'], JSON_UNESCAPED_SLASHES ), 'elsewhere.example.test' ), 'the address visitors are sent to is named' );
opf_ok( false !== strpos( wp_json_encode( $got['left_out'] ), 'owner@example.test' ), 'as are the recipients left out' );
list( $status, $got ) = $import( $full, true );
opf_ok( in_array( 'owner@example.test', Forms::get( $got['id'] )['doc']['notifications'][0]['to'], true ), 'addresses when asked' );
opf_ok( in_array( 'recipients_kept', array_column( $got['left_out'], 'code' ), true ), 'and said' );

// CSS of a file can hide a consent: only whoever may write CSS keeps it, and only when asked.
$styled  = array( 'openforms' => 1, 'form' => array( 'title' => "CSS $run", 'fields' => array( array( 'key' => 'ok', 'type' => 'terms', 'label' => 'I agree' ) ), 'settings' => array( 'css' => array( 'code' => '.opf-consent{display:none}' ) ) ) );
$css_of  = static function ( $keep ) use ( $styled ) {
	list( $status, $got ) = opf_rest( 'POST', '/admin/forms/import', array( 'content' => wp_json_encode( $styled ), 'css' => $keep ) );
	if ( 200 !== $status ) {
		return array( $status );
	}
	$GLOBALS['opf_test']['forms'][] = $got['id'];
	return array( Forms::get( $got['id'] )['doc']['settings']['css']['code'], array_column( $got['left_out'], 'code' ) );
};
$no_html = static function ( $caps ) {
	return array_diff_key( $caps, array( 'unfiltered_html' => 1 ) );
};
opf_eq( array( '', array( 'css' ) ), $css_of( false ), 'the CSS of a file is left out and named' );
if ( current_user_can( 'unfiltered_html' ) ) {
	opf_eq( array( '.opf-consent{display:none}', array( 'css_kept' ) ), $css_of( true ), 'kept on purpose, and said' );
}
add_filter( 'user_has_cap', $no_html );
opf_eq( array( '', array( 'css' ) ), $css_of( true ), 'not by who may not write CSS' );
remove_filter( 'user_has_cap', $no_html );

$count = Forms::total();
foreach ( array(
	'not json'    => '{"openforms":1,',
	'another'     => array( 'form' => array() ),
	'newer'       => array( 'openforms' => 2, 'form' => array( 'title' => 'x' ) ),
	'no form'     => array( 'openforms' => 1, 'form' => 'x' ),
	'too deep'    => '{"openforms":1,"form":{"fields":' . str_repeat( '[', 100 ) . str_repeat( ']', 100 ) . '}}',
	'too large'   => '{"openforms":1,"form":{"title":"' . str_repeat( 'a', 1100000 ) . '"}}',
	'many fields' => array( 'openforms' => 1, 'form' => array( 'fields' => array_fill( 0, 501, array( 'type' => 'text' ) ) ) ),
	'many choices' => array( 'openforms' => 1, 'form' => array( 'fields' => array( array( 'type' => 'select', 'options' => array_fill( 0, 5001, array( 'label' => 'x' ) ) ) ) ) ),
) as $name => $content ) {
	$status = $import( $content )[0];
	opf_ok( $status >= 400 && $status < 500, "refused: $name ($status)" );
}
opf_eq( $count, Forms::total(), 'nothing was made of them' );
opf_eq( 400, opf_rest( 'POST', '/admin/forms/import', array( 'content' => array( 'x' ) ) )[0], 'content is text' );
wp_set_current_user( $other );
opf_eq( array( 403, 403 ), array( opf_rest( 'GET', "/admin/forms/$sent/export" )[0], $import( $full )[0] ), 'both need to manage forms' );

// Roles.
opf_eq( array( 403, 403 ), array( opf_rest( 'GET', '/admin/roles' )[0], opf_rest( 'PUT', '/admin/roles', array( 'roles' => array( 'subscriber' => array( 'manage' => true ) ) ) )[0] ), 'only who manages settings' );
get_userdata( $other )->add_cap( 'opf_manage_forms' );
wp_set_current_user( 0 );
wp_set_current_user( $other );
opf_eq( 403, opf_rest( 'PUT', '/admin/roles', array( 'roles' => array( $role => array( 'read' => true ) ) ) )[0], 'managing forms does not give rights' );
wp_set_current_user( $admin );
list( $status, $got ) = opf_rest( 'GET', '/admin/roles' );
$rows = array_column( $got['roles'], null, 'slug' );
opf_eq( array( 200, true, true, false, false ), array( $status, $rows['administrator']['locked'], $rows['administrator']['manage'], $rows[ $role ]['manage'], $rows[ $role ]['locked'] ), 'who may' );
$got  = opf_rest(
	'PUT',
	'/admin/roles',
	array(
		'roles' => array(
			$role           => array( 'manage' => true, 'translate' => '1', 'settings' => true, 'opf_manage_settings' => true ),
			'administrator' => array( 'manage' => false, 'read' => false ),
			'no_such_role'  => array( 'manage' => true ),
			0               => array( 'manage' => true ),
		),
	)
)[1];
$caps = get_role( $role )->capabilities;
opf_eq( array( true, false, true, false ), array( ! empty( $caps['opf_manage_forms'] ), ! empty( $caps['opf_read_entries'] ), ! empty( $caps['opf_translate_forms'] ), ! empty( $caps['opf_manage_settings'] ) ), 'given what was asked, never the settings' );
opf_ok( get_role( 'administrator' )->has_cap( 'opf_manage_forms' ) && get_role( 'administrator' )->has_cap( 'opf_read_entries' ) && ! get_role( 'no_such_role' ), 'administrators keep everything, no role is made' );
opf_rest( 'PUT', '/admin/roles', array( 'roles' => array( $role => array( 'manage' => false ) ) ) );
opf_eq( array( false, true ), array( get_role( $role )->has_cap( 'opf_manage_forms' ), get_role( $role )->has_cap( 'opf_translate_forms' ) ), 'what is not named stays' );
opf_eq( 400, opf_rest( 'PUT', '/admin/roles', array( 'roles' => 'x' ) )[0], 'nonsense' );

// Whoever manages the settings gives only what they have, and only when they may change roles.
$with   = static function ( array $more, array $less = array() ) {
	return static function ( $caps ) use ( $more, $less ) {
		return array_diff_key( array_merge( $caps, array_fill_keys( $more, true ) ), array_flip( $less ) );
	};
};
$give   = static function ( array $rights ) use ( $role ) {
	return opf_rest( 'PUT', '/admin/roles', array( 'roles' => array( $role => $rights ) ) )[0];
};
$filter = $with( array( 'opf_manage_settings' ), array( 'promote_users' ) );
add_filter( 'user_has_cap', $filter );
opf_eq( array( 403, false ), array( $give( array( 'read' => true ) ), get_role( $role )->has_cap( 'opf_read_entries' ) ), 'without the right to change roles' );
opf_eq( false, opf_rest( 'GET', '/admin/roles' )[1]['may']['change'], 'and the panel is told' );
remove_filter( 'user_has_cap', $filter );
if ( ! is_multisite() ) {
	$filter = $with( array(), array( 'opf_read_entries' ) );
	add_filter( 'user_has_cap', $filter );
	opf_eq( array( 403, false, false ), array( $give( array( 'manage' => true, 'read' => true ) ), get_role( $role )->has_cap( 'opf_read_entries' ), get_role( $role )->has_cap( 'opf_manage_forms' ) ), 'a right one does not have is not given, and nothing else is saved' );
	opf_eq( array( 200, true ), array( $give( array( 'manage' => true ) ), get_role( $role )->has_cap( 'opf_manage_forms' ) ), 'one that is had is' );
	remove_filter( 'user_has_cap', $filter );
}
remove_role( $role );
opf_eq( 200, opf_rest( 'PUT', '/admin/roles', array( 'roles' => array( $role => array( 'manage' => true ) ) ) )[0], 'a role that is gone is passed over' );
opf_ok( ! get_role( $role ), 'and not made again' );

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
$found   = array_column( opf_rest( 'GET', '/admin/pages' )[1]['items'], 'id' );
opf_ok( in_array( $blocks, $found, true ) && in_array( $classic, $found, true ), 'pages and posts' );
$request = new WP_REST_Request( 'GET', '/openforms/v1/admin/pages' );
$request->set_query_params( array( 'search' => "Classic $run" ) );
opf_eq( array( $classic ), array_column( rest_do_request( $request )->get_data()['items'], 'id' ), 'search' );
$place = static function ( $form, $post ) {
	$request = new WP_REST_Request( 'GET', "/openforms/v1/admin/forms/$form/place" );
	$request->set_query_params( array( 'post' => (string) $post ) );
	$response = rest_do_request( $request );
	return array( $response->get_status(), $response->get_data() );
};
list( $status, $got ) = $place( $id, $blocks );
opf_eq( array( 200, 'block' ), array( $status, $got['editor'] ), 'a block page' );
opf_ok( false !== strpos( $got['url'], "openforms_insert=$id" ) && false !== strpos( $got['url'], 'post=' . $blocks ), 'opens the editor' );
list( $status, $got ) = $place( $id, $classic );
opf_eq( array( 200, 'shortcode', "[openforms id=\"$id\"]" ), array( $status, $got['editor'], $got['shortcode'] ), 'another page gets the shortcode' );
opf_eq( 'plain <b>text</b>', get_post( $classic )->post_content, 'nothing is changed' );
get_userdata( $author )->add_cap( 'opf_manage_forms' );
wp_set_current_user( $author );
$found = array_column( opf_rest( 'GET', '/admin/pages' )[1]['items'], 'id' );
opf_ok( ! array_intersect( array( $blocks, $classic ), $found ), 'only what the person may edit' );
opf_eq( array( 404, 404 ), array( $place( $id, $blocks )[0], $place( $id, 999999999 )[0] ), 'and nothing else is told' );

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
add_filter( 'openforms_form_notices', $notes, 10, 3 );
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
$got  = $only( opf_rest( 'GET', "/admin/forms/$id" )[1]['issues'] );
opf_eq( 20, count( $got ), 'twenty at most' );
opf_eq(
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
opf_eq( 5, count( array_keys( array_column( $got, 'plugin' ), 'Links', true ) ), 'five of one plugin' );
opf_eq( 1, count( array_column( $got, 'url' ) ), 'only addresses of the panel' );
opf_eq( array( "Manage $run", $id ), end( $seen ), 'the listener gets the document and the form' );
$doc_now = Forms::get( $id )['doc'];
opf_eq( 20, count( $only( opf_rest( 'POST', '/admin/forms/check', array( 'doc' => $doc_now, 'id' => $id ) )[1]['issues'] ) ), 'on a check too' );
opf_eq( $id, end( $seen )[1], 'with the id that was sent' );
opf_rest( 'POST', '/admin/forms/check', array( 'doc' => $doc_now ) );
opf_eq( 0, end( $seen )[1], 'or none' );
opf_eq( 200, opf_rest( 'POST', "/admin/forms/$id/publish" )[0], 'advice never stops publishing' );
$seen = array();
opf_ok( Forms::publish( $id ) > 0 && ! $seen, 'the writing itself asks nobody' );
if ( function_exists( 'wp_get_ability' ) && wp_get_ability( 'openforms/check-form' ) ) {
	$answer = wp_get_ability( 'openforms/check-form' )->execute( array( 'id' => $id ) );
	opf_ok( ! is_wp_error( $answer ) && $answer['can_publish'] && 20 === count( $only( $answer['issues'] ) ), 'assistants get them: ' . ( is_wp_error( $answer ) ? $answer->get_error_message() : '' ) );
}
remove_filter( 'openforms_form_notices', $notes );
$broken = static function () {
	throw new \Error( 'listener' );
};
add_filter( 'openforms_form_notices', $broken );
list( $status, $body ) = opf_rest( 'GET', "/admin/forms/$id" );
opf_eq( array( 200, array() ), array( $status, $only( $body['issues'] ) ), 'a listener that throws costs nothing' );
remove_filter( 'openforms_form_notices', $broken );

// The link in the list of plugins.
wp_set_current_user( $admin );
$links = apply_filters( 'plugin_action_links_' . plugin_basename( OPENFORMS_FILE ), array() );
opf_ok( false !== strpos( implode( $links ), 'page=openforms' ), 'link to the forms' );

wp_set_current_user( 0 );
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( $posts as $post_id ) {
	wp_delete_post( $post_id, true );
}
foreach ( $users as $user_id ) {
	wp_delete_user( $user_id );
}
remove_role( $role );

opf_done();
