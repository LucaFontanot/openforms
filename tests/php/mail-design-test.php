<?php
/**
 * The e-mail designer: blocks, looks, delay, attachments, confirmed address, mail server.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';

use Liberonda\Forms\Entries;
use Liberonda\Forms\Mail_Attachments;
use Liberonda\Forms\Mail_Blocks;
use Liberonda\Forms\Mail_Check;
use Liberonda\Forms\Mail_Design;
use Liberonda\Forms\Mail_Optin;
use Liberonda\Forms\Mail_Render;
use Liberonda\Forms\Mail_Sample;
use Liberonda\Forms\Mail_Server;
use Liberonda\Forms\Mail_Starters;
use Liberonda\Forms\Mail_Themes;
use Liberonda\Forms\Mailer;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Submission;
use Liberonda\Forms\Uploads;

global $wpdb;
add_filter( 'liberonda_forms_send_after_response', '__return_false' );
liberonda_forms_isolate( 'lbfdesign ' );
wp_using_ext_object_cache( true );
wp_set_current_user( 1 );
$table = $wpdb->prefix . 'liberonda_forms_mail';
$run   = strtolower( wp_generate_password( 6, false ) );
$owner = "owner-$run@lbfmail.test";
$user  = "visitor-$run@lbfmail.test";

$fields = array(
	array( 'key' => 'name', 'type' => 'text', 'label' => 'Name' ),
	array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail' ),
	array( 'key' => 'day', 'type' => 'date', 'label' => 'Day' ),
	array( 'key' => 'site', 'type' => 'url', 'label' => 'Site' ),
	array( 'key' => 'code', 'type' => 'text', 'label' => 'Code', 'sensitive' => true ),
);
$form   = function ( array $notes, array $settings = array() ) use ( $fields, $run ) {
	return liberonda_forms_make( array( 'title' => "lbfdesign $run", 'fields' => $fields, 'notifications' => $notes, 'settings' => $settings ), true );
};
$send   = function ( $id, array $values ) {
	return Submission::process(
		$id,
		array( 'liberonda_forms' => $values, 'liberonda_forms_token' => Submission::token( $id ), 'liberonda_forms_signals' => '{"keys":9,"pointer":2,"ms":20000}' ),
		array( 'js' => true, 'ip' => wp_rand( 11, 99 ) . '.' . wp_rand( 1, 250 ) . '.3.4' )
	);
};
$rows   = function ( $id ) use ( $wpdb, $table ) {
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id = %d ORDER BY id', $table, $id ), ARRAY_A ); // phpcs:ignore
};

// Blocks: what is not known goes, the rest gets safe values, and cleaning twice changes nothing.
$raw   = array(
	array( 'type' => 'heading', 'text' => "Hello\r\n{field:name}", 'level' => 9, 'align' => 'evil', 'color' => 'url(x)' ),
	array( 'type' => 'text', 'html' => '<p onclick="x()">Text <script>alert(1)</script><a href="javascript:alert(1)">a</a> <a href="https://example.com">b</a> <span style="color:#ff0000;position:fixed">red</span></p>' ),
	array( 'type' => 'answers', 'layout' => 'cards', 'fields' => array( 'email', 'name' ) ),
	array( 'type' => 'button', 'label' => 'Go', 'url' => 'https://example.com/a?b=1&c=2' ),
	array( 'type' => 'button', 'label' => 'Bad', 'url' => 'javascript:alert(1)' ),
	array( 'type' => 'columns', 'columns' => array( array( array( 'type' => 'text', 'html' => '<p>Left</p>' ), array( 'type' => 'columns', 'columns' => array() ) ), array( array( 'type' => 'heading', 'text' => 'Right' ) ) ) ),
	array( 'type' => 'video', 'url' => 'https://example.com' ),
	array( 'type' => 'spacer', 'height' => 9999 ),
	'junk',
);
$clean = Mail_Blocks::clean( $raw );
liberonda_forms_eq( array( 'heading', 'text', 'answers', 'button', 'button', 'columns', 'spacer' ), array_column( $clean, 'type' ), 'unknown blocks go' );
liberonda_forms_eq( $clean, Mail_Blocks::clean( $clean ), 'cleaning twice changes nothing' );
liberonda_forms_ok( false === strpos( $clean[0]['text'], "\n" ) && '' === $clean[0]['color'] && 'start' === $clean[0]['align'], 'a heading is one line with known values' );
liberonda_forms_ok( ! preg_match( '/script|onclick|javascript|position/i', wp_json_encode( $clean ) ), 'no script, no styles beside the colour' );
liberonda_forms_eq( 1, count( $clean[5]['columns'][0] ), 'no columns in columns' );
liberonda_forms_eq( count( Mail_Blocks::flat( $clean ) ), count( array_unique( array_column( Mail_Blocks::flat( $clean ), 'id' ) ) ), 'every block has an id of its own' );
liberonda_forms_ok( count( Mail_Blocks::flat( Mail_Blocks::clean( array_fill( 0, 200, array( 'type' => 'divider' ) ) ) ) ) <= Mail_Blocks::MAX, 'not without end' );

// The e-mail: answers are text, never markup, never tags.
$doc   = Schema::sanitize( array( 'title' => 'Form', 'fields' => $fields, 'notifications' => array( array( 'id' => 'n000001', 'to' => array( $owner ), 'subject' => 'S {field:name}', 'preheader' => 'P {field:name}', 'format' => 'blocks', 'blocks' => $raw ) ) ) );
$entry = Mail_Sample::entry( $doc, 0, 'en_US' );
$entry['data']['name'] = '<b>Eve</b> {site:email} {field:code}';
$entry['data']['code'] = 'TOPSECRET';
$mail = Mail_Design::compose( $doc['notifications'][0], $doc, $entry, 'en_US' );
liberonda_forms_ok( false !== strpos( $mail['html'], '&lt;b&gt;Eve' ) && false === strpos( $mail['html'], '<b>Eve' ), 'an answer is not markup' );
liberonda_forms_ok( false !== strpos( $mail['text'], '{field:code}' ) && false === strpos( $mail['html'] . $mail['text'], 'TOPSECRET' ), 'a tag typed by a visitor stays text' );
liberonda_forms_ok( false !== strpos( $mail['html'], 'href="https://example.com/a?b=1&amp;c=2"' ), 'the button leads where it should' );
liberonda_forms_ok( false === strpos( $mail['html'], '>Bad<' ) && false === strpos( $mail['html'], '<script' ), 'a button without an address is left out' );
liberonda_forms_ok( strpos( $mail['html'], 'Right' ) > strpos( $mail['html'], 'Left' ) && false !== strpos( $mail['text'], 'Right' ), 'columns, in both versions' );
liberonda_forms_ok( strpos( $mail['text'], 'E-mail' ) < strpos( $mail['text'], 'Name' ), 'answers in the order asked for' );
liberonda_forms_ok( false !== strpos( $mail['html'], 'dir="ltr"' ) && false !== strpos( $mail['html'], 'prefers-color-scheme' ) && false !== strpos( $mail['html'], 'P &lt;b&gt;Eve' ), 'direction, dark mode and the text beside the subject' );
$mail = Mail_Design::compose( $doc['notifications'][0], $doc, $entry, 'ar' );
liberonda_forms_ok( false !== strpos( $mail['html'], 'dir="rtl"' ) && false !== strpos( $mail['html'], 'text-align:right' ), 'right to left' );

// An e-mail with a plain message, without blocks, keeps its words.
$old = Schema::sanitize( array( 'fields' => $fields, 'notifications' => array( array( 'to' => array( $owner ), 'subject' => 'S', 'message' => "One\nTwo {field:email}" ) ) ) )['notifications'][0];
liberonda_forms_eq( array( 'text', "One\nTwo {field:email}", array() ), array( $old['format'], $old['message'], $old['blocks'] ), 'a plain message stays as it is' );
liberonda_forms_ok( false !== strpos( Mail_Design::compose( $old, $doc, $entry, 'en_US' )['text'], "One\nTwo" ), 'and reads the same' );

// Looks: site, form, e-mail; every design can be read.
liberonda_forms_ok( count( Mail_Themes::all() ) >= 10, 'ten designs or more' );
foreach ( array_keys( Mail_Themes::all() ) as $name ) {
	$look = Mail_Themes::resolve( array(), array( 'theme' => $name ), array() );
	liberonda_forms_ok( Mail_Themes::contrast( $look['text'], $look['card'] ) >= 4.5 && Mail_Themes::contrast( $look['soft'], $look['card'] ) >= 4.5 && Mail_Themes::contrast( $look['on'], $look['accent'] ) >= 4.5 && Mail_Themes::contrast( $look['link'], $look['card'] ) >= 4.5, "$name can be read" );
	liberonda_forms_ok( strlen( Mailer::page( 'S', Mail_Render::html( $doc['notifications'][0]['blocks'], array( 'doc' => $doc, 'entry' => $entry, 'lang' => 'en_US' ), $look ), 'en_US', '', $look ) ) < 60000, "$name stays far from the size Gmail cuts" );
}
$look = Mail_Themes::resolve( array( 'settings' => array( 'mail' => array( 'accent' => '#112233' ) ) ), array( 'theme' => 'studio' ), array( 'theme' => 'night', 'accent' => '#445566', 'card' => '#000000' ) );
liberonda_forms_eq( array( 'studio', '#112233', '#ffffff' ), array( $look['theme'], $look['accent'], $look['card'] ), 'the colour of the form on the design of the e-mail; the paper of another design does not come along' );
$look = Mail_Themes::resolve( array( 'design' => array( 'accent' => '#aa0000', 'background' => '#101010' ), 'settings' => array( 'mail' => array( 'form_colors' => true ) ) ), array(), array() );
liberonda_forms_eq( array( '#aa0000', '#101010' ), array( $look['accent'], $look['card'] ), 'the colours of the form' );
liberonda_forms_ok( Mail_Themes::contrast( $look['text'], $look['card'] ) >= 4.5, 'with letters that can be read' );
liberonda_forms_eq( array( '', '', 0, -1 ), array_values( array_intersect_key( Mail_Themes::clean( array( 'theme' => 'x', 'accent' => 'red;}', 'width' => 'a', 'logo' => -1 ) ), array_flip( array( 'theme', 'accent', 'width', 'logo' ) ) ) ), 'a look from outside is cleaned' );

// The networks are pictures of this site, with their names for whoever does not see them.
$look = Mail_Themes::resolve( array(), array(), array( 'facebook' => 'https://facebook.com/x?a=1&b=2', 'website' => 'https://www.example.org/', 'x' => 'javascript:alert(1)' ) );
$html = Mail_Render::networks( $look, '#333333' );
liberonda_forms_eq( 2, substr_count( $html, '<img ' ), 'one picture for each address that can be opened' );
liberonda_forms_ok( false !== strpos( $html, 'alt="Facebook"' ) && false !== strpos( $html, 'alt="example.org"' ), 'named' );
liberonda_forms_ok( false !== strpos( $html, 'src="' . LIBERONDA_FORMS_URL . 'assets/mail/facebook.png"' ), 'served by the site' );
foreach ( array_keys( Mail_Themes::SOCIAL ) as $name ) {
	liberonda_forms_ok( is_readable( LIBERONDA_FORMS_PATH . "assets/mail/$name.png" ), "$name has a picture" );
}

// Ready e-mails pass the cleaner unchanged in kind.
foreach ( Mail_Starters::all() as $starter ) {
	liberonda_forms_eq( array_column( $starter['blocks'], 'type' ), array_column( Mail_Blocks::clean( $starter['blocks'] ), 'type' ), $starter['id'] . ' is made of real blocks' );
	liberonda_forms_ok( '' === $starter['theme'] || isset( Mail_Themes::all()[ $starter['theme'] ] ), $starter['id'] . ' has a real design' );
}

// When it leaves.
$note = function ( array $more ) use ( $owner ) {
	return $more + array( 'name' => 'N', 'to' => array( $owner ), 'subject' => 'S', 'message' => 'M' );
};
$with = Schema::sanitize( array( 'fields' => $fields, 'notifications' => array( $note( array( 'delay' => array( 'mode' => 'after', 'amount' => 2, 'unit' => 'days' ) ) ), $note( array( 'delay' => array( 'mode' => 'date', 'amount' => 1, 'unit' => 'days', 'field' => 'day', 'side' => 'before', 'time' => '08:30' ) ) ) ) ) )['notifications'];
liberonda_forms_ok( abs( Mail_Design::due( $with[0], $entry ) - time() - 2 * DAY_IN_SECONDS ) < 5, 'two days later' );
$day = wp_date( 'Y-m-d', time() + 10 * DAY_IN_SECONDS );
liberonda_forms_eq( date_create_immutable( $day . ' 08:30', wp_timezone() )->modify( '-1 day' )->getTimestamp(), Mail_Design::due( $with[1], array( 'data' => array( 'day' => $day ) ) ), 'the day before, at half past eight' );
liberonda_forms_eq( array( null, null ), array( Mail_Design::due( $with[1], array( 'data' => array() ) ), Mail_Design::due( $with[1], array( 'data' => array( 'day' => '2001-01-01' ) ) ) ), 'not without a date, not for a moment that is over' );
$id = $form( array( $note( array( 'delay' => array( 'mode' => 'after', 'amount' => 3, 'unit' => 'hours' ), 'from_name' => "Shop\r\nBcc: x@lbfmail.test", 'from_email' => "shop-$run@lbfmail.test", 'priority' => 'high' ) ) ) );
$send( $id, array( 'name' => 'Ann', 'email' => $user ) );
$row = $rows( $id )[0];
liberonda_forms_ok( 'queued' === $row['status'] && strtotime( $row['next_at'] . ' UTC' ) > time() + 2 * HOUR_IN_SECONDS, 'it waits in the queue' );
$headers = implode( "\n", (array) json_decode( $row['headers'], true ) );
liberonda_forms_ok( false !== strpos( $headers, "shop-$run@lbfmail.test" ) && ! preg_match( '/^Bcc:/mi', $headers ) && false !== stripos( $headers, 'priority' ), 'own sender and importance, no injected header' );
Entries::set_status( (int) $row['entry_id'], 'spam' );
liberonda_forms_eq( 'held', $rows( $id )[0]['status'], 'an entry that turns out to be spam gets no reminder' );
Entries::set_status( (int) $row['entry_id'], 'new' );
liberonda_forms_eq( 'queued', $rows( $id )[0]['status'], 'and gets it when it was not' );

// Confirmed address.
$id = $form( array( $note( array( 'name' => 'Now' ) ), $note( array( 'name' => 'Later', 'to' => array( '{field:email}' ), 'confirmed' => true ) ) ), array( 'optin' => array( 'enabled' => true, 'days' => 7 ) ) );
$send( $id, array( 'name' => 'Ann', 'email' => $user ) );
$all = $rows( $id );
$kinds = array_column( $all, 'kind' );
sort( $kinds );
liberonda_forms_eq( array( 'confirm', 'notification' ), $kinds, 'the question leaves, and what does not wait for it' );
$ask = current( wp_list_filter( $all, array( 'kind' => 'confirm' ) ) );
liberonda_forms_eq( $user, $ask['recipient'], 'it asks the person' );
liberonda_forms_eq( 'pending', Mail_Optin::state( $ask['entry_id'] ), 'pending' );
liberonda_forms_ok( Mail_Optin::holds( Entries::get( (int) $ask['entry_id'] ) ), 'integrations wait' );
preg_match( '/liberonda_forms_confirm=([^"&\s]+)/', $ask['body_html'], $m );
$token = rawurldecode( $m[1] );
$page  = Mail_Optin::page( $token, false );
liberonda_forms_ok( 200 === $page['status'] && 'pending' === Mail_Optin::state( $ask['entry_id'] ), 'opening the link, as mail programs do, confirms nothing' );
liberonda_forms_eq( 404, Mail_Optin::page( $token . 'x', true )['status'], 'another token does not work' );
$told = 0;
add_action(
	'liberonda_forms_entry_confirmed',
	function () use ( &$told ) {
		++$told;
	}
);
Mail_Optin::page( $token, true );
Mail_Optin::page( $token, true );
liberonda_forms_eq( array( 'confirmed', 1, 3 ), array( Mail_Optin::state( $ask['entry_id'] ), $told, count( $rows( $id ) ) ), 'the button confirms, once, and lets go what waited' );
liberonda_forms_ok( ! Mail_Optin::holds( Entries::get( (int) $ask['entry_id'] ) ), 'integrations go on' );

// A process that dies while it lets go what waited: WP-Cron finishes, nobody gets two copies.
$state = function ( $entry_id, $text = null ) use ( $wpdb ) {
	if ( null !== $text ) {
		$wpdb->update( $wpdb->prefix . 'liberonda_forms_notes', array( 'text' => $text ), array( 'entry_id' => $entry_id, 'kind' => 'optin' ) ); // phpcs:ignore
	}
	return $wpdb->get_var( $wpdb->prepare( "SELECT text FROM %i WHERE entry_id = %d AND kind = 'optin'", $wpdb->prefix . 'liberonda_forms_notes', $entry_id ) ); // phpcs:ignore
};
$asked = (int) $ask['entry_id'];
liberonda_forms_ok( 'confirmed' === $state( $asked ) && ! wp_next_scheduled( Mail_Optin::EVENT, array( $asked ) ), 'done, and nobody has to come back' );
$state( $asked, Mail_Optin::RELEASING . 1 );
Mail_Optin::resume( $asked );
liberonda_forms_eq( array( 'confirmed', 2, 3 ), array( $state( $asked ), $told, count( $rows( $id ) ) ), 'what is in the queue is not queued again' );
$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE entry_id = %d AND recipient = %s AND kind = 'notification'", $table, $asked, $user ) ); // phpcs:ignore
$state( $asked, Mail_Optin::RELEASING . 2 );
liberonda_forms_ok( 'confirmed' === Mail_Optin::state( $asked ) && ! Mail_Optin::holds( Entries::get( $asked ) ), 'confirmed for everybody else' );
liberonda_forms_ok( ! Mail_Optin::confirm( $asked ), 'another click does nothing meanwhile' );
Mail_Optin::resume( $asked );
liberonda_forms_eq( array( 'confirmed', 3 ), array( $state( $asked ), count( $rows( $id ) ) ), 'what was missing is queued' );
$state( $asked, Mail_Optin::RELEASING . Mail_Optin::ATTEMPTS );
Mail_Optin::resume( $asked );
liberonda_forms_eq( array( 'confirmed', 3 ), array( $state( $asked ), $told ), 'not for ever' );
wp_clear_scheduled_hook( Mail_Optin::EVENT, array( $asked ) );
$id2 = $form( array( $note( array( 'confirmed' => true ) ) ), array( 'optin' => array( 'enabled' => true ) ) );
$send( $id2, array( 'name' => 'Ann' ) );
liberonda_forms_eq( array( 'notification' ), array_column( $rows( $id2 ), 'kind' ), 'without an address there is nothing to wait for' );

// Attachments: only from the uploads folder, or made for the e-mail.
$dir   = wp_upload_dir();
$file  = trailingslashit( $dir['path'] ) . "lbfdesign-$run.txt";
file_put_contents( $file, 'price list' ); // phpcs:ignore
$media = wp_insert_attachment( array( 'post_title' => 'x', 'post_mime_type' => 'text/plain' ), $file );
$made  = get_temp_dir() . "lbf-mail-$run.pdf";
file_put_contents( $made, 'pdf' ); // phpcs:ignore
$seen  = array();
$more  = function ( $files, $e, $d, $about ) use ( $made, &$seen ) {
	$seen = $about;
	return $files + array( 'summary.pdf' => $made, 'config.php' => ABSPATH . 'wp-config.php', 'passwd' => '/etc/passwd' );
};
add_filter( 'liberonda_forms_mail_attachments', $more, 10, 4 );
$row  = array( 'id' => 1, 'entry_id' => $ask['entry_id'], 'kind' => 'notification', 'source' => 'n1', 'attach' => Mail_Attachments::stored( array( 'csv' => true, 'files' => array( $media, 99999999 ) ) ) );
$got  = Mail_Attachments::open( $row );
$names = array_keys( $got['files'] );
sort( $names );
liberonda_forms_eq( array( 'entry-' . $ask['entry_id'] . '.csv', "lbfdesign-$run.txt", 'summary.pdf' ), $names, 'a file of the library, the answers, a file made by a plugin' );
liberonda_forms_ok( in_array( 'config.php', $got['missing'], true ) && in_array( 'passwd', $got['missing'], true ), 'nothing from elsewhere on the server' );
liberonda_forms_eq( 'n1', $seen['notification'], 'the filter knows which e-mail it is' );
Mail_Attachments::close( $got );
liberonda_forms_ok( ! file_exists( $made ) && file_exists( $file ), 'made files are deleted, files of the library stay' );
remove_filter( 'liberonda_forms_mail_attachments', $more, 10 );
wp_delete_attachment( $media, true );
liberonda_forms_eq( '', Mail_Attachments::stored( array( 'files' => array( '../../wp-config.php' ) ) ), 'a path is not a file of the library' );

// Files that cannot be looked for: the e-mail has not left, is tried again, and no hook stays behind.
$broken = function () {
	throw new \RuntimeException( 'no files today' );
};
$hooks  = function () {
	global $wp_filter;
	$count = 0;
	foreach ( array( 'wp_mail_failed', 'wp_mail_succeeded', 'phpmailer_init', 'wp_mail_from_name' ) as $hook ) {
		$count += isset( $wp_filter[ $hook ] ) ? count( $wp_filter[ $hook ]->callbacks, COUNT_RECURSIVE ) : 0;
	}
	return $count;
};
$was = $hooks();
$any = wp_insert_attachment( array( 'post_title' => 'x', 'post_mime_type' => 'text/plain' ), $file );
add_filter( 'get_attached_file', $broken );
$out = Liberonda\Forms\Mail_Delivery::send( array( 'id' => 1, 'entry_id' => 0, 'kind' => 'notification', 'recipient' => $owner, 'subject' => 'S', 'body_html' => '', 'body_text' => 'T', 'headers' => '[]', 'attach' => Mail_Attachments::stored( array( 'files' => array( $any ) ) ) ), 0, function () {} );
remove_filter( 'get_attached_file', $broken );
wp_delete_attachment( $any, true );
liberonda_forms_eq( array( 'no files today', false, $was ), array( $out['error'], $out['unsure'], $hooks() ), 'told apart from a message that may have left' );

// Mail server: the password is locked, never shown, and stays with its server.
$before = get_option( Mail_Server::OPTION, null );
liberonda_forms_eq( true, Mail_Server::save( array( 'enabled' => true, 'host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'user' => 'u', 'password' => 'a secret for the test' ) ), 'saved' );
liberonda_forms_ok( false === strpos( maybe_serialize( get_option( Mail_Server::OPTION ) ), 'a secret for the test' ) && ! isset( Mail_Server::shown()['password'] ) && Mail_Server::shown()['has_password'], 'locked and not shown' );
$mailer           = new stdClass();
$fake             = new class() {
	/** Properties of PHPMailer that are changed. */
	public $Mailer = 'mail'; // phpcs:ignore
	public $Host = 'old'; // phpcs:ignore
	public $Password = ''; // phpcs:ignore
	public $Port = 25; // phpcs:ignore
	public $SMTPSecure = ''; // phpcs:ignore
	public $SMTPAutoTLS = true; // phpcs:ignore
	public $SMTPAuth = false; // phpcs:ignore
	public $AuthType = ''; // phpcs:ignore
	public $Username = ''; // phpcs:ignore
	/** As PHPMailer has it. */
	public function isSMTP() {} // phpcs:ignore
};
$back = Mail_Server::apply( $fake );
liberonda_forms_eq( array( 'smtp', 'smtp.example.com', 'a secret for the test' ), array( $fake->Mailer, $fake->Host, $fake->Password ), 'used' ); // phpcs:ignore
$back();
liberonda_forms_eq( array( 'mail', 'old', '' ), array( $fake->Mailer, $fake->Host, $fake->Password ), 'and put back' ); // phpcs:ignore
liberonda_forms_ok( null === Mail_Server::apply( $mailer ), 'not on something that is no mailer' );
Mail_Server::save( array( 'host' => 'evil.example.com' ) );
liberonda_forms_ok( ! Mail_Server::shown()['has_password'], 'another server does not get the password' );
liberonda_forms_ok( is_wp_error( Mail_Server::save( array( 'host' => 'http://a b' ) ) ) && is_wp_error( Mail_Server::save( array( 'port' => 0 ) ) ), 'a wrong server or port is refused' );
if ( null === $before ) {
	delete_option( Mail_Server::OPTION );
} else {
	update_option( Mail_Server::OPTION, $before, false );
}

