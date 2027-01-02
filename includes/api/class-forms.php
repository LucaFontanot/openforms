<?php
/**
 * Forms, for other plugins.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Api;

use Liberonda\Forms\Fields as Registry;
use Liberonda\Forms\Form_Gate;
use Liberonda\Forms\Forms as Store;
use Liberonda\Forms\Renderer;
use Liberonda\Forms\Repeater\Rows;
use Liberonda\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Public, semantically versioned. PHP code is trusted: no method looks at the current user.
 * Check the capability (liberonda_forms_manage_forms) yourself when a person or a request is behind the call.
 *
 * A form is array( id, title, status, doc, version, revision, changed, entries, created_at,
 * updated_at ). Changes reach visitors only with publish().
 */
class Forms {

	/** Keys of a document that update() accepts. */
	const DOC_KEYS = array( 'title', 'language', 'languages', 'fields', 'settings', 'notifications', 'confirmations', 'design', 'translations', 'integrations' );

	/** Keys every field has. "id" is given by the plugin. */
	const FIELD_KEYS = array( 'key', 'type', 'label', 'help', 'placeholder', 'default', 'required', 'width', 'label_position', 'class', 'sensitive', 'errors', 'logic', 'options', 'prefill', 'icon', 'icon_position', 'tooltip', 'help_position', 'part_labels', 'part_placeholders', 'style' );

	/**
	 * One form. Does not check the current user.
	 *
	 * @param int $id Form.
	 * @return array|\WP_Error liberonda_forms_not_found.
	 */
	public static function get( $id ) {
		$form = Store::get( Args::id( $id ) );
		if ( ! $form ) {
			return self::missing();
		}
		$form['changed'] = Store::changed( $form );
		return $form;
	}

	/**
	 * Forms, newest first. Does not check the current user.
	 *
	 * @param array $args status, search, page, per_page (default 20, 0 for all).
	 * @return array|\WP_Error items (each a form without "changed"), total; liberonda_forms_invalid for a
	 *                         filter that is not understood.
	 */
	public static function query( array $args = array() ) {
		$args += array( 'per_page' => 20 );
		$status = isset( $args['status'] ) ? $args['status'] : '';
		if ( array_diff( array_keys( $args ), array( 'status', 'search', 'page', 'per_page' ) ) || ! Args::single( $args, array( 'status', 'search', 'page', 'per_page' ) ) || ! in_array( $status, array_merge( array( '' ), Store::STATUSES ), true ) ) {
			return Args::bad( __( 'The forms can be filtered by "status" (draft, published or closed), "search", "page" and "per_page".', 'liberonda-forms' ) );
		}
		return array(
			'items' => Store::all( $args ),
			'total' => Store::total( $args ),
		);
	}

	/**
	 * Stores a new draft. Does not check the current user.
	 *
	 * @param array $doc Document: title and fields at least.
	 * @return array|\WP_Error The form; liberonda_forms_unknown_key, liberonda_forms_field_type, liberonda_forms_unknown_setting,
	 *                         liberonda_forms_duplicate_key, liberonda_forms_invalid or liberonda_forms_not_saved.
	 */
	public static function create( array $doc ) {
		unset( $doc['schema'], $doc['translation_sources'] );
		$error = Form_Input::check_doc( $doc );
		if ( ! $error && Form_Gate::guarded() ) {
			$error = Form_Gate::refuse( Schema::sanitize( array() ), Schema::sanitize( $doc ) );
		}
		if ( $error ) {
			return $error;
		}
		$id = Store::create( $doc );
		return $id ? self::get( $id ) : self::not_saved();
	}

