<?php
/**
 * The page of a payment.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\After\File_Server;
use Liberonda\Forms\After\Page as Message;
use Liberonda\Forms\Confirmation;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Spam\Counter;
use Liberonda\Forms\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * It stands between the form and the provider, and between the provider and the form. Whoever has
 * the address sees what is to be paid and whether it was; never an answer of the form.
 *
 * @internal
 */
class Page {

	/** Words the address may carry. */
	const WORDS = array( 'go', 'done', 'stop' );

	/** Questions to the provider one page may cause in ten minutes. */
	const QUESTIONS = 30;

	/** How often the page loads itself again while a payment is on its way. */
	const ROUNDS = 6;

	/** Seconds after the payment in which the words of the form are shown. */
	const WARM = HOUR_IN_SECONDS;

	/** Add hooks. */
	public static function init() {
		add_action( 'template_redirect', array( self::class, 'serve' ), 1 );
	}

	/** The address of a payment. */
	public static function url( array $row, $word = '' ) {
		$args = array( 'liberonda_forms_pay' => $row['uid'] );
		if ( '' !== $word ) {
			$args[ $word ] = '1';
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/** Answer an address of a payment. */
	public static function serve() {
		// phpcs:disable WordPress.Security.NonceVerification -- the name of the payment is the key, and cached pages have no nonce.
		if ( ! isset( $_GET['liberonda_forms_pay'] ) ) {
			return;
		}
		$uid = is_string( $_GET['liberonda_forms_pay'] ) ? sanitize_text_field( wp_unslash( $_GET['liberonda_forms_pay'] ) ) : '';
		$row = Store::find( $uid );
		$row = $row && $row['parent_id'] ? Store::get( $row['parent_id'] ) : $row;
		if ( ! $row || ! $row['entry_id'] || $row['amount'] <= 0 ) {
			Message::show( __( 'Nothing to pay here', 'liberonda-forms' ), __( 'This payment does not exist, or its entry was deleted.', 'liberonda-forms' ), 404, get_locale() );
		}
		$word = '';
		foreach ( self::WORDS as $one ) {
			$word = '' === $word && isset( $_GET[ $one ] ) ? $one : $word;
		}
		$way   = isset( $_POST['liberonda_forms_way'] ) && is_string( $_POST['liberonda_forms_way'] ) ? sanitize_key( wp_unslash( $_POST['liberonda_forms_way'] ) ) : '';
		$round = isset( $_GET['round'] ) && is_string( $_GET['round'] ) ? absint( $_GET['round'] ) : 0;
		// phpcs:enable
		if ( '' === $way && self::ahead() ) {
			// A browser that only looks ahead must not open a payment.
			$word = '';
		}
		$lang = self::lang( $row );
		$view = Languages::in(
			$lang,
			static function () use ( $row, $word, $way, $round, $lang ) {
				return self::view( $row, $word, $way, $round, $lang );
			}
		);
		File_Server::own_headers();
		if ( isset( $view['to'] ) ) {
			wp_redirect( $view['to'], 303, 'Liberonda Forms' ); // phpcs:ignore WordPress.Security.SafeRedirect -- the page of the provider, or the one the owner chose.
			exit;
		}
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( "Content-Security-Policy: frame-ancestors 'self'" );
		status_header( 200 );
		echo Templates::render( 'pay', $view ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes.
		exit;
	}

	private static function lang( array $row ) {
		return ! empty( $row['details']['lang'] ) ? $row['details']['lang'] : get_locale();
	}

	private static function ahead() {
		foreach ( array( 'HTTP_SEC_PURPOSE', 'HTTP_PURPOSE', 'HTTP_X_MOZ' ) as $name ) {
			if ( isset( $_SERVER[ $name ] ) && false !== stripos( sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) ), 'prefetch' ) ) {
				return true;
			}
		}
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === $_SERVER['REQUEST_METHOD'];
	}

	/** What the page shows, or { to } where it leads. */
	private static function view( array $row, $word, $way, $round, $lang ) {
		// Paid in another tab, or a moment ago: asked before anybody is sent to pay again.
		$asks = ( '' !== $word || '' !== $way ) && in_array( $row['state'], Flow::UNPAID, true ) && Flow::attempts( $row );
		if ( $asks && Counter::attempt( 'pq' . $row['id'], self::QUESTIONS, 10 * MINUTE_IN_SECONDS ) ) {
			Flow::look( $row );
			$row = Store::get( $row['id'] );
		}
		$entry = Entries::get( $row['entry_id'] );
		$data  = self::data( $row, $lang );
		if ( in_array( $row['state'], array( 'paid', 'partly', 'refunded' ), true ) ) {
			return self::paid( $row, $entry, $data, $word );
		}
		if ( 'processing' === $row['state'] || 'review' === $row['state'] ) {
			$data['heading'] = __( 'Your payment is being checked', 'liberonda-forms' );
			$data['text']    = __( 'You do not have to do anything, and you do not have to pay again. You can close this page.', 'liberonda-forms' );
			if ( 'processing' === $row['state'] && $round < self::ROUNDS ) {
				$data['refresh'] = add_query_arg( 'round', $round + 1, self::url( $row, 'done' ) );
			}
			return $data;
		}
		$gone = ! $entry || in_array( $entry['status'], array( 'spam', 'trash' ), true );
		if ( $gone || 'expired' === $row['state'] ) {
			$data['heading'] = __( 'This payment has expired', 'liberonda-forms' );
			$data['text']    = __( 'The time to pay is over. If you still want to, please fill in the form again.', 'liberonda-forms' );
			return $data;
		}
		$doc     = Entries::doc( $entry );
		$set     = Form_Settings::of( Schema::localize( $doc, $lang ) );
		$repeat  = isset( $row['details']['bill']['repeat'] ) ? $row['details']['bill']['repeat'] : null;
		$offered = Gateways::offered( $set, $row['amount'], $row['currency'], $repeat );
		$failed  = '';
		$start   = isset( $offered[ $way ] ) ? $way : '';
		if ( '' === $start && 'go' === $word && isset( $offered[ $row['provider'] ] ) ) {
			$start = $row['provider'];
		}
		if ( '' !== $start ) {
			$begun = Flow::begin( $row, $start );
			if ( ! is_wp_error( $begun ) ) {
				if ( isset( $begun['url'] ) ) {
					return array( 'to' => $begun['url'] );
				}
				$row = $begun['row'];
				if ( isset( $begun['form'] ) ) {
					$data['heading'] = __( 'To the payment page', 'liberonda-forms' );
					$data['text']    = __( 'You are taken to the secure page of the provider. If nothing happens, press the button.', 'liberonda-forms' );
					$data['form']    = $begun['form'];
					return $data;
				}
			} else {
				$failed = $begun->get_error_message();
			}
		}
		$data['note'] = isset( $set['note_message'] ) ? $set['note_message'] : '';
		foreach ( $offered as $id => $one ) {
			$data['ways'][] = array(
				'id'    => $id,
				'label' => $one->label(),
			);
			$data['test']   = $data['test'] || 'test' === $one->mode();
		}
		$last = Gateways::get( $row['provider'] );
		if ( '' === $failed && $last && $last::OFFLINE && Flow::attempts( $row ) ) {
			$data['heading'] = __( 'How to pay', 'liberonda-forms' );
			$data['text']    = self::until( $row );
			$data['html']    = self::instructions( $row, $last, $lang );
			$data['other']   = true;
			$data['ways']    = array_values(
				array_filter(
					$data['ways'],
					static function ( $item ) use ( $row ) {
						return $item['id'] !== $row['provider'];
					}
				)
			);
			return $data;
		}
		$data['heading'] = __( 'Payment', 'liberonda-forms' );
		$data['text']    = __( 'Your answers were saved. Now choose how to pay.', 'liberonda-forms' );
		if ( '' !== $failed ) {
			$data['alert'] = $failed;
		} elseif ( 'failed' === $row['state'] ) {
			$data['alert'] = __( 'The payment did not succeed and no money was taken. You can try again.', 'liberonda-forms' );
		} elseif ( 'stop' === $word ) {
			$data['alert'] = __( 'You did not finish the payment. Your answers are safe: you can pay now.', 'liberonda-forms' );
		}
		if ( ! $data['ways'] ) {
			$data['text']  = '';
			$data['alert'] = __( 'This amount cannot be paid here right now. Please write to the site.', 'liberonda-forms' );
		}
		return $data;
	}

	/** What is always on the page. */
	private static function data( array $row, $lang ) {
		return array(
			'lang'    => str_replace( '_', '-', $lang ),
			'rtl'     => (bool) Languages::is_rtl( $lang ),
			'site'    => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
			'home'    => home_url( '/' ),
			'name'    => isset( $row['details']['title'] ) ? $row['details']['title'] : '',
			'heading' => '',
			'text'    => '',
			'alert'   => '',
			'html'    => '',
			'note'    => '',
			'rows'    => isset( $row['details']['bill']['lines'] ) ? Quote::shown( $row['details']['bill'], $lang ) : array(),
			'number'  => Flow::reference( $row ),
			'action'  => self::url( $row ),
			'ways'    => array(),
			'other'   => false,
			'form'    => null,
			'refresh' => '',
			'test'    => 'test' === $row['mode'] && '' !== $row['provider'],
		);
	}

	/** The thanks: in the words of the form for a while, so that the address says nothing later. */
	private static function paid( array $row, $entry, array $data, $word ) {
		$data['heading'] = 'refunded' === $row['state'] ? __( 'This payment was given back', 'liberonda-forms' ) : __( 'Paid, thank you', 'liberonda-forms' );
		if ( 'refunded' === $row['state'] || ! $entry || in_array( $entry['status'], array( 'spam', 'trash' ), true ) || (int) strtotime( $row['paid_at'] . ' UTC' ) < time() - self::WARM ) {
			return $data;
		}
		list( , $said ) = Confirmation::pick( Entries::doc( $entry ), $entry );
		if ( 'redirect' === $said['type'] ) {
			if ( 'done' === $word ) {
				return array( 'to' => $said['url'] );
			}
			return $data;
		}
		$data['html'] = $said['html'];
		return $data;
	}

	/** Until when somebody can pay in another way than online. */
	private static function until( array $row ) {
		if ( ! $row['expires_at'] ) {
			return '';
		}
		/* translators: %s: date. */
		return sprintf( __( 'Your answers were saved. Please pay by %s.', 'liberonda-forms' ), wp_date( get_option( 'date_format' ), (int) strtotime( $row['expires_at'] . ' UTC' ) ) );
	}

	/** What the owner wrote about a bank transfer or about paying in person. HTML. */
	public static function instructions( array $row, Gateway $gateway, $lang ) {
		if ( method_exists( $gateway, 'instructions' ) ) {
			return wp_kses_post( (string) $gateway->instructions( $row, $lang ) );
		}
		if ( ! empty( $row['details']['text'] ) ) {
			return wp_kses_post( $row['details']['text'] );
		}
		/* translators: 1: name of a way to pay, 2: reference. */
		return '<p>' . esc_html( sprintf( __( 'You chose: %1$s. Please give this reference: %2$s', 'liberonda-forms' ), $gateway->label(), Flow::reference( $row ) ) ) . '</p>';
	}
}
