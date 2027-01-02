<?php
/**
 * Pretends to send entries to a service that is down twice.
 */

defined( 'ABSPATH' ) || exit;

class Liberonda_Forms_Sample_Crm extends Liberonda\Forms\Api\Integration {

	/** What run() was given, call by call. */
	public static $calls = array();

	public function id(): string {
		return 'sample-crm';
	}

	public function name(): string {
		return 'Sample CRM';
	}

	public function description(): string {
		return 'Adds the sender to a list of the sample service.';
	}

	public function settings(): array {
		return array(
			array(
				'key'     => 'list',
				'type'    => 'select',
				'label'   => 'List',
				'choices' => array(
					'news'      => 'News',
					'customers' => 'Customers',
				),
				'default' => 'news',
			),
			array(
				'key'   => 'key_of_the_form',
				'type'  => 'secret',
				'label' => 'Never offered: secrets belong to the site',
			),
		);
	}

	public function site_settings(): array {
		return array(
			array(
				'key'   => 'api_key',
				'type'  => 'secret',
				'label' => 'API key',
			),
			array(
				'key'   => 'account',
				'label' => 'Account',
			),
		);
	}

	public function configured(): bool {
		return '' !== $this->site_setting( 'api_key' );
	}

	public function run( array $entry, array $form, array $settings ) {
		self::$calls[] = compact( 'entry', 'form', 'settings' );
		if ( 1 === count( self::$calls ) ) {
			throw new RuntimeException( 'Connection refused' );
		}
		if ( 2 === count( self::$calls ) ) {
			return new WP_Error( 'down', 'Service unavailable for key ' . $settings['api_key'] );
		}
		return 'Contact created.';
	}
}
