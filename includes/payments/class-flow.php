<?php
/**
 * The way of a payment to and from a provider.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\After\Clean;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Merge_Tags;
use Liberonda\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * A payment can be tried more than once, with one provider or several. Every try is kept: people
 * pay in the tab they left open. Nothing is believed before the provider was asked, and an amount
 * or a currency that is not the one asked for stops the payment until the owner looked.
 *
 * @internal
 */
class Flow {

	/** Tries one payment may have. */
	const MOST = 20;

	/** Seconds the page of a provider is used again for the same person. */
	const FRESH = 1200;

	/** Tries that are asked about at once. */
	const AT_ONCE = 3;

	/** States from which a payment can still become paid. */
	const UNPAID = array( 'waiting', 'failed', 'processing', 'expired' );

	/** An answer without anything in it. */
	const BLANK = array(
		'state'        => '',
		'amount'       => 0,
		'currency'     => '',
		'ref'          => '',
		'charge'       => '',
		'refunded'     => 0,
		'method'       => '',
		'subscription' => '',
		'error'        => '',
		'uid'          => '',
	);

	/** Name of a payment as people and banks see it. */
	public static function reference( array $row ) {
		return substr( $row['uid'], 0, 16 );
	}

	/** Every try: { provider, mode, ref, at, url, over }. */
	public static function attempts( array $row ) {
		return isset( $row['details']['attempts'] ) ? $row['details']['attempts'] : array();
	}

	/** Lead a payment to a provider. An error, or { url }, { form }, { offline } with the row as it is then. */
	public static function begin( array $row, $id ) {
		$entry   = Entries::get( $row['entry_id'] );
		$gateway = Gateways::get( $id );
		if ( ! $entry || ! $gateway ) {
			return new \WP_Error( 'liberonda_forms_pay_gone', __( 'This way to pay is not available any more.', 'liberonda-forms' ), array( 'status' => 409 ) );
		}
		$out = Store::alone(
			$row,
			static function ( array $now ) use ( $entry, $gateway ) {
				return self::started( $now, $entry, $gateway );
			}
		);
		if ( ! is_wp_error( $out ) && ! empty( $out['offline'] ) ) {
			Arrival::tell( $row['id'], 'unpaid' );
		}
		return $out;
	}

