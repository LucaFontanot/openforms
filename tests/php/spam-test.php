<?php
/**
 * The anti-bot: who gets in, who waits in quarantine.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';

use Liberonda\Forms\Entries;
use Liberonda\Forms\Settings;
use Liberonda\Forms\Submission;
use Liberonda\Forms\Spam\Guard;
use Liberonda\Forms\Spam\Proof;
use Liberonda\Forms\Spam\Words;

global $wpdb;
add_filter( 'liberonda_forms_send_after_response', '__return_false' );
add_filter(
	'liberonda_forms_dns_answer',
	function ( $answer, $domain ) {
		return 'nomail.org' !== $domain;
	},
	10,
	2
);

liberonda_forms_isolate( 'lbfspam ' );
// Counters stay in this process: browser tests empty the anti-bot counters of the whole site while they run.
wp_using_ext_object_cache( true );
// Under its own secret every counter of this run is new; remember them to start over between cases.
$GLOBALS['liberonda_forms_counters'] = array();
add_action(
	'setted_transient',
	function ( $name ) {
		if ( 0 === strpos( $name, 'liberonda_forms_r_' ) ) {
			$GLOBALS['liberonda_forms_counters'][ $name ] = true;
		}
	}
);

/** Forgets what this run has counted, and only that. */
function spam_calm() {
	foreach ( array_keys( $GLOBALS['liberonda_forms_counters'] ) as $name ) {
		delete_transient( $name );
	}
	$GLOBALS['liberonda_forms_counters'] = array();
}

// The word table of this run is empty.
$words = $wpdb->prefix . 'lbftest_words';

$id  = liberonda_forms_make(
	array(
		'title'    => 'lbfspam Spam test',
		'language' => 'it_IT',
		'fields'   => array(
			array( 'key' => 'name', 'type' => 'text', 'label' => 'Name' ),
			array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail' ),
			array( 'key' => 'message', 'type' => 'textarea', 'label' => 'Message', 'required' => true ),
		),
	),
	true
);
$doc = Liberonda\Forms\Forms::published( $id );

$advert = 'Best cheap watches! Buy now at http://cheap-watches.example/offer and http://more-deals.example today.';
$normal = 'Buongiorno, vorrei sapere quando inizia il prossimo corso serale. Grazie.';

/** Submits as a given kind of visitor and tells what happened. */
function spam_try( $id, $message, ?array $signals = null, $js = true, $token = true, array $extra = array(), $email = null ) {
	static $n = 0;
	$n++;
	// Each visitor writes their own words, or the filter rightly notices a campaign.
	if ( false === strpos( $message, 'cheap' ) ) {
		$message .= ' (' . wp_generate_password( 8, false ) . ')';
	}
	$post = array(
		'liberonda_forms' => array(
			'name'    => 'Maria Rossi',
			'email'   => $email ? $email : "maria$n." . wp_generate_password( 5, false ) . '@example.test',
			'message' => $message,
		),
	) + $extra;
	if ( $token ) {
		$post['liberonda_forms_token'] = Submission::token( $id );
	}
	if ( null !== $signals ) {
		$post['liberonda_forms_signals'] = wp_json_encode( $signals );
	}
	$meta   = array(
		'js'         => $js,
		'ip'         => wp_rand( 11, 99 ) . '.' . wp_rand( 1, 250 ) . '.' . wp_rand( 1, 250 ) . '.9',
		'user_agent' => "t$n",
	);
	$before = Entries::query( array( 'form' => $id, 'status' => 'all', 'per_page' => 1, 'order' => 'desc' ) );
	$result = Submission::process( $id, $post, $meta );
	$after  = Entries::query( array( 'form' => $id, 'status' => 'all', 'per_page' => 1, 'order' => 'desc' ) );
	$entry  = $after['total'] > $before['total'] ? $after['items'][0] : null;
	return array(
		'result' => $result,
		'entry'  => $entry,
		'status' => $entry ? $entry['status'] : $result['status'],
		'score'  => $entry ? $entry['spam_score'] : 0,
		'codes'  => $entry ? array_column( $entry['spam_reasons'], 'code' ) : array(),
		'post'   => $post,
		'meta'   => $meta,
	);
}

$person = array( 'webdriver' => false, 'keys' => 40, 'pointer' => 6, 'paste' => 0, 'ms' => 21000 );
$robot  = array( 'webdriver' => true, 'keys' => 0, 'pointer' => 0, 'paste' => 0, 'ms' => 400 );

