<?php
/**
 * What services must not do: call private hosts, carry a key to a new place, send paid texts
 * without end, or let a value change a path.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Integrations;
use Liberonda\Forms\Services\Address;
use Liberonda\Forms\Services\Connection;
use Liberonda\Forms\Services\Feeds;
use Liberonda\Forms\Services\Http;
use Liberonda\Forms\Services\Library;
use Liberonda\Forms\Services\OAuth;
use Liberonda\Forms\Services\Places;
use Liberonda\Forms\Services\Rest_Services;

wp_set_current_user( 1 );
$ids    = array_keys( Library::SERVICES );
$before = array();
foreach ( $ids as $one ) {
	foreach ( array( $one, '@' . $one ) as $name ) {
		$before[ $name ] = get_option( Integrations::OPTION . $name );
		delete_option( Integrations::OPTION . $name );
	}
}
$net  = (object) array( 'asked' => array(), 'body' => '{"id":"1"}' );
$fake = static function ( $done, $args, $url ) use ( $net ) {
	$net->asked[] = array( 'url' => $url ) + $args;
	return array( 'response' => array( 'code' => 200, 'message' => '' ), 'headers' => array(), 'body' => $net->body, 'cookies' => array(), 'filename' => null );
};

// Addresses.
$closed = array( '0.0.0.0', '10.1.2.3', '100.64.0.1', '100.127.255.255', '127.0.0.1', '169.254.169.254', '172.16.0.1', '172.31.255.255', '192.0.0.8', '192.0.2.1', '192.168.1.1', '198.18.0.1', '198.19.255.255', '198.51.100.7', '203.0.113.7', '224.0.0.1', '239.1.1.1', '240.0.0.1', '255.255.255.255', '::', '::1', '::ffff:127.0.0.1', '::ffff:a9fe:a9fe', '::127.0.0.1', '64:ff9b::a9fe:a9fe', '64:ff9b:1::1', 'fe80::1', 'fc00::1', 'fd12:3456::1', 'ff02::1', '2001:db8::1', '2001::1', '2002:7f00:1::1', '100::1', '', 'example.org' );
foreach ( $closed as $ip ) {
	liberonda_forms_ok( ! Address::is_public( $ip ), "closed: $ip" );
}
foreach ( array( '1.1.1.1', '100.63.255.255', '100.128.0.1', '172.15.0.1', '172.32.0.1', '192.0.1.1', '198.17.255.255', '198.20.0.1', '223.255.255.255', '::ffff:8.8.8.8', '64:ff9b::808:808', '2606:4700:4700::1111', '2001:4860:4860::8888' ) as $ip ) {
	liberonda_forms_ok( Address::is_public( $ip ), "open: $ip" );
}
liberonda_forms_eq( 'a.example:443:1.1.1.1,[2606:4700::1]', Address::pin( 'https://a.example/x', array( '1.1.1.1', '2606:4700::1' ), '8.0.0' ), 'the connection is told where to go' );
liberonda_forms_eq( 'a.example:8443:1.1.1.1', Address::pin( 'https://a.example:8443/x', array( '1.1.1.1', '1.0.0.1' ), '7.52.1' ), 'an old curl knows one address' );

// The real transport, with addresses that it must not reach.
foreach ( array( 'http://169.254.169.254/latest/', 'http://100.64.0.1/', 'http://127.1/', 'http://2130706433/', 'http://0x7f.1/', 'http://localhost:5678/', 'https://[::1]/', 'ftp://1.1.1.1/', 'http://1.1.1.1:22/', 'https://user:word@1.1.1.1/' ) as $url ) {
	$error = Http::send( 'GET', $url );
	liberonda_forms_ok( is_wp_error( $error ) && 'liberonda_forms_service_address' === $error->get_error_code() && ! $error->get_error_data()['retry'], "refused: $url" );
}
foreach ( array( 'http://10.0.0.1/', 'http://localhost:5678/webhook/a', 'http://1.1.1.1:1880/hook' ) as $url ) {
	$said = Http::send( 'GET', $url )->get_error_message();
	liberonda_forms_ok( false !== strpos( $said, 'liberonda_forms_allow_private_hosts' ) && false !== strpos( $said, Address::DOCS ), "it says what to do: $url" );
}
$error = Http::send( 'GET', 'https://nobody.invalid/' );
liberonda_forms_ok( is_wp_error( $error ) && $error->get_error_data()['retry'], 'a name that is not found now may be found later' );
$open = static function ( $allowed, $host ) {
	return '127.0.0.1' === $host;
};
add_filter( 'liberonda_forms_allow_private_hosts', $open, 10, 2 );
$error = Http::send( 'GET', 'http://127.0.0.1:9/' );
liberonda_forms_ok( is_wp_error( $error ) && 'liberonda_forms_service_unreachable' === $error->get_error_code(), 'the filter of the owner lets a request out' );
liberonda_forms_eq( 'liberonda_forms_service_address', Http::send( 'GET', 'http://10.0.0.1/' )->get_error_code(), 'only to the host he named' );
remove_filter( 'liberonda_forms_allow_private_hosts', $open, 10 );
liberonda_forms_ok( ! has_filter( 'pre_http_request' ) || ! has_action( 'http_api_curl' ), 'nothing stays behind' );

add_filter( 'pre_http_request', $fake, 1, 3 );

// A key is only sent where it was entered for. Every setting that is a text may decide a host.
foreach ( $ids as $id ) {
	$service = Library::get( $id );
	$schema  = $service->site_settings();
	$values  = array();
	foreach ( $schema as $item ) {
		$type                   = isset( $item['type'] ) ? $item['type'] : 'text';
		$values[ $item['key'] ] = 'channels' === $type ? array() : ( 'text' === $type ? 'one.' . ( isset( $item['hosts'] ) ? $item['hosts'][0] : 'example.org' ) : ( isset( $item['default'] ) ? $item['default'] : '' ) );
	}
	foreach ( $schema as $item ) {
		if ( 'text' !== ( isset( $item['type'] ) ? $item['type'] : 'text' ) ) {
			continue;
		}
		$other                 = $values;
		$other[ $item['key'] ] = 'two.' . ( isset( $item['hosts'] ) ? $item['hosts'][0] : 'example.org' );
		$net->asked            = array();
		update_option( Integrations::OPTION . $id, Liberonda\Forms\Integration_Settings::sealed( $schema, $other ), false );
		if ( $service instanceof OAuth ) {
			$service->remember( array( 'access' => Liberonda\Forms\Services\Vault::seal( 'acce55' ), 'until' => time() + 3000 ) );
		}
		Library::guarded(
			static function () use ( $service ) {
				return $service->test();
			}
		);
		$leads = false;
		foreach ( $net->asked as $asked ) {
			$leads = $leads || false !== strpos( (string) wp_parse_url( $asked['url'], PHP_URL_HOST ), 'two.' );
		}
		liberonda_forms_ok( ! $leads || (bool) array_diff( $service->places( $other ), $service->places( $values ) ), "$id {$item['key']}: a setting that leads elsewhere is known to do so" );
		delete_option( Integrations::OPTION . $id );
		delete_option( Integrations::OPTION . '@' . $id );
	}
}

$moves = array(
	'zendesk'        => array( 'domain', 'one.zendesk.com', 'two.zendesk.com', array( 'user' => 'a@example.test' ) ),
	'freshdesk'      => array( 'domain', 'one.freshdesk.com', 'two.freshdesk.com', array() ),
	'freshsales'     => array( 'domain', 'one.myfreshworks.com', 'two.myfreshworks.com', array() ),
	'jira'           => array( 'site', 'one.atlassian.net', 'two.atlassian.net', array( 'user' => 'a@example.test' ) ),
	'salesforce'     => array( 'domain', 'https://one.my.salesforce.com', 'https://two.my.salesforce.com', array( 'client_id' => 'app' ) ),
	'activecampaign' => array( 'url', 'https://one.api-us1.com', 'https://two.example.org', array() ),
);
foreach ( $moves as $id => list( $setting, $one, $two, $more ) ) {
	$service = Library::get( $id );
	$secret  = array_values( wp_list_filter( $service->site_settings(), array( 'type' => 'secret' ) ) )[0]['key'];
	liberonda_forms_eq( true, Integrations::save_site( $service, array( $setting => $one, $secret => 'the-key' ) + $more ), "$id: saved" );
	list( $code, $said ) = liberonda_forms_rest( 'PUT', "/admin/integrations/$id/settings", array( 'values' => array( $setting => $two, $secret => '' ) ) );
	liberonda_forms_eq( array( 422, 'liberonda_forms_secret_again' ), array( $code, $said['code'] ), "$id: another host needs the key again" );
	liberonda_forms_eq( array( $one, 'the-key' ), array( $service->key( $setting ), $service->key( $secret ) ), "$id: and nothing has changed" );
	liberonda_forms_eq( true, Integrations::save_site( $service, array( $setting => $one . '/' ) ), "$id: the same host written in another way does not" );
	liberonda_forms_eq( true, Integrations::save_site( $service, array( $setting => '' ) ), "$id: an address can be taken away" );
	liberonda_forms_ok( is_wp_error( Integrations::save_site( $service, array( $setting => $two ) ) ), "$id: which is no way around it" );
	liberonda_forms_eq( true, Integrations::save_site( $service, array( $setting => $two, $secret => 'new-key' ) ), "$id: with its key it is saved" );
	liberonda_forms_eq( true, Integrations::save_site( $service, array( $setting => $one, $secret => null ) ), "$id: or without any" );
	if ( 'activecampaign' !== $id ) {
		foreach ( array( 'evil.example', 'evil.example?.zendesk.com', 'one.zendesk.com.evil.example', 'evil' . $one . '@evil.example', 'evil.example#' . $one ) as $bad ) {
			liberonda_forms_ok( is_wp_error( Integrations::save_site( $service, array( $setting => $bad, $secret => 'k' ) ) ), "$id: not an address of the service: $bad" );
		}
	}
}
foreach ( array( 'salesforce' => array( 'one--test.sandbox.my.salesforce.com', 'one-dev-ed.develop.my.salesforce.com', 'one.scratch.my.salesforce.com', 'one.my.salesforce.mil', 'one.my.sfcrmproducts.cn' ), 'jira' => array( 'one.jira.com', 'one.atlassian-us-gov-mod.net' ), 'freshsales' => array( 'one.freshworks.com', 'one.freshsales.io' ) ) as $id => $list ) {
	foreach ( $list as $host ) {
		$service = Library::get( $id );
		$setting = $moves[ $id ][0];
		$secret  = array_values( wp_list_filter( $service->site_settings(), array( 'type' => 'secret' ) ) )[0]['key'];
		liberonda_forms_eq( true, Integrations::save_site( $service, array( $setting => $host, $secret => 'k' ) ), "$id: $host is an address of a customer" );
	}
}
$jira = Library::get( 'jira' );
$said = Integrations::save_site( $jira, array( 'site' => 'jira.agency.example', 'api_key' => 'k' ) );
liberonda_forms_ok( is_wp_error( $said ) && false !== strpos( $said->get_error_message(), 'liberonda_forms_service_hosts' ), 'a refused address says how to add it' );
$more = static function ( $hosts, $id ) {
	return 'jira' === $id ? array_merge( $hosts, array( 'agency.example' ) ) : $hosts;
};
add_filter( 'liberonda_forms_service_hosts', $more, 10, 2 );
liberonda_forms_eq( true, Integrations::save_site( $jira, array( 'site' => 'jira.agency.example', 'api_key' => 'k' ) ), 'and then it is taken' );
remove_filter( 'liberonda_forms_service_hosts', $more, 10 );
foreach ( array( 'evil.example?.a.com', 'a.com@evil.example', 'a.com:99', 'a b.com', '//a.com', '' ) as $bad ) {
	liberonda_forms_eq( '', Places::host( $bad ), "no host in: $bad" );
}
liberonda_forms_eq( 'a.example.com', Places::host( ' HTTPS://A.example.com/api/3/ ' ), 'a host is read out of an address' );

$webhook = Library::get( 'webhook' );
$first   = array( 'name' => 'A', 'url' => 'https://shared.example.org/one' );
liberonda_forms_eq( true, Integrations::save_site( $webhook, array( 'channels' => array( $first ), 'authorization' => 'Bearer abc', 'signing' => 'sign' ) ), 'webhook: saved' );
$first['id'] = Integrations::site_values( $webhook )['channels'][0]['id'];
$kept        = array( 'id' => $first['id'], 'name' => 'Renamed', 'url' => '' );
liberonda_forms_eq( true, Integrations::save_site( $webhook, array( 'channels' => array( $kept ) ) ), 'webhook: a new name changes no address' );
$more = array( $kept, array( 'name' => 'B', 'url' => 'https://shared.example.org/two' ) );
$said = Integrations::save_site( $webhook, array( 'channels' => $more ) );
liberonda_forms_ok( is_wp_error( $said ) && 'liberonda_forms_secret_again' === $said->get_error_code(), 'webhook: the header does not go to an address added later, also on the same server' );
liberonda_forms_ok( is_wp_error( $said ) && false === strpos( $said->get_error_message(), 'Signing' ), 'webhook: the signing secret never leaves the site and may stay' );
liberonda_forms_eq( true, Integrations::save_site( $webhook, array( 'channels' => $more, 'authorization' => 'Bearer abc' ) ), 'webhook: entered again it does' );
liberonda_forms_eq( 'sign', $webhook->key( 'signing' ), 'webhook: and the signing secret is still there' );

// Values in a path.
$doc       = Liberonda\Forms\Schema::sanitize( array( 'title' => 'Paths', 'fields' => array( array( 'id' => 'f1', 'type' => 'email', 'key' => 'email', 'label' => 'Email' ) ) ) );
$doc['id'] = 5;
$entry     = array( 'id' => 7, 'form_id' => 5, 'status' => 'new', 'lang' => '', 'created_at' => '2026-12-30 10:00:00', 'source_url' => home_url( '/' ), 'meta' => array(), 'data' => array( 'email' => 'anna@example.test' ) );
$pem       = '';
openssl_pkey_export( openssl_pkey_new( array( 'private_key_bits' => 2048 ) ), $pem );
$robot     = wp_json_encode( array( 'client_email' => 'robot@example.test', 'private_key' => $pem ) );
$urls      = array( 'slack' => 'https://hooks.slack.com/services/T/B/x', 'discord' => 'https://discord.com/api/webhooks/1/x', 'teams' => 'https://one.logic.azure.com/workflows/x', 'google-chat' => 'https://chat.googleapis.com/v1/spaces/A/messages?key=x' );
$net->body = '{"id":"1","access_token":"tok","ok":true}';
$odd       = array( '../../me', '..', 'a/b?c=d#e', 'accounts/1/lists/2/../../../x', '../..', "a b\\c" );
foreach ( $ids as $id ) {
	$service = Library::get( $id );
	if ( ! $service->actions() || ! $service->outside() ) {
		continue;
	}
	$keys = array();
	foreach ( $service->site_settings() as $item ) {
		$type                 = isset( $item['type'] ) ? $item['type'] : 'text';
		$keys[ $item['key'] ] = 'channels' === $type ? array( array( 'name' => 'A', 'url' => isset( $urls[ $id ] ) ? $urls[ $id ] : 'https://example.org/hook' ) ) : ( ! empty( $item['large'] ) ? $robot : ( 'text' === $type && isset( $item['hosts'] ) ? 'one.' . $item['hosts'][0] : ( isset( $item['default'] ) ? $item['default'] : ( 'url' === $item['key'] ? 'https://one.example.org' : ( 'endpoint' === $item['key'] ? '' : '123456:abc-us21' ) ) ) ) );
	}
	Integrations::save_site( $service, $keys );
	if ( $service instanceof OAuth ) {
		$service->remember( array( 'access' => Liberonda\Forms\Services\Vault::seal( 'acce55' ), 'until' => time() + 3000 ) );
	}
	foreach ( $service->actions() as $name => $action ) {
		foreach ( $odd as $value ) {
			$values = array();
			foreach ( $action['fields'] as $field ) {
				if ( empty( $field['choices'] ) && 'flag' !== $field['type'] ) {
					if ( 'channel' === $field['name'] && $service->key( 'channels' ) ) {
						$values['channel'] = $service->key( 'channels' )[0]['id'];
						continue;
					}
					$guess                    = isset( $field['guess'] ) ? $field['guess'] : '';
					$values[ $field['name'] ] = 'email' === $guess ? '{field:email}' : ( 'phone' === $guess ? '+3906' . wp_rand( 10000000, 99999999 ) : ( in_array( $guess, array( 'date', 'time' ), true ) ? array( 'date' => '2027-01-15', 'time' => '10:30' )[ $guess ] : ( 'many' === $field['type'] ? array( $value ) : $value ) ) );
				}
			}
			$net->asked = array();
			$feed       = Feeds::clean( array( array( 'action' => $name, 'values' => $values, 'custom' => array( array( 'name' => 'Name', 'value' => 'x' ) ) ) ), $service )[0];
			Library::guarded(
				static function () use ( $service, $entry, $doc, $feed ) {
					return Feeds::deliver( $service, $entry, $doc, $feed );
				}
			);
			$bad = '';
			foreach ( $net->asked as $asked ) {
				$path = (string) wp_parse_url( $asked['url'], PHP_URL_PATH );
				$bad  = $bad || preg_match( '~(^|/)\.\.?(/|$)' . ( 'storage' === $service->about()['category'] ? '' : '|a/b' ) . '~', $path ) || false !== strpos( $asked['url'], '#' ) || false !== strpos( $asked['url'], 'c=d' ) ? $asked['url'] : $bad;
			}
			liberonda_forms_eq( '', $bad, "$id $name: a value stays inside its place in the path" );
		}
	}
	$service->disconnect();
}

// A service may leave out anything: that is an error or a shorter list, never a warning.
$warned = array();
set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions
	static function ( $level, $text, $file, $line ) use ( &$warned ) {
		$warned[] = basename( $file ) . ":$line $text";
		return true;
	}
);
$bodies = array( '{}', '[]', 'null', '"x"', '{"data":"x","results":5,"lists":"x","access_token":"tok"}' );
foreach ( array( '{}', '{"id":"1"}', '{"id":"1","name":null,"type":[]}', '"x"', '5', 'null' ) as $row ) {
	$parts = array( '"access_token":"tok"' );
	foreach ( array( 'data', 'results', 'result', 'lists', 'fields', 'items', 'tags', 'teams', 'spaces', 'folders', 'bases', 'tables', 'categories', 'interests', 'merge_fields', 'sheets', 'sobjects', 'modules', 'boards', 'columns', 'groups', 'accounts', 'entries', 'values', 'campaigns', 'templates', 'attributes', 'contacts', 'forms', 'projects', 'properties', 'custom_fields' ) as $name ) {
		$parts[] = "\"$name\":[$row,$row]";
	}
	$bodies[] = '{' . implode( ',', $parts ) . '}';
	$bodies[] = "[$row,$row]";
}
foreach ( $ids as $id ) {
	$service = Library::get( $id );
	if ( ! $service->outside() ) {
		continue;
	}
	$keys = array();
	foreach ( $service->site_settings() as $item ) {
		if ( 'channels' !== $item['type'] ) {
			$keys[ $item['key'] ] = ! empty( $item['large'] ) ? $robot : ( isset( $item['hosts'] ) ? 'one.' . $item['hosts'][0] : ( isset( $item['default'] ) ? $item['default'] : ( 'url' === $item['key'] ? 'https://one.example.org' : '123456:abc-us21' ) ) );
		}
	}
	Integrations::save_site( $service, $keys );
	if ( $service instanceof OAuth ) {
		$service->remember( array( 'access' => Liberonda\Forms\Services\Vault::seal( 'acce55' ), 'until' => time() + 3000 ) );
	}
	foreach ( $bodies as $body ) {
		$net->body = $body;
		$service->test();
		foreach ( $service->actions() as $name => $action ) {
			$given = array();
			foreach ( $action['fields'] as $field ) {
				$given[ $field['name'] ] = 'email' === $field['name'] ? '{field:email}' : ( isset( $field['choices'] ) ? (string) key( $field['choices'] ) : ( 'phone' === $field['name'] ? '+3906' . wp_rand( 10000000, 99999999 ) : '1' ) );
			}
			$asks   = array_column( $action['fields'], 'source' );
			$asks[] = isset( $action['more']['source'] ) ? $action['more']['source'] : 'fields';
			foreach ( array_unique( $asks ) as $source ) {
				$service->choices( $source, $given );
			}
			$feed = Feeds::clean( array( array( 'action' => $name, 'values' => $given, 'custom' => array( array( 'name' => 'Name', 'value' => 'x' ) ) ) ), $service )[0];
			Feeds::deliver( $service, $entry, $doc, $feed );
		}
	}
	$service->disconnect();
	liberonda_forms_eq( array(), array_values( array_unique( $warned ) ), "$id: an answer with gaps gives no warning" );
	$warned = array();
}
restore_error_handler();
$net->body = '{"access_token":"tok"}';
$drive     = Library::get( 'google-drive' );
Integrations::save_site( $drive, array( $drive->site_settings()[0]['key'] => $robot ) );
$put = new ReflectionMethod( $drive, 'put' );
if ( PHP_VERSION_ID < 80100 ) {
	$put->setAccessible( true );
}
$feed  = Feeds::clean( array( array( 'action' => 'save', 'values' => array( 'folder' => 'abcdefghijkl' ) ) ), $drive )[0];
$error = $put->invoke( $drive, 'a.txt', 'a', 'text/plain', new Liberonda\Forms\Services\Delivery( $drive, $entry, $doc, $feed ) );
liberonda_forms_ok( is_wp_error( $error ) && $error->get_error_data()['retry'], 'Google Drive without an address for the file is tried again' );
$drive->disconnect();
$net->body = '{"id":"1"}';

// Tests of paid services count like real messages.
$sms  = array(
	'twilio'   => array( 'sms', array( 'sid' => 'AC1', 'token' => 'k' ) ),
	'whatsapp' => array( 'template', array() ),
	'vonage'   => array( 'sms', array() ),
	'skebby'   => array( 'sms', array() ),
	'brevo'    => array( 'sms', array() ),
);
$most = static function () {
	return 1;
};
add_filter( 'liberonda_forms_texts_per_number', $most );
foreach ( $sms as $id => list( $name, $keys ) ) {
	$service = Library::get( $id );
	foreach ( $service->site_settings() as $item ) {
		$keys += array( $item['key'] => 'abc' );
	}
	Integrations::save_site( $service, $keys );
	$number  = '+3906' . wp_rand( 10000000, 99999999 );
	$feed    = Feeds::clean( array( array( 'action' => $name, 'values' => array( 'phone' => $number, 'from' => 'Site', 'sender' => 'Site', 'message' => 'Hello', 'template' => 'a|en' ) ) ), $service )[0];
	$results = array();
	foreach ( array( true, false ) as $test ) {
		$results[] = Library::guarded(
			static function () use ( $service, $entry, $doc, $feed, $test ) {
				return Feeds::deliver( $service, $entry, $doc, $feed, $test );
			}
		);
	}
	liberonda_forms_ok( ! is_wp_error( $results[0] ) || 'liberonda_forms_phone_limit' !== $results[0]->get_error_code(), "$id: the first text goes" );
	liberonda_forms_ok( is_wp_error( $results[1] ) && 'liberonda_forms_phone_limit' === $results[1]->get_error_code(), "$id: a test counts for the limit of a number" );
	$service->disconnect();
}
remove_filter( 'liberonda_forms_texts_per_number', $most );

$count = 'liberonda_forms_r_try' . get_current_user_id();
$tries = get_transient( $count );
set_transient( $count, array_fill( 0, Rest_Services::TESTS - 1, time() ), HOUR_IN_SECONDS );
Integrations::save_site( $webhook, array( 'channels' => array( $first ), 'authorization' => null ) );
$body = array( 'service' => 'webhook', 'doc' => $doc, 'feed' => array( 'action' => 'send', 'values' => array( 'channel' => $first['id'] ) ) );
liberonda_forms_eq( 200, liberonda_forms_rest( 'POST', '/admin/forms/5/integrations/test', $body )[0], 'the last test of the hour' );
$net->asked = array();
liberonda_forms_eq( 429, liberonda_forms_rest( 'POST', '/admin/forms/5/integrations/test', $body )[0], 'and one too many' );
liberonda_forms_eq( array(), $net->asked, 'which sends nothing' );
delete_transient( $count );
if ( is_array( $tries ) ) {
	set_transient( $count, $tries, HOUR_IN_SECONDS );
}

remove_filter( 'pre_http_request', $fake, 1 );
foreach ( $before as $name => $value ) {
	if ( false === $value ) {
		delete_option( Integrations::OPTION . $name );
	} else {
		update_option( Integrations::OPTION . $name, $value, false );
	}
}
liberonda_forms_done();