	private static function started( array $now, array $entry, Gateway $gateway ) {
		if ( ! in_array( $now['state'], Store::OPEN, true ) ) {
			return new \WP_Error( 'liberonda_forms_pay_state', __( 'This payment cannot be started again.', 'liberonda-forms' ), array( 'status' => 409 ) );
		}
		$id    = $gateway->id();
		$mode  = $gateway->in_mode( '' )->mode();
		$tries = self::attempts( $now );
		$last  = end( $tries );
		$same  = $last && $last['provider'] === $id && $last['mode'] === $mode && empty( $last['over'] );
		if ( $same && ! empty( $last['url'] ) && $last['at'] > time() - self::FRESH ) {
			return array(
				'url' => $last['url'],
				'row' => $now,
			);
		}
		if ( $same && $gateway::OFFLINE ) {
			return array(
				'offline' => true,
				'row'     => $now,
			);
		}
		if ( count( $tries ) >= self::MOST ) {
			return new \WP_Error( 'liberonda_forms_pay_often', __( 'This payment was tried too many times. Please write to the site.', 'liberonda-forms' ), array( 'status' => 429 ) );
		}
		$doc  = Entries::doc( $entry );
		$set  = Form_Settings::of( $doc );
		$days = $gateway::OFFLINE && ! empty( $set['bank_days'] ) ? $set['bank_days'] * DAY_IN_SECONDS : HOUR_IN_SECONDS;
		$ends = max( time() + $days, (int) strtotime( $now['expires_at'] . ' UTC' ) );

		$now['expires_at'] = gmdate( 'Y-m-d H:i:s', $ends );
		$at                = array(
			'provider'     => $id,
			'mode'         => $mode,
			'ref'          => '',
			'charge'       => '',
			'subscription' => '',
		) + $now;

		$order  = self::order( $at, $entry, $doc, count( $tries ) + 1 );
		$answer = Gateways::with(
			$at,
			static function ( Gateway $one ) use ( $at, $order ) {
				return $one->start( $at, $order );
			}
		);
		$to     = self::destination( $answer, $gateway::OFFLINE );
		if ( is_wp_error( $to ) ) {
			self::trouble( $now, $to );
			return new \WP_Error( 'liberonda_forms_pay_start', __( 'The payment page could not be opened. Please try again in a moment, or choose another way to pay.', 'liberonda-forms' ), array( 'status' => 502 ) );
		}
		$ref     = is_array( $answer ) && isset( $answer['ref'] ) && is_scalar( $answer['ref'] ) ? substr( (string) $answer['ref'], 0, 190 ) : '';
		$tries[] = array(
			'provider' => $id,
			'mode'     => $mode,
			'ref'      => $ref,
			'at'       => time(),
			'url'      => isset( $to['url'] ) ? $to['url'] : '',
		);

		$details = array( 'attempts' => $tries ) + $now['details'];
		unset( $details['error'] );
		if ( ! empty( $answer['text'] ) && is_string( $answer['text'] ) ) {
			$details['text'] = wp_kses_post( $answer['text'] );
		}
		$changed = Store::change(
			$now['id'],
			array(
				'provider'     => $id,
				'mode'         => $mode,
				'state'        => 'waiting',
				'ref'          => $ref,
				'charge'       => '',
				'subscription' => '',
				'expires_at'   => $now['expires_at'],
				'details'      => $details,
			),
			Store::OPEN
		);
		// Money for a try that nobody wrote down could not be told from any other.
		return $changed ? $to + array( 'row' => Store::get( $now['id'] ) ) : new \WP_Error( 'liberonda_forms_pay_start', __( 'The payment page could not be opened. Please try again in a moment, or choose another way to pay.', 'liberonda-forms' ), array( 'status' => 500 ) );
	}

	/** Where the person goes, when the answer of the provider is one a browser may follow. */
	private static function destination( $answer, $offline ) {
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( $offline ) {
			return array( 'offline' => true );
		}
		$safe = static function ( $url ) {
			return is_string( $url ) && 0 === strpos( $url, 'https://' ) && '' !== (string) wp_parse_url( $url, PHP_URL_HOST );
		};
		if ( is_array( $answer ) && ! empty( $answer['url'] ) && $safe( $answer['url'] ) ) {
			return array( 'url' => $answer['url'] );
		}
		if ( is_array( $answer ) && isset( $answer['form']['action'], $answer['form']['fields'] ) && $safe( $answer['form']['action'] ) && is_array( $answer['form']['fields'] ) ) {
			return array( 'form' => $answer['form'] );
		}
		return new \WP_Error( 'liberonda_forms_pay_answer', __( 'The provider gave no address for the payment.', 'liberonda-forms' ) );
	}

	/** What a provider is told besides the payment. */
	public static function order( array $row, array $entry, array $doc, $fresh = 1 ) {
		$lang  = $entry['lang'] ? $entry['lang'] : get_locale();
		$set   = Form_Settings::of( $doc );
		$title = Languages::in(
			$lang,
			static function () use ( $doc, $lang ) {
				$local = Schema::localize( $doc, $lang );
				$label = Form_Settings::of( $local );
				return Merge_Tags::plain( ! empty( $label['label'] ) ? $label['label'] : (string) $local['title'] );
			}
		);
		$gateway = Gateways::get( $row['provider'] );
		return array(
			'reference' => self::reference( $row ),
			'title'     => '' !== $title ? $title : wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
			'email'     => Clean::address( $doc, $entry, isset( $set['email_field'] ) ? $set['email_field'] : '' ),
			'lang'      => $lang,
			'back'      => Page::url( $row, 'done' ),
			'cancel'    => Page::url( $row, 'stop' ),
			'hook'      => $gateway ? $gateway->hook_url() : '',
			'expires'   => (int) strtotime( $row['expires_at'] . ' UTC' ),
			'repeat'    => isset( $row['details']['bill']['repeat'] ) ? $row['details']['bill']['repeat'] : null,
			'fresh'     => (int) $fresh,
		);
	}