	/**
	 * Changes part of the working copy. Does not check the current user.
	 *
	 * "settings" is merged key by key (lists are replaced), "translations" text by text (an empty
	 * text removes one), "integrations" one integration at a time. Every other key is replaced.
	 *
	 * @param int    $id       Form.
	 * @param array  $changes  Keys of DOC_KEYS.
	 * @param string $revision The revision that was read; '' applies the changes to what is there.
	 * @return array|\WP_Error The form; liberonda_forms_not_found, liberonda_forms_unknown_key, liberonda_forms_field_type,
	 *                         liberonda_forms_unknown_setting, liberonda_forms_conflict or liberonda_forms_not_saved.
	 */
	public static function update( $id, array $changes, $revision = '' ) {
		// So that the document of get() can be given back.
		unset( $changes['schema'], $changes['translation_sources'] );
		$error = Form_Input::check_doc( $changes );
		if ( $error ) {
			return $error;
		}
		return self::change(
			$id,
			$revision,
			static function ( array $doc ) use ( $changes ) {
				foreach ( $changes as $key => $value ) {
					if ( 'settings' === $key ) {
						$doc[ $key ] = self::merge( $doc[ $key ], (array) $value );
					} elseif ( 'translations' === $key ) {
						foreach ( (array) $value as $locale => $texts ) {
							$had                    = isset( $doc[ $key ][ $locale ] ) ? (array) $doc[ $key ][ $locale ] : array();
							$doc[ $key ][ $locale ] = array_merge( $had, (array) $texts );
						}
					} elseif ( 'integrations' === $key ) {
						foreach ( (array) $value as $name => $item ) {
							$had                   = isset( $doc[ $key ][ $name ] ) ? (array) $doc[ $key ][ $name ] : array();
							$settings              = array_merge( isset( $had['settings'] ) ? (array) $had['settings'] : array(), isset( $item['settings'] ) ? (array) $item['settings'] : array() );
							$doc[ $key ][ $name ] = array_merge( $had, (array) $item, array( 'settings' => $settings ) );
						}
					} else {
						$doc[ $key ] = $value;
					}
				}
				return $doc;
			}
		);
	}

	/**
	 * Makes the working copy what visitors see. Does not check the current user.
	 *
	 * @param int    $id       Form.
	 * @param string $revision The revision that was read; '' publishes what is there.
	 * @return array|\WP_Error The form; liberonda_forms_not_found, liberonda_forms_conflict, liberonda_forms_invalid_form (data "issues")
	 *                         or liberonda_forms_not_saved.
	 */
	public static function publish( $id, $revision = '' ) {
		$form = self::get( $id );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		if ( ! is_scalar( $revision ) ) {
			return Args::bad();
		}
		if ( '' !== (string) $revision && $revision !== $form['revision'] ) {
			return self::conflict( $form['revision'], $form['updated_at'] );
		}
		$issues = Store::check( $form['doc'], $form['id'] );
		$errors = array_filter(
			$issues,
			static function ( $issue ) {
				return 'error' === $issue['level'];
			}
		);
		if ( $errors ) {
			return self::error(
				'liberonda_forms_invalid_form',
				__( 'The form has errors and was not published.', 'liberonda-forms' ) . ' ' . implode( ' ', array_column( $errors, 'message' ) ),
				422,
				array( 'issues' => $issues )
			);
		}
		return Store::publish( $form['id'], $revision, ! Form_Gate::guarded() ) ? self::get( $id ) : self::refused();
	}

	/**
	 * Sets draft, published or closed. A form never published cannot be set to published.
	 * Does not check the current user.
	 *
	 * @param int    $id     Form.
	 * @param string $status Status.
	 * @return array|\WP_Error The form; liberonda_forms_not_found or liberonda_forms_status.
	 */
	public static function set_status( $id, $status ) {
		$form = self::get( $id );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		if ( ! is_string( $status ) || ! Store::set_status( $form['id'], $status ) ) {
			return self::error( 'liberonda_forms_status', __( 'This status cannot be set. Use draft, published or closed; publish the form first.', 'liberonda-forms' ), 400 );
		}
		return self::get( $id );
	}

	/**
	 * Copies a form as a new draft. Does not check the current user.
	 *
	 * @param int $id Form.
	 * @return array|\WP_Error The new form; liberonda_forms_not_found or liberonda_forms_not_saved.
	 */
	public static function duplicate( $id ) {
		$form = self::get( $id );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$new = Store::duplicate( $form['id'] );
		return $new ? self::get( $new ) : self::not_saved();
	}

	/**
	 * Deletes a form with every entry, note and e-mail of it, for good. Does not check the
	 * current user.
	 *
	 * @param int $id Form.
	 * @return true|\WP_Error liberonda_forms_not_found.
	 */
	public static function delete( $id ) {
		return Store::delete( Args::id( $id ) ) ? true : self::missing();
	}

	/**
	 * Problems of a document: errors stop publishing, warnings do not. Nothing is saved.
	 * Does not check the current user.
	 *
	 * @param array|int $doc A document, or the id of a form for its working copy.
	 * @return array[]|\WP_Error Each with level, code, message, field; liberonda_forms_not_found.
	 */
	public static function check( $doc ) {
		if ( ! is_array( $doc ) ) {
			$form = self::get( $doc );
			return is_wp_error( $form ) ? $form : Store::check( $form['doc'], $form['id'] );
		}
		return Store::check( Schema::sanitize( $doc ) );
	}

