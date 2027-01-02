<?php
/**
 * What the script of a form needs to know, and nothing more.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Fields\Choice;
use Liberonda\Forms\Fields\Date;
use Liberonda\Forms\Fields\Number;

defined( 'ABSPATH' ) || exit;

/**
 * Printed in the page, so it never holds e-mails to the owner, recipients or anything
 * about the anti-bot.
 */
class Page_Data {

	/**
	 * Data of one copy of a form.
	 *
	 * @param array $form As built by the renderer.
	 * @param bool  $done The form was sent and only its confirmation shows.
	 * @return array
	 */
	public static function build( array $form, $done = false ) {
		$doc  = $form['doc'];
		$data = array(
			'id'   => $form['id'],
			'rest' => rest_url( 'liberonda-forms/v1/' ),
			'lang' => $form['lang'],
		);
		if ( $done ) {
			return $data + array(
				'done'  => true,
				'texts' => array( 'ui' => self::ui() ),
			);
		}

		$logic   = array();
		$options = array();
		$fields  = array();
		$texts   = array();
		$moving  = false;
		$counted = false;
		$words   = array();
		$inside  = array();
		$dated   = false;
		$owners  = Repeater\Rows::owners( $doc['fields'] );
		$parents = array_combine( array_column( $doc['fields'], 'key' ), Logic::parents( $doc['fields'] ) );
		foreach ( Repeater\Rows::flat( $doc['fields'] ) as $field ) {
			$key = $field['key'];
			if ( $field['logic'] ) {
				$logic[ $key ] = $field['logic'];
			}
			foreach ( empty( $field['choices_from'] ) ? $field['options'] : array() as $option ) {
				if ( ! empty( $option['when'] ) ) {
					// Every option is listed: those without a rule are always offered.
					foreach ( $field['options'] as $one ) {
						$options[ $key ][] = array( (string) $one['value'], $one['when'] );
					}
					break;
				}
			}
			$item = array(
				'key'      => $key,
				'type'     => $field['type'],
				'required' => (bool) $field['required'],
				'page'     => '',
				'section'  => '',
			);
			foreach ( isset( $parents[ $key ] ) ? $parents[ $key ] : array() as $parent ) {
				$item[ 'page' === $form['fields'][ $parent ]['type'] ? 'page' : 'section' ] = $parent;
			}
			$type = Fields::get( $field['type'] );
			if ( $type && $type->prefillable() && ! $field['sensitive'] && ! empty( $field['prefill'] ) ) {
				$item['prefill'] = $field['prefill'];
			}
			$start = Start_Values::client( $field, array( 'title' => $doc['title'] ) );
			if ( $start ) {
				$item['start'] = $start;
				$dated         = $dated || false !== strpos( implode( $start ), '{date:' );
			}
			if ( $type && $type->is_input() ) {
				$label = $field['label'];
				$label = preg_replace( '/\[([^\[\]]+)\]\([^()\s]+\)/', '$1', '' !== $label ? $label : $type->name() );
				list( $messages, $check ) = self::checks( $type, $field, $form['lang'] );
				list( $messages, $check ) = self::moving( $field, $messages, $check );
				$more                     = $type->client( $field, $form['lang'] );
				$check                    = ( isset( $more['data'] ) ? $more['data'] : array() ) + $check;
				$messages                += isset( $more['messages'] ) ? $more['messages'] : array();
				$words                   += isset( $more['words'] ) ? $more['words'] : array();
				$moving                   = $moving || isset( $check['relative'] );
				$texts[ $key ]            = array( 'label' => $label ) + $messages;
				$item                    += $check;
				if ( $type->silent( $field ) && 'hidden' !== $field['type'] ) {
					$item['silent'] = true;
				}
				$counted                  = $counted || Assets::counted( $type, $field );
			} elseif ( 'page' === $field['type'] || 'section' === $field['type'] ) {
				$item['required'] = false;
			}
			if ( isset( $owners[ $key ] ) ) {
				$inside[ $owners[ $key ] ][] = $item;
			} else {
				$fields[] = $item;
			}
		}
		// What the rows of a group are made of.
		foreach ( $fields as $i => $item ) {
			if ( 'repeater' === $item['type'] ) {
				$fields[ $i ]['fields'] = isset( $inside[ $item['key'] ] ) ? $inside[ $item['key'] ] : array();
			}
		}

		$pages = array();
		foreach ( $form['pages'] as $n => $page ) {
			$pages[] = array(
				'key'   => $page['key'],
				'title' => Renderer::page_title( $page, $n + 1 ),
			);
		}

		list( $decimal, $group ) = class_exists( Number::class ) ? Number::separators( $form['lang'] ) : array( '.', ',' );

		$data += array(
			'logic'   => (object) $logic,
			'options' => (object) $options,
			'fields'  => $fields,
			'pages'   => $pages,
			'texts'   => array(
				'fields' => (object) $texts,
				'ui'     => self::ui(),
			),
			'number'  => array( $decimal, $group ),
			'mark'    => (bool) $doc['settings']['required_mark'],
		);
		if ( $counted ) {
			$data['texts']['ui'] += array(
				/* translators: %s: number of characters. */
				'left' => __( 'Characters left: %s', 'liberonda-forms' ),
				/* translators: %s: number of characters. */
				'over' => __( 'Characters too many: %s', 'liberonda-forms' ),
			);
		}
		$data['texts']['ui'] += $words;
		$calc = Calculations::page_data( $doc, $form['lang'] );
		if ( $calc ) {
			$data['calc'] = $calc;
		}
		$pay = Payments\Bill::page_data( $doc, $form['lang'] );
		if ( $pay ) {
			$data['pay'] = $pay;
		}
		if ( $moving || $calc || $dated || isset( $words['weekStart'] ) ) {
			// Whose day "today" is.
			$data['zone'] = wp_timezone_string();
			// And how this site writes a date, for the message that names the day.
			$data['date'] = self::date_words();
		}
		if ( $form['preview'] ) {
			// Only those who manage forms ever see a preview, so their own messages may travel with it.
			$data['preview']       = true;
			$data['me']            = (object) Start_Values::of_user( $doc, get_current_user_id() );
			$data['confirmations'] = array();
			foreach ( $doc['confirmations'] as $item ) {
				$data['confirmations'][] = array(
					'when' => $item['when'],
					'html' => After\Screen::preview( $doc, $item, $form['lang'] ),
				);
			}
		}
		$limits = Restrictions::page_data( $form );
		if ( $limits ) {
			$data['limits'] = $limits;
		}
		if ( ! $form['preview'] && class_exists( Stats::class ) && Stats::on( $doc ) ) {
			$data['stats'] = true;
		}
		$challenge = Assets::url( 'challenge' );
		if ( $challenge ) {
			$data['challenge'] = $challenge;
		}
		return $data + Drafts::page_data( $form );
	}

