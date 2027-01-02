<?php
/**
 * Payments of a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\After\Origin;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Form_Parts;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Logic;
use Liberonda\Forms\Merge_Tags;
use Liberonda\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * The message is saved first, with a bill made from what was saved. Only then the person is led to
 * a page of this site, and from there to the provider.
 *
 * @internal
 */
class Payments {

	/** Entries whose payment could not be written down in this request. */
	private static $lost = array();

	/** Register the group of the form and start the parts. */
	public static function init() {
		Form_Parts::add( Form_Settings::NAME, array( Form_Settings::class, 'clean' ), array( Form_Settings::class, 'texts' ) );
		Arrival::init();
		Page::init();
		Notice::init();
		Worker::init();
		Rest_Payments::init();
		Export::init();
		add_action( 'liberonda_forms_entry_deleted', array( Store::class, 'forget' ), 10, 1 );
	}

	/** What the panel needs to know. */
	public static function panel_data() {
		$ways = array();
		foreach ( Gateways::all() as $id => $one ) {
			$ways[ $id ] = $one->capabilities() + array( 'label' => $one->label() );
		}
		return array(
			'providers'  => $ways,
			'currencies' => array_keys( \Liberonda\Forms\Money::currencies() ),
			'export'     => Export::url(),
		);
	}

	/**
	 * The bill of some answers, or null when nothing has to be paid for them.
	 *
	 * @param array  $local   Document, in the language of the lines.
	 * @param array  $data    Answers, only of fields that were shown.
	 * @param int    $form_id Form.
	 * @param string $lang    Locale.
	 */
	public static function bill( array $local, array $data, $form_id, $lang = '' ) {
		if ( ! Form_Settings::on( $local ) ) {
			return null;
		}
		$set    = Form_Settings::of( $local );
		$values = Entries::values( $local, $data );
		if ( ! empty( $set['when'] ) && ! Logic::test( $set['when'], $values, $local['fields'] ) ) {
			return null;
		}
		$field = Form_Settings::field( $local );
		// The box with the bill was not there for this person: there is nothing to agree to.
		if ( $field && ! array_key_exists( $field['key'], $data ) ) {
			return null;
		}
		return Quote::of( $local, $values, $form_id, $lang );
	}

	/** What the payment has to say about the answers, before they are saved. */
	public static function errors( $form_id, array $local, array $data, array $post, array $meta ): array {
		$quote = self::bill( $local, $data, $form_id );
		if ( ! $quote ) {
			return array();
		}
		$field = Form_Settings::field( $local );
		$text  = $quote['problem'];
		$part  = $quote['part'];
		if ( '' === $text && $quote['total'] > 0 && ! Gateways::offered( Form_Settings::of( $local ), $quote['total'], $quote['currency'], $quote['repeat'] ) ) {
			$part = '';
			$text = __( 'This amount cannot be paid here right now. Please write to the site.', 'liberonda-forms' );
		}
		if ( '' === $text ) {
			return array();
		}
		if ( $field ) {
			$error = array( 'message' => $text );
			if ( '' !== $part ) {
				$error['parts'] = array( $part => $text );
			}
			return array( $field['key'] => $error );
		}
		$keys = array_keys( $data );
		return $keys ? array( end( $keys ) => array( 'message' => $text ) ) : array();
	}

	/** A code that may be used so many times is counted by one message at a time. */
	public static function one_by_one( array $doc ): bool {
		$set = Form_Settings::on( $doc ) ? Form_Settings::of( $doc ) : array();
		return ! empty( $set['codes'] ) && array_filter( array_column( $set['codes'], 'limit' ) );
	}

