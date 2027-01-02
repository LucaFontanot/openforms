<?php
/**
 * Captchas and Akismet: what is asked, and what becomes of the message. Every answer is invented.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Captcha\Captcha;
use Liberonda\Forms\Integrations;

$site    = Captcha::OPTION . '@captcha';
$options = array( $site => get_option( $site ) );
foreach ( array_keys( Captcha::PROVIDERS ) as $id ) {
	$options[ Integrations::OPTION . $id ]            = get_option( Integrations::OPTION . $id );
	$options[ Integrations::OPTION . '@' . $id ] = get_option( Integrations::OPTION . '@' . $id );
}
Captcha::save_site( array( 'provider' => '', 'load' => 'page', 'on_down' => 'challenge', 'akismet' => false ) );

$home = (string) wp_parse_url( home_url(), PHP_URL_HOST );
$net  = (object) array( 'asked' => array(), 'status' => 200, 'body' => '', 'down' => false );
add_filter(
	'pre_http_request',
	static function ( $done, $args, $url ) use ( $net ) {
		$net->asked[] = array( 'url' => $url ) + $args;
		return $net->down ? new WP_Error( 'http_request_failed', 'timed out' ) : array( 'response' => array( 'code' => $net->status, 'message' => '' ), 'headers' => array(), 'body' => is_string( $net->body ) ? $net->body : wp_json_encode( $net->body ), 'cookies' => array(), 'filename' => null );
	},
	1,
	3
);

$base  = array(
	'title'  => 'Captcha',
	'fields' => array(
		array( 'id' => 'f1', 'type' => 'text', 'key' => 'name', 'label' => 'Name' ),
		array( 'id' => 'f2', 'type' => 'text', 'key' => 'private', 'label' => 'Private', 'sensitive' => true ),
	),
);
$doc   = static function ( array $captcha ) use ( $base ) {
	return array( 'id' => 4 ) + Liberonda\Forms\Schema::sanitize( $base + array( 'settings' => array( 'captcha' => $captcha ) ) );
};
$start = array( 'score' => 0, 'reasons' => array(), 'action' => 'accept' );
$weigh = static function ( array $form, $token = 'token', array $meta = array(), array $post = array() ) use ( $start, $net ) {
	$net->asked = array();
	return Captcha::weigh( $start, $form, array( 'name' => 'Anna', 'private' => 'my-secret-answer' ), array( 'post' => $post + array( 'liberonda_forms_captcha' => $token ), 'meta' => $meta + array( 'js' => true, 'ip' => '203.0.113.5', 'user_agent' => 'Test', 'source_url' => home_url( '/' ), 'source' => 'rest' ) ) );
};

// The settings of a form.
$clean = Captcha::clean( array() );
liberonda_forms_eq( $clean, Captcha::clean( $clean ), 'cleaning again changes nothing' );
liberonda_forms_eq( array( 'site', 0.5, 'site' ), array( $clean['provider'], $clean['score'], $clean['load'] ), 'a form does as the site' );
liberonda_forms_eq( array( 'site', '', 1 ), array_values( array_intersect_key( Captcha::clean( array( 'provider' => 'evil', 'language' => '"><b', 'score' => 7 ) ), array_flip( array( 'provider', 'language', 'score' ) ) ) ), 'nothing else gets in' );
liberonda_forms_eq( $start, $weigh( $doc( array( 'provider' => 'turnstile' ) ) ), 'without keys nothing is asked' );
liberonda_forms_eq( array(), $net->asked, 'really nothing' );

$good = array(
	'recaptcha'            => array( 'https://www.google.com/recaptcha/api/siteverify', array( 'success' => true, 'hostname' => $home ) ),
	'recaptcha-invisible'  => array( 'https://www.google.com/recaptcha/api/siteverify', array( 'success' => true, 'hostname' => $home ) ),
	'recaptcha-v3'         => array( 'https://www.google.com/recaptcha/api/siteverify', array( 'success' => true, 'hostname' => $home, 'action' => 'liberonda_forms_4', 'score' => 0.9 ) ),
	'recaptcha-enterprise' => array( 'https://recaptchaenterprise.googleapis.com/v1/projects/abc/assessments', array( 'tokenProperties' => array( 'valid' => true, 'hostname' => $home, 'action' => 'liberonda_forms_4' ), 'riskAnalysis' => array( 'score' => 0.9 ) ) ),
	'hcaptcha'             => array( 'https://api.hcaptcha.com/siteverify', array( 'success' => true, 'hostname' => $home ) ),
	'turnstile'            => array( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', array( 'success' => true, 'hostname' => $home, 'action' => 'liberonda_forms_4' ) ),
	'friendly-captcha'     => array( 'https://global.frcapi.com/api/v2/captcha/siteverify', array( 'success' => true, 'data' => array( 'challenge' => array( 'origin' => 'https://' . $home ) ) ) ),
);
foreach ( $good as $id => list( $url, $answer ) ) {
	$one  = Captcha::provider( $id );
	$keys = array( 'site_key' => 'site-key', 'secret_key' => 'secret-key-value' ) + ( 'recaptcha-enterprise' === $id ? array( 'project' => 'abc' ) : array() );
	Integrations::save_site( $one, $keys );
	liberonda_forms_ok( $one->configured(), "$id has its keys" );
	$form        = $doc( array( 'provider' => $id ) );
	$net->status = 200;
	$net->body   = $answer;
	liberonda_forms_eq( $start, $weigh( $form ), "$id: a good token changes nothing" );
	liberonda_forms_eq( $url, strtok( $net->asked[0]['url'], '?' ), "$id is asked at its address" );
	liberonda_forms_ok( $net->asked[0]['timeout'] <= 5, "$id: the visitor does not wait long" );
	liberonda_forms_ok( false === strpos( wp_json_encode( $net->asked[0]['body'] ), '203.0.113.5' ), "$id does not get the IP address from the server" );

	$out = $weigh( $form, '' );
	liberonda_forms_ok( ! empty( $out['error'] ) && ! $net->asked, "$id: without a token the visitor is asked" );
	$out = $weigh( $form, '', array( 'js' => false ) );
	liberonda_forms_eq( 'quarantine', $out['action'], "$id: without a script it waits for a person" );
	$out = $weigh( $form, '', array(), array( 'liberonda_forms_captcha_state' => 'blocked' ) );
	liberonda_forms_eq( 'quarantine', $out['action'], "$id: blocked, the same" );

	$net->body = 'recaptcha-enterprise' === $id ? array( 'tokenProperties' => array( 'valid' => false ) ) : array( 'success' => false, 'error-codes' => array( 'timeout-or-duplicate' ) );
	liberonda_forms_ok( ! empty( $weigh( $form )['error'] ), "$id: an old token is asked again" );

	$other = $answer;
	if ( isset( $other['hostname'] ) ) {
		$other['hostname'] = 'elsewhere.example';
	} elseif ( isset( $other['tokenProperties'] ) ) {
		$other['tokenProperties']['hostname'] = 'elsewhere.example';
	} else {
		$other['data']['challenge']['origin'] = 'https://elsewhere.example';
	}
	$net->body = $other;
	liberonda_forms_eq( 'quarantine', $weigh( $form )['action'], "$id: solved elsewhere" );

	$net->down = true;
	liberonda_forms_eq( 'challenge', $weigh( $form )['action'], "$id: out of reach, our own check" );
	Captcha::save_site( array( 'on_down' => 'quarantine' ) );
	liberonda_forms_eq( 'quarantine', $weigh( $form )['action'], "$id: or quarantine" );
	Captcha::save_site( array( 'on_down' => 'challenge' ) );
	$net->down = false;

	$html = Captcha::html( '', liberonda_forms_make( $base + array( 'settings' => array( 'captcha' => array( 'provider' => $id ) ) ), true ), array( 'lang' => 'en_US', 'instance' => 'lbf-4', 'preview' => false ) );
	liberonda_forms_ok( false !== strpos( $html, 'data-lbf-captcha=' ) && false === strpos( $html, 'secret-key-value' ), "$id: the box is printed without the secret" );
	liberonda_forms_ok( false === strpos( $html, '<script' ) && false !== strpos( $html, '<noscript>' ), "$id: nothing loads by itself, and no script is explained" );
}

// The score.
$net->body = array( 'success' => true, 'hostname' => $home, 'action' => 'liberonda_forms_4', 'score' => 0.3 );
liberonda_forms_eq( 'quarantine', $weigh( $doc( array( 'provider' => 'recaptcha-v3', 'score' => 0.5 ) ) )['action'], 'a low score waits' );
liberonda_forms_eq( 'accept', $weigh( $doc( array( 'provider' => 'recaptcha-v3', 'score' => 0.2 ) ) )['action'], 'the form chooses how low' );
$net->body['action'] = 'liberonda_forms_99';
liberonda_forms_eq( 'quarantine', $weigh( $doc( array( 'provider' => 'recaptcha-v3', 'score' => 0.2 ) ) )['action'], 'a token of another form' );

// Wrong keys are the fault of the owner, not of the visitor.
$net->body = array( 'success' => false, 'error-codes' => array( 'invalid-input-secret' ) );
liberonda_forms_eq( 'challenge', $weigh( $doc( array( 'provider' => 'turnstile' ) ) )['action'], 'wrong keys do not stop visitors' );
liberonda_forms_eq( 'attention', Captcha::provider( 'turnstile' )->health(), 'the owner is told' );
liberonda_forms_ok( is_wp_error( Captcha::provider( 'turnstile' )->test() ), 'and the test of the keys says so' );
$net->body = array( 'success' => false, 'error-codes' => array( 'invalid-input-response' ) );
liberonda_forms_ok( ! is_wp_error( Captcha::provider( 'turnstile' )->test() ), 'a refused token shows that the secret is right' );

// Every documented answer. "challenge" lets a message pass with our own check, so it is only for what no visitor can cause.
$codes  = array(
	'missing-input-secret'     => array( 'challenge', true ),
	'invalid-input-secret'     => array( 'challenge', true ),
	'missing-remoteip'         => array( 'challenge', true ),
	'invalid-remoteip'         => array( 'challenge', true ),
	'internal-error'           => array( 'challenge', false ),
	'missing-input-response'   => array( 'again', false ),
	'invalid-input-response'   => array( 'again', false ),
	'expired-input-response'   => array( 'again', false ),
	'already-seen-response'    => array( 'again', false ),
	'timeout-or-duplicate'     => array( 'again', false ),
	'bad-request'              => array( 'quarantine', false ),
	'sitekey-secret-mismatch'  => array( 'quarantine', false ),
	'not-using-dummy-passcode' => array( 'quarantine', false ),
	'invalid-keys'             => array( 'quarantine', false ),
	'something-new'            => array( 'again', false ),
);
$answer = static function ( $id, $status, $body, array $expected, $text ) use ( $net, $weigh, $doc ) {
	Captcha::provider( $id )->remember( array( 'error' => null ) );
	$net->status = $status;
	$net->body   = $body;
	$out         = $weigh( $doc( array( 'provider' => $id ) ) );
	liberonda_forms_eq( $expected, array( ! empty( $out['error'] ) ? 'again' : $out['action'], 'attention' === Captcha::provider( $id )->health() ), "$id: $text" );
	Captcha::provider( $id )->remember( array( 'error' => null ) );
};
foreach ( array( 'recaptcha', 'recaptcha-invisible', 'recaptcha-v3', 'hcaptcha', 'turnstile' ) as $id ) {
	foreach ( $codes as $code => $expected ) {
		foreach ( array( 200, 400 ) as $status ) {
			$answer( $id, $status, array( 'success' => false, 'error-codes' => array( $code ) ), $expected, "$code with $status" );
		}
	}
}
foreach ( array( 'MALFORMED', 'EXPIRED', 'DUPE', 'MISSING', 'INVALID_REASON_UNSPECIFIED', 'UNKNOWN_INVALID_REASON' ) as $code ) {
	$answer( 'recaptcha-enterprise', 200, array( 'tokenProperties' => array( 'valid' => false, 'invalidReason' => $code ) ), array( 'again', false ), $code );
}
foreach ( array( 'KEY_MISMATCH', 'SITE_MISMATCH', 'DOMAIN_MISMATCH', 'UNEXPECTED_ACTION', 'BROWSER_ERROR' ) as $code ) {
	$answer( 'recaptcha-enterprise', 200, array( 'tokenProperties' => array( 'valid' => false, 'invalidReason' => $code ) ), array( 'quarantine', false ), $code );
}
$answer( 'recaptcha-enterprise', 400, array( 'error' => array( 'message' => 'API key not valid.', 'details' => array( array( 'reason' => 'API_KEY_INVALID' ) ) ) ), array( 'challenge', true ), 'a wrong API key' );
$answer( 'recaptcha-enterprise', 400, array( 'error' => array( 'message' => 'Request contains an invalid argument.', 'status' => 'INVALID_ARGUMENT' ) ), array( 'quarantine', false ), 'a request it cannot read' );
$answer( 'recaptcha-enterprise', 403, array( 'error' => array( 'status' => 'PERMISSION_DENIED' ) ), array( 'challenge', true ), 'a key without the right' );
foreach (
	array(
		'auth_required'      => array( 401, 'challenge', true ),
		'auth_invalid'       => array( 401, 'challenge', true ),
		'sitekey_invalid'    => array( 400, 'challenge', true ),
		'response_missing'   => array( 400, 'again', false ),
		'bad_request'        => array( 400, 'quarantine', false ),
		'response_invalid'   => array( 200, 'again', false ),
		'response_timeout'   => array( 200, 'again', false ),
		'response_duplicate' => array( 200, 'again', false ),
	) as $code => $expected
) {
	$answer( 'friendly-captcha', $expected[0], array( 'success' => false, 'error' => array( 'error_code' => $code, 'detail' => 'Words' ) ), array_slice( $expected, 1 ), $code );
}
foreach ( array_keys( $good ) as $id ) {
	$answer( $id, 503, array( 'message' => 'Busy' ), array( 'challenge', false ), 'a problem of the service' );
	$answer( $id, 429, array( 'message' => 'Slow down' ), array( 'challenge', false ), 'too many questions' );
	$answer( $id, 413, '', array( 'quarantine', false ), 'a request too big for it' );
}
$net->status = 200;

// A token that cannot be one is not sent on, and the message is kept.
foreach ( array_keys( $good ) as $id ) {
	$form = $doc( array( 'provider' => $id ) );
	foreach ( array( str_repeat( 'a', 'turnstile' === $id ? 2049 : 16385 ), 'a b', "a\nb", "token\n", '<script>', "a\0", 'tökén', '%00', '"}' ) as $odd ) {
		$out = $weigh( $form, $odd );
		liberonda_forms_eq( array( 'quarantine', array() ), array( $out['action'], $net->asked ), "$id: not a token: " . substr( rawurlencode( $odd ), 0, 12 ) );
	}
	$net->body = $good[ $id ][1];
	liberonda_forms_eq( $start, $weigh( $form, '0.aZ9_-~+/=:|,' . str_repeat( 'b', 2000 ) ), "$id: a long token of the usual signs passes" );
}

// The same message sent twice, before and after our own check, asks once: a token is good once.
$net->body = array( 'success' => true, 'hostname' => $home );
$try       = array( 'liberonda_forms_try' => 'try' . wp_generate_password( 12, false ) );
$form      = $doc( array( 'provider' => 'turnstile' ) );
$weigh( $form, 'once', array(), $try );
$weigh( $form, 'once', array(), $try );
liberonda_forms_eq( array(), $net->asked, 'the second time nobody is asked' );
$weigh( $form, 'another', array(), $try );
liberonda_forms_eq( 1, count( $net->asked ), 'another token is a new question' );

// The site, and a form that wants none.
Captcha::save_site( array( 'provider' => 'turnstile' ) );
liberonda_forms_eq( 'turnstile', Captcha::of( $doc( array() ) )->id(), 'a form takes the one of the site' );
liberonda_forms_eq( null, Captcha::of( $doc( array( 'provider' => 'none' ) ) ), 'or none' );
liberonda_forms_eq( $start, $weigh( $doc( array() ), '', array( 'source' => 'api' ) ), 'the API is not asked' );

// Akismet.
Captcha::save_site( array( 'provider' => '', 'akismet' => true ) );
Integrations::save_site( Captcha::provider( 'akismet' ), array( 'api_key' => 'aki-key' ) );
$net->body = 'true';
$out       = $weigh( $doc( array() ) );
liberonda_forms_eq( array( 'quarantine', 'akismet' ), array( $out['action'], $out['reasons'][0]['code'] ), 'spam for Akismet waits' );
liberonda_forms_ok( false === strpos( wp_json_encode( $net->asked ), 'my-secret-answer' ), 'it never sees a sensitive answer' );
$net->body = 'false';
liberonda_forms_eq( 'accept', $weigh( $doc( array() ) )['action'], 'the rest passes' );
$net->down = true;
liberonda_forms_eq( 'accept', $weigh( $doc( array() ) )['action'], 'also when Akismet is down' );
$net->down = false;
$weigh( $doc( array( 'akismet' => 'off' ) ) );
liberonda_forms_eq( array(), $net->asked, 'a form can leave it out' );

// The privacy policy names what published forms choose for themselves, and nothing of a draft.
$policy = static function () {
	return implode( ' ', Liberonda\Forms\Services\Policy::texts() );
};
$names  = static function ( $text ) {
	return array( false !== strpos( $text, Captcha::provider( 'hcaptcha' )->name() ), false !== strpos( $text, 'Akismet' ) );
};
Captcha::save_site( array( 'provider' => '', 'akismet' => false ) );
Liberonda\Forms\Services\Policy::forget();
$usual = $names( $policy() );
$own   = liberonda_forms_make( $base + array( 'settings' => array( 'captcha' => array( 'provider' => 'hcaptcha', 'akismet' => 'on' ) ) ) );
liberonda_forms_eq( $usual, $names( $policy() ), 'a draft adds nothing to the privacy policy' );
Liberonda\Forms\Forms::publish( $own );
liberonda_forms_eq( array( true, true ), $names( $policy() ), 'the captcha and Akismet of one published form are named' );
$asked = $GLOBALS['wpdb']->num_queries;
$policy();
$again = $GLOBALS['wpdb']->num_queries - $asked;
liberonda_forms_ok( $again <= 4, "no document is read again: $again queries" );
$form = Liberonda\Forms\Forms::get( $own );
$form['doc']['settings']['captcha'] = Captcha::clean( array( 'provider' => 'none', 'akismet' => 'off' ) );
Liberonda\Forms\Forms::save( $own, $form['doc'] );
liberonda_forms_eq( array( true, true ), $names( $policy() ), 'an unpublished change does not count yet' );
Liberonda\Forms\Forms::publish( $own );
liberonda_forms_eq( $usual, $names( $policy() ), 'a published one does' );

foreach ( $options as $name => $value ) {
	if ( false === $value ) {
		delete_option( $name );
	} else {
		update_option( $name, $value );
	}
}
liberonda_forms_done();
