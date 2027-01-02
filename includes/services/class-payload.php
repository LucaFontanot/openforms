<?php
/**
 * A message as data for other programs.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

defined( 'ABSPATH' ) || exit;

/**
 * A message as data for other programs. Its shape is documented in docs/API.md and stays.
 *
 * @internal
 */
class Payload {

	/** Everything about a message, sensitive answers left out unless the owner sends them. */
	public static function entry( Delivery $d ) {
		$answers = array();
		$labels  = array();
		foreach ( $d->answers() as $key => $answer ) {
			$answers[ $key ] = $answer['value'];
			$labels[ $key ]  = array(
				'label' => $answer['label'],
				'type'  => $answer['type'],
				'text'  => $answer['text'],
			);
		}
		$created = isset( $d->entry['created_at'] ) ? strtotime( $d->entry['created_at'] . ' UTC' ) : time();
		return array(
			'event'  => 'entry.created',
			'test'   => (bool) $d->test,
			'form'   => array(
				'id'    => isset( $d->doc['id'] ) ? (int) $d->doc['id'] : 0,
				'title' => isset( $d->doc['title'] ) ? (string) $d->doc['title'] : '',
			),
			'entry'  => array(
				'id'         => (int) $d->entry['id'],
				'created_at' => gmdate( 'c', $created ),
				'page'       => isset( $d->entry['source_url'] ) ? (string) $d->entry['source_url'] : '',
				'language'   => isset( $d->entry['lang'] ) ? (string) $d->entry['lang'] : '',
				'link'       => $d->fill( '{entry:link}', 'line' ),
			),
			'data'   => (object) $answers,
			'fields' => (object) $labels,
		);
	}

	/** One level: { name: text }, for tools that show each value on its own. */
	public static function flat( Delivery $d ) {
		$out = array(
			'form_id'    => isset( $d->doc['id'] ) ? (int) $d->doc['id'] : 0,
			'form_title' => isset( $d->doc['title'] ) ? (string) $d->doc['title'] : '',
			'entry_id'   => (int) $d->entry['id'],
			'entry_date' => gmdate( 'c', isset( $d->entry['created_at'] ) ? strtotime( $d->entry['created_at'] . ' UTC' ) : time() ),
			'page_url'   => isset( $d->entry['source_url'] ) ? (string) $d->entry['source_url'] : '',
		);
		foreach ( $d->answers() as $key => $answer ) {
			$out[ isset( $out[ $key ] ) ? 'field_' . $key : $key ] = $answer['text'];
		}
		return $out;
	}
}
