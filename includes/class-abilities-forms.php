<?php
/**
 * What an assistant can do with forms.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Abilities_Schema as S;
use Liberonda\Forms\Api\Forms as Forms_Api;

defined( 'ABSPATH' ) || exit;

/**
 * Descriptions are English: they are read by assistants. Deleting a form is not offered.
 *
 * @internal
 */
class Abilities_Forms {

	/** Name => definition. */
	public static function definitions() {
		$id       = S::form_id();
		$revision = S::text( 'The "revision" that get-form gave. It stops you from overwriting a newer change.' );
		$out      = array();
		$add      = static function ( $name, $label, $description, $run, array $input, array $required, array $output, array $annotations ) use ( &$out ) {
			$out[ $name ] = compact( 'label', 'description', 'input', 'required', 'output', 'annotations' ) + array(
				'capability' => 'liberonda_forms_manage_forms',
				'run'        => array( self::class, $run ),
			);
		};
		$reads    = Abilities::reads();

		$add( 'list-field-types', __( 'List field types', 'liberonda-forms' ), 'Start here. The field types a form can be made of, with the settings of each (in "defaults"), and the integrations that can be switched on for a form.', 'types', array(), array(), S::object( array( 'types' => S::items( array( 'type' => 'object' ) ), 'integrations' => S::items( array( 'type' => 'object' ) ) ) ), $reads );
		$add( 'list-forms', __( 'List forms', 'liberonda-forms' ), 'The forms of the site, newest first.', 'index', array( 'status' => S::choice( array( 'draft', 'published', 'closed' ) ), 'search' => S::text( 'Part of the title.' ), 'page' => S::number( '', 1 ), 'per_page' => S::number( 'Default 20.', 1, 100 ) ), array(), S::object( array( 'items' => S::items( S::form() ), 'total' => S::number() ) ), $reads );
		$add( 'get-form', __( 'Read a form', 'liberonda-forms' ), 'One form: its document (fields, e-mails, confirmations, translations), its revision and everybody it sends e-mails to.', 'show', array( 'id' => $id ), array( 'id' ), S::form(), $reads );
		$add( 'create-form', __( 'Create a form', 'liberonda-forms' ), 'Stores a new form as a draft; visitors do not see it until publish-form. Its e-mail goes to "{site:email}", the address of the site (added when you give none). You cannot choose other recipients, a copy to the sender, redirects, integrations, limits, anti-bot or what is stored: a person does that in the panel. Example: {"title":"Contact us","fields":[{"type":"name","label":"Your name","required":true},{"type":"email","label":"E-mail","required":true},{"type":"textarea","label":"Message"}],"notifications":[{"to":["{site:email}"],"subject":"New message","message":"{all_fields}"}]}', 'create', S::document(), array( 'title' ), S::form(), Abilities::writes() );
		$add( 'update-form', __( 'Change a form', 'liberonda-forms' ), 'Changes the working copy. "needs_person" says when a person has to publish; "not_saved" names translations that only a person writes. Send only what changes: "settings" and "translations" are merged, every other part replaces the one there; keep the "id" of what you send back. Visitors see it after publish-form. You may change texts, translations, design, fields, rules that show, hide or require (none that reads a sensitive answer), and confirmation messages. Refused, because a person decides it: recipients and rules of e-mails, redirects, copy, integrations, storage and anti-bot settings, anything sensitive or a published consent, and fields whose value chooses a recipient or a redirect.', 'update', array( 'id' => $id, 'revision' => $revision ) + S::document(), array( 'id', 'revision' ), S::form(), Abilities::writes( true ) );
		$add( 'add-field', __( 'Add a field', 'liberonda-forms' ), 'Adds one field to the working copy. Example: {"id":1,"field":{"type":"select","label":"Reason","options":[{"label":"Sales"},{"label":"Other"}]},"position":2}', 'add_field', array( 'id' => $id, 'field' => S::field( array( 'type' ) ), 'position' => S::number( '0 is first; leave out for last.', 0 ), 'revision' => $revision ), array( 'id', 'field' ), S::form( array( 'field' => array( 'type' => 'object' ) ) ), Abilities::writes() );
		$add( 'update-field', __( 'Change a field', 'liberonda-forms' ), 'Replaces settings of one field, named by its key. The key itself cannot change.', 'update_field', array( 'id' => $id, 'key' => S::text( 'Key of the field.' ), 'changes' => S::field(), 'revision' => $revision ), array( 'id', 'key', 'changes' ), S::form( array( 'field' => array( 'type' => 'object' ) ) ), Abilities::writes( true ) );
		$add( 'remove-field', __( 'Remove a field', 'liberonda-forms' ), 'Removes one field from the working copy. Answers already received keep it.', 'remove_field', array( 'id' => $id, 'key' => S::text( 'Key of the field.' ), 'revision' => $revision ), array( 'id', 'key' ), S::form(), Abilities::writes( true ) );
		$add( 'check-form', __( 'Check a form', 'liberonda-forms' ), 'Problems of the working copy: missing labels, rules that point nowhere, missing translations, e-mails without recipient. "untranslated" gives, for each language, the paths without a translation and their original text. Run it before publish-form.', 'check', array( 'id' => $id ), array( 'id' ), S::object( array( 'issues' => S::issues(), 'can_publish' => S::flag(), 'untranslated' => S::map( S::map( S::text() ) ), 'for_a_person' => S::items( S::object( array( 'language' => S::text(), 'path' => S::text(), 'reason' => S::text() ) ), 'Translations only a person writes, in the panel.' ) ) ), $reads );
		$changes  = S::items( S::object( array( 'path' => S::text(), 'change' => S::choice( array( 'added', 'removed', 'changed' ) ), 'before' => S::text(), 'after' => S::text() ) ), 'Everything that differs from what visitors see now.' );
		$add( 'publish-form', __( 'Publish a form', 'liberonda-forms' ), 'Makes the working copy what visitors see. Somebody may have left unfinished changes in it: first call it with "dry_run": true, show the person "changes", and publish only when they agree. It refuses changes that only a person may make, and never puts a form that was taken off the site back.', 'publish', array( 'id' => $id, 'revision' => $revision, 'dry_run' => S::flag( 'Only say what would change.' ) ), array( 'id', 'revision' ), S::form( array( 'changes' => $changes, 'dry_run' => S::flag(), 'refused' => S::text( 'With dry_run: why it would be refused, or empty.' ), 'new_recipients' => S::items( S::text() ), 'new_redirects' => S::items( S::text() ), 'new_integrations' => S::items( S::text() ) ) ), Abilities::writes( false, true ) );
		$add( 'set-form-status', __( 'Close a form', 'liberonda-forms' ), '"closed" stops a form from taking entries, "draft" hides it. Only a person can open or show it again, in the panel.', 'set_status', array( 'id' => $id, 'status' => S::choice( array( 'draft', 'published', 'closed' ) ) ), array( 'id', 'status' ), S::form(), Abilities::writes( false, true ) );
		$add( 'duplicate-form', __( 'Duplicate a form', 'liberonda-forms' ), 'Copies a form as a new draft. E-mails go to the site only: other recipients, the copy to the sender, redirects and integrations are left out and named in "removed".', 'duplicate', array( 'id' => $id ), array( 'id' ), S::form( array( 'removed' => S::items( S::text() ) ) ), Abilities::writes() );
		$add( 'get-form-embed', __( 'Put a form in a page', 'liberonda-forms' ), 'The shortcode, the block and the PHP call that show the form. Put the shortcode or the block in the content of a page; it shows nothing until the form is published.', 'embed', array( 'id' => $id ), array( 'id' ), S::object( array( 'shortcode' => S::text(), 'block' => S::text(), 'php' => S::text(), 'published' => S::flag() ) ), $reads );
		$add( 'get-form-statistics', __( 'Count the entries of a form', 'liberonda-forms' ), 'Numbers only, no answers: entries by status, by day (UTC) and by language.', 'statistics', array( 'id' => $id, 'days' => S::number( 'How far back the days go. Default 30.', 1, 365 ) ), array( 'id' ), S::object( array( 'id' => S::number(), 'statuses' => S::map( S::number() ), 'per_day' => S::items( S::object( array( 'date' => S::text(), 'count' => S::number() ) ) ), 'languages' => S::items( S::object( array( 'language' => S::text(), 'count' => S::number() ) ) ) ) ), $reads );
		return $out;
	}

