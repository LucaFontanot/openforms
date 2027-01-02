<?php
/**
 * Notion.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Work;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Notion.
 *
 * @internal
 */
class Notion extends Service {

	const ID = 'notion';

	public function about(): array {
		return array(
			'name'     => 'Notion',
			'category' => 'work',
			'text'     => __( 'Adds a page to a database, with its properties and the whole entry.', 'liberonda-forms' ),
			'link'     => 'https://www.notion.so/profile/integrations',
			'steps'    => array(
				__( 'Create an internal integration for your workspace and copy its secret here.', 'liberonda-forms' ),
				__( 'Open the database in Notion, its menu, Connections, and add the integration to it.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'Internal integration secret', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.notion.com/v1';
	}

	protected function auth(): array {
		return array(
		'Authorization'  => 'Bearer ' . $this->key( 'api_key' ),
		'Notion-Version' => '2026-12-01',
	);
	}

	/** Properties that can be written from a text. */
	const TYPES = array( 'rich_text', 'number', 'select', 'multi_select', 'status', 'date', 'checkbox', 'url', 'email', 'phone_number' );

	private function properties( $source ) {
		return self::at( $this->get( '/data_sources/' . rawurlencode( $source ) ), 'properties' );
	}

	/** A text of any length: Notion takes 2000 letters at a time. */
	private static function words( $text ) {
		$out = array();
		foreach ( array_slice( self::pieces( $text ), 0, 50 ) as $part ) {
			if ( '' !== $part ) {
				$out[] = array(
					'type' => 'text',
					'text' => array( 'content' => $part ),
				);
			}
		}
		return $out;
	}

	private static function pieces( $text ) {
		preg_match_all( '/.{1,1900}/us', $text, $found );
		return $found[0];
	}

	private static function property( $type, $text ) {
		switch ( $type ) {
			case 'rich_text':
				return self::words( $text );
			case 'number':
				return is_numeric( $text ) ? $text + 0 : null;
			case 'select':
			case 'status':
				// A comma is not allowed in a choice.
				return array( 'name' => str_replace( ',', ' ', Entries::cut( $text, 100 ) ) );
			case 'multi_select':
				$out = array();
				foreach ( array_filter( array_map( 'trim', preg_split( '/[,\n]+/', $text ) ), 'strlen' ) as $name ) {
					$out[] = array( 'name' => Entries::cut( $name, 100 ) );
				}
				return $out;
			case 'date':
				$time = strtotime( $text );
				return $time ? array( 'start' => gmdate( 'Y-m-d', $time ) ) : null;
			case 'checkbox':
				return ! in_array( strtolower( $text ), array( '0', 'no', 'false', strtolower( __( 'No', 'liberonda-forms' ) ) ), true );
			case 'url':
			case 'email':
			case 'phone_number':
				return $text;
		}
		return null;
	}

	public function test() {
		return self::account( $this->get( '/users/me' ), 'bot.workspace_name', 'name' );
	}

	public function actions(): array {
		return array(
			'page' => array(
				'label'  => __( 'Add a page', 'liberonda-forms' ),
				'fields' => array(
					self::pick( 'source', __( 'Database', 'liberonda-forms' ), 'sources', array( 'required' => true ) ),
					self::subject(),
					self::message( __( 'Text of the page', 'liberonda-forms' ), array( 'required' => false, 'default' => '{all_fields}' ) ),
				),
				'more'   => array( 'source' => 'fields', 'needs' => array( 'source' ) ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'sources' === $source ) {
			$body   = array(
				'filter'    => array(
					'property' => 'object',
					'value'    => 'data_source',
				),
				'page_size' => 100,
			);
			$answer = $this->call( 'POST', '/search', array( 'json' => $body ) );
			$out    = array();
			foreach ( is_wp_error( $answer ) ? array() : self::rows( self::at( $answer['data'], 'results' ), 'id' ) as $item ) {
				$out[] = array(
					'value' => $item['id'],
					'label' => self::account( $item, 'title.0.plain_text', 'id' ),
				);
			}
			return is_wp_error( $answer ) ? $answer : $out;
		}
		$fields = empty( $values['source'] ) ? array() : $this->properties( $values['source'] );
		$out    = array();
		foreach ( is_wp_error( $fields ) ? array() : self::rows( $fields, 'type' ) as $name => $field ) {
			if ( in_array( $field['type'], self::TYPES, true ) ) {
				$out[] = array(
					'value' => (string) $name,
					'label' => (string) $name,
				);
			}
		}
		return is_wp_error( $fields ) ? $fields : $out;
	}

	public function send( Delivery $d ) {
		$fields = $this->properties( $d->get( 'source' ) );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$properties = array();
		$custom     = $d->custom();
		foreach ( self::rows( $fields, 'type' ) as $name => $field ) {
			if ( 'title' === $field['type'] ) {
				$properties[ $name ] = array( 'title' => self::words( isset( $custom[ $name ] ) ? $custom[ $name ] : $d->get( 'subject' ) ) );
			} elseif ( isset( $custom[ $name ] ) ) {
				$value = self::property( $field['type'], $custom[ $name ] );
				if ( null !== $value ) {
					$properties[ $name ] = array( $field['type'] => $value );
				}
			}
		}
		$body = array(
			'parent'     => array(
				'type'           => 'data_source_id',
				'data_source_id' => $d->get( 'source' ),
			),
			'properties' => $properties,
		);
		foreach ( array_slice( array_filter( explode( "\n", $d->get( 'message' ) ), 'strlen' ), 0, 100 ) as $line ) {
			$body['children'][] = array(
				'object'    => 'block',
				'type'      => 'paragraph',
				'paragraph' => array( 'rich_text' => self::words( $line ) ),
			);
		}
		return self::done( $this->call( 'POST', '/pages', array( 'json' => $body ) ) );
	}
}
