<?php
/**
 * The thank-you screen.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Mail_Sample;
use Liberonda\Forms\Merge_Tags;

defined( 'ABSPATH' ) || exit;

/**
 * Everything under the message of the owner: files, PDF, calendar, summary and buttons. It works
 * without the script; the script adds printing, sending again in place, the countdown and paper
 * confetti.
 */
class Screen {

	const BUTTONS = 6;

	/** Keys added to a confirmation. Each is empty until the owner chooses something. */
	public static function clean( array $item ) {
		$ids     = array();
		$buttons = array();
		foreach ( Clean::rows( $item, 'buttons', self::BUTTONS ) as $button ) {
			$type      = Cleaner::choice( Cleaner::at( $button, 'type' ), array( 'again', 'link', 'print' ) );
			$buttons[] = array(
				'id'    => Cleaner::id( Cleaner::at( $button, 'id' ), 'b', $ids ),
				'type'  => $type,
				'label' => Clean::line( $button, 'label', 80 ),
				'url'   => 'link' === $type ? Cleaner::url( Cleaner::at( $button, 'url' ) ) : '',
			);
		}
		return array(
			// The answers, under the message.
			'summary'  => Clean::flag( $item, 'summary' ),
			'buttons'  => $buttons,
			// The form stays under the message, empty.
			'keep'     => Clean::flag( $item, 'keep' ),
			// The page does not move to the message.
			'still'    => Clean::flag( $item, 'still' ),
			'confetti' => Clean::flag( $item, 'confetti' ),
			// Seconds the message is read before a page or address opens.
			'delay'    => Clean::number( $item, 'delay', 0, 0, 120 ),
			// Answers that go along in the address.
			'pass'     => Clean::keys( $item, 'pass' ),
		);
	}

	/** Texts for translations: key => text. */
	public static function texts( array $item ) {
		$out = array();
		foreach ( isset( $item['buttons'] ) ? $item['buttons'] : array() as $button ) {
			$out[ 'button_' . $button['id'] ] = $button['label'];
		}
		return $out;
	}

	/** Puts translated texts in a confirmation. */
	public static function localize( array $item, array $paths ) {
		foreach ( isset( $item['buttons'] ) ? $item['buttons'] : array() as $i => $button ) {
			$path = 'confirmation.' . $item['id'] . '.button_' . $button['id'];
			if ( isset( $paths[ $path ] ) ) {
				$item['buttons'][ $i ]['label'] = $paths[ $path ];
			}
		}
		return $item;
	}

	/**
	 * The address with the chosen answers in its query. Sensitive ones never go there: addresses
	 * are kept in histories and logs.
	 */
	public static function address( $url, array $item, array $ctx ) {
		$fields = array_column( $ctx['doc']['fields'], null, 'key' );
		$add    = array();
		foreach ( isset( $item['pass'] ) ? $item['pass'] : array() as $key ) {
			$field = isset( $fields[ $key ] ) ? $fields[ $key ] : null;
			if ( ! $field || ! empty( $field['sensitive'] ) || 'password' === $field['type'] || ! isset( $ctx['entry']['data'][ $key ] ) ) {
				continue;
			}
			$value = $ctx['entry']['data'][ $key ];
			// As sent, not as read: the page that gets it can choose the same option.
			$value = is_array( $value ) ? implode( ',', array_filter( $value, 'is_scalar' ) ) : (string) $value;
			if ( '' !== $value ) {
				$add[ $key ] = rawurlencode( mb_substr( $value, 0, 500 ) );
			}
		}
		return $add ? add_query_arg( $add, $url ) : $url;
	}

	/** The words of a button. */
	private static function label( array $button ) {
		$words = array(
			'again' => __( 'Send another answer', 'liberonda-forms' ),
			'print' => __( 'Print', 'liberonda-forms' ),
			'link'  => __( 'Continue', 'liberonda-forms' ),
		);
		return '' !== $button['label'] ? $button['label'] : $words[ $button['type'] ];
	}

	private static function buttons( array $item, array $ctx ) {
		$out = '';
		foreach ( isset( $item['buttons'] ) ? $item['buttons'] : array() as $button ) {
			$label = esc_html( self::label( $button ) );
			$class = 'lbf-after-button wp-element-button';
			if ( 'print' === $button['type'] ) {
				// Without the script it could do nothing.
				$out .= '<button type="button" class="' . $class . '" data-lbf-print hidden>' . $label . '</button> ';
			} elseif ( 'again' === $button['type'] ) {
				$page = isset( $ctx['entry']['source_url'] ) ? (string) $ctx['entry']['source_url'] : '';
				$out .= '<a class="' . $class . '" data-lbf-again href="' . ( '' !== $page ? esc_url( $page ) : '?' ) . '">' . $label . '</a> ';
			} elseif ( '' !== $button['url'] ) {
				$out .= '<a class="' . $class . '" href="' . esc_url( self::filled( $button['url'], $ctx ) ) . '">' . $label . '</a> ';
			}
		}
		return $out ? '<p class="lbf-after-buttons">' . $out . '</p>' : '';
	}

