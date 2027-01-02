<?php
/**
 * Countries: names, address rules and telephone rules.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the generated files of includes/data/countries/, only those a request needs.
 */
class Countries {

	/** Countries whose list of states is stable: an unknown one is a mistake there, and only there. */
	const STRICT = array( 'US', 'CA', 'AU', 'BR' );

	/**
	 * Other ways people write a state: official names in the other languages of the country and
	 * usual short forms. Country => ( what is typed => code of the data ).
	 */
	const ALIASES = array(
		'CA' => array( 'PEI' => 'PE', 'Colombie-Britannique' => 'BC', 'Nouveau-Brunswick' => 'NB', 'Nouvelle-Écosse' => 'NS', 'Terre-Neuve-et-Labrador' => 'NL', 'Terre-Neuve' => 'NL', 'Newfoundland' => 'NL', 'Nfld' => 'NL', 'Île-du-Prince-Édouard' => 'PE', 'Territoires du Nord-Ouest' => 'NT', 'NWT' => 'NT', 'Ont' => 'ON', 'Alta' => 'AB', 'Sask' => 'SK', 'Man' => 'MB', 'Yukon Territory' => 'YT' ),
		'CL' => array( 'Santiago' => 'Región Metropolitana' ),
		'ES' => array( 'Araba' => 'VI', 'Alacant' => 'A', 'Asturies' => 'O', 'Principado de Asturias' => 'O', 'Illes Balears' => 'PM', 'Balears' => 'PM', 'Baleares' => 'PM', 'Bizkaia' => 'BI', 'Castelló' => 'CS', 'Castellón de la Plana' => 'CS', 'A Coruña' => 'C', 'Coruña' => 'C', 'Gerona' => 'GI', 'Gipuzkoa' => 'SS', 'Lleida' => 'L', 'Nafarroa' => 'NA', 'Orense' => 'OR', 'València' => 'V', 'Rioja' => 'LO', 'Tenerife' => 'TF' ),
		'IN' => array( 'Orissa' => 'Odisha', 'Pondicherry' => 'Puducherry', 'New Delhi' => 'Delhi', 'NCT of Delhi' => 'Delhi', 'Uttaranchal' => 'Uttarakhand' ),
		'IT' => array( "Valle d'Aosta" => 'AO', "Vallée d'Aoste" => 'AO', 'Aoste' => 'AO', 'Bozen' => 'BZ', 'Südtirol' => 'BZ', 'Alto Adige' => 'BZ', 'Trient' => 'TN', 'Monza Brianza' => 'MB', 'Monza e della Brianza' => 'MB', "Reggio nell'Emilia" => 'RE', 'Reggio di Calabria' => 'RC', 'Massa e Carrara' => 'MS', 'Pesaro-Urbino' => 'PU', 'Verbania' => 'VB', 'Forlì e Cesena' => 'FC' ),
		'MX' => array( 'DF' => 'CDMX', 'Distrito Federal' => 'CDMX', 'Mexico City' => 'CDMX', 'Edomex' => 'Méx.', 'Coahuila' => 'Coah.', 'Michoacán de Ocampo' => 'Mich.', 'Veracruz de Ignacio de la Llave' => 'Ver.' ),
		'US' => array( 'Washington DC' => 'DC', 'Ala' => 'AL', 'Ariz' => 'AZ', 'Calif' => 'CA', 'Colo' => 'CO', 'Conn' => 'CT', 'Fla' => 'FL', 'Ill' => 'IL', 'Kans' => 'KS', 'Mass' => 'MA', 'Mich' => 'MI', 'Minn' => 'MN', 'Nebr' => 'NE', 'Nev' => 'NV', 'Okla' => 'OK', 'Ore' => 'OR', 'Penn' => 'PA', 'Tenn' => 'TN', 'Tex' => 'TX', 'Wash' => 'WA', 'Wisc' => 'WI', 'Wyo' => 'WY' ),
	);

	/** Letters that cars of some countries carried, still written before the postcode. */
	const PLATES = array(
		'AT' => 'A',
		'BE' => 'B',
		'DE' => 'D',
		'ES' => 'E',
		'FI' => 'FIN',
		'FR' => 'F',
		'HU' => 'H',
		'IT' => 'I',
		'LU' => 'L',
		'NO' => 'N',
		'PT' => 'P',
		'SE' => 'S',
		'SI' => 'SLO',
	);

