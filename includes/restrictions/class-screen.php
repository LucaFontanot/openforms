<?php
/**
 * What a visitor reads when the form is closed to them.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Restrictions;

use Liberonda\Forms\Forms;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Merge_Tags;
use Liberonda\Forms\Renderer;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * One message, one button and an optional other form for each reason. It stands outside the form
 * element of the page, because the password box is a form of its own.
 *
 * @internal
 */
class Screen {

	/** Forms being shown in place of another: two that name each other must not go round for ever. */
	private static $inside = array();

	/**
	 * Why the form is closed for somebody, every rule included.
	 *
	 * @param int   $id  Form.
	 * @param array $doc Document.
	 * @param array $who As in Rules::look().
	 * @return array reason and at.
	 */
	public static function state( $id, array $doc, array $who ): array {
		$group = Group::of( $doc );
		$now   = Clock::now();
		$open  = Forms::availability( $id, $doc );
		if ( $open['open'] ) {
			return Rules::look( $id, $group, $who, $now );
		}
		$from = 'early' === $open['reason'] ? Clock::moment( $doc['settings']['limit']['from'] ) : 0;

		return array(
			'reason' => $open['reason'],
			'at'     => $from ? Clock::opening( $group['hours'], $from ) : 0,
		);
	}

	/**
	 * When an open form closes by itself: the last day, or the end of the hours. 0 when it does not.
	 *
	 * @param array $doc Document.
	 */
	public static function closes( array $doc ): int {
		$until = isset( $doc['settings']['limit']['until'] ) ? (string) $doc['settings']['limit']['until'] : '';
		$last  = Clock::moment( $until, true );
		// "Until 18:00" lasts to the end of that minute.
		$last  = $last && strlen( $until ) > 10 ? $last + MINUTE_IN_SECONDS : $last;
		$hours = Clock::hours( Group::of( $doc )['hours'], Clock::now() );
		$times = array_filter( array( $last, $hours['open'] ? $hours['until'] : 0 ) );

		return $times ? min( $times ) : 0;
	}

	/**
	 * The message of a reason as the owner wrote it, or ours. HTML of the owner, not escaped.
	 *
	 * @param array  $doc    Document in the language of the visitor.
	 * @param string $reason Reason.
	 * @param int    $at     When it changes, 0 when that is not known or is said elsewhere.
	 */
	public static function message( array $doc, $reason, $at = 0 ): string {
		$group = Group::of( $doc );
		$own   = isset( $group[ $reason . '_message' ] ) ? $group[ $reason . '_message' ] : '';
		if ( '' === $own && in_array( $reason, array( 'early', 'late', 'full', 'closed' ), true ) ) {
			$own = isset( $doc['settings']['limit']['message'] ) ? (string) $doc['settings']['limit']['message'] : '';
		}
		if ( '' !== $own ) {
			return $own;
		}
		$text = self::ours( $reason, $group );
		if ( $at && in_array( $reason, array( 'early', 'hours', 'period', 'person' ), true ) ) {
			/* translators: %s: date and time. */
			$text .= ' ' . sprintf( 'person' === $reason ? __( 'You can send it again on %s.', 'liberonda-forms' ) : __( 'It opens on %s.', 'liberonda-forms' ), Clock::say( $at ) );
		}

		return esc_html( $text );
	}

	private static function ours( $reason, array $group ): string {
		switch ( $reason ) {
			case 'early':
				return __( 'This form is not open yet.', 'liberonda-forms' );
			case 'late':
				return __( 'The time to send this form has passed.', 'liberonda-forms' );
			case 'full':
				return __( 'All places are taken.', 'liberonda-forms' );
			case 'hours':
				return __( 'This form is closed now.', 'liberonda-forms' );
			case 'period':
				return __( 'This form has received all the messages it can take for now.', 'liberonda-forms' );
			case 'login':
				return __( 'Log in to fill in this form.', 'liberonda-forms' );
			case 'role':
				return 'out' === $group['access']['who'] ? __( 'This form is for people who have no account yet.', 'liberonda-forms' ) : __( 'This form is not for your account.', 'liberonda-forms' );
			case 'person':
				return __( 'You have already sent this form.', 'liberonda-forms' );
			case 'country':
				return __( 'This form is not open to your country.', 'liberonda-forms' );
			case 'password':
				return __( 'This form needs a password.', 'liberonda-forms' );
			case 'age':
				return self::ages( $group['age'] );
			case 'email':
				return __( 'This e-mail address cannot be used here. Write another one.', 'liberonda-forms' );
			case 'places':
				return __( 'This choice is full. Choose another one.', 'liberonda-forms' );
			case 'waiting':
				return __( 'There is no free place now, so you are on the waiting list. We will write to you if a place becomes free.', 'liberonda-forms' );
		}

		return __( 'This form is closed.', 'liberonda-forms' );
	}

