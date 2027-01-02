<?php
/**
 * A video.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Fields;
use Liberonda\Forms\Icons;

defined( 'ABSPATH' ) || exit;

/**
 * From YouTube, Vimeo or a file. Nothing is asked of another site before the visitor presses
 * play: until then the page shows a picture of its own.
 */
class Video extends Display {

	/** Type key. */
	public function type(): string {
		return 'video';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Video', 'liberonda-forms' );
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'video_url', 'type' => 'text', 'label' => __( 'Address of the video', 'liberonda-forms' ), 'help' => __( 'YouTube, Vimeo, or a file that ends in .mp4 or .webm. Nothing is loaded from there before the visitor presses play.', 'liberonda-forms' ), 'default' => '', 'group' => 'content' ),
			array( 'key' => 'image', 'type' => 'image', 'label' => __( 'Picture before it plays', 'liberonda-forms' ), 'default' => 0, 'group' => 'content' ),
			array( 'key' => 'caption', 'type' => 'text', 'label' => __( 'Caption', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'content' ),
			array(
				'key'     => 'ratio',
				'type'    => 'select',
				'label'   => __( 'Shape', 'liberonda-forms' ),
				'choices' => array(
					'16-9' => __( 'Wide (16:9)', 'liberonda-forms' ),
					'4-3'  => __( 'Classic (4:3)', 'liberonda-forms' ),
					'1-1'  => __( 'Square (1:1)', 'liberonda-forms' ),
					'9-16' => __( 'Tall (9:16)', 'liberonda-forms' ),
				),
				'default' => '16-9',
				'group'   => 'look',
			),
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field              = self::ids( parent::sanitize_config( $field ), array( 'image' ) );
		$field['video_url'] = self::address( $field['video_url'] );

		return $field;
	}

	/**
	 * Where a video plays from.
	 *
	 * @param string $url Address as people copy it.
	 * @return array { kind: youtube, vimeo, file or "", src, host }.
	 */
	public static function source( $url ): array {
		$none = array(
			'kind' => '',
			'src'  => '',
			'host' => '',
		);
		if ( preg_match( '~^https?://(?:www\.|m\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])~', $url, $m ) ) {
			return array(
				'kind' => 'youtube',
				'src'  => 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1&rel=0',
				'host' => 'YouTube',
			);
		}
		if ( preg_match( '~^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d{5,12})(?:/([0-9a-f]{6,20}))?(?:[?#].*)?$~', $url, $m ) ) {
			return array(
				'kind' => 'vimeo',
				'src'  => 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1&dnt=1' . ( empty( $m[2] ) ? '' : '&h=' . $m[2] ),
				'host' => 'Vimeo',
			);
		}
		if ( preg_match( '~^https?://[^?#]+\.(?:mp4|webm|m4v|ogv)(?:[?#].*)?$~i', $url ) ) {
			return array(
				'kind' => 'file',
				'src'  => $url,
				'host' => (string) wp_parse_url( $url, PHP_URL_HOST ),
			);
		}
		return $none;
	}

	/**
	 * An address nobody can play is said in the panel.
	 *
	 * @param array $field Clean field.
	 */
	public function problems( array $field ): array {
		$out = parent::problems( $field );
		if ( '' !== $field['video_url'] && '' === self::source( $field['video_url'] )['kind'] ) {
			/* translators: %s: field label. */
			$out['video_url'] = sprintf( __( 'The video "%s": this address is not of YouTube, of Vimeo or of a video file.', 'liberonda-forms' ), Fields::called( $field ) );
		}

		return $out;
	}

	/**
	 * The picture with its button; without a script the button is a link to the video.
	 *
	 * @param array $field Field.
	 * @param mixed $value Unused.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$video = self::source( $field['video_url'] );
		if ( '' === $video['kind'] ) {
			return '';
		}
		$own   = 'file' === $video['kind'] && wp_parse_url( home_url(), PHP_URL_HOST ) === $video['host'];
		$title = '' !== $field['label'] ? $field['label'] : $this->name();
		$html  = self::picture( $field['image'], 'large', array( 'alt' => '', 'class' => 'lbf-facade-image' ) );
		if ( $own ) {
			$poster = $field['image'] ? wp_get_attachment_image_url( $field['image'], 'large' ) : '';
			$html   = '<video controls preload="' . ( $poster ? 'none' : 'metadata' ) . '" src="' . esc_url( $video['src'] ) . '" aria-label="' . esc_attr( $title ) . '"' . ( $poster ? ' poster="' . esc_url( $poster ) . '"' : '' ) . '></video>';
		} else {
			/* translators: %s: title of a video. */
			$html .= '<a class="lbf-facade-go" href="' . esc_url( $field['video_url'] ) . '" target="_blank" rel="noopener" data-lbf-embed="' . esc_attr( $video['kind'] ) . '" data-lbf-src="' . esc_url( $video['src'] ) . '" data-lbf-title="' . esc_attr( $title ) . '" aria-label="' . esc_attr( sprintf( __( 'Play: %s', 'liberonda-forms' ), $title ) ) . '"><span class="lbf-facade-play">' . Icons::svg( 'play' ) . '</span>'
				/* translators: %s: name of a site, such as YouTube. */
				. '<span class="lbf-facade-note">' . esc_html( sprintf( __( 'Playing loads it from %s', 'liberonda-forms' ), $video['host'] ) ) . '</span></a>';
		}

		return '<figure class="lbf-video"><div class="lbf-facade lbf-box lbf-ratio-' . esc_attr( $field['ratio'] ) . '">' . $html . '</div>'
			. ( '' === $field['caption'] ? '' : '<figcaption>' . esc_html( $field['caption'] ) . '</figcaption>' ) . '</figure>';
	}

	/**
	 * Its script.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		return array( 'embed' );
	}
}
