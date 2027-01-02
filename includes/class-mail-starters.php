<?php
/**
 * E-mails to start from.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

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
		$hello   = __( 'Hello {field:@name},', 'liberonda-forms' );
		$row     = static function ( $id, $to, $name, $about, $subject, $preheader, array $blocks, $theme = '', $optin = false ) {
			return compact( 'id', 'to', 'name', 'about', 'theme', 'subject', 'preheader', 'blocks', 'optin' );
		};
		return array(
			$row(
				'enquiry',
				'owner',
				__( 'New enquiry', 'liberonda-forms' ),
				__( 'All the answers and a button to open the entry.', 'liberonda-forms' ),
				__( '{form:title}: new message from {field:@name}', 'liberonda-forms' ),
				__( 'Received on {entry:date}', 'liberonda-forms' ),
				array(
					$heading( __( 'You have a new message', 'liberonda-forms' ) ),
					$text( __( 'Somebody filled in "{form:title}" on {entry:date}.', 'liberonda-forms' ) ),
					$answers(),
					$button( __( 'Open the entry', 'liberonda-forms' ), '{entry:link}' ),
				)
			),
			$row(
				'thanks',
				'person',
				__( 'Thank you', 'liberonda-forms' ),
				__( 'Says that the message arrived and repeats it.', 'liberonda-forms' ),
				__( 'We received your message', 'liberonda-forms' ),
				__( 'Here is a copy of what you sent us.', 'liberonda-forms' ),
				array(
					$heading( __( 'Thank you for writing to us', 'liberonda-forms' ) ),
					$text( $hello, __( 'we received your message and will reply as soon as we can. This is what you sent:', 'liberonda-forms' ) ),
					$answers( 'cards' ),
					$sign,
				),
				'ribbon'
			),
			$row(
				'booking',
				'person',
				__( 'Booking request', 'liberonda-forms' ),
				__( 'Confirms that the request arrived, not yet the booking.', 'liberonda-forms' ),
				__( 'Your booking request', 'liberonda-forms' ),
				__( 'We will confirm it shortly.', 'liberonda-forms' ),
				array(
					$heading( __( 'We have your request', 'liberonda-forms' ) ),
					$text( $hello, __( 'you asked to book for {field:@date}. We check whether the place is free and confirm it by e-mail: until then nothing is booked.', 'liberonda-forms' ) ),
					$answers(),
					$text( __( 'Something is wrong? Reply to this message.', 'liberonda-forms' ) ),
					$sign,
				),
				'ticket'
			),
			$row(
				'order',
				'person',
				__( 'Order summary', 'liberonda-forms' ),
				__( 'A tidy list of what was asked for.', 'liberonda-forms' ),
				__( 'Your order at {site:name}', 'liberonda-forms' ),
				__( 'Order number {entry:id}', 'liberonda-forms' ),
				array(
					$heading( __( 'Order {entry:id}', 'liberonda-forms' ) ),
					$text( $hello, __( 'thank you for your order of {entry:date}. Please check that everything is right.', 'liberonda-forms' ) ),
					$line,
					$answers(),
					$text( __( 'Keep this message: we need the order number if you write to us.', 'liberonda-forms' ) ),
				),
				'ledger'
			),
			$row(
				'newsletter',
				'person',
				__( 'Newsletter welcome', 'liberonda-forms' ),
				__( 'Leaves once the person has confirmed the address. The confirmation e-mail is switched on for you.', 'liberonda-forms' ),
				__( 'Welcome to {site:name}', 'liberonda-forms' ),
				__( 'You are on the list.', 'liberonda-forms' ),
				array(
					$heading( __( 'You are on the list', 'liberonda-forms' ) ),
					$text( $hello, __( 'your address is confirmed. From now on you get our news, and nothing else.', 'liberonda-forms' ) ),
					$button( __( 'Visit our site', 'liberonda-forms' ), '{site:url}' ),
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
				__( 'Job application', 'liberonda-forms' ),
				__( 'Tells the candidate what happens next.', 'liberonda-forms' ),
				__( 'Your application arrived', 'liberonda-forms' ),
				__( 'What happens next', 'liberonda-forms' ),
				array(
					$heading( __( 'We have your application', 'liberonda-forms' ) ),
					$text( $hello, __( 'thank you for your interest in working with us.', 'liberonda-forms' ) ),
					array(
						'type' => 'text',
						'html' => '<ol><li>' . __( 'We read every application with care.', 'liberonda-forms' ) . '</li><li>' . __( 'If your experience fits, we call you to arrange a talk.', 'liberonda-forms' ) . '</li><li>' . __( 'Either way, you hear from us.', 'liberonda-forms' ) . '</li></ol>',
					),
					$sign,
				),
				'letter'
			),
			$row(
				'support',
				'person',
				__( 'Support ticket', 'liberonda-forms' ),
				__( 'Gives a number to quote and repeats the problem.', 'liberonda-forms' ),
				__( 'Ticket {entry:id}: we are on it', 'liberonda-forms' ),
				__( 'Reply to this message to add something.', 'liberonda-forms' ),
				array(
					$heading( __( 'Ticket {entry:id} is open', 'liberonda-forms' ) ),
					$text( $hello, __( 'we received your request and are looking into it. To add something, reply to this message.', 'liberonda-forms' ) ),
					$answers( 'plain' ),
					$sign,
				),
				'margin'
			),
		);
	}
}
