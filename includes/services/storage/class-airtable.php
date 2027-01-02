<?php
/**
 * Airtable.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Storage;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Airtable.
 *
 * @internal
 */
class Airtable extends Service {

	const ID = 'airtable';

	public function about(): array {
		return array(
			'name'     => 'Airtable',
			'category' => 'storage',
			'text'     => __( 'Adds or updates records of a table.', 'liberonda-forms' ),
			'link'     => 'https://airtable.com/create/tokens',
			'steps'    => array(
				__( 'On the page of personal access tokens choose Create token.', 'liberonda-forms' ),
				__( 'Add the scopes data.records:read, data.records:write and schema.bases:read, and the bases it may use. Copy the token here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'Personal access token', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.airtable.com/v0';
	}

	protected function auth(): array {
		return array( 'Authorization' => 'Bearer ' . $this->key( 'api_key' ) );
	}

	public function test() {
		return self::counted( $this->choices( 'bases', array() ) );
	}

	public function actions(): array {
		return array(
			'record' => array(
				'label'  => __( 'Add a record', 'liberonda-forms' ),
				'fields' => array(
					self::pick( 'base', __( 'Base', 'liberonda-forms' ), 'bases', array( 'required' => true ) ),
					self::pick( 'table', __( 'Table', 'liberonda-forms' ), 'tables', array( 'required' => true, 'needs' => array( 'base' ) ) ),
					self::pick( 'match', __( 'Update the record where this is the same', 'liberonda-forms' ), 'fields', array( 'needs' => array( 'base', 'table' ), 'help' => __( 'Leave empty to always add a new record.', 'liberonda-forms' ) ) ),
				),
				'more'   => array( 'source' => 'fields', 'needs' => array( 'base', 'table' ) ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'bases' === $source ) {
			return self::options( self::at( $this->get( '/meta/bases' ), 'bases' ), 'id', 'name' );
		}
		if ( empty( $values['base'] ) ) {
			return array();
		}
		$tables = self::at( $this->get( '/meta/bases/' . rawurlencode( $values['base'] ) . '/tables' ), 'tables' );
		if ( 'tables' === $source || is_wp_error( $tables ) ) {
			return self::options( $tables, 'id', 'name' );
		}
		$fixed = array( 'formula', 'rollup', 'count', 'multipleLookupValues', 'createdTime', 'lastModifiedTime', 'createdBy', 'lastModifiedBy', 'autoNumber', 'button', 'aiText', 'externalSyncSource' );
		foreach ( self::rows( $tables, 'id', 'fields' ) as $table ) {
			if ( isset( $values['table'] ) && $table['id'] === $values['table'] ) {
				return self::options(
					$table['fields'],
					'name',
					'name',
					static function ( $field ) use ( $fixed ) {
						return in_array( self::account( $field, 'type' ), $fixed, true );
					}
				);
			}
		}
		return array();
	}

	public function send( Delivery $d ) {
		$fields = $d->custom();
		if ( ! $fields ) {
			return self::no( __( 'No column has been given a value yet.', 'liberonda-forms' ) );
		}
		$path = '/' . rawurlencode( $d->get( 'base' ) ) . '/' . rawurlencode( $d->get( 'table' ) );
		$body = array(
			'records'  => array( array( 'fields' => $fields ) ),
			// Texts become numbers, dates and choices where the column wants them.
			'typecast' => true,
		);
		if ( '' !== $d->get( 'match' ) && isset( $fields[ $d->get( 'match' ) ] ) ) {
			$body['performUpsert'] = array( 'fieldsToMergeOn' => array( $d->get( 'match' ) ) );
			return self::done( $this->call( 'PATCH', $path, array( 'json' => $body ) ) );
		}
		return self::done( $this->call( 'POST', $path, array( 'json' => $body ) ) );
	}
}