	private static function ages( array $age ): string {
		if ( $age['min'] && $age['max'] ) {
			/* translators: 1: lowest age, 2: highest age. */
			return sprintf( __( 'This form is for people from %1$d to %2$d years of age.', 'liberonda-forms' ), $age['min'], $age['max'] );
		}
		if ( $age['max'] ) {
			/* translators: %d: highest age. */
			return sprintf( __( 'This form is for people of %d years of age or younger.', 'liberonda-forms' ), $age['max'] );
		}
		/* translators: %d: lowest age. */
		return sprintf( __( 'This form is for people of %d years of age or older.', 'liberonda-forms' ), $age['min'] );
	}

	/** The same as plain text, for an error and for the answer to the script. */
	public static function plain( array $doc, $reason, $at = 0 ): string {
		$text = Merge_Tags::plain( self::message( $doc, $reason, $at ) );
		// A refusal without words would be read as a yes.
		return '' !== $text ? $text : self::ours( $reason, Group::of( $doc ) );
	}

	/**
	 * Message, countdown and button of a reason.
	 *
	 * @param int    $id     Form.
	 * @param array  $doc    Document in the language of the visitor.
	 * @param string $reason Reason.
	 * @param int    $at     When it changes, or 0.
	 * @param int    $page   Post the form stands on, to come back to after the login.
	 */
	public static function words( $id, array $doc, $reason, $at, $page = 0 ): string {
		$group = Group::of( $doc );
		$runs  = $at && $group['countdown']['opens'] && in_array( $reason, array( 'early', 'hours', 'period' ), true );
		$html  = '<div class="lbf-notice">' . wp_kses_post( wpautop( self::message( $doc, $reason, $runs ? 0 : $at ) ) ) . '</div>';
		if ( $runs ) {
			/* translators: %s: date and time. */
			$html .= self::countdown( $at, __( 'Opens on %s', 'liberonda-forms' ), __( 'Opens in %s', 'liberonda-forms' ) );
		}

		return $html . self::button( $id, $group, $reason, $page );
	}

	/**
	 * A date that the script turns into the time that is left.
	 *
	 * @param int    $at   Unix time.
	 * @param string $date Text with %s for the date.
	 * @param string $left Text with %s for the time left.
	 */
	public static function countdown( $at, $date, $left ): string {
		return '<p class="lbf-countdown" role="timer" data-lbf-until="' . (int) $at . '" data-lbf-left="' . esc_attr( $left ) . '">' . esc_html( sprintf( $date, Clock::say( $at ) ) ) . '</p>';
	}

	private static function button( $id, array $group, $reason, $page ): string {
		$link = isset( $group['links'][ $reason ] ) ? $group['links'][ $reason ] : array( 'to' => 'none' );
		$text = isset( $group[ $reason . '_button' ] ) ? $group[ $reason . '_button' ] : '';
		$url  = 'url' === $link['to'] ? $link['url'] : '';
		if ( '' === $url && 'login' === $reason && 'form' !== $link['to'] ) {
			$back = $page && 'publish' === get_post_status( $page ) ? (string) get_permalink( $page ) : '';
			$url  = wp_login_url( '' !== $back ? $back : home_url( '/' ) );
			$text = '' !== $text ? $text : __( 'Log in', 'liberonda-forms' );
		}
		if ( '' === $url ) {
			return '';
		}

		return '<p class="lbf-limits-link"><a class="lbf-limits-button wp-element-button wp-block-button__link" href="' . esc_url( $url, array( 'http', 'https', 'mailto', 'tel' ) ) . '">' . esc_html( '' !== $text ? $text : __( 'Continue', 'liberonda-forms' ) ) . '</a></p>';
	}

