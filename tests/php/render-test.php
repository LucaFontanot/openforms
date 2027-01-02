<?php
/**
 * The public HTML: escaping, attributes, what travels to the page, templates, availability.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Renderer;
use Liberonda\Forms\Forms;

wp_set_current_user( 0 );

/** Parses a piece of page. */
function liberonda_forms_dom( $html ) {
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
	libxml_clear_errors();
	return new DOMXPath( $dom );
}

$evil  = '"><img src=x onerror=alert(1)>';
$doc   = array(
	'title'         => 'Render ' . $evil,
	'settings'      => array( 'submit' => 'Go ' . $evil ),
	'fields'        => array(
		array(
			'type'        => 'text',
			'key'         => 'who',
			'label'       => 'Name ' . $evil,
			'placeholder' => 'P ' . $evil,
			'default'     => 'D ' . $evil,
			'help'        => 'Help <em>here</em><script>alert(2)</script>',
			'required'    => true,
		),
		array(
			'type'    => 'radio',
			'key'     => 'kind',
			'label'   => 'Kind',
			'options' => array(
				array(
					'value' => 'a',
					'label' => 'A ' . $evil,
				),
				array(
					'value' => 'b',
					'label' => 'B',
				),
			),
		),
		array(
			'type'  => 'section',
			'key'   => 'sec',
			'label' => 'Section ' . $evil,
		),
		array(
			'type'     => 'text',
			'key'      => 'firm',
			'label'    => 'Firm',
			'required' => true,
			'logic'    => array(
				array(
					'action' => 'show',
					'when'   => array(
						'match' => 'all',
						'rules' => array(
							array(
								'field' => 'kind',
								'op'    => 'is',
								'value' => 'b',
							),
						),
					),
				),
			),
		),
		array(
			'type'  => 'address',
			'key'   => 'addr',
			'label' => 'Address',
		),
		array(
			'type'  => 'password',
			'key'   => 'secret',
			'label' => 'Secret',
		),
	),
	'notifications' => array(
		array(
			'name'    => 'Hidden name',
			'to'      => array( 'private-recipient@example.test' ),
			'subject' => 'private-subject',
			'message' => 'private-body',
		),
	),
	'confirmations' => array( array( 'message' => 'private-confirmation' ) ),
);
$id    = liberonda_forms_make( $doc, true );
$field = Forms::published( $id )['fields'];

// What a copy posts tells the line that asked for it: the same here, whichever line that is.
$still = static function ( $html ) {
	return preg_replace( '/(name="liberonda_forms_instance" value=")[^"]*/', '$1', $html );
};
Renderer::reset();
$html = Renderer::form( $id );
$x    = liberonda_forms_dom( $html );

liberonda_forms_eq( 0, $x->query( '//img' )->length, 'no element comes out of owner text' );
liberonda_forms_eq( 0, $x->query( '//script[not(@type="application/json")]' )->length, 'no script comes out of owner text' );
liberonda_forms_eq( 1, $x->query( '//em' )->length, 'help keeps its HTML' );
liberonda_forms_ok( false !== strpos( $x->query( '//label[@for="lbf-' . $id . '-who"]' )->item( 0 )->textContent, $evil ), 'the label keeps what was typed' );
$who = $x->query( '//input[@name="liberonda_forms[who]"]' )->item( 0 );
liberonda_forms_eq( 'D ' . $evil, $who->getAttribute( 'value' ), 'default as typed' );
liberonda_forms_eq( 'P ' . $evil, $who->getAttribute( 'placeholder' ), 'placeholder as typed' );
liberonda_forms_ok( $who->hasAttribute( 'required' ), 'a required field is required' );
liberonda_forms_ok( ! $x->query( '//input[@name="liberonda_forms[firm]"]' )->item( 0 )->hasAttribute( 'required' ), 'a conditional field is left to the server' );
liberonda_forms_eq( 'lbf-' . $id, $x->query( '//form' )->item( 0 )->getAttribute( 'id' ), 'form id' );
liberonda_forms_eq( '#lbf-' . $id . '-lbf-messages', $x->query( '//form' )->item( 0 )->getAttribute( 'action' ), 'action is the same for everyone' );
liberonda_forms_ok( ! $x->query( '//form' )->item( 0 )->hasAttribute( 'novalidate' ), 'novalidate is left to the script' );

