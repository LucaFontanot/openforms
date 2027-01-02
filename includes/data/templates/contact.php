<?php
/**
 * Ready forms: contacts.
 *
 * @package Liberonda\Forms
 */

use Liberonda\Forms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'contact'     => array(
		'name'        => __( 'Contact', 'liberonda-forms' ),
		'description' => __( 'Name, e-mail and a message.', 'liberonda-forms' ),
		'words'       => __( 'contact us, message, write, question, information, simple', 'liberonda-forms' ),
		'preset'      => 'minimal',
		'fields'      => array(
			Kit::name(),
			Kit::email( array( 'width' => 'full' ) ),
			Kit::words( 'message', __( 'Message', 'liberonda-forms' ), array( 'required' => true, 'placeholder' => __( 'How can we help you?', 'liberonda-forms' ), 'rows' => 5 ) ),
		),
		'submit'      => __( 'Send', 'liberonda-forms' ),
		'subject'     => __( 'New message from {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We have received your message and will reply soon.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'We received your message', 'liberonda-forms' ),
			'title'   => __( 'Thank you for writing to us', 'liberonda-forms' ),
			'lines'   => array( __( 'we received your message and will reply as soon as we can. This is what you sent:', 'liberonda-forms' ) ),
			'answers' => array( 'message' ),
		),
	),
	'departments' => array(
		'name'        => __( 'Contact by topic', 'liberonda-forms' ),
		'description' => __( 'The person chooses a topic and sees only the questions about it.', 'liberonda-forms' ),
		'words'       => __( 'contact, department, office, sales, support, billing, press', 'liberonda-forms' ),
		'preset'      => 'cloud',
		'fields'      => array(
			Kit::pick(
				'topic',
				'radio',
				__( 'What is it about?', 'liberonda-forms' ),
				array(
					'sales'   => Kit::choice( __( 'Prices and offers', 'liberonda-forms' ), 'tag' ),
					'support' => Kit::choice( __( 'Help with a purchase', 'liberonda-forms' ), 'life-buoy' ),
					'billing' => Kit::choice( __( 'Invoices and payments', 'liberonda-forms' ), 'receipt' ),
					'other'   => Kit::choice( __( 'Something else', 'liberonda-forms' ), 'message-circle' ),
				),
				array( 'required' => true, 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' )
			),
			Kit::field( 'order_number', 'text', __( 'Order number', 'liberonda-forms' ), array( 'help' => __( 'It is in the e-mail that confirmed your order.', 'liberonda-forms' ), 'icon' => 'package', 'logic' => Kit::show( 'topic', 'support' ) ) ),
			Kit::field( 'invoice_number', 'text', __( 'Invoice number', 'liberonda-forms' ), array( 'icon' => 'hash', 'logic' => Kit::show( 'topic', 'billing' ) ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone(),
			Kit::words( 'message', __( 'Message', 'liberonda-forms' ), array( 'required' => true ) ),
		),
		'submit'      => __( 'Send', 'liberonda-forms' ),
		'subject'     => __( '{field:topic}: message from {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. Your message is on its way to the right person.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'We received your message', 'liberonda-forms' ),
			'title'   => __( 'Thank you for writing to us', 'liberonda-forms' ),
			'lines'   => array( __( 'we received your message and will reply as soon as we can. This is what you sent:', 'liberonda-forms' ) ),
			'answers' => array( 'topic', 'message' ),
			'theme'   => 'ribbon',
		),
	),
	'callback'    => array(
		'name'        => __( 'Call me back', 'liberonda-forms' ),
		'description' => __( 'A phone number and the best moment to call.', 'liberonda-forms' ),
		'words'       => __( 'phone, call, callback, ring, contact', 'liberonda-forms' ),
		'preset'      => 'filled',
		'fields'      => array(
			Kit::name(),
			Kit::phone( array( 'required' => true, 'width' => 'full' ) ),
			Kit::field( 'day', 'date', __( 'Best day', 'liberonda-forms' ), array( 'width' => 'half', 'icon' => 'calendar', 'min' => 'today', 'max' => '+30 days', 'blocked_days' => array( 'd6', 'd0' ) ) ),
			Kit::pick( 'moment', 'select', __( 'Best time', 'liberonda-forms' ), array( 'morning' => __( 'Morning', 'liberonda-forms' ), 'noon' => __( 'Around noon', 'liberonda-forms' ), 'afternoon' => __( 'Afternoon', 'liberonda-forms' ), 'evening' => __( 'Early evening', 'liberonda-forms' ) ), array( 'width' => 'half', 'icon' => 'clock', 'placeholder' => __( 'Any time', 'liberonda-forms' ) ) ),
			Kit::field( 'topic', 'text', __( 'What would you like to talk about?', 'liberonda-forms' ), array( 'maxlength' => 150, 'icon' => 'message-circle' ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'help' => __( 'Only if you want a confirmation in writing.', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Call me back', 'liberonda-forms' ),
		'subject'     => __( 'Call {field:name} back', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We will call you at {field:phone}.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'We will call you back', 'liberonda-forms' ),
			'title'   => __( 'We will call you back', 'liberonda-forms' ),
			'lines'   => array( __( 'we have your number, {field:phone}, and will call you as soon as we can.', 'liberonda-forms' ) ),
			'theme'   => 'plain',
		),
	),
	'partnership' => array(
		'name'        => __( 'Partnership proposal', 'liberonda-forms' ),
		'description' => __( 'For companies that want to work with you.', 'liberonda-forms' ),
		'words'       => __( 'partner, reseller, affiliate, supplier, collaboration, company', 'liberonda-forms' ),
		'preset'      => 'corporate',
		'fields'      => array(
			Kit::field( 'company', 'text', __( 'Company', 'liberonda-forms' ), array( 'required' => true, 'autocomplete' => 'organization', 'width' => 'half', 'icon' => 'building-2' ) ),
			Kit::field( 'website', 'url', __( 'Website', 'liberonda-forms' ), array( 'width' => 'half', 'icon' => 'globe', 'placeholder' => 'https://…' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone(),
			Kit::pick( 'kind', 'checkboxes', __( 'Kind of partnership', 'liberonda-forms' ), array( 'resell' => __( 'Selling your products', 'liberonda-forms' ), 'supply' => __( 'Supplying you', 'liberonda-forms' ), 'project' => __( 'A project together', 'liberonda-forms' ), 'content' => __( 'Articles, videos or events', 'liberonda-forms' ) ), array( 'required' => true, 'layout' => '2' ) ),
			Kit::words( 'proposal', __( 'Tell us about your idea', 'liberonda-forms' ), array( 'required' => true, 'rows' => 5 ) ),
			Kit::field( 'presentation', 'file', __( 'Presentation', 'liberonda-forms' ), array( 'kinds' => array( 'document', 'slides' ), 'max_size' => '10', 'help' => __( 'If you have one: a document or slides, up to 10 MB.', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Send the proposal', 'liberonda-forms' ),
		'subject'     => __( 'Partnership proposal from {field:company}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you for your proposal. We read all of them and reply when it fits our plans.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'We received your proposal', 'liberonda-forms' ),
			'title'   => __( 'Thank you for your proposal', 'liberonda-forms' ),
			'lines'   => array( __( 'we received the proposal of {field:company}. The right person will read it and get in touch with you.', 'liberonda-forms' ) ),
			'theme'   => 'bulletin',
		),
	),
	'press'       => array(
		'name'        => __( 'Press request', 'liberonda-forms' ),
		'description' => __( 'For journalists: interview, pictures or information, and the deadline.', 'liberonda-forms' ),
		'words'       => __( 'press, media, journalist, interview, news', 'liberonda-forms' ),
		'preset'      => 'editorial',
		'fields'      => array(
			Kit::name(),
			Kit::field( 'outlet', 'text', __( 'Newspaper, channel or site', 'liberonda-forms' ), array( 'required' => true, 'icon' => 'newspaper' ) ),
			Kit::email(),
			Kit::phone(),
			Kit::pick( 'request', 'radio', __( 'What do you need?', 'liberonda-forms' ), array( 'interview' => __( 'An interview', 'liberonda-forms' ), 'pictures' => __( 'Pictures and logo', 'liberonda-forms' ), 'facts' => __( 'Facts and figures', 'liberonda-forms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::field( 'deadline', 'date', __( 'Your deadline', 'liberonda-forms' ), array( 'required' => true, 'min' => 'today', 'icon' => 'calendar-clock' ) ),
			Kit::words( 'questions', __( 'Subject and questions', 'liberonda-forms' ), array( 'required' => true ) ),
		),
		'submit'      => __( 'Send the request', 'liberonda-forms' ),
		'subject'     => __( 'Press request from {field:outlet}, by {field:deadline}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We know that deadlines are short and will answer as fast as we can.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'We received your press request', 'liberonda-forms' ),
			'title'   => __( 'Your request is with us', 'liberonda-forms' ),
			'lines'   => array( __( 'we received your request and have noted your deadline: {field:deadline}.', 'liberonda-forms' ) ),
			'answers' => array( 'request', 'questions' ),
			'theme'   => 'margin',
		),
	),
);