	/** An address whose query, never its host or path, may hold answers. */
	public static function filled( $url, array $ctx ) {
		$split = explode( '?', $url, 2 );
		return isset( $split[1] ) ? $split[0] . '?' . Merge_Tags::replace( $split[1], $ctx, 'url' ) : $url;
	}

	private static function summary( array $item, array $ctx ) {
		$list = '';
		foreach ( empty( $item['summary'] ) ? array() : Merge_Tags::rows( $ctx['doc'], $ctx['entry'], array( 'skip' => array( 'password', 'hidden' ) ) ) as $row ) {
			$list .= '<dt>' . Merge_Tags::safe( $row['label'] ) . '</dt><dd>' . ( empty( $row['table'] ) ? nl2br( Merge_Tags::safe( $row['text'] ) ) : \Liberonda\Forms\Repeater\View::html( $row['table'] ) ) . '</dd>';
		}
		return $list ? '<div class="lbf-after-summary"><h3 class="lbf-after-title">' . esc_html__( 'Your answers', 'liberonda-forms' ) . '</h3><dl>' . $list . '</dl></div>' : '';
	}

	/**
	 * The whole screen.
	 *
	 * @param string $message HTML of the owner's message, tags filled in.
	 * @param array  $item    Confirmation, or an empty array.
	 * @param array  $ctx     { doc, entry, lang }.
	 * @param string $go      Address that opens by itself after the seconds of the confirmation.
	 * @return string The message alone when nothing was added.
	 */
	public static function html( $message, array $item, array $ctx, $go = '' ) {
		$doc   = $ctx['doc'];
		$entry = $ctx['entry'];
		$said  = isset( $item['message'] ) ? $item['message'] : '';
		$more  = '';
		foreach ( array(
			'download' => array( Downloads::class, 'screen' ),
			'pdf'      => array( Pdf::class, 'screen' ),
			'calendar' => array( Calendar::class, 'screen' ),
		) as $name => $draw ) {
			// Where the owner put the links in the message, they are not written twice.
			if ( ! empty( $doc['settings'][ $name ]['enabled'] ) && ( false === strpos( $said, '{' . $name ) || ( 'download' === $name && 'none' !== $doc['settings']['download']['wait'] ) ) ) {
				$more .= call_user_func( $draw, $doc, $entry );
			}
		}
		$more .= self::summary( $item, $ctx ) . self::buttons( $item, $ctx );
		$flags = '';
		foreach ( array( 'keep', 'still', 'confetti' ) as $name ) {
			$flags .= empty( $item[ $name ] ) ? '' : ' data-lbf-' . $name . '="1"';
		}
		if ( '' !== $go ) {
			$flags .= ' data-lbf-go="' . esc_url( $go ) . '" data-lbf-delay="' . (int) $item['delay'] . '"';
			/* translators: %s: number of seconds. */
			$more  .= '<p class="lbf-after-go"><span data-lbf-count="' . esc_attr__( 'The next page opens in %s seconds.', 'liberonda-forms' ) . '"></span> <a href="' . esc_url( $go ) . '">' . esc_html__( 'Go on now', 'liberonda-forms' ) . '</a> <button type="button" class="lbf-after-stay" data-lbf-stay hidden>' . esc_html__( 'Stay here', 'liberonda-forms' ) . '</button></p>';
		}
		return '' === $more . $flags ? $message : '<div class="lbf-after"' . $flags . '>' . $message . $more . '</div>';
	}

	/** Whether the page of a form needs the script. */
	public static function needs_script( array $doc ) {
		foreach ( $doc['confirmations'] as $item ) {
			if ( $item['buttons'] || $item['keep'] || $item['still'] || $item['confetti'] || ( $item['delay'] && 'message' !== $item['type'] ) ) {
				return true;
			}
		}
		return false;
	}

	/** An entry nobody sent, for previews: each field with a likely answer. */
	public static function sample( array $doc, $lang ) {
		return array(
			'id'         => 128,
			'form_id'    => 0,
			'user_id'    => 0,
			'status'     => 'new',
			'sample'     => true,
			'lang'       => $lang,
			'data'       => Mail_Sample::entry( $doc, 0, $lang )['data'],
			'source_url' => '',
			'created_at' => current_time( 'mysql', true ),
			'updated_at' => current_time( 'mysql', true ),
		);
	}

	/** What each confirmation looks like, for the preview of the editor. */
	public static function preview( array $doc, array $item, $lang ) {
		$ctx     = array(
			'doc'   => $doc,
			'entry' => self::sample( $doc, $lang ),
			'lang'  => $lang,
		);
		$message = Merge_Tags::html( $item['message'], array( 'screen' => true ) + $ctx );
		if ( 'message' === $item['type'] ) {
			return self::html( $message, $item, $ctx );
		}
		return $item['delay'] ? self::html( $message, array( 'keep' => false ) + $item, $ctx ) : '';
	}
}
