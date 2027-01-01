<?php
/**
 * Proof of consent in OpenGDPR.
 *
 * @package OpenForms
 */

namespace OpenForms\Compat;

use OpenForms\Fields;
use OpenForms\Forms;
use OpenForms\Install;
use OpenForms\Languages;
use OpenForms\Privacy;
use OpenForms\Schema;
use OpenForms\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * When OpenGDPR is active, every privacy, terms and consent answer of an
 * accepted entry goes into its register. Without it nothing happens.
 */
class Opengdpr {

	/** Add hooks. */
	public static function init() {
		add_action( 'openforms_entry_created', array( self::class, 'record' ), 10, 2 );
		// The consent was given when the box was ticked, also by who never pays.
		add_action( 'openforms_entry_waits', array( self::class, 'record' ), 10, 2 );
		add_filter( 'wpog_document_sections', array( self::class, 'section' ), 10, 3 );
	}

	/** Whether the register is there. */
	public static function active() {
		return class_exists( 'WPOG_Records' ) && is_callable( array( 'WPOG_Records', 'log' ) );
	}

	/** Write the consents of an entry. */
	public static function record( array $entry, array $doc ) {
		if ( ! self::active() ) {
			return;
		}
		$items  = array();
		$ticked = array();
		$email  = '';
		foreach ( (array) $doc['fields'] as $field ) {
			$key   = $field['key'];
			$value = isset( $entry['data'][ $key ] ) ? $entry['data'][ $key ] : null;
			if ( 'email' === $field['type'] && '' === $email && is_string( $value ) ) {
				$email = $value;
			}
			$type = Fields::get( $field['type'] );
			// A field that was hidden asked nothing.
			if ( ! $type || 'consent' !== $type->group() || null === $value ) {
				continue;
			}
			$id      = substr( 'openforms_' . $entry['form_id'] . '_' . $key, 0, 64 );
			$terms   = 'terms' === $field['type'];
			$lang    = $entry['lang'] ? $entry['lang'] : get_locale();
			// The sentence a box shows when the owner wrote none.
			$sentence = $terms ? __( 'I accept the [terms](terms).', 'openforms' ) : __( 'I have read the [privacy policy](privacy).', 'openforms' );
			$label    = '' !== (string) $field['label'] ? $field['label'] : $sentence;
			$items[]  = array(
				'id'        => $id,
				'version'   => max( 1, (int) $entry['version'] ),
				'kind'      => $terms ? 'agreement' : 'consent',
				'purpose'   => $terms ? 'terms' : 'privacy',
				'display'   => 'checkbox',
				'required'  => ! empty( $field['required'] ),
				'active'    => true,
				'connect'   => array(),
				'label'     => array( $lang => (string) $label ),
				'help'      => array( $lang => isset( $field['help'] ) ? (string) $field['help'] : '' ),
				'error'     => array(),
				'locations' => array(),
			);
			$ticked[ $id ] = '1' === $value;
		}
		if ( ! $items || ! self::first( $entry ) ) {
			return;
		}
		\WPOG_Records::log(
			$items,
			$ticked,
			array(
				'source'       => 'openforms',
				'source_id'    => (string) $entry['form_id'],
				'source_title' => isset( $doc['title'] ) ? (string) $doc['title'] : '',
				'object_id'    => $entry['id'],
				'user_id'      => $entry['user_id'],
				'email'        => $email,
				'page_url'     => $entry['source_url'],
				'locale'       => $entry['lang'],
				// When the person ticked, also for a message released days later.
				'given_at'     => $entry['created_at'],
				// A release from quarantine is done by staff: their device is not the person's.
				'by_staff'     => current_user_can( 'opf_read_entries' ),
			)
		);
	}

	/** Whether the consents of this entry are not in the register yet; from now on they are. */
	private static function first( array $entry ) {
		global $wpdb;
		$table = Install::table( 'marks' );
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE entry_id = %d AND kind = 'consent' LIMIT 1", $table, $entry['id'] ) ) ) { // phpcs:ignore WordPress.DB
			return false;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB
			$table,
			array(
				'entry_id'   => $entry['id'],
				'form_id'    => $entry['form_id'],
				'kind'       => 'consent',
				'mark'       => '',
				'created_at' => current_time( 'mysql', true ),
			)
		);
		return true;
	}

	/**
	 * The section of the privacy policy of OpenGDPR about the published forms.
	 *
	 * @param array  $sections Sections.
	 * @param string $type     Document.
	 * @param string $locale   Language of the document.
	 * @return array
	 */
	public static function section( $sections, $type, $locale = '' ) {
		if ( 'privacy' !== $type || ! is_array( $sections ) ) {
			return $sections;
		}
		$locale = $locale ? (string) $locale : get_locale();
		return Languages::in(
			$locale,
			function () use ( $sections, $locale ) {
				$body = self::body( $locale );
				if ( '' !== $body ) {
					$sections[] = array(
						'id'       => 'openforms',
						'title'    => __( 'Forms on this site', 'openforms' ),
						'body'     => $body,
						'required' => true,
						'enabled'  => true,
					);
				}
				return $sections;
			}
		);
	}

	/** What each published form asks and how long it is kept; '' without forms. */
	private static function body( $locale ) {
		$list = '';
		$ip   = false;
		foreach ( Forms::all( array( 'status' => 'published' ) ) as $form ) {
			$doc = Forms::published( $form['id'] );
			if ( ! $doc ) {
				continue;
			}
			$doc    = Schema::localize( $doc, Languages::pick( $doc, $locale ) );
			$asked  = array();
			foreach ( (array) $doc['fields'] as $field ) {
				$kind  = Fields::get( $field['type'] );
				$label = trim( wp_strip_all_tags( isset( $field['label'] ) ? (string) $field['label'] : '' ) );
				if ( $kind && $kind->is_input() && 'consent' !== $kind->group() && '' !== $label ) {
					$inside = array();
					foreach ( \OpenForms\Repeater\View::inputs( $field ) as $inner ) {
						$inside[] = \OpenForms\Repeater\View::label( $inner );
					}
					$asked[] = $label . ( $inside ? ' (' . implode( ', ', $inside ) . ')' : '' );
				}
			}
			$days  = Privacy::retention( $form['id'] );
			$kept  = $days
				/* translators: %d: number of days. */
				? sprintf( _n( 'Kept for %d day, then deleted.', 'Kept for %d days, then deleted.', $days, 'openforms' ), $days )
				: __( 'Kept until the owner of the site deletes it.', 'openforms' );
			$list .= '<li><strong>' . esc_html( $doc['title'] ) . '</strong>: ' . esc_html( $asked ? implode( ', ', $asked ) . '. ' . $kept : $kept ) . '</li>';
			$ip    = $ip || ! empty( $doc['settings']['privacy']['store_ip'] ) || Settings::get( 'privacy.store_ip' );
		}
		if ( '' === $list ) {
			return '';
		}
		$texts = array(
			__( 'What you write in a form is stored on this site and used to answer you and to do what the form is for. It is sent by e-mail to the people who handle it.', 'openforms' ),
			__( 'To stop unwanted messages, each one is checked on the server itself, without outside services.', 'openforms' ),
			$ip ? __( 'Your IP address is stored with the message.', 'openforms' ) : __( 'Your IP address is not stored.', 'openforms' ),
		);
		return '<p>' . implode( '</p><p>', array_map( 'esc_html', $texts ) ) . '</p><ul>' . $list . '</ul>';
	}
}