// Checks of the sender, with made-up records: nothing is asked outside.
$sender  = function () {
	return 'info@shop.example.org';
};
$records = array( 'shop.example.org' => array( 'v=spf1 include:_spf.example.org ~all' ), '_dmarc.shop.example.org' => array() );
$dns     = function ( $given, $name ) use ( &$records ) {
	return isset( $records[ $name ] ) ? $records[ $name ] : array();
};
add_filter( 'wp_mail_from', $sender, 99 );
add_filter( 'liberonda_forms_dns_records', $dns, 10, 2 );
$levels = array_column( Mail_Check::run()['checks'], 'level', 'id' );
liberonda_forms_eq( 'good', isset( $levels['spf'] ) ? $levels['spf'] : '', 'SPF found' );
liberonda_forms_ok( 'good' !== $levels['dkim'] && 'good' !== $levels['dmarc'], 'DKIM and DMARC missing' );
$records['shop.example.org'][] = 'v=spf1 -all';
liberonda_forms_eq( 'bad', array_column( Mail_Check::run()['checks'], 'level', 'id' )['spf'], 'two SPF lines are one too many' );
remove_filter( 'liberonda_forms_dns_records', $dns, 10 );
remove_filter( 'wp_mail_from', $sender, 99 );

// Sample answers of the types with limits and choices: each is one its own field accepts.
$abc    = array( array( 'value' => 'a', 'label' => 'A' ), array( 'value' => 'b', 'label' => 'B' ), array( 'value' => 'c', 'label' => 'C' ) );
$types  = Schema::sanitize(
	array(
		'title'  => 'Types',
		'fields' => array(
			array( 'key' => 'stars', 'type' => 'rating', 'label' => 'Stars' ),
			array( 'key' => 'nps', 'type' => 'scale', 'label' => 'Scale', 'min' => 1, 'max' => 5 ),
			array( 'key' => 'km', 'type' => 'slider', 'label' => 'Km', 'min' => '10', 'max' => '95', 'step' => '10' ),
			array( 'key' => 'between', 'type' => 'range', 'label' => 'Between', 'min' => '0', 'max' => '1', 'step' => '0.25' ),
			array( 'key' => 'grid', 'type' => 'matrix', 'label' => 'Grid', 'options' => $abc, 'matrix_rows' => array( array( 'value' => 'r1', 'label' => 'R1' ), array( 'value' => 'r2', 'label' => 'R2' ) ) ),
			array( 'key' => 'order', 'type' => 'ranking', 'label' => 'Order', 'options' => $abc ),
			array( 'key' => 'ink', 'type' => 'color', 'label' => 'Ink', 'swatches' => "#abc Sky\n#112233 Night", 'only_swatches' => true ),
			array( 'key' => 'gift', 'type' => 'toggle', 'label' => 'Gift' ),
			array( 'key' => 'boxes', 'type' => 'quantity', 'label' => 'Boxes', 'min' => '6', 'max' => '60', 'step' => '6' ),
			array( 'key' => 'shirt', 'type' => 'product', 'label' => 'Shirt', 'price' => '12.50' ),
			array( 'key' => 'sum', 'type' => 'calculation', 'label' => 'Sum', 'formula' => '{boxes} * 2 + 1' ),
			array( 'key' => 'ticket', 'type' => 'serial', 'label' => 'Ticket', 'prefix' => 'T-', 'padding' => 4, 'start_at' => 100 ),
			array( 'key' => 'cv', 'type' => 'file', 'label' => 'CV' ),
			array( 'key' => 'sign', 'type' => 'signature', 'label' => 'Sign' ),
		),
	)
);
$sample = Mail_Sample::entry( $types, 0, 'en_US' )['data'];
$wrong  = array();
foreach ( $types['fields'] as $field ) {
	// A file is checked against the disk, where a sample has nothing.
	if ( empty( $sample[ $field['key'] ] ) || ( 'file' !== $field['type'] && Liberonda\Forms\Fields::get( $field['type'] )->validate( $sample[ $field['key'] ], $field, array( 'lang' => 'en_US', 'required' => true, 'options' => null, 'values' => $sample, 'confirm' => null ) ) ) ) {
		$wrong[] = $field['key'];
	}
}
liberonda_forms_eq( array(), $wrong, 'every type has a sample answer it accepts' );
liberonda_forms_eq( array( '13.00', 'T-0141', '#aabbcc', '60' ), array( $sample['sum'], $sample['ticket'], $sample['ink'], $sample['km'] ), 'sums worked out, numbers and limits of the field' );
liberonda_forms_ok( 1 === count( Uploads::read( $sample['cv'] ) ) && 1 === count( Uploads::read( $sample['sign'] ) ), 'files as they are stored' );

