<?php
/**
 * Receiving a form, on both roads.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Spam\Counter;
use Liberonda\Forms\Spam\Guard;
use Liberonda\Forms\Spam\Proof;

defined( 'ABSPATH' ) || exit;

/**
 * The published form decides everything; the request only brings answers.
 * The entry is stored before anything else happens to it.
 */
class Submission {

	const TOKEN_TTL = 2 * DAY_IN_SECONDS;
	/** Older page tokens count as none; a spent one is remembered as long. */
	const TOKEN_AGE = 30 * DAY_IN_SECONDS;
	const DONE_TTL  = HOUR_IN_SECONDS;

	private static $status = 200;

	/** Add hooks. */
	public static function init() {
		add_action( 'template_redirect', array( self::class, 'handle_post' ), 1 );
	}

	/** HTTP status that goes with the last answer of process(). */
	public static function http_status() {
		return self::$status;
	}

	/** The signed token the script asks for after the page has loaded. */
	public static function token( $form_id ) {
		return Settings::sign(
			'token',
			array(
				'f' => (int) $form_id,
				't' => time(),
				'n' => wp_generate_password( 20, false ),
			),
			self::TOKEN_TTL
		);
	}

	/** apply_filters() for which a failing callback changes nothing. */
	public static function filtered( $name, $value, ...$args ) {
		try {
			return apply_filters( $name, $value, ...$args ); // phpcs:ignore WordPress.NamingConventions -- every name starts with liberonda_forms_.
		} catch ( \Throwable $e ) {
			self::log( $e );
			return $value;
		}
	}

