<?php
/**
 * Files.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Fields;
use Liberonda\Forms\Icons;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Upload_Rules;
use Liberonda\Forms\Upload_Store;
use Liberonda\Forms\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * One file or several. With the script they arrive before the form is sent; without it, with it.
 */
class File extends Input {

	use Probes;

	/** Type key. */
	public function type(): string {
		return 'file';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'File upload', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'file';
	}

	/** A file cannot come from an address. */
	public function prefillable(): bool {
		return false;
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array(
				'key'     => 'kinds',
				'type'    => 'checks',
				'label'   => __( 'Accepted files', 'liberonda-forms' ),
				'choices' => array(
					'image'    => __( 'Pictures (JPG, PNG, WebP, HEIC…)', 'liberonda-forms' ),
					'document' => __( 'Documents (PDF, Word, text…)', 'liberonda-forms' ),
					'sheet'    => __( 'Spreadsheets (Excel, CSV…)', 'liberonda-forms' ),
					'slides'   => __( 'Presentations (PowerPoint…)', 'liberonda-forms' ),
					'audio'    => __( 'Audio (MP3, WAV…)', 'liberonda-forms' ),
					'video'    => __( 'Video (MP4, MOV…)', 'liberonda-forms' ),
					'archive'  => __( 'Archives (ZIP, RAR…)', 'liberonda-forms' ),
				),
				'default' => array( 'image', 'document' ),
				'group'   => 'content',
			),
			array( 'key' => 'extensions', 'type' => 'text', 'label' => __( 'Other extensions', 'liberonda-forms' ), 'help' => __( 'For example dwg, psd. Files that can run, and web pages, are always refused.', 'liberonda-forms' ), 'default' => '', 'group' => 'content' ),
			array( 'key' => 'max_files', 'type' => 'number', 'label' => __( 'Most files', 'liberonda-forms' ), 'default' => 1, 'min' => 1, 'max' => 50, 'group' => 'limits' ),
			array( 'key' => 'min_files', 'type' => 'number', 'label' => __( 'Fewest files', 'liberonda-forms' ), 'default' => 0, 'min' => 0, 'max' => 50, 'group' => 'limits' ),
			array( 'key' => 'max_size', 'type' => 'text', 'label' => __( 'Largest file, in MB', 'liberonda-forms' ), 'help' => __( 'Large files arrive in pieces, so the limit of the server for uploads does not count.', 'liberonda-forms' ), 'default' => '10', 'group' => 'limits' ),
			array( 'key' => 'max_side', 'type' => 'number', 'label' => __( 'Make pictures no larger than, in pixels', 'liberonda-forms' ), 'help' => __( 'The longest side. They are made smaller before they leave the phone. 0 leaves them as they are.', 'liberonda-forms' ), 'default' => 0, 'min' => 0, 'max' => 10000, 'group' => 'limits' ),
			array(
				'key'     => 'camera',
				'type'    => 'select',
				'label'   => __( 'Camera button on phones', 'liberonda-forms' ),
				'choices' => array(
					'none'        => __( 'None', 'liberonda-forms' ),
					'environment' => __( 'Camera on the back', 'liberonda-forms' ),
					'user'        => __( 'Camera on the front', 'liberonda-forms' ),
				),
				'default' => 'none',
				'group'   => 'content',
			),
			array( 'key' => 'drop_text', 'type' => 'text', 'label' => __( 'Words in the box', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'content' ),
			array( 'key' => 'attach', 'type' => 'toggle', 'label' => __( 'Attach the files to the e-mail for you', 'liberonda-forms' ), 'help' => __( 'Up to 15 MB together. Without this the e-mail has a link to each file.', 'liberonda-forms' ), 'default' => false, 'group' => 'advanced' ),
			array( 'key' => 'media', 'type' => 'toggle', 'label' => __( 'Copy the files to the media library', 'liberonda-forms' ), 'help' => __( 'Files in the library are public: anyone with their address can open them. The copy is deleted with the entry.', 'liberonda-forms' ), 'default' => false, 'group' => 'advanced' ),
		);
	}