	/** Keeps the last error for the owner; visitors never read it. */
	public static function trouble( array $row, \WP_Error $error ) {
		$gateway = Gateways::get( $row['provider'] );
		$text    = $gateway ? \Liberonda\Forms\Services\Library::clean_error( $gateway, $error->get_error_message() ) : $error->get_error_message();
		Store::change( $row['id'], array( 'details' => array( 'error' => Entries::cut( $text, 300 ) ) + $row['details'] ) );
	}

	/**
	 * Ask the providers where a payment stands, and do what follows from it.
	 *
	 * @param array  $row  Row.
	 * @param string $ref  Only the try with this name, when there is one.
	 * @param array  $said What a signed notice said, for a provider that cannot be asked, with the
	 *                     provider and the mode whose signature it has.
	 * @return array|\WP_Error The row afterwards; an error when a provider did not answer.
	 */
	public static function look( array $row, $ref = '', array $said = array() ) {
		$now = Store::get( $row['id'] );
		if ( ! $now ) {
			return new \WP_Error( 'liberonda_forms_not_found', __( 'Not found.', 'liberonda-forms' ), array( 'status' => 404 ) );
		}
		$tries = array_reverse( self::attempts( $now ) );
		$named = '' === $ref ? array() : array_filter(
			$tries,
			static function ( $try ) use ( $ref ) {
				return $try['ref'] === $ref;
			}
		);
		$open  = array_filter(
			$tries,
			static function ( $try ) {
				return empty( $try['over'] );
			}
		);
		$wrong = null;
		foreach ( array_slice( $named ? $named : $open, 0, self::AT_ONCE ) as $try ) {
			$same    = $try['ref'] === $now['ref'] && $try['provider'] === $now['provider'];
			$at      = array(
				'provider' => $try['provider'],
				'mode'     => $try['mode'],
				'ref'      => $try['ref'],
			) + ( $same ? array() : array(
				'charge'       => '',
				'subscription' => '',
			) ) + $now;
			$gateway = Gateways::get( $try['provider'] );
			if ( ! $gateway || $gateway::OFFLINE ) {
				continue;
			}
			$answer = Gateways::with(
				$at,
				static function ( Gateway $one ) use ( $at ) {
					return $one->ask( $at );
				}
			);
			if ( null === $answer && $said && $said['provider'] === $try['provider'] && $said['mode'] === $try['mode'] ) {
				$answer = $said;
			}
			$done  = is_array( $answer ) ? self::apply( $now, $try, $answer ) : $answer;
			$wrong = is_wp_error( $done ) ? $done : $wrong;
		}
		$now = Store::get( $row['id'] );
		if ( $wrong && 'liberonda_forms_pay_busy' !== $wrong->get_error_code() && $now ) {
			self::trouble( $now, $wrong );
		}
		return $wrong ? $wrong : $now;
	}

