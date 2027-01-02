<?php
/**
 * Stored forms and their published versions.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Forms.
 */
class Forms {

	// Lists, totals and the shape of a form.
	use Form_Queries;

	const GROUP = 'liberonda_forms';

	const STATUSES = array( 'draft', 'published', 'closed' );

	// Bounds how long a persistent cache can serve something stale.
	const CACHE_TTL = HOUR_IN_SECONDS;

	// The column is for lists and search; the whole title stays in the document.
	const TITLE_LENGTH = 200;

	/**
	 * One form with its working copy.
	 *
	 * @param int $id Form id.
	 * @return array|null id, title, status, doc, version, revision, created_at, updated_at, entries.
	 */
	public static function get( $id ) {
		$row = self::row( $id );
		return $row ? self::hydrate( $row, self::count( $id ) ) : null;
	}

	/**
	 * Whether visitors see something else than the working copy.
	 *
	 * @param array $form As get() returns it.
	 * @return bool True also for a form never published.
	 */
	public static function changed( array $form ) {
		$live = $form['version'] ? self::version( $form['id'], $form['version'] ) : null;
		if ( ! $live ) {
			return true;
		}
		unset( $live['version'] );
		return wp_json_encode( $live ) !== wp_json_encode( $form['doc'] );
	}

	/**
	 * Stores a new draft.
	 *
	 * @param array $doc Document.
	 * @param array $from Stored document this one is a copy of: its CSS may stay.
	 * @return int Id, 0 on failure.
	 */
	public static function create( array $doc, array $from = array() ) {
		global $wpdb;
		$doc  = Custom_Css::keep( Schema::sanitize( $doc ), $from );
		$json = wp_json_encode( $doc );
		if ( false === $json ) {
			return 0;
		}
		$now = current_time( 'mysql', true );
		$ok  = $wpdb->insert(
			Install::table( 'forms' ),
			array(
				'title'      => mb_substr( $doc['title'], 0, self::TITLE_LENGTH, 'UTF-8' ),
				'status'     => 'draft',
				'doc'        => $json,
				'version'    => 0,
				'created_by' => get_current_user_id(),
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		$id  = $ok ? (int) $wpdb->insert_id : 0;
		wp_cache_delete( 'form_' . $id, self::GROUP );
		if ( $id ) {
			self::announce( 'liberonda_forms_form_created', $id, $doc );
		}
		return $id;
	}

	/**
	 * Saves the working copy. Visitors keep seeing the published version.
	 *
	 * @param int    $id       Form id.
	 * @param array  $doc      Document.
	 * @param string $revision The revision that was edited; '' writes over whatever is there.
	 * @param bool   $republish Also publish the result, when the form is published and nothing but
	 *                          this change then differs from what visitors see. Decided and done
	 *                          under the same lock as the save.
	 * @return bool False also when the stored copy has another revision: see conflict().
	 */
	public static function save( $id, array $doc, $revision = '', $republish = false ) {
		$given = (array) Cleaner::at( $doc, 'translation_sources', array() );
		$doc   = Schema::sanitize( $doc );
		if ( false === wp_json_encode( $doc ) ) {
			return false;
		}
		$version = 0;
		$saved   = (bool) Form_Lock::run(
			$id,
			$revision,
			static function ( $stored ) use ( $id, $given, $republish, &$doc, &$version ) {
				$live = $republish && self::is_live( $id, $stored );
				$doc  = Schema::restamp( $doc, self::decode( $stored ), $given );
				$doc  = Custom_Css::keep( $doc, self::decode( $stored ) );
				$json = wp_json_encode( $doc );
				$ok   = self::update(
					$id,
					array(
						'title' => mb_substr( $doc['title'], 0, self::TITLE_LENGTH, 'UTF-8' ),
						'doc'   => $json,
					)
				);
				if ( $ok && $live ) {
					$version = self::write_version( $id, $json );
				}
				return $ok;
			}
		);
		if ( $saved ) {
			self::announce( 'liberonda_forms_form_saved', (int) $id, $doc );
			self::published_now( (int) $id, $version );
		}
		return $saved;
	}

	/** Whether the form is published and visitors see the stored working copy. Read under the lock. */
	private static function is_live( $id, $stored ) {
		global $wpdb;
		$live = $wpdb->get_var( $wpdb->prepare( "SELECT v.doc FROM %i f JOIN %i v ON v.form_id = f.id AND v.version = f.version WHERE f.id = %d AND f.status = 'published' FOR UPDATE", Install::table( 'forms' ), Install::table( 'versions' ), $id ) ); // phpcs:ignore WordPress.DB
		return null !== $live && self::decode( $live ) === self::decode( $stored );
	}

	/**
	 * Makes the working copy the version visitors see. All or nothing.
	 *
	 * @param int    $id       Form id.
	 * @param string $revision The revision that was read; '' publishes whatever is there.
	 * @param bool   $reopen   False to leave a closed form as it is.
	 * @return int New version number. 0 when the form is missing, has another revision, check()
	 *             finds errors or the database refuses.
	 */
	public static function publish( $id, $revision = '', $reopen = true ) {
		$id      = (int) $id;
		$before  = '';
		$version = (int) Form_Lock::run(
			$id,
			$revision,
			static function ( $json ) use ( $id, $reopen, &$before ) {
				global $wpdb;
				// Under the lock: it is the status this publication replaces.
				$before = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id = %d', Install::table( 'forms' ), $id ) ); // phpcs:ignore WordPress.DB
				return 'closed' === $before && ! $reopen ? 0 : self::write_version( $id, $json );
			}
		);
		if ( $version && 'published' !== $before ) {
			self::announce( 'liberonda_forms_form_status_changed', $id, 'published', $before );
		}
		self::published_now( $id, $version );
		return $version;
	}

	/** After the commit of a new version: forget what was cached and tell the others. */
	private static function published_now( $id, $version ) {
		wp_cache_delete( 'version_' . $id . '_' . $version, self::GROUP );
		$live = $version ? self::version( $id, $version ) : null;
		if ( $live ) {
			unset( $live['version'] );
			self::announce( 'liberonda_forms_form_published', $id, $version, $live );
		}
	}

	/**
	 * What the stored copy is now, when it stopped the last save() or publish().
	 *
	 * @return array|null revision, updated_at.
	 */
	public static function conflict() {
		return Form_Lock::conflict();
	}

	/**
	 * The writes of publish(), inside its transaction.
	 *
	 * @param int    $id     Form id.
	 * @param string $stored The working copy, read under the lock.
	 * @return int Version, 0 when something is wrong.
	 */
	private static function write_version( $id, $stored ) {
		global $wpdb;
		$doc  = self::decode( $stored );
		$json = wp_json_encode( $doc );
		if ( false === $json || in_array( 'error', array_column( Form_Check::issues( $doc ), 'level' ), true ) ) {
			return 0;
		}
		$version = 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(version) FROM %i WHERE form_id = %d', Install::table( 'versions' ), $id ) ); // phpcs:ignore WordPress.DB
		$ok      = $wpdb->insert(
			Install::table( 'versions' ),
			array(
				'form_id'    => $id,
				'version'    => $version,
				'doc'        => $json,
				'created_by' => get_current_user_id(),
				'created_at' => current_time( 'mysql', true ),
			)
		);
		$ok      = $ok && self::update(
			$id,
			array(
				'status'  => 'published',
				'version' => $version,
			)
		);
		return $ok ? $version : 0;
	}

	/**
	 * Changes the status. A form never published cannot become published this way.
	 *
	 * @param int    $id     Form id.
	 * @param string $status draft, published or closed.
	 * @return bool
	 */
	public static function set_status( $id, $status ) {
		$row = self::row( $id );
		if ( ! $row || ! in_array( $status, self::STATUSES, true ) || ( 'published' === $status && ! $row['version'] ) ) {
			return false;
		}
		$id       = (int) $id;
		$previous = $row['status'];
		$ok       = self::update( $id, array( 'status' => $status ) );
		if ( $ok && $previous !== $status ) {
			self::announce( 'liberonda_forms_form_status_changed', $id, $status, $previous );
			if ( 'closed' === $status ) {
				self::announce( 'liberonda_forms_form_closed', $id );
			}
		}
		return $ok;
	}

	/**
	 * Copies a form as a new draft.
	 *
	 * @param int $id Form id.
	 * @return int New id, 0 on failure.
	 */
	public static function duplicate( $id ) {
		$form = self::get( $id );
		if ( ! $form ) {
			return 0;
		}
		$doc = $form['doc'];
		/* translators: %s: form title. */
		$doc['title'] = sprintf( __( '%s (copy)', 'liberonda-forms' ), $doc['title'] );
		return self::create( Restrictions::portable( $doc, 'copy' ), $form['doc'] );
	}

	/**
	 * Deletes a form with everything it received.
	 *
	 * @param int $id Form id.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		$row = self::row( $id );
		if ( ! $row ) {
			return false;
		}
		$id      = (int) $id;
		$entries = Install::table( 'entries' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE entry_id IN ( SELECT id FROM %i WHERE form_id = %d )', Install::table( 'notes' ), $entries, $id ) ); // phpcs:ignore WordPress.DB
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE form_id = %d OR entry_id IN ( SELECT id FROM %i WHERE form_id = %d )', Install::table( 'mail' ), $id, $entries, $id ) ); // phpcs:ignore WordPress.DB
		foreach ( array( 'values', 'entries', 'versions', 'jobs' ) as $table ) {
			$wpdb->delete( Install::table( $table ), array( 'form_id' => $id ) );
		}
		$wpdb->delete( Install::table( 'forms' ), array( 'id' => $id ) );
		// Messages still waiting for a row would be queued for a form that is gone.
		Mail_Spill::forget_form( $id );
		// So would runs of integrations that wait for a row.
		if ( class_exists( __NAMESPACE__ . '\\Integrations' ) ) {
			Integrations::forget_form( $id );
		}
		delete_option( 'liberonda_forms_form_log_' . $id );
		wp_cache_delete( 'form_' . $id, self::GROUP );
		for ( $version = 1; $version <= $row['version']; $version++ ) {
			wp_cache_delete( 'version_' . $id . '_' . $version, self::GROUP );
		}
		self::announce( 'liberonda_forms_form_deleted', $id );
		return true;
	}

	/**
	 * Tells other plugins, after the write and outside its transaction.
	 *
	 * @param string $hook    Action.
	 * @param mixed  ...$args Arguments.
	 */
	private static function announce( $hook, ...$args ) {
		if ( class_exists( __NAMESPACE__ . '\\Hooks' ) ) {
			Hooks::action( $hook, ...$args );
		}
	}

	/**
	 * What visitors see. A closed form keeps its document, so that the page can say it is closed:
	 * ask availability() before accepting anything.
	 *
	 * @param int $id Form id.
	 * @return array|null Document plus "version", null for a draft or a missing form.
	 */
	public static function published( $id ) {
		$row = self::row( $id );
		if ( ! $row || 'draft' === $row['status'] || ! $row['version'] ) {
			return null;
		}
		return self::version( $id, (int) $row['version'] );
	}

	/**
	 * One published version.
	 *
	 * @param int $id      Form id.
	 * @param int $version Version.
	 * @return array|null Document plus "version".
	 */
	public static function version( $id, $version ) {
		global $wpdb;
		$key  = 'version_' . (int) $id . '_' . (int) $version;
		$json = wp_cache_get( $key, self::GROUP );
		if ( false === $json ) {
			$json = $wpdb->get_var( $wpdb->prepare( 'SELECT doc FROM %i WHERE form_id = %d AND version = %d', Install::table( 'versions' ), $id, $version ) ); // phpcs:ignore WordPress.DB
			if ( null === $json ) {
				return null;
			}
			wp_cache_set( $key, $json, self::GROUP, self::CACHE_TTL );
		}
		return self::decode( $json ) + array( 'version' => (int) $version );
	}

	/**
	 * Whether a form accepts answers now.
	 *
	 * @param int   $id  Form id.
	 * @param array $doc Document.
	 * @return array open, reason ("", closed, early, late, full), left (int or null).
	 */
	public static function availability( $id, array $doc ) {
		$limit  = isset( $doc['settings']['limit'] ) ? $doc['settings']['limit'] : array();
		$row    = self::row( $id );
		$now    = current_time( 'Y-m-d H:i' );
		// A limit that cannot be read limits nothing.
		$most   = (int) Cleaner::whole( isset( $limit['entries'] ) ? $limit['entries'] : 0 );
		$left   = $most ? max( 0, $most - self::count( $id ) ) : null;
		$until  = empty( $limit['until'] ) ? '' : $limit['until'];
		$reason = '';
		if ( ! $row || 'published' !== $row['status'] ) {
			$reason = 'closed';
		} elseif ( ! empty( $limit['from'] ) && $now < $limit['from'] ) {
			$reason = 'early';
		} elseif ( '' !== $until && $now > ( 10 === strlen( $until ) ? $until . ' 23:59' : $until ) ) {
			$reason = 'late';
		} elseif ( 0 === $left ) {
			$reason = 'full';
		}
		return array(
			'open'   => '' === $reason,
			'reason' => $reason,
			'left'   => $left,
		);
	}

	/**
	 * Problems of a document for the editor. Errors stop publishing.
	 *
	 * @param array $doc     Clean document.
	 * @param int   $form_id Form, 0 when not known.
	 * @return array[] As Form_Check::issues() returns them, then the notes of other plugins.
	 */
	public static function check( array $doc, $form_id = 0 ) {
		return array_merge( array_values( Form_Check::issues( $doc ) ), Form_Notices::issues( $doc, $form_id ) );
	}

	/**
	 * Ready forms, translated.
	 *
	 * @return array Id => name, description, category, words, doc.
	 */
	public static function templates() {
		return Ready_Forms::all();
	}

	/**
	 * Database row, cached.
	 *
	 * @param int $id Form id.
	 * @return array|null
	 */
	private static function row( $id ) {
		global $wpdb;
		$id  = (int) $id;
		$row = wp_cache_get( 'form_' . $id, self::GROUP );
		if ( false === $row ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Install::table( 'forms' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
			if ( ! $row ) {
				return null;
			}
			wp_cache_set( 'form_' . $id, $row, self::GROUP, self::CACHE_TTL );
		}
		return $row;
	}

	/**
	 * Updates a row and forgets the cached one.
	 *
	 * @param int   $id   Form id.
	 * @param array $data Columns.
	 * @return bool
	 */
	private static function update( $id, array $data ) {
		global $wpdb;
		$data['updated_at'] = current_time( 'mysql', true );
		$ok                 = false !== $wpdb->update( Install::table( 'forms' ), $data, array( 'id' => (int) $id ) );
		wp_cache_delete( 'form_' . (int) $id, self::GROUP );
		return $ok;
	}

	/**
	 * Reads a stored document. Cleaning again fills what a newer release or add-on expects.
	 *
	 * @param string $json JSON.
	 * @return array
	 */
	private static function decode( $json ) {
		return Schema::sanitize( (array) json_decode( (string) $json, true ) );
	}
}