	/** What is known about the request. */
	public static function meta( $js, array $post ) {
		$source = '';
		$page   = isset( $post['liberonda_forms_source'] ) && is_scalar( $post['liberonda_forms_source'] ) ? absint( $post['liberonda_forms_source'] ) : 0;
		if ( $page && 'publish' === get_post_status( $page ) ) {
			$source = (string) get_permalink( $page );
		}
		if ( ! $source ) {
			$referer = wp_get_raw_referer();
			if ( $referer && wp_parse_url( $referer, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
				$source = remove_query_arg( array( 'liberonda_forms_done', 'liberonda_forms_receipt' ), $referer );
			}
		}
		$server = function ( $name ) {
			return isset( $_SERVER[ $name ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) ) : '';
		};
		return array(
			'js'         => (bool) $js,
			'ip'         => Counter::client_ip(),
			'user_agent' => Entries::cut( $server( 'HTTP_USER_AGENT' ), 255 ),
			'source_url' => Entries::cut( Schema::text( esc_url_raw( $source ) ), 500 ),
			// Cached pages have no nonce, so the browser has to say that the request is of this site.
			'user_id'    => After\Origin::own() ? get_current_user_id() : 0,
		);
	}

	/** Handle a form posted by the browser itself. */
	public static function handle_post() {
		Submission_Page::handle_post();
	}

	/** What happened to a form posted without JavaScript, for the page to show; null when nothing did. */
	public static function result( $form_id ) {
		return Submission_Page::result( $form_id );
	}

	private static function error( $message, $status ) {
		self::$status = $status;
		return array(
			'status'  => 'error',
			'message' => $message,
		);
	}

	/** An answer that may be given once was given before. */
	private static function taken( array $errors, array $values, array $secrets, array $meta ) {
		self::$status = 422;
		$result       = array(
			'status'  => 'invalid',
			'message' => __( 'Please check the fields marked below.', 'liberonda-forms' ),
			'errors'  => $errors,
		);
		return $meta['js'] ? $result : $result + array( 'values' => array_diff_key( $values, $secrets ) );
	}

	private static function not_saved() {
		return self::error( __( 'Something went wrong and your message was not saved. Please try again.', 'liberonda-forms' ), 500 );
	}

	/**
	 * Receive one submission.
	 *
	 * @param int   $form_id Form.
	 * @param array $post    Posted fields, unslashed.
	 * @param array $meta    { js, ip, user_agent, source_url, user_id }, and source ('rest',
	 *                       'post' or 'api'). Only PHP of the site can pass these, never a request:
	 *                       trusted (no token, no double click check; hidden values are taken),
	 *                       key (trusted: the same key is the same message), skip_spam (trusted).
	 * @return array The answer: status ok, invalid, challenge or error.
	 */
	public static function process( $form_id, array $post, array $meta ) {
		self::$status = 200;
		$meta        += array(
			'js'         => false,
			'ip'         => '',
			'user_agent' => '',
			'source_url' => '',
			'user_id'    => 0,
			'source'     => empty( $meta['js'] ) ? 'post' : 'rest',
			'trusted'    => false,
			'skip_spam'  => false,
			'key'        => '',
		);
		try {
			return self::receive( (int) $form_id, $post, $meta );
		} catch ( \Throwable $e ) {
			self::log( $e );
			return self::not_saved();
		}
	}

	private static function receive( $form_id, array $post, array $meta ) {
		$doc = Forms::published( $form_id );
		if ( ! $doc ) {
			return self::error( __( 'This form is not available.', 'liberonda-forms' ), 404 );
		}
		$wanted = isset( $post['liberonda_forms_lang'] ) && is_string( $post['liberonda_forms_lang'] ) && preg_match( '/^[A-Za-z_-]{2,20}$/', $post['liberonda_forms_lang'] ) ? $post['liberonda_forms_lang'] : Languages::current();
		$lang   = Languages::pick( $doc, $wanted );
		return Languages::in(
			$lang,
			function () use ( $form_id, $doc, $lang, $post, $meta ) {
				return self::in_language( $form_id, $doc, $lang, $post, $meta );
			}
		);
	}

	private static function in_language( $form_id, array $doc, $lang, array $post, array $meta ) {
		$local = Schema::localize( $doc, $lang );
		list( $values, $errors, $secrets ) = Answers::read( $local, $post, $lang, $meta['trusted'] );
		$blank = ! $errors && Answers::blank( $local, $values + $secrets );

		if ( $errors || $blank ) {
			// A closed form is the first thing to say.
			$closed = self::closed( $form_id, $doc, $local, $values, $post, $meta );
			if ( $closed ) {
				return $closed;
			}
			self::$status = 422;
			$result       = array(
				'status'  => 'invalid',
				'message' => $blank ? __( 'Fill in at least one field.', 'liberonda-forms' ) : __( 'Please check the fields marked below.', 'liberonda-forms' ),
				'errors'  => $errors,
			);
			if ( ! $meta['js'] ) {
				// The page shows what was given again: a drawing has to be there for that.
				$lost             = Signature_Image::store( $form_id, $local, $values, false );
				$result['values'] = array_diff_key( $values, $secrets, $lost );
			}
			return $result;
		}

		// Only the fact that a password was given is kept from here on.
		$data = $values;
		foreach ( $secrets as $key => $secret ) {
			if ( isset( $data[ $key ] ) ) {
				$data[ $key ] = '' === $secret ? '' : 'set';
			}
		}

		$found = Submission_Key::find( $form_id, $doc, $post, $data, $meta );
		if ( $found['old'] ) {
			return self::repeated( $local, $found['old'], $data );
		}
		$key   = $found['key'];
		$read  = $found['token'];
		$state = $found['state'];

		$closed = self::closed( $form_id, $doc, $local, $values, $post, $meta );
		if ( $closed ) {
			return $closed;
		}

		$gone = Uploads::gone( $form_id, $doc, $data );
		if ( $gone ) {
			self::$status = 422;
			$result       = array(
				'status'  => 'invalid',
				'message' => __( 'Please check the fields marked below.', 'liberonda-forms' ),
				'errors'  => array_fill_keys( $gone, array( 'message' => __( 'This file was sent already, or waited too long. Choose it again.', 'liberonda-forms' ) ) ),
			);
			if ( ! $meta['js'] ) {
				$result['values'] = array_diff_key( $values, $secrets, array_flip( $gone ) );
			}
			return $result;
		}

		$context = array(
			'form_id'     => $form_id,
			'token'       => $read,
			'token_state' => $state,
		) + $meta;
		$doc['id'] = $form_id;
		$spam      = $meta['trusted'] && $meta['skip_spam'] ? array(
			'score'   => 0,
			'reasons' => array(),
			'action'  => 'accept',
		) : Guard::assess( $doc, $data, $post, $context );
		$local['id'] = $form_id;
		/**
		 * What becomes of a message, after the anti-bot of the plugin: for a captcha.
		 *
		 * @param array $spam score, reasons (code, points, text) and action (accept, challenge,
		 *                    quarantine). "error" stops the message and asks the visitor again.
		 * @param array $doc  Form in the language of the visitor, with its id.
		 * @param array $data Answers.
		 * @param array $ctx  post (untrusted) and meta (js, ip, user_agent, source_url, source, trusted).
		 */
		$verdict = self::filtered( 'liberonda_forms_spam_verdict', $spam, $local, $data, array( 'post' => $post, 'meta' => $meta ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$spam    = is_array( $verdict ) && isset( $verdict['score'], $verdict['reasons'], $verdict['action'] ) ? $verdict : $spam;
		if ( ! empty( $spam['error'] ) ) {
			self::$status = 422;
			$box          = isset( $post['liberonda_forms_instance'] ) && is_string( $post['liberonda_forms_instance'] ) && preg_match( '/^lbf-' . $form_id . '(-\d{1,3})?$/D', $post['liberonda_forms_instance'] ) ? $post['liberonda_forms_instance'] : 'lbf-' . $form_id;
			$result       = array(
				'status'  => 'invalid',
				'message' => __( 'Please check the fields marked below.', 'liberonda-forms' ),
				'errors'  => array(),
				'extra'   => array( $box . '-captcha' => (string) $spam['error'] ),
			);
			return $meta['js'] ? $result : $result + array( 'values' => array_diff_key( $values, $secrets ) );
		}
		$action    = $spam['action'];
		if ( 'challenge' === $action ) {
			if ( ! $meta['js'] ) {
				$action = 'quarantine';
			} elseif ( Proof::solve( $form_id, isset( $post['liberonda_forms_salt'] ) ? $post['liberonda_forms_salt'] : null, isset( $post['liberonda_forms_proof'] ) ? $post['liberonda_forms_proof'] : null ) ) {
				$action = 'accept';
			} else {
				return array( 'status' => 'challenge' ) + Proof::create( $form_id, $spam['score'] );
			}
		}

		// Drawings are opened only now, for a message that is going to be kept.
		$taken = Signature_Image::store( $form_id, $local, $data, in_array( $state, array( 'ok', 'old', 'used' ), true ), $meta['trusted'] );
		$taken = $taken ? $taken : Unique::errors( $form_id, $local, $data ) + Submission_Parts::errors( $form_id, $local, $data, $post, $meta );
		if ( $taken ) {
			return self::taken( $taken, $values, $secrets, $meta );
		}

		// Other plugins are asked once everything else is in order, so that a single-use value of
		// theirs is checked once for each message that is stored.
		$extra_context = array(
			'lang'     => $lang,
			'js'       => (bool) $meta['js'],
			'source'   => (string) $meta['source'],
			// Only what the form prints: other plugins build the ids of their boxes from it.
			'instance' => isset( $post['liberonda_forms_instance'] ) && is_string( $post['liberonda_forms_instance'] ) && preg_match( '/^lbf-' . $form_id . '(-\d{1,3})?$/D', $post['liberonda_forms_instance'] ) ? $post['liberonda_forms_instance'] : 'lbf-' . $form_id,
			'user_id'  => (int) $meta['user_id'],
		);
		// They are given the request, never a password of it.
		$request = $post;
		if ( isset( $request['liberonda_forms'] ) && is_array( $request['liberonda_forms'] ) ) {
			$request['liberonda_forms'] = array_diff_key( $request['liberonda_forms'], $secrets );
		}
		$broken = array();
		$extra  = Extras::errors( $form_id, $request, $extra_context, $broken );
		if ( $extra ) {
			self::$status = 422;
			$result       = array(
				'status'  => 'invalid',
				'message' => __( 'Please check the fields marked below.', 'liberonda-forms' ),
				'errors'  => array(),
				'extra'   => $extra,
			);
			if ( ! $meta['js'] ) {
				$result['values'] = array_diff_key( $values, $secrets );
			}
			return $result;
		}
		list( $entry_meta, $too_large ) = Extras::meta( $form_id, $request, $extra_context, $broken );
		if ( $broken ) {
			$entry_meta['liberonda_forms'] = array( 'unchecked' => $broken );
		}

		try {
			do_action( 'liberonda_forms_before_save', $data, $doc );
		} catch ( \Throwable $e ) {
			self::log( $e );
		}

		$record = array(
			'form_id'        => $form_id,
			'version'        => isset( $doc['version'] ) ? (int) $doc['version'] : 0,
			'status'         => 'quarantine' === $action ? 'quarantine' : 'new',
			'lang'           => $lang,
			'data'           => $data,
			'user_id'        => (int) $meta['user_id'],
			'source_url'     => $meta['source_url'],
			'ip'             => ! empty( $doc['settings']['privacy']['store_ip'] ) || Settings::get( 'privacy.store_ip' ) ? $meta['ip'] : '',
			'spam_score'     => $spam['score'],
			'spam_reasons'   => $spam['reasons'],
			'submission_key' => $key,
		);
		$plain  = Submission_Record::sealed( $record, $doc );
		$record = Submission_Record::filtered( $record, $doc, $secrets );

		$record['meta'] = $entry_meta;
		$plain['meta']  = $entry_meta;
		$unfiltered     = false;

		$unique  = (bool) Unique::fields( $doc );
		$limited = $unique || ! empty( $doc['settings']['limit']['entries'] ) || Submission_Parts::one_by_one( $doc );
		$lock    = 'limit' . $form_id;
		if ( $limited && ! Counter::lock( $lock, 10 ) ) {
			return self::not_saved();
		}
		try {
			$old = $key ? Entries::by_key( $key ) : null;
			if ( $old ) {
				return self::repeated( $local, $old, $data );
			}
			// The owner may have deleted the form a moment ago: an entry of it would be seen by nobody.
			if ( ! Forms::published( $form_id ) ) {
				return self::not_saved();
			}
			if ( $limited ) {
				// The place may have been taken while waiting for the lock.
				$closed = self::closed( $form_id, $doc, $local, $values, $post, $meta );
				if ( $closed ) {
					return $closed;
				}
			}
			$taken = $limited ? Unique::errors( $form_id, $local, $data ) + Submission_Parts::errors( $form_id, $local, $data, $post, $meta ) : array();
			if ( $taken ) {
				return self::taken( $taken, $values, $secrets, $meta );
			}
			$numbers        = Calculations::numbers( $form_id, $doc, $data );
			$record['data'] = array_replace( $record['data'], $numbers );
			$plain['data']  = array_replace( $plain['data'], $numbers );
			$id             = Submission_Record::create( $record, $record !== $plain );
			// What another plugin made of it cannot be saved: the message as it was received is.
			if ( ! $id && $record !== $plain && ! ( $key && Entries::by_key( $key ) ) ) {
				$record     = $plain;
				$id         = Submission_Record::create( $record );
				$unfiltered = true;
			}
			if ( $id ) {
				Submission_Parts::stored( array( 'id' => $id ) + $record, $doc, $post, $meta );
			}
		} finally {
			if ( $limited ) {
				Counter::unlock( $lock );
			}
		}
		if ( ! $id ) {
			// The other half of a double click may have won the race.
			$old = $key ? Entries::by_key( $key ) : null;
			return $old ? self::repeated( $local, $old, $data ) : self::not_saved();
		}

		// From here on the message is safe: nothing below may turn the answer into an error.
		$entry = $record + array( 'id' => $id );
		try {
			// By what was sent: a filter may have hidden a file from the entry, but not made it another's.
			Uploads::claim( array( 'data' => $data ) + $entry, $doc );
		} catch ( \Throwable $e ) {
			self::log( $e );
		}
		try {
			$entry = Entries::get( $id );
			Guard::remember( $doc, $data, $context );
			Spam\Email_Domain::later( $doc, $entry );
			// Held: delivered when the owner lets it through.
			if ( ! in_array( $entry['status'], Submission_Record::INBOX, true ) ) {
				Entries::note( $id, 'quarantined', 'event', 0 );
			}
			if ( $broken ) {
				Entries::note( $id, Extras::warning( $broken ), 'event', 0 );
				Extras::broke( $broken );
			}
			if ( $unfiltered ) {
				Entries::note( $id, __( 'What another plugin changed with liberonda_forms_entry_data could not be saved, so the entry is stored as it was received.', 'liberonda-forms' ), 'event', 0 );
			}
			if ( $too_large ) {
				Entries::note( $id, __( 'Data that another plugin wanted to keep with this entry was larger than 16 KB and was not stored.', 'liberonda-forms' ), 'event', 0 );
			}
		} catch ( \Throwable $e ) {
			self::log( $e );
		}
		try {
			$mode = isset( $doc['settings']['copy']['mode'] ) ? $doc['settings']['copy']['mode'] : 'off';
			if ( 'always' === $mode || ( 'ask' === $mode && ! empty( $post['liberonda_forms_copy'] ) ) ) {
				Copy::request( $entry, $doc, $meta['ip'] );
			}
		} catch ( \Throwable $e ) {
			self::log( $e );
		}
		if ( in_array( $entry['status'], Submission_Record::INBOX, true ) ) {
			// In memory only, for the account this form may make.
			After\Secrets::hold( $id, $secrets, ! $meta['trusted'] );
			self::deliver( $entry, $doc, false, $meta['ip'] );
			After\Secrets::drop( $id );
		}
		Submission_Parts::finished( $entry, $doc, $post, $meta );
		try {
			Mail_Cron::catch_up();
		} catch ( \Throwable $e ) {
			self::log( $e );
		}
		$out = self::answer( $local, $entry );
		// Code is told which of its values went nowhere: an unknown field, or one that is not shown.
		if ( $meta['trusted'] ) {
			$out['_ignored'] = isset( $post['liberonda_forms'] ) && is_array( $post['liberonda_forms'] ) ? array_values( array_diff( array_keys( $post['liberonda_forms'] ), array_keys( $data ) ) ) : array();
		}
		return $out;
	}

	/** Mail and hooks of an accepted entry, at once or when it leaves the quarantine. */
	public static function deliver( array $entry, array $doc, $released = false, $ip = '' ) {
		if ( Submission_Parts::waits( $entry, $doc ) ) {
			try {
				/**
				 * An accepted entry waits for a place or a payment: "liberonda_forms_entry_created" follows
				 * when that is there, or never. It may fire more than once for the same entry.
				 */
				do_action( 'liberonda_forms_entry_waits', Entries::shared( $entry ), $doc );
			} catch ( \Throwable $e ) {
				self::log( $e );
			}
			return;
		}
		try {
			Notifications::send( $entry, $doc, $ip );
		} catch ( \Throwable $e ) {
			self::log( $e );
		}
		try {
			Integrations::queue( $entry, $doc );
		} catch ( \Throwable $e ) {
			self::log( $e );
		}
		try {
			if ( $released ) {
				Copy::release( $entry, $doc );
			}
		} catch ( \Throwable $e ) {
			self::log( $e );
		}
		try {
			do_action( 'liberonda_forms_entry_created', Entries::shared( $entry ), $doc );
		} catch ( \Throwable $e ) {
			self::log( $e );
		}
	}

	private static function closed( $form_id, array $doc, array $local, array $values, array $post, array $meta ) {
		$open = Forms::availability( $form_id, $doc );
		if ( ! empty( $open['open'] ) ) {
			$refusal = Submission_Parts::refusal( $form_id, $local, $values, $post, $meta );
			return '' === $refusal ? null : self::error( $refusal, 403 );
		}
		$message = isset( $local['settings']['limit']['message'] ) ? (string) $local['settings']['limit']['message'] : '';
		return self::error( '' !== $message ? Merge_Tags::plain( $message ) : __( 'This form is closed.', 'liberonda-forms' ), 403 );
	}

	/** A message that is stored already. The files that came with this copy of it go. */
	private static function repeated( array $doc, array $old, array $data ) {
		try {
			Uploads::drop( $doc, $data, $old['data'] );
		} catch ( \Throwable $e ) {
			self::log( $e );
		}
		return self::answer( $doc, $old );
	}

	/** The same answer for an accepted entry, a quarantined one and a repeated one. */
	private static function answer( array $doc, array $entry ) {
		self::$status = 200;
		return Submission_Parts::answer( Submission_Answer::accepted( $doc, $entry ), $doc, $entry );
	}

	/** Note a failure in the debug log; visitors never see it. */
	public static function log( \Throwable $e ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'Liberonda Forms: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}
