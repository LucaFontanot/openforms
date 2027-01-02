<?php
/**
 * What all storage services do.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Saves the files of a message, and the message itself as a file.
 *
 * @internal
 */
trait Stores_Files {

	/**
	 * Store one file.
	 *
	 * @param string   $name  Name, safe for every storage.
	 * @param string   $bytes Content.
	 * @param string   $type  MIME type.
	 * @param Delivery $d     Delivery.
	 * @return array|\WP_Error The answer.
	 */
	abstract protected function put( $name, $bytes, $type, Delivery $d );

	/** Where the files go: values of the service. */
	abstract protected function place(): array;

	public function actions(): array {
		return array(
			'save' => array(
				'label'  => __( 'Save files', 'liberonda-forms' ),
				'fields' => array_merge(
					$this->place(),
					array(
						self::value(
							'what',
							__( 'What to save', 'liberonda-forms' ),
							'pick',
							array(
								'choices' => array(
									'both'    => __( 'Files of the visitor and the entry', 'liberonda-forms' ),
									'files'   => __( 'Only the files of the visitor', 'liberonda-forms' ),
									'message' => __( 'Only the entry', 'liberonda-forms' ),
								),
								'default' => 'both',
							)
						),
						self::value(
							'format',
							__( 'The entry as', 'liberonda-forms' ),
							'pick',
							array(
								'choices' => array(
									'txt'  => __( 'Text (.txt)', 'liberonda-forms' ),
									'json' => __( 'Data (.json)', 'liberonda-forms' ),
								),
								'default' => 'txt',
							)
						),
						self::value(
							'prefix',
							__( 'Start of each file name', 'liberonda-forms' ),
							'text',
							array(
								'default' => '{entry:id}-',
								'help'    => __( 'Keeps the files of two entries apart.', 'liberonda-forms' ),
							)
						),
					)
				),
			),
		);
	}

	public function send( Delivery $d ) {
		$what  = $d->get( 'what' );
		$start = Files::name( $d->get( 'prefix' ) );
		$count = 0;
		foreach ( 'message' === $what ? array() : $d->files() as $file ) {
			if ( $file['size'] > Files::MOST ) {
				/* translators: 1: name of a file, 2: size. */
				return self::no( sprintf( __( '%1$s is larger than %2$s and was not sent.', 'liberonda-forms' ), $file['name'], size_format( Files::MOST ) ) );
			}
			$bytes  = file_get_contents( $file['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$answer = false === $bytes ? self::no( __( 'A file can no longer be read.', 'liberonda-forms' ) ) : $this->put( Files::name( $start . $file['name'] ), $bytes, $file['type'], $d );
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			++$count;
		}
		if ( 'files' !== $what ) {
			$json   = 'json' === $d->get( 'format' );
			$bytes  = $json
				? wp_json_encode( Payload::entry( $d ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
				: $d->fill( "{form:title} #{entry:id}\n{entry:date}\n\n{all_fields}\n" );
			$answer = $this->put( Files::name( $start . __( 'entry', 'liberonda-forms' ) . ( $json ? '.json' : '.txt' ) ), $bytes, $json ? 'application/json' : 'text/plain; charset=utf-8', $d );
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			++$count;
		}
		/* translators: %d: number of files. */
		return $count ? sprintf( _n( '%d file saved.', '%d files saved.', $count, 'liberonda-forms' ), $count ) : __( 'This entry has no files.', 'liberonda-forms' );
	}
}