	/**
	 * Adds a field to the working copy. Does not check the current user.
	 *
	 * @param int      $id       Form.
	 * @param array    $field    "type" and any of FIELD_KEYS and the settings of the type.
	 * @param int|null $position 0 puts it first; null, or a number past the end, puts it last.
	 * @param string   $revision As in update().
	 * @return array|\WP_Error The form, plus "field": the field as stored.
	 */
	public static function add_field( $id, array $field, $position = null, $revision = '' ) {
		unset( $field['id'] );
		$error = isset( $field['type'] ) ? Form_Input::check_field( $field ) : self::error( 'liberonda_forms_field_type', __( 'A field needs a "type".', 'liberonda-forms' ), 400 );
		if ( ! $error && null !== $position && ! is_numeric( $position ) ) {
			$error = Args::bad();
		}
		if ( $error ) {
			return $error;
		}
		$saved = array();
		$form  = self::change(
			$id,
			$revision,
			static function ( array $doc ) use ( $field, $position, &$saved ) {
				$known = array_column( Rows::flat( $doc['fields'] ), 'key' );
				foreach ( Rows::flat( array( $field ) ) as $one ) {
					if ( isset( $one['key'] ) && in_array( $one['key'], $known, true ) ) {
						return Form_Input::duplicate_key( $one['key'] );
					}
				}
				$count = count( $doc['fields'] );
				$index = null === $position ? $count : min( $count, max( 0, (int) $position ) );
				array_splice( $doc['fields'], $index, 0, array( $field ) );
				// Kept from what is saved: another save may move it before the form is read again.
				$doc   = Schema::sanitize( $doc );
				$saved = $doc['fields'][ $index ];
				return $doc;
			}
		);
		return is_wp_error( $form ) ? $form : $form + array( 'field' => $saved );
	}

	/**
	 * Changes one field of the working copy. Its key never changes. Does not check the current user.
	 *
	 * @param int    $id       Form.
	 * @param string $key      Key of the field.
	 * @param array  $changes  Settings to replace.
	 * @param string $revision As in update().
	 * @return array|\WP_Error The form, plus "field".
	 */
	public static function update_field( $id, $key, array $changes, $revision = '' ) {
		if ( ! is_string( $key ) ) {
			return Args::bad();
		}
		if ( isset( $changes['key'] ) && $changes['key'] !== $key ) {
			return self::error( 'liberonda_forms_invalid', __( 'The key of a field cannot be changed here: rules, e-mails and exports use it. Rename it in the form editor.', 'liberonda-forms' ), 400 );
		}
		unset( $changes['id'] );
		$saved = array();
		$form  = self::change(
			$id,
			$revision,
			static function ( array $doc ) use ( $key, $changes, &$saved ) {
				$index = array_search( $key, array_column( $doc['fields'], 'key' ), true );
				if ( false === $index ) {
					return self::unknown_field( $key );
				}
				$old   = $doc['fields'][ $index ];
				$type  = isset( $changes['type'] ) ? $changes['type'] : $old['type'];
				$error = $changes ? Form_Input::check_field( array( 'type' => $type ) + $changes ) : null;
				// The settings of a type whose plugin is off cannot be checked, only changed.
				if ( $error && ( $type !== $old['type'] || Registry::get( $type ) ) ) {
					return $error;
				}
				$others = array_diff( array_column( Rows::flat( $doc['fields'] ), 'key' ), array_column( Rows::flat( array( $old ) ), 'key' ) );
				foreach ( Rows::fields( array( 'type' => $type ) + $changes ) as $inner ) {
					if ( isset( $inner['key'] ) && ( $inner['key'] === $key || in_array( $inner['key'], $others, true ) ) ) {
						return Form_Input::duplicate_key( $inner['key'] );
					}
				}
				$doc['fields'][ $index ] = array_merge( $old, $changes );
				$doc                     = Schema::sanitize( $doc );
				$saved                   = $doc['fields'][ $index ];
				return $doc;
			}
		);
		return is_wp_error( $form ) ? $form : $form + array( 'field' => $saved );
	}

