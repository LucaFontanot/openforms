<?php
/**
 * The services this plugin knows.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

use Liberonda\Forms\Captcha\Captcha;
use Liberonda\Forms\Hooks;
use Liberonda\Forms\Integrations;
use Liberonda\Forms\Payments\Gateways;
use Liberonda\Forms\Redactor;
use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing of a service is loaded before somebody asks for it by its id, and no request is made
 * before the owner has entered a key.
 *
 * @internal
 */
class Library {

	const SERVICES = array(
		'activecampaign'   => 'Email\\Activecampaign',
		'aweber'           => 'Email\\Aweber',
		'brevo'            => 'Email\\Brevo',
		'campaign-monitor' => 'Email\\Campaign_Monitor',
		'constant-contact' => 'Email\\Constant_Contact',
		'drip'             => 'Email\\Drip',
		'fluentcrm'        => 'Email\\Fluentcrm',
		'getresponse'      => 'Email\\Getresponse',
		'kit'              => 'Email\\Kit',
		'klaviyo'          => 'Email\\Klaviyo',
		'mailchimp'        => 'Email\\Mailchimp',
		'mailerlite'       => 'Email\\Mailerlite',
		'mailjet'          => 'Email\\Mailjet',
		'mailpoet'         => 'Email\\Mailpoet',
		'mailster'         => 'Email\\Mailster',
		'moosend'          => 'Email\\Moosend',
		'newsletter'       => 'Email\\Newsletter',
		'omnisend'         => 'Email\\Omnisend',
		'sender'           => 'Email\\Sender',
		'sendgrid'         => 'Email\\Sendgrid',
		'freshsales'       => 'Crm\\Freshsales',
		'hubspot'          => 'Crm\\Hubspot',
		'keap'             => 'Crm\\Keap',
		'pipedrive'        => 'Crm\\Pipedrive',
		'salesforce'       => 'Crm\\Salesforce',
		'web-to-lead'      => 'Crm\\Web_To_Lead',
		'zoho'             => 'Crm\\Zoho',
		'discord'          => 'Chat\\Discord',
		'google-chat'      => 'Chat\\Google_Chat',
		'slack'            => 'Chat\\Slack',
		'teams'            => 'Chat\\Teams',
		'telegram'         => 'Chat\\Telegram',
		'skebby'           => 'Sms\\Skebby',
		'twilio'           => 'Sms\\Twilio',
		'vonage'           => 'Sms\\Vonage',
		'whatsapp'         => 'Sms\\Whatsapp',
		'ifttt'            => 'Automation\\Ifttt',
		'integrately'      => 'Automation\\Integrately',
		'make'             => 'Automation\\Make',
		'n8n'              => 'Automation\\N8n',
		'pabbly'           => 'Automation\\Pabbly',
		'webhook'          => 'Automation\\Webhook',
		'zapier'           => 'Automation\\Zapier',
		'airtable'         => 'Storage\\Airtable',
		'dropbox'          => 'Storage\\Dropbox',
		'google-drive'     => 'Storage\\Google_Drive',
		'google-sheets'    => 'Storage\\Google_Sheets',
		'onedrive'         => 'Storage\\Onedrive',
		's3'               => 'Storage\\S3',
		'asana'            => 'Work\\Asana',
		'clickup'          => 'Work\\Clickup',
		'github'           => 'Work\\Github',
		'google-calendar'  => 'Work\\Google_Calendar',
		'jira'             => 'Work\\Jira',
		'monday'           => 'Work\\Monday',
		'notion'           => 'Work\\Notion',
		'trello'           => 'Work\\Trello',
		'freshdesk'        => 'Support\\Freshdesk',
		'helpscout'        => 'Support\\Helpscout',
		'intercom'         => 'Support\\Intercom',
		'zendesk'          => 'Support\\Zendesk',
		'ga4'              => 'Analytics\\Ga4',
		'meta-capi'        => 'Analytics\\Meta_Capi',
	);

	/** Seconds the live lists of a service are kept. */
	const FRESH = 600;

	/** @var Connection[] */
	private static $made = array();

	/** Add hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( Rest_Services::class, 'routes' ) );
		add_action( 'admin_post_liberonda_forms_oauth', array( OAuth::class, 'callback_page' ) );
		add_filter( 'liberonda_forms_entry_meta', array( Visit::class, 'note' ), 5, 4 );
	}

	/** What the panel needs before it asks for anything. */
	public static function panel_data() {
		return array( 'categories' => self::categories() );
	}