	/** The entry was saved: write down what it costs. */
	public static function stored( array $entry, array $doc, array $post, array $meta ) {
		if ( ! Form_Settings::on( $doc ) ) {
			return;
		}
		$id = (int) $entry['id'];
		// Until the row is there the entry counts as one that waits.
		self::$lost[ $id ] = true;

		$lang  = ! empty( $entry['lang'] ) ? $entry['lang'] : get_locale();
		$form  = (int) $entry['form_id'];
		$quote = Languages::in(
			$lang,
			static function () use ( $entry, $doc, $form, $lang ) {
				return self::bill( Schema::localize( $doc, $lang ), (array) $entry['data'], $form, $lang );
			}
		);
		// Nothing to pay, and nothing to count.
		if ( ! $quote || ( $quote['total'] <= 0 && '' === $quote['code'] ) ) {
			unset( self::$lost[ $id ] );
			return;
		}
		$set  = Form_Settings::of( $doc );
		$free = $quote['total'] <= 0;
		$way  = $free ? 'free' : self::way( $doc, (array) $entry['data'], $quote );
		$one  = Gateways::get( $way );
		$user = Origin::user();
		$row  = Store::add(
			array(
				'entry_id'   => $id,
				'form_id'    => $form,
				'parent_id'  => 0,
				'kind'       => $quote['repeat'] && ! $free ? 'subscription' : 'once',
				'provider'   => $way,
				'mode'       => $one ? $one->mode() : 'live',
				'state'      => $free ? 'paid' : 'waiting',
				'currency'   => $quote['currency'],
				'amount'     => $quote['total'],
				'code'       => $quote['code'],
				'held'       => ! $free && ! empty( $set['hold'] ) ? 1 : 0,
				'paid_at'    => $free ? current_time( 'mysql', true ) : null,
				'expires_at' => $free ? null : gmdate( 'Y-m-d H:i:s', time() + $set['days'] * DAY_IN_SECONDS ),
				'details'    => array(
					'bill'   => $quote,
					'title'  => Entries::cut( Merge_Tags::plain( (string) $doc['title'] ), 200 ),
					'lang'   => $lang,
					// Who was logged in on a page of this site when the form was sent, for a change of the account later.
					'member' => $user && isset( $entry['user_id'] ) && (int) $entry['user_id'] === $user ? $user : 0,
				),
			)
		);
		if ( $row ) {
			unset( self::$lost[ $id ] );
			return;
		}
		Entries::note( $id, __( 'This entry has to be paid, but the payment could not be written down. Nothing was sent.', 'liberonda-forms' ), 'event', 0 );
	}

	/** The way the person chose, when the form offers it; the only one; or none yet. */
	private static function way( array $doc, array $data, array $quote ) {
		$offered = Gateways::offered( Form_Settings::of( $doc ), $quote['total'], $quote['currency'], $quote['repeat'] );
		$field   = Form_Settings::field( $doc );
		$wanted  = $field && isset( $data[ $field['key'] ]['provider'] ) ? $data[ $field['key'] ]['provider'] : '';
		if ( isset( $offered[ $wanted ] ) ) {
			return $wanted;
		}
		return 1 === count( $offered ) ? (string) key( $offered ) : '';
	}

	/** Whether the e-mails and services of an entry wait for its money. Says no once, when it is there. */
	public static function waits( array $entry, array $doc ): bool {
		if ( isset( self::$lost[ (int) $entry['id'] ] ) ) {
			return true;
		}
		$row = Store::of_entry( (int) $entry['id'] );
		if ( ! $row || 0 === $row['held'] ) {
			return false;
		}
		return ! Store::claim( $row['id'] );
	}

	/** Leads the person to the page of the payment. */
	public static function answer( array $out, array $local, array $entry ): array {
		$id = (int) $entry['id'];
		if ( isset( self::$lost[ $id ] ) ) {
			$out['confirmation'] = array(
				'type' => 'message',
				'html' => '<p>' . esc_html__( 'Your message was saved, but the payment could not be prepared. Please write to the site.', 'liberonda-forms' ) . '</p>',
			);
			return $out;
		}
		$row = Form_Settings::on( $local ) ? Store::of_entry( $id ) : null;
		if ( ! $row || $row['amount'] <= 0 ) {
			return $out;
		}
		$out['confirmation'] = array(
			'type' => 'redirect',
			'url'  => Page::url( $row, 'go' ),
		);
		if ( isset( $out['copy'] ) ) {
			$out['copy'] = '';
		}
		return $out;
	}

	/** The person who was logged in when a paid form was sent; 0 when nobody was. */
	public static function member( $entry_id ) {
		$row = Store::of_entry( $entry_id );
		return $row && ! empty( $row['details']['member'] ) ? (int) $row['details']['member'] : 0;
	}
}