$loose = array();
foreach ( $x->query( '//input|//select|//textarea|//button' ) as $control ) {
	if ( 'lbf-' . $id !== $control->getAttribute( 'form' ) ) {
		$loose[] = $control->getAttribute( 'name' );
	}
}
liberonda_forms_eq( array(), $loose, 'every control names its form' );

$trap = $x->query( '//p[contains(@class,"lbf-trap")]//input' )->item( 0 );
liberonda_forms_ok( $trap && '-1' === $trap->getAttribute( 'tabindex' ) && 'off' === $trap->getAttribute( 'autocomplete' ), 'trap is out of reach' );
foreach ( array( 'liberonda_forms_form', 'liberonda_forms_lang', 'liberonda_forms_source' ) as $name ) {
	liberonda_forms_eq( 1, $x->query( '//input[@type="hidden"][@name="' . $name . '"]' )->length, $name );
}
liberonda_forms_eq( 0, $x->query( '//input[@name="_wpnonce"]' )->length, 'no nonce in a cacheable page' );
Renderer::reset();
liberonda_forms_eq( $still( $html ), $still( Renderer::form( $id ) ), 'the HTML is identical every time' );

$json = $x->query( '//script[@type="application/json"]' )->item( 0 )->textContent;
liberonda_forms_ok( is_array( json_decode( $json, true ) ), 'page data is JSON' );
foreach ( array( 'private-recipient', 'private-subject', 'private-body', 'private-confirmation', 'Hidden name', 'notifications', 'threshold', 'confirmations' ) as $word ) {
	liberonda_forms_ok( false === strpos( $html, $word ), 'the page does not carry ' . $word );
}
$data = json_decode( $json, true );
liberonda_forms_eq( array( 'fields', 'id', 'lang', 'logic', 'options', 'pages', 'rest', 'texts' ), array_values( array_intersect( array( 'fields', 'id', 'lang', 'logic', 'options', 'pages', 'rest', 'texts' ), array_keys( $data ) ) ), 'the keys of the contract' );
liberonda_forms_ok( ! empty( $data['texts']['fields']['addr']['parts']['line1'] ), 'composed fields have a message for each part' );

// Two copies, then parts.
Renderer::reset();
$two = Renderer::form( $id ) . Renderer::form( $id );
$ids = array();
foreach ( liberonda_forms_dom( $two )->query( '//*[@id]' ) as $node ) {
	$ids[] = $node->getAttribute( 'id' );
}
liberonda_forms_eq( count( $ids ), count( array_unique( $ids ) ), 'two copies share no id' );
liberonda_forms_ok( false !== strpos( $two, 'id="lbf-' . $id . '-2"' ), 'the second copy' );

Renderer::reset();
$parts = Renderer::part( $id, 'field', array( 'field' => 'who' ) );
liberonda_forms_ok( false !== strpos( $parts, 'data-lbf-form="lbf-' . $id . '"' ) && false === strpos( $parts, '<form' ), 'a part alone has no form tag' );
liberonda_forms_eq( '', Renderer::part( $id, 'field', array( 'field' => 'who' ) ), 'a field prints once' );
ob_start();
Renderer::footer();
$footer = ob_get_clean();
liberonda_forms_ok( false !== strpos( $footer, '<form id="lbf-' . $id . '"' ) && false !== strpos( $footer, 'liberonda_forms_form' ), 'the footer brings the form' );
liberonda_forms_eq( '', Renderer::part( $id, 'nothing' ), 'unknown part' );
Renderer::reset();
liberonda_forms_eq( '<p>kept</p>', Renderer::part( $id, 'condition', array( 'content' => '<p>kept</p>' ) ), 'content without a rule stays' );
liberonda_forms_ok(
	false !== strpos(
		Renderer::part(
			$id,
			'condition',
			array(
				'content' => '<p>kept</p>',
				'when'    => $doc['fields'][3]['logic'][0]['when'],
			)
		),
		'data-lbf-when'
	),
	'content with a rule carries it'
);
liberonda_forms_ok( false !== strpos( do_shortcode( '[liberonda_forms_part form="' . $id . '" part="submit"]' ), 'type="submit"' ), 'shortcode part' );
Renderer::reset();
liberonda_forms_ok( false !== strpos( do_shortcode( '[liberonda_forms id="' . $id . '"]' ), 'id="lbf-' . $id . '"' ), 'shortcode form' );
Renderer::reset();
liberonda_forms_ok( false !== strpos( do_blocks( '<!-- wp:liberonda-forms/form {"formId":' . $id . ',"design":{"preset":"soft","accent":"#aa0000"}} /-->' ), 'lbf-p-soft' ), 'block with a design' );

