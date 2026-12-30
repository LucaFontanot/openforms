<?php
/**
 * Airtable.
 *
 * @package OpenForms
 */

namespace OpenForms\Services\Storage;

use OpenForms\Services\Delivery;
use OpenForms\Services\Service;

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
			'text'     => __( 'Adds or updates records of a table.', 'openforms' ),
			'link'     => 'https://airtable.com/create/tokens',
			'steps'    => array(
				__( 'On the page of personal access tokens choose Create token.', 'openforms' ),
				__( 'Add the scopes data.records:read, data.records:write and schema.bases:read, and the bases it may use. Copy the token here.', 'openforms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'Personal access token', 'openforms' ) ),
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
				'label'  => __( 'Add a record', 'openforms' ),
				'fields' => array(
					self::pick( 'base', __( 'Base', 'openforms' ), 'bases', array( 'required' => true ) ),
					self::pick( 'table', __( 'Table', 'openforms' ), 'tables', array( 'required' => true, 'needs' => array( 'base' ) ) ),
					self::pick( 'match', __( 'Update the record where this is the same', 'openforms' ), 'fields', array( 'needs' => array( 'base', 'table' ), 'help' => __( 'Leave empty to always add a new record.', 'openforms' ) ) ),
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
			return self::no( __( 'No column has been given a value yet.', 'openforms' ) );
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