	/** A renewal, or what was paid twice: only what went back can still change. */
	public static function look_again( array $row ) {
		$answer = Gateways::with(
			$row,
			static function ( Gateway $one ) use ( $row ) {
				return $one->ask( $row );
			}
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( is_array( $answer ) && ! empty( $answer['refunded'] ) ) {
			$events = Store::alone(
				$row,
				static function ( array $now ) use ( $answer ) {
					return self::given_back( $now, (int) $answer['refunded'] );
				}
			);
			if ( is_wp_error( $events ) ) {
				return $events;
			}
			Arrival::after( $row['id'], $events );
		}
		return Store::get( $row['id'] );
	}

	/** Write down an answer, then tell whoever has to know. */
	private static function apply( array $row, array $try, array $answer ) {
		$answer = array_merge( self::BLANK, $answer );
		$events = Store::alone(
			$row,
			static function ( array $now ) use ( $try, $answer ) {
				return self::judged( $now, $try, $answer );
			}
		);
		if ( ! is_wp_error( $events ) ) {
			// Outside the lock: e-mails and services take their time.
			Arrival::after( $row['id'], $events );
		}
		return $events;
	}

	/**
	 * What an answer changes. Runs under the lock of the payment.
	 *
	 * @return array Event => what it is about.
	 */
	private static function judged( array $now, array $try, array $answer ) {
		$mine = $now['ref'] === $try['ref'] && $now['provider'] === $try['provider'];
		$open = in_array( $now['state'], self::UNPAID, true );
		if ( 'paid' === $answer['state'] ) {
			if ( $mine && '' === $now['charge'] && '' !== $answer['charge'] && in_array( $now['state'], Store::DONE, true ) ) {
				// The owner had marked it as paid before the provider said so.
				$answer['charge'] = substr( (string) $answer['charge'], 0, 190 );
				Store::change( $now['id'], array( 'charge' => $answer['charge'] ) );
				$now = Store::get( $now['id'] );
			}
			if ( ! $open ) {
				return ( '' !== $answer['charge'] ? (string) $answer['charge'] === $now['charge'] : $mine ) ? self::given_back( $now, (int) $answer['refunded'] ) : self::twice( $now, $try, $answer );
			}
			if ( '' !== $answer['uid'] && $answer['uid'] !== $now['uid'] ) {
				return self::stopped( $now, $try, $answer, __( 'The provider says this money is for another payment.', 'liberonda-forms' ) );
			}
			if ( (int) $answer['amount'] !== $now['amount'] || strtoupper( (string) $answer['currency'] ) !== $now['currency'] ) {
				/* translators: 1: amount that arrived, 2: amount that was asked for. */
				return self::stopped( $now, $try, $answer, sprintf( __( '%1$s arrived instead of %2$s.', 'liberonda-forms' ), self::money( $answer ), Units::show( $now['amount'], $now['currency'], get_locale() ) ) );
			}
			$changed = Store::change(
				$now['id'],
				self::taken( $now, $try, $answer ) + array(
					'state'      => 'paid',
					'sub_state'  => 'subscription' === $now['kind'] ? 'active' : '',
					'paid_at'    => current_time( 'mysql', true ),
					'expires_at' => null,
				),
				self::UNPAID
			);
			return $changed ? array( 'paid' => $now['state'] ) + self::given_back( Store::get( $now['id'] ), (int) $answer['refunded'] ) : array();
		}
		if ( 'processing' === $answer['state'] ) {
			$from = array( 'waiting', 'failed', 'expired' );
			return in_array( $now['state'], $from, true ) && Store::change( $now['id'], self::taken( $now, $try, $answer ) + array( 'state' => 'processing' ), $from ) ? array( 'processing' => true ) : array();
		}
		if ( 'failed' === $answer['state'] || 'expired' === $answer['state'] ) {
			$change = array( 'details' => self::tried( $now, $try, $answer, true ) );
			// The page that closed is no failure: the person can open another one.
			$fails = $mine && in_array( $now['state'], 'failed' === $answer['state'] ? array( 'waiting', 'processing' ) : array( 'processing' ), true );
			Store::change( $now['id'], $fails ? array( 'state' => 'failed' ) + $change : $change );
			return $fails ? array( 'failed' => true ) : array();
		}
		if ( 'waiting' === $answer['state'] && '' !== $answer['error'] && $open ) {
			Store::change( $now['id'], array( 'details' => self::tried( $now, $try, $answer, false ) ) );
		}
		return array();
	}

	/** Columns of the try that the money came through. */
	private static function taken( array $now, array $try, array $answer ) {
		return array(
			'provider'     => $try['provider'],
			'mode'         => $try['mode'],
			'ref'          => $try['ref'],
			'charge'       => substr( (string) $answer['charge'], 0, 190 ),
			'subscription' => substr( (string) $answer['subscription'], 0, 190 ),
			'details'      => self::tried( $now, $try, $answer, false ),
		);
	}

	/** The details with what was learned about one try. */
	private static function tried( array $now, array $try, array $answer, $over ) {
		$details = $now['details'];
		foreach ( self::attempts( $now ) as $i => $one ) {
			if ( $one['ref'] === $try['ref'] && $one['provider'] === $try['provider'] && $over ) {
				$details['attempts'][ $i ]['over'] = true;
				$details['attempts'][ $i ]['url']  = '';
			}
		}
		unset( $details['error'] );
		if ( '' !== $answer['error'] ) {
			$details['error'] = Entries::cut( wp_strip_all_tags( (string) $answer['error'] ), 300 );
		}
		if ( '' !== $answer['method'] ) {
			$details['method'] = Entries::cut( sanitize_text_field( (string) $answer['method'] ), 60 );
		}
		return $details;
	}

	/** Money that is not what was asked for: nothing is delivered before the owner looked. */
	private static function stopped( array $now, array $try, array $answer, $why ) {
		$columns            = self::taken( $now, $try, $answer );
		$columns['details'] = array(
			'error' => $why,
			'got'   => array(
				'amount'   => (int) $answer['amount'],
				'currency' => Entries::cut( (string) $answer['currency'], 3 ),
			),
		) + $columns['details'];
		// A subscription goes on until somebody ends it.
		$columns['sub_state'] = '' !== $columns['subscription'] ? 'active' : '';
		return Store::change( $now['id'], $columns + array( 'state' => 'review' ), self::UNPAID ) ? array( 'review' => $why ) : array();
	}

	private static function money( array $answer ) {
		$code = strtoupper( (string) $answer['currency'] );
		return preg_match( '/^[A-Z]{3}$/D', $code ) ? Units::show( (int) $answer['amount'], $code, get_locale() ) : (string) (int) $answer['amount'];
	}

	/** The same thing was paid again: a row of its own, so that it can be given back. */
	private static function twice( array $now, array $try, array $answer ) {
		$charge = substr( (string) $answer['charge'], 0, 190 );
		$old    = '' !== $charge ? Store::by( $try['provider'], 'charge', $charge ) : Store::by( $try['provider'], 'ref', $try['ref'] );
		if ( $old && ( '' !== $charge || $old['parent_id'] ) ) {
			return array();
		}
		$code  = strtoupper( (string) $answer['currency'] );
		$child = Store::add(
			array(
				'entry_id'     => $now['entry_id'],
				'form_id'      => $now['form_id'],
				'parent_id'    => $now['id'],
				'kind'         => 'double',
				'provider'     => $try['provider'],
				'mode'         => $try['mode'],
				'state'        => 'paid',
				'currency'     => preg_match( '/^[A-Z]{3}$/D', $code ) ? $code : $now['currency'],
				'amount'       => (int) $answer['amount'],
				'ref'          => $try['ref'],
				'charge'       => $charge,
				'subscription' => substr( (string) $answer['subscription'], 0, 190 ),
				'sub_state'    => '' !== (string) $answer['subscription'] ? 'active' : '',
				'paid_at'      => current_time( 'mysql', true ),
				'details'      => array_intersect_key( $now['details'], array_flip( array( 'title', 'lang' ) ) ),
			)
		);
		return $child ? array( 'double' => $child ) : array();
	}

	/** What the provider gave back without this site. */
	public static function given_back( array $now, $units ) {
		if ( $units <= $now['refunded'] || $units > $now['amount'] ) {
			return array();
		}
		$more               = $units - $now['refunded'];
		$details            = $now['details'];
		$details['refunds'] = array_merge(
			isset( $details['refunds'] ) ? $details['refunds'] : array(),
			array(
				array(
					'units' => $more,
					'at'    => time(),
					'how'   => 'provider',
				),
			)
		);
		$changed            = Store::change(
			$now['id'],
			array(
				'refunded' => $units,
				'state'    => $units === $now['amount'] ? 'refunded' : 'partly',
				'details'  => $details,
			),
			Store::DONE
		);
		return $changed ? array( 'refunded' => $more ) : array();
	}
}