// What a visitor sent comes back escaped, and a password does not come back.
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST                     = wp_slash(
	array(
		'liberonda_forms_form'     => (string) $id,
		'liberonda_forms_instance' => 'lbf-' . $id,
		'liberonda_forms'          => array(
			'who'    => '',
			'kind'   => 'b',
			'firm'   => 'F ' . $evil,
			'secret' => 'hunter2hunter2',
		),
	)
);
Liberonda\Forms\Submission::handle_post();
Renderer::reset();
$back = Renderer::form( $id );
$x    = liberonda_forms_dom( $back );
liberonda_forms_eq( 0, $x->query( '//img' )->length, 'no element comes out of visitor text' );
liberonda_forms_eq( 'F ' . $evil, $x->query( '//input[@name="liberonda_forms[firm]"]' )->item( 0 )->getAttribute( 'value' ), 'what was typed stays' );
liberonda_forms_ok( false === strpos( $back, 'hunter2' ), 'a password is not written back' );
liberonda_forms_eq( 'true', $x->query( '//input[@name="liberonda_forms[who]"]' )->item( 0 )->getAttribute( 'aria-invalid' ), 'the wrong field is marked' );
liberonda_forms_ok( $x->query( '//*[contains(@class,"lbf-summary-errors")]//a[@href="#lbf-' . $id . '-who"]' )->length > 0, 'the summary links to the field' );
liberonda_forms_ok( false !== strpos( $x->query( '//input[@name="liberonda_forms[who]"]' )->item( 0 )->getAttribute( 'aria-describedby' ), '-who-error' ), 'the message is tied to the field' );
$_SERVER['REQUEST_METHOD'] = 'GET';
$_POST                     = array();

