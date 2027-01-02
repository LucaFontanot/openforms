<?php
/**
 * What is wrong with a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Problems of a document for the editor. Errors stop publishing.
 */
class Form_Check {

	/** The words of the warning about a language that is not complete. */
	public static function missing_translations( $count, $lang ) {
		/* translators: 1: number of texts, 2: language code. */
		return sprintf( __( '%1$d texts have no translation in %2$s.', 'liberonda-forms' ), $count, Languages::name( $lang ) );
	}

	/**
	 * Every problem of a document.
	 *
	 * @param array $doc Clean document.
	 * @return array[] level (error, warning or advice), code, message, field; missing_tag also has where,
	 *                 missing_option where and value.
	 */
	public static function issues( array $doc ) {
		$issues = array();
		$add    = static function ( $level, $code, $message, $field = '' ) use ( &$issues ) {
			$issues[ $code . $field . $message ] = compact( 'level', 'code', 'message', 'field' );
		};
		$fields = array_values( $doc['fields'] );
		$keys   = array_column( $fields, 'key' );
		$inputs = 0;
		// With the fields in the rows of a group; they are seen only from inside it.
		$all    = Repeater\Rows::flat( $fields );
		$owners = Repeater\Rows::owners( $fields );
		$named  = array_map( array( Fields::class, 'called' ), array_column( $all, null, 'key' ) );
		foreach ( $all as $field ) {
			$type    = Fields::get( $field['type'] );
			$inputs += $type && $type->is_input() ? 1 : 0;
			if ( ! $type ) {
				/* translators: %s: field label. */
				$add( 'warning', 'unknown_type', sprintf( __( 'The field "%s" needs a plugin that is not active. Visitors do not see it.', 'liberonda-forms' ), Fields::called( $field ) ), $field['key'] );
			} elseif ( ! empty( $field['left_over'] ) ) {
				/* translators: 1: field label, 2: name of a kind of field. */
				$add( 'warning', 'type_taken', sprintf( __( 'The field "%1$s" was made by another plugin. Liberonda Forms now has a kind of field with the same name, "%2$s", and uses its own: look at its settings and try the form. What the other plugin had set is kept. When all is well, put a new field in its place and this note goes away.', 'liberonda-forms' ), Fields::called( $field ), $type->name() ), $field['key'] );
			}
		}
		$decides = array_flip( Abilities_Kept::decides( $doc ) );
		foreach ( $fields as $field ) {
			$preset = in_array( 'set', array_column( $field['logic'], 'action' ), true ) || ( '' !== $field['default'] && array() !== $field['default'] );
			if ( $preset && isset( $decides[ $field['key'] ] ) ) {
				/* translators: %s: field label. */
				$add( 'warning', 'preset_recipient', sprintf( __( 'The field "%s" chooses who gets an e-mail or where the visitor goes, and has a value set in advance or by a rule. Check that it is what you want.', 'liberonda-forms' ), Fields::called( $field ) ), $field['key'] );
			}
		}
		foreach ( $all as $field ) {
			foreach ( self::unlinked( $field ) as $issue ) {
				$issues[ 'consent_no_link' . $field['key'] . $issue['message'] ] = $issue + array(
					'code'  => 'consent_no_link',
					'field' => $field['key'],
				);
			}
		}
		foreach ( Calculations::issues( $doc ) as $issue ) {
			$issues[ $issue['code'] . $issue['field'] . $issue['message'] ] = $issue;
		}
		$sensitive = Abilities_Guard::sensitive_keys( array( $doc ) );
		$read      = Abilities_Kept::ruled( array_column( $doc['confirmations'], 'when' ) );
		$level     = Repeater\Rows::level( $doc );
		foreach ( $all as $field ) {
			if ( ! in_array( $field['key'], $sensitive, true ) ) {
				$read = array_merge( $read, Abilities_Kept::reads( $level, $field['key'] ) );
			}
		}
		// How many rows there are tells nothing of a sensitive answer in them.
		$sensitive = array_values( array_diff( $sensitive, array_diff( $owners, array_column( wp_list_filter( $fields, array( 'sensitive' => true ) ), 'key' ) ) ) );
		foreach ( array_intersect( $sensitive, $read ) as $key ) {
			/* translators: %s: field label. */
			$add( 'warning', 'reads_sensitive', sprintf( __( 'Rules read the field "%s", which is sensitive: what they show or fill tells something about the answer.', 'liberonda-forms' ), $named[ $key ] ), $key );
		}
		$copy  = $doc['settings']['copy'];
		$first = array_search( 'email', array_column( $fields, 'type' ), true );
		if ( 'off' !== $copy['mode'] && '' === $copy['email_field'] && false !== $first ) {
			$key = $fields[ $first ]['key'];
			/* translators: %s: field label. */
			$add( 'warning', 'copy_field', sprintf( __( 'The copy to the sender goes to the first e-mail field that is filled in, now "%s". Choose the field in the settings of the copy.', 'liberonda-forms' ), $named[ $key ] ), $key );
		}
		After\Forms_Note::issues( $doc, $add );
		Services\Feeds::issues( $doc, $add );
		Restrictions::issues( $doc, $add );
		if ( class_exists( Display::class ) ) {
			Display::issues( $doc, $add );
		}
		Drafts::issues( $doc, $add );
		Payments\Advice::issues( $doc, $add );
		Repeater\Check::issues( $doc, $add );
		if ( ! $inputs ) {
			$add( 'error', 'no_input', __( 'Add at least one field that people can fill in.', 'liberonda-forms' ) );
		}

		$missing = static function ( $group, $field ) use ( &$missing, $keys, $named, $owners, $add ) {
			foreach ( empty( $group['rules'] ) ? array() : $group['rules'] as $rule ) {
				if ( isset( $rule['rules'] ) ) {
					$missing( $rule, $field );
				} elseif ( Schema::TOO_DEEP === $rule['field'] ) {
					/* translators: %d: number of levels. */
					$add( 'error', 'too_deep', sprintf( __( 'A condition has more than %d levels of groups.', 'liberonda-forms' ), Schema::MAX_DEPTH ), $field );
				} elseif ( '' === (string) $rule['field'] ) {
					/* translators: %s: field label. */
					$message = '' !== (string) $field ? sprintf( __( 'A rule of the field "%s" is not finished: choose the field it looks at.', 'liberonda-forms' ), isset( $named[ $field ] ) ? $named[ $field ] : $field ) : __( 'A condition of an e-mail or a message is not finished: choose the field it looks at.', 'liberonda-forms' );
					$add( 'error', 'missing_field', $message, $field );
				} elseif ( isset( $owners[ $rule['field'] ] ) && ( ! isset( $owners[ $field ] ) || $owners[ $field ] !== $owners[ $rule['field'] ] ) ) {
					/* translators: 1: field label, 2: label of a group of fields. */
					$add( 'error', 'missing_field', sprintf( __( 'A condition uses "%1$s", which has an answer in each row of "%2$s". Only the fields of the same row can look at it; from outside, use the number of rows.', 'liberonda-forms' ), $named[ $rule['field'] ], $named[ $owners[ $rule['field'] ] ] ), $field );
				} elseif ( ! in_array( $rule['field'], $keys, true ) && ! isset( $owners[ $rule['field'] ] ) ) {
					/* translators: %s: field key. */
					$add( 'error', 'missing_field', sprintf( __( 'A condition uses the field "%s", which does not exist.', 'liberonda-forms' ), $rule['field'] ), $field );
				}
			}
		};
		$offered = self::offered( $all );
		foreach ( self::conditions( $doc ) as $place ) {
			list( $where, $field, $group ) = $place;
			$missing( $group, $field );
			foreach ( self::unknown( $group, $offered ) as $pair ) {
				list( $choice, $value ) = $pair;
				/* translators: 1: a value, 2: field label. */
				$message = sprintf( __( 'A condition compares with "%1$s", which is not a choice of "%2$s".', 'liberonda-forms' ), $value, isset( $named[ $choice ] ) ? $named[ $choice ] : $choice );

				$issues[ 'missing_option' . $where . $choice . ' ' . $value ] = array(
					'level'   => 'warning',
					'code'    => 'missing_option',
					'message' => $message,
					'field'   => $choice,
					'value'   => $value,
					'where'   => $where,
				);
			}
		}
		foreach ( self::taken( $fields ) as $issue ) {
			$issues[ 'reserved_parameter' . $issue['field'] ] = $issue;
		}
		foreach ( $all as $field ) {
			$type = Fields::get( $field['type'] );
			foreach ( $type && method_exists( $type, 'problems' ) ? $type->problems( $field ) : array() as $setting => $message ) {
				$issues[ 'bad_number' . $field['key'] . $setting ] = array(
					'level'   => 'error',
					'code'    => 'bad_number',
					'message' => $message,
					'field'   => $field['key'],
					'setting' => $setting,
				);
			}
			$values = array_column( $field['options'], 'value' );
			if ( count( array_unique( $values ) ) < count( $values ) ) {
				/* translators: %s: field label. */
				$add( 'error', 'duplicate_option', sprintf( __( 'The field "%s" has two options with the same value.', 'liberonda-forms' ), Fields::called( $field ) ), $field['key'] );
			}
		}
		$numbers = array(
			'limit.entries'          => __( 'Stop after this many entries', 'liberonda-forms' ),
			'privacy.retention_days' => __( 'Delete entries after this many days', 'liberonda-forms' ),
			'copy.days'              => __( 'Days the link works', 'liberonda-forms' ),
		);
		foreach ( $numbers as $setting => $label ) {
			list( $group, $key ) = explode( '.', $setting );
			$value               = isset( $doc['settings'][ $group ][ $key ] ) ? $doc['settings'][ $group ][ $key ] : 0;
			if ( null === Cleaner::whole( $value ) ) {
				$issues[ 'bad_number' . $setting ] = array(
					'level'   => 'error',
					'code'    => 'bad_number',
					/* translators: 1: name of a setting, 2: what it holds. */
					'message' => sprintf( __( '"%2$s" in "%1$s" cannot be read as a whole number. Write digits only, like 1000.', 'liberonda-forms' ), $label, $value ),
					'field'   => '',
					'setting' => $setting,
					'where'   => 'settings',
				);
			}
		}
		foreach ( self::circular( $all ) as $key ) {
			/* translators: %s: field label. */
			$add( 'error', 'circular', sprintf( __( 'Whether "%s" is visible depends on itself.', 'liberonda-forms' ), $named[ $key ] ), $key );
		}

		foreach ( $doc['languages'] as $lang ) {
			$count = count( Schema::missing( $doc, $lang ) );
			if ( $count ) {
				$add( 'warning', 'missing_translations', self::missing_translations( $count, $lang ) );
			}
		}
		if ( ! array_filter( array_column( $doc['notifications'], 'enabled' ) ) ) {
			$add( 'warning', 'no_notification', __( 'No e-mail tells you about new answers.', 'liberonda-forms' ) );
		}
		foreach ( $doc['notifications'] as $item ) {
			if ( $item['enabled'] && ! $item['to'] && ! array_filter( array_column( $item['routes'], 'to' ) ) ) {
				/* translators: %s: name of the e-mail. */
				$add( 'warning', 'no_recipient', sprintf( __( 'The e-mail "%s" has no recipient.', 'liberonda-forms' ), $item['name'] ) );
			}
		}
		foreach ( self::tags( $doc ) as $where => $used ) {
			foreach ( array_diff( array_unique( $used ), $keys ) as $key ) {
				/* translators: %s: field key. */
				$message = sprintf( __( 'A placeholder or setting uses the field "%s", which does not exist.', 'liberonda-forms' ), $key );

				$issues[ 'missing_tag' . $where . $key ] = array(
					'level'   => 'warning',
					'code'    => 'missing_tag',
					'message' => $message,
					'field'   => '',
					'where'   => $where,
				);
			}
		}
		return array_values( $issues );
	}