	/** @var array<string,array> Loaded data files. */
	private static $files = array();

	/**
	 * Registers the public route with the rules of one country.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'liberonda_forms_entry_data', array( __CLASS__, 'normalize_entry' ) );
	}

	/**
	 * GET liberonda-forms/v1/country/{code}.
	 */
	public static function routes() {
		register_rest_route(
			'liberonda-forms/v1',
			'/country/(?P<code>[A-Za-z]{2})',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'answer' ),
				// The answer is public reference data, the same for everyone.
				'permission_callback' => '__return_true',
				'args'                => array(
					'lang' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Answers the route.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function answer( $request ) {
		$code = strtoupper( (string) $request['code'] );

		if ( ! self::exists( $code ) ) {
			return new \WP_Error( 'liberonda_forms_country', __( 'Unknown country.', 'liberonda-forms' ), array( 'status' => 404 ) );
		}

		$lang = (string) $request['lang'];
		if ( ! preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9]{2,8})*$/', $lang ) ) {
			$lang = get_locale();
		}

		$data     = self::for_browser( array( $code ), $lang );
		$response = new \WP_REST_Response( $data[ $code ] );
		$response->header( 'Cache-Control', 'public, max-age=86400' );

		return $response;
	}

	/**
	 * Whether a code is a known country or territory.
	 *
	 * @param mixed $code Two letters.
	 */
	public static function exists( $code ): bool {
		return is_string( $code ) && isset( self::index()[ $code ] );
	}

	/**
	 * Code => ( calling code, shortest, longest national number, trunk prefix ).
	 */
	public static function index(): array {
		return self::file( 'index' );
	}

	/**
	 * Every country, code => name, sorted for the language.
	 *
	 * @param string $lang Locale.
	 */
	public static function all( $lang ): array {
		static $sorted = array();

		if ( isset( $sorted[ $lang ] ) ) {
			return $sorted[ $lang ];
		}

		$names = array_intersect_key( self::names( $lang ), self::index() );

		if ( class_exists( '\Collator' ) ) {
			$collator = new \Collator( $lang );
			$collator->asort( $names );
		} else {
			uasort(
				$names,
				static function ( $a, $b ) {
					return strcasecmp( remove_accents( $a ), remove_accents( $b ) );
				}
			);
		}

		$sorted[ $lang ] = $names;

		return $names;
	}

	/**
	 * Name of a country, the code itself when unknown.
	 *
	 * @param string $code Two letters.
	 * @param string $lang Locale.
	 */
	public static function name( $code, $lang ): string {
		$names = self::names( $lang );

		return isset( $names[ $code ] ) ? $names[ $code ] : (string) $code;
	}

	/**
	 * Rules of one country, empty when unknown.
	 *
	 * @param string $code Two letters.
	 */
	public static function get( $code ): array {
		if ( ! self::exists( $code ) ) {
			return array();
		}

		/**
		 * Lets an add-on correct the rules of a country.
		 *
		 * @param array  $data Rules.
		 * @param string $code Country code.
		 */
		return (array) Submission::filtered( 'liberonda_forms_country', self::file( $code ), $code );
	}

	/**
	 * States, provinces and the like: code => name in the language.
	 *
	 * @param string $code Country code.
	 * @param string $lang Locale.
	 */
	public static function states( $code, $lang ): array {
		$data = self::get( $code );

		if ( empty( $data['states'] ) ) {
			return array();
		}

		// Local spellings are for those who read the language of the country.
		if ( ! empty( $data['states_local'] ) && substr( (string) $data['local'], 0, 2 ) === substr( (string) $lang, 0, 2 ) ) {
			return array_replace( $data['states'], $data['states_local'] );
		}

		return $data['states'];
	}

