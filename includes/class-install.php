<?php
/**
 * Database schema, capabilities, activation and removal.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Install.
 */
class Install {

	const TABLES = array( 'forms', 'versions', 'entries', 'values', 'notes', 'mail', 'words', 'jobs', 'files', 'payments', 'drafts', 'marks', 'stats' );

	const CAPABILITIES = array( 'liberonda_forms_manage_forms', 'liberonda_forms_read_entries', 'liberonda_forms_manage_settings', 'liberonda_forms_translate_forms', 'liberonda_forms_refund_payments' );

	const EVENTS = array( 'liberonda_forms_mail_event', 'liberonda_forms_daily_event', 'liberonda_forms_domain_event', 'liberonda_forms_fonts_event', 'liberonda_forms_vault_sweep', 'liberonda_forms_confirm_event', 'liberonda_forms_payment_event', 'liberonda_forms_drafts_event', 'liberonda_forms_places_event' );

	/**
	 * Full table name.
	 *
	 * @param string $name Short name.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'liberonda_forms_' . $name;
	}

	/**
	 * Upgrades the schema when needed and keeps a network tidy.
	 */
	public static function init() {
		add_filter( 'wpmu_drop_tables', array( __CLASS__, 'filter_drop_tables' ) );
		add_filter( 'site_status_tests', array( Settings::class, 'health_tests' ) );
		add_action( 'wp_initialize_site', array( __CLASS__, 'prepare_site' ), 100 );
		// Every request comes here: only one of those arriving after an update changes the tables.
		if ( LIBERONDA_FORMS_DB_VERSION !== get_option( 'liberonda_forms_db_version' ) && Spam\Counter::lock( 'upgrade', 0 ) ) {
			self::upgrade();
			Spam\Counter::unlock( 'upgrade' );
		}
	}