	/**
	 * Links of a consent that lead nowhere: visitors would read plain words.
	 *
	 * @param array $field Field.
	 * @return array[] level, message, and url where the page is chosen.
	 */
	private static function unlinked( array $field ) {
		$type = $field['type'];
		if ( 'privacy' !== $type && 'terms' !== $type ) {
			return array();
		}
		// Without a text of its own the box says the standard sentence, which has its link.
		$asks = static function ( $target ) use ( $field, $type ) {
			return '' === (string) $field['label'] ? $target === $type : false !== strpos( $field['label'], '](' . $target . ')' );
		};
		$out  = array();
		if ( $asks( 'privacy' ) && empty( $field['privacy_url'] ) && '' === get_privacy_policy_url() ) {
			// The form works: what is missing is a page of the site.
			$out[] = array(
				'level'   => 'advice',
				/* translators: %s: field label. */
				'message' => sprintf( __( '"%s" can link to your privacy policy: choose the page of the site that holds it, or make one. Until then visitors read the words without a link.', 'liberonda-forms' ), Fields::called( $field ) ),
			) + ( current_user_can( 'manage_privacy_options' ) ? array( 'url' => admin_url( 'options-privacy.php' ) ) : array() );
		}
		if ( $asks( 'terms' ) && empty( $field['terms_url'] ) ) {
			$out[] = array(
				'level'   => 'warning',
				/* translators: %s: field label. */
				'message' => sprintf( __( 'The field "%s" links to the terms, but has no address for them, so visitors get no link.', 'liberonda-forms' ), Fields::called( $field ) ),
			);
		}
		return $out;
	}

