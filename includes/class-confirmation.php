<?php
/**
 * What a person sees after sending.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

/**
 * The first confirmation whose condition is true: a message or an address.
 */
class Confirmation {

	/** The confirmation that applies: { id, answer }. */
	public static function pick( array $doc, array $entry, $wanted = '' ) {
		$doc    = Schema::localize( $doc, $entry['lang'] );
		$chosen = null;
		foreach ( (array) $doc['confirmations'] as $item ) {
			if ( '' !== $wanted ? $item['id'] === $wanted : ( empty( $item['when'] ) || Logic::test( $item['when'], Entries::values( $doc, $entry['data'] ), $doc['fields'] ) ) ) {
				$chosen = $item;
				break;
			}
		}
		$ctx = array(
			'doc'   => $doc,
			'entry' => $entry,
			'lang'  => $entry['lang'],
		);
		if ( $chosen && 'message' !== $chosen['type'] ) {
			$url = 'page' === $chosen['type'] ? ( 'publish' === get_post_status( (int) $chosen['page_id'] ) ? (string) get_permalink( (int) $chosen['page_id'] ) : '' ) : (string) $chosen['url'];
			// Answers may fill the query of the address, never its host or path.
			$split = explode( '?', $url, 2 );
			if ( isset( $split[1] ) ) {
				$url = $split[0] . '?' . Merge_Tags::replace( $split[1], $ctx, 'url' );
			}
			$url = esc_url_raw( $url, array( 'http', 'https' ) );
			if ( $url ) {
				return array(
					$chosen['id'],
					array(
						'type' => 'redirect',
						'url'  => $url,
					),
				);
			}
		}
		$message = $chosen && '' !== (string) $chosen['message'] ? $chosen['message'] : __( 'Thank you. Your message was sent.', 'openforms' );
		return array(
			$chosen ? $chosen['id'] : '',
			array(
				'type' => 'message',
				'html' => Merge_Tags::html( $message, $ctx ),
			),
		);
	}
}