	/**
	 * The code of a state typed as code or name, empty when there is no clear match.
	 *
	 * @param string $code  Country code.
	 * @param string $input What was typed.
	 */
	public static function find_state( $code, $input ): string {
		$data   = self::get( $code );
		$wanted = self::fold( $input );

		if ( '' === $wanted || empty( $data['states'] ) ) {
			return '';
		}

		foreach ( isset( self::ALIASES[ $code ] ) ? self::ALIASES[ $code ] : array() as $alias => $key ) {
			if ( self::fold( $alias ) === $wanted && isset( $data['states'][ $key ] ) ) {
				return (string) $key;
			}
		}

		$local = isset( $data['states_local'] ) ? $data['states_local'] : array();
		$loose = self::bare( $wanted );
		$found = array();

		foreach ( $data['states'] as $key => $name ) {
			$forms = array( self::fold( (string) $key ), self::fold( $name ) );
			if ( isset( $local[ $key ] ) ) {
				$forms[] = self::fold( $local[ $key ] );
			}
			if ( in_array( $wanted, $forms, true ) ) {
				return (string) $key;
			}
			if ( in_array( $loose, array_map( array( __CLASS__, 'bare' ), $forms ), true ) ) {
				$found[] = (string) $key;
			}
		}

		return 1 === count( $found ) ? $found[0] : '';
	}

	/**
	 * Writes state and postcode fields that follow another field the usual way.
	 * Reading cannot do it: it sees one field at a time.
	 *
	 * @param mixed $record Entry about to be saved.
	 * @return mixed
	 */
	public static function normalize_entry( $record ) {
		if ( ! is_array( $record ) || empty( $record['form_id'] ) || empty( $record['data'] ) ) {
			return $record;
		}

		$doc = Forms::published( (int) $record['form_id'] );
		foreach ( $doc ? $doc['fields'] : array() as $field ) {
			$key = $field['key'];
			if ( 'repeater' !== $field['type'] ) {
				if ( isset( $record['data'][ $key ] ) ) {
					$record['data'][ $key ] = self::usual( $field, $record['data'][ $key ], (array) $record['data'] );
				}
				continue;
			}
			foreach ( isset( $record['data'][ $key ] ) && is_array( $record['data'][ $key ] ) ? $record['data'][ $key ] : array() as $n => $row ) {
				foreach ( Repeater\Rows::fields( $field ) as $inner ) {
					if ( is_array( $row ) && isset( $row[ $inner['key'] ] ) ) {
						$record['data'][ $key ][ $n ][ $inner['key'] ] = self::usual( $inner, $row[ $inner['key'] ], $row + (array) $record['data'] );
					}
				}
			}
		}

		return $record;
	}

	/** The state or postcode of a country in its usual form; any other value as it is. */
	private static function usual( array $field, $value, array $data ) {
		if ( empty( $field['country_field'] ) || ! in_array( $field['type'], array( 'state', 'postcode' ), true ) || ! is_string( $value ) || '' === $value ) {
			return $value;
		}
		$country = isset( $data[ $field['country_field'] ] ) ? $data[ $field['country_field'] ] : '';
		if ( is_array( $country ) ) {
			$country = isset( $country['country'] ) ? $country['country'] : '';
		}
		if ( ! self::exists( $country ) ) {
			return $value;
		}
		$better = 'state' === $field['type'] ? self::find_state( $country, $value ) : self::postcode( $country, $value );
		return '' !== $better ? $better : $value;
	}

	/**
	 * Digits of any script as 0-9, so that rules and numbers read them.
	 *
	 * @param string $text Text.
	 */
	public static function digits( $text ): string {
		$plain = preg_replace_callback(
			'/(?![0-9])\p{Nd}/u',
			static function ( $match ) {
				$bytes = array_values( unpack( 'C*', $match[0] ) );
				$point = $bytes[0] & ( 0xFF >> ( count( $bytes ) + 1 ) );
				foreach ( array_slice( $bytes, 1 ) as $byte ) {
					$point = ( $point << 6 ) | ( $byte & 0x3F );
				}
				// Digits come in runs of ten starting at zero, sometimes one run after another.
				$before = 0;
				while ( $before < 60 && preg_match( '/^\p{Nd}$/u', html_entity_decode( '&#' . ( $point - $before - 1 ) . ';', ENT_HTML5, 'UTF-8' ) ) ) {
					++$before;
				}

				return (string) ( $before % 10 );
			},
			(string) $text
		);

		return null === $plain ? (string) $text : $plain;
	}

