<?php
/**
 * Install, settings, signing, languages, fields.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Fields;
use Liberonda\Forms\Install;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Settings;

global $wpdb;

// Tables, capabilities, options.
foreach ( Install::TABLES as $name ) {
	$table = Install::table( $name );
	liberonda_forms_eq( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ), "table $name" );
}
liberonda_forms_eq( $wpdb->prefix . 'liberonda_forms_forms', Install::table( 'forms' ), 'table name' );
foreach ( Install::CAPABILITIES as $cap ) {
	liberonda_forms_ok( get_role( 'administrator' )->has_cap( $cap ), "capability $cap" );
}
liberonda_forms_eq( LIBERONDA_FORMS_DB_VERSION, get_option( 'liberonda_forms_db_version' ), 'db version' );
$queries = array();
$spy     = static function ( $query ) use ( &$queries ) {
	if ( preg_match( '/^\s*(ALTER|CREATE|DROP)\b/i', $query ) ) {
		$queries[] = $query;
	}
	return $query;
};
add_filter( 'query', $spy );
Install::upgrade();
remove_filter( 'query', $spy );
liberonda_forms_eq( array(), $queries, 'a second upgrade changes no table' );
liberonda_forms_eq( '', $wpdb->last_error, 'no database error' );

// Settings.
$before = get_option( 'liberonda_forms_settings' );
update_option( 'liberonda_forms_settings', array() );
liberonda_forms_eq( 30, Settings::get( 'spam.challenge' ), 'default by path' );
liberonda_forms_eq( null, Settings::get( 'spam.nothing' ), 'unknown path' );
Settings::save(
	array(
		'spam'   => array(
			'challenge' => '45',
			'digest'    => 'weekly',
		),
		'design' => array( 'accent' => '#123456' ),
		'junk'   => 1,
	)
);
liberonda_forms_eq( 45, Settings::get( 'spam.challenge' ), 'saved as number' );
liberonda_forms_eq( 60, Settings::get( 'spam.quarantine' ), 'others kept' );
liberonda_forms_eq( 'daily', Settings::get( 'spam.digest' ), 'unknown digest' );
liberonda_forms_ok( ! array_key_exists( 'junk', Settings::get() ), 'unknown key dropped' );
Settings::save( array( 'spam' => null, 'mail' => 'x', 'privacy' => array( 'store_ip' => null ) ) );
liberonda_forms_eq( 45, Settings::get( 'spam.challenge' ), 'null does not reset a group' );
liberonda_forms_eq( array( 'accent' => '#123456' ), array_intersect_key( Settings::get( 'design' ), array( 'accent' => 1 ) ), 'design kept' );
Settings::save( array( 'design' => array() ) );

// Upgrade from database version 1, with rows: on tables of their own, the site is not touched.
// The options too: a request arriving meanwhile would see version 1 and upgrade the site itself.
global $wpdb;
$prefix       = $wpdb->prefix;
$options      = $wpdb->options;
$wpdb->prefix = 'lbfup' . wp_rand( 100, 999 ) . '_';
$wpdb->query( "CREATE TABLE {$wpdb->prefix}options LIKE $options" );
$wpdb->query( "INSERT INTO {$wpdb->prefix}options SELECT * FROM $options" );
$wpdb->options = $wpdb->prefix . 'options';
wp_cache_flush();
$collate      = $wpdb->get_charset_collate();
$values       = Liberonda\Forms\Install::table( 'values' );
$mail         = Liberonda\Forms\Install::table( 'mail' );
$wpdb->query( "CREATE TABLE $values (
  id bigint(20) unsigned NOT NULL auto_increment,
  entry_id bigint(20) unsigned NOT NULL,
  form_id bigint(20) unsigned NOT NULL,
  field_key varchar(40) NOT NULL,
  value varchar(190) NOT NULL default '',
  text_value longtext NOT NULL,
  PRIMARY KEY  (id),
  KEY entry_id (entry_id),
  KEY form_field_value (form_id,field_key,value)
) $collate" );
$long = str_repeat( 'k', 40 );
$row  = array( 'entry_id' => 1, 'form_id' => 2, 'field_key' => $long, 'value' => str_repeat( 'v', 190 ), 'text_value' => 'all of it' );
// Not through insert(), which would remember the old lengths for the rest of this request.
$wpdb->query( $wpdb->prepare( "INSERT INTO $values (entry_id,form_id,field_key,value,text_value) VALUES (%d,%d,%s,%s,%s)", array_values( $row ) ) );
update_option( 'liberonda_forms_db_version', '1' );
// Another request is upgrading: this one leaves the tables to it.
$other = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
$lock  = 'liberonda_forms_' . md5( DB_NAME . $wpdb->prefix . 'upgrade' );
$other->get_var( $other->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) );
Liberonda\Forms\Install::init();
liberonda_forms_eq( '1', get_option( 'liberonda_forms_db_version' ), 'one upgrade at a time' );
$other->get_var( $other->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
Liberonda\Forms\Install::init();
liberonda_forms_eq( LIBERONDA_FORMS_DB_VERSION, get_option( 'liberonda_forms_db_version' ), 'database version' );
liberonda_forms_eq( array_map( 'strval', $row ), array_diff_key( (array) $wpdb->get_row( "SELECT * FROM $values", ARRAY_A ), array( 'id' => 0 ) ), 'rows survive' );
$composed = $long . '.postcode';
$wpdb->insert( $values, array( 'field_key' => $composed ) + $row );
liberonda_forms_eq( 1, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $values WHERE field_key = %s", $composed ) ), 'key of a part is stored whole' );
liberonda_forms_eq( array( '', 'field_key:60', 'value:128' ), array_merge( array( (string) $wpdb->last_error ), array_map( static function ( $p ) { return $p->Column_name . ':' . $p->Sub_part; }, array_slice( $wpdb->get_results( "SHOW INDEX FROM $values WHERE Key_name = 'form_field_value'" ), 1 ) ) ), 'new index' );
Liberonda\Forms\Install::upgrade();
liberonda_forms_eq( '', $wpdb->last_error, 'a second run changes nothing' );

// Every index fits the 767 bytes of old row formats, every table is utf8mb4.
$long_indexes = array();
$charsets     = array();
foreach ( Liberonda\Forms\Install::TABLES as $name ) {
	$table = Liberonda\Forms\Install::table( $name );
	$types = array();
	foreach ( $wpdb->get_results( "SHOW COLUMNS FROM $table" ) as $column ) {
		$types[ $column->Field ] = $column->Type;
	}
	$bytes = array();
	foreach ( $wpdb->get_results( "SHOW INDEX FROM $table" ) as $part ) {
		$type   = $types[ $part->Column_name ];
		$length = preg_match( '/char\((\d+)\)/', $type, $m ) ? 4 * ( $part->Sub_part ? (int) $part->Sub_part : (int) $m[1] ) + 2 : 8;

		$bytes[ $part->Key_name ] = ( isset( $bytes[ $part->Key_name ] ) ? $bytes[ $part->Key_name ] : 0 ) + $length;
	}
	foreach ( $bytes as $key => $total ) {
		if ( $total > 767 ) {
			$long_indexes[] = "$name.$key $total";
		}
	}
	$charsets[] = strtok( (string) $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ) )->Collation, '_' );
}
liberonda_forms_eq( array(), $long_indexes, 'indexes' );
liberonda_forms_eq( array( $wpdb->has_cap( 'utf8mb4' ) ? 'utf8mb4' : 'utf8' ), array_values( array_unique( $charsets ) ), 'character set' );
foreach ( Liberonda\Forms\Install::TABLES as $name ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . Liberonda\Forms\Install::table( $name ) );
}
$wpdb->query( "DROP TABLE {$wpdb->options}" );
list( $wpdb->prefix, $wpdb->options ) = array( $prefix, $options );
wp_cache_flush();

// Limits of the anti-bot, when saving and when reading what an older release stored.
$kept = get_option( 'liberonda_forms_settings' );
$spam = static function ( $values ) {
	Settings::save( array( 'spam' => $values ) );
	$got = Settings::get( 'spam' );
	return array( $got['challenge'], $got['quarantine'], $got['min_seconds'] );
};
liberonda_forms_eq( array( 20, 20, 0 ), $spam( array( 'challenge' => 50, 'quarantine' => 1, 'min_seconds' => 0 ) ), 'lowest' );
liberonda_forms_eq( array( 100, 100, 60 ), $spam( array( 'challenge' => 500, 'quarantine' => 500, 'min_seconds' => 500 ) ), 'highest' );
liberonda_forms_eq( array( 10, 60, 3 ), $spam( array( 'challenge' => 0, 'quarantine' => 60, 'min_seconds' => 3 ) ), 'lowest challenge' );
foreach ( array( array( 45, 80, 2 ), array( 30, 60, 3 ), array( 20, 40, 4 ) ) as $level ) {
	liberonda_forms_eq( $level, $spam( array_combine( array( 'challenge', 'quarantine', 'min_seconds' ), $level ) ), 'level of the panel' );
}
update_option( 'liberonda_forms_settings', array( 'spam' => array( 'challenge' => 1, 'quarantine' => 5, 'min_seconds' => 900 ) ) );
liberonda_forms_eq( array( 10, 20, 60 ), array( Settings::get( 'spam.challenge' ), Settings::get( 'spam.quarantine' ), Settings::get( 'spam.min_seconds' ) ), 'raised when read' );
if ( false === $kept ) {
	delete_option( 'liberonda_forms_settings' );
} else {
	update_option( 'liberonda_forms_settings', $kept );
}
liberonda_forms_eq( array(), Settings::get( 'design' ), 'design replaced as a whole' );
update_option( 'liberonda_forms_settings', $before );

// Secret and tokens.
$secret = Settings::secret();
liberonda_forms_ok( strlen( $secret ) >= 32, 'secret length' );
liberonda_forms_eq( $secret, Settings::secret(), 'secret stable' );
liberonda_forms_ok( ! isset( wp_load_alloptions()['liberonda_forms_secret'] ), 'secret not autoloaded' );
$token = Settings::sign( 'copy', array( 'entry' => 7 ), 60 );
liberonda_forms_eq( 1, preg_match( '/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/', $token ), 'URL safe' );
liberonda_forms_eq( array( 'entry' => 7 ), Settings::unsign( 'copy', $token ), 'round trip' );
liberonda_forms_eq( null, Settings::unsign( 'receipt', $token ), 'other purpose' );
liberonda_forms_eq( null, Settings::unsign( 'copy', $token . 'x' ), 'tampered signature' );
liberonda_forms_eq( null, Settings::unsign( 'copy', 'x' . $token ), 'tampered body' );
liberonda_forms_eq( null, Settings::unsign( 'copy', Settings::sign( 'copy', array(), -1 ) ), 'expired' );
liberonda_forms_eq( null, Settings::unsign( 'copy', '' ), 'empty' );
liberonda_forms_eq( null, Settings::unsign( 'copy', 'a.b.c' ), 'malformed' );

// Languages.
$doc = array(
	'language'  => 'it_IT',
	'languages' => array( 'it_IT', 'en_US', 'fr_FR' ),
);
liberonda_forms_eq( 'en_US', Languages::pick( $doc, 'en_US' ), 'exact' );
liberonda_forms_eq( 'it_IT', Languages::pick( $doc, 'it_CH' ), 'same tongue' );
liberonda_forms_eq( 'en_US', Languages::pick( $doc, 'en_GB' ), 'same tongue, not main' );
liberonda_forms_eq( 'it_IT', Languages::pick( $doc, 'de_DE' ), 'main' );
liberonda_forms_ok( Languages::is_rtl( 'ar' ) && Languages::is_rtl( 'he_IL' ) && ! Languages::is_rtl( 'it_IT' ), 'rtl' );
liberonda_forms_ok( isset( Languages::site()[ get_locale() ] ), 'site language listed' );
liberonda_forms_ok( '' !== Languages::current(), 'current' );
$locale = determine_locale();
liberonda_forms_eq( 5, Languages::in( 'xx_XX', static function () {
	return 5;
} ), 'returns the result' );
try {
	Languages::in( 'en_US', static function () {
		throw new RuntimeException( 'x' );
	} );
} catch ( RuntimeException $e ) {
	liberonda_forms_eq( 'x', $e->getMessage(), 'exception passes' );
}
liberonda_forms_eq( $locale, determine_locale(), 'locale restored' );

// Fields.
$text = Fields::get( 'text' );
liberonda_forms_ok( $text instanceof Liberonda\Forms\Fields\Text, 'text registered' );
liberonda_forms_eq( null, Fields::get( 'nothing' ), 'unknown type' );
liberonda_forms_ok( isset( Fields::all()['text'] ), 'all' );
$field = array(
	'key'          => 'a',
	'errors'       => array(),
	'minlength'    => 3,
	'maxlength'    => 5,
	'placeholder'  => '"x"',
	'autocomplete' => '',
);
liberonda_forms_eq( 'a <b>b</b>', $text->parse( " a\r\n<b>b</b> ", $field ), 'parse one line' );
liberonda_forms_eq( '', $text->parse( array( 'a' ), $field ), 'parse array' );
liberonda_forms_eq( array(), $text->validate( '', $field, array( 'required' => false ) ), 'empty optional' );
liberonda_forms_ok( isset( $text->validate( '', $field, array( 'required' => true ) )['required'] ), 'required' );
liberonda_forms_ok( isset( $text->validate( 'ab', $field, array() )['minlength'] ), 'too short' );
liberonda_forms_ok( isset( $text->validate( 'abcdef', $field, array() )['maxlength'] ), 'too long' );
liberonda_forms_eq( array(), $text->validate( 'èèè', $field, array() ), 'characters, not bytes' );
$field['errors'] = array( 'required' => 'Say it' );
liberonda_forms_eq( array( 'required' => 'Say it' ), $text->validate( '', $field, array( 'required' => true ) ), 'own message' );
liberonda_forms_ok( ! $text->is_empty( '0' ) && $text->is_empty( array( '', array() ) ), 'is_empty' );
$html = $text->control(
	$field,
	'<"v">',
	array(
		'name'        => 'liberonda_forms[a]',
		'id'          => 'lbf-1-a',
		'form'        => 'lbf-1',
		'describedby' => 'h e',
		'invalid'     => true,
		'required'    => true,
	)
);
foreach ( array( 'name="liberonda_forms[a]"', 'id="lbf-1-a"', 'form="lbf-1"', 'aria-describedby="h e"', 'aria-invalid="true"', ' required', 'maxlength="5"', 'placeholder="&quot;x&quot;"', 'value="&lt;&quot;v&quot;&gt;"' ) as $piece ) {
	liberonda_forms_ok( false !== strpos( $html, $piece ), "control has $piece" );
}
liberonda_forms_eq( 'x', $text->format( 'x', $field, 'it_IT' ), 'format' );

/**
 * The names of the options, transients, hooks and user meta the plugin writes.
 */