// A theme or a filter can give its own template.
$own = wp_tempnam( 'lbf-template' );
file_put_contents( $own, '<?php echo "<div class=\"own-field\">" . $data["control"] . "</div>";' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
$swap = static function ( $file, $name ) use ( $own ) {
	return 'field' === $name ? $own : $file;
};
add_filter( 'liberonda_forms_template', $swap, 10, 2 );
Renderer::reset();
liberonda_forms_ok( false !== strpos( Renderer::form( $id ), 'own-field' ), 'template override' );
remove_filter( 'liberonda_forms_template', $swap, 10 );
wp_delete_file( $own );

// Drafts and closed forms.
$draft = liberonda_forms_make( $doc );
Renderer::reset();
liberonda_forms_eq( '', Renderer::form( $draft ), 'a draft shows nothing to visitors' );
wp_set_current_user( 1 );
liberonda_forms_ok( false !== strpos( Renderer::form( $draft ), 'not published' ), 'whoever can edit is told' );
wp_set_current_user( 0 );
$closed = liberonda_forms_make(
	array(
		'title'    => 'Closed',
		'fields'   => array( $doc['fields'][0] ),
		'settings' => array(
			'limit' => array(
				'until'   => '2001-01-01',
				'message' => 'Come <b>back</b>',
			),
		),
	),
	true
);
Renderer::reset();
$shut = Renderer::form( $closed );
liberonda_forms_ok( false !== strpos( $shut, 'Come <b>back</b>' ) && false === strpos( $shut, '<input' ), 'a closed form says why' );
$later = liberonda_forms_make(
	array(
		'title'    => 'Later',
		'fields'   => array( $doc['fields'][0] ),
		'settings' => array( 'limit' => array( 'from' => '2999-01-01' ) ),
	),
	true
);
Renderer::reset();
liberonda_forms_ok( false !== strpos( Renderer::form( $later ), 'lbf-notice' ), 'a form that opens later says so' );
liberonda_forms_eq( '', Renderer::form( 999999 ), 'no such form' );

// Nothing a form prints is run as a shortcode, whoever wrote it.
$GLOBALS['liberonda_forms_ran'] = 0;
add_shortcode(
	'liberonda_forms_probe',
	static function () {
		++$GLOBALS['liberonda_forms_ran'];
		return 'PROBE-RAN';
	}
);
$code = '[liberonda_forms_probe] [audio src=http://evil.example/a.mp3] [caption width="10"]c[/caption]';
liberonda_forms_ok( false !== strpos( do_shortcode( '<p>' . $code . '</p>' ), 'PROBE-RAN' ), 'the shortcodes of this test do run when nothing stops them' );
$GLOBALS['liberonda_forms_ran'] = 0;

$trap_doc = array(
	'title'         => 'T ' . $code,
	'settings'      => array(
		'submit' => 'S ' . $code,
		'copy'   => array( 'mode' => 'never' ),
	),
	'fields'        => array(
		array(
			'type'        => 'text',
			'key'         => 'who',
			'label'       => 'L ' . $code,
			'placeholder' => 'P ' . $code,
			'default'     => 'D ' . $code,
			'help'        => 'H ' . $code,
			'required'    => true,
		),
		array(
			'type'    => 'select',
			'key'     => 'pick',
			'label'   => 'Pick',
			'options' => array(
				array(
					'value' => 'a',
					'label' => 'O ' . $code,
				),
			),
		),
		array(
			'type'  => 'section',
			'key'   => 'sec',
			'label' => 'Sec ' . $code,
			'help'  => $code,
		),
		array(
			'type'  => 'address',
			'key'   => 'addr',
			'label' => 'Address',
		),
	),
	'confirmations' => array( array( 'message' => 'Done ' . $code . ' {field:who}' ) ),
);
$trap     = liberonda_forms_make( $trap_doc, true );
$who_id   = Forms::published( $trap )['fields'][0]['id'];
$when     = array(
	'match' => 'all',
	'rules' => array(
		array(
			'field' => 'who',
			'op'    => 'is',
			'value' => $code,
		),
	),
);
$block    = static function ( $name, $attrs ) {
	return '<!-- wp:liberonda-forms/' . $name . ' ' . wp_json_encode( $attrs, JSON_HEX_TAG | JSON_HEX_AMP ) . ' /-->';
};
$parts    = $block( 'messages', array( 'formId' => $trap ) )
	. $block(
		'field',
		array(
			'formId'  => $trap,
			'fieldId' => $who_id,
		)
	)
	. '[liberonda_forms_part form="' . $trap . '" part="field" key="pick"]'
	. $block( 'section', array( 'formId' => $trap, 'fieldId' => Forms::published( $trap )['fields'][2]['id'] ) )
	. $block( 'summary', array( 'formId' => $trap ) )
	. '<!-- wp:liberonda-forms/condition ' . wp_json_encode( array( 'formId' => $trap, 'when' => $when ), JSON_HEX_TAG | JSON_HEX_AMP ) . ' --><!-- wp:paragraph --><p>Author [liberonda_forms_probe]</p><!-- /wp:paragraph --><!-- /wp:liberonda-forms/condition -->'
	. $block( 'submit', array( 'formId' => $trap ) );
$ways     = array(
	'block'     => $block( 'form', array( 'formId' => $trap ) ),
	'shortcode' => '[liberonda_forms id="' . $trap . '"]',
	'parts'     => $parts,
);
$names_ok = static function ( $html ) {
	return 1 === liberonda_forms_dom( $html )->query( '//input[@name="liberonda_forms[addr][city]"]' )->length;
};
$check    = static function ( $way, $html, $authored = 0 ) {
	// A block theme runs shortcodes over the whole page once more.
	$again = do_shortcode( $html );
	liberonda_forms_eq( $authored, $GLOBALS['liberonda_forms_ran'], $way . ': only what the author wrote runs' );
	liberonda_forms_ok( false === strpos( $again, '<audio' ) && false === strpos( $again, 'wp-caption' ), $way . ': no core shortcode ran' );
	$GLOBALS['liberonda_forms_ran'] = 0;
};
foreach ( $ways as $way => $markup ) {
	Renderer::reset();
	$out = apply_filters( 'the_content', $markup );
	ob_start();
	Renderer::footer();
	$out .= ob_get_clean();
	// The author's own paragraph inside the condition is theirs, and runs.
	$check( $way, $out, 'parts' === $way ? 1 : 0 );
}
Renderer::reset();
$out  = Renderer::form( $trap );
$x    = liberonda_forms_dom( $out );
$data = json_decode( $x->query( '//script[@type="application/json"]' )->item( 0 )->textContent, true );
liberonda_forms_eq( 'L ' . $code, $data['texts']['fields']['who']['label'], 'the page data reads back as typed' );
liberonda_forms_eq( 'D ' . $code, $x->query( '//input[@name="liberonda_forms[who]"]' )->item( 0 )->getAttribute( 'value' ), 'the default reads back as typed' );
liberonda_forms_ok( $names_ok( $out ), 'names of composed fields read back with their brackets' );
liberonda_forms_eq( 0, preg_match( '/' . get_shortcode_regex() . '/', $out ), 'no registered shortcode can be read in the HTML' );

// Widgets of Elementor, with a stand-in for its classes.
// With the real Elementor the widgets need its data; they are tried in its editor instead.
if ( ! did_action( 'elementor/loaded' ) ) {
	if ( ! class_exists( 'Elementor\Widget_Base' ) ) {
		eval( 'namespace Elementor; class Widget_Base { public $lbf = array(); public function get_settings_for_display( $k = null ) { return null === $k ? $this->lbf : $this->lbf[ $k ]; } }' ); // phpcs:ignore Squiz.PHP.Eval
	}
	foreach ( array(
		'Liberonda\Forms\Compat\Elementor_Form' => array( 'form_id' => $trap ),
		'Liberonda\Forms\Compat\Elementor_Part' => array(
			'form_id' => $trap,
			'part'    => 'field',
			'key'     => 'who',
		),
	) as $class => $settings ) {
		Renderer::reset();
		$widget      = new $class();
		$widget->lbf = $settings;
		$render      = new ReflectionMethod( $class, 'render' );
		$render->setAccessible( true );
		ob_start();
		$render->invoke( $widget );
		$check( $class, ob_get_clean() );
	}
}

// The title through a block binding.
$bound = '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"liberonda-forms/form","args":{"formId":' . $trap . ',"key":"title"}}}}} --><p>x</p><!-- /wp:paragraph -->';
$out   = apply_filters( 'the_content', $bound );
// WordPress writes the entity its own way here; either is read as text by the next pass.
liberonda_forms_ok( 1 === preg_match( '/T &#0?91;liberonda_forms_probe/', $out ), 'the bound title is printed' );
$check( 'binding', $out );

// What a visitor sent, back in the fields.
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST                     = wp_slash(
	array(
		'liberonda_forms_form'     => (string) $trap,
		'liberonda_forms_instance' => 'lbf-' . $trap,
		'liberonda_forms'          => array(
			'who'  => 'V ' . $code,
			'addr' => array(
				'country' => 'IT',
				'city'    => $code,
			),
		),
	)
);
Liberonda\Forms\Submission::handle_post();
Renderer::reset();
$out = apply_filters( 'the_content', $ways['block'] );
liberonda_forms_eq( 'V ' . $code, liberonda_forms_dom( $out )->query( '//input[@name="liberonda_forms[who]"]' )->item( 0 )->getAttribute( 'value' ), 'the visitor reads back what was typed' );
$check( 'values', $out );
$_SERVER['REQUEST_METHOD'] = 'GET';
$_POST                     = array();

// And in the confirmation, reached by the signed link.
$sent = Liberonda\Forms\Submission::process(
	$trap,
	array( 'liberonda_forms' => array( 'who' => 'W ' . $code ) ),
	array(
		'js' => false,
		'ip' => '203.0.113.9',
	)
);
liberonda_forms_eq( 'ok', $sent['status'], 'the answer is accepted' );
$results = new ReflectionProperty( 'Liberonda\Forms\Submission_Page', 'results' );
$results->setAccessible( true );
$results->setValue( null, array() );
$_GET['liberonda_forms_done'] = Liberonda\Forms\Settings::sign(
	'done',
	array(
		'f' => $trap,
		'c' => $sent['_confirmation'],
		'e' => $sent['_entry'],
		'k' => '',
	),
	60
);
foreach ( $ways as $way => $markup ) {
	Renderer::reset();
	$out = apply_filters( 'the_content', $markup );
	liberonda_forms_ok( false !== strpos( $out, 'W &#091;liberonda_forms_probe' ), $way . ': the confirmation shows what was typed' );
	$check( $way . ' confirmation', $out, 'parts' === $way ? 1 : 0 );
}
unset( $_GET['liberonda_forms_done'] );

// The message of a closed form.
$shut_code = liberonda_forms_make(
	array(
		'title'    => 'Shut',
		'fields'   => array( $trap_doc['fields'][0] ),
		'settings' => array(
			'limit' => array(
				'until'   => '2001-01-01',
				'message' => 'Over ' . $code,
			),
		),
	),
	true
);
Renderer::reset();
$check( 'closed', apply_filters( 'the_content', '[liberonda_forms id="' . $shut_code . '"]' ) );
remove_shortcode( 'liberonda_forms_probe' );

// Who writes posts but does not manage forms is told only what is public.
$secret = liberonda_forms_make(
	array(
		'title'  => 'Zqxdraft draft',
		'fields' => array(
			array(
				'type'    => 'radio',
				'key'     => 'plan',
				'label'   => 'Zqxplan plan',
				'options' => array(
					array(
						'value' => 'zqxhush',
						'label' => 'Zqxhush',
					),
				),
			),
		),
	),
	false
);
$changed = liberonda_forms_make(
	array(
		'title'  => 'Public title',
		'fields' => array(
			array(
				'type'  => 'text',
				'key'   => 'a',
				'label' => 'Public label',
			),
		),
	),
	true
);
$draft   = Forms::get( $changed );
$next    = $draft['doc'];
$next['title']              = 'Zqxdraft new title';
$next['fields'][0]['label'] = 'Zqxdraft new label';
Forms::save( $changed, $next );
$writer = wp_insert_user(
	array(
		'user_login' => 'liberonda_forms_writer_' . wp_rand(),
		'user_pass'  => wp_generate_password(),
		'role'       => 'contributor',
	)
);
wp_set_current_user( $writer );
$told = wp_json_encode( Liberonda\Forms\Blocks::forms() );
liberonda_forms_ok( false === strpos( $told, 'Zqxdraft' ) && false === strpos( $told, 'Zqxplan' ) && false === strpos( $told, 'zqxhush' ), 'contributor: no draft and no unpublished change in the editor data' );
liberonda_forms_ok( false !== strpos( $told, 'Public label' ), 'contributor: the published forms are there' );
foreach ( array( 'liberonda-forms/form', 'liberonda-forms/field', 'liberonda-forms/step', 'liberonda-forms/summary' ) as $name ) {
	foreach ( array( $secret, $changed ) as $one ) {
		$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/' . $name );
		$request->set_query_params(
			array(
				'context'    => 'edit',
				'attributes' => array( 'formId' => $one ),
			)
		);
		$_GET['context'] = 'edit';
		$answer          = wp_json_encode( rest_do_request( $request )->get_data() );
		unset( $_GET['context'] );
		liberonda_forms_ok( false === strpos( $answer, 'Zqxdraft' ) && false === strpos( $answer, 'Zqxplan' ) && false === strpos( $answer, 'zqxhush' ), 'contributor: ' . $name . ' drawn for the editor says nothing unpublished' );
	}
}
liberonda_forms_ok( null === Liberonda\Forms\Bindings::value( array( 'formId' => $secret ) ), 'contributor: no bound value of a draft' );
liberonda_forms_ok( 403 === rest_do_request( new WP_REST_Request( 'GET', '/liberonda-forms/v1/admin/forms' ) )->get_status(), 'contributor: no list of forms over REST' );
wp_set_current_user( 1 );
$told = wp_json_encode( Liberonda\Forms\Blocks::forms() );
liberonda_forms_ok( false !== strpos( $told, 'Zqxdraft draft' ) && false !== strpos( $told, 'Zqxdraft new label' ), 'manager: drafts and changes are in the editor data' );
wp_set_current_user( 0 );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $writer );