	/**
	 * The word a country uses for the state, the city or the postcode, translated.
	 *
	 * @param string $kind Kind from the data, such as "province" or "zip".
	 */
	public static function label( $kind ): string {
		$labels = array(
			'area'       => __( 'Area', 'liberonda-forms' ),
			'county'     => __( 'County', 'liberonda-forms' ),
			'department' => __( 'Department', 'liberonda-forms' ),
			'district'   => __( 'District', 'liberonda-forms' ),
			'do_si'      => __( 'Province or city', 'liberonda-forms' ),
			'emirate'    => __( 'Emirate', 'liberonda-forms' ),
			'island'     => __( 'Island', 'liberonda-forms' ),
			'oblast'     => __( 'Region', 'liberonda-forms' ),
			'parish'     => __( 'Parish', 'liberonda-forms' ),
			'prefecture' => __( 'Prefecture', 'liberonda-forms' ),
			'state'      => __( 'State', 'liberonda-forms' ),
			'province'   => __( 'Province', 'liberonda-forms' ),
			'city'       => __( 'City', 'liberonda-forms' ),
			'post_town'  => __( 'Town or city', 'liberonda-forms' ),
			'suburb'     => __( 'Suburb', 'liberonda-forms' ),
			'postal'     => __( 'Postal code', 'liberonda-forms' ),
			'zip'        => __( 'ZIP code', 'liberonda-forms' ),
			'pin'        => __( 'PIN code', 'liberonda-forms' ),
			'eircode'    => __( 'Eircode', 'liberonda-forms' ),
		);

		return isset( $labels[ $kind ] ) ? $labels[ $kind ] : $labels['province'];
	}

	/**
	 * A postcode in the usual writing of the country, or empty when it does not fit.
	 *
	 * Spaces, dashes and letter case are forgiven.
	 *
	 * @param string $code  Country code.
	 * @param string $input What was typed.
	 */
	public static function postcode( $code, $input ): string {
		$data  = self::get( $code );
		$value = (string) preg_replace( '/[\x{200E}\x{200F}\x{061C}]/u', '', self::digits( $input ) );
		// Japanese keyboards give a minus or a long vowel mark for the dash, and the postal sign.
		$value = str_replace( array( "\u{2212}", "\u{30FC}" ), '-', str_replace( "\u{3012}", '', $value ) );
		$value = strtoupper( trim( (string) preg_replace( '/[\s\p{Pd}]*\p{Pd}[\s\p{Pd}]*/u', '-', (string) preg_replace( '/\s+/u', ' ', $value ) ) ) );
		$regex = isset( $data['postcode']['regex'] ) ? $data['postcode']['regex'] : '';

		if ( '' === $value || strlen( $value ) > 20 ) {
			return '';
		}

		if ( '' === $regex ) {
			return $value;
		}

		$pattern = '~^(?:' . str_replace( '~', '\~', $regex ) . ')$~i';
		$example = (string) $data['postcode']['example'];
		$typed   = array( $value );

		// "1050" is how many write "LV-1050".
		if ( preg_match( '/^' . preg_quote( $code, '/' ) . '([ -]?)/', $example, $prefix ) ) {
			$typed[] = $code . $prefix[1] . preg_replace( '/^' . preg_quote( $code, '/' ) . '[ -]?/', '', $value );
		}

		// "D-10115": the country written before its own postcode.
		$letters = $code . ( isset( self::PLATES[ $code ] ) ? '|' . self::PLATES[ $code ] : '' );
		if ( preg_match( '/^(?:' . $letters . ')[ -]?(?=\d)(.+)$/', $value, $after ) ) {
			$typed[] = $after[1];
		}

		foreach ( $typed as $candidate ) {
			if ( 1 === preg_match( $pattern, $candidate ) ) {
				// As typed, unless the country writes a separator that is missing.
				if ( preg_match( '/[ -]/', $candidate ) || ! preg_match( '/[ -]/', $example ) ) {
					return $candidate;
				}
			}

			$compact = str_replace( array( ' ', '-' ), '', $candidate );
			$tries   = array( $candidate, $compact );

			// Puts the separators where the example of the country has them.
			if ( strlen( str_replace( array( ' ', '-' ), '', $example ) ) === strlen( $compact )
				&& preg_match_all( '/[ -]/', $example, $found, PREG_OFFSET_CAPTURE ) ) {
				$shaped = $compact;
				foreach ( $found[0] as $separator ) {
					$shaped = substr_replace( $shaped, $separator[0], $separator[1], 0 );
				}
				array_unshift( $tries, $shaped );
			}
			// ZIP+4 written in one go.
			if ( preg_match( '/^(\d{5})(\d{4})$/', $compact, $zip ) ) {
				$tries[] = $zip[1] . '-' . $zip[2];
			}

			foreach ( $tries as $try ) {
				if ( 1 === preg_match( $pattern, $try ) ) {
					return $try;
				}
			}
		}

		return '';
	}