	/** Number settings. */
	protected function numbers(): array {
		return array(
			'max_files' => 'whole',
			'min_files' => 'whole',
			'max_side'  => 'whole',
			'max_size'  => 'decimal',
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field             = parent::sanitize_config( $field );
		$field['max_size'] = $this->keep_number( $field, 'max_size', '10' );
		foreach ( array(
			'max_files' => array( 1, 50 ),
			'min_files' => array( 0, 50 ),
			'max_side'  => array( 0, 10000 ),
		) as $key => $limits ) {
			$field[ $key ] = is_int( $field[ $key ] ) ? max( $limits[0], min( $limits[1], $field[ $key ] ) ) : $field[ $key ];
		}

		return $field;
	}

	/**
	 * Settings that let no file in.
	 *
	 * @param array $field Clean field.
	 */
	public function problems( array $field ): array {
		$out = parent::problems( $field );
		if ( ! Upload_Rules::extensions( $field ) ) {
			/* translators: %s: field label. */
			$out['kinds'] = sprintf( __( 'The field "%s" accepts no kind of file.', 'liberonda-forms' ), Fields::called( $field ) );
		}
		foreach ( preg_split( '/[\s,;.*]+/', strtolower( $field['extensions'] ), -1, PREG_SPLIT_NO_EMPTY ) as $extension ) {
			if ( Upload_Rules::never( $extension ) ) {
				/* translators: 1: field label, 2: extension of a file. */
				$out['extensions'] = sprintf( __( 'The field "%1$s": files that end in .%2$s are never accepted, for the safety of the site.', 'liberonda-forms' ), Fields::called( $field ), $extension );
			}
		}
		if ( ! $out && $field['min_files'] > $field['max_files'] ) {
			/* translators: %s: field label. */
			$out['min_files'] = sprintf( __( 'The field "%s" asks for more files than it accepts.', 'liberonda-forms' ), Fields::called( $field ) );
		}

		return $out;
	}

	/** Most files of a field. */
	public function most( array $field ): int {
		return max( 1, min( 50, $this->number_setting( $field, 'max_files', 1 ) ) );
	}

	/** Fewest files once there is one. */
	private function least( array $field ): int {
		return min( $this->most( $field ), $this->number_setting( $field, 'min_files', 0 ) );
	}

	/**
	 * Why a file is refused.
	 *
	 * @param string $code  kind, size, many, few or failed.
	 * @param array  $field Field.
	 * @return string
	 */
	public function refusal( $code, array $field ): string {
		switch ( $code ) {
			case 'kind':
				/* translators: %s: list of extensions. */
				$text = sprintf( __( 'This kind of file is not accepted. These are: %s.', 'liberonda-forms' ), implode( ', ', Upload_Rules::extensions( $field ) ) );
				break;
			case 'size':
				/* translators: %s: size, such as 10 MB. */
				$text = sprintf( __( 'This file is too large. The limit is %s.', 'liberonda-forms' ), size_format( Uploads::largest( $field ), Uploads::largest( $field ) % MB_IN_BYTES ? 1 : 0 ) );
				break;
			case 'many':
				$most = $this->most( $field );
				/* translators: %d: number of files. */
				$text = sprintf( _n( 'Send no more than %d file.', 'Send no more than %d files.', $most, 'liberonda-forms' ), $most );
				break;
			case 'few':
				$least = $this->least( $field );
				/* translators: %d: number of files. */
				$text = sprintf( _n( 'Send at least %d file.', 'Send at least %d files.', $least, 'liberonda-forms' ), $least );
				break;
			default:
				return __( 'A file did not arrive. Choose it again.', 'liberonda-forms' );
		}

		return $this->error( $field, $code, $text );
	}

	/**
	 * The files that are there, by their random names. Anything else is a mark that check() reads.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$out  = array();
		$list = array_slice( array_values( is_array( $raw ) ? $raw : array( $raw ) ), 0, 100 );
		foreach ( $list as $item ) {
			$item = self::clean( $item );
			if ( preg_match( '~^!(many|size|kind|failed):~', $item ) ) {
				$out[] = Schema::line( $item );
			} elseif ( '' !== $item ) {
				$found = Uploads::read( $item );
				$row   = $found ? Upload_Store::get( (string) key( $found ) ) : null;
				$own   = $row && 'part' !== $row['status'] && $row['field_key'] === $field['key'];
				$out[] = $own ? $row['uid'] . '/' . $row['name'] : '!failed:';
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Whole files only, not too many and not too few.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		foreach ( (array) $value as $item ) {
			if ( preg_match( '~^!(many|size|kind|failed):(.*)$~Ds', (string) $item, $m ) ) {
				return array( $m[1] => ( '' === $m[2] || 'many' === $m[1] ? '' : $m[2] . ': ' ) . $this->refusal( $m[1], $field ) );
			}
		}
		if ( count( (array) $value ) > $this->most( $field ) ) {
			return array( 'many' => $this->refusal( 'many', $field ) );
		}
		if ( count( (array) $value ) < $this->least( $field ) ) {
			return array( 'few' => $this->refusal( 'few', $field ) );
		}

		return array();
	}

	/**
	 * In the panel files can be taken away, never added.
	 *
	 * @param mixed $value New value.
	 * @param mixed $old   Stored value.
	 */
	public function revised( $value, $old ) {
		return array_values( array_intersect( (array) $old, (array) $value ) );
	}

	/** What to say when there is none. */
	protected function missing(): string {
		return __( 'Choose a file.', 'liberonda-forms' );
	}

	/** Errors with a text of the owner's. */
	public function error_codes(): array {
		return self::named( array( 'kind', 'size', 'few', 'many' ) );
	}

	/** Several controls once a file is there. */
	public function is_group(): bool {
		return false;
	}

	/**
	 * Limits and words for the script.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		$messages = array( 'required' => $this->error( $field, 'required', $this->missing() ) );
		foreach ( array( 'kind', 'size', 'many', 'few', 'failed' ) as $code ) {
			$messages[ $code ] = $this->refusal( $code, $field );
		}

		return array(
			'data'     => array(
				'extensions' => Upload_Rules::extensions( $field ),
				'bytes'      => Uploads::largest( $field ),
				'most'       => $this->most( $field ),
				'least'      => $this->least( $field ),
				'side'       => (int) $this->number_setting( $field, 'max_side', 0 ),
			),
			'messages' => $messages,
			'words'    => array(
				/* translators: %s: name of a file. */
				'fileRemove'  => __( 'Remove %s', 'liberonda-forms' ),
				/* translators: %s: name of a file. */
				'fileRetry'   => __( 'Try again: %s', 'liberonda-forms' ),
				'fileAgain'   => __( 'Try again', 'liberonda-forms' ),
				/* translators: %s: name of a file. */
				'fileDone'    => __( '%s was uploaded.', 'liberonda-forms' ),
				/* translators: %s: name of a file. */
				'fileGone'    => __( '%s was removed.', 'liberonda-forms' ),
				'fileWait'    => __( 'Wait until the files have arrived.', 'liberonda-forms' ),
				'fileFix'     => __( 'Remove the files that did not arrive, or try them again.', 'liberonda-forms' ),
				'filePreview' => __( 'Preview: the file stays on this computer.', 'liberonda-forms' ),
				'fileUnits'   => array( __( 'KB', 'liberonda-forms' ), __( 'MB', 'liberonda-forms' ) ),
			),
		);
	}

	/**
	 * A file input inside a box to drop files on. Files that arrived already can be kept.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$most   = $this->most( $field );
		$accept = '.' . implode( ',.', Upload_Rules::extensions( $field ) );
		$here   = '';
		foreach ( array_filter( (array) $value, 'is_string' ) as $item ) {
			foreach ( Uploads::read( $item ) as $uid => $name ) {
				$here .= '<label class="lbf-choice lbf-file-kept"><input type="checkbox" checked form="' . esc_attr( $ctx['form'] ) . '" name="' . esc_attr( $ctx['name'] ) . '[]" value="' . self::val( $uid . '/' . $name ) . '"> <span>' . esc_html( $name ) . '</span></label>';
			}
		}
		$ctx['name'] .= '[]';
		if ( '' !== $here ) {
			// The browser would ask for one more.
			$ctx['required'] = false;
		}
		$id                 = $ctx['id'] . '-limits';
		$ctx['describedby'] = trim( $ctx['describedby'] . ' ' . $id );
		$size               = size_format( Uploads::largest( $field ), Uploads::largest( $field ) % MB_IN_BYTES ? 1 : 0 );
		$names              = array_map( 'strtoupper', Upload_Rules::extensions( $field ) );
		$kinds              = count( $names ) > 8 ? implode( ', ', array_slice( $names, 0, 8 ) ) . '…' : implode( ', ', $names );
		/* translators: 1: kinds of files, 2: size, such as 10 MB. */
		$limits = sprintf( __( '%1$s, up to %2$s', 'liberonda-forms' ), $kinds, $size );
		if ( $most > 1 ) {
			/* translators: 1: kinds of files and their size, 2: number of files. */
			$limits = sprintf( __( '%1$s each, no more than %2$d files', 'liberonda-forms' ), $limits, $most );
		}
		$input = '<input type="file" ' . trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $ctx, array( 'class' => 'lbf-file-input', 'accept' => $accept, 'multiple' => $most > 1 ) ) ) . '>';
		$words = '' !== $field['drop_text'] ? $field['drop_text'] : ( $most > 1 ? __( 'Drop files here, or choose them', 'liberonda-forms' ) : __( 'Drop a file here, or choose it', 'liberonda-forms' ) );
		$shot  = 'none' === $field['camera'] ? '' : '<button type="button" class="lbf-file-camera lbf-box" data-lbf-camera="' . esc_attr( $field['camera'] ) . '" hidden>' . Icons::svg( 'camera' ) . '<span>' . esc_html__( 'Take a picture', 'liberonda-forms' ) . '</span></button>';

		return '<span class="lbf-files" data-lbf-files="' . esc_attr( $ctx['name'] ) . '">' . $here
			. '<span class="lbf-drop lbf-box">' . Icons::svg( 'upload', array( 'class' => 'lbf-drop-icon' ) ) . '<span class="lbf-drop-words" aria-hidden="true">' . esc_html( $words ) . '</span>' . $input
			. '<span class="lbf-drop-limits" id="' . esc_attr( $id ) . '">' . esc_html( $limits ) . '</span></span>' . $shot
			. '<span class="lbf-file-list" role="list"></span><span class="lbf-sr" aria-live="polite"></span></span>';
	}

	/**
	 * Names of the files.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return implode( "\n", Uploads::read( $value ) );
	}

	/**
	 * Its script.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		return array( 'upload' );
	}
}