	/**
	 * Start values asked under a name that WordPress reads itself: the address would open another
	 * page, or none.
	 *
	 * @param array $fields Fields.
	 * @return array[] Issues.
	 */
	private static function taken( array $fields ) {
		global $wp;
		// Those of the running site, its post types, taxonomies and plugins included.
		$reserved = (array) apply_filters( 'query_vars', $wp ? $wp->public_query_vars : array() );
		$out      = array();
		foreach ( $fields as $field ) {
			$name = isset( $field['prefill'] ) ? (string) $field['prefill'] : '';
			// The plugin's own parameters begin with liberonda_forms_.
			if ( '' === $name || ( ! in_array( $name, $reserved, true ) && 0 !== strpos( $name, 'liberonda_forms_' ) ) ) {
				continue;
			}
			$out[] = array(
				'level'   => 'error',
				'code'    => 'reserved_parameter',
				/* translators: 1: field label, 2: name of a parameter of the address, 3: another name. */
				'message' => sprintf( __( 'The field "%1$s": WordPress reads "%2$s" in the address itself, so the page would not open. Choose another name, such as "%3$s".', 'liberonda-forms' ), Fields::called( $field ), $name, 'your_' . $name ),
				'field'   => $field['key'],
				'setting' => 'hidden' === $field['type'] ? 'param' : 'prefill',
			);
		}
		return $out;
	}

