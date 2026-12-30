<?php
/**
 * E-mails to start from.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

/**
 * "{field:@email}", "{field:@name}" and "{field:@date}" stand for the first field of that kind:
 * the panel writes the real key, and leaves out a sentence that needs a field the form does not have.
 */
class Mail_Starters {

	/** @return array[] { id, name, about, to owner|person, theme, subject, preheader, blocks, optin }. */
	public static function all() {
		$heading = static function ( $text ) {
			return array(
				'type' => 'heading',
				'text' => $text,
			);
		};
		$text    = static function ( ...$lines ) {
			return array(
				'type' => 'text',
				'html' => '<p>' . implode( '</p><p>', $lines ) . '</p>',
			);
		};
		$answers = static function ( $layout = 'table' ) {
			return array(
				'type'   => 'answers',
				'layout' => $layout,
			);
		};
		$button  = static function ( $label, $url ) {
			return array(
				'type'  => 'button',
				'label' => $label,
				'url'   => $url,
			);
		};
		$sign    = array(
			'type' => 'signature',
			'name' => '{site:name}',
			'role' => '{site:email}',
		);
		$line    = array( 'type' => 'divider' );
		$hello   = __( 'Hello {field:@name},', 'openforms' );
		$row     = static function ( $id, $to, $name, $about, $subject, $preheader, array $blocks, $theme = '', $optin = false ) {
			return compact( 'id', 'to', 'name', 'about', 'theme', 'subject', 'preheader', 'blocks', 'optin' );
		};
		return array(
			$row(
				'enquiry',
				'owner',
				__( 'New enquiry', 'openforms' ),
				__( 'All the answers and a button to open the entry.', 'openforms' ),
				__( '{form:title}: new message from {field:@name}', 'openforms' ),
				__( 'Received on {entry:date}', 'openforms' ),
				array(
					$heading( __( 'You have a new message', 'openforms' ) ),
					$text( __( 'Somebody filled in "{form:title}" on {entry:date}.', 'openforms' ) ),
					$answers(),
					$button( __( 'Open the entry', 'openforms' ), '{entry:link}' ),
				)
			),
			$row(
				'thanks',
				'person',
				__( 'Thank you', 'openforms' ),
				__( 'Says that the message arrived and repeats it.', 'openforms' ),
				__( 'We received your message', 'openforms' ),
				__( 'Here is a copy of what you sent us.', 'openforms' ),
				array(
					$heading( __( 'Thank you for writing to us', 'openforms' ) ),
					$text( $hello, __( 'we received your message and will reply as soon as we can. This is what you sent:', 'openforms' ) ),
					$answers( 'cards' ),
					$sign,
				),
				'ribbon'
			),
			$row(
				'booking',
				'person',
				__( 'Booking request', 'openforms' ),
				__( 'Confirms that the request arrived, not yet the booking.', 'openforms' ),
				__( 'Your booking request', 'openforms' ),
				__( 'We will confirm it shortly.', 'openforms' ),
				array(
					$heading( __( 'We have your request', 'openforms' ) ),
					$text( $hello, __( 'you asked to book for {field:@date}. We check whether the place is free and confirm it by e-mail: until then nothing is booked.', 'openforms' ) ),
					$answers(),
					$text( __( 'Something is wrong? Reply to this message.', 'openforms' ) ),
					$sign,
				),
				'ticket'
			),
			$row(
				'order',
				'person',
				__( 'Order summary', 'openforms' ),
				__( 'A tidy list of what was asked for.', 'openforms' ),
				__( 'Your order at {site:name}', 'openforms' ),
				__( 'Order number {entry:id}', 'openforms' ),
				array(
					$heading( __( 'Order {entry:id}', 'openforms' ) ),
					$text( $hello, __( 'thank you for your order of {entry:date}. Please check that everything is right.', 'openforms' ) ),
					$line,
					$answers(),
					$text( __( 'Keep this message: we need the order number if you write to us.', 'openforms' ) ),
				),
				'ledger'
			),
			$row(
				'newsletter',
				'person',
				__( 'Newsletter welcome', 'openforms' ),
				__( 'Leaves once the person has confirmed the address. The confirmation e-mail is switched on for you.', 'openforms' ),
				__( 'Welcome to {site:name}', 'openforms' ),
				__( 'You are on the list.', 'openforms' ),
				array(
					$heading( __( 'You are on the list', 'openforms' ) ),
					$text( $hello, __( 'your address is confirmed. From now on you get our news, and nothing else.', 'openforms' ) ),
					$button( __( 'Visit our site', 'openforms' ), '{site:url}' ),
					array(
						'type'  => 'social',
						'align' => 'start',
					),
				),
				'bulletin',
				true
			),
			$row(
				'job',
				'person',
				__( 'Job application', 'openforms' ),
				__( 'Tells the candidate what happens next.', 'openforms' ),
				__( 'Your application arrived', 'openforms' ),
				__( 'What happens next', 'openforms' ),
				array(
					$heading( __( 'We have your application', 'openforms' ) ),
					$text( $hello, __( 'thank you for your interest in working with us.', 'openforms' ) ),
					array(
						'type' => 'text',
						'html' => '<ol><li>' . __( 'We read every application with care.', 'openforms' ) . '</li><li>' . __( 'If your experience fits, we call you to arrange a talk.', 'openforms' ) . '</li><li>' . __( 'Either way, you hear from us.', 'openforms' ) . '</li></ol>',
					),
					$sign,
				),
				'letter'
			),
			$row(
				'support',
				'person',
				__( 'Support ticket', 'openforms' ),
				__( 'Gives a number to quote and repeats the problem.', 'openforms' ),
				__( 'Ticket {entry:id}: we are on it', 'openforms' ),
				__( 'Reply to this message to add something.', 'openforms' ),
				array(
					$heading( __( 'Ticket {entry:id} is open', 'openforms' ) ),
					$text( $hello, __( 'we received your request and are looking into it. To add something, reply to this message.', 'openforms' ) ),
					$answers( 'plain' ),
					$sign,
				),
				'margin'
			),
		);
	}
}
