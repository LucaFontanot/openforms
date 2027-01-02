<?php
/**
 * What may be wrong with the limits of a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Restrictions;

use Liberonda\Forms\Fields;
use Liberonda\Forms\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Part of the form check.
 *
 * @internal
 */
class Checks {

	/**
	 * Adds the issues.
	 *
	 * @param array    $doc Clean document.
	 * @param callable $add Gets level, code, message, field.
	 */
	public static function issues( array $doc, callable $add ) {
		$group = Group::of( $doc );
		if ( $group['hours']['enabled'] && ! Clock::opening( $group['hours'], Clock::now() ) ) {
			$add( 'warning', 'limits_never', __( 'The opening hours have no open hour in the next year, so nobody can send the form.', 'liberonda-forms' ) );
		}
		if ( $group['password']['enabled'] && '' === $group['password']['hash'] ) {
			$add( 'error', 'limits_password', __( 'The form asks for a password, but none is set. Write one, or switch the password off.', 'liberonda-forms' ) );
		}
		if ( 'roles' === $group['access']['who'] && ! $group['access']['roles'] ) {
			$add( 'warning', 'limits_roles', __( 'The form is open to some roles only, and no role is chosen: nobody can send it.', 'liberonda-forms' ) );
		}
		if ( 'none' !== $group['emails']['mode'] && ! $group['emails']['list'] ) {
			$add( 'warning', 'limits_emails', __( 'The list of e-mail addresses to accept or refuse is empty, so every address is accepted.', 'liberonda-forms' ) );
		}
		if ( 'none' !== $group['countries']['mode'] && ! has_filter( 'liberonda_forms_visitor_country' ) ) {
			$add( 'warning', 'limits_countries', __( 'The form is limited to some countries, but nothing on this site tells where a visitor is from: everybody can send it.', 'liberonda-forms' ) );
		}
		self::fields( $doc, $group, $add );
		self::places( $doc, $group, $add );
		self::links( $group, $add );
	}

	/** The fields that the rules read. */
	private static function fields( array $doc, array $group, callable $add ) {
		$fields = array_column( $doc['fields'], null, 'key' );
		if ( 'field' === $group['person']['by'] ) {
			$key = $group['person']['field'];
			if ( '' === $key ) {
				$add( 'warning', 'limits_person', __( 'The form counts the messages of each person by a field, and no field is chosen.', 'liberonda-forms' ) );
			} elseif ( isset( $fields[ $key ] ) && empty( $fields[ $key ]['required'] ) ) {
				/* translators: %s: field label. */
				$add( 'warning', 'limits_person', sprintf( __( 'The field "%s" tells one person from another, but it can be left empty. Make it required.', 'liberonda-forms' ), Fields::called( $fields[ $key ] ) ), $key );
			}
		}
		$age = $group['age'];
		if ( ! $age['min'] && ! $age['max'] ) {
			return;
		}
		if ( '' === $age['field'] ) {
			$add( 'warning', 'limits_age', __( 'The form has a limit of age, and no field for the date of birth is chosen.', 'liberonda-forms' ) );
		} elseif ( $age['max'] && $age['min'] > $age['max'] ) {
			$add( 'warning', 'limits_age', __( 'The lowest age is above the highest one: nobody can send the form.', 'liberonda-forms' ), $age['field'] );
		} elseif ( isset( $fields[ $age['field'] ] ) ) {
			if ( 'date' !== $fields[ $age['field'] ]['type'] ) {
				/* translators: %s: field label. */
				$add( 'warning', 'limits_age', sprintf( __( 'The age is read from the field "%s", which is not a date.', 'liberonda-forms' ), Fields::called( $fields[ $age['field'] ] ) ), $age['field'] );
			} elseif ( empty( $fields[ $age['field'] ]['required'] ) ) {
				/* translators: %s: field label. */
				$add( 'warning', 'limits_age', sprintf( __( 'The age is read from the field "%s", but it can be left empty. Make it required.', 'liberonda-forms' ), Fields::called( $fields[ $age['field'] ] ) ), $age['field'] );
			}
		}
	}

	/** Places of the choices, and the e-mails of the waiting list. */
	private static function places( array $doc, array $group, callable $add ) {
		$list   = false;
		$fields = array_column( $doc['fields'], null, 'key' );
		foreach ( $group['places'] as $item ) {
			if ( ! $item['options'] || ! isset( $fields[ $item['field'] ] ) ) {
				continue;
			}
			$field = $fields[ $item['field'] ];
			if ( ! Fields::get( $field['type'] ) instanceof Fields\Choice ) {
				/* translators: %s: field label. */
				$add( 'warning', 'limits_places', sprintf( __( 'The field "%s" has places, but it is not a field with choices any more.', 'liberonda-forms' ), Fields::called( $field ) ), $item['field'] );
				continue;
			}
			$list  = $list || 'off' !== $item['waiting'];
			$known = array_map( 'strval', array_column( Fields\Choice::choices( $field ), 'value' ) );
			foreach ( array_diff( array_map( 'strval', array_column( $item['options'], 'value' ) ), $known ) as $value ) {
				/* translators: 1: a choice, 2: field label. */
				$add( 'warning', 'limits_places', sprintf( __( 'Places are set for the choice "%1$s", which the field "%2$s" does not have.', 'liberonda-forms' ), $value, Fields::called( $field ) ), $item['field'] );
			}
		}
		$moments = array();
		foreach ( $doc['notifications'] as $item ) {
			if ( ! empty( $item['enabled'] ) && isset( $item['event'] ) ) {
				$moments[ $item['event'] ] = true;
			}
		}
		if ( $list && ! isset( $moments['placed'] ) ) {
			$add( 'advice', 'limits_waiting', __( 'The form has a waiting list. Add an e-mail that leaves when somebody gets a place, or they will not know.', 'liberonda-forms' ) );
		}
		if ( ! $list && ( isset( $moments['waiting'] ) || isset( $moments['placed'] ) ) ) {
			$add( 'warning', 'limits_waiting', __( 'An e-mail leaves for the waiting list, but the form has none: it is never sent.', 'liberonda-forms' ) );
		}
	}

	/** Buttons that lead nowhere. */
	private static function links( array $group, callable $add ) {
		foreach ( $group['links'] as $link ) {
			if ( 'url' === $link['to'] && '' === $link['url'] ) {
				$add( 'warning', 'limits_link', __( 'A button of the messages for a closed form has no address.', 'liberonda-forms' ) );
			}
			if ( 'form' === $link['to'] && ( ! $link['form'] || ! Forms::published( $link['form'] ) ) ) {
				$add( 'warning', 'limits_link', __( 'The form to show in place of this one is not chosen or not published.', 'liberonda-forms' ) );
			}
		}
	}
}