	/**
	 * What takes the place of a form.
	 *
	 * @param array $form As built by the renderer: id, doc, dom, lang.
	 * @return string|null Null when the form is open to this person.
	 */
	public static function replace( array $form ) {
		$id    = (int) $form['id'];
		$doc   = $form['doc'];
		$page  = is_singular() ? (int) get_queried_object_id() : 0;
		$state = self::state( $id, $doc, self::visitor() );
		$lock  = Group::of( $doc )['password'];
		if ( '' === $state['reason'] ) {
			if ( ! $lock['enabled'] || '' !== Password::given( $id, $lock['hash'] ) ) {
				return null;
			}
			return self::box( $form, 'password', 0, self::words( $id, $doc, 'password', 0 ) . self::ask( $form ), $page );
		}

		return self::box( $form, $state['reason'], $state['at'], self::words( $id, $doc, $state['reason'], $state['at'], $page ) . self::other( $id, $doc, $state['reason'] ), $page );
	}

	/** Who looks at the page that is being made. */
	private static function visitor(): array {
		return array(
			'user_id' => get_current_user_id(),
			'ip'      => Counter::client_ip(),
		);
	}

	private static function box( array $form, $reason, $at, $inner, $page ): string {
		$data = array(
			'id'     => (int) $form['id'],
			'rest'   => rest_url( 'liberonda-forms/v1/' ),
			'lang'   => $form['lang'],
			'page'   => $page,
			'reason' => $reason,
		);

		// The address of a form that was sent or asked for a password ends at this box.
		return '<div class="lbf-limits" id="' . esc_attr( $form['dom'] ) . '-lbf-messages" tabindex="-1" data-lbf-limits="' . esc_attr( wp_json_encode( $data ) ) . '">' . $inner . '</div>';
	}

	/** The box for the password. */
	private static function ask( array $form ): string {
		$id   = (int) $form['id'];
		$dom  = esc_attr( $form['dom'] );
		$said = array(
			'wrong' => __( 'This is not the right password. Try again.', 'liberonda-forms' ),
			'wait'  => __( 'Too many attempts. Wait some minutes and try again.', 'liberonda-forms' ),
		);
		$said = isset( $said[ Password::said( $id ) ] ) ? $said[ Password::said( $id ) ] : '';

		return '<form class="lbf-password-ask" method="post" action="#' . $dom . '-lbf-messages">'
			. '<input type="hidden" name="liberonda_forms_word_form" value="' . $id . '">'
			. '<label class="lbf-label" for="' . $dom . '-word">' . esc_html__( 'Password', 'liberonda-forms' ) . '</label>'
			. '<span class="lbf-password-row"><input class="lbf-input" type="password" id="' . $dom . '-word" name="liberonda_forms_word" required autocomplete="current-password"' . ( '' === $said ? '' : ' aria-invalid="true" aria-describedby="' . $dom . '-word-error"' ) . '>'
			. '<button type="submit" class="lbf-submit wp-element-button wp-block-button__link">' . esc_html__( 'Open the form', 'liberonda-forms' ) . '</button></span>'
			. ( '' === $said ? '' : '<p class="lbf-error" role="alert" id="' . $dom . '-word-error">' . esc_html( $said ) . '</p>' )
			. '</form>';
	}

	/** Another form in place of this one. */
	private static function other( $id, array $doc, $reason ): string {
		$links = Group::of( $doc )['links'];
		$other = isset( $links[ $reason ] ) && 'form' === $links[ $reason ]['to'] ? (int) $links[ $reason ]['form'] : 0;
		if ( ! $other || $other === $id || isset( self::$inside[ $other ] ) ) {
			return '';
		}
		self::$inside[ $id ] = true;
		try {
			return Renderer::form( $other );
		} finally {
			unset( self::$inside[ $id ] );
		}
	}

	/**
	 * The countdown above an open form, '' when there is none.
	 *
	 * @param array $form As built by the renderer.
	 */
	public static function above( array $form ): string {
		$at = $form['preview'] || ! Group::of( $form['doc'] )['countdown']['closes'] ? 0 : self::closes( $form['doc'] );
		/* translators: %s: date and time. */
		return $at > Clock::now() ? self::countdown( $at, __( 'Closes on %s', 'liberonda-forms' ), __( 'Closes in %s', 'liberonda-forms' ) ) : '';
	}

	/**
	 * Runs in the language of a visitor.
	 *
	 * @param array    $doc  Document.
	 * @param string   $lang Language asked for, untrusted.
	 * @param callable $run  Gets the document in that language.
	 * @return mixed
	 */
	public static function in( array $doc, $lang, callable $run ) {
		$lang = Languages::pick( $doc, is_string( $lang ) && preg_match( '/^[A-Za-z_-]{2,20}$/D', $lang ) ? $lang : Languages::current() );
		return Languages::in(
			$lang,
			static function () use ( $doc, $lang, $run ) {
				return $run( Schema::localize( $doc, $lang ) );
			}
		);
	}
}
