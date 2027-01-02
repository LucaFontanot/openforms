<?php
/**
 * Every service, with an invented internet: what is asked, and what becomes of an error.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Integrations;
use Liberonda\Forms\Services\Connection;
use Liberonda\Forms\Services\Feeds;
use Liberonda\Forms\Services\Library;
use Liberonda\Forms\Services\OAuth;
use Liberonda\Forms\Services\Runner;
use Liberonda\Forms\Services\Vault;

wp_set_current_user( 1 );
$ids    = array_keys( Library::SERVICES );
$before = array();
foreach ( $ids as $one ) {
	$before[ $one ] = array( get_option( Integrations::OPTION . $one ), get_option( Integrations::OPTION . '@' . $one ) );
}

// The invented internet. Nothing of this test reaches a real service.
$net = (object) array(
	'asked'  => array(),
	'status' => 200,
	'body'   => '{}',
);
add_filter(
	'pre_http_request',
	static function ( $done, $args, $url ) use ( $net ) {
		$net->asked[] = array( $args['method'], $url, is_string( $args['body'] ) ? $args['body'] : wp_json_encode( $args['body'] ), (array) $args['headers'] );
		$token        = false !== strpos( $url, 'token' ) && $net->status < 400;
		return array(
			'response' => array(
				'code'    => $net->status,
				'message' => '',
			),
			'headers'  => array(),
			'body'     => $token ? '{"access_token":"t0ken-t0ken","expires_in":3600}' : $net->body,
			'cookies'  => array(),
			'filename' => null,
		);
	},
	1,
	3
);
$allow = static function ( $ok, $host ) {
	return true;
};
add_filter( 'http_request_host_is_external', $allow, 10, 2 );

$robot = '';
if ( function_exists( 'openssl_pkey_new' ) ) {
	openssl_pkey_export( openssl_pkey_new( array( 'private_key_bits' => 2048 ) ), $robot );
}
$secret  = 'verysecret-0123456789';
$special = array(
	'mailchimp'  => array( 'api_key' => $secret . '-us21' ),
	'freshsales' => array( 'domain' => 'example.myfreshworks.com' ),
	'freshdesk'  => array( 'domain' => 'example.freshdesk.com' ),
	'zendesk'    => array( 'domain' => 'example.zendesk.com' ),
	'salesforce' => array( 'domain' => 'https://example.my.salesforce.com' ),
	'jira'       => array( 'site' => 'example.atlassian.net' ),
	'telegram'   => array( 'token' => '123456:verysecret-0123456789verysecret0' ),
	'activecampaign' => array( 'url' => 'https://example.api-us1.com' ),
	's3'         => array( 'region' => 'eu-south-1', 'endpoint' => '' ),
);
$hosts = array(
	'slack'       => 'https://hooks.slack.com/services/T0/B0/verysecret',
	'discord'     => 'https://discord.com/api/webhooks/1/verysecret',
	'teams'       => 'https://prod-1.westeurope.logic.azure.com/workflows/verysecret',
	'google-chat' => 'https://chat.googleapis.com/v1/spaces/A/messages?key=verysecret',
	'webhook'     => 'https://example.org/hook/verysecret',
	'zapier'      => 'https://hooks.zapier.com/hooks/catch/1/verysecret',
	'make'        => 'https://hook.eu1.make.com/verysecret',
	'n8n'         => 'https://n8n.example.org/webhook/verysecret',
	'pabbly'      => 'https://connect.pabbly.com/workflow/verysecret',
	'integrately' => 'https://webhooks.integrately.com/a/verysecret',
	'ifttt'       => 'https://maker.ifttt.com/trigger/form/with/key/verysecret',
);

// What a form has to say before these services are asked: a repository, a column.
$mapped = array(
	'aweber'     => array( 'values' => array( 'list' => 'accounts/1/lists/2' ) ),
	'github'     => array( 'values' => array( 'repository' => 'owner/name' ) ),
	'salesforce' => array( 'custom' => array( array( 'name' => 'LastName', 'value' => '{field:name.last}' ) ) ),
	'zoho'       => array( 'custom' => array( array( 'name' => 'Last_Name', 'value' => '{field:name.last}' ) ) ),
	'airtable'   => array( 'custom' => array( array( 'name' => 'Name', 'value' => '{field:name.last}' ) ) ),
);
// Services whose settings hold no secret: the number of an organisation is in every public form.
$open = array( 'web-to-lead' );

$fields = array(
	array( 'id' => 'f1', 'type' => 'name', 'key' => 'name', 'label' => 'Name' ),
	array( 'id' => 'f2', 'type' => 'email', 'key' => 'email', 'label' => 'Email' ),
	array( 'id' => 'f3', 'type' => 'phone', 'key' => 'phone', 'label' => 'Phone' ),
	array( 'id' => 'f4', 'type' => 'textarea', 'key' => 'message', 'label' => 'Message' ),
	array( 'id' => 'f5', 'type' => 'text', 'key' => 'health', 'label' => 'Health', 'sensitive' => true ),
	array( 'id' => 'f6', 'type' => 'privacy', 'key' => 'ok', 'label' => 'I agree' ),
);
$doc    = Liberonda\Forms\Schema::sanitize( array( 'title' => 'Services', 'fields' => $fields ) );
$entry  = array(
	'id'         => 77,
	'form_id'    => 5,
	'status'     => 'new',
	'lang'       => 'en_US',
	'created_at' => '2026-12-30 10:00:00',
	'source_url' => home_url( '/' ),
	'meta'       => array(),
	'data'       => array(
		'name'    => array( 'first' => 'Anna', 'last' => 'Bianchi' ),
		'email'   => 'anna@example.test',
		'phone'   => '+390612345678',
		'message' => "Two\nlines",
		'health'  => 'asthma-private',
		'ok'      => '1',
	),
);
$doc['id'] = 5;

liberonda_forms_ok( count( $ids ) >= 40, 'at least forty services' );
liberonda_forms_eq( array(), array_diff( $ids, array_keys( Integrations::all() ) ), 'all of them are in the list' );

foreach ( $ids as $id ) {
	$service = Library::get( $id );
	liberonda_forms_ok( $service instanceof Connection && $service->id() === $id, "$id exists" );
	$about = $service->about();
	liberonda_forms_ok( isset( Library::categories()[ $about['category'] ] ) && '' !== $about['text'], "$id is described" );
	liberonda_forms_ok( ! empty( $about['steps'] ) || ! $service->outside(), "$id says how to connect it" );
	liberonda_forms_ok( empty( $about['link'] ) || 0 === strpos( $about['link'], 'https://' ), "$id has a link" );
	foreach ( $service->actions() as $name => $action ) {
		foreach ( $action['fields'] as $field ) {
			liberonda_forms_ok( isset( $field['name'], $field['label'] ) && in_array( $field['type'], array( 'text', 'area', 'pick', 'many', 'tags', 'flag' ), true ), "$id $name: a value is described" );
		}
	}
	if ( ! $service->outside() ) {
		continue;
	}

	// Its keys.
	$keys = array();
	foreach ( $service->site_settings() as $item ) {
		$key = $item['key'];
		if ( 'channels' === $item['type'] ) {
			$keys[ $key ] = array( array( 'name' => 'Main', 'url' => $hosts[ $id ] ) );
		} elseif ( isset( $special[ $id ][ $key ] ) ) {
			$keys[ $key ] = $special[ $id ][ $key ];
		} elseif ( ! empty( $item['large'] ) ) {
			$keys[ $key ] = wp_json_encode( array( 'client_email' => 'robot@example.test', 'private_key' => $robot ) );
		} elseif ( 'secret' === $item['type'] ) {
			$keys[ $key ] = $secret;
		} elseif ( ! empty( $item['required'] ) && 'text' === ( isset( $item['type'] ) ? $item['type'] : 'text' ) ) {
			$keys[ $key ] = 'abc123';
		}
	}
	liberonda_forms_eq( true, Integrations::save_site( $service, $keys ), "$id keeps its keys" );
	$raw = wp_json_encode( get_option( Integrations::OPTION . $id ) );
	liberonda_forms_ok( false === strpos( $raw, 'verysecret' ) && false === strpos( $raw, 'PRIVATE KEY' ), "$id: keys are not readable in the database" );
	if ( $service instanceof OAuth ) {
		liberonda_forms_ok( ! $service->configured(), "$id is not connected before signing in" );
		liberonda_forms_ok( 0 === strpos( $service->start(), 'https://' ) && false === strpos( $service->start(), $secret ), "$id: signing in does not show the secret" );
		$service->remember( array( 'access' => Vault::seal( 'acce55-token' ), 'refresh' => Vault::seal( 'refre5h-token' ), 'until' => time() + 3000 ) );
	}
	liberonda_forms_ok( $service->configured(), "$id is connected" );

	list( $code, $shown ) = liberonda_forms_rest( 'GET', "/admin/integrations/$id/settings" );
	liberonda_forms_ok( 200 === $code && false === strpos( wp_json_encode( $shown ), 'verysecret' ), "$id: the panel never gets a secret" );

	foreach ( $service->actions() as $name => $action ) {
		$values = array();
		foreach ( $action['fields'] as $field ) {
			if ( isset( $field['default'] ) || isset( $field['choices'] ) ) {
				continue;
			}
			$guess                    = isset( $field['guess'] ) ? $field['guess'] : '';
			$known                    = array( 'email' => '{field:email}', 'phone' => '{field:phone}', 'name' => '{field:name}', 'first' => '{field:name.first}', 'last' => '{field:name.last}', 'date' => '2027-01-15', 'time' => '10:30' );
			$values[ $field['name'] ] = isset( $known[ $guess ] ) ? $known[ $guess ] : ( 'many' === $field['type'] ? array( '1' ) : ( 'pick' === $field['type'] ? '1' : 'Text {field:message} {field:health}' ) );
		}
		if ( isset( $hosts[ $id ] ) && isset( $values['channel'] ) ) {
			$values['channel'] = Integrations::site_values( $service )['channels'][0]['id'];
		}
		$more = isset( $mapped[ $id ] ) ? $mapped[ $id ] : array();
		$feed = Feeds::clean( array( array( 'action' => $name, 'values' => ( isset( $more['values'] ) ? $more['values'] : array() ) + $values, 'custom' => isset( $more['custom'] ) ? $more['custom'] : array() ) ), $service )[0];
		liberonda_forms_eq( array( $feed ), Feeds::clean( array( $feed ), $service ), "$id $name: cleaning again changes nothing" );

		$net->asked  = array();
		$net->status = 200;
		$net->body   = '{"id":"1","ok":true,"data":{"id":"1"}}';
		$result      = Library::guarded(
			static function () use ( $service, $entry, $doc, $feed ) {
				return Feeds::deliver( $service, $entry, $doc, $feed );
			}
		);
		$sent = wp_json_encode( $net->asked, JSON_UNESCAPED_SLASHES );
		$save = in_array( $id, array( 'google-drive', 'dropbox', 'onedrive', 's3' ), true );
		liberonda_forms_ok( $net->asked || $save, "$id $name: asks the service" . ( is_wp_error( $result ) ? ' (' . $result->get_error_message() . ')' : '' ) );
		liberonda_forms_ok( false === strpos( $sent, 'asthma-private' ), "$id $name: a sensitive answer stays here" );
		foreach ( $net->asked as $asked ) {
			liberonda_forms_ok( 0 === strpos( $asked[1], 'https://' ), "$id $name: only over https" );
		}

		// Errors with a secret of this service in them, whole or in part, as some services write.
		$leaks = array();
		foreach ( $service->site_settings() as $item ) {
			$value = isset( $keys[ $item['key'] ] ) ? $keys[ $item['key'] ] : '';
			if ( 'channels' === $item['type'] ) {
				$leaks[] = $value[0]['url'];
				$leaks[] = 'verysecret';
			} elseif ( ! empty( $item['large'] ) ) {
				$leaks[] = $robot;
				$leaks[] = explode( "\n", $robot )[3];
			} elseif ( 'secret' === $item['type'] ) {
				$leaks[] = $value;
			}
		}
		if ( 'mailchimp' === $id ) {
			$leaks[] = '0123456789';
		}
		liberonda_forms_ok( (bool) $leaks !== in_array( $id, $open, true ), "$id: has a secret, or is known to have none" );
		foreach ( $leaks ? array_unique( $leaks ) : array( $secret ) as $leak ) {
			$net->status = 401;
			// Far enough for the text to be cut inside the secret.
			foreach ( array( '', str_repeat( 'x ', 145 ) ) as $before_it ) {
				$net->body  = wp_json_encode( array( 'message' => $before_it . 'Bad key ' . $leak, 'error' => 'invalid' ) );
				$net->asked = array();
				$seen       = Liberonda\Forms\Services\Http::watch(
					static function () use ( $service, $entry, $doc, $feed ) {
						return Library::guarded(
							static function () use ( $service, $entry, $doc, $feed ) {
								return Feeds::deliver( $service, $entry, $doc, $feed );
							}
						);
					}
				);
				$result     = $seen['result'];
				if ( ! $net->asked ) {
					continue;
				}
				liberonda_forms_ok( is_wp_error( $result ), "$id $name: a refusal is an error" );
				if ( ! $leaks ) {
					continue;
				}
				$error = is_wp_error( $result ) ? Library::clean_error( $service, $result->get_error_message() ) : $leak;
				$start = substr( trim( $leak ), 0, 10 );
				liberonda_forms_ok( false === strpos( $error, $leak ) && ( 0 === strpos( $leak, 'https://' ) || false === strpos( $error, $start ) ), "$id $name: the error does not show the key" );
				liberonda_forms_ok( false === strpos( wp_json_encode( $seen['requests'], JSON_UNESCAPED_SLASHES ), $leak ), "$id $name: nor does the view of a test" );
			}
		}
		$service->remember( array( 'error' => null ) );
	}
	$service->disconnect();
	liberonda_forms_ok( ! $service->configured(), "$id can be disconnected" );
}

// Condition, consent and order decide what is sent.
Integrations::save_site( Library::get( 'webhook' ), array( 'channels' => array( array( 'name' => 'A', 'url' => $hosts['webhook'] ) ) ) );
$rule  = static function ( $value ) {
	return array( 'match' => 'all', 'rules' => array( array( 'field' => 'message', 'part' => '', 'op' => 'contains', 'value' => $value ) ) );
};
$feeds = array(
	array( 'id' => 's000001', 'name' => 'Late', 'action' => 'send', 'order' => 20, 'values' => array() ),
	array( 'id' => 's000002', 'name' => 'Other', 'action' => 'send', 'when' => $rule( 'nothing like this' ), 'values' => array() ),
	array( 'id' => 's000003', 'name' => 'First', 'action' => 'send', 'order' => 1, 'consent' => 'ok', 'when' => $rule( 'lines' ), 'values' => array() ),
	array( 'id' => 's000004', 'name' => 'Off', 'action' => 'send', 'enabled' => false, 'values' => array() ),
);
$form  = Liberonda\Forms\Schema::sanitize( array( 'title' => 'Feeds', 'fields' => $fields, 'integrations' => array( 'webhook' => array( 'enabled' => true, 'feeds' => $feeds ) ) ) );
liberonda_forms_eq( 4, count( $form['integrations']['webhook']['feeds'] ), 'the document keeps the feeds' );
liberonda_forms_eq( $form, Liberonda\Forms\Schema::sanitize( $form ), 'and cleaning again changes nothing' );
$due = Feeds::due( $entry, $form );
liberonda_forms_eq( array( 'First', 'Other', 'Late' ), array_map( static function ( $d ) use ( $form ) { return Feeds::find( $form, $d['run'] )['name']; }, $due ), 'in their order, without the one that is off' );
liberonda_forms_eq( array( true, false, true ), array_map( static function ( $d ) { return '' === $d['why']; }, $due ), 'a condition that is not met says so' );
$without               = $entry;
$without['data']['ok'] = '';
liberonda_forms_ok( '' !== Feeds::due( $without, $form )[0]['why'], 'no consent, nothing sent' );
liberonda_forms_ok( '' !== Feeds::refusal( array( 'consent' => 'gone', 'when' => null ), $entry, $form ), 'a consent field that is gone gives no consent' );
liberonda_forms_eq( 'Webhook: Late', Runner::label( $due[2]['run'], $form ), 'a run has the name of its feed' );
$codes = array_column( Liberonda\Forms\Form_Check::issues( $form ), 'code' );
liberonda_forms_ok( in_array( 'feed_incomplete', $codes, true ), 'the panel says what is missing' );

// Rights and routes.
liberonda_forms_eq( 404, liberonda_forms_rest( 'GET', '/admin/integrations/nobody' )[0], 'an unknown service' );
list( $code, $list ) = liberonda_forms_rest( 'GET', '/admin/integrations' );
liberonda_forms_ok( 200 === $code && in_array( 'turnstile', array_column( $list, 'id' ), true ), 'the list has the captchas too' );
wp_set_current_user( 0 );
foreach ( array( array( 'GET', '/admin/integrations/slack' ), array( 'PUT', '/admin/integrations/slack/settings' ), array( 'POST', '/admin/integrations/slack/test' ), array( 'DELETE', '/admin/integrations/slack/settings' ), array( 'POST', '/admin/forms/1/integrations/test' ), array( 'PUT', '/admin/captcha' ) ) as $route ) {
	liberonda_forms_eq( 401, liberonda_forms_rest( $route[0], $route[1], array() )[0], "$route[0] $route[1] is closed to visitors" );
}

foreach ( $before as $one => $values ) {
	foreach ( array( $one, '@' . $one ) as $i => $name ) {
		if ( false === $values[ $i ] ) {
			delete_option( Integrations::OPTION . $name );
		} else {
			update_option( Integrations::OPTION . $name, $values[ $i ], false );
		}
	}
}
liberonda_forms_done();
