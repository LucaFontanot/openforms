<?php
/**
 * What is read from a visit, and only as far as it says nothing about the person.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Stats;

use Liberonda\Forms\Languages;
use Liberonda\Forms\Letters;
use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Device, page and referrer as items of the counters, and the names of those items.
 *
 * @internal
 */
class Visit {

	/** No referrer, or one the browser keeps to itself. */
	const DIRECT = '-';

	/** Another page of this site. */
	const INSIDE = '.';

	/** Programs that say what they are. */
	const BOTS = '~bot\b|bot/|crawl|spider|slurp|headless|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|preview|facebookexternalhit|embedly|curl/|wget/|python|java/|libwww|httpclient|go-http|axios/|node-fetch|okhttp|scrapy|phantomjs|archive\.org~i';

	/** Whether this browser is left out of the numbers. */
	public static function skipped( $form_id, $agent ): bool {
		$skip = '' === trim( $agent ) || preg_match( self::BOTS, $agent );
		/**
		 * Filters whether a visit is left out of the statistics.
		 *
		 * @param bool   $skip    Whether it is.
		 * @param int    $form_id Form.
		 * @param string $agent   What the browser says it is.
		 */
		return (bool) Submission::filtered( 'liberonda_forms_stats_skip', (bool) $skip, $form_id, $agent );
	}

	/** The name the browser gives itself. */
	public static function agent(): string {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	}

	/** The kind of device: phone, tablet or computer. */
	public static function device( $agent ): string {
		if ( preg_match( '~iPad|Tablet|PlayBook|Silk|Kindle|Android(?!.*Mobile)~i', $agent ) ) {
			return 'tablet';
		}
		return preg_match( '~Mobi|iPhone|iPod|Android|Phone~i', $agent ) ? 'phone' : 'computer';
	}

	/**
	 * The page a form stands on: its number, else the first part of its path. The rest of an
	 * address may name a person.
	 *
	 * @param mixed  $post_id As the form says, untrusted.
	 * @param string $url     Address or path.
	 */
	public static function source( $post_id, $url ): string {
		$post_id = is_scalar( $post_id ) ? absint( $post_id ) : 0;
		if ( $post_id && get_post_status( $post_id ) ) {
			return 'p' . $post_id;
		}
		$path = (string) wp_parse_url( is_string( $url ) ? $url : '', PHP_URL_PATH );
		$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( '' !== $home && 0 === strpos( $path . '/', $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		$first = explode( '/', ltrim( $path, '/' ), 2 )[0];
		return '/' . Letters::cut( sanitize_text_field( wp_check_invalid_utf8( rawurldecode( $first ), true ) ), 90 );
	}

	/**
	 * Where people came from: a host and nothing else.
	 *
	 * @param mixed $host As the browser says, untrusted.
	 */
	public static function referrer( $host ): string {
		$host = is_string( $host ) ? strtolower( $host ) : '';
		if ( ! preg_match( '/^(?=.{1,90}$)[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/D', $host ) ) {
			return self::DIRECT;
		}
		$bare = static function ( $name ) {
			return (string) preg_replace( '/^www\./', '', strtolower( $name ) );
		};
		return $bare( $host ) === $bare( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ? self::INSIDE : $bare( $host );
	}

	/**
	 * An item in words.
	 *
	 * @param string $group device, source, ref or lang.
	 * @param string $item  Item.
	 * @return array label, and url where there is one to open.
	 */
	public static function named( $group, $item ): array {
		if ( Store::OTHER === $item ) {
			return array( 'label' => __( 'Others', 'liberonda-forms' ) );
		}
		if ( 'device' === $group ) {
			$names = array(
				'phone'    => __( 'Phone', 'liberonda-forms' ),
				'tablet'   => __( 'Tablet', 'liberonda-forms' ),
				'computer' => __( 'Computer', 'liberonda-forms' ),
			);
			return array( 'label' => isset( $names[ $item ] ) ? $names[ $item ] : $item );
		}
		if ( 'ref' === $group ) {
			$names = array(
				self::DIRECT => __( 'Direct or unknown', 'liberonda-forms' ),
				self::INSIDE => __( 'Another page of this site', 'liberonda-forms' ),
			);
			return array( 'label' => isset( $names[ $item ] ) ? $names[ $item ] : $item );
		}
		if ( 'lang' === $group ) {
			return array( 'label' => '' === $item ? __( 'Unknown', 'liberonda-forms' ) : Languages::name( $item ) );
		}
		if ( preg_match( '/^p(\d+)$/D', $item, $found ) ) {
			$title = get_post_status( (int) $found[1] ) ? wp_strip_all_tags( get_the_title( (int) $found[1] ) ) : '';
			$url   = is_post_publicly_viewable( (int) $found[1] ) ? get_permalink( (int) $found[1] ) : '';
			/* translators: %d: number of a page. */
			$label = '' !== $title ? html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) : sprintf( __( 'Page %d', 'liberonda-forms' ), $found[1] );
			return array( 'label' => $label ) + ( $url ? array( 'url' => $url ) : array() );
		}
		return array( 'label' => '/' === $item ? __( 'Home page', 'liberonda-forms' ) : $item );
	}
}
