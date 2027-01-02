<?php
/**
 * Links in free text.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Spam;

defined( 'ABSPATH' ) || exit;

/**
 * One link is normal; several are what advertising looks like.
 */
class Links extends Signal {

	/** Schemes and markup, or a domain followed by a path. */
	const PATTERN = '~(?:(?:https?|ftp)://|\bwww\.|\[url[=\]]|<a\s[^>]*href)[^\s<>"\]]*
		|(?<![\p{L}\p{N}_.\-/])(?:[\p{L}\p{N}\-]+\.)+
		(?!(?:php|html?|aspx?|jpe?g|png|gif|svg|webp|pdf|docx?|xlsx?|pptx?|odt|ods|txt|csv|zip|rar|exe|mp[34]|avi|mov|js|css|json|xml)(?![a-z]))[a-z]{2,24}/[^\s<>"]*
		~iux';

	/**
	 * A domain alone: only in lower case and with a well known ending, so that a missing
	 * space after a full stop is not one.
	 */
	const BARE = '~(?<![\p{L}\p{N}_.\-/])(?:[\p{Ll}\p{Lo}\p{N}\-]+\.)*[\p{Ll}\p{Lo}\p{N}\-]{2,}\.
		(?:com|net|org|info|biz|xyz|top|shop|online|site|store|click|link|live|app|dev|icu|vip|club|work|fun|pro|io|me|cc|tv|ws|co|ly|eu|it|de|fr|es|pt|nl|be|ch|at|uk|ie|pl|cz|ro|gr|se|dk|fi|ru|su|ua|by|kz|cn|hk|tw|jp|kr|in|id|vn|th|tr|ir|br|ar|mx|us|ca|au|nz|za|photography|casino|bet|poker|loan|win)
		(?![\p{L}\p{N}\-_/]|\.[\p{L}\p{N}])~ux';

	/** Services that hide where a link leads, or open a chat. */
	const SHORTENERS = '~(?<![\p{L}\p{N}\-])(?:t\.me|wa\.me|bit\.ly|tinyurl\.com|goo\.gl|t\.co|is\.gd|cutt\.ly|rb\.gy|ow\.ly|buff\.ly|shorturl\.at|rebrand\.ly|tiny\.cc)/~iu';

	/** Number of links in a text. E-mail addresses and file names are not links. */
	public static function number( $text ) {
		$text = preg_replace( '/[^\s@<>"]+@[^\s@<>"]+/u', ' ', (string) $text );
		$count = (int) preg_match_all( self::PATTERN, (string) $text );
		$rest  = preg_replace( self::PATTERN, ' ', (string) $text );
		// Names of sites in a sentence count once, however many there are.
		return $count + ( preg_match( self::BARE, (string) $rest ) ? 1 : 0 );
	}

	/** {@inheritDoc} */
	public function check( array $ctx ) {
		$out   = array();
		$count = $ctx['links'];
		if ( $count ) {
			/* translators: %d: number of links. */
			$out[] = $this->reason( 'links', 1 === $count ? 10 : ( 2 === $count ? 25 : 35 ), sprintf( _n( 'Contains %d link.', 'Contains %d links.', $count, 'liberonda-forms' ), $count ) );
			if ( preg_match( self::SHORTENERS, $ctx['text'] ) ) {
				$out[] = $this->reason( 'short_link', 10, __( 'Contains a shortened or chat link.', 'liberonda-forms' ) );
			}
		}
		if ( ! empty( $ctx['links_in_name'] ) ) {
			$out[] = $this->reason( 'link_name', 20, __( 'A name contains a link.', 'liberonda-forms' ) );
		}
		return $out;
	}
}