	/** Names of the groups, in the order of the page. */
	public static function categories() {
		return array(
			'payment'    => __( 'Payments', 'liberonda-forms' ),
			'spam'       => __( 'Anti-spam', 'liberonda-forms' ),
			'email'      => __( 'E-mail marketing', 'liberonda-forms' ),
			'crm'        => __( 'CRM', 'liberonda-forms' ),
			'chat'       => __( 'Chat', 'liberonda-forms' ),
			'sms'        => __( 'SMS and WhatsApp', 'liberonda-forms' ),
			'automation' => __( 'Automation', 'liberonda-forms' ),
			'storage'    => __( 'Sheets and storage', 'liberonda-forms' ),
			'work'       => __( 'Projects and calendar', 'liberonda-forms' ),
			'support'    => __( 'Customer support', 'liberonda-forms' ),
			'analytics'  => __( 'Analytics and ads', 'liberonda-forms' ),
			'other'      => __( 'Other plugins', 'liberonda-forms' ),
		);
	}

	/** One service, or null. */
	public static function get( $id ) {
		if ( ! is_string( $id ) || ! isset( self::SERVICES[ $id ] ) ) {
			return null;
		}
		if ( ! isset( self::$made[ $id ] ) ) {
			$class             = __NAMESPACE__ . '\\' . self::SERVICES[ $id ];
			self::$made[ $id ] = new $class();
		}
		return self::$made[ $id ];
	}

	/** @return Service[] By id. */
	public static function all() {
		$out = array();
		foreach ( array_keys( self::SERVICES ) as $id ) {
			$out[ $id ] = self::get( $id );
		}
		return $out;
	}

	/** A service, an anti-spam check or an integration of another plugin, by its id. */
	public static function find( $id ) {
		$check = class_exists( Captcha::class ) ? Captcha::provider( $id ) : null;
		$check = $check ? $check : Gateways::get( $id );
		return $check ? $check : Integrations::get( $id );
	}

	/** Read the options of all services at once. */
	public static function prime() {
		if ( function_exists( 'wp_prime_option_caches' ) ) {
			$names = array();
			foreach ( array_merge( array_keys( self::SERVICES ), array_keys( Captcha::PROVIDERS ), array_keys( Gateways::CLASSES ) ) as $id ) {
				$names[] = Integrations::OPTION . $id;
				$names[] = Integrations::OPTION . '@' . $id;
			}
			wp_prime_option_caches( $names );
		}
	}

	/**
	 * A live list of a service, kept for some minutes.
	 *
	 * @param Service $service Service.
	 * @param string  $source  Name of the list.
	 * @param array   $values  Values it depends on.
	 * @param bool    $fresh   Ask the service again.
	 * @return array[]|\WP_Error
	 */
	public static function choices( Service $service, $source, array $values, $fresh = false ) {
		$values = array_filter( $values, 'is_scalar' );
		ksort( $values );
		// The time of the last change of the keys: another account has other lists.
		$name = 'liberonda_forms_svc_' . md5( wp_json_encode( array( $service->id(), $source, $values, $service->state( 'changed' ), determine_locale() ) ) );
		$list = $fresh ? false : get_transient( $name );
		if ( ! is_array( $list ) ) {
			$list = self::guarded(
				static function () use ( $service, $source, $values ) {
					return $service->choices( $source, $values );
				}
			);
			if ( is_wp_error( $list ) ) {
				Feeds::learn( $service, $list );
				return new \WP_Error( $list->get_error_code(), self::clean_error( $service, $list->get_error_message() ), array( 'status' => 502 ) );
			}
			$list = array_slice( array_values( (array) $list ), 0, 2000 );
			set_transient( $name, $list, self::FRESH );
		}
		return $list;
	}

	/** Try the keys and remember the result. */
	public static function check( Connection $service ) {
		$answer = self::guarded( array( $service, 'test' ) );
		if ( is_wp_error( $answer ) ) {
			$text = self::clean_error( $service, $answer->get_error_message() );
			$service->remember(
				array(
					'error'  => $text,
					'tested' => time(),
				)
			);
			return new \WP_Error( $answer->get_error_code(), $text, array( 'status' => 400 ) );
		}
		$account = \Liberonda\Forms\Entries::cut( self::clean_error( $service, $answer ), 200 );
		$service->remember(
			array(
				'account' => $account,
				'error'   => null,
				'tested'  => time(),
			)
		);
		return $account;
	}

	/** Run something of a service; whatever goes wrong becomes an error. */
	public static function guarded( callable $work ) {
		$level = ob_get_level();
		ob_start();
		try {
			return $work();
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'liberonda_forms_exception', $e->getMessage() );
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
	}

	/** An error without keys, tokens and markup. */
	public static function clean_error( Connection $service, $text ) {
		return \Liberonda\Forms\Entries::cut( trim( wp_strip_all_tags( Redactor::redact( (string) $text, $service->hidden() ) ) ), 500 );
	}
}
