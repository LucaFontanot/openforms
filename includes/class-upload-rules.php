<?php
/**
 * Which files are accepted.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Names and contents of files sent by strangers.
 */
class Upload_Rules {

	/** Friendly groups. */
	const KINDS = array(
		'image'    => array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'heic', 'heif' ),
		'document' => array( 'pdf', 'doc', 'docx', 'odt', 'rtf', 'txt' ),
		'sheet'    => array( 'xls', 'xlsx', 'ods', 'csv' ),
		'slides'   => array( 'ppt', 'pptx', 'odp' ),
		'audio'    => array( 'mp3', 'm4a', 'wav', 'ogg' ),
		'video'    => array( 'mp4', 'm4v', 'mov', 'webm', 'avi' ),
		'archive'  => array( 'zip', 'rar', '7z', 'gz' ),
	);

	/** Never accepted, whatever the owner writes: they run on a server, in a browser or on a computer. */
	const NEVER = '/^(php\d*|phtml?|pht|phps|phar|inc|cgi|pl|pm|py|pyc|rb|lua|sh|bash|zsh|ksh|csh|fcgi|asp|aspx|asa|asax|ashx|asmx|ascx|cer|cdx|config|cshtml|vbhtml|jsp|jspx|jspf|jsw|jsv|jhtml|cfm|cfml|cfc|shtml?|stm|html?|xhtml|xht|xml|xsl|xslt|svgz?|js|mjs|cjs|jse|ts|vbs?|vbe|wsf|wsh|wsc|hta|htc|swf|jar|jnlp|class|war|exe|com|scr|pif|msi|msp|msc|cpl|dll|sys|drv|bat|cmd|ps1|psm1|psd1|reg|inf|lnk|url|desktop|app|apk|ipa|dmg|pkg|deb|rpm|run|bin|elf|so|out|gadget|application|appref-ms|chm|hlp|iso|img|vhdx?|docm|dotm|xlsm|xltm|xlam|pptm|potm|ppsm|ppam|sldm|xll|iqy|slk|mht|mhtml|eml|htaccess|htpasswd|user\.ini|ini|env)$/D';

	/** What a file must not be inside, whatever its name says. */
	const NEVER_INSIDE = '~^(text/(html|x-php|x-shellscript|javascript|x-python|x-perl|x-msdos-batch)|application/(x-(httpd-)?php|x-(ms)?dos(exec|-program)|x-(pie-)?executable|x-sharedlib|x-mach-binary|x-java-applet|java-archive|x-shockwave-flash|x-msdownload|vnd\.microsoft\.portable-executable|javascript|xhtml\+xml)|image/svg(\+xml)?)$~i';

	/**
	 * The extensions a field takes.
	 *
	 * @param array $field Field.
	 * @return string[] In small letters, without a point.
	 */
	public static function extensions( array $field ): array {
		$out = array();
		foreach ( isset( $field['kinds'] ) ? (array) $field['kinds'] : array() as $kind ) {
			$out = array_merge( $out, isset( self::KINDS[ $kind ] ) ? self::KINDS[ $kind ] : array() );
		}
		$own = preg_split( '/[\s,;]+/', strtolower( isset( $field['extensions'] ) ? (string) $field['extensions'] : '' ), -1, PREG_SPLIT_NO_EMPTY );
		foreach ( $own as $extension ) {
			$extension = ltrim( $extension, '.*' );
			if ( preg_match( '/^[a-z0-9]{1,10}$/D', $extension ) && ! self::never( $extension ) ) {
				$out[] = $extension;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Whether an extension is refused everywhere. */
	public static function never( $extension ): bool {
		return (bool) preg_match( self::NEVER, strtolower( $extension ) );
	}

	/**
	 * A name that is safe to show, to write in a header and to save on any computer.
	 *
	 * @param mixed $name Name given by the browser; a path in it is dropped.
	 * @return string Empty when nothing is left.
	 */
	public static function name( $name ): string {
		$name = is_string( $name ) ? $name : '';
		$name = preg_match( '//u', $name ) ? $name : (string) preg_replace( '/[^\x20-\x7E]/', '', $name );
		// Letters that turn the reading direction can make "gpj.exe" look like "exe.jpg".
		$name = (string) preg_replace( '/[\p{C}\x{2028}\x{2029}]+/u', '', $name );
		$name = (string) preg_replace( '~^.*[/\\\\]~us', '', $name );
		$name = (string) preg_replace( '/[<>:"|?*\[\]{}%#&;$`\'=]+/', '-', $name );
		$name = (string) preg_replace( '/\s+/u', ' ', $name );
		$name = trim( $name, " .-\t" );
		$dot  = strrpos( $name, '.' );
		if ( false === $dot || 0 === $dot ) {
			return '';
		}
		$base      = substr( $name, 0, $dot );
		$extension = strtolower( substr( $name, $dot + 1 ) );
		return Entries::cut( $base, 120 ) . '.' . $extension;
	}

	/** The extension of a clean name. */
	public static function extension( $name ): string {
		return strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
	}

	/**
	 * Whether a clean name may be used: the last extension is wanted and no other is dangerous,
	 * as in "invoice.php.jpg".
	 *
	 * @param string   $name       Name.
	 * @param string[] $extensions Accepted ones.
	 * @return bool
	 */
	public static function named( $name, array $extensions ): bool {
		$pieces = array_slice( explode( '.', strtolower( $name ) ), 1 );
		foreach ( $pieces as $piece ) {
			if ( self::never( trim( $piece ) ) ) {
				return false;
			}
		}
		return $pieces && in_array( end( $pieces ), $extensions, true );
	}

	/** Extension => media type, for wp_check_filetype_and_ext(). */
	private static function types(): array {
		$out = array(
			'avif' => 'image/avif',
			'heic' => 'image/heic',
			'heif' => 'image/heif',
		);
		foreach ( wp_get_mime_types() as $names => $type ) {
			foreach ( explode( '|', $names ) as $name ) {
				$out[ $name ] = $type;
			}
		}
		return $out;
	}

	/**
	 * Whether what is in a file is what its name says.
	 *
	 * @param string $path Full path.
	 * @param string $name Clean name.
	 * @return string Media type, or "" when the file is refused.
	 */
	public static function content( $path, $name ): string {
		$types     = self::types();
		$extension = self::extension( $name );
		$real      = '';
		if ( function_exists( 'finfo_open' ) ) {
			$info = finfo_open( FILEINFO_MIME_TYPE );
			$real = $info ? strtolower( (string) finfo_file( $info, $path ) ) : '';
		}
		if ( ( $real && preg_match( self::NEVER_INSIDE, $real ) ) || self::holds_code( $path ) ) {
			return '';
		}
		if ( ! isset( $types[ $extension ] ) ) {
			// A kind only the owner knows, such as a drawing of a machine.
			return 'application/octet-stream';
		}
		if ( in_array( $extension, array( 'heic', 'heif', 'avif' ), true ) ) {
			// Older systems do not recognise them: the first bytes tell.
			$head = (string) file_get_contents( $path, false, null, 4, 60 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return 0 === strpos( $head, 'ftyp' ) && preg_match( '/avif|avis|heic|heix|hevc|heim|heis|mif1|msf1/', $head ) ? $types[ $extension ] : '';
		}
		$found = wp_check_filetype_and_ext( $path, $name, array( $extension => $types[ $extension ] ) );
		if ( empty( $found['type'] ) || ( ! empty( $found['proper_filename'] ) ) ) {
			return '';
		}
		return (string) $found['type'];
	}

	/** Whether a file begins as a page or a program does, or a small one has such code anywhere. */
	private static function holds_code( $path ): bool {
		$size = (int) filesize( $path );
		$head = (string) file_get_contents( $path, false, null, 0, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( preg_match( '/^(MZ|\x7FELF|#!|\xCA\xFE\xBA\xBE|\xCF\xFA\xED\xFE|\xFE\xED\xFA)/', $head ) ) {
			return true;
		}
		if ( preg_match( '/^[\s\x{FEFF}]*<(\?php|\?=|\?xml|!doctype|html|head|body|script|svg|iframe)/iu', $head ) || preg_match( '/<\?php/i', $head ) ) {
			return true;
		}
		// Pictures may hide it in a comment. Larger files are never run anyway: see the folder.
		return $size > 4096 && $size < 5 * MB_IN_BYTES && false !== stripos( (string) file_get_contents( $path ), '<?php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/** Whether a browser may draw this type: pictures without code. */
	public static function drawable( $mime ): bool {
		return in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' ), true );
	}
}
