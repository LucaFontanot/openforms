<?php
/**
 * Google Sheets.
 *
 * @package OpenForms
 */

namespace OpenForms\Services\Storage;

use OpenForms\Entries;
use OpenForms\Services\Delivery;
use OpenForms\Services\Google;
use OpenForms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * Google Sheets.
 *
 * @internal
 */
class Google_Sheets extends Google {

	const ID = 'google-sheets';

	public function about(): array {
		return array(
			'name'     => 'Google Sheets',
			'category' => 'storage',
			'text'     => __( 'Adds a row for each entry, and makes missing columns by itself.', 'openforms' ),
			'link'     => 'https://console.cloud.google.com/iam-admin/serviceaccounts',
			'steps'    => self::steps( 'Google Sheets API', __( 'Open the sheet, choose Share and add the address of the service account as an editor.', 'openforms' ) ),
		);
	}

	protected function base(): string {
		return 'https://sheets.googleapis.com/v4/spreadsheets';
	}

	protected function scope(): string {
		return 'https://www.googleapis.com/auth/spreadsheets';
	}

	/** Titles in the first row. */
	private function titles( $sheet, $range ) {
		$rows = self::at( $this->shared( $this->get( '/' . rawurlencode( $sheet ) . '/values/' . rawurlencode( $range . '!1:1' ) ) ), 'values' );
		return is_wp_error( $rows ) ? $rows : array_map( 'strval', isset( $rows[0] ) && is_array( $rows[0] ) ? array_filter( $rows[0], 'is_scalar' ) : array() );
	}

	public function actions(): array {
		return array(
			'row' => array(
				'label'  => __( 'Add a row', 'openforms' ),
				'fields' => array(
					self::value( 'sheet', __( 'Address of the spreadsheet', 'openforms' ), 'text', array( 'required' => true, 'plain' => true, 'help' => __( 'Open it in the browser and paste the address.', 'openforms' ) ) ),
					self::pick( 'tab', __( 'Sheet', 'openforms' ), 'tabs', array( 'required' => true, 'needs' => array( 'sheet' ) ) ),
					self::flag( 'auto', __( 'Write every answer, with a new column when one is missing', 'openforms' ), array( 'default' => true, 'help' => __( 'Columns are found by the titles in the first row, so you can move them about.', 'openforms' ) ) ),
				),
				'more'   => array( 'source' => 'columns', 'needs' => array( 'sheet', 'tab' ), 'help' => __( 'Only for columns with something else than the answer of the same name.', 'openforms' ) ),
			),
		);
	}

	public function choices( $source, array $values ) {
		$sheet = self::id_of( isset( $values['sheet'] ) ? $values['sheet'] : '' );
		if ( '' === $sheet ) {
			return array();
		}
		if ( 'tabs' === $source ) {
			$tabs = self::at( $this->shared( $this->get( '/' . rawurlencode( $sheet ), array( 'fields' => 'sheets.properties.title' ) ) ), 'sheets' );
			return self::options( is_wp_error( $tabs ) ? $tabs : array_column( self::rows( $tabs, 'properties' ), 'properties' ), 'title', 'title' );
		}
		$titles = empty( $values['tab'] ) ? array() : $this->titles( $sheet, "'" . str_replace( "'", "''", $values['tab'] ) . "'" );
		$out    = array();
		foreach ( is_wp_error( $titles ) ? array() : array_filter( $titles, 'strlen' ) as $title ) {
			$out[] = array(
				'value' => $title,
				'label' => $title,
			);
		}
		return is_wp_error( $titles ) ? $titles : $out;
	}

	public function send( Delivery $d ) {
		$sheet  = self::id_of( $d->get( 'sheet' ) );
		$range  = "'" . str_replace( "'", "''", $d->get( 'tab' ) ) . "'";
		$values = array();
		if ( $d->on( 'auto' ) ) {
			$values[ __( 'Date', 'openforms' ) ]   = $d->fill( '{entry:date}', 'line' );
			$values[ __( 'Number', 'openforms' ) ] = $d->fill( '{entry:id}', 'line' );
			foreach ( $d->answers() as $key => $answer ) {
				$name = '' !== $answer['label'] ? $answer['label'] : $key;
				// Two questions with the same words get two columns.
				$values[ isset( $values[ $name ] ) ? "$name ($key)" : $name ] = $answer['text'];
			}
		}
		$values = array_merge( $values, $d->custom() );
		if ( ! $values ) {
			return self::no( __( 'No column has been given a value yet.', 'openforms' ) );
		}
		// Two messages at once must not both add the same column.
		$lock   = 'sheet' . md5( $sheet . $range );
		$locked = Counter::lock( $lock, 10 );
		$titles = $this->titles( $sheet, $range );
		if ( ! is_wp_error( $titles ) ) {
			$new = array_values( array_diff( array_map( 'strval', array_keys( $values ) ), $titles ) );
			if ( $new ) {
				$titles  = array_merge( $titles, $new );
				$written = $this->shared(
					$this->call(
						'PUT',
						'/' . rawurlencode( $sheet ) . '/values/' . rawurlencode( $range . '!1:1' ) . '?valueInputOption=RAW',
						array( 'json' => array( 'values' => array( $titles ) ) )
					)
				);
				$titles  = is_wp_error( $written ) ? $written : $titles;
			}
		}
		if ( $locked ) {
			Counter::unlock( $lock );
		}
		if ( is_wp_error( $titles ) ) {
			return $titles;
		}
		$row = array();
		foreach ( $titles as $title ) {
			$text = isset( $values[ $title ] ) ? $values[ $title ] : '';
			// RAW never runs a formula somebody typed in a form; plain numbers go as numbers.
			$row[] = preg_match( '/^-?(0|[1-9]\d{0,14})(\.\d{1,10})?$/D', $text ) ? $text + 0 : Entries::cut( $text, 49000 );
		}
		return self::done(
			$this->shared(
				$this->call(
					'POST',
					'/' . rawurlencode( $sheet ) . '/values/' . rawurlencode( $range . '!A1' ) . ':append?valueInputOption=RAW&insertDataOption=INSERT_ROWS',
					array( 'json' => array( 'values' => array( $row ) ) )
				)
			)
		);
	}
}