// A condition block names fields by id; the page gets keys, and old content with keys still works.
$cond_id = (int) liberonda_forms_make(
	array(
		'title'  => 'Cond',
		'fields' => array(
			array(
				'type'  => 'text',
				'key'   => 'one',
				'label' => 'One',
			),
		),
	),
	true
);
$one     = Forms::published( $cond_id )['fields'][0]['id'];
foreach ( array( $one, 'one' ) as $named ) {
	Renderer::reset();
	$out = Renderer::part(
		$cond_id,
		'condition',
		array(
			'when' => array(
				'match' => 'all',
				'rules' => array(
					array(
						'match' => 'any',
						'rules' => array(
							array(
								'field' => $named,
								'op'    => 'filled',
							),
						),
					),
				),
			),
		),
		'<p>x</p>'
	);
	liberonda_forms_ok( false !== strpos( $out, '&quot;field&quot;:&quot;one&quot;' ), 'condition naming ' . ( 'one' === $named ? 'the key' : 'the id' ) );
}

// The page starts printing: what was rendered before counts for nothing.
Renderer::reset();
$first = Renderer::form( $cond_id );
Renderer::rewind();
liberonda_forms_ok( $still( Renderer::form( $cond_id ) ) === $still( $first ), 'a form rendered early comes out the same again' );
Renderer::reset();
Renderer::part( $cond_id, 'submit' );
ob_start();
Renderer::footer();
$foot = ob_get_clean();
liberonda_forms_eq( '', $foot, 'parts with their button bring element and data with them' );

