<?php
/**
 * Keeps, opens and deletes the answers of a visitor.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Drafts;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Hooks;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Mailer;
use Liberonda\Forms\Rest;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Spam\Counter;
use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * The same for the script and for the road without it. Pages are cached and hold no nonce: nothing
 * here acts in the name of a user, and whoever has the token has the draft.
 *
 * @internal
 */
class Saving {

	/** What one network may do in an hour: new drafts, and changes, openings and deletions. */
	const NEW_ONES = 30;
	const CHANGES  = 600;

	/** Whether this network may do one more thing. */
	public static function allowed( $name, $most ): bool {
		$ip = Counter::client_ip();
		// Behind a proxy that hides them, all visitors look like one.
		return Counter::attempt( $name . Counter::hash( Counter::network( $ip ) ), $most * ( Counter::is_private( $ip ) ? 10 : 1 ) );
	}

	/** The answer to a network that did too much. */
	public static function busy(): \WP_Error {
		return Rest::error( 'busy', __( 'Too many requests. Please try again later.', 'liberonda-forms' ), 429 );
	}

	/** The address of the page with the form, of this site only and without what belongs to one visit. */
	private static function page_address( array $post ): string {
		$given = isset( $post['liberonda_forms_address'] ) && is_string( $post['liberonda_forms_address'] ) ? esc_url_raw( (string) strtok( $post['liberonda_forms_address'], '#' ), array( 'http', 'https' ) ) : '';
		$part  = static function ( $url ) {
			return array( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), (int) wp_parse_url( $url, PHP_URL_PORT ) );
		};
		if ( '' === $given || strlen( $given ) > 500 || $part( $given ) !== $part( home_url() ) ) {
			$given = Submission::meta( true, $post )['source_url'];
		}
		$given = remove_query_arg( array( 'liberonda_forms_done', 'liberonda_forms_receipt', 'liberonda_forms_confirm' ), $given );
		return '' === $given ? home_url( '/' ) : $given;
	}

	/**
	 * Saves the answers of a request.
	 *
	 * @param int   $form_id Form.
	 * @param array $post    The request, unslashed.
	 * @param bool  $mine    The person pressed the button; else the script saves for the owner.
	 * @return array|\WP_Error { status: saved or off, token, row }.
	 */
	public static function save( $form_id, array $post, $mine ) {
		$form = Forms::get( $form_id );
		$doc  = Forms::published( $form_id );
		if ( ! $form || ! $doc || ! Forms::availability( $form_id, $doc )['open'] ) {
			return Rest::error( 'closed', __( 'This form is not available.', 'liberonda-forms' ), 403 );
		}
		$set = Options::of( $doc );
		if ( $mine ? ! $set['later'] : ! $set['unfinished'] ) {
			return Rest::error( 'off', __( 'This form does not keep answers.', 'liberonda-forms' ), 403 );
		}
		$token = isset( $post['liberonda_forms_draft_token'] ) ? $post['liberonda_forms_draft_token'] : '';
		$row   = Store::find( $token, $form_id );
		if ( ! $row && ! $mine && Store::is_token( $token ) ) {
			// Sent or deleted meanwhile, maybe in another window: it must not come back by itself.
			return Rest::error( 'gone', __( 'These answers are not kept any more.', 'liberonda-forms' ), 410 );
		}
		if ( ! self::allowed( $row ? 'dc' : 'dn', $row ? self::CHANGES : self::NEW_ONES ) ) {
			return self::busy();
		}

		$answers = Kept::answers( $doc, isset( $post['liberonda_forms'] ) ? $post['liberonda_forms'] : array() );
		$shown   = Kept::agreed( $doc, $answers, $set );
		if ( ! $mine && ! $shown ) {
			// The consent was taken back: what was kept because of it goes.
			if ( $row && ! $row['data']['mine'] ) {
				Store::delete( $row );
			} elseif ( $row && $row['shown'] ) {
				Store::change( $row['id'], array( 'shown' => 0 ) );
			}
			return array(
				'status' => 'off',
				'token'  => $row && $row['data']['mine'] ? $token : '',
				'row'    => null,
			);
		}
		if ( strlen( (string) wp_json_encode( $answers ) ) > Kept::MOST ) {
			return Rest::error( 'large', __( 'This is too much to keep. Please shorten your answers.', 'liberonda-forms' ), 413 );
		}

		$now    = time();
		$old    = $row ? $row['data'] : Store::EMPTY_DATA;
		$mine   = $mine || $old['mine'];
		$days   = max( $mine ? $set['later_days'] : 0, $shown ? $set['unfinished_days'] : 0 );
		$until  = $now + $days * DAY_IN_SECONDS;
		$email  = Kept::address( $doc, $answers, $set['email_field'] );
		$lang   = Languages::pick( $doc, isset( $post['liberonda_forms_lang'] ) && is_string( $post['liberonda_forms_lang'] ) ? $post['liberonda_forms_lang'] : '' );
		// The reminder goes to who asked for the link, or to who agreed with a tick.
		$remind = '' !== $old['to'] ? $old['to'] : ( $shown && '' !== $set['consent_field'] ? $email : '' );
		$data   = array(
			'liberonda_forms'    => $answers,
			'to'     => $old['to'],
			'remind' => $remind,
			'mine'   => $mine,
		);
		$row    = array(
			'form_id'    => (int) $form_id,
			'version'    => (int) $form['version'],
			'lang'       => $lang,
			'data'       => $data,
			'email_hash' => Entries::email_hash( $email ),
			'source_url' => self::page_address( $post ),
			'page'       => isset( $post['liberonda_forms_draft_page'] ) && is_scalar( $post['liberonda_forms_draft_page'] ) ? min( 500, absint( $post['liberonda_forms_draft_page'] ) ) : 0,
			'shown'      => $shown ? 1 : 0,
			'remind_at'  => self::reminder( $set, $remind, $row ? $row['reminded_at'] : null, $until ),
			'updated_at' => Store::date( $now ),
			'expires_at' => Store::date( $until ),
		) + ( $row ? array( 'id' => $row['id'] ) : array() );

		if ( isset( $row['id'] ) ) {
			if ( ! Store::change( $row['id'], array_diff_key( $row, array( 'id' => 1 ) ) ) ) {
				return Rest::error( 'gone', __( 'These answers are not kept any more.', 'liberonda-forms' ), 410 );
			}
		} else {
			$token     = Store::token();
			$row['id'] = Store::add( $row, $token );
			if ( ! $row['id'] ) {
				return Rest::error( 'failed', __( 'Your answers could not be saved. Please try again.', 'liberonda-forms' ), 500 );
			}
		}
		Store::hold( $form_id, Kept::files( $doc, $answers ), Store::uids( $old['liberonda_forms'] ), $until );
		/**
		 * Fires when answers that are not sent yet were saved on the site.
		 *
		 * @param int  $id      Number of the draft.
		 * @param int  $form_id Form.
		 * @param bool $shown   Whether the owner may read it.
		 */
		Hooks::action( 'liberonda_forms_draft_saved', $row['id'], (int) $form_id, $shown );
		return array(
			'status' => 'saved',
			'token'  => $token,
			'row'    => $row,
		);
	}

	/** When the reminder of a draft leaves, or null. One only, and never for a link that is over. */
	private static function reminder( array $set, $address, $reminded, $until ) {
		$at = time() + $set['remind_hours'] * HOUR_IN_SECONDS;
		return $set['remind'] && '' !== $address && ! $reminded && $at < $until ? Store::date( $at ) : null;
	}

	/**
	 * Sends the link of a draft to an address.
	 *
	 * The answer never depends on the address, apart from one that cannot be an address at all:
	 * nobody can use it to learn anything, or to fill a mailbox.
	 *
	 * @param int   $form_id Form.
	 * @param mixed $token   Token.
	 * @param mixed $email   Address.
	 * @return true|\WP_Error
	 */
	public static function mail( $form_id, $token, $email ) {
		$row = Store::find( $token, $form_id );
		$doc = Forms::published( $form_id );
		if ( ! $row || ! $doc ) {
			return self::lost();
		}
		$set = Options::of( $doc );
		if ( ! $set['later'] || ! $set['later_mail'] ) {
			return Rest::error( 'off', __( 'The link cannot be sent by e-mail.', 'liberonda-forms' ), 403 );
		}
		$to = Mailer::address( $email );
		if ( '' === $to || strlen( $to ) > 190 ) {
			return Rest::error( 'address', __( 'Enter a valid e-mail address.', 'liberonda-forms' ), 422 );
		}
		$ip = Counter::client_ip();
		if ( ! Counter::attempt( 'dm' . Counter::hash( Counter::network( $ip ) ), Counter::send_limit( $ip ) ) || ! Counter::attempt( 'dd' . $row['id'], 5, DAY_IN_SECONDS ) ) {
			return self::busy();
		}
		if ( ! Counter::attempt( 'da' . Counter::hash( Counter::mailbox( $to ) ), 3 ) ) {
			return true;
		}
		$row['data']['to']     = $to;
		$row['data']['remind'] = $to;
		$row['data']['mine']   = true;

		$done = Store::change(
			$row['id'],
			array(
				'data'      => $row['data'],
				'sent_hash' => Entries::email_hash( $to ),
				'remind_at' => self::reminder( $set, $to, $row['reminded_at'], strtotime( $row['expires_at'] . ' UTC' ) ),
			)
		);
		if ( ! $done ) {
			return self::lost();
		}
		Letters::send( $row, $doc, $token, 'draft', $to );
		return true;
	}

	/** The answer to a token that opens nothing. */
	public static function lost(): \WP_Error {
		return Rest::error( 'gone', __( 'This link is no longer valid: the answers were sent, deleted or kept for too long.', 'liberonda-forms' ), 404 );
	}

	/**
	 * The answers of a draft, for the form as it is now.
	 *
	 * @param int    $form_id Form.
	 * @param mixed  $token   Token.
	 * @param string $lang    Language of the page; empty for that of the draft.
	 * @return array|\WP_Error { answers, page, row, notes: what is not as it was }.
	 */
	public static function open( $form_id, $token, $lang = '' ) {
		if ( ! self::allowed( 'dc', self::CHANGES ) ) {
			return self::busy();
		}
		$row  = Store::find( $token, $form_id );
		$form = Forms::get( $form_id );
		$doc  = Forms::published( $form_id );
		if ( ! $row || ! $form || ! $doc ) {
			return self::lost();
		}
		$lang    = Languages::pick( $doc, '' === $lang ? $row['lang'] : $lang );
		$local   = Schema::localize( $doc, $lang );
		$answers = Kept::answers( $local, $row['data']['liberonda_forms'] );
		$before  = (int) $form['version'] === $row['version'] ? $doc : (array) Forms::version( $form_id, $row['version'] );
		$changed = isset( $before['fields'] ) ? Kept::shape( $before ) !== Kept::shape( $doc ) : true;
		if ( (int) $form['version'] !== $row['version'] ) {
			// A tick says yes to the words that stood beside it, which may be others now.
			$answers = self::without_ticks( $before, $doc, $answers );
		}
		$lost    = array();
		$answers = Kept::with_files( $local, $form_id, $answers, $lost );
		$answers = Kept::translated( $doc, $answers, $row['lang'], $lang );

		Hooks::action( 'liberonda_forms_draft_opened', $row['id'], (int) $form_id );
		return array(
			'answers' => $answers,
			'page'    => $changed ? 0 : $row['page'],
			'row'     => $row,
			'notes'   => Languages::in(
				$lang,
				static function () use ( $changed, $lost ) {
					$notes = array();
					if ( $changed ) {
						$notes[] = __( 'The form has changed since then. What still fits is back: please look over your answers.', 'liberonda-forms' );
					}
					if ( $lost ) {
						/* translators: %s: names of fields. */
						$notes[] = sprintf( __( 'These files are not here any more, please choose them again: %s.', 'liberonda-forms' ), implode( ', ', $lost ) );
					}
					return $notes;
				}
			),
		);
	}

	/** Leaves out the consents whose words are not the same as when they were given. */
	private static function without_ticks( array $before, array $doc, array $answers ): array {
		$words = array();
		foreach ( isset( $before['fields'] ) ? $before['fields'] : array() as $field ) {
			$words[ $field['key'] ] = $field['label'] . '|' . $field['help'];
		}
		foreach ( $doc['fields'] as $field ) {
			$key = $field['key'];
			if ( in_array( $field['type'], array( 'privacy', 'terms' ), true ) && ( ! isset( $words[ $key ] ) || $words[ $key ] !== $field['label'] . '|' . $field['help'] ) ) {
				unset( $answers[ $key ] );
			}
		}
		return $answers;
	}

	/** Deletes a draft because its writer says so. The same answer when there is none. */
	public static function drop( $form_id, $token ) {
		if ( ! self::allowed( 'dc', self::CHANGES ) ) {
			return self::busy();
		}
		$row = Store::find( $token, $form_id );
		if ( $row ) {
			Store::delete( $row );
		}
		return true;
	}

	/** The last day of a draft, in words. */
	public static function until( array $row ): string {
		return (string) wp_date( get_option( 'date_format' ), strtotime( $row['expires_at'] . ' UTC' ) );
	}

	/** The link that opens a draft, also of a form over the page (layer.js knows it). What follows "#" never reaches a server or its logs. */
	public static function link( array $row, $token ): string {
		return strtok( $row['source_url'], '#' ) . '#lbf-draft=' . $row['form_id'] . '.' . $token;
	}
}