	public static function types() {
		return array(
			'types'        => array_map( array( self::class, 'maps_type' ), array_values( Api\Fields::types() ) ),
			'integrations' => array_values(
				array_map(
					static function ( $item ) {
						return array_intersect_key( $item, array_flip( array( 'id', 'name', 'description', 'settings', 'configured' ) ) );
					},
					// Services without a key would only fill the list.
					array_filter(
						Api\Integrations::all(),
						static function ( $item ) {
							return empty( $item['kind'] ) || $item['configured'];
						}
					)
				)
			),
		);
	}

	private static function maps_type( array $type ) {
		$type['parts']    = (object) $type['parts'];
		$type['defaults'] = (object) $type['defaults'];
		return $type;
	}

	public static function index( $input ) {
		$found = Forms_Api::query( (array) $input );
		return array(
			'items' => array_map(
				static function ( $form ) {
					return array_intersect_key( $form, array_flip( self::readable( array( 'id', 'title', 'status', 'version', 'revision', 'entries', 'updated_at' ) ) ) );
				},
				$found['items']
			),
			'total' => $found['total'],
		);
	}

	public static function show( $input ) {
		return self::shape( Forms_Api::get( $input['id'] ) );
	}

	public static function create( $input ) {
		$doc = (array) $input;
		if ( empty( $doc['notifications'] ) ) {
			// The usual e-mail to the site: a form nobody hears from is no use.
			$doc['notifications'] = array(
				array(
					'to'      => array( Abilities_Guard::OWN_ADDRESS ),
					'subject' => __( 'New message', 'liberonda-forms' ),
					'message' => '{all_fields}',
				),
			);
		}
		$error = self::refuse( $doc, array( 'fields' => array() ) );
		if ( $error ) {
			return $error;
		}
		$form = self::guarded(
			0,
			static function () use ( $doc ) {
				return Forms_Api::create( $doc );
			}
		);
		if ( ! is_wp_error( $form ) ) {
			self::log( $form['id'], __( 'Created through an AI assistant.', 'liberonda-forms' ) );
		}
		return self::shape( $form, true );
	}

