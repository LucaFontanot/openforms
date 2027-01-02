<?php
/**
 * The five documents to start from.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

defined( 'ABSPATH' ) || exit;

/**
 * A look, and the blocks that fill it when the owner has not changed them. The editor shows the
 * same list.
 */
class Pdf_Starters {

	const NAMES = array( 'letter', 'summary', 'certificate', 'ticket', 'contract' );

	private static function block( $id, $type, array $more = array() ) {
		return array( 'id' => $id, 'type' => $type ) + $more; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	}

	/** Everything the editor shows: name => { label, text, set, blocks }. */
	public static function all() {
		return array(
			'letter'      => array(
				'label'  => __( 'Letter', 'liberonda-forms' ),
				'text'   => __( 'Your paper: logo, a greeting, what the person sent and your closing.', 'liberonda-forms' ),
				'set'    => array( 'font' => 'serif', 'landscape' => false, 'color' => '#0f4a3c', 'margin' => 24, 'numbers' => true ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				'blocks' => array(
					self::block( 'p1', 'text', array( 'html' => '<p>{entry:day}</p>', 'align' => 'end' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
					self::block( 'p2', 'heading', array( 'text' => __( 'Thank you for writing to us', 'liberonda-forms' ) ) ),
					self::block( 'p3', 'text', array( 'html' => '<p>' . __( 'Hello,', 'liberonda-forms' ) . '</p><p>' . __( 'we have received your request. This is what you told us, for your records.', 'liberonda-forms' ) . '</p>' ) ),
					self::block( 'p4', 'answers' ),
					self::block( 'p5', 'text', array( 'html' => '<p>' . __( 'We will be in touch soon.', 'liberonda-forms' ) . '</p><p>' . __( 'Kind regards,', 'liberonda-forms' ) . '<br><strong>{site:name}</strong></p>' ) ),
				),
			),
			'summary'     => array(
				'label'  => __( 'Summary', 'liberonda-forms' ),
				'text'   => __( 'All answers in a clear table, with number and date.', 'liberonda-forms' ),
				'set'    => array( 'font' => 'sans', 'landscape' => false, 'color' => '#1d4ed8', 'margin' => 18, 'numbers' => true ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				'blocks' => array(
					self::block( 'p1', 'answers' ),
				),
			),
			'certificate' => array(
				'label'  => __( 'Certificate', 'liberonda-forms' ),
				'text'   => __( 'A framed page with the name in large letters.', 'liberonda-forms' ),
				'set'    => array( 'font' => 'display', 'landscape' => true, 'color' => '#8a6a1f', 'margin' => 24, 'numbers' => false ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				'blocks' => array(
					self::block( 'p1', 'text', array( 'html' => '<p>' . __( 'This is to certify that', 'liberonda-forms' ) . '</p>', 'align' => 'center' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
					self::block( 'p2', 'heading', array( 'text' => '{field:name}', 'align' => 'center', 'size' => 'large' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
					self::block( 'p3', 'text', array( 'html' => '<p>' . __( 'took part in', 'liberonda-forms' ) . '<br><strong>{form:title}</strong></p><p>{entry:day}</p>', 'align' => 'center' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				),
			),
			'ticket'      => array(
				'label'  => __( 'Ticket or receipt', 'liberonda-forms' ),
				'text'   => __( 'A stub with a QR code to show at the door.', 'liberonda-forms' ),
				'set'    => array( 'font' => 'sans', 'landscape' => false, 'color' => '#c2410c', 'margin' => 16, 'numbers' => true ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				'blocks' => array(
					self::block( 'p1', 'answers' ),
					self::block( 'p2', 'qr', array( 'text' => '{site:url} {entry:id}', 'align' => 'center' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				),
			),
			'contract'    => array(
				'label'  => __( 'Contract', 'liberonda-forms' ),
				'text'   => __( 'Numbered pages, your terms and room to sign.', 'liberonda-forms' ),
				'set'    => array( 'font' => 'serif', 'landscape' => false, 'color' => '#1f2937', 'margin' => 22, 'numbers' => true ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				'blocks' => array(
					self::block( 'p1', 'heading', array( 'text' => __( 'The parties', 'liberonda-forms' ) ) ),
					self::block( 'p2', 'text', array( 'html' => '<p>' . __( 'This agreement is made on {entry:day} between {site:name} and the person named below.', 'liberonda-forms' ) . '</p>' ) ),
					self::block( 'p3', 'answers' ),
					self::block( 'p4', 'heading', array( 'text' => __( 'Terms', 'liberonda-forms' ) ) ),
					self::block( 'p5', 'text', array( 'html' => '<p>' . __( 'Write your terms here.', 'liberonda-forms' ) . '</p>' ) ),
					self::block( 'p6', 'signature' ),
				),
			),
		);
	}
}