	/**
	 * The error messages of a field, for those who translate them.
	 *
	 * @return array Code => different texts it can have, one for each box.
	 */
	public static function messages( $type, array $field, $lang ): array {
		list( $messages ) = self::checks( $type, $field, $lang );
		$parts            = isset( $messages['parts'] ) ? $messages['parts'] : array();
		unset( $messages['parts'] );
		$out = array();
		foreach ( $messages as $code => $text ) {
			$out[ $code ] = array_values( array_unique( 'required' === $code && $parts ? $parts : array( $text ) ) );
		}
		return $out;
	}

	/**
	 * The messages the server would give, and the limits they talk about. The type is asked with
	 * values that are wrong on purpose, so both sides say the same words, the owner's included.
	 */
	private static function checks( $type, array $field, $lang ) {
		$messages = array();
		$check    = array();
		$ctx      = array(
			'lang'     => $lang,
			'required' => true,
			'options'  => null,
			'values'   => array(),
			'confirm'  => null,
		);
		$probe    = static function ( $value, array $with = array() ) use ( $type, $field, $ctx, &$messages ) {
			try {
				$found = $type->validate( $value, $field, $with + $ctx );
			} catch ( \Throwable $e ) {
				return;
			}
			foreach ( (array) $found as $code => $text ) {
				$split = explode( ':', (string) $code, 2 );
				$code  = isset( $split[1] ) ? $split[1] : $split[0];
				if ( isset( $split[1] ) && 'required' === $code ) {
					$messages['parts'][ $split[0] ] = $text;
				}
				if ( ! isset( $messages[ $code ] ) ) {
					$messages[ $code ] = $text;
				}
			}
		};

		$probe( $type->parse( null, $field ) );
		if ( 'address' === $field['type'] ) {
			// With a country the other parts say what they miss.
			$country = ! empty( $field['country'] ) ? $field['country'] : 'IT';
			$probe( $type->parse( array( 'country' => $country ), $field ) );
			// One where all four are required, unless the field has its own.
			$probe( $type->parse( array( 'country' => 'US' ), $field ) );
		}

		switch ( $field['type'] ) {
			case 'email':
				$probe( '!' );
				$check['confirm'] = ! empty( $field['confirm'] );
				$probe( 'a@example.com', array( 'confirm' => 'b@example.com' ) );
				break;
			case 'url':
			case 'username':
				$probe( '!' );
				break;
			case 'time':
				$probe( '!' );
				$check += array_filter(
					array(
						'min' => isset( $field['min'] ) ? (string) $field['min'] : '',
						'max' => isset( $field['max'] ) ? (string) $field['max'] : '',
					),
					'strlen'
				);
				if ( isset( $check['min'] ) && '00:00' < $check['min'] ) {
					$probe( '00:00' );
				}
				if ( isset( $check['max'] ) && '23:59' > $check['max'] ) {
					$probe( '23:59' );
				}
				break;
			case 'date':
			case 'daterange':
				$daterange = 'daterange' === $field['type'];
				$wrap      = static function ( $date ) use ( $daterange ) {
					return $daterange ? array(
						'from' => $date,
						'to'   => $date,
					) : $date;
				};
				$probe( $wrap( 'x' ) );
				$probe( $wrap( '0001-01-01' ) );
				$probe( $wrap( '9999-12-31' ) );
				if ( $daterange ) {
					$probe(
						array(
							'from' => '2000-01-02',
							'to'   => '2000-01-01',
						)
					);
				}
				break;
			case 'mask':
				$check['mask'] = isset( $field['mask'] ) ? (string) $field['mask'] : '';
				$probe( "\x01" );
				break;
			case 'number':
			case 'currency':
				// A setting that cannot be read, "1.000" say, is no limit here as on the server.
				$check['decimals'] = $type->number_setting( $field, 'decimals', $type->defaults()['decimals'] );
				$probe( '!x' );
				$probe( '1.' . str_repeat( '1', $check['decimals'] + 1 ) );
				foreach ( array(
					'min' => -1,
					'max' => 1,
				) as $limit => $step ) {
					$number = $type->number_setting( $field, $limit );
					if ( null !== $number ) {
						$check[ $limit ] = (string) $number;
						$probe( (string) ( floor( $number ) + $step * 2 ) );
					}
				}
				break;
			case 'password':
				$check['minlength'] = $type->number_setting( $field, 'minlength', 8 );
				$check['confirm']   = ! empty( $field['confirm'] );
				$probe( 'x', array( 'confirm' => 'x' ) );
				$probe( str_repeat( 'x', max( 1, $check['minlength'] ) ), array( 'confirm' => '' ) );
				break;
			default:
				foreach ( array( 'minlength', 'maxlength' ) as $limit ) {
					$check[ $limit ] = $type->number_setting( $field, $limit, 0 );
				}
				if ( isset( $check['minlength'] ) && $check['minlength'] > 1 ) {
					$probe( 'x' );
				}
				if ( isset( $check['maxlength'] ) && $check['maxlength'] < 20000 ) {
					$probe( str_repeat( 'x', $check['maxlength'] + 1 ) );
				}
				$picks = $type instanceof Choice ? array_values( array_diff( wp_list_pluck( Choice::choices( $field ), 'value' ), array( Choice::NONE ) ) ) : wp_list_pluck( $field['options'], 'value' );
				$least = $type->number_setting( $field, 'min_choices', 0 );
				$most  = $type->number_setting( $field, 'max_choices', 0 );
				if ( $least > 1 && $picks ) {
					$check['min_choices'] = $least;
					$probe( array_slice( $picks, 0, 1 ) );
				}
				if ( $most && count( $picks ) > $most ) {
					$check['max_choices'] = $most;
					$probe( $picks );
				}
		}
		// The owner's texts of errors that no wrong value above brings out travel too.
		$messages += array_intersect_key( (array) $field['errors'], $type->error_codes() );
		return array( $messages, array_filter( $check ) );
	}

