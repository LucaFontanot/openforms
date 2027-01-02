<?php
/**
 * Document cleaning, translations and ready forms.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Forms;
use Liberonda\Forms\Schema;

// Defaults and junk.
$empty = Schema::sanitize( array() );
liberonda_forms_eq( array( 'schema', 'title', 'language', 'languages', 'fields', 'settings', 'notifications', 'confirmations', 'design', 'translations', 'integrations', 'translation_sources' ), array_keys( $empty ), 'keys' );
liberonda_forms_eq( 'none', $empty['settings']['progress'], 'progress' );
liberonda_forms_eq( 7, $empty['settings']['copy']['days'], 'copy days' );
liberonda_forms_eq( true, $empty['settings']['spam']['enabled'], 'spam on' );
liberonda_forms_eq( 1, count( $empty['confirmations'] ), 'one confirmation' );
liberonda_forms_eq( array( $empty['language'] ), $empty['languages'], 'main language listed' );
$junk = Schema::sanitize(
	array(
		'title'         => array( 'x' ),
		'fields'        => 'x',
		'settings'      => 'y',
		'notifications' => array( 1 ),
		'confirmations' => 3,
		'translations'  => 'z',
		'evil'          => 1,
	)
);
liberonda_forms_eq( '', $junk['title'], 'array title' );
liberonda_forms_eq( array(), $junk['fields'], 'string fields' );
liberonda_forms_ok( ! isset( $junk['evil'] ), 'unknown dropped' );

// Keys and ids.
$doc  = Schema::sanitize(
	array(
		'fields' => array(
			array( 'id' => 'f000001', 'key' => 'name', 'type' => 'text', 'label' => 'Name', 'unknown' => 1 ),
			array( 'id' => 'f000001', 'key' => 'name', 'type' => 'text' ),
			array( 'label' => 'Città di nascita!' ),
			array( 'key' => '1 Bad Key', 'type' => '../x' ),
			array( 'label' => 'Email' ),
			array( 'key' => 'email' ),
			array( 'label' => str_repeat( 'long ', 20 ) ),
		),
	)
);
$keys = array_column( $doc['fields'], 'key' );
liberonda_forms_eq( count( $keys ), count( array_unique( $keys ) ), 'unique keys' );
liberonda_forms_eq( count( $keys ), count( array_unique( array_column( $doc['fields'], 'id' ) ) ), 'unique ids' );
liberonda_forms_eq( 'name', $keys[0], 'first keeps key' );
liberonda_forms_eq( 'name_2', $keys[1], 'second renamed' );
liberonda_forms_eq( 'citta_di_nascita', $keys[2], 'key from label' );
liberonda_forms_eq( 'email', $keys[5], 'a written key is not taken by a new field' );
foreach ( $doc['fields'] as $field ) {
	liberonda_forms_eq( 1, preg_match( '/^[a-z][a-z0-9_]{0,39}$/', $field['key'] ), 'valid key ' . $field['key'] );
	liberonda_forms_eq( 1, preg_match( '/^f[0-9a-f]{6}$/', $field['id'] ), 'valid id' );
}
liberonda_forms_eq( 'text', $doc['fields'][3]['type'], 'bad type' );
liberonda_forms_ok( ! isset( $doc['fields'][0]['unknown'] ), 'unknown setting of a known type dropped' );
liberonda_forms_eq( 0, $doc['fields'][0]['maxlength'], 'type default filled' );
liberonda_forms_eq( $doc, Schema::sanitize( $doc ), 'idempotent' );

// A type that is not registered keeps its settings.
$doc = Schema::sanitize(
	array(
		'language'     => 'en_US',
		'fields'       => array(
			array( 'key' => 'stars', 'type' => 'addon_stars', 'label' => 'Stars', 'max' => 5, 'half' => true, 'names' => array( 'a<script>x</script>', 'b' ), 'emblem' => '<b onclick="x()">s</b>' ),
		),
		'translations' => array(
			'it_IT' => array(
				'field.stars.label' => 'Stelle',
				'field.stars.own'   => 'x',
				'field.gone.label'  => 'y',
			),
		),
	)
);
liberonda_forms_eq( 'addon_stars', $doc['fields'][0]['type'], 'kept' );
liberonda_forms_eq( 5, $doc['fields'][0]['max'], 'number' );
liberonda_forms_eq( true, $doc['fields'][0]['half'], 'bool' );
liberonda_forms_eq( array( 'a<script>x</script>', 'b' ), $doc['fields'][0]['names'], 'list kept' );
liberonda_forms_eq( '<b onclick="x()">s</b>', $doc['fields'][0]['emblem'], 'an unknown setting is plain text' );
liberonda_forms_eq( array( 'field.stars.label' => 'Stelle', 'field.stars.own' => 'x' ), $doc['translations']['it_IT'], 'translations of an unknown type kept, of a gone field dropped' );

// Text cleaning.
liberonda_forms_eq( 'Age < 18 & %20', Schema::line( "Age < 18 &\n%20" ), 'plain signs stay' );
// "<" is text like any other: output escapes it.
foreach ( array( 'Jane Doe <jane@example.test>', 'Budget <a lot', 'Ages <b', 'Size <M or XL', '<a year', 'name <surname@x.it>', 'a<script>alert(1)</script>b', 'R&D <3' ) as $typed ) {
	liberonda_forms_eq( $typed, Schema::line( "$typed\x00" ), "line keeps $typed" );
	$text  = Liberonda\Forms\Fields::get( 'text' );
	$field = array( 'key' => 'a', 'errors' => array() );
	liberonda_forms_eq( $typed, $text->parse( $typed, $field ), "parse keeps $typed" );
	$html = $text->control( $field, $text->parse( $typed, $field ), array( 'name' => 'n', 'id' => 'i', 'form' => 'f' ) );
	liberonda_forms_ok( false !== strpos( $html, 'value="' . esc_attr( $typed ) . '"' ) && false === strpos( $html, '<script' ) && false === strpos( $html, '<b' ), "printed escaped: $typed" );
}
// A bad byte costs only itself.
liberonda_forms_eq( 'Città di Forlì', Schema::line( "Citt\xC3\xA0 di \xC3Forl\xC3\xAC\xFF" ), 'one bad byte' );

// Plain texts stay as written, in every language; HTML is only where the contract says so.
$typed = 'R&D <3 "x" <b';
$plain = Schema::sanitize(
	array(
		'title'         => $typed,
		'language'      => 'en_US',
		'languages'     => array( 'it_IT' ),
		'fields'        => array(
			array( 'key' => 'a', 'type' => 'text', 'label' => $typed, 'placeholder' => $typed, 'default' => $typed, 'help' => '<b onclick="x()">h</b>', 'errors' => array( 'required' => $typed ), 'options' => array( array( 'value' => 'v', 'label' => $typed ) ), 'logic' => array( array( 'action' => 'set', 'value' => $typed ) ) ),
			array( 'key' => 's', 'type' => 'section', 'label' => $typed, 'content' => '<em onclick="x()">c</em>' ),
		),
		'settings'      => array( 'submit' => $typed, 'limit' => array( 'message' => '<i onclick="x()">full</i>' ) ),
		'notifications' => array( array( 'id' => 'n000001', 'subject' => $typed, 'message' => '<b onclick="x()">m</b>' ) ),
		'confirmations' => array( array( 'id' => 'c000001', 'message' => '<b>t</b>' ) ),
		'translations'  => array(
			'it_IT' => array(
				'title'                        => $typed,
				'field.a.label'                => $typed,
				'field.a.placeholder'          => $typed,
				'field.a.option.v'             => $typed,
				'field.a.error.required'       => $typed,
				'field.a.help'                 => '<b onclick="x()">h</b>',
				'field.s.content'              => '<em onclick="x()">c</em>',
				'settings.submit'              => $typed,
				'settings.limit.message'       => '<i onclick="x()">full</i>',
				'notification.n000001.subject' => $typed,
				'notification.n000001.message' => '<b onclick="x()">m</b>',
			),
		),
	)
);
$a     = $plain['fields'][0];
$it    = $plain['translations']['it_IT'];
foreach ( array( $plain['title'], $a['label'], $a['placeholder'], $a['default'], $a['errors']['required'], $a['options'][0]['label'], $a['logic'][0]['value'], $plain['fields'][1]['label'], $plain['settings']['submit'], $plain['notifications'][0]['subject'], $it['title'], $it['field.a.label'], $it['field.a.placeholder'], $it['field.a.option.v'], $it['field.a.error.required'], $it['settings.submit'], $it['notification.n000001.subject'] ) as $i => $got ) {
	liberonda_forms_eq( $typed, $got, "plain text $i" );
}
foreach ( array( $a['help'], $plain['fields'][1]['content'], $plain['settings']['limit']['message'], $plain['notifications'][0]['message'], $it['field.a.help'], $it['field.s.content'], $it['settings.limit.message'], $it['notification.n000001.message'] ) as $i => $got ) {
	liberonda_forms_ok( false === strpos( $got, 'onclick' ) && false !== strpos( $got, '<' ), "html cleaned $i" );
}
liberonda_forms_eq( "A & B\n{all_fields}", Schema::rich( "A & B\r\n{all_fields}" ), 'no entities in plain text' );

// In HTML texts a "<" that starts no tag is text too.
foreach ( array( 'Sales <sales@example.test> now', 'under <3 days', '<a year' ) as $typed ) {
	$clean = Schema::rich( $typed );
	liberonda_forms_eq( $typed, html_entity_decode( $clean, ENT_QUOTES ), "rich keeps $typed" );
	liberonda_forms_eq( $clean, Schema::rich( $clean ), 'and stays so' );
}
liberonda_forms_ok( false === strpos( Schema::rich( '<b>x</b> <script>alert(1)</script>' ), 'script' ), 'scripts still go' );

// Styles change how a text looks, never where it stands.
foreach ( array(
	'color:#c00;font-weight:700',
	'text-align:center;font-size:18px;text-decoration:underline',
	'margin:0 0 16px;padding:12px 1.5em;background-color:#eef;border:1px solid #ccc;border-radius:6px',
	'width:600px;max-width:100%;border-collapse:collapse',
	'line-height:1.6;font-family:Georgia, serif',
) as $style ) {
	$html = '<p style="' . $style . '">x</p>';
	liberonda_forms_eq( $html, Schema::rich( $html ), "style kept: $style" );
}
foreach ( array( 'position:fixed', 'z-index:99999', 'transform:scale(9)', 'top:0', 'inset:0', 'margin-top:-500px', 'margin:9999px', 'font-size:100vw', 'font-size:900px', 'width:calc(100% * 90)', 'background:url(https://example.test/a.png)', 'background:red url(https://example.test/a.png)', 'background-image:url(https://example.test/a.png)', 'filter:blur(9px)' ) as $style ) {
	liberonda_forms_eq( '<p style="color:#c00">x</p>', str_replace( ';"', '"', Schema::rich( '<p style="color:#c00;' . $style . '">x</p>' ) ), "style refused: $style" );
}
liberonda_forms_eq( '<p style="color:#c00">x</p>', \Liberonda\Forms\Mail_Blocks::rich( '<p style="color:#c00;font-size:40px;position:fixed">x</p>' ), 'an e-mail text keeps its shorter list' );

// Conditions.
$deep = array( 'rules' => array( array( 'field' => 'a', 'op' => 'weird', 'value' => 3 ) ) );
for ( $i = 0; $i < 6; $i++ ) {
	$deep = array(
		'match' => 'any',
		'rules' => array( $deep, array( 'field' => 'a', 'op' => 'in', 'value' => 'x' ) ),
	);
}
$group = Schema::group( $deep );
$depth = 0;
for ( $node = $group; isset( $node['rules'] ); $node = $node['rules'][0] ) {
	$depth++;
}
liberonda_forms_eq( 5, $depth, 'five levels' );
liberonda_forms_eq( Schema::TOO_DEEP, $node['field'], 'then the rule that says it was cut' );
liberonda_forms_eq( array( 'x' ), $group['rules'][1]['value'], 'in takes a list' );
liberonda_forms_eq( null, Schema::group( array( 'match' => 'all', 'rules' => array() ) ), 'empty group' );

// Too deep is never true, also after cleaning again, and the editor is told.
$nest = array( 'rules' => array( array( 'field' => 'a', 'op' => 'filled' ) ) );
for ( $i = 0; $i < 5; $i++ ) {
	$nest = array( 'rules' => array( $nest ) );
}
$cut = Schema::group( $nest );
liberonda_forms_ok( null !== $cut && ! Liberonda\Forms\Logic::test( $cut, array( 'a' => 'x' ) ), 'too deep is false' );
liberonda_forms_eq( $cut, Schema::group( $cut ), 'stays so' );
$over  = Schema::sanitize( array( 'fields' => array( array( 'key' => 'a' ), array( 'key' => 'b', 'logic' => array( array( 'action' => 'show', 'when' => $nest ) ) ) ) ) );
$codes = array_column( Forms::check( $over ), 'code' );
liberonda_forms_ok( in_array( 'too_deep', $codes, true ) && ! in_array( 'missing_field', $codes, true ), 'reported as too deep' );
liberonda_forms_eq( 20, strlen( Schema::sanitize( array( 'language' => 'it_' . str_repeat( 'A', 17 ) ) )['language'] ), 'longest locale that fits' );
liberonda_forms_ok( strlen( Schema::sanitize( array( 'language' => 'it_' . str_repeat( 'A', 40 ) ) )['language'] ) <= 20, 'longer ones refused' );

// Confirmations: the last has no condition.
$when = array( 'rules' => array( array( 'field' => 'a', 'op' => 'filled' ) ) );
$doc  = Schema::sanitize(
	array(
		'confirmations' => array(
			array( 'when' => $when ),
			array( 'when' => $when, 'type' => 'url', 'url' => 'javascript:alert(1)' ),
		),
	)
);
liberonda_forms_ok( null !== $doc['confirmations'][0]['when'] && null === $doc['confirmations'][1]['when'], 'last without when' );
liberonda_forms_eq( '', $doc['confirmations'][1]['url'], 'no script address' );

// Translations.
$doc   = Schema::sanitize(
	array(
		'title'         => 'Contatto',
		'language'      => 'it_IT',
		'languages'     => array( 'en_US' ),
		'fields'        => array(
			array( 'key' => 'size', 'type' => 'addon_choice', 'label' => 'Taglia', 'help' => 'Aiuto', 'errors' => array( 'required' => 'Serve' ), 'options' => array( array( 'value' => '1.5', 'label' => 'Uno e mezzo' ) ) ),
		),
		'notifications' => array( array( 'id' => 'n000001', 'subject' => 'Ciao', 'message' => '{all_fields}' ) ),
		'confirmations' => array( array( 'id' => 'c000001', 'message' => 'Grazie' ) ),
		'translations'  => array(
			'en_US' => array(
				'title'                        => 'Contact',
				'field.size.label'             => 'Size',
				'field.size.option.1.5'        => 'One and a half',
				'field.size.error.required'    => 'Needed',
				'notification.n000001.subject' => 'Hello',
				'confirmation.c000001.message' => 'Thanks',
				'settings.submit'              => 'Go',
			),
		),
	)
);
$texts = Schema::texts( $doc );
foreach ( array( 'title', 'settings.submit', 'field.size.label', 'field.size.help', 'field.size.option.1.5', 'field.size.error.required', 'notification.n000001.subject', 'notification.n000001.message', 'confirmation.c000001.message' ) as $path ) {
	liberonda_forms_ok( isset( $texts[ $path ] ), "text $path" );
}
liberonda_forms_ok( ! isset( $texts['settings.limit.message'] ), 'empty text left out' );
$en = Schema::localize( $doc, 'en_US' );
liberonda_forms_eq( 'Contact', $en['title'], 'title' );
liberonda_forms_eq( 'Go', $en['settings']['submit'], 'submit' );
liberonda_forms_eq( 'Size', $en['fields'][0]['label'], 'label' );
liberonda_forms_eq( 'Aiuto', $en['fields'][0]['help'], 'missing falls back' );
liberonda_forms_eq( 'One and a half', $en['fields'][0]['options'][0]['label'], 'option with a dot' );
liberonda_forms_eq( 'Needed', $en['fields'][0]['errors']['required'], 'error' );
liberonda_forms_eq( 'Hello', $en['notifications'][0]['subject'], 'subject' );
liberonda_forms_eq( 'Thanks', $en['confirmations'][0]['message'], 'confirmation' );
liberonda_forms_eq( $doc, Schema::localize( $doc, 'it_IT' ), 'main language' );
$missing = Schema::missing( $doc, 'en_US' );
liberonda_forms_ok( in_array( 'field.size.help', $missing, true ) && ! in_array( 'title', $missing, true ), 'missing' );
liberonda_forms_eq( array(), Schema::missing( $doc, 'it_IT' ), 'nothing missing in the main language' );

// The default of "required" is that of the type.
$req = Schema::sanitize( array( 'fields' => array( array( 'type' => 'privacy' ), array( 'type' => 'terms' ), array( 'type' => 'text' ), array( 'type' => 'privacy', 'required' => false ) ) ) );
liberonda_forms_eq( array( true, true, false, false ), array_column( $req['fields'], 'required' ), 'required by default' );

// Two options with one value are both kept, so that nothing is lost, and stop publishing.
$twice = Schema::sanitize( array( 'fields' => array( array( 'key' => 'a', 'type' => 'select', 'options' => array( array( 'value' => 'x', 'label' => 'One' ), array( 'value' => 'x', 'label' => 'Two' ), array( 'value' => '', 'label' => '' ) ) ) ) ) );
liberonda_forms_eq( array( 'One', 'Two' ), array_column( $twice['fields'][0]['options'], 'label' ), 'both kept' );
$found = array_column( Liberonda\Forms\Forms::check( $twice ), 'level', 'code' );
liberonda_forms_eq( 'error', isset( $found['duplicate_option'] ) ? $found['duplicate_option'] : '', 'duplicate option' );

// The message of a confirmation is a text of the form only when it is shown.
$types = Schema::sanitize(
	array(
		'language'      => 'en_US',
		'languages'     => array( 'it_IT' ),
		'confirmations' => array(
			array( 'id' => 'c000001', 'type' => 'url', 'url' => 'https://example.test/', 'message' => 'Old', 'when' => null ),
			array( 'id' => 'c000002', 'type' => 'message', 'message' => 'Thanks' ),
		),
		'translations'  => array( 'it_IT' => array( 'confirmation.c000001.message' => 'Vecchio' ) ),
	)
);
$paths = Schema::texts( $types );
liberonda_forms_ok( ! isset( $paths['confirmation.c000001.message'] ) && isset( $paths['confirmation.c000002.message'] ), 'only shown messages' );
liberonda_forms_ok( ! in_array( 'confirmation.c000001.message', Schema::missing( $types, 'it_IT' ), true ), 'not missing' );
liberonda_forms_eq( 'Vecchio', $types['translations']['it_IT']['confirmation.c000001.message'], 'translation kept for when the type goes back' );

// Tags in an address survive cleaning.
foreach ( array( 'https://example.test/?e={field:email}&n={entry:id}', 'https://example.test/?a={field:a.b}', 'https://example.test/thanks?x={site:url}', '{entry:link}', '{site:url}/thanks' ) as $url ) {
	$clean = Schema::sanitize( array( 'confirmations' => array( array( 'type' => 'url', 'url' => $url ) ) ) );
	liberonda_forms_eq( $url, $clean['confirmations'][0]['url'], "address $url" );
}

// Ready forms: templates-test.php reads each of them. The first six keep their names.
liberonda_forms_eq( array(), array_diff( array( 'contact', 'quote', 'event', 'feedback', 'application', 'newsletter' ), array_keys( Forms::templates() ) ), 'templates' );

liberonda_forms_done();