	/**
	 * Every condition of a document.
	 *
	 * @param array $doc Clean document.
	 * @return array[] Each with the place, the field it belongs to or '', and the group.
	 */
	private static function conditions( array $doc ) {
		$out = array();
		// The condition of a page is the logic of its field.
		foreach ( Repeater\Rows::flat( $doc['fields'] ) as $field ) {
			foreach ( array_merge( $field['logic'], $field['options'] ) as $item ) {
				$out[] = array( 'field.' . $field['key'], $field['key'], $item['when'] );
			}
		}
		foreach ( $doc['notifications'] as $item ) {
			foreach ( array_merge( array( $item ), $item['routes'] ) as $rule ) {
				$out[] = array( 'notification.' . $item['id'], '', $rule['when'] );
			}
		}
		foreach ( $doc['confirmations'] as $item ) {
			$out[] = array( 'confirmation.' . $item['id'], '', $item['when'] );
		}
		if ( ! empty( $doc['settings']['payment']['enabled'] ) ) {
			$out[] = array( 'settings.payment', '', $doc['settings']['payment']['when'] );
		}
		foreach ( $doc['integrations'] as $id => $item ) {
			foreach ( isset( $item['feeds'] ) ? $item['feeds'] : array() as $feed ) {
				$out[] = array( 'integration.' . $id, '', $feed['when'] );
			}
		}
		return $out;
	}