// Routes.
$body = array( 'doc' => $doc, 'form' => $id, 'mail' => 'n000001' );
$named = $doc;
$named['fields'][0]['type'] = 'name';
list( $status, $out ) = liberonda_forms_rest( 'POST', '/admin/mail/preview', array( 'doc' => $named ) + $body );
liberonda_forms_ok( 200 === $status && 'S Maria Rossi' === $out['subject'] && false !== strpos( $out['html'], 'lbf-answers' ) && ! $out['too_large'], 'preview with sample answers' );
list( $status, $out ) = liberonda_forms_rest( 'POST', '/admin/mail/preview', array( 'entry' => $ask['entry_id'] ) + $body );
liberonda_forms_ok( 200 === $status && 'S Ann' === $out['subject'], 'preview with a real entry' );
liberonda_forms_eq( 404, liberonda_forms_rest( 'POST', '/admin/mail/preview', array( 'entry' => $ask['entry_id'], 'form' => $id2 ) + $body )[0], 'not with an entry of another form' );
liberonda_forms_eq( 200, liberonda_forms_rest( 'POST', '/admin/mail/preview', array( 'mail' => 'optin' ) + $body )[0], 'the question for the address' );
list( $status, $out ) = liberonda_forms_rest( 'GET', "/admin/mail/last/$id" );
liberonda_forms_ok( 200 === $status && isset( $out['last']['optin'] ) && 3 === count( $out['last'] ) && $out['entries'], 'when each one last left' );
liberonda_forms_eq( 200, liberonda_forms_rest( 'POST', '/admin/mail/brand', array( 'brand' => array( 'theme' => 'banner' ) ) )[0], 'example of the site' );
$routes = array( array( 'POST', 'preview' ), array( 'POST', 'send-test' ), array( 'GET', "last/$id" ), array( 'POST', 'brand' ), array( 'GET', 'server' ), array( 'PUT', 'server' ), array( 'POST', 'check' ) );
// Exactly 401 or 403: a route that is not there answers 404 and proves nothing.
wp_set_current_user( 0 );
foreach ( $routes as $route ) {
	liberonda_forms_eq( 401, liberonda_forms_rest( $route[0], '/admin/mail/' . $route[1], $body )[0], "{$route[0]} {$route[1]} is not for everybody" );
}
// Who makes forms sees and tests e-mails, but not the settings of the site.
$maker = wp_insert_user( array( 'user_login' => "lbfmaker$run", 'user_pass' => wp_generate_password(), 'user_email' => "maker-$run@lbfmail.test", 'role' => 'subscriber' ) );
wp_set_current_user( $maker );
foreach ( $routes as $route ) {
	liberonda_forms_eq( 403, liberonda_forms_rest( $route[0], '/admin/mail/' . $route[1], $body )[0], "{$route[0]} {$route[1]} is not for a subscriber" );
}
get_user_by( 'id', $maker )->add_cap( 'liberonda_forms_manage_forms' );
wp_set_current_user( 0 );
wp_set_current_user( $maker );
liberonda_forms_eq( 200, liberonda_forms_rest( 'POST', '/admin/mail/preview', $body )[0], 'a maker of forms sees the preview' );
liberonda_forms_eq( 404, liberonda_forms_rest( 'POST', '/admin/mail/preview', array( 'entry' => $ask['entry_id'] ) + $body )[0], 'but not with the answers of people' );
liberonda_forms_eq( array(), liberonda_forms_rest( 'GET', "/admin/mail/last/$id" )[1]['entries'], 'nor a list of them' );
liberonda_forms_eq( 403, liberonda_forms_rest( 'POST', '/admin/mail/send-test', array( 'to' => $owner ) + $body )[0], 'and sends tests only to the own address' );
foreach ( array( array( 'POST', 'brand' ), array( 'GET', 'server' ), array( 'PUT', 'server' ), array( 'POST', 'check' ) ) as $route ) {
	liberonda_forms_eq( 403, liberonda_forms_rest( $route[0], '/admin/mail/' . $route[1], $body )[0], "{$route[0]} {$route[1]} is for who manages the site" );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $maker );
liberonda_forms_done();