	/**
	 * Activation hook.
	 *
	 * @param bool $network_wide Whether the plugin is activated on a whole network.
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 500,
				)
			) as $site_id ) {
				switch_to_blog( $site_id );
				self::upgrade();
				restore_current_blog();
			}
			return;
		}
		self::upgrade();
	}

	/**
	 * Deactivation hook: nothing stays scheduled. Data and settings are kept.
	 *
	 * @param bool $network_wide Whether the plugin is deactivated on a whole network.
	 */
	public static function deactivate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( $site_id );
				self::unschedule();
				restore_current_blog();
			}
			return;
		}
		self::unschedule();
	}

	/**
	 * Removes every scheduled event of the plugin, whatever its arguments.
	 */
	private static function unschedule() {
		foreach ( self::EVENTS as $hook ) {
			wp_unschedule_hook( $hook );
		}
		// State of the queue without WP-Cron: of no use to a plugin that no longer runs.
		delete_option( 'liberonda_forms_view_at' );
		foreach ( array( 'liberonda_forms_mail_down', 'liberonda_forms_queue_ran', 'liberonda_forms_cron_asked' ) as $name ) {
			delete_transient( $name );
		}
	}

	/**
	 * Creates or updates tables, capabilities and options of the current site.
	 */
	public static function upgrade() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$collate = $wpdb->get_charset_collate();
		$t       = array();
		foreach ( self::TABLES as $name ) {
			$t[ $name ] = self::table( $name );
		}

		self::drop_full_index( $t['values'] );

		dbDelta(
			array(
				"CREATE TABLE {$t['forms']} (
  id bigint(20) unsigned NOT NULL auto_increment,
  title text NOT NULL,
  status varchar(20) NOT NULL default 'draft',
  doc longtext NOT NULL,
  version int(10) unsigned NOT NULL default 0,
  created_by bigint(20) unsigned NOT NULL default 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY status (status)
) $collate;",
				"CREATE TABLE {$t['versions']} (
  id bigint(20) unsigned NOT NULL auto_increment,
  form_id bigint(20) unsigned NOT NULL,
  version int(10) unsigned NOT NULL,
  doc longtext NOT NULL,
  created_by bigint(20) unsigned NOT NULL default 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY form_version (form_id,version)
) $collate;",
				"CREATE TABLE {$t['entries']} (
  id bigint(20) unsigned NOT NULL auto_increment,
  form_id bigint(20) unsigned NOT NULL,
  version int(10) unsigned NOT NULL default 0,
  status varchar(20) NOT NULL default 'new',
  lang varchar(20) NOT NULL default '',
  data longtext NOT NULL,
  user_id bigint(20) unsigned NOT NULL default 0,
  email_hash varchar(64) NOT NULL default '',
  source_url text NOT NULL,
  ip varchar(45) default NULL,
  spam_score int(11) NOT NULL default 0,
  spam_reasons longtext NOT NULL,
  submission_key varchar(64) default NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY submission_key (submission_key),
  KEY form_status (form_id,status,created_at),
  KEY status_created (status,created_at),
  KEY email_hash (email_hash),
  KEY created_at (created_at)
) $collate;",
				"CREATE TABLE {$t['values']} (
  id bigint(20) unsigned NOT NULL auto_increment,
  entry_id bigint(20) unsigned NOT NULL,
  form_id bigint(20) unsigned NOT NULL,
  field_key varchar(100) NOT NULL,
  value varchar(190) NOT NULL default '',
  text_value longtext NOT NULL,
  PRIMARY KEY  (id),
  KEY entry_id (entry_id),
  KEY form_field_value (form_id,field_key(60),value(128))
) $collate;",
				"CREATE TABLE {$t['notes']} (
  id bigint(20) unsigned NOT NULL auto_increment,
  entry_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL default 0,
  kind varchar(10) NOT NULL default 'note',
  text text NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY entry_id (entry_id)
) $collate;",
				"CREATE TABLE {$t['mail']} (
  id bigint(20) unsigned NOT NULL auto_increment,
  entry_id bigint(20) unsigned NOT NULL default 0,
  form_id bigint(20) unsigned NOT NULL default 0,
  kind varchar(20) NOT NULL default 'notification',
  recipient text NOT NULL,
  subject text NOT NULL,
  body_html longtext NOT NULL,
  body_text longtext NOT NULL,
  headers longtext NOT NULL,
  status varchar(10) NOT NULL default 'queued',
  attempts int(10) unsigned NOT NULL default 0,
  last_error text NOT NULL,
  next_at datetime default NULL,
  created_at datetime NOT NULL,
  sent_at datetime default NULL,
  source varchar(20) NOT NULL default '',
  attach text NOT NULL,
  PRIMARY KEY  (id),
  KEY status_next (status,next_at),
  KEY entry_id (entry_id),
  KEY form_source (form_id,source)
) $collate;",
				"CREATE TABLE {$t['words']} (
  word char(16) NOT NULL,
  spam int(10) unsigned NOT NULL default 0,
  ham int(10) unsigned NOT NULL default 0,
  PRIMARY KEY  (word)
) $collate;",
				"CREATE TABLE {$t['jobs']} (
  id bigint(20) unsigned NOT NULL auto_increment,
  entry_id bigint(20) unsigned NOT NULL,
  form_id bigint(20) unsigned NOT NULL,
  integration varchar(64) NOT NULL,
  status varchar(10) NOT NULL default 'queued',
  attempts int(10) unsigned NOT NULL default 0,
  last_error text NOT NULL,
  next_at datetime NOT NULL,
  created_at datetime NOT NULL,
  done_at datetime default NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY entry_integration (entry_id,integration),
  KEY status_next (status,next_at)
) $collate;",
				"CREATE TABLE {$t['files']} (
  uid char(32) NOT NULL,
  form_id bigint(20) unsigned NOT NULL default 0,
  entry_id bigint(20) unsigned NOT NULL default 0,
  field_key varchar(40) NOT NULL,
  name varchar(190) NOT NULL,
  path varchar(80) NOT NULL,
  mime varchar(100) NOT NULL default '',
  network varchar(32) NOT NULL default '',
  size bigint(20) unsigned NOT NULL default 0,
  status varchar(10) NOT NULL default 'part',
  media_id bigint(20) unsigned NOT NULL default 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (uid),
  KEY entry_id (entry_id),
  KEY form_id (form_id),
  KEY status_created (status,created_at)
) $collate;",
				Payments\Store::schema( $collate ),
				"CREATE TABLE {$t['drafts']} (
  id bigint(20) unsigned NOT NULL auto_increment,
  token_hash char(64) NOT NULL,
  second_hash char(64) NOT NULL default '',
  form_id bigint(20) unsigned NOT NULL,
  version int(10) unsigned NOT NULL default 0,
  lang varchar(20) NOT NULL default '',
  data longtext NOT NULL,
  email_hash varchar(64) NOT NULL default '',
  sent_hash varchar(64) NOT NULL default '',
  source_url text NOT NULL,
  page int(10) unsigned NOT NULL default 0,
  shown tinyint(3) unsigned NOT NULL default 0,
  remind_at datetime default NULL,
  reminded_at datetime default NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  expires_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY second_hash (second_hash),
  KEY form_updated (form_id,updated_at),
  KEY email_hash (email_hash),
  KEY remind_at (remind_at),
  KEY expires_at (expires_at)
) $collate;",
				"CREATE TABLE {$t['marks']} (
  id bigint(20) unsigned NOT NULL auto_increment,
  entry_id bigint(20) unsigned NOT NULL,
  form_id bigint(20) unsigned NOT NULL,
  kind varchar(20) NOT NULL,
  mark varchar(100) NOT NULL default '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY entry_id (entry_id),
  KEY form_mark (form_id,kind,mark)
) $collate;",
				"CREATE TABLE {$t['stats']} (
  form_id bigint(20) unsigned NOT NULL,
  day date NOT NULL,
  kind varchar(16) NOT NULL,
  item varchar(100) NOT NULL default '',
  n int(10) unsigned NOT NULL default 0,
  PRIMARY KEY  (form_id,day,kind,item)
) $collate;",
			)
		);

		$role = get_role( 'administrator' );
		if ( $role ) {
			foreach ( self::CAPABILITIES as $cap ) {
				$role->add_cap( $cap );
			}
		}

		add_option( 'liberonda_forms_settings', array() );
		self::find_vault();
		Settings::secret();
		update_option( 'liberonda_forms_db_version', LIBERONDA_FORMS_DB_VERSION );
	}

	/** The files of visitors, their folders and what protected them: only names this plugin makes. */
	private static function remove_files( $folder ) {
		// phpcs:disable WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- The plugin is not loaded; a folder with something else in it stays.
		foreach ( is_dir( $folder ) ? (array) scandir( $folder ) : array() as $place ) {
			if ( ! preg_match( '/^[0-9a-f]{32}$/D', $place ) ) {
				continue;
			}
			foreach ( (array) scandir( $folder . '/' . $place ) as $name ) {
				if ( preg_match( '/^[0-9a-f]{32}\.(dat|jpg|png|webp)$/D', $name ) ) {
					wp_delete_file( $folder . '/' . $place . '/' . $name );
				}
			}
			@rmdir( $folder . '/' . $place );
		}
		foreach ( array( '.htaccess', 'index.php', 'web.config' ) as $name ) {
			if ( is_file( $folder . '/' . $name ) ) {
				wp_delete_file( $folder . '/' . $name );
			}
		}
		@rmdir( $folder );
		@rmdir( dirname( $folder ) );
		// phpcs:enable
	}

	/** The closed folders of the tab "After sending": one, unless a copy of another site was put here. */
	private static function vaults() {
		$uploads = wp_upload_dir( null, false );
		return array_values( array_filter( preg_grep( '~/liberonda-forms-private-[0-9a-f]{32}$~D', (array) glob( $uploads['basedir'] . '/liberonda-forms-private-*' ) ), 'is_dir' ) );
	}

	/** Its secret name always goes with the plugin, its files only with the data: installing again finds them. */
	private static function find_vault() {
		$found = get_option( 'liberonda_forms_vault' ) ? array() : self::vaults();
		if ( $found ) {
			add_option( 'liberonda_forms_vault', substr( $found[0], -32 ), '', false );
		}
	}

	/** One of them and all that is in it: its name is ours alone. */
	private static function remove_vault( $folder ) {
		// phpcs:disable WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- The plugin is not loaded.
		foreach ( is_dir( $folder ) && ! is_link( $folder ) ? array_diff( (array) scandir( $folder ), array( '.', '..' ) ) : array() as $name ) {
			$path = $folder . '/' . $name;
			if ( is_dir( $path ) && ! is_link( $path ) ) {
				self::remove_vault( $path );
			} else {
				wp_delete_file( $path );
			}
		}
		@rmdir( $folder );
		// phpcs:enable
	}

	/**
	 * Removes the index of version 1, which covered whole columns: dbDelta() compares indexes
	 * without their lengths and would leave it. dbDelta() then adds the new one.
	 *
	 * @param string $table Table of the values.
	 */
	private static function drop_full_index( $table ) {
		global $wpdb;
		// On a new site the table does not exist yet: nothing to print.
		$hidden = $wpdb->suppress_errors( true );
		$parts  = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $table ) ); // phpcs:ignore WordPress.DB
		foreach ( (array) $parts as $part ) {
			if ( 'form_field_value' === $part->Key_name && 'field_key' === $part->Column_name && null === $part->Sub_part ) { // phpcs:ignore WordPress.NamingConventions
				$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX form_field_value', $table ) ); // phpcs:ignore WordPress.DB
			}
		}
		$wpdb->suppress_errors( $hidden );
	}

	/**
	 * Prepares a new site of a network, so that its first visitor does not have to.
	 *
	 * @param \WP_Site $site New site.
	 */
	public static function prepare_site( $site ) {
		if ( ! isset( get_site_option( 'active_sitewide_plugins', array() )[ plugin_basename( LIBERONDA_FORMS_FILE ) ] ) ) {
			return;
		}
		switch_to_blog( $site->blog_id );
		self::upgrade();
		restore_current_blog();
	}

	/**
	 * Deletes the tables of a network site together with it. Runs while that site is current.
	 *
	 * @param string[] $tables Tables.
	 * @return string[]
	 */
	public static function filter_drop_tables( $tables ) {
		return array_merge( $tables, array_map( array( __CLASS__, 'table' ), self::TABLES ) );
	}

	/**
	 * Uninstall for one site. Runs without the plugin loaded: use nothing but this class.
	 */
	public static function uninstall() {
		global $wpdb;
		$settings = (array) get_option( 'liberonda_forms_settings', array() );
		// Keys and scheduled jobs are never left behind.
		delete_option( 'liberonda_forms_secret' );
		delete_option( 'liberonda_forms_words_key' );
		// The secret name of the folder for private files; the files themselves are data.
		delete_option( 'liberonda_forms_vault' );
		// State of the running plugin: a count of lost messages, when cron was seen, entry ids to check.
		delete_option( 'liberonda_forms_mail_lost' );
		// It holds the password of a mail server.
		delete_option( 'liberonda_forms_mail_server' );
		delete_option( 'liberonda_forms_unchecked' );
		delete_option( 'liberonda_forms_cron_seen' );
		delete_option( 'liberonda_forms_domain_queue' );
		delete_option( 'liberonda_forms_layers' );
		self::unschedule();
		// Transients only count and cache: they never outlive the plugin.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", '\_transient\_liberonda_forms\_%', '\_transient\_timeout\_liberonda_forms\_%' ) ); // phpcs:ignore WordPress.DB
		foreach ( $names as $name ) {
			delete_option( $name );
		}
		// Settings of integrations may hold API keys: they are secrets too.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", 'liberonda_forms\\_integration\\_%' ) ); // phpcs:ignore WordPress.DB
		foreach ( $names as $name ) {
			delete_option( $name );
		}
		// Rights given to other roles are undone; administrators keep theirs while the data stays.
		$keep = empty( $settings['delete_data'] );
		foreach ( array_keys( wp_roles()->roles ) as $name ) {
			$role = get_role( $name );
			foreach ( $keep && 'administrator' === $name ? array() : self::CAPABILITIES as $cap ) {
				$role->remove_cap( $cap );
			}
		}
		// Those that a plugin for roles gave to single persons.
		$key = $wpdb->get_blog_prefix() . 'capabilities';
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s", $key, '%"liberonda_forms\\_%' ) ); // phpcs:ignore WordPress.DB
		foreach ( $ids as $user_id ) {
			$user = new \WP_User( (int) $user_id );
			foreach ( array_intersect( self::CAPABILITIES, array_keys( (array) $user->caps ) ) as $cap ) {
				$user->remove_cap( $cap );
			}
		}
		if ( $keep ) {
			return;
		}
		// Fonts fetched for the forms.
		$uploads = wp_upload_dir( null, false );
		foreach ( array_merge( (array) glob( $uploads['basedir'] . '/liberonda-forms/fonts/*.css' ), (array) glob( $uploads['basedir'] . '/liberonda-forms/fonts/*.woff2' ) ) as $file ) {
			wp_delete_file( $file );
		}
		@rmdir( $uploads['basedir'] . '/liberonda-forms/fonts' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- Fails when it is not there or not empty.
		self::remove_files( $uploads['basedir'] . '/liberonda-forms/files' );
		foreach ( self::vaults() as $folder ) {
			self::remove_vault( $folder );
		}
		foreach ( self::TABLES as $name ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( $name ) ) ); // phpcs:ignore WordPress.DB
		}
		// liberonda_forms_mail_retry, liberonda_forms_job_retry and liberonda_forms_form_log_* are data, and go with the rest.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", 'liberonda_forms\_%' ) ); // phpcs:ignore WordPress.DB
		foreach ( $names as $name ) {
			delete_option( $name );
		}
		delete_metadata( 'user', 0, 'liberonda_forms_preferences', '', true );
	}
}