	/**
	 * Limits such as "today" or "+30 days" are counted by the browser when the page is used, as a
	 * cached page may be days old: the rule travels, and the date leaves the message.
	 */
	private static function moving( array $field, array $messages, array $check ) {
		if ( ! class_exists( Date::class ) || ! in_array( $field['type'], array( 'date', 'daterange' ), true ) ) {
			return array( $messages, $check );
		}
		foreach ( array( 'min', 'max' ) as $limit ) {
			$rule = isset( $field[ $limit ] ) ? (string) $field[ $limit ] : '';
			if ( '' === $rule || Date::is_date( $rule ) ) {
				continue;
			}
			$check['relative'][ $limit ] = $rule;
			if ( isset( $messages[ $limit ] ) ) {
				$messages[ $limit ] = str_replace( Date::show( Date::resolve( $rule ) ), '{date}', $messages[ $limit ] );
			}
		}
		return array( $messages, $check );
	}

	/** The date format of the site and the names it takes, in the language of the form. */
	private static function date_words() {
		global $wp_locale;
		$format = (string) get_option( 'date_format', 'Y-m-d' );
		$months = array();
		$short  = array();
		for ( $n = 1; $n <= 12; $n++ ) {
			$name = $wp_locale->get_month( $n );
			// Next to a day number some languages change the month's ending, as wp_date() does.
			if ( preg_match( '/[dj]\.? F|F [dj]/', $format ) ) {
				$name = substr( wp_maybe_decline_date( '15 ' . $name, 'j F' ), 3 );
			}
			$months[] = $name;
			$short[]  = $wp_locale->get_month_abbrev( $wp_locale->get_month( $n ) );
		}
		$days       = array();
		$days_short = array();
		for ( $n = 0; $n <= 6; $n++ ) {
			$days[]       = $wp_locale->get_weekday( $n );
			$days_short[] = $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $n ) );
		}
		return array( $format, $months, $short, $days, $days_short );
	}

	/** Words the script says by itself. */
	private static function ui() {
		return array(
			'check'   => __( 'Please check the fields marked below.', 'liberonda-forms' ),
			/* translators: 1: page number, 2: number of pages, 3: page title. */
			'step'    => __( 'Step %1$s of %2$s: %3$s', 'liberonda-forms' ),
			/* translators: 1: page number, 2: number of pages. */
			'stepOf'  => __( 'Step %1$s of %2$s', 'liberonda-forms' ),
			'sending' => __( 'Sending…', 'liberonda-forms' ),
			'network' => __( 'Your message was not sent. Check the connection and try again: what you wrote is still here.', 'liberonda-forms' ),
			'thanks'  => __( 'Thank you. Your message was sent.', 'liberonda-forms' ),
			'copy'    => __( 'Send me a copy', 'liberonda-forms' ),
			'preview' => __( 'This is a preview. Nothing you send is saved.', 'liberonda-forms' ),
			'yes'     => __( 'Yes', 'liberonda-forms' ),
			'fill'    => __( 'Fill in this field.', 'liberonda-forms' ),
		);
	}
}