	/**
	 * What can be answered in the fields that have a closed list of answers.
	 *
	 * @param array $fields Fields.
	 * @return array Key => values as keys, in the form they are compared.
	 */
	private static function offered( array $fields ) {
		$out = array();
		foreach ( $fields as $field ) {
			$type = Fields::get( $field['type'] );
			if ( 'yesno' === $field['type'] ) {
				$values = array( '1', '0' );
			} elseif ( 'country' === $field['type'] ) {
				$values = ! empty( $field['countries'] ) ? (array) $field['countries'] : array_keys( Countries::all( get_locale() ) );
			} elseif ( $type && $type->has_options() && empty( $field['other'] ) ) {
				$values = array_column( $type instanceof Fields\Choice ? Fields\Choice::choices( $field ) : $field['options'], 'value' );
			} else {
				continue;
			}
			$out[ $field['key'] ] = array_fill_keys( array_map( array( self::class, 'compared' ), $values ), true );
		}
		return $out;
	}

	/**
	 * The values of a group that nobody can answer. Only comparisons with a whole answer count:
	 * "contains", "empty" and the like do not name a choice.
	 *
	 * @param mixed $group   Group.
	 * @param array $offered See offered().
	 * @return array[] Each with field key and value.
	 */
	private static function unknown( $group, array $offered ) {
		$out = array();
		foreach ( empty( $group['rules'] ) ? array() : $group['rules'] as $rule ) {
			if ( isset( $rule['rules'] ) ) {
				$out = array_merge( $out, self::unknown( $rule, $offered ) );
				continue;
			}
			if ( ! isset( $offered[ $rule['field'] ] ) || ! empty( $rule['part'] ) || ! in_array( $rule['op'], array( 'is', 'not', 'in', 'not_in' ), true ) ) {
				continue;
			}
			foreach ( (array) $rule['value'] as $value ) {
				$compared = self::compared( $value );
				if ( '' !== $compared && ! isset( $offered[ $rule['field'] ][ $compared ] ) ) {
					$out[] = array( $rule['field'], (string) $value );
				}
			}
		}
		return $out;
	}