	/**
	 * Removes a field from the working copy. Answers already received keep it. Does not check the
	 * current user.
	 *
	 * @param int    $id       Form.
	 * @param string $key      Key of the field.
	 * @param string $revision As in update().
	 * @return array|\WP_Error The form; liberonda_forms_not_found, liberonda_forms_unknown_field, liberonda_forms_conflict or liberonda_forms_not_saved.
	 */
	public static function remove_field( $id, $key, $revision = '' ) {
		if ( ! is_string( $key ) ) {
			return Args::bad();
		}
		return self::change(
			$id,
			$revision,
			static function ( array $doc ) use ( $key ) {
				$index = array_search( $key, array_column( $doc['fields'], 'key' ), true );
				if ( false === $index ) {
					return self::unknown_field( $key );
				}
				array_splice( $doc['fields'], $index, 1 );
				return $doc;
			}
		);
	}

	/**
	 * How to put a form in a page. Does not check the current user.
	 *
	 * @param int $id Form.
	 * @return array|\WP_Error block (markup for the block editor), shortcode, php.
	 */
	public static function embed( $id ) {
		$form = self::get( $id );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		return array(
			'block'     => sprintf( '<!-- wp:liberonda-forms/form {"formId":%d} /-->', $form['id'] ),
			'shortcode' => sprintf( '[liberonda_forms id="%d"]', $form['id'] ),
			'php'       => sprintf( 'liberonda_forms_form( %d );', $form['id'] ),
		);
	}

	/**
	 * The HTML of a published form, with its scripts and styles queued. Does not check the
	 * current user.
	 *
	 * @param int   $id   Form.
	 * @param array $args design, class.
	 * @return string|\WP_Error liberonda_forms_not_found when the form is missing or not published.
	 */
	public static function render( $id, array $args = array() ) {
		$id = Args::id( $id );
		if ( ! Store::published( $id ) ) {
			return self::error( 'liberonda_forms_not_found', __( 'This form is not published.', 'liberonda-forms' ), 404 );
		}
		unset( $args['preview'] );
		return Renderer::form( $id, $args );
	}

	/** Read, change, write back; a save of somebody else in between is never overwritten. */
	private static function change( $id, $revision, callable $change ) {
		if ( ! is_scalar( $revision ) ) {
			return Args::bad();
		}
		for ( $try = 0; $try < 3; $try++ ) {
			$form = self::get( $id );
			if ( is_wp_error( $form ) ) {
				return $form;
			}
			if ( '' !== (string) $revision && $revision !== $form['revision'] ) {
				return self::conflict( $form['revision'], $form['updated_at'] );
			}
			$doc = $change( $form['doc'] );
			if ( ! is_wp_error( $doc ) && Form_Gate::guarded() ) {
				$refused = Form_Gate::refuse( $form['doc'], Schema::sanitize( $doc ) );
				$doc     = $refused ? $refused : $doc;
			}
			if ( is_wp_error( $doc ) ) {
				return $doc;
			}
			if ( Store::save( $form['id'], $doc, $form['revision'] ) ) {
				return self::get( $id );
			}
			if ( ! Store::conflict() ) {
				break;
			}
		}
		return self::refused();
	}

	private static function merge( array $base, array $over ) {
		foreach ( $over as $key => $value ) {
			$group        = is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && array_values( $value ) !== $value;
			$base[ $key ] = $group ? self::merge( $base[ $key ], $value ) : $value;
		}
		return $base;
	}

	private static function unknown_field( $key ) {
		/* translators: %s: field key. */
		return self::error( 'liberonda_forms_unknown_field', sprintf( __( 'The form has no field with the key "%s". Read the form to see its keys.', 'liberonda-forms' ), $key ), 404 );
	}

	private static function missing() {
		return self::error( 'liberonda_forms_not_found', __( 'This form does not exist.', 'liberonda-forms' ), 404 );
	}

	private static function refused() {
		$conflict = Store::conflict();
		return $conflict ? self::conflict( $conflict['revision'], $conflict['updated_at'] ) : self::not_saved();
	}

	private static function conflict( $revision, $updated_at ) {
		return self::error(
			'liberonda_forms_conflict',
			__( 'The form was changed in the meantime. Read it again, then repeat the change with the new revision.', 'liberonda-forms' ),
			409,
			array(
				'revision'   => $revision,
				'updated_at' => $updated_at,
			)
		);
	}

	private static function not_saved() {
		return self::error( 'liberonda_forms_not_saved', __( 'The form could not be saved.', 'liberonda-forms' ), 500 );
	}

	private static function error( $code, $message, $status, array $data = array() ) {
		return new \WP_Error( $code, $message, array( 'status' => $status ) + $data );
	}
}