function liberonda_forms_written_names( $root ) {
	$names = array_fill_keys( array( 'option', 'transient', 'hook', 'meta', 'unread' ), array() );
	$files = array( $root . '/liberonda-forms.php' );
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		$files[] = (string) $file;
	}
	$calls = '/\b(add_option|update_option|set_transient|set_site_transient|add_site_option|update_site_option|wp_schedule_event|wp_schedule_single_event|add_user_meta|update_user_meta|update_user_option)\(\s*(.*)/';
	foreach ( $files as $file ) {
		$code = file_get_contents( $file ); // phpcs:ignore
		preg_match_all( $calls, $code, $found, PREG_SET_ORDER );
		foreach ( $found as $call ) {
			list( , $function, $rest ) = $call;
			$args = array_map( 'trim', explode( ',', $rest ) );
			if ( 0 === strpos( $function, 'wp_schedule' ) ) {
				$kind = 'hook';
				$arg  = isset( $args[ 'wp_schedule_event' === $function ? 2 : 1 ] ) ? $args[ 'wp_schedule_event' === $function ? 2 : 1 ] : '';
			} elseif ( false !== strpos( $function, '_user_' ) ) {
				$kind = 'meta';
				$arg  = isset( $args[1] ) ? $args[1] : '';
			} else {
				$kind = false !== strpos( $function, 'transient' ) ? 'transient' : 'option';
				$arg  = $args[0];
			}
			// A property that holds a constant, a constant, a variable built from a text, then the text.
			if ( preg_match( '/^self::\$(\w+)/', $arg, $m ) && preg_match( '/static \$' . $m[1] . '\s*=\s*(self::\w+)/', $code, $held ) ) {
				$arg = $held[1];
			}
			if ( preg_match( '/^self::([A-Z_]+)/', $arg, $m ) && preg_match( '/const ' . $m[1] . "\s*=\s*('\w+')/", $code, $held ) ) {
				$arg = $held[1];
			}
			if ( preg_match( '/^\$(\w+)/', $arg, $m ) && preg_match( '/\$' . $m[1] . "\s*=\s*('\w+')/", $code, $held ) ) {
				$arg = $held[1];
			}
			if ( preg_match( "/^'(\w+)'/", $arg, $m ) ) {
				$names[ $kind ][ $m[1] ] = $m[1];
			} else {
				$names['unread'][] = basename( $file ) . ': ' . trim( $call[0] );
			}
		}
	}
	return array_map( 'array_values', $names );
}