	/**
	 * A value as Logic compares it: without outer spaces, in lower case.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function compared( $value ) {
		return Letters::lower( trim( (string) $value ) );
	}

	/**
	 * The field keys named by placeholders and by settings that point to a field.
	 *
	 * @param array $doc Clean document.
	 * @return array Place => keys.
	 */
	private static function tags( array $doc ) {
		$texts  = array();
		$named  = array();
		$groups = array();
		foreach ( Repeater\Rows::owners( $doc['fields'] ) as $inner => $group ) {
			$groups[ $group ][] = $inner;
		}
		foreach ( $doc['notifications'] as $item ) {
			$where           = 'notification.' . $item['id'];
			$texts[ $where ] = array_merge(
				Mail_Design::words( $item ),
				$item['to'],
				$item['cc'],
				$item['bcc'],
				array_column( $item['routes'], 'to' )
			);
			if ( '' !== $item['reply_to'] ) {
				$named[ $where ][] = $item['reply_to'];
			}
			$named[ $where ] = array_merge( isset( $named[ $where ] ) ? $named[ $where ] : array(), Mail_Design::keys( $item ) );
		}
		foreach ( $doc['confirmations'] as $item ) {
			$shown = array( 'message' => 'message', 'url' => 'url' );
			if ( isset( $shown[ $item['type'] ] ) ) {
				$texts[ 'confirmation.' . $item['id'] ] = array( $item[ $shown[ $item['type'] ] ] );
			}
			$named[ 'confirmation.' . $item['id'] ] = $item['pass'];
		}
		$limits = Restrictions\Group::of( $doc );
		foreach ( array_merge( array( $limits['person'], $limits['age'], $limits['emails'] ), $limits['places'] ) as $item ) {
			if ( '' !== $item['field'] ) {
				$named['settings.limits'][] = $item['field'];
			}
		}
		foreach ( After\Parts::words( $doc ) as $name => $list ) {
			$texts[ 'settings.' . $name ] = $list;
		}
		foreach ( $doc['integrations'] as $id => $item ) {
			foreach ( ! empty( $item['enabled'] ) && isset( $item['feeds'] ) ? $item['feeds'] : array() as $feed ) {
				if ( $feed['enabled'] ) {
					$sent  = array( $feed['values'], array_column( $feed['custom'], 'value' ) );
					$where = 'integration.' . $id;
					array_walk_recursive(
						$sent,
						static function ( $value ) use ( &$texts, $where ) {
							if ( is_string( $value ) ) {
								$texts[ $where ][] = $value;
							}
						}
					);
				}
			}
		}
		// A translation may hold other placeholders than its original.
		foreach ( $doc['translations'] as $map ) {
			foreach ( $map as $path => $text ) {
				$parts = explode( '.', $path );
				$where = isset( $parts[1] ) ? $parts[0] . '.' . $parts[1] : '';
				if ( isset( $texts[ $where ] ) ) {
					$texts[ $where ][] = $text;
				}
			}
		}
		if ( ! empty( $doc['settings']['copy']['email_field'] ) ) {
			$named['settings.copy'][] = $doc['settings']['copy']['email_field'];
		}
		if ( ! empty( $doc['settings']['optin']['enabled'] ) && '' !== $doc['settings']['optin']['field'] ) {
			$named['settings.optin'][] = $doc['settings']['optin']['field'];
		}
		if ( ! empty( $doc['settings']['payment']['enabled'] ) && '' !== $doc['settings']['payment']['email_field'] ) {
			$named['settings.payment'][] = $doc['settings']['payment']['email_field'];
		}
		foreach ( $texts as $where => $list ) {
			preg_match_all( '/\{field:([a-z0-9_]+)(?:\.([a-z0-9_.]+))?\}/', implode( "\n", $list ), $found, PREG_SET_ORDER );
			foreach ( $found as $tag ) {
				$named[ $where ][] = $tag[1];
				// {field:people.2.name}: the field in the rows must be there too.
				$part = isset( $tag[2] ) ? (string) preg_replace( '/^\d+(?:\.|$)/', '', $tag[2] ) : '';
				$part = explode( '.', $part )[0];
				if ( isset( $groups[ $tag[1] ] ) && '' !== $part && 'count' !== $part && ! in_array( $part, $groups[ $tag[1] ], true ) ) {
					$named[ $where ][] = $tag[1] . '.' . $part;
				}
			}
			$named += array( $where => array() );
		}
		return $named;
	}

	/**
	 * Fields whose visibility depends on itself.
	 *
	 * @param array $fields Fields.
	 * @return string[] Keys.
	 */
	private static function circular( array $fields ) {
		$parents = Logic::parents( $fields );
		$graph   = array();
		$collect = static function ( $group, $key ) use ( &$collect, &$graph ) {
			foreach ( empty( $group['rules'] ) ? array() : $group['rules'] as $rule ) {
				if ( isset( $rule['rules'] ) ) {
					$collect( $rule, $key );
				} else {
					$graph[ $key ][ $rule['field'] ] = true;
				}
			}
		};
		foreach ( $fields as $i => $field ) {
			$graph[ $field['key'] ] = array_fill_keys( $parents[ $i ], true );
			foreach ( $field['logic'] as $item ) {
				if ( 'show' === $item['action'] || 'hide' === $item['action'] ) {
					$collect( $item['when'], $field['key'] );
				}
			}
		}
		$circular = array();
		foreach ( array_keys( $graph ) as $start ) {
			$seen  = array();
			$queue = array_keys( $graph[ $start ] );
			while ( $queue ) {
				$key = array_pop( $queue );
				if ( (string) $key === (string) $start ) {
					$circular[] = (string) $start;
					break;
				}
				if ( isset( $graph[ $key ] ) && ! isset( $seen[ $key ] ) ) {
					$seen[ $key ] = true;
					$queue        = array_merge( $queue, array_keys( $graph[ $key ] ) );
				}
			}
		}
		return $circular;
	}
}
