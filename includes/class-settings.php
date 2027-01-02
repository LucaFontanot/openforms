<?php
/**
 * Site settings, secret key and signed tokens.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
class Settings {

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'delete_data' => false,
			'css'         => true,
			'design'      => array(),
			'custom_css'  => '',
			'ai'          => array(
				'enabled' => true,
				'entries' => false,
			),
			'mail'        => array(
				'from_name'  => '',
				'from_email' => '',
				'brand'      => Mail_Themes::brand_keys(),
			),
			'spam'        => array(
				'challenge'   => 30,
				'quarantine'  => 60,
				'min_seconds' => 3,
				'digest'      => 'daily',
				'learn'       => true,
			),
			'privacy'     => array(
				'retention_days' => 0,
				'store_ip'       => false,
			),
			'stats'       => array(
				'enabled'   => true,
				'keep_days' => 730,
			),
		);
	}

	/**
	 * Reads all settings, or one by its dotted path such as "spam.challenge".
	 *
	 * @param string $path Path, empty for everything.
	 * @return mixed Null when the path does not exist.
	 */
	public static function get( $path = '' ) {
		$value = self::merge( self::defaults(), (array) get_option( 'liberonda_forms_settings', array() ) );
		// The option may have been written by other code: the levels are read as the panel would save them.
		$value['spam'] = self::limits( (array) $value['spam'] );
		if ( '' === (string) $path ) {
			return $value;
		}
		foreach ( explode( '.', $path ) as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return null;
			}
			$value = $value[ $key ];
		}
		return $value;
	}

	/**
	 * Saves some settings, leaving the others as they are. The design is replaced as a whole.
	 *
	 * @param array $partial Settings to change.
	 */
	public static function save( array $partial ) {
		// An unreadable number never replaces the one that is there.
		foreach ( self::problems( $partial ) as $problem ) {
			list( $group, $key ) = explode( '.', $problem['setting'] );
			unset( $partial[ $group ][ $key ] );
		}
		if ( ! Custom_Css::allowed() ) {
			unset( $partial['custom_css'] );
		}
		update_option( 'liberonda_forms_settings', self::clean( self::merge( self::get(), $partial ), self::defaults() ) );
	}

	/**
	 * Whole numbers that cannot be read.
	 *
	 * @param array|null $values Settings to look at; those stored when null.
	 * @return array[] setting, message.
	 */
	public static function problems( $values = null ) {
		$values = null === $values ? (array) get_option( 'liberonda_forms_settings', array() ) : (array) $values;
		$labels = array(
			'privacy.retention_days' => __( 'Delete entries after this many days', 'liberonda-forms' ),
			'stats.keep_days'        => __( 'Delete the numbers after this many days', 'liberonda-forms' ),
			'spam.challenge'         => __( 'Ask for a check from this score', 'liberonda-forms' ),
			'spam.quarantine'        => __( 'Put in quarantine from this score', 'liberonda-forms' ),
			'spam.min_seconds'       => __( 'Fastest a person fills in a form, in seconds', 'liberonda-forms' ),
		);
		$out    = array();
		foreach ( $labels as $setting => $label ) {
			list( $group, $key ) = explode( '.', $setting );
			$value               = isset( $values[ $group ][ $key ] ) ? $values[ $group ][ $key ] : '';
			if ( '' !== $value && null === Cleaner::whole( $value ) ) {
				$out[] = array(
					'setting' => $setting,
					/* translators: 1: name of a setting, 2: what it holds. */
					'message' => sprintf( __( '"%2$s" in "%1$s" cannot be read as a whole number. Write digits only, like 1000.', 'liberonda-forms' ), $label, is_scalar( $value ) ? $value : '' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Adds the check of the numbers to Site Health.
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public static function health_tests( $tests ) {
		$tests['direct']['liberonda_forms_numbers'] = array(
			'label' => __( 'Liberonda Forms settings', 'liberonda-forms' ),
			'test'  => array( self::class, 'health' ),
		);
		return $tests;
	}

	/**
	 * The result of that check.
	 *
	 * @return array
	 */
	public static function health() {
		$problems = self::problems();
		return array(
			'label'       => $problems ? __( 'Some Liberonda Forms settings cannot be read', 'liberonda-forms' ) : __( 'Liberonda Forms settings can be read', 'liberonda-forms' ),
			'status'      => $problems ? 'recommended' : 'good',
			'badge'       => array(
				'label' => __( 'Liberonda Forms', 'liberonda-forms' ),
				'color' => 'blue',
			),
			'description' => '<p>' . ( $problems ? implode( '</p><p>', array_map( 'esc_html', array_column( $problems, 'message' ) ) ) : esc_html__( 'Every number is written in digits.', 'liberonda-forms' ) ) . '</p>',
			'test'        => 'liberonda_forms_numbers',
		);
	}

	/**
	 * The random key of this site, created when missing.
	 *
	 * @return string
	 */
	public static function secret() {
		$secret = get_option( 'liberonda_forms_secret' );
		if ( ! is_string( $secret ) || strlen( $secret ) < 32 ) {
			$secret = bin2hex( random_bytes( 32 ) );
			delete_option( 'liberonda_forms_secret' );
			add_option( 'liberonda_forms_secret', $secret, '', false );
		}
		return $secret;
	}

	/**
	 * Makes a URL-safe token that carries data and expires.
	 *
	 * @param string $purpose What the token is for; it opens nothing else.
	 * @param array  $data    Data, readable by anyone who has the token.
	 * @param int    $ttl     Seconds of validity.
	 * @return string
	 */
	public static function sign( $purpose, array $data, $ttl ) {
		$body = self::encode(
			(string) wp_json_encode(
				array(
					'e' => time() + (int) $ttl,
					'd' => $data,
				)
			)
		);
		return $body . '.' . self::mac( $purpose, $body );
	}

	/**
	 * Reads a token made by sign().
	 *
	 * @param string $purpose Expected purpose.
	 * @param string $token   Token.
	 * @return array|null Null when forged, expired or made for something else.
	 */
	public static function unsign( $purpose, $token ) {
		$parts = is_string( $token ) ? explode( '.', $token ) : array();
		if ( 2 !== count( $parts ) || ! hash_equals( self::mac( $purpose, $parts[0] ), $parts[1] ) ) {
			return null;
		}
		$body = json_decode( (string) base64_decode( strtr( $parts[0], '-_', '+/' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( ! is_array( $body ) || ! isset( $body['e'], $body['d'] ) || $body['e'] < time() || ! is_array( $body['d'] ) ) {
			return null;
		}
		return $body['d'];
	}

	/**
	 * Signature of a token body.
	 *
	 * @param string $purpose Purpose.
	 * @param string $body    Encoded body.
	 * @return string
	 */
	private static function mac( $purpose, $body ) {
		return self::encode( hash_hmac( 'sha256', $purpose . "\n" . $body, self::secret(), true ) );
	}

	/**
	 * Base64 that is safe in an address.
	 *
	 * @param string $bytes Bytes.
	 * @return string
	 */
	private static function encode( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/**
	 * Lays new values over old ones, group by group.
	 *
	 * @param array $base Old values.
	 * @param array $over New values.
	 * @return array
	 */
	private static function merge( array $base, array $over ) {
		foreach ( $over as $key => $value ) {
			// Nothing, or something that is not a group, does not wipe what is there.
			if ( null === $value || ( isset( $base[ $key ] ) && is_array( $base[ $key ] ) && ! is_array( $value ) ) ) {
				continue;
			}
			$group        = 'design' !== $key && is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] );
			$base[ $key ] = $group ? self::merge( $base[ $key ], $value ) : $value;
		}
		return $base;
	}

	/**
	 * Keeps known settings, each with the type of its default.
	 *
	 * @param array $values   Values.
	 * @param array $defaults Defaults of the same level.
	 * @return array
	 */
	private static function clean( array $values, array $defaults ) {
		$clean = array();
		foreach ( $defaults as $key => $default ) {
			$value = array_key_exists( $key, $values ) ? $values[ $key ] : $default;
			if ( 'design' === $key ) {
				$clean[ $key ] = Schema::design( $value );
			} elseif ( 'custom_css' === $key ) {
				$clean[ $key ] = Custom_Css::text( $value );
			} elseif ( is_array( $default ) ) {
				$clean[ $key ] = self::clean( (array) $value, $default );
			} elseif ( is_bool( $default ) ) {
				$clean[ $key ] = rest_sanitize_boolean( $value );
			} elseif ( is_int( $default ) ) {
				// What cannot be read stays as written: see problems().
				$whole         = Cleaner::whole( $value );
				$clean[ $key ] = null === $whole ? ( '' === $value ? $default : Schema::line( $value ) ) : $whole;
			} else {
				$clean[ $key ] = Schema::line( $value );
			}
		}
		if ( isset( $clean['quarantine'] ) ) {
			$clean = self::limits( $clean );
		}
		if ( isset( $clean['digest'] ) && 'off' !== $clean['digest'] ) {
			$clean['digest'] = 'daily';
		}
		if ( isset( $clean['from_email'] ) && ! is_email( $clean['from_email'] ) ) {
			$clean['from_email'] = '';
		}
		return $clean;
	}

	/**
	 * Keeps the anti-bot settings where they still tell people from programs.
	 *
	 * @param array $spam The spam group.
	 * @return array
	 */
	private static function limits( array $spam ) {
		foreach ( array( 'quarantine', 'challenge', 'min_seconds' ) as $key ) {
			$whole        = Cleaner::whole( $spam[ $key ] );
			$spam[ $key ] = null === $whole ? self::defaults()['spam'][ $key ] : $whole;
		}
		$spam['quarantine']  = min( 100, max( 20, $spam['quarantine'] ) );
		$spam['challenge']   = min( $spam['quarantine'], max( 10, $spam['challenge'] ) );
		$spam['min_seconds'] = min( 60, max( 0, $spam['min_seconds'] ) );
		return $spam;
	}
}