	public static function update( $input ) {
		$changes = array_diff_key( (array) $input, array( 'id' => 1, 'revision' => 1 ) );
		$form    = Forms_Api::get( $input['id'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$changes = Abilities_Partial::with_ids( $changes, $form['doc'] );
		$error   = self::refuse( $changes, $form['doc'] );
		if ( $error ) {
			return $error;
		}
		$left = array();
		if ( isset( $changes['translations'] ) ) {
			$changes['translations'] = Abilities_Partial::translations( (array) $changes['translations'], $form['doc'], Abilities_Guard::versions( $form['id'] ), $left );
		}
		$saved = self::guarded(
			$form['id'],
			static function () use ( $form, $changes, $input ) {
				return Forms_Api::update( $form['id'], $changes, (string) $input['revision'] );
			}
		);
		if ( ! is_wp_error( $saved ) && $changes ) {
			/* translators: %s: names of the parts of a form. */
			self::log( $form['id'], sprintf( __( 'Changed through an AI assistant: %s.', 'liberonda-forms' ), implode( ', ', array_keys( $changes ) ) ) );
		}
		$out = self::shape( $saved, true );
		return is_wp_error( $out ) ? $out : $out + array( 'not_saved' => $left );
	}

	public static function add_field( $input ) {
		$form = Forms_Api::get( $input['id'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$field = (array) $input['field'];
		unset( $field['id'] );
		$error = self::refuse( array( 'fields' => array( $field ) ), $form['doc'] );
		if ( $error ) {
			return $error;
		}
		$saved = self::guarded(
			$form['id'],
			static function () use ( $form, $field, $input ) {
				return Forms_Api::add_field( $form['id'], $field, isset( $input['position'] ) ? (int) $input['position'] : null, isset( $input['revision'] ) ? $input['revision'] : '' );
			}
		);
		if ( ! is_wp_error( $saved ) ) {
			/* translators: %s: key of a field. */
			self::log( $form['id'], sprintf( __( 'Field "%s" added through an AI assistant.', 'liberonda-forms' ), $saved['field']['key'] ) );
		}
		return self::shape( $saved, true );
	}

	public static function update_field( $input ) {
		$form = Forms_Api::get( $input['id'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$changes = (array) $input['changes'];
		$error = self::refuse_groups( $changes );
		if ( $error ) {
			return $error;
		}
		$saved = self::guarded(
			$form['id'],
			static function () use ( $form, $changes, $input ) {
				return Forms_Api::update_field( $form['id'], (string) $input['key'], $changes, isset( $input['revision'] ) ? $input['revision'] : '' );
			}
		);
		if ( ! is_wp_error( $saved ) ) {
			/* translators: %s: key of a field. */
			self::log( $form['id'], sprintf( __( 'Field "%s" changed through an AI assistant.', 'liberonda-forms' ), $input['key'] ) );
		}
		return self::shape( $saved, true );
	}

	public static function remove_field( $input ) {
		$saved = self::guarded(
			(int) $input['id'],
			static function () use ( $input ) {
				return Forms_Api::remove_field( $input['id'], (string) $input['key'], isset( $input['revision'] ) ? $input['revision'] : '' );
			}
		);
		if ( ! is_wp_error( $saved ) ) {
			/* translators: %s: key of a field. */
			self::log( $saved['id'], sprintf( __( 'Field "%s" removed through an AI assistant.', 'liberonda-forms' ), $input['key'] ) );
		}
		return self::shape( $saved, true );
	}

	public static function check( $input ) {
		$issues = Forms_Api::check( (int) $input['id'] );
		if ( is_wp_error( $issues ) ) {
			return $issues;
		}
		// The paths to translate, with the original text of each, ready for update-form.
		$doc   = Forms_Api::get( $input['id'] )['doc'];
		$texts = Schema::texts( $doc );
		$todo  = array();
		foreach ( $doc['languages'] as $locale ) {
			$missing = array_intersect_key( $texts, array_flip( Schema::missing( $doc, $locale ) ) );
			if ( $missing ) {
				$todo[ $locale ] = $missing;
			}
		}
		$person = Abilities_Partial::for_a_person( $doc, Abilities_Guard::versions( (int) $input['id'] ), $todo );
		return array(
			'for_a_person' => $person,
			'issues'       => Abilities_Partial::waiting( $issues, $doc, $person ),
			'can_publish'  => ! in_array( 'error', array_column( $issues, 'level' ), true ),
			'untranslated' => (object) $todo,
		);
	}

	public static function publish( $input ) {
		$id   = (int) $input['id'];
		$form = Forms_Api::get( $id );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		if ( (string) $input['revision'] !== $form['revision'] ) {
			return new \WP_Error( 'liberonda_forms_conflict', __( 'The form was changed in the meantime. Read it again, then repeat the change with the new revision.', 'liberonda-forms' ), array( 'status' => 409, 'revision' => $form['revision'] ) );
		}
		$versions = Abilities_Guard::versions( $id );
		$before   = $versions ? end( $versions ) : null;
		$status   = $form['status'];
		$refused  = $versions && 'published' !== $status
			? new \WP_Error( 'liberonda_forms_closed', __( 'This form was taken off the site. Only a person can put it live again, in the Liberonda Forms panel.', 'liberonda-forms' ), array( 'status' => 403 ) )
			: Abilities_Guard::refuse( $before, $form['doc'], $versions, true );
		if ( ! empty( $input['dry_run'] ) ) {
			return self::publication( $form, $before, $form['doc'], $status ) + array(
				'dry_run' => true,
				'refused' => $refused ? $refused->get_error_message() : '',
			);
		}
		if ( $refused ) {
			return $refused;
		}
		// What was judged is what is published: the revision is checked again under the lock.
		$published = self::guarded(
			0,
			static function () use ( $id, $input ) {
				return Forms_Api::publish( $id, (string) $input['revision'] );
			},
			false
		);
		if ( is_wp_error( $published ) ) {
			return $published;
		}
		self::log( $id, __( 'Published through an AI assistant.', 'liberonda-forms' ) );
		// The version visitors see, not the working copy: another editor may have saved since.
		$live = Forms::published( $id );
		return self::publication( $published, $before, $live ? $live : $published['doc'], $status ) + array(
			'dry_run' => false,
			'refused' => '',
		);
	}

	/** The answer of publish-form: what $next changes, seen from what was published before. */
	private static function publication( array $form, $before, array $next, $status ) {
		$changes = Abilities_Changes::between( $before ? $before : array(), $next );
		if ( 'published' !== $status ) {
			array_unshift(
				$changes,
				array(
					'path'   => 'status',
					'change' => 'changed',
					'before' => $status,
					'after'  => 'published',
				)
			);
		}
		return self::shape( $form ) + array(
			'changes'          => $changes,
			'new_recipients'   => array_values( array_diff( self::recipients( $next ), $before ? self::recipients( $before ) : array() ) ),
			'new_redirects'    => array_values( array_diff( self::redirects( $next ), $before ? self::redirects( $before ) : array() ) ),
			'new_integrations' => array_values( array_diff( self::switched_on( $next ), $before ? self::switched_on( $before ) : array() ) ),
		);
	}

	/** Runs a write of the API with the limits of an assistant. $check false: only never reopen. */
	private static function guarded( $id, callable $work, $check = true ) {
		$versions = $id && $check ? Abilities_Guard::versions( $id ) : array();
		return Form_Gate::during(
			static function ( array $before, array $after ) use ( $id, $versions, $check ) {
				// A form that is not there yet starts from nothing.
				return $check ? Abilities_Guard::refuse( $id ? $before : null, $after, $versions ) : null;
			},
			$work
		);
	}

	public static function set_status( $input ) {
		$form = Forms_Api::get( $input['id'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		// Closing is safe; putting back on the site is a decision of a person.
		if ( 'published' === $input['status'] && 'published' !== $form['status'] ) {
			return new \WP_Error( 'liberonda_forms_panel_only', __( '"status" cannot be set to "published" by an assistant: only a person puts a form that was taken off the site live again, in the Liberonda Forms panel. A form never published is published with publish-form.', 'liberonda-forms' ), array( 'status' => 403 ) );
		}
		$form = Forms_Api::set_status( $input['id'], $input['status'] );
		if ( ! is_wp_error( $form ) ) {
			/* translators: %s: status of a form. */
			self::log( $form['id'], sprintf( __( 'Status set to "%s" through an AI assistant.', 'liberonda-forms' ), $input['status'] ) );
		}
		return self::shape( $form );
	}

	public static function duplicate( $input ) {
		$form = Forms_Api::get( $input['id'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$removed = array();
		$doc     = Abilities_Copy::of( $form['doc'], Abilities_Guard::versions( $form['id'] ), $removed );
		$copy    = Forms_Api::create( $doc );
		if ( is_wp_error( $copy ) ) {
			return $copy;
		}
		/* translators: %d: number of a form. */
		self::log( $copy['id'], sprintf( __( 'Copied from form %d through an AI assistant.', 'liberonda-forms' ), $form['id'] ) );
		return self::shape( $copy, true ) + array( 'removed' => $removed );
	}

	public static function embed( $input ) {
		$out = Forms_Api::embed( $input['id'] );
		return is_wp_error( $out ) ? $out : $out + array( 'published' => (bool) Forms::published( (int) $input['id'] ) );
	}

	public static function statistics( $input ) {
		if ( ! current_user_can( 'liberonda_forms_read_entries' ) ) {
			return new \WP_Error( 'liberonda_forms_forbidden', __( 'You are not allowed to read entries.', 'liberonda-forms' ), array( 'status' => 403 ) );
		}
		$form = Forms_Api::get( $input['id'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$numbers              = Entries::statistics( $form['id'], isset( $input['days'] ) ? (int) $input['days'] : 30 );
		$numbers['statuses']  = (object) $numbers['statuses'];
		return array( 'id' => $form['id'] ) + $numbers;
	}

	/** Keys of a form that this person may be told: how many entries it has is for those who read them. */
	private static function readable( array $keys ) {
		return current_user_can( 'liberonda_forms_read_entries' ) ? $keys : array_diff( $keys, array( 'entries' ) );
	}

	private static function log( $id, $text ) {
		Form_Log::add( $id, $text );
	}

	/** Everybody the switched on e-mails of a document go to. */
	private static function recipients( array $doc ) {
		$out = array();
		foreach ( $doc['notifications'] as $item ) {
			if ( ! $item['enabled'] ) {
				continue;
			}
			$out = array_merge( $out, $item['to'], $item['cc'], $item['bcc'], array_column( $item['routes'], 'to' ) );
		}
		return array_values( array_unique( array_filter( $out, 'strlen' ) ) );
	}

	private static function redirects( array $doc ) {
		$out = array();
		foreach ( $doc['confirmations'] as $item ) {
			if ( 'url' === $item['type'] && '' !== $item['url'] ) {
				$out[] = $item['url'];
			} elseif ( 'page' === $item['type'] && $item['page_id'] ) {
				$out[] = (string) get_permalink( $item['page_id'] );
			}
		}
		return array_values( array_unique( $out ) );
	}

	private static function switched_on( array $doc ) {
		$out = array();
		foreach ( isset( $doc['integrations'] ) ? (array) $doc['integrations'] : array() as $id => $item ) {
			if ( ! empty( $item['enabled'] ) ) {
				$out[] = (string) $id;
			}
		}
		return $out;
	}

	/** A form as an ability answers it. */
	private static function shape( $form, $with_issues = false ) {
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		// Only the parts an assistant can write: the rest is the plugin's own bookkeeping.
		$doc  = array_intersect_key( $form['doc'], array_flip( array_merge( array( 'schema' ), Forms_Api::DOC_KEYS ) ) );
		$maps = array(
			'design'       => (object) $doc['design'],
			'translations' => (object) $doc['translations'],
			'integrations' => (object) ( isset( $doc['integrations'] ) ? $doc['integrations'] : array() ),
		);
		$doc['fields'] = array_map( array( self::class, 'mapped' ), $doc['fields'] );
		$out = array_intersect_key( $form, array_flip( self::readable( array( 'id', 'title', 'status', 'version', 'revision', 'changed', 'entries', 'updated_at' ) ) ) );
		$out += array(
			'recipients' => self::recipients( $form['doc'] ),
			'doc'        => array_merge( $doc, $maps ),
		);
		if ( $with_issues ) {
			$out['issues']       = Forms::check( $form['doc'], $form['id'] );
			$out['needs_person'] = Abilities_Partial::needs_person( $form['id'], $form['doc'] );
		}
		if ( isset( $form['field'] ) ) {
			$out['field'] = self::mapped( $form['field'] );
		}
		return $out;
	}

	/** A field whose maps stay maps also when they are empty. */
	private static function mapped( array $field ) {
		$field['errors'] = (object) $field['errors'];
		if ( Repeater\Rows::fields( $field ) ) {
			$field['fields'] = array_map( array( self::class, 'mapped' ), $field['fields'] );
		}
		return $field;
	}

	/** What would be dropped or changed without a word is refused with a sentence. */
	private static function refuse( array $changes, array $doc ) {
		$fields = array();
		foreach ( isset( $changes['fields'] ) ? (array) $changes['fields'] : array() as $field ) {
			$field  = (array) $field;
			$inside = isset( $field['fields'] ) ? array_map(
				static function ( $inner ) {
					return (array) $inner;
				},
				(array) $field['fields']
			) : array();
			$fields = array_merge( $fields, array( $field ), $inside );
		}
		$had = array_column( Repeater\Rows::flat( $doc['fields'] ), 'type', 'id' );
		foreach ( $fields as $field ) {
			// A type that is not there is only taken back as it was.
			$type = isset( $field['type'] ) ? (string) $field['type'] : '';
			$id   = isset( $field['id'] ) ? (string) $field['id'] : '';
			if ( ! Fields::get( $type ) && ( ! isset( $had[ $id ] ) || $had[ $id ] !== $type ) ) {
				/* translators: %s: name of a field type. */
				return new \WP_Error( 'liberonda_forms_field_type', sprintf( __( 'There is no field type "%s". list-field-types gives the types.', 'liberonda-forms' ), $type ), array( 'status' => 400 ) );
			}
			$error = self::refuse_groups( $field );
			if ( $error ) {
				return $error;
			}
		}
		foreach ( isset( $changes['notifications'] ) ? (array) $changes['notifications'] : array() as $item ) {
			$groups = array_column( isset( $item['routes'] ) ? (array) $item['routes'] : array(), 'when' );
			$groups[] = isset( $item['when'] ) ? $item['when'] : null;
			$error = self::refuse_rules( $groups );
			if ( $error ) {
				return $error;
			}
		}
		$error = self::refuse_rules( array_column( isset( $changes['confirmations'] ) ? (array) $changes['confirmations'] : array(), 'when' ) );
		if ( $error ) {
			return $error;
		}
		foreach ( array_keys( isset( $changes['integrations'] ) ? (array) $changes['integrations'] : array() ) as $id ) {
			if ( ! Integrations::get( $id ) && ! isset( $doc['integrations'][ $id ] ) ) {
				/* translators: %s: id of an integration. */
				return new \WP_Error( 'liberonda_forms_not_found', sprintf( __( 'There is no integration "%s". list-field-types gives the integrations.', 'liberonda-forms' ), $id ), array( 'status' => 404 ) );
			}
		}
		return empty( $changes['translations'] ) ? null : self::refuse_translations( $changes, $doc );
	}

	private static function refuse_groups( array $field ) {
		$groups = array_merge(
			array_column( isset( $field['logic'] ) ? (array) $field['logic'] : array(), 'when' ),
			array_column( isset( $field['options'] ) ? (array) $field['options'] : array(), 'when' )
		);
		return self::refuse_rules( $groups );
	}

	/** Nested groups are beyond what a schema here can say. */
	private static function refuse_rules( array $groups, $depth = 1 ) {
		foreach ( $groups as $group ) {
			foreach ( is_array( $group ) && isset( $group['rules'] ) ? (array) $group['rules'] : array() as $rule ) {
				$rule    = (array) $rule;
				$nested  = isset( $rule['rules'] ) || isset( $rule['match'] );
				$known   = $nested ? array( 'match', 'rules' ) : array( 'field', 'part', 'op', 'value' );
				$unknown = array_diff( array_keys( $rule ), $known );
				if ( $unknown || $depth > Schema::MAX_DEPTH || ( ! $nested && ( ! isset( $rule['field'], $rule['op'] ) || ! in_array( $rule['op'], Logic::OPERATORS, true ) ) ) ) {
					/* translators: %s: list of operators. */
					return new \WP_Error( 'liberonda_forms_rule', sprintf( __( 'A rule is {"field","op","value"} or a group {"match","rules"}, at most five deep. "op" is one of: %s.', 'liberonda-forms' ), implode( ', ', Logic::OPERATORS ) ), array( 'status' => 400 ) );
				}
				$error = $nested ? self::refuse_rules( array( $rule ), $depth + 1 ) : null;
				if ( $error ) {
					return $error;
				}
			}
		}
		return null;
	}

	private static function refuse_translations( array $changes, array $doc ) {
		$merged = array_merge( $doc, array_diff_key( $changes, array( 'translations' => 1, 'settings' => 1 ) ) );
		$merged = Schema::sanitize( $merged );
		$paths  = Schema::texts( $merged );
		foreach ( (array) $changes['translations'] as $locale => $texts ) {
			if ( ! in_array( $locale, $merged['languages'], true ) || $locale === $merged['language'] ) {
				/* translators: %s: locale. */
				return new \WP_Error( 'liberonda_forms_translation', sprintf( __( 'Put "%s" in "languages" before translating into it; the main language has no translations.', 'liberonda-forms' ), $locale ), array( 'status' => 400 ) );
			}
			$unknown = array_diff_key( (array) $texts, $paths );
			// A new field has no key until it is stored; its paths cannot be checked before.
			if ( $unknown && ! isset( $changes['fields'] ) && ! isset( $changes['notifications'] ) && ! isset( $changes['confirmations'] ) ) {
				/* translators: 1: names, 2: names. */
				return new \WP_Error( 'liberonda_forms_translation', sprintf( __( 'There is no text "%1$s". The paths of this form are: %2$s.', 'liberonda-forms' ), implode( '", "', array_keys( $unknown ) ), implode( ', ', array_keys( $paths ) ) ), array( 'status' => 400 ) );
			}
		}
		return null;
	}
}