// Deactivation and uninstall, on copies of the tables they write to: the site is not touched.
// The files are invented too, in a folder of their own.
$folder = trailingslashit( get_temp_dir() ) . 'lbf-uninstall-' . wp_generate_password( 8, false );
$moved  = static function ( $dirs ) use ( $folder ) {
	$dirs['basedir'] = $folder;
	return $dirs;
};
add_filter( 'upload_dir', $moved );
$vault = str_repeat( 'a1', 16 );
$files = array(
	"liberonda-forms/files/$vault/$vault.dat",
	'liberonda-forms/fonts/lora.css',
	'liberonda-forms/fonts/lora.woff2',
	"liberonda-forms-private-$vault/$vault.bin",
	"liberonda-forms-private-$vault/fonts/one.ttf",
);
$made  = static function () use ( $folder, $files ) {
	foreach ( $files as $file ) {
		wp_mkdir_p( dirname( "$folder/$file" ) );
		file_put_contents( "$folder/$file", 'x' ); // phpcs:ignore
	}
	file_put_contents( "$folder/photo.jpg", 'x' ); // phpcs:ignore
};
$there = static function () use ( $folder, $files ) {
	return array_values(
		array_filter(
			$files,
			static function ( $file ) use ( $folder ) {
				return file_exists( "$folder/$file" );
			}
		)
	);
};
global $wpdb;
$real = array( $wpdb->prefix, $wpdb->options, $wpdb->usermeta );
$temp = 'lbfun' . wp_rand( 100, 999 ) . '_';
$wpdb->query( "CREATE TABLE {$temp}options LIKE {$wpdb->options}" );
$wpdb->query( "INSERT INTO {$temp}options SELECT * FROM {$wpdb->options}" );
$wpdb->query( "CREATE TABLE {$temp}usermeta LIKE {$wpdb->usermeta}" );
$roles = wp_roles()->roles;
list( $wpdb->prefix, $wpdb->options, $wpdb->usermeta ) = array( $temp, $temp . 'options', $temp . 'usermeta' );
wp_cache_flush();
// The role option is named after the prefix.
update_option( $temp . 'user_roles', $roles );
$hooks    = Liberonda\Forms\Install::EVENTS;
$schedule = static function () use ( $hooks ) {
	foreach ( $hooks as $hook ) {
		wp_schedule_single_event( time() + 600, $hook );
		wp_schedule_single_event( time() + 900, $hook, array( 'now' ) );
		wp_schedule_single_event( time() + 900, $hook, array( 7 ) );
	}
};
$left     = static function () {
	$names = array();
	foreach ( (array) _get_cron_array() as $events ) {
		$names = array_merge( $names, preg_grep( '/^liberonda_forms_/', array_keys( (array) $events ) ) );
	}
	return array_values( array_unique( $names ) );
};
$stored   = static function () use ( $wpdb ) {
	return $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s ORDER BY option_name', $wpdb->options, '%liberonda_forms\_%' ) );
};
$fill     = static function () {
	update_option( 'liberonda_forms_mail_retry', array( 'a message' ), false );
	update_option( 'liberonda_forms_words_key', 'k', false );
	update_option( 'liberonda_forms_secret', str_repeat( 's', 64 ), false );
	set_transient( 'liberonda_forms_r_x', array( 1 ), 600 );
	set_transient( 'liberonda_forms_mx_y', 'no' );
};
$schedule();
liberonda_forms_eq( count( $hooks ), count( $left() ), 'events scheduled' );
Liberonda\Forms\Install::deactivate();
liberonda_forms_eq( array(), $left(), 'deactivation removes every event, whatever its arguments' );