spam_calm();
// The four visitors of the plan.
$a = spam_try( $id, $normal, $person );
liberonda_forms_eq( 'new', $a['status'], 'a person gets in at the first try' );
liberonda_forms_eq( 0, $a['score'], 'with no points' );
$b = spam_try( $id, $advert, $robot );
liberonda_forms_eq( 'quarantine', $b['status'], 'an automated browser with an advert is put aside' );
liberonda_forms_ok( in_array( 'webdriver', $b['codes'], true ) && in_array( 'fast', $b['codes'], true ) && in_array( 'links', $b['codes'], true ), 'for the right reasons' );
$texts = implode( ' ', array_column( $b['entry']['spam_reasons'], 'text' ) );
liberonda_forms_ok( false !== strpos( $texts, '0' ) && false !== strpos( $texts, '2' ), 'with sentences that name the numbers: ' . $texts );
$c = spam_try( $id, $normal, null, false, false );
liberonda_forms_eq( 'new', $c['status'], 'the same person without script gets in' );
liberonda_forms_eq( 15, $c['score'], 'with the points of the missing token only' );
$d = spam_try( $id, $advert, null, false, false );
liberonda_forms_eq( 'quarantine', $d['status'], 'curl to the page with links is put aside' );
$d = spam_try( $id, $advert, null, true, false );
liberonda_forms_eq( 'quarantine', $d['status'], 'curl to the API with links is put aside' );
liberonda_forms_eq( 'ok', $d['result']['status'], 'and is told the same as everybody' );
$d = spam_try( $id, str_replace( 'http://', '', $advert ) . ' http://a.example http://b.example http://c.example', null, false, false );
liberonda_forms_eq( 'quarantine', $d['status'], 'curl with many links' );

// Ordinary people with small oddities.
liberonda_forms_eq( 'new', spam_try( $id, $normal . ' Il mio sito è https://rossi.example', null, false, false )['status'], 'one link without script is fine' );
liberonda_forms_eq( 'new', spam_try( $id, $normal, array( 'ms' => 2000 ) + $person )['status'], 'autofill and a quick click are fine' );
liberonda_forms_eq( 'new', spam_try( $id, $normal, array( 'keys' => 0, 'pointer' => 0, 'paste' => 0 ) + $person )['status'], 'no keys seen alone is fine' );
liberonda_forms_eq( 'new', spam_try( $id, $normal, null, false, false, array(), 'someone@nomail.org' )['status'], 'a domain without mail alone is fine' );

// Language alone never quarantines.
$greek = 'Καλημέρα σας, θα ήθελα να μάθω πότε ξεκινά το επόμενο μάθημα. Ευχαριστώ πολύ.';
liberonda_forms_eq( 'new', spam_try( $id, $greek, $person )['status'], 'another alphabet with script' );
liberonda_forms_eq( 'new', spam_try( $id, $greek, null, false, false )['status'], 'another alphabet without script' );
liberonda_forms_eq( 'new', spam_try( $id, $greek . ' https://example.gr/x', null, false, false )['status'], 'another alphabet with one link' );

// The trap alone is enough, and nothing is lost.
liberonda_forms_eq( 'challenge', spam_try( $id, $normal, $person, true, true, array( Guard::trap( $id ) => 'http://x' ) )['status'], 'a trap filled by the browser of a person asks for work' );
$t = spam_try( $id, $normal, null, false, false, array( Guard::trap( $id ) => 'http://x' ) );
liberonda_forms_eq( 'quarantine', $t['status'], 'a filled trap without script goes to quarantine' );
liberonda_forms_ok( 0 === strpos( $t['entry']['data']['message'], $normal ), 'and keeps the message' );
liberonda_forms_ok( Guard::trap( $id ) === Guard::trap( $id ) && Guard::trap( $id ) !== Guard::trap( $id + 1 ), 'the trap name is stable and differs per form' );

// Tokens that are not good.
$other = spam_try( $id, $advert, $person, true, false, array( 'liberonda_forms_token' => Submission::token( $id + 1 ) ) );
liberonda_forms_eq( 'quarantine', $other['status'], 'a token of another form counts as bad' );
$bad = spam_try( $id, $normal, $person, true, false, array( 'liberonda_forms_token' => substr( Submission::token( $id ), 0, -3 ) . 'AAA' ) );
liberonda_forms_eq( 'challenge', $bad['status'], 'a tampered token asks for work' );
$old = Settings::sign( 'token', array( 'f' => $id, 't' => time() - 999999, 'n' => 'x' ), -10 );
$aged = spam_try( $id, $normal, $person, true, false, array( 'liberonda_forms_token' => $old ) );
liberonda_forms_ok( 'new' === $aged['status'] && 10 === $aged['score'], 'a page left open for a long time costs little' );

