<?php
/**
 * One message on its way to one service.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

use Liberonda\Forms\Merge_Tags;
use Liberonda\Forms\Repeater\Rows;
use Liberonda\Forms\Repeater\View;

defined( 'ABSPATH' ) || exit;

/**
 * Gives a service the values the owner mapped, with the answers filled in.
 *
 * @internal
 */
class Delivery {

	/** @var array Stored entry. */
	public $entry;

	/** @var array Form document, with its id. */
	public $doc;

	/** @var array { id, name, action, values, custom, ... }. */
	public $feed;

	/** @var array What the action takes: name => value description. */
	private $fields;

	/** @var bool Whether this is a test with invented answers. */
	public $test;

	public function __construct( Service $service, array $entry, array $doc, array $feed, $test = false ) {
		$this->feed   = $feed;
		$this->test   = $test;
		$this->fields = array_column( $service->action( $feed['action'] )['fields'], null, 'name' );
		// The panel shows sensitive answers as dots; a service gets the answer or nothing.
		$hidden = array();
		foreach ( (array) $doc['fields'] as $i => $field ) {
			$closed = array();
			foreach ( Rows::fields( $field ) as $n => $inner ) {
				if ( ! empty( $inner['sensitive'] ) && ! empty( $feed['sensitive'] ) ) {
					$doc['fields'][ $i ]['fields'][ $n ]['sensitive'] = false;
				} elseif ( ! empty( $inner['sensitive'] ) ) {
					$closed[ $inner['key'] ] = 1;
				}
			}
			if ( $closed ) {
				// Out of every row, and out of the form this service is told of.
				$rows = isset( $entry['data'][ $field['key'] ] ) ? $entry['data'][ $field['key'] ] : array();

				$entry['data'][ $field['key'] ] = View::masked( $rows, $field );
				$doc['fields'][ $i ]['fields']  = array_values(
					array_filter(
						$field['fields'],
						static function ( $inner ) use ( $closed ) {
							return ! isset( $closed[ $inner['key'] ] );
						}
					)
				);
			}
			if ( empty( $field['sensitive'] ) && 'password' !== $field['type'] ) {
				continue;
			}
			if ( 'password' !== $field['type'] && ! empty( $feed['sensitive'] ) ) {
				$doc['fields'][ $i ]['sensitive'] = false;
			} else {
				$hidden[ $field['key'] ] = 1;
			}
		}
		$entry['data'] = array_diff_key( (array) $entry['data'], $hidden );
		$this->entry   = $entry;
		$this->doc     = $doc;
	}

	/** A text with its tags filled in. */
	public function fill( $template, $mode = 'text' ) {
		$ctx = array(
			'doc'   => $this->doc,
			'entry' => $this->entry,
			'lang'  => isset( $this->entry['lang'] ) ? $this->entry['lang'] : '',
		);
		return trim( Merge_Tags::replace( $template, $ctx, $mode ) );
	}

	/** One mapped value as text. */
	public function get( $name ) {
		if ( ! isset( $this->feed['values'][ $name ] ) || ! is_scalar( $this->feed['values'][ $name ] ) ) {
			return '';
		}
		$type = isset( $this->fields[ $name ] ) ? $this->fields[ $name ]['type'] : 'text';
		if ( 'pick' === $type ) {
			return (string) $this->feed['values'][ $name ];
		}
		return $this->fill( $this->feed['values'][ $name ], 'area' === $type ? 'text' : 'line' );
	}

	/** A switch. */
	public function on( $name ) {
		return ! empty( $this->feed['values'][ $name ] );
	}

	/** Several values. */
	public function many( $name ) {
		$value = isset( $this->feed['values'][ $name ] ) ? $this->feed['values'][ $name ] : array();
		if ( ! is_array( $value ) ) {
			$value = preg_split( '/[,;\n]+/', $this->fill( $value ) );
		}
		return array_values( array_unique( array_filter( array_map( 'trim', $value ), 'strlen' ) ) );
	}

	/** Lines of a text, filled in one by one: an answer with line breaks cannot add a line. */
	public function lines( $name ) {
		$text = isset( $this->feed['values'][ $name ] ) ? trim( (string) $this->feed['values'][ $name ] ) : '';
		$out  = array();
		foreach ( '' === $text ? array() : explode( "\n", $text ) as $line ) {
			$out[] = $this->fill( $line, 'line' );
		}
		return $out;
	}

	/** Fields of the service the owner mapped one by one: name => text, empty ones left out. */
	public function custom( $mode = 'text' ) {
		$out = array();
		foreach ( $this->feed['custom'] as $row ) {
			$text = $this->fill( $row['value'], $mode );
			if ( '' !== $row['name'] && '' !== $text ) {
				$out[ $row['name'] ] = $text;
			}
		}
		return $out;
	}

	/** First and last name; a full name in one box is parted at its first space. */
	public function names() {
		$first = $this->get( 'first' );
		$last  = $this->get( 'last' );
		if ( '' === $last && strpos( $first, ' ' ) ) {
			list( $first, $last ) = explode( ' ', $first, 2 );
		}
		return array( $first, trim( $last ) );
	}

	/** Every answer, readable. */
	public function rows() {
		return Merge_Tags::rows( $this->doc, $this->entry, array( 'mask' => false ) );
	}

	/** Every answer with its key and label, for programs. */
	public function answers() {
		$out = array();
		foreach ( $this->rows() as $row ) {
			if ( 'password' !== $row['type'] ) {
				$out[ $row['key'] ] = array(
					'label' => $row['label'],
					'type'  => $row['type'],
					'text'  => $row['text'],
					'value' => $row['value'],
				);
			}
		}
		return $out;
	}

	/** Something noted when the message came in, such as the id of the visit. */
	public function noted( $name ) {
		$meta = isset( $this->entry['meta']['lbf-visit'] ) ? (array) $this->entry['meta']['lbf-visit'] : array();
		return isset( $meta[ $name ] ) ? (string) $meta[ $name ] : '';
	}

	/** Number of the entry that no other message shares, for services that refuse repeats. */
	public function once() {
		return substr( hash( 'sha256', home_url() . '|' . $this->entry['id'] . '|' . $this->feed['id'] ), 0, 32 );
	}

	/**
	 * Files of the message.
	 *
	 * @return array[] { name, path, type, size }.
	 */
	public function files() {
		return Files::of( $this->entry, $this->doc );
	}
}