	/**
	 * What the address and phone scripts need for some countries.
	 *
	 * @param string[] $codes Country codes.
	 * @param string   $lang  Locale.
	 */
	public static function for_browser( array $codes, $lang ): array {
		$build = static function () use ( $codes, $lang ) {
			$out = array();

			foreach ( $codes as $code ) {
				$data = self::get( $code );
				if ( ! $data ) {
					continue;
				}

				$states = array();
				foreach ( self::states( $code, $lang ) as $key => $name ) {
					// Pairs, so that the order survives JSON.
					$states[] = array( (string) $key, $name );
				}

				$out[ $code ] = array(
					'code'     => $code,
					'name'     => self::name( $code, $lang ),
					'format'   => $data['format'],
					'required' => $data['required'],
					'postcode' => $data['postcode'],
					'labels'   => array(
						'state'    => self::label( $data['labels']['state'] ),
						'city'     => self::label( $data['labels']['city'] ),
						'postcode' => self::label( $data['labels']['postcode'] ),
					),
					'states'   => $states,
					'strict'   => in_array( $code, self::STRICT, true ),
					'unlisted' => __( 'Not in the list', 'liberonda-forms' ),
					'phone'    => $data['phone'],
					'example'  => $data['phone_example'],
				);
			}

			return $out;
		};

		if ( class_exists( __NAMESPACE__ . '\Languages' ) ) {
			return Languages::in( $lang, $build );
		}

		return $build();
	}

	/**
	 * Names in a language: the locale, its base language, then English.
	 *
	 * @param string $lang Locale.
	 */
	private static function names( $lang ): array {
		$lang  = preg_replace( '/[^A-Za-z_]/', '', (string) $lang );
		$parts = explode( '_', $lang );
		$tries = array( $parts[0] . ( isset( $parts[1] ) ? '_' . $parts[1] : '' ), $parts[0], 'en' );

		foreach ( $tries as $try ) {
			if ( '' !== $try && is_readable( __DIR__ . '/data/countries/names/' . $try . '.php' ) ) {
				return self::file( 'names/' . $try );
			}
		}

		return array();
	}

	/**
	 * Loads a data file once.
	 *
	 * @param string $name Path without extension, never from the visitor.
	 */
	private static function file( string $name ): array {
		if ( ! isset( self::$files[ $name ] ) ) {
			self::$files[ $name ] = require __DIR__ . '/data/countries/' . $name . '.php';
		}

		return self::$files[ $name ];
	}

	/**
	 * Lower case, no accents, single spaces.
	 *
	 * @param string $text Text.
	 */
	private static function fold( $text ): string {
		$text = trim( (string) preg_replace( '/[\s.,\-\x{2018}\x{2019}\x{02BC}\x{00B4}`\']+/u', ' ', (string) $text ) );
		$text = remove_accents( $text );
		// "N.Y." and "D.C." are the letters alone.
		$text = (string) preg_replace( '/(?<![^ ])(\p{L}) (?=\p{L}(?![^ ]))/u', '$1', $text );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * A folded name without the word for what it is: "Cairo Governorate" is "cairo".
	 *
	 * @param string $name Folded name.
	 */
	private static function bare( $name ): string {
		$name = (string) preg_replace( '/^(provincia|province|state|region|regione|departamento|department|county|co) (of |di |de |del )?/', '', (string) $name );
		$name = (string) preg_replace( '/( (governorate|province|region|state|oblast|krai|prefecture|county|district|emirate|sheng|shi|[a-z]*zizhiqu))+$/', '', $name );

		return (string) preg_replace( '/(?<=..)(壮族自治区|回族自治区|维吾尔自治区|特别行政区|自治区|省|市|都|府|県)$/u', '', $name );
	}
}