// What a cached fragment or a page without wp_footer keeps: the button, the element and the data.
Renderer::reset();
$button = Renderer::part( $cond_id, 'submit' );
liberonda_forms_ok( 1 === substr_count( $button, '<form id="lbf-' . $cond_id . '"' ) && 1 === substr_count( $button, 'data-lbf-data=' ) && false !== strpos( $button, 'name="liberonda_forms_form"' ), 'the button stands alone' );
liberonda_forms_eq( 0, substr_count( Renderer::part( $cond_id, 'submit' ), '<form' ), 'the element is printed once' );
// Inside a form of the page the browser would drop the element: it comes at the end.
Renderer::reset();
$around          = $GLOBALS['post'] ?? null;
$GLOBALS['post'] = new WP_Post( (object) array( 'ID' => 0, 'post_content' => '<form><!-- wp:liberonda-forms/submit /--></form>', 'filter' => 'raw' ) );
$button          = Renderer::part( $cond_id, 'submit' );
$GLOBALS['post'] = $around;
liberonda_forms_ok( false === strpos( $button, '<form' ) && false !== strpos( $button, 'data-lbf-data=' ) && false !== strpos( $button, 'name="liberonda_forms_form"' ), 'inside another form: data and hidden inputs stay' );
ob_start();
Renderer::footer();
$foot = ob_get_clean();
liberonda_forms_ok( 1 === substr_count( $foot, '<form' ) && 0 === substr_count( $foot, 'data-lbf-data=' ) && 0 === substr_count( $foot, '<input' ), 'and the element at the end' );

