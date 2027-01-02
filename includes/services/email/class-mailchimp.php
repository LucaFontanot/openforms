<?php
/**
 * Mailchimp.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Service;
use Liberonda\Forms\Services\Delivery;

defined( 'ABSPATH' ) || exit;

/**
 * Mailchimp.
 *
 * @internal
 */
class Mailchimp extends Service {

	const ID = 'mailchimp';

	public function about(): array {
		return array(
			'name'     => 'Mailchimp',
			'category' => 'email',
			'text'     => __( 'Adds people to an audience, with tags, groups and merge fields.', 'liberonda-forms' ),
			'link'     => 'https://admin.mailchimp.com/account/api/',
			'steps'    => array(
				__( 'In Mailchimp click your profile, then Account & billing, Extras, API keys.', 'liberonda-forms' ),
				__( 'Choose Create A Key, give it a name such as "Website" and copy it at once: it is shown only once.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array( self::secret( __( 'API key', 'liberonda-forms' ) ) );
	}

	protected function base(): string {
		return 'https://api.mailchimp.com/3.0';
	}

	protected function auth(): array {
		return array( 'Authorization' => 'Bearer ' . $this->key( 'api_key' ) );
	}

	public function test() {
		return self::account( $this->get( '/', array( 'fields' => 'account_name,email' ) ), 'account_name', 'email' );
	}

	public function actions(): array {
		return array(
			'subscribe' => array(
				'label'  => __( 'Add or update a contact', 'liberonda-forms' ),
				'fields' => array(
					self::mailing_list( array( 'label' => __( 'Audience', 'liberonda-forms' ) ) ),
					self::email(),
					self::double_opt_in(),
					self::tag_names( 'tags' ) + array( 'needs' => array( 'list' ) ),
					self::value( 'groups', __( 'Groups', 'liberonda-forms' ), 'many', array( 'source' => 'groups', 'needs' => array( 'list' ) ) ),
					self::flag( 'update', __( 'Update people who are already there', 'liberonda-forms' ), array( 'default' => true ) ),
				),
				'more'   => array( 'source' => 'fields', 'needs' => array( 'list' ) ),
			),
		);
	}

	public function choices( $source, array $values ) {
		$list = isset( $values['list'] ) ? rawurlencode( $values['list'] ) : '';
		switch ( $source ) {
			case 'lists':
				return self::options( self::at( $this->get( '/lists', array( 'count' => 1000, 'fields' => 'lists.id,lists.name' ) ), 'lists' ), 'id', 'name' );
			case 'tags':
				return '' === $list ? array() : self::options( self::at( $this->get( "/lists/$list/tag-search" ), 'tags' ), 'name', 'name' );
			case 'fields':
				$fields = self::at( $this->get( "/lists/$list/merge-fields", array( 'count' => 1000 ) ), 'merge_fields' );
				return self::options( $fields, 'tag', 'name' );
			case 'groups':
				$out  = array();
				$sets = self::at( $this->get( "/lists/$list/interest-categories", array( 'count' => 60 ) ), 'categories' );
				foreach ( is_wp_error( $sets ) ? array() : self::rows( $sets, 'id', 'title' ) as $set ) {
					$items = self::options( self::at( $this->get( "/lists/$list/interest-categories/" . rawurlencode( $set['id'] ) . '/interests', array( 'count' => 60 ) ), 'interests' ), 'id', 'name' );
					if ( is_wp_error( $items ) ) {
						return $items;
					}
					foreach ( $items as $item ) {
						$out[] = array( 'label' => $set['title'] . ': ' . $item['label'] ) + $item;
					}
				}
				return is_wp_error( $sets ) ? $sets : $out;
		}
		return array();
	}

	public function send( Delivery $d ) {
		$email = $d->get( 'email' );
		$path  = '/lists/' . rawurlencode( $d->get( 'list' ) ) . '/members/' . md5( strtolower( $email ) );
		if ( ! $d->on( 'update' ) ) {
			$known = $this->call( 'GET', $path, array( 'query' => array( 'fields' => 'status' ) ) );
			if ( ! is_wp_error( $known ) ) {
				return __( 'Already in the list, left as it is.', 'liberonda-forms' );
			}
		}
		$body = array(
			'email_address' => $email,
			'status_if_new' => $d->on( 'double' ) ? 'pending' : 'subscribed',
		);
		if ( $d->custom() ) {
			$body['merge_fields'] = $d->custom();
		}
		if ( $d->many( 'groups' ) ) {
			$body['interests'] = array_fill_keys( $d->many( 'groups' ), true );
		}
		$answer = $this->call( 'PUT', $path, array( 'json' => $body, 'query' => array( 'skip_merge_validation' => 'true' ) ) );
		if ( is_wp_error( $answer ) || ! $d->many( 'tags' ) ) {
			return self::done( $answer );
		}
		$tags = array();
		foreach ( $d->many( 'tags' ) as $tag ) {
			$tags[] = array(
				'name'   => $tag,
				'status' => 'active',
			);
		}
		// Tags in the first request are taken only for new members.
		return self::done( $this->call( 'POST', $path . '/tags', array( 'json' => array( 'tags' => $tags ) ) ) );
	}
}
