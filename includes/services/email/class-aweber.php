<?php
/**
 * AWeber.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\OAuth;

defined( 'ABSPATH' ) || exit;

/**
 * AWeber.
 *
 * @internal
 */
class Aweber extends OAuth {

	const ID = 'aweber';

	public function about(): array {
		return array(
			'name'     => 'AWeber',
			'category' => 'email',
			'text'     => __( 'Adds subscribers to a list, with tags and custom fields.', 'liberonda-forms' ),
			'link'     => 'https://labs.aweber.com/apps',
			'steps'    => array(
				__( 'Create a free developer account at AWeber Labs and add an app there.', 'liberonda-forms' ),
				__( 'As the redirect address of the app enter the address shown here.', 'liberonda-forms' ),
				__( 'Copy the client ID and the client secret here, save, then sign in below.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return self::app_keys();
	}

	protected function base(): string {
		return 'https://api.aweber.com/1.0';
	}

	protected function oauth(): array {
		return array(
			'authorize' => 'https://auth.aweber.com/oauth2/authorize',
			'token'     => 'https://auth.aweber.com/oauth2/token',
			'scope'     => 'account.read list.read list.write subscriber.read subscriber.write',
			'basic'     => true,
		);
	}

	public function test() {
		return self::account( $this->get( '/accounts' ), 'entries.0.company', 'entries.0.id' );
	}

	public function actions(): array {
		return array(
			'subscribe' => array(
				'label'  => __( 'Add or update a contact', 'liberonda-forms' ),
				'fields' => array(
					self::mailing_list(),
					self::email(),
					self::whole_name(),
					self::tag_names(),
				),
				'more'   => array( 'source' => 'fields', 'needs' => array( 'list' ) ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'lists' === $source ) {
			$account = self::account( $this->get( '/accounts' ), 'entries.0.id' );
			$lists   = is_wp_error( $account ) ? $account : self::options( self::at( $this->get( "/accounts/$account/lists", array( 'ws.size' => 100 ) ), 'entries' ), 'id', 'name' );
			foreach ( is_wp_error( $lists ) ? array() : $lists as $i => $list ) {
				$lists[ $i ]['value'] = "accounts/$account/lists/" . $list['value'];
			}
			return $lists;
		}
		$list = self::path_of( isset( $values['list'] ) ? $values['list'] : '' );
		return '' === $list ? array() : self::options( self::at( $this->get( "/$list/custom_fields" ), 'entries' ), 'name', 'name' );
	}

	/** A list is known by its account too; anything else than the two numbers is no list. */
	private static function path_of( $value ) {
		return preg_match( '~^accounts/\d+/lists/\d+$~D', (string) $value ) ? $value : '';
	}

	public function send( Delivery $d ) {
		$list = self::path_of( $d->get( 'list' ) );
		if ( '' === $list ) {
			return self::no( __( 'The list chosen in the form is not valid. Choose it again.', 'liberonda-forms' ) );
		}
		$body = array_filter(
			array(
				'email'           => $d->get( 'email' ),
				'name'            => Entries::cut( $d->get( 'name' ), 60 ),
				'tags'            => $d->many( 'tags' ),
				'custom_fields'   => $d->custom(),
				'update_existing' => 'true',
			)
		);
		return self::done( $this->call( 'POST', "/$list/subscribers", array( 'json' => $body ) ) );
	}
}