// What was rendered and thrown away leaves nothing for the end of the page.
Renderer::reset();
Renderer::part( $cond_id, 'field', array( 'field' => 'who' ) );
Renderer::rewind();
ob_start();
Renderer::footer();
liberonda_forms_eq( '', ob_get_clean(), 'nothing left of a discarded render' );

// A whole copy, then parts: two copies.
Renderer::reset();
$both = Renderer::form( $cond_id ) . Renderer::part( $cond_id, 'submit' );
liberonda_forms_ok( false !== strpos( $both, '<form id="lbf-' . $cond_id . '-2"' ), 'the parts are the second copy' );
liberonda_forms_ok( false !== strpos( Renderer::form( $cond_id ), '<form id="lbf-' . $cond_id . '-3"' ), 'a whole form after them is the third' );

// Limits of dates, lengths, label place, entities.
$misc = (int) liberonda_forms_make(
	array(
		'title'  => 'Misc',
		'fields' => array(
			array(
				'type'      => 'text',
				'key'       => 'short',
				'label'     => 'Short',
				'maxlength' => 5,
				'default'   => 'a &amp; b',
			),
			array(
				'type'  => 'date',
				'key'   => 'day',
				'label' => 'Day',
				'min'   => 'today',
				'max'   => '+30 days',
			),
			array(
				'type'  => 'textarea',
				'key'   => 'long',
				'label' => 'maxlength="9" stays in a label',
			),
			array(
				'type'           => 'text',
				'key'            => 'third',
				'label'          => 'Third',
				'width'          => 'third',
				'label_position' => 'side',
			),
			array(
				'type'           => 'text',
				'key'            => 'wide',
				'label'          => 'Wide',
				'width'          => 'two-thirds',
				'label_position' => 'side',
			),
		),
	),
	true
);
Renderer::reset();
$out = Renderer::form( $misc );
liberonda_forms_ok( ! preg_match( '/<(input|textarea)[^>]*\smaxlength=/', $out ), 'no maxlength for the browser to cut with' );
liberonda_forms_ok( false !== strpos( $out, 'value="a &amp;amp; b"' ), 'an entity in a value stays as written' );
liberonda_forms_ok( ! preg_match( '/<input[^>]*type="date"[^>]*\s(min|max)=(?!"9999-12-31")/', $out ), 'no relative date limit frozen in the page' );
liberonda_forms_ok( false !== strpos( $out, '"relative":{"min":"today","max":"+30 days"}' ) && false !== strpos( $out, '{date}' ) && false !== strpos( $out, '"zone":' ), 'the rule travels instead' );
preg_match_all( '/lbf-field [^"]*/', $out, $classes );
liberonda_forms_ok( false === strpos( $out, 'lbf-w-third lbf-l-side' ) && false !== strpos( $out, 'lbf-w-two-thirds lbf-l-side' ), 'side labels only where there is room: ' . implode( ' | ', $classes[0] ) );
liberonda_forms_ok( false !== strpos( Liberonda\Forms\Assets::inline() . file_get_contents( WP_PLUGIN_DIR . '/liberonda-forms/assets/public/form.css' ), '.lbf-trap' ), 'the trap is hidden by a style rule too' );
// With the stand-in above: what the widgets need, also in the preview of the editor.
if ( ! did_action( 'elementor/loaded' ) ) {
	foreach ( array( 'Elementor_Form', 'Elementor_Part' ) as $class ) {
		$class = 'Liberonda\\Forms\\Compat\\' . $class;
		liberonda_forms_eq( array( 'liberonda_forms' ), ( new $class() )->get_style_depends(), $class . ' asks for the style sheet' );
	}
	wp_dequeue_style( 'liberonda_forms' );
	do_action( 'elementor/preview/enqueue_styles' );
	liberonda_forms_ok( wp_style_is( 'liberonda_forms', 'enqueued' ), 'the Elementor preview gets the style sheet' );
}

