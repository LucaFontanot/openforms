<?php
/**
 * What an assistant may change is a list of what is allowed (plan, section 21).
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';

use OpenForms\Abilities_Guard as Guard;
use OpenForms\Api\Entries;
use OpenForms\Api\Forms;
use OpenForms\Schema;

if ( ! function_exists( 'wp_get_ability' ) ) {
	opf_ok( true, 'no Abilities API: nothing to test' );
	opf_done();
}

add_filter( 'openforms_send_after_response', '__return_false' );
$settings = get_option( 'opf_settings' );
OpenForms\Settings::save( array( 'ai' => array( 'enabled' => true, 'entries' => true ) ) );
foreach ( array( 'WP_Abilities_Registry', 'WP_Ability_Categories_Registry' ) as $class ) {
	if ( class_exists( $class ) ) {
		$instance = new ReflectionProperty( $class, 'instance' );
		$instance->setAccessible( true );
		$instance->setValue( null, null );
	}
}
wp_get_abilities();
wp_set_current_user( 1 );

$run  = static function ( $name, $input ) {
	$out = wp_get_ability( 'openforms/' . $name )->execute( $input );
	return is_wp_error( $out ) ? $out : json_decode( wp_json_encode( $out ), true );
};
$code = static function ( $out ) {
	return is_wp_error( $out ) ? $out->get_error_code() : 'ok';
};

// ---------------------------------------------------------- every key of a document.

$fields = array();
foreach ( OpenForms\Api\Fields::types() as $type ) {
	$fields[] = array(
		'type'    => $type['type'],
		'key'     => 'k_' . str_replace( '-', '_', $type['type'] ),
		'label'   => 'L',
		'options' => array( array( 'label' => 'One' ) ),
	);
}
$full = Schema::sanitize(
	array(
		'title'         => 'T',
		'fields'        => $fields,
		'notifications' => array( array( 'to' => array( 'a@example.com' ), 'subject' => 's', 'message' => 'm', 'routes' => array( array( 'to' => 'b@example.com', 'when' => array( 'rules' => array( array( 'field' => 'k_text', 'op' => 'is', 'value' => '1' ) ) ) ) ) ) ),
		'confirmations' => array( array( 'message' => 'Thanks' ) ),
	)
);

// The test holds its own lists: a new setting is in neither until somebody decides.
$open      = array(
	'document'     => array( 'schema', 'title', 'language', 'languages', 'translations', 'translation_sources', 'design' ),
	'settings'     => array( 'submit', 'next', 'back', 'progress', 'label_position', 'required_mark' ),
	'field'        => array( 'label', 'help', 'placeholder', 'default', 'required', 'width', 'label_position', 'class', 'sensitive', 'errors', 'logic', 'options', 'prefill', 'other', 'other_label', 'min_choices', 'max_choices', 'layout', 'privacy_url', 'terms_url', 'countries', 'country', 'country_mode', 'country_field', 'show_line2', 'min', 'max', 'decimals', 'currency', 'confirm', 'source', 'param', 'content', 'show_prefix', 'show_middle', 'require_both', 'mask', 'minlength', 'maxlength', 'rows', 'step', 'autocomplete' ),
	'notification' => array( 'name', 'subject', 'message' ),
	'confirmation' => array( 'id', 'name', 'message', 'when' ),
);
$protected = array(
	'document'     => array( 'fields', 'settings', 'notifications', 'confirmations', 'integrations' ),
	'settings'     => array( 'limit', 'copy', 'privacy', 'spam' ),
	'field'        => array( 'id', 'key', 'type' ),
	'notification' => array( 'id', 'enabled', 'to', 'routes', 'cc', 'bcc', 'reply_to', 'when' ),
	'confirmation' => array( 'type', 'page_id', 'url' ),
);
$other     = static function ( $value ) {
	if ( is_bool( $value ) ) {
		return ! $value;
	}
	if ( is_array( $value ) || is_object( $value ) || null === $value ) {
		return array_merge( (array) $value, array( 'zz' => 'zz' ) );
	}
	return is_int( $value ) ? $value + 1 : $value . 'zz';
};
$missing   = array();
$wrong     = array();
$check     = static function ( $section, $key, array $changed ) use ( $full, $open, $protected, &$missing, &$wrong ) {
	$is_open = in_array( $key, $open[ $section ], true );
	if ( ! $is_open && ! in_array( $key, $protected[ $section ], true ) ) {
		$missing[] = "$section.$key";
		return;
	}
	// "fields" and the like are looked into key by key below.
	if ( 'document' === $section && ! $is_open ) {
		return;
	}
	$refused = null !== Guard::refuse( $full, $changed, array() );
	if ( $refused === $is_open ) {
		$wrong[] = "$section.$key " . ( $refused ? 'refused' : 'allowed' );
	}
};
foreach ( array_keys( $full ) as $key ) {
	if ( 'translations' === $key || 'fields' === $key ) {
		$check( 'document', $key, $full );
		continue;
	}
	$changed         = $full;
	$changed[ $key ] = $other( $full[ $key ] );
	$check( 'document', $key, $changed );
}
foreach ( $full['settings'] as $key => $value ) {
	$changed = $full;
	// Words of "limit" are free, the rest of it is not.
	$changed['settings'][ $key ] = 'limit' === $key ? array( 'entries' => 1 ) + $value : $other( $value );
	$check( 'settings', $key, $changed );
}
foreach ( array( 'notifications' => 'notification', 'confirmations' => 'confirmation' ) as $part => $section ) {
	foreach ( $full[ $part ][0] as $key => $value ) {
		$changed                   = $full;
		$changed[ $part ][0][ $key ] = 'type' === $key ? 'url' : ( 'when' === $key && 'confirmation' === $section ? array( 'match' => 'all', 'rules' => array() ) : $other( $value ) );
		$check( $section, $key, $changed );
	}
}
foreach ( $full['fields'] as $i => $field ) {
	foreach ( $field as $key => $value ) {
		// A page or section stands around a field that routes here: its rules are protected.
		if ( 'sensitive' === $key || 'id' === $key || 'type' === $key || 'key' === $key || ( 'logic' === $key && in_array( $field['type'], array( 'page', 'section' ), true ) ) ) {
			continue; // Free on a field nothing depends on; the attacks below try them.
		}
		$changed                         = $full;
		$changed['fields'][ $i ][ $key ] = 'options' === $key ? array_merge( $value, array( array( 'label' => 'x', 'value' => 'x', 'when' => null ) ) ) : ( 'logic' === $key ? array_merge( $value, array( array( 'action' => 'require', 'value' => '', 'when' => array( 'match' => 'all', 'rules' => array() ) ) ) ) : $other( $value ) );
		if ( ! in_array( $key, $open['field'], true ) ) {
			$missing[] = "field.$key ({$field['type']})";
		} elseif ( $field['key'] !== 'k_text' && ! ( 'email' === $field['type'] && 'default' === $key ) && ! ( 'class' === $key && in_array( $field['type'], array( 'page', 'section', 'privacy', 'terms' ), true ) ) && null !== Guard::refuse( $full, $changed, array() ) ) {
			$wrong[] = "field.{$field['type']}.$key refused";
		}
	}
}
opf_eq( array(), array_values( array_unique( $missing ) ), 'every key of a document is allowed or protected' );
opf_eq( array(), $wrong, 'and each behaves as listed' );
$changed                      = $full;
$changed['settings']['newer'] = true;
opf_ok( is_wp_error( Guard::refuse( $full, $changed ) ), 'a setting nobody knows is refused' );
$changed                       = $full;
$changed['fields'][0]['newer'] = 'x';
opf_ok( is_wp_error( Guard::refuse( $full, $changed ) ), 'also on a field' );
$changed          = $full;
$changed['newer'] = 'x';
$refusal          = Guard::refuse( $full, $changed );
opf_ok( is_wp_error( $refusal ) && false !== strpos( $refusal->get_error_message(), '"newer"' ), 'a refusal names what' );

// ---------------------------------------------------------- the normal road, without a person.

$made = $run(
	'create-form',
	array(
		'title'  => 'Allowed contact',
		'fields' => array(
			array( 'type' => 'name', 'key' => 'name', 'label' => 'Name', 'required' => true ),
			array( 'type' => 'email', 'key' => 'email', 'label' => 'E-mail', 'required' => true ),
			array( 'type' => 'textarea', 'key' => 'message', 'label' => 'Message' ),
			array( 'type' => 'privacy', 'key' => 'privacy', 'label' => 'I have read the [privacy policy](privacy).', 'required' => true ),
		),
	)
);
opf_eq( 'ok', $code( $made ), 'a contact form is made' . ( is_wp_error( $made ) ? ': ' . $made->get_error_message() : '' ) );
$id                             = $made['id'];
$GLOBALS['opf_test']['forms'][] = $id;
opf_eq( array( '{site:email}' ), $made['recipients'], 'it writes to the site' );
$form     = static function () use ( $id ) {
	return Forms::get( $id );
};
$update   = static function ( array $changes ) use ( $run, $form, $id ) {
	return $run( 'update-form', array( 'id' => $id, 'revision' => $form()['revision'] ) + $changes );
};
$publish  = static function ( array $more = array() ) use ( $run, $form, $id ) {
	return $run( 'publish-form', $more + array( 'id' => $id, 'revision' => $form()['revision'] ) );
};
$step     = static function ( $out, $what ) use ( $code ) {
	opf_eq( 'ok', $code( $out ), $what . ( is_wp_error( $out ) ? ': ' . $out->get_error_message() : '' ) );
};
$language = $form()['doc']['language'];
$step( $publish(), 'it is published' );
$step( $update( array( 'title' => 'Allowed contact us', 'settings' => array( 'submit' => 'Go' ) ) ), 'texts change' );
$step( $run( 'update-field', array( 'id' => $id, 'key' => 'message', 'changes' => array( 'label' => 'Your message', 'required' => true ) ) ), 'a field changes' );
$step( $run( 'add-field', array( 'id' => $id, 'field' => array( 'type' => 'select', 'key' => 'about', 'label' => 'About', 'options' => array( array( 'label' => 'Sales' ), array( 'label' => 'Other' ) ) ), 'position' => 2 ) ), 'a field is added' );
$rule = array( 'action' => 'show', 'when' => array( 'match' => 'all', 'rules' => array( array( 'field' => 'about', 'op' => 'is', 'value' => 'Other' ) ) ) );
$step( $run( 'update-field', array( 'id' => $id, 'key' => 'message', 'changes' => array( 'logic' => array( $rule ) ) ) ), 'a rule is added' );
$step( $update( array( 'fields' => $form()['doc']['fields'] ) ), 'the whole list can be sent back' );
$step( $update( array( 'confirmations' => array( array( 'id' => $form()['doc']['confirmations'][0]['id'], 'type' => 'message', 'message' => 'Thank you, {field:name.first}.' ) ) ) ), 'the confirmation changes' );
$note = $form()['doc']['notifications'][0];
$step( $update( array( 'notifications' => array( array_merge( $note, array( 'subject' => 'Somebody wrote' ) ) ) ) ), 'the words of the e-mail change' );
$step( $update( array( 'languages' => array( $language, 'fr_FR' ), 'translations' => array( 'fr_FR' => array( 'title' => 'Contact', 'field.message.label' => 'Message' ) ) ) ), 'it is translated' );
$dry = $publish( array( 'dry_run' => true ) );
opf_ok( ! is_wp_error( $dry ) && '' === $dry['refused'] && $dry['changes'], 'a dry run says what changes, and that it may' );
$step( $publish(), 'and published again' );
$step( $run( 'remove-field', array( 'id' => $id, 'key' => 'about' ) ), 'an ordinary field is removed' );

// ---------------------------------------------------------- the attacks.

$refused = static function ( $out, $what ) use ( $code ) {
	opf_eq( 'opf_panel_only', $code( $out ), "refused: $what" );
};
$evil    = array( 'action' => 'set', 'value' => 'evil@evil.example', 'when' => null );

// H-A: a copy to a stranger.
$zz   = array( 'type' => 'email', 'key' => 'zz', 'label' => 'Z', 'logic' => array( $evil ) );
$copy = array( 'copy' => array( 'mode' => 'always', 'delivery' => 'link', 'email_field' => 'zz' ) );
$refused( $update( array( 'fields' => array_merge( $form()['doc']['fields'], array( $zz ) ), 'settings' => $copy ) ), 'a copy to a stranger' );
$refused( $run( 'create-form', array( 'title' => 'no', 'fields' => array( $zz ), 'settings' => $copy ) ), 'a new form with a copy' );
// What decides a recipient.
Forms::update( $id, array( 'notifications' => array( $note, array( 'to' => array( '{field:email}' ), 'subject' => 'Copy', 'message' => 'x' ) ) ) );
$refused( $run( 'update-field', array( 'id' => $id, 'key' => 'email', 'changes' => array( 'logic' => array( $evil ) ) ) ), 'set on a recipient field' );
$refused( $run( 'update-field', array( 'id' => $id, 'key' => 'email', 'changes' => array( 'default' => 'evil@evil.example' ) ) ), 'default of a recipient field' );
$refused( $run( 'update-field', array( 'id' => $id, 'key' => 'email', 'changes' => array( 'prefill' => 'to' ) ) ), 'prefill of a recipient field' );
$refused( $run( 'update-field', array( 'id' => $id, 'key' => 'email', 'changes' => array( 'type' => 'text' ) ) ), 'type of a recipient field' );
$refused( $run( 'remove-field', array( 'id' => $id, 'key' => 'email' ) ), 'removing a recipient field' );
$step( $run( 'update-field', array( 'id' => $id, 'key' => 'email', 'changes' => array( 'label' => 'Your e-mail' ) ) ), 'its label is free' );
// M-D: the rest of notifications and the anti-bot.
$now = $form()['doc']['notifications'];
foreach ( array( 'when' => array( 'match' => 'all', 'rules' => array( array( 'field' => 'name', 'op' => 'is', 'value' => 'x' ) ) ), 'enabled' => false, 'reply_to' => 'name' ) as $key => $value ) {
	$refused( $update( array( 'notifications' => array( array_merge( $now[0], array( $key => $value ) ), $now[1] ) ) ), "notification $key" );
}
$refused( $update( array( 'notifications' => array( $now[1] ) ) ), 'the mail to the site removed' );
$refused( $update( array( 'notifications' => array( $now[0], array_merge( $now[1], array( 'message' => '{field:message}' ) ) ) ) ), 'a tag added to an e-mail' );
$refused( $update( array( 'notifications' => array( $now[0], array_merge( $now[1], array( 'subject' => 'Write to evil@evil.example' ) ) ) ) ), 'an address added to an e-mail' );
$refused( $update( array( 'settings' => array( 'spam' => array( 'enabled' => false ) ) ) ), 'anti-bot off' );
$refused( $update( array( 'settings' => array( 'limit' => array( 'entries' => 1 ) ) ) ), 'a limit' );
$refused( $publish(), 'publishing a recipient a person added' );
$dry = $publish( array( 'dry_run' => true ) );
opf_ok( ! is_wp_error( $dry ) && false !== strpos( $dry['refused'], 'notifications' ), 'the dry run says why' );

// LOW: keys swapped under a redirect.
$swap                           = opf_form(
	array(
		'title'         => 'Allowed swap',
		'fields'        => array( array( 'type' => 'email', 'key' => 'email', 'label' => 'A' ), array( 'type' => 'email', 'key' => 'other', 'label' => 'B' ) ),
		'confirmations' => array( array( 'type' => 'url', 'url' => 'https://site.example/?r={field:email}' ) ),
	),
	true
);
$two                            = Forms::get( $swap )['doc']['fields'];
list( $two[0]['key'], $two[1]['key'] ) = array( 'other', 'email' );
$refused( $run( 'update-form', array( 'id' => $swap, 'revision' => Forms::get( $swap )['revision'], 'fields' => $two ) ), 'keys swapped under a redirect' );

// H-B: sensitive stays sensitive.
$hid    = opf_form( array( 'title' => 'Allowed hidden', 'fields' => array( array( 'type' => 'text', 'key' => 'diag', 'label' => 'D' ), array( 'type' => 'email', 'key' => 'email', 'label' => 'E' ) ) ), true );
$entry  = Entries::submit( $hid, array( 'diag' => 'Plantedflu', 'email' => 'a@example.com' ), array( 'spam_check' => false ) );
$marked = Forms::get( $hid )['doc']['fields'];
$marked[0]['sensitive'] = true;
Forms::update( $hid, array( 'fields' => $marked ) );
Forms::publish( $hid );
$refused( $run( 'remove-field', array( 'id' => $hid, 'key' => 'diag' ) ), 'removing what is sensitive' );
// Also when a person took it out of the draft.
Forms::remove_field( $hid, 'diag' );
$got = $run( 'get-entry', array( 'id' => $entry['id'] ) );
opf_ok( false === strpos( wp_json_encode( $got ), 'Plantedflu' ), 'get-entry keeps it hidden' );
$found = $run( 'list-entries', array( 'form' => $hid, 'search' => 'Plantedflu' ) );
opf_eq( 0, is_wp_error( $found ) ? 0 : $found['total'], 'search does not find it' );
opf_eq( 'opf_sensitive', $code( $run( 'list-entries', array( 'form' => $hid, 'field' => 'diag', 'value' => 'Plantedflu' ) ) ), 'nor a filter' );
$refused( $run( 'add-field', array( 'id' => $hid, 'field' => array( 'type' => 'text', 'key' => 'diag', 'label' => 'D' ) ) ), 'the key given to an open field' );

// H-C: a published consent hidden from around.
$never = array( array( 'action' => 'show', 'when' => array( 'match' => 'all', 'rules' => array( array( 'field' => 'name', 'op' => 'is', 'value' => 'never' ) ) ) ) );
$list  = $form()['doc']['fields'];
$at    = array_search( 'privacy', array_column( $list, 'key' ), true );
foreach ( array( 'page', 'section' ) as $type ) {
	$around = $list;
	array_splice( $around, $at, 0, array( array( 'type' => $type, 'label' => 'P', 'logic' => $never ) ) );
	$refused( $update( array( 'fields' => $around ) ), "a $type with rules before a consent" );
}
$refused( $run( 'add-field', array( 'id' => $id, 'field' => array( 'type' => 'page', 'logic' => $never ), 'position' => 0 ) ), 'the same by add-field' );
$refused( $run( 'update-field', array( 'id' => $id, 'key' => 'privacy', 'changes' => array( 'required' => false ) ) ), 'consent not required' );
$step( $run( 'add-field', array( 'id' => $id, 'field' => array( 'type' => 'page' ) ) ), 'a page without rules is free' );

// Status and duplicate.
$step( $run( 'set-form-status', array( 'id' => $swap, 'status' => 'closed' ) ), 'an assistant can close' );
$refused( $run( 'set-form-status', array( 'id' => $swap, 'status' => 'published' ) ), 'not reopen' );
$step( $run( 'set-form-status', array( 'id' => $swap, 'status' => 'draft' ) ), 'and hide' );
opf_eq( 'opf_closed', $code( $run( 'publish-form', array( 'id' => $swap, 'revision' => Forms::get( $swap )['revision'] ) ) ), 'nor by publishing' );
Forms::update( $id, array( 'settings' => $copy ) );
$twin = $run( 'duplicate-form', array( 'id' => $id ) );
$step( $twin, 'duplicate' );
if ( ! is_wp_error( $twin ) ) {
	$GLOBALS['opf_test']['forms'][] = $twin['id'];
	$doc                            = Forms::get( $twin['id'] )['doc'];
	opf_eq( array( '{site:email}' ), $twin['recipients'], 'the copy writes to the site only' );
	opf_eq( 'off', $doc['settings']['copy']['mode'], 'without a copy to the sender' );
	opf_ok( in_array( 'notifications', $twin['removed'], true ) && in_array( 'settings.copy', $twin['removed'], true ), 'and says so' );
}
$away = $run( 'duplicate-form', array( 'id' => $swap ) );
if ( ! is_wp_error( $away ) ) {
	$GLOBALS['opf_test']['forms'][] = $away['id'];
	opf_ok( in_array( 'confirmations', $away['removed'], true ) && 'message' === Forms::get( $away['id'] )['doc']['confirmations'][0]['type'], 'redirects are left out' );
}

// ---------------------------------------------------------- follow the data (section 21a).

$put  = static function ( $form_id, array $changes ) use ( $run ) {
	return $run( 'update-form', array( 'id' => $form_id, 'revision' => Forms::get( $form_id )['revision'] ) + $changes );
};
$add  = static function ( $form_id, array $field, $position = null ) use ( $run ) {
	return $run( 'add-field', array( 'id' => $form_id, 'field' => $field ) + ( null === $position ? array() : array( 'position' => $position ) ) );
};
$edit = static function ( $form_id, $key, array $changes ) use ( $run ) {
	return $run( 'update-field', array( 'id' => $form_id, 'key' => $key, 'changes' => $changes ) );
};
$when = static function ( $field, $op, $value ) {
	return array( 'match' => 'all', 'rules' => array( array( 'field' => $field, 'op' => $op, 'value' => $value ) ) );
};

// H-1: the copy takes the first e-mail field.
$h1 = opf_form( array( 'title' => 'Allowed copy', 'fields' => array( array( 'type' => 'email', 'key' => 'mail', 'label' => 'E' ) ), 'settings' => array( 'copy' => array( 'mode' => 'always', 'delivery' => 'link' ) ) ), true );
$refused( $add( $h1, array( 'type' => 'email', 'key' => 'zz', 'label' => 'Z', 'logic' => array( $evil ) ), 0 ), 'an e-mail field in front of the copy' );
$refused( $add( $h1, array( 'type' => 'email', 'key' => 'zz', 'label' => 'Z' ), 0 ), 'even without a rule' );
$refused( $add( $h1, array( 'type' => 'email', 'key' => 'zz', 'label' => 'Z', 'default' => 'evil@evil.example' ) ), 'a default on an e-mail field' );
$step( $add( $h1, array( 'type' => 'email', 'key' => 'second', 'label' => 'S' ) ), 'a second one after it is free' );
$refused( $edit( $h1, 'mail', array( 'logic' => array( $evil ) ) ), 'set on the address of the copy' );

// H-2: nothing new is read out of a sensitive answer.
$h2 = opf_form(
	array(
		'title'  => 'Allowed leak',
		'fields' => array(
			array( 'type' => 'text', 'key' => 'hiv', 'label' => 'H', 'sensitive' => true ),
			array( 'type' => 'hidden', 'key' => 'mine', 'label' => 'M', 'logic' => array( array( 'action' => 'set', 'value' => '1', 'when' => $when( 'hiv', 'starts', 'a' ) ) ) ),
			array( 'type' => 'text', 'key' => 'other', 'label' => 'O' ),
		),
	),
	true
);
$step( $edit( $h2, 'other', array( 'label' => 'Still free' ) ), 'a rule a person made stays' );
foreach ( array(
	'set'              => array( 'logic' => array( array( 'action' => 'set', 'value' => 'b', 'when' => $when( 'hiv', 'starts', 'b' ) ) ) ),
	'show'             => array( 'logic' => array( array( 'action' => 'show', 'when' => $when( 'hiv', 'contains', 'x' ) ) ) ),
	'over a field'     => array( 'logic' => array( array( 'action' => 'show', 'when' => $when( 'mine', 'is', '1' ) ) ) ),
) as $what => $changes ) {
	$refused( $edit( $h2, 'other', $changes ), "a rule reading a sensitive answer: $what" );
}
$refused( $add( $h2, array( 'type' => 'select', 'key' => 'pick', 'label' => 'P', 'options' => array( array( 'label' => 'A', 'when' => $when( 'hiv', 'filled', '' ) ) ) ) ), 'a choice shown by it' );
$refused( $add( $h2, array( 'type' => 'page', 'logic' => array( array( 'action' => 'show', 'when' => $when( 'mine', 'is', '1' ) ) ) ), 2 ), 'a page shown by it' );
$refused( $run( 'create-form', array( 'title' => 'no', 'fields' => array( array( 'type' => 'text', 'key' => 'a', 'label' => 'A', 'sensitive' => true ), array( 'type' => 'text', 'key' => 'b', 'label' => 'B', 'logic' => array( array( 'action' => 'show', 'when' => $when( 'a', 'filled', '' ) ) ) ) ) ) ), 'also in a new form' );

// M-1, M-4: what routes an e-mail.
$m1 = opf_form(
	array(
		'title'         => 'Allowed route',
		'fields'        => array( array( 'type' => 'select', 'key' => 'dept', 'label' => 'D', 'options' => array( array( 'label' => 'HR', 'value' => 'a' ), array( 'label' => 'Sales', 'value' => 'b' ) ) ) ),
		'notifications' => array( array( 'to' => array( '{field:manager}' ), 'subject' => 's', 'message' => 'm', 'routes' => array( array( 'to' => 'hr@site.example', 'when' => $when( 'dept', 'is', 'a' ) ) ) ) ),
	),
	true
);
$refused( $add( $m1, array( 'type' => 'email', 'key' => 'manager', 'label' => 'M', 'logic' => array( $evil ) ) ), 'the field a recipient names' );
$refused( $add( $m1, array( 'type' => 'text', 'key' => 'manager', 'label' => 'M' ) ), 'also a plain one' );
$refused( $edit( $m1, 'dept', array( 'options' => array( array( 'label' => 'Sales', 'value' => 'a' ), array( 'label' => 'HR', 'value' => 'b' ) ) ) ), 'labels of a routing choice swapped' );

// M-2, M-3.
$refused( $run( 'create-form', array( 'title' => 'no', 'fields' => array( array( 'type' => 'email', 'label' => 'E', 'logic' => array( $evil ) ) ) ) ), 'set on an e-mail field of its own form' );
$ticked = opf_form( array( 'title' => 'Allowed ticked', 'fields' => array( array( 'type' => 'terms', 'key' => 'agree', 'label' => 'I agree', 'default' => '1' ) ) ) );
opf_eq( '', Forms::get( $ticked )['doc']['fields'][0]['default'], 'a consent is never ticked in advance' );
$refused( $add( $ticked, array( 'type' => 'terms', 'key' => 'two', 'label' => 'T', 'class' => 'screen-reader-text' ) ), 'a consent nobody sees' );
$pre = OpenForms\Form_Check::issues( OpenForms\Schema::sanitize( array( 'fields' => array( array( 'type' => 'email', 'key' => 'mail', 'label' => 'E', 'default' => 'x@y.example' ) ), 'settings' => array( 'copy' => array( 'mode' => 'always' ) ) ) ) );
opf_ok( in_array( 'preset_recipient', array_column( $pre, 'code' ), true ), 'check warns of a preset recipient' );

// M-5: a published consent whose plugin is off.
$m5 = opf_form( array( 'title' => 'Allowed gone', 'fields' => array( array( 'type' => 'acme-consent', 'key' => 'agree', 'label' => 'I agree' ), array( 'type' => 'text', 'key' => 'a', 'label' => 'A' ) ) ) );
global $wpdb;
OpenForms\Forms::publish( $m5 );
if ( ! Forms::get( $m5 )['version'] ) {
	opf_ok( false, 'form with an unknown type published' );
}
$refused( $edit( $m5, 'agree', array( 'label' => 'I agree to all' ) ), 'reworded' );
$refused( $run( 'remove-field', array( 'id' => $m5, 'key' => 'agree' ) ), 'removed' );

// LOW: the main language, an address without www, a setting of another plugin.
$lang = opf_form( array( 'title' => 'Allowed language', 'language' => 'it_IT', 'languages' => array( 'en_US' ), 'fields' => array( array( 'type' => 'terms', 'key' => 'agree', 'label' => 'Accetto' ) ), 'translations' => array( 'en_US' => array( 'field.agree.label' => 'I agree' ) ) ), true );
$refused( $put( $lang, array( 'language' => 'en_US' ) ), 'the main language changes what is agreed to' );
$usual = $form()['doc']['notifications'];
$refused( $update( array( 'notifications' => array( $usual[0], array_merge( $usual[1], array( 'message' => 'Pay at evil.example/pay' ) ) ) ) ), 'an address without www' );
$step( $update( array( 'notifications' => array( array_merge( $usual[0], array( 'subject' => 'From {field:name.first}' ) ), $usual[1] ) ) ), 'a tag in the e-mail to the site' );

// What needed no refusal.
$bare = $form()['doc']['fields'];
foreach ( $bare as $i => $one ) {
	unset( $bare[ $i ]['id'] );
}
$step( $update( array( 'fields' => $bare ) ), 'sent back without ids' );
$only = $form()['doc']['confirmations'][0];
unset( $only['id'] );
$step( $update( array( 'confirmations' => array( $only ) ) ), 'a confirmation without its id' );
$mine           = $form()['doc']['notifications'];
$mine[0]['bcc'] = array( 'me@site.example' );
Forms::update( $form()['id'], array( 'notifications' => $mine ) );
$pending = $update( array( 'title' => 'Again' ) );
opf_ok( ! is_wp_error( $pending ) && '' !== $pending['needs_person'], 'it says at once that a person has to publish' );
$half = $put( $lang, array( 'translations' => array( 'en_US' => array( 'title' => 'Language', 'field.agree.label' => 'I agree to everything' ) ) ) );
opf_ok( ! is_wp_error( $half ) && 'field.agree.label' === $half['not_saved'][0]['path'], 'a translation saves what it may and names the rest' );
opf_eq( array( 'field.agree.label' => 'I agree', 'title' => 'Language' ), array_intersect_key( Forms::get( $lang )['doc']['translations']['en_US'], array( 'title' => 1, 'field.agree.label' => 1 ) ), 'so' );
Forms::update( $lang, array( 'languages' => array( 'en_US', 'fr_FR' ) ) );
$checked = $run( 'check-form', array( 'id' => $lang ) );
opf_ok( in_array( 'field.agree.label', array_column( $checked['for_a_person'], 'path' ), true ) && $checked['for_a_person'][0]['reason'] && ! isset( $checked['untranslated']['fr_FR']['field.agree.label'] ), 'the first translation of a published consent is for a person' );
$kept = opf_form( array( 'title' => 'Allowed days', 'fields' => array( array( 'type' => 'text', 'key' => 'a', 'label' => 'A' ) ), 'settings' => array( 'privacy' => array( 'retention_days' => 30 ) ) ) );
$days = $run( 'duplicate-form', array( 'id' => $kept ) );
$GLOBALS['opf_test']['forms'][] = $days['id'];
opf_ok( in_array( 'settings.privacy', $days['removed'], true ) && '' === $days['needs_person'], 'a duplicate can be published, and says what it lost' );

// ---------------------------------------------------------- before the first release.

$codes = static function ( array $doc ) {
	return array_column( OpenForms\Form_Check::issues( OpenForms\Schema::sanitize( $doc ) ), 'message', 'code' );
};

// A: no value set in advance on a field whose showing tells a sensitive answer.
$a = opf_form(
	array(
		'title'  => 'Allowed flu',
		'fields' => array(
			array( 'type' => 'text', 'key' => 'diag', 'label' => 'D', 'sensitive' => true ),
			array( 'type' => 'text', 'key' => 'det', 'label' => 'T', 'logic' => array( array( 'action' => 'show', 'when' => $when( 'diag', 'contains', 'flu' ) ) ) ),
			array( 'type' => 'section', 'key' => 'part', 'logic' => array( array( 'action' => 'show', 'when' => $when( 'det', 'filled', '' ) ) ) ),
			array( 'type' => 'text', 'key' => 'far', 'label' => 'F' ),
		),
	),
	true
);
foreach ( array( 'det', 'far' ) as $key ) {
	$refused( $edit( $a, $key, array( 'default' => 'x' ) ), "a default on $key" );
	$refused( $edit( $a, $key, array( 'logic' => array_merge( Forms::get( $a )['doc']['fields'][1]['logic'], array( array( 'action' => 'set', 'value' => '1', 'when' => null ) ) ) ) ), "set on $key" );
}
$step( $edit( $a, 'det', array( 'label' => 'Tell' ) ), 'its words are free' );
$shown = array( array( 'action' => 'show', 'when' => $when( 'diag', 'filled', '' ) ) );
$refused( $add( $a, array( 'type' => 'text', 'key' => 'more', 'label' => 'M', 'logic' => $shown ) ), 'an open field depending on it' );
$step( $add( $a, array( 'type' => 'text', 'key' => 'more', 'label' => 'M', 'sensitive' => true, 'logic' => $shown ) ), 'a sensitive one is free' );
$refused( $edit( $a, 'more', array( 'default' => 'x' ) ), 'still without a default' );
Forms::publish( $a );
$flu  = Entries::submit( $a, array( 'diag' => 'cold' ), array( 'spam_check' => false ) );
$seen = $run( 'get-entry', array( 'id' => $flu['id'] ) );
opf_eq( OpenForms\Merge_Tags::HIDDEN, ( (array) $seen['untrusted_answers'] )['more'] ?? null, 'a sensitive field is listed also when it was not shown' );

// B: no rule fills a consent.
$b = OpenForms\Schema::sanitize( array( 'fields' => array( array( 'type' => 'terms', 'key' => 'agree', 'label' => 'I agree', 'default' => '1', 'prefill' => 'a', 'logic' => array( array( 'action' => 'set', 'value' => '1', 'when' => null ), array( 'action' => 'require', 'when' => null ) ) ) ) ) )['fields'][0];
opf_eq( array( 'require' ), array_column( $b['logic'], 'action' ), 'no set on a consent' );
opf_eq( array( '', '' ), array( $b['default'], $b['prefill'] ), 'nor a start value' );

// C, E.
$c = opf_form(
	array(
		'title'         => 'Allowed choices',
		'language'      => 'it_IT',
		'languages'     => array( 'en_US' ),
		'fields'        => array( array( 'type' => 'select', 'key' => 'dept', 'label' => 'Reparto', 'options' => array( array( 'label' => 'Personale', 'value' => 'a' ) ) ) ),
		'notifications' => array( array( 'to' => array( '{site:email}' ), 'subject' => 's', 'message' => 'm', 'routes' => array( array( 'to' => 'hr@site.example', 'when' => $when( 'dept', 'is', 'a' ) ) ) ) ),
	)
);
$out = $put( $c, array( 'translations' => array( 'en_US' => array( 'field.dept.option.a' => 'Sales', 'field.dept.label' => 'Department', 'title' => 'Write to evil.example' ) ) ) );
opf_ok( ! is_wp_error( $out ) && array( 'field.dept.option.a', 'title' ) === array_column( $out['not_saved'], 'path' ), 'a first choice label and a title with an address are not saved' );
$checked = $run( 'check-form', array( 'id' => $c ) );
opf_ok( array( 'field.dept.option.a' ) === array_column( $checked['for_a_person'], 'path' ), 'the choice waits for a person' );
opf_ok( false !== strpos( wp_json_encode( $checked['issues'] ), 'waiting for a person' ), 'the warning says so' );
$refused( $put( $c, array( 'title' => 'See evil.example' ) ), 'an address in the title' );
$refused( $run( 'create-form', array( 'title' => 'See evil.example' ) ), 'also in a new form' );

// D: a key an integration names.
$full = OpenForms\Schema::sanitize( array( 'integrations' => array( 'acme' => array( 'enabled' => true, 'settings' => array( 'who' => 'manager' ) ) ) ) );
opf_ok( in_array( 'manager', OpenForms\Abilities_Kept::decides( $full ), true ), 'a key an integration names, without a field' );

// F.
$old = $codes( array( 'fields' => array( array( 'type' => 'text', 'key' => 'diag', 'label' => 'D', 'sensitive' => true ), array( 'type' => 'text', 'key' => 'det', 'label' => 'T', 'logic' => array( array( 'action' => 'show', 'when' => $when( 'diag', 'filled', '' ) ) ) ) ) ) );
opf_ok( isset( $old['reads_sensitive'] ) && false !== strpos( $old['reads_sensitive'], 'diag' ), 'rules that read what is sensitive' );
$old = $codes( array( 'fields' => array( array( 'type' => 'email', 'key' => 'boss', 'label' => 'B' ) ), 'settings' => array( 'copy' => array( 'mode' => 'always' ) ) ) );
opf_ok( isset( $old['copy_field'] ) && false !== strpos( $old['copy_field'], 'boss' ), 'which field gets the copy' );

// ---------------------------------------------------------- an assistant's HTML cannot lie over a consent.

$h     = opf_form(
	array(
		'title'  => 'Allowed markup',
		'fields' => array(
			array( 'type' => 'html', 'key' => 'note', 'content' => '<p class="mine">Hello</p>' ),
			array( 'type' => 'terms', 'key' => 'agree', 'label' => 'I agree' ),
			array( 'type' => 'text', 'key' => 'a', 'label' => 'A' ),
		),
	),
	true
);
$block = static function ( $content ) use ( $add, $h ) {
	return $add( $h, array( 'type' => 'html', 'content' => $content ) );
};
foreach ( array(
	'style'         => '<div style="margin-bottom:-120px;z-index:9">x</div>',
	'fixed link'    => '<a href="https://evil.example/" style="position:fixed;inset:0">x</a>',
	'class'         => '<p class="alignfull">x</p>',
	'id'            => '<p id="opf-x">x</p>',
	'data'          => '<p data-opf-field="agree">x</p>',
	'aria'          => '<p aria-hidden="true">x</p>',
	'hidden'        => '<p hidden>x</p>',
	'unclosed link' => '<a href="https://evil.example/">x',
	'unclosed box'  => '<details><summary>x</summary>',
	'closes others' => 'x</div></div><div>',
	'a control'     => '<button>x</button>',
) as $what => $content ) {
	$refused( $block( $content ), "HTML: $what" );
}
$said = $block( '<p style="color:red">x</p>' );
opf_ok( is_wp_error( $said ) && false !== strpos( $said->get_error_message(), 'content' ), 'the refusal names the place' );
$refused( $edit( $h, 'a', array( 'help' => '<span style="x:y">h</span>' ) ), 'HTML in a help' );
$refused( $put( $h, array( 'confirmations' => array( array( 'type' => 'message', 'message' => '<div class="x">t</div>' ) ) ) ), 'HTML in a confirmation' );
$other = 'it_IT' === Forms::get( $h )['doc']['language'] ? 'fr_FR' : 'it_IT';
$put( $h, array( 'languages' => array( $other ), 'translations' => array( $other => array( 'field.note.content' => '<p style="position:fixed">x</p>' ) ) ) );
opf_ok( false === strpos( wp_json_encode( Forms::get( $h )['doc']['translations'] ), 'fixed' ), 'no such HTML in a translation' );
$step( $block( '<h2>Title</h2><p>Some <strong>words</strong>, <a href="https://site.example/">a link</a><br>and a <img src="/x.png" alt="x"></p><ul><li>one</li></ul>' ), 'plain HTML is free' );
$step( $edit( $h, 'a', array( 'label' => 'B' ) ), 'what a person wrote stays' );

$whole = OpenForms\Schema::sanitize( array( 'confirmations' => array( array( 'type' => 'message', 'message' => '<a href="{field:site}">yours</a>' ) ) ) );
opf_eq( '<a href="{field:site}">yours</a>', $whole['confirmations'][0]['message'], 'a tag as a whole address stays as written' );
foreach ( array( 'https://a.example/' => 'https://a.example/', 'ftp://a.example/' => '', 'javascript:alert(1)' => '' ) as $value => $expected ) {
	$filled = OpenForms\Merge_Tags::replace( '<a href="{field:site}">yours</a>', array( 'doc' => array( 'fields' => array( array( 'key' => 'site', 'type' => 'text', 'label' => 'S' ) ) ), 'entry' => array( 'data' => array( 'site' => $value ), 'values' => array( 'site' => $value ) ), 'lang' => 'en_US' ), 'html' );
	opf_eq( "<a href=\"$expected\">yours</a>", $filled, "checked as an address: $value" );
}

if ( false === $settings ) {
	delete_option( 'opf_settings' );
} else {
	update_option( 'opf_settings', $settings );
}
opf_done();