$schedule();
$fill();
update_option( 'liberonda_forms_settings', array( 'delete_data' => false ) );
Liberonda\Forms\Install::uninstall();
liberonda_forms_eq( array(), $left(), 'uninstall removes the events' );
$kept = $stored();
liberonda_forms_eq( array(), array_values( preg_grep( '/_transient|liberonda_forms_secret|liberonda_forms_words_key/', $kept ) ), 'keys and transients always go' );
liberonda_forms_ok( in_array( 'liberonda_forms_mail_retry', $kept, true ) && in_array( 'liberonda_forms_settings', $kept, true ), 'waiting mail stays with the data' );

$fill();
// A right given to one person by a plugin for roles; other rights of that person stay.
$person = wp_insert_user( array( 'user_login' => $temp . 'one', 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
( new WP_User( $person ) )->add_cap( 'liberonda_forms_read_entries' );
update_option( 'liberonda_forms_settings', array( 'delete_data' => true ) );
Liberonda\Forms\Install::uninstall();
liberonda_forms_eq( array(), $stored(), 'nothing left with delete_data' );
clean_user_cache( $person );
liberonda_forms_eq( array( 'author' => true ), get_user_meta( $person, $wpdb->get_blog_prefix() . 'capabilities', true ), 'uninstall takes back rights given to single persons' );
$wpdb->delete( $wpdb->users, array( 'ID' => $person ) );
clean_user_cache( $person );

// The title of a form is text, also where a classic theme prints it in the head.
$titled = \Liberonda\Forms\Preview::document_title( '</title><script>alert(1)</script>' );
liberonda_forms_ok( false === strpos( $titled( '' ), '<' ), 'a title brings no markup into the head of the preview' );

// Every name the code writes is found in the source and put through uninstall: a new one fails here
// until uninstall knows it, or until it is added to what stays with the data.
$found = liberonda_forms_written_names( dirname( __DIR__, 2 ) );
liberonda_forms_eq( array(), $found['unread'], 'every written name can be read from the source' );
liberonda_forms_ok( count( $found['option'] ) >= 9 && count( $found['transient'] ) >= 4, 'names found: ' . wp_json_encode( $found ) );
liberonda_forms_eq( array(), array_values( array_diff( $found['hook'], Liberonda\Forms\Install::EVENTS ) ), 'every scheduled hook is in Install::EVENTS' );
liberonda_forms_eq( array(), array_values( preg_grep( '/^liberonda_forms_/', array_merge( $found['option'], $found['transient'], $found['meta'] ), PREG_GREP_INVERT ) ), 'every name starts with liberonda_forms_' );
liberonda_forms_eq( array(), array_values( array_diff( $found['meta'], array( 'liberonda_forms_preferences' ) ) ), 'uninstall knows the user meta' );
$seed = static function () use ( $found ) {
	foreach ( $found['option'] as $name ) {
		update_option( $name, 1, false );
	}
	foreach ( $found['transient'] as $name ) {
		set_transient( $name . 'x', 1, 600 );
	}
};
$seed();
$made();
$secrets = array( 'liberonda_forms_integration_crm', 'liberonda_forms_integration_@crm', 'liberonda_forms_integration_@captcha', 'liberonda_forms_mail_server', 'liberonda_forms_secret', 'liberonda_forms_words_key', 'liberonda_forms_vault', '_transient_liberonda_forms_google_x' );
foreach ( $secrets as $name ) {
	update_option( $name, 'liberonda_forms_vault' === $name ? $vault : array( 'key' => 'secret' ), false );
}
update_option( 'liberonda_forms_job_retry', array( 'a run' ), false );
update_option( 'liberonda_forms_form_log_7', array( 'a line' ), false );
update_option( 'liberonda_forms_settings', array( 'delete_data' => false ) );
Liberonda\Forms\Install::uninstall();
// What stays with the data, so that installing again goes on where it was.
// Waiting runs of integrations and the history of forms stay too; their settings (API keys) never.
liberonda_forms_eq( array( 'liberonda_forms_db_version', 'liberonda_forms_digest_last', 'liberonda_forms_fonts', 'liberonda_forms_mail_retry', 'liberonda_forms_saved_designs', 'liberonda_forms_settings' ), array_values( preg_grep( '/^liberonda_forms_(job_retry$|form_log_)/', $stored(), PREG_GREP_INVERT ) ), 'what stays without delete_data' );
liberonda_forms_eq( array(), array_values( array_intersect( $secrets, $stored() ) ), 'keys, tokens and passwords never stay' );
liberonda_forms_eq( $files, $there(), 'files are data and stay' );
$find = new ReflectionMethod( 'Liberonda\\Forms\\Install', 'find_vault' );
$find->setAccessible( true );
$find->invoke( null );
liberonda_forms_eq( $vault, get_option( 'liberonda_forms_vault' ), 'installing again finds the folder of private files' );
$seed();
update_option( 'liberonda_forms_settings', array( 'delete_data' => true ) );
Liberonda\Forms\Install::uninstall();
liberonda_forms_eq( array(), $stored(), 'every written name is gone with delete_data' );
liberonda_forms_eq( array(), $there(), 'and every file' );
liberonda_forms_ok( file_exists( "$folder/photo.jpg" ) && ! is_dir( "$folder/liberonda-forms" ) && ! is_dir( "$folder/liberonda-forms-private-$vault" ), 'and nothing else' );
unlink( "$folder/photo.jpg" ); // phpcs:ignore
rmdir( $folder ); // phpcs:ignore
remove_filter( 'upload_dir', $moved );

list( $wpdb->prefix, $wpdb->options, $wpdb->usermeta ) = $real;
$wpdb->query( "DROP TABLE {$temp}options, {$temp}usermeta" );
wp_cache_flush();

liberonda_forms_done();