// Password managers leave the trap alone.
Renderer::reset();
liberonda_forms_ok( (bool) preg_match( '/<input[^>]*tabindex="-1" autocomplete="off" data-1p-ignore data-lpignore="true" data-bwignore data-form-type="other"/', Renderer::form( $misc ) ), 'the trap is marked for password managers to skip' );

// Public filters on the HTML.
$seen_args = array();
$on_field  = static function ( $html, $field, $form_id ) use ( &$seen_args ) {
	$seen_args[] = array( $field['key'], $form_id );
	return $html . '<i data-after="' . $field['key'] . '"></i>';
};
$on_form   = static function ( $html, $form_id, $args ) {
	return '<div data-form="' . $form_id . ':' . ( isset( $args['class'] ) ? $args['class'] : '' ) . '">' . $html . '</div>';
};
add_filter( 'liberonda_forms_field_html', $on_field, 10, 3 );
add_filter( 'liberonda_forms_form_html', $on_form, 10, 3 );
Renderer::reset();
$out = Renderer::form( $misc, array( 'class' => 'mine' ) );
liberonda_forms_ok( 0 === strpos( $out, '<div data-form="' . $misc . ':mine">' ), 'form filter gets the form and its arguments' );
liberonda_forms_ok( 5 === substr_count( $out, '<i data-after=' ) && array( 'short', $misc ) === $seen_args[0], 'field filter runs once for each field' );
remove_filter( 'liberonda_forms_field_html', $on_field );
remove_filter( 'liberonda_forms_form_html', $on_form );
Renderer::reset();
$plain = Renderer::form( $misc );
foreach ( array( 'liberonda_forms_field_html', 'liberonda_forms_form_html' ) as $hook ) {
	foreach ( array( static function () {
		return array();
	}, static function () {
		throw new RuntimeException( 'boom' );
	} ) as $bad ) {
		add_filter( $hook, $bad );
		Renderer::reset();
		liberonda_forms_ok( $still( Renderer::form( $misc ) ) === $still( $plain ), $hook . ': a failing callback changes nothing' );
		remove_filter( $hook, $bad );
	}
}

liberonda_forms_done();