// Solving the calculation.
$ch = $bad['result'];
liberonda_forms_ok( ! empty( $ch['salt'] ) && $ch['bits'] >= 14 && $ch['bits'] <= 18, 'the challenge has salt and bits' );
$n = 0;
while ( ! Proof::zero_bits( hash( 'sha256', $ch['salt'] . ':' . $n, true ), $ch['bits'] ) ) {
	$n++;
}
$post   = array( 'liberonda_forms_salt' => $ch['salt'], 'liberonda_forms_proof' => (string) $n ) + $bad['post'];
$solved = Submission::process( $id, $post, $bad['meta'] );
liberonda_forms_eq( 'ok', $solved['status'], 'the solved calculation is accepted' );
$post['liberonda_forms']['message'] = $normal . ' Ancora una volta.';
liberonda_forms_eq( 'challenge', Submission::process( $id, $post, $bad['meta'] )['status'], 'a salt works once' );
liberonda_forms_ok( ! Proof::solve( $id + 1, $ch['salt'], (string) $n ), 'a salt belongs to its form' );
liberonda_forms_ok( ! Proof::solve( $id, array(), array() ) && ! Proof::solve( $id, $ch['salt'], 'abc' ), 'junk proofs are refused' );

// Many from one network.
spam_calm();
$meta = array( 'js' => false, 'ip' => '203.0.113.5', 'user_agent' => 'same' );
for ( $i = 0; $i < 18; $i++ ) {
	Submission::process( $id, array( 'liberonda_forms' => array( 'message' => "Message number $i from one office network." ) ), $meta );
}
$list = Entries::query( array( 'form' => $id, 'status' => 'quarantine', 'per_page' => 1 ) );
liberonda_forms_ok( in_array( 'rate_network', array_column( $list['items'][0]['spam_reasons'], 'code' ), true ), 'many messages from one network are noticed' );
liberonda_forms_eq( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE '%203.0.113%' OR option_name LIKE '%203.0.113%'" ), 'and no address is kept' ); // phpcs:ignore
spam_calm();

// Disposable addresses and repetition.
liberonda_forms_ok( in_array( 'disposable', spam_try( $id, $normal, null, false, false, array(), 'x@mailinator.com' )['codes'], true ), 'throwaway addresses are noticed' );
$rep = spam_try( $id, str_repeat( 'buy now ', 30 ) . str_repeat( '!', 40 ), null, false, false );
liberonda_forms_ok( in_array( 'repeated_words', array_column( (array) ( $rep['entry'] ? $rep['entry']['spam_reasons'] : array() ), 'code' ), true ), 'repetition is noticed' );

// The learned filter, in scripts that are not Latin.
liberonda_forms_ok( count( Words::tokens( 'Дешёвые часы, казино и бонус! 便宜手表 שלום עולם مرحبا' ) ) >= 8, 'words of any script are found' );
liberonda_forms_eq( null, Words::probability( 'казино бонус' ), 'no opinion without examples' );
for ( $i = 0; $i < 12; $i++ ) {
	Words::learn( "Казино бонус выиграй деньги прямо сейчас $i-ый раз 免费赌场", true );
	Words::learn( "Здравствуйте, когда начинается вечерний курс итальянского языка? Спасибо $i", false );
}
liberonda_forms_ok( Words::probability( 'выиграй деньги в казино, бонус сейчас' ) > 0.95, 'spam words are learned' );
liberonda_forms_ok( Words::probability( 'когда начинается курс языка? спасибо' ) < 0.05, 'good words too' );
liberonda_forms_eq( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM $words WHERE word <> '__total' AND word NOT REGEXP '^[0-9a-f]{16}$'" ), 'only hashes are stored' ); // phpcs:ignore
$alone = spam_try( $id, 'Выиграй деньги в казино, бонус прямо сейчас', null, false, false );
liberonda_forms_eq( array( 'new', 25 ), array( $alone['status'], $alone['score'] ), 'without script learned words alone weigh 10' );
$learned = spam_try( $id, 'Выиграй деньги в казино, бонус прямо сейчас http://kazino.example/x', null, false, false );
liberonda_forms_ok( 'quarantine' === $learned['status'] && in_array( 'words', $learned['codes'], true ), 'learned spam is put aside' );

// Release teaches "good", reject teaches "spam".
$total = function () use ( $wpdb, $words ) {
	return $wpdb->get_row( "SELECT spam, ham FROM $words WHERE word = '__total'", ARRAY_A ); // phpcs:ignore
};
$before = $total();
liberonda_forms_ok( Entries::release( $learned['entry']['id'] ), 'released' );
liberonda_forms_ok( ! Entries::release( $learned['entry']['id'] ), 'only once' );
liberonda_forms_eq( $before['ham'] + 1, (int) $total()['ham'], 'the filter learned a good one' );
liberonda_forms_ok( Entries::reject( $learned['entry']['id'] ), 'rejected' );
liberonda_forms_eq( array( (int) $before['ham'], $before['spam'] + 1 ), array( (int) $total()['ham'], (int) $total()['spam'] ), 'the vote changed: not one more' );

// A form with the filter switched off accepts everything.
$open = liberonda_forms_make(
	array(
		'title'    => 'lbfspam No filter',
		'fields'   => array( array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M' ), array( 'key' => 'name', 'type' => 'text', 'label' => 'N' ), array( 'key' => 'email', 'type' => 'email', 'label' => 'E' ) ),
		'settings' => array( 'spam' => array( 'enabled' => false ) ),
	),
	true
);
liberonda_forms_eq( 'new', spam_try( $open, $advert, $robot )['status'], 'switched off means off' );

spam_calm();
// Real visitors and the bots of the lab, row by row.
spam_calm();
$wpdb->query( "DELETE FROM $words" ); // phpcs:ignore
$table = liberonda_forms_make(
	array(
		'title'    => 'lbfspam Table',
		'language' => 'it_IT',
		'fields'   => array(
			array( 'key' => 'name', 'type' => 'name', 'label' => 'N' ),
			array( 'key' => 'email', 'type' => 'email', 'label' => 'E' ),
			array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M' ),
		),
	),
	true
);
$many = array();
$answers = array();
for ( $i = 0; $i < 22; $i++ ) {
	$many[]          = array( 'key' => "q$i", 'type' => 'text', 'label' => "Q$i" );
	$answers[ "q$i" ] = 'no';
}
$questions = liberonda_forms_make( array( 'title' => 'lbfspam Questions', 'fields' => $many ), true );

/** Sends as the script or the browser would, solving a calculation when asked. */
function spam_row( $form, array $answers_posted, array $o ) {
	static $n = 0;
	$n++;
	$js   = empty( $o['nojs'] );
	$post = array( 'liberonda_forms' => $answers_posted ) + ( isset( $o['post'] ) ? $o['post'] : array() );
	$mode = isset( $o['token'] ) ? $o['token'] : ( $js ? 'fresh' : 'none' );
	if ( 'fresh' === $mode ) {
		$post['liberonda_forms_token'] = Submission::token( $form );
	} elseif ( 'week' === $mode ) {
		$post['liberonda_forms_token'] = Settings::sign( 'token', array( 'f' => $form, 't' => time() - 7 * DAY_IN_SECONDS, 'n' => "w$n" . wp_rand() ), -5 * DAY_IN_SECONDS );
	}
	$signals = array_key_exists( 'signals', $o ) ? $o['signals'] : ( $js ? array() : null );
	if ( null !== $signals ) {
		$post['liberonda_forms_signals'] = wp_json_encode( $signals + array( 'webdriver' => false, 'keys' => 40, 'pointer' => 3, 'paste' => 0, 'ms' => 20000 ) );
	}
	$meta   = array( 'js' => $js, 'ip' => isset( $o['ip'] ) ? $o['ip'] : '93.' . wp_rand( 1, 250 ) . '.' . wp_rand( 1, 250 ) . '.7', 'user_agent' => "row$n" );
	$before = Entries::query( array( 'form' => $form, 'status' => 'all', 'per_page' => 1 ) )['total'];
	$r      = Submission::process( $form, $post, $meta );
	if ( 'challenge' === $r['status'] ) {
		$k = 0;
		while ( ! Proof::zero_bits( hash( 'sha256', $r['salt'] . ':' . $k, true ), $r['bits'] ) ) {
			$k++;
		}
		$r = Submission::process( $form, array( 'liberonda_forms_salt' => $r['salt'], 'liberonda_forms_proof' => (string) $k ) + $post, $meta );
	}
	$after = Entries::query( array( 'form' => $form, 'status' => 'all', 'per_page' => 1 ) );
	$e     = $after['total'] > $before ? $after['items'][0] : null;
	return array( $e ? ( 'quarantine' === $e['status'] ? 'quarantine' : 'accept' ) : $r['status'], $e ? $e['spam_score'] : 0 );
}

$m     = 'Buongiorno, vorrei sapere quando inizia il corso serale. Grazie.';
$zh    = '您好，我想咨询一下意大利语课程的开课时间和费用，谢谢。';
$ar    = 'مرحبا، أود أن أعرف موعد بدء الدورة المسائية القادمة وتكلفتها، شكرا جزيلا لكم';
$ad    = 'Cheap watches and casino bonus, buy now';
$trap  = Guard::trap( $table );
$order = "maglia rossa taglia M\nmaglia blu taglia M\nmaglia verde taglia L\nmaglia rossa taglia S\nmaglia blu taglia L\nmaglia verde taglia M\nmaglia rossa taglia L\nmaglia blu taglia S";
$two   = ' https://rossi.it/a https://b.it/c';
$rows  = array(
	array( 'normal, script', $m, array(), 'accept' ),
	array( 'normal, no script', $m, array( 'nojs' => 1 ), 'accept' ),
	array( 'autofill in 0.8 s, one tap', $m, array( 'signals' => array( 'ms' => 800, 'keys' => 0 ) ), 'accept' ),
	array( 'manager fills and sends, no events', $m, array( 'signals' => array( 'ms' => 800, 'keys' => 0, 'pointer' => 0 ) ), 'accept' ),
	array( 'manager fills the trap', $m, array( 'post' => array( $trap => 'https://rossi.it' ) ), 'accept' ),
	array( 'screen reader, no events', $m, array( 'signals' => array( 'keys' => 0, 'pointer' => 0 ) ), 'accept' ),
	array( 'page open three hours', $m, array( 'signals' => array( 'ms' => 10800000 ) ), 'accept' ),
	array( 'clock jumped back', $m, array( 'signals' => array( 'ms' => -60000 ) ), 'accept' ),
	array( 'no signals, token fresh', $m, array( 'signals' => null ), 'accept' ),
	array( 'no signals, token blocked', $m, array( 'signals' => null, 'token' => 'none' ), 'accept' ),
	array( 'token a week old', $m, array( 'token' => 'week' ), 'accept' ),
	array( 'token a week old, 1 link', "$m https://rossi.it", array( 'token' => 'week' ), 'accept' ),
	array( 'token a week old, 2 links', $m . $two, array( 'token' => 'week' ), 'accept' ),
	array( '1 link, script', "$m https://rossi.it", array(), 'accept' ),
	array( '2 links, script', $m . $two, array(), 'accept' ),
	array( '3 links, script', "$m$two https://c.it", array(), 'accept' ),
	array( '1 link, no script', "$m https://rossi.it", array( 'nojs' => 1 ), 'accept' ),
	array( '2 links, no script', $m . $two, array( 'nojs' => 1 ), 'quarantine' ),
	array( '3 links, no script', "$m$two https://c.it", array( 'nojs' => 1 ), 'quarantine' ),
	array( '3 links, autofill 2 s', "$m$two https://c.it", array( 'signals' => array( 'ms' => 2000 ) ), 'accept' ),
	array( 'Chinese', $zh, array(), 'accept' ),
	array( 'Chinese, no script', $zh, array( 'nojs' => 1 ), 'accept' ),
	array( 'Chinese, 2 links', $zh . $two, array(), 'accept' ),
	array( 'Arabic', $ar, array(), 'accept' ),
	array( 'Arabic, no script', $ar, array( 'nojs' => 1 ), 'accept' ),
	array( 'Arabic, 2 links', $ar . $two, array(), 'accept' ),
	array( 'order list', $order, array(), 'accept' ),
	array( 'order list, no script', $order, array( 'nojs' => 1 ), 'accept' ),
	array( 'mistyped domain, 1 link, no script', "$m https://rossi.it", array( 'nojs' => 1, 'email' => 'maria@gmial.con' ), 'accept' ),
	array( 'BOT automated browser, advert', "$ad$two", array( 'signals' => array( 'webdriver' => true, 'keys' => 0, 'pointer' => 0, 'ms' => 400 ) ), 'quarantine' ),
	array( 'BOT curl to the page, links', "$ad http://a.com http://b.com", array( 'nojs' => 1 ), 'quarantine' ),
	array( 'BOT curl to the API, links', "$ad http://a.com http://b.com", array( 'signals' => null, 'token' => 'none' ), 'quarantine' ),
	array( 'BOT curl, 6 short and bare links', "$ad t.me/casino bit.ly/a1 wa.me/3912 bonus.casino/x shop.it/y best.eu/z", array( 'nojs' => 1 ), 'quarantine' ),
	array( 'BOT curl, 1 short link', "$ad bit.ly/a1", array( 'nojs' => 1 ), 'quarantine' ),
	array( 'BOT trap posted as array', $ad, array( 'nojs' => 1, 'post' => array( $trap => array( '' ) ) ), 'quarantine' ),
);
foreach ( $rows as $i => $row ) {
	spam_calm();
	list( $label, $text, $o, $want ) = $row;
	$got = spam_row( $table, array( 'name' => array( 'first' => 'Maria', 'last' => 'Rossi' ), 'email' => isset( $o['email'] ) ? $o['email'] : "row$i." . wp_generate_password( 5, false ) . '@example.test', 'message' => $text ), $o );
	echo sprintf( "row %-40s %-10s %d\n", $label, $got[0], $got[1] );
	liberonda_forms_eq( $want, $got[0], "table: $label" );
}
foreach ( array( '22 answers "no"' => array(), '22 answers "no", no script' => array( 'nojs' => 1 ) ) as $label => $o ) {
	spam_calm();
	for ( $i = 0; $i < 4; $i++ ) {
		$got = spam_row( $questions, $answers, $o );
	}
	echo sprintf( "row %-40s %-10s %d\n", "$label, 4th time", $got[0], $got[1] );
	liberonda_forms_eq( 'accept', $got[0], "table: $label" );
}
// One address: a school behind it, and then a flood.
foreach ( array( 'script' => array(), 'no script' => array( 'nojs' => 1 ) ) as $label => $o ) {
	spam_calm();
	$seen = array();
	for ( $i = 1; $i <= 105; $i++ ) {
		$got = spam_row( $table, array( 'email' => 'school' . $i . str_replace( ' ', '', $label ) . '@example.test', 'message' => "Iscrizione alunno numero $i" ), $o + array( 'ip' => '93.33.33.33' ) );
		$seen[ $i ] = $got;
	}
	echo "row one address, $label: #5 {$seen[5][0]} {$seen[5][1]}, #15 {$seen[15][0]} {$seen[15][1]}, #40 {$seen[40][0]} {$seen[40][1]}, #105 {$seen[105][0]} {$seen[105][1]}\n";
	liberonda_forms_eq( 'accept', $seen[5][0], "table: 5th from one address, $label" );
	// Ten in an hour are 15 points: enough to wait, without script, on top of the 15 of no token.
	liberonda_forms_eq( 'script' === $label ? 'accept' : 'quarantine', $seen[15][0], "table: 15th from one address, $label" );
	liberonda_forms_eq( 'script' === $label ? 'accept' : 'quarantine', $seen[105][0], "table: 105th from one address, $label" );
}
spam_calm();
$private = spam_row( $table, array( 'message' => 'from behind the proxy' ), array( 'ip' => '10.1.1.1' ) );
for ( $i = 0; $i < 30; $i++ ) {
	$private = spam_row( $table, array( 'message' => "behind the proxy number $i" ), array( 'ip' => '10.1.1.1' ) );
}
liberonda_forms_eq( 0, $private[1], 'a private address has no network points' );
liberonda_forms_eq( 3, Liberonda\Forms\Spam\Links::number( 'vedi rossi.it, www.bianchi.de e sito.photography/x' ), 'bare domains are links' );
liberonda_forms_eq( 0, Liberonda\Forms\Spam\Links::number( 'scrivi a mario@rossi.it, allego foto.jpg, cv.pdf e index.php. Ciao.come va? es. versione 2.0' ), 'addresses and file names are not' );

// No name is looked up before the message is stored.
$looked = 0;
$count  = function ( $answer ) use ( &$looked ) {
	$looked++;
	return false;
};
add_filter( 'liberonda_forms_dns_answer', $count, 20 );
$domain = 'lbf' . wp_rand( 1000, 999999 ) . '-nomx.it';
spam_calm();
spam_row( $table, array( 'email' => "a@$domain", 'message' => 'late check' ), array( 'nojs' => 1 ) );
$late = Entries::query( array( 'form' => $table, 'status' => 'all', 'per_page' => 1 ) )['items'][0];
liberonda_forms_eq( 0, $looked, 'no DNS while the visitor waits' );
spam_row( $table, array( 'email' => "b@b-$domain", 'message' => 'late check two' ), array( 'nojs' => 1 ) );
$crons = 0;
foreach ( _get_cron_array() as $hooks ) {
	$crons += isset( $hooks['liberonda_forms_domain_event'] ) ? count( $hooks['liberonda_forms_domain_event'] ) : 0;
}
liberonda_forms_eq( 1, $crons, 'one event for the batch' );
do_action( 'liberonda_forms_domain_event' );
liberonda_forms_ok( false !== strpos( implode( ' ', array_column( Entries::notes( $late['id'] ), 'text' ) ), "$domain cannot receive" ), 'and leaves a note' );
wp_unschedule_hook( 'liberonda_forms_domain_event' );
remove_filter( 'liberonda_forms_dns_answer', $count, 20 );
delete_transient( 'liberonda_forms_mx_' . md5( $domain ) );

add_filter( 'liberonda_forms_dns_check', '__return_false' );
liberonda_forms_eq( null, Liberonda\Forms\Spam\Email_Domain::receives_mail( "c-$domain" ), 'switched off: nothing is looked up' );
remove_filter( 'liberonda_forms_dns_check', '__return_false' );

// Only free text can be repetition; the calculation does not tell the score.
liberonda_forms_ok( in_array( Liberonda\Forms\Spam\Proof::create( 1, 30 )['bits'], array( 14 ), true ) && 16 === Liberonda\Forms\Spam\Proof::create( 1, 45 )['bits'] && 16 === Liberonda\Forms\Spam\Proof::create( 1, 59 )['bits'], 'two levels of work' );

// Opening teaches nothing; archiving teaches once; a changed verdict replaces the vote.
$wpdb->query( "DELETE FROM $words" ); // phpcs:ignore
spam_calm();
spam_row( $table, array( 'message' => 'una domanda sulla fattura di dicembre' ), array() );
$entry = Entries::query( array( 'form' => $table, 'status' => 'all', 'per_page' => 1 ) )['items'][0];
$votes = function () use ( $wpdb, $words ) {
	$row = $wpdb->get_row( "SELECT spam, ham FROM $words WHERE word = '__total'", ARRAY_A ); // phpcs:ignore
	return $row ? array( (int) $row['spam'], (int) $row['ham'] ) : array( 0, 0 );
};
Entries::set_status( $entry['id'], 'read' );
liberonda_forms_eq( array( 0, 0 ), $votes(), 'opened: nothing learned' );
Entries::set_status( $entry['id'], 'archived' );
Entries::set_status( $entry['id'], 'read' );
Entries::set_status( $entry['id'], 'archived' );
liberonda_forms_eq( array( 0, 1 ), $votes(), 'archived: learned once' );
Entries::reject( $entry['id'] );
liberonda_forms_eq( array( 1, 0 ), $votes(), 'spam: the vote changes' );
Entries::set_status( $entry['id'], 'read' );
liberonda_forms_eq( array( 0, 0 ), $votes(), 'taken out of spam: the vote is taken back' );
liberonda_forms_ok( ! in_array( 'vote', array_column( Entries::notes( $entry['id'] ), 'kind' ), true ), 'votes are not notes' );

// Rejected spam of ordinary words does not shut out an honest person without script.
$wpdb->query( "DELETE FROM $words" ); // phpcs:ignore
for ( $i = 0; $i < 12; $i++ ) {
	Words::learn( "buongiorno vorrei sapere quando inizia il corso serale grazie $i", true );
	Words::learn( "fattura pagamento ricevuta importo bonifico scadenza $i", false );
}
spam_calm();
liberonda_forms_eq( array( 'accept', 25 ), spam_row( $table, array( 'message' => $m ), array( 'nojs' => 1 ) ), 'learned words alone, no script' );
$wpdb->query( "DELETE FROM $words" ); // phpcs:ignore

// The same petition from different people.
$petition = 'Chiedo al Comune di non chiudere la biblioteca di quartiere, che serve a tutti noi ogni giorno.';
foreach ( array( 'script' => array(), 'no script' => array( 'nojs' => 1 ) ) as $label => $o ) {
	spam_calm();
	$seen = array();
	for ( $i = 1; $i <= 12; $i++ ) {
		$seen[ $i ] = spam_row( $table, array( 'email' => "p$i-" . str_replace( ' ', '', $label ) . '@example.test', 'message' => $petition ), $o );
	}
	echo "row petition, $label: #4 {$seen[4][0]} {$seen[4][1]}, #10 {$seen[10][0]} {$seen[10][1]}, #12 {$seen[12][0]} {$seen[12][1]}\n";
	liberonda_forms_eq( 'accept', $seen[4][0], "petition 4th, $label" );
	liberonda_forms_eq( 'accept', $seen[10][0], "petition 10th, $label" );
	liberonda_forms_eq( 'script' === $label ? 'accept' : 'quarantine', $seen[12][0], "petition 12th, $label" );
}

// The number of messages alone is answered with the calculation, not together with much else.
foreach ( array( 1, 2, 3 ) as $links ) {
	spam_calm();
	$count = array();
	for ( $i = 1; $i <= 45; $i++ ) {
		$got              = spam_row( $table, array( 'message' => "$ad n$i" . str_repeat( " http://a$i.com/x", $links ) ), array( 'ip' => '93.55.5.5' ) );
		$count[ $got[0] ] = isset( $count[ $got[0] ] ) ? $count[ $got[0] ] + 1 : 1;
	}
	echo "row flood of 45 from one address, $links links: " . wp_json_encode( $count ) . "\n";
	liberonda_forms_eq( 1 === $links ? 'accept' : 'quarantine', $got[0], "45th with $links links" );
}
$low = function () {
	return 20;
};
add_filter( 'liberonda_forms_network_flood', $low );
spam_calm();
for ( $i = 1; $i <= 22; $i++ ) {
	$got = spam_row( $table, array( 'message' => "nothing wrong $i" ), array( 'ip' => '93.66.6.6' ) );
}
liberonda_forms_eq( array( 'quarantine', 100 ), $got, 'above the flood limit everything waits, with script too' );
remove_filter( 'liberonda_forms_network_flood', $low );
for ( $i = 0; $i < 320; $i++ ) {
	Liberonda\Forms\Spam\Counter::add( 'manytest' );
}
liberonda_forms_eq( 320, Liberonda\Forms\Spam\Counter::count( 'manytest' ), 'the counter reaches the flood limit' );

// Tokens older than a month count as none; a spent token stays spent.
spam_calm();
$year = Settings::sign( 'token', array( 'f' => $table, 't' => time() - 300 * DAY_IN_SECONDS, 'n' => 'year' ), -298 * DAY_IN_SECONDS );
$got  = spam_row( $table, array( 'message' => "$ad http://a.com/1 http://b.com/2" ), array( 'token' => 'none', 'signals' => array(), 'post' => array( 'liberonda_forms_token' => $year ) ) );
echo "row token 300 days old, 2 links: {$got[0]} {$got[1]}\n";
liberonda_forms_eq( 'quarantine', $got[0], 'a token of last year' );
$once = array( 'token' => 'none', 'post' => array( 'liberonda_forms_token' => Submission::token( $table ) ) );
spam_row( $table, array( 'message' => 'first use' ), $once );
Entries::delete( Entries::query( array( 'form' => $table, 'status' => 'all', 'per_page' => 1 ) )['items'][0]['id'] );
spam_row( $table, array( 'message' => 'first use' ), $once );
$spent = Entries::query( array( 'form' => $table, 'status' => 'all', 'per_page' => 1 ) )['items'][0];
liberonda_forms_ok( in_array( 'token_used', array_column( $spent['spam_reasons'], 'code' ), true ), 'spent after deletion' );

// A missing space is not a link; names of sites in a sentence are at most one.
foreach (
	array(
		'Salve.In attesa di risposta.Me lo dica.In fretta.It works.At home.Be quick.Is ok' => 0,
		'grazie.Vorrei sapere.Ciao' => 0,
		'Il nostro sito rossi.it e quello di bianchi.com non funzionano' => 1,
		'rossi.it, bianchi.com e https://verdi.it/x' => 2,
		't.me/casino bit.ly/a1 shop.it/y' => 3,
	) as $text => $n
) {
	liberonda_forms_eq( $n, Liberonda\Forms\Spam\Links::number( $text ), "links in: $text" );
}
liberonda_forms_ok( ! preg_match( '/web|site|url|name|mail|phone|tel|addr|company|user|pass/i', Guard::trap( $table ) ), 'the trap has a neutral name' );
$wpdb->query( "DELETE FROM $words" ); // phpcs:ignore
spam_calm();
for ( $i = 0; $i < 12; $i++ ) {
	Words::learn( "casino bonus vincita subito $i", true );
	Words::learn( "buongiorno corso serale informazioni $i", false );
}
$check = ( new Words() )->check( array( 'text' => 'casino bonus vincita subito' ) );
liberonda_forms_ok( $check && 25 === $check[0]['points'], 'at most 25 points' );
$secret = function () {
	return str_repeat( 'b', 64 );
};
add_filter( 'pre_option_liberonda_forms_secret', $secret );
liberonda_forms_eq( null, Words::probability( 'casino bonus vincita subito' ), 'a new secret starts afresh' );
liberonda_forms_eq( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM $words" ), 'and clears the old words' ); // phpcs:ignore
remove_filter( 'pre_option_liberonda_forms_secret', $secret );
Words::probability( 'x y z abc' );
liberonda_forms_done();
