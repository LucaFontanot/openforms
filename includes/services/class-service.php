<?php
/**
 * Base of the services that receive the messages of a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

defined( 'ABSPATH' ) || exit;

/**
 * A service says what it can do and which values that takes. The panel draws the form, the
 * engine fills in the answers, and send() makes the request.
 *
 * A value (one item of an action's "fields") has:
 *   name, label, type
 *     text, area    a text with tags such as {field:email}
 *     pick          one of a live list ("source") or of "choices"
 *     many          several of a live list
 *     tags          a text with tags; what stands between commas is one item each
 *     flag          on or off
 *   required, help, default
 *   guess    what the panel fills in: email, first, last, name, phone, company, message, all...
 *   needs    names of the values the live list depends on
 *
 * An action can name a "more" source: further fields of the service, mapped one by one.
 *
 * @internal
 */
abstract class Service extends Connection {

	/**
	 * What it can do.
	 *
	 * @return array Id => { label, fields, more }.
	 */
	abstract public function actions(): array;

	/**
	 * Do it.
	 *
	 * @return true|string|\WP_Error As Api\Integration::run().
	 */
	abstract public function send( Delivery $d );

	/**
	 * A live list.
	 *
	 * @param string $source Name used in actions().
	 * @param array  $values Values chosen so far, for lists that depend on them.
	 * @return array[]|\WP_Error { value, label, required }.
	 */
	public function choices( $source, array $values ) {
		return array();
	}

	/** Site-wide sentence for the privacy policy; empty for services inside this site. */
	public function outside(): bool {
		return true;
	}

	/** One action, the first when there is none of this name. */
	public function action( $id ) {
		$all = $this->actions();
		return isset( $all[ $id ] ) ? $all[ $id ] : reset( $all );
	}

	/** Items of a list as choices. */
	protected static function options( $items, $value, $label, $skip = null ) {
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		$out = array();
		foreach ( (array) $items as $item ) {
			if ( is_array( $item ) && isset( $item[ $value ] ) && ( ! $skip || ! $skip( $item ) ) ) {
				$out[] = array(
					'value' => (string) $item[ $value ],
					'label' => isset( $item[ $label ] ) && is_scalar( $item[ $label ] ) && '' !== (string) $item[ $label ] ? (string) $item[ $label ] : (string) $item[ $value ],
				);
			}
		}
		return $out;
	}

	/** Those items of a list that have everything asked for: a service may leave things out. */
	protected static function rows( $list, ...$needs ) {
		if ( is_wp_error( $list ) ) {
			return $list;
		}
		$out = array();
		foreach ( is_array( $list ) ? $list : array() as $key => $item ) {
			foreach ( $needs as $need ) {
				if ( ! is_array( $item ) || ! isset( $item[ $need ] ) ) {
					continue 2;
				}
			}
			$out[ $key ] = $item;
		}
		return $out;
	}

	/** An answer without what it should bring: may be better the next time. */
	protected static function incomplete() {
		return new \WP_Error( 'liberonda_forms_service_down', __( 'The service gave an answer in which something is missing. Nothing was sent; it is tried again later.', 'liberonda-forms' ), array( 'retry' => true ) );
	}

	/** A list inside an answer. */
	protected static function at( $data, $path ) {
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		foreach ( explode( '.', $path ) as $key ) {
			if ( ! is_array( $data ) || ! isset( $data[ $key ] ) ) {
				return array();
			}
			$data = $data[ $key ];
		}
		return $data;
	}

	/** Name of the account, or the error. */
	protected static function account( $data, ...$paths ) {
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		foreach ( $paths as $path ) {
			$name = self::at( $data, $path );
			if ( is_scalar( $name ) && '' !== (string) $name ) {
				return (string) $name;
			}
		}
		return '';
	}

	/** For services that do not say whose key it is: how many lists it shows. */
	protected static function counted( $items ) {
		/* translators: %d: number of lists. */
		return is_wp_error( $items ) ? $items : sprintf( _n( '%d list found', '%d lists found', count( $items ), 'liberonda-forms' ), count( $items ) );
	}

	/** True, or the error. */
	protected static function done( $answer, $text = true ) {
		return is_wp_error( $answer ) ? $answer : $text;
	}

	/** Any value. */
	protected static function value( $name, $label, $type = 'text', array $more = array() ) {
		return array(
			'name'  => $name,
			'label' => $label,
			'type'  => $type,
		) + $more;
	}

	protected static function email() {
		return self::value( 'email', __( 'E-mail address', 'liberonda-forms' ), 'text', array( 'required' => true, 'guess' => 'email' ) );
	}

	protected static function first() {
		return self::value( 'first', __( 'First name', 'liberonda-forms' ), 'text', array( 'guess' => 'first' ) );
	}

	protected static function last( array $more = array() ) {
		return $more + self::value( 'last', __( 'Last name', 'liberonda-forms' ), 'text', array( 'guess' => 'last' ) );
	}

	protected static function whole_name() {
		return self::value( 'name', __( 'Name', 'liberonda-forms' ), 'text', array( 'guess' => 'name' ) );
	}

	protected static function phone( array $more = array() ) {
		return $more + self::value( 'phone', __( 'Phone number', 'liberonda-forms' ), 'text', array( 'guess' => 'phone' ) );
	}

	protected static function company() {
		return self::value( 'company', __( 'Company', 'liberonda-forms' ), 'text', array( 'guess' => 'company' ) );
	}

	protected static function pick( $name, $label, $source, array $more = array() ) {
		return self::value( $name, $label, 'pick', array( 'source' => $source ) + $more );
	}

	protected static function mailing_list( array $more = array() ) {
		return $more + self::pick( 'list', __( 'List', 'liberonda-forms' ), 'lists', array( 'required' => true ) );
	}

	protected static function tag_names( $source = '' ) {
		return self::value( 'tags', __( 'Tags', 'liberonda-forms' ), 'tags', array( 'help' => __( 'Separated by commas.', 'liberonda-forms' ) ) + ( $source ? array( 'source' => $source ) : array() ) );
	}

	protected static function flag( $name, $label, array $more = array() ) {
		return self::value( $name, $label, 'flag', $more );
	}

	protected static function double_opt_in() {
		return self::flag( 'double', __( 'Ask the person to confirm by e-mail (double opt-in)', 'liberonda-forms' ), array( 'default' => true ) );
	}

	/** A text that says everything about the message. */
	protected static function message( $label = '', array $more = array() ) {
		return self::value( 'message', '' !== $label ? $label : __( 'Message', 'liberonda-forms' ), 'area', $more + array( 'default' => "{form:title}\n\n{all_fields}", 'required' => true ) );
	}

	protected static function subject( $label = '' ) {
		return self::value( 'subject', '' !== $label ? $label : __( 'Title', 'liberonda-forms' ), 'text', array( 'default' => '{form:title} #{entry:id}', 'required' => true ) );
	}
}
