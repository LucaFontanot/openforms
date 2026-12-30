<?php
/**
 * Ready forms: contacts.
 *
 * @package OpenForms
 */

use OpenForms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'contact'     => array(
		'name'        => __( 'Contact', 'openforms' ),
		'description' => __( 'Name, e-mail and a message.', 'openforms' ),
		'words'       => __( 'contact us, message, write, question, information, simple', 'openforms' ),
		'preset'      => 'minimal',
		'fields'      => array(
			Kit::name(),
			Kit::email( array( 'width' => 'full' ) ),
			Kit::words( 'message', __( 'Message', 'openforms' ), array( 'required' => true, 'placeholder' => __( 'How can we help you?', 'openforms' ), 'rows' => 5 ) ),
		),
		'submit'      => __( 'Send', 'openforms' ),
		'subject'     => __( 'New message from {field:name}', 'openforms' ),
		'thanks'      => __( 'Thank you. We have received your message and will reply soon.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'We received your message', 'openforms' ),
			'title'   => __( 'Thank you for writing to us', 'openforms' ),
			'lines'   => array( __( 'we received your message and will reply as soon as we can. This is what you sent:', 'openforms' ) ),
			'answers' => array( 'message' ),
		),
	),
	'departments' => array(
		'name'        => __( 'Contact by topic', 'openforms' ),
		'description' => __( 'The person chooses a topic and sees only the questions about it.', 'openforms' ),
		'words'       => __( 'contact, department, office, sales, support, billing, press', 'openforms' ),
		'preset'      => 'cloud',
		'fields'      => array(
			Kit::pick(
				'topic',
				'radio',
				__( 'What is it about?', 'openforms' ),
				array(
					'sales'   => Kit::choice( __( 'Prices and offers', 'openforms' ), 'tag' ),
					'support' => Kit::choice( __( 'Help with a purchase', 'openforms' ), 'life-buoy' ),
					'billing' => Kit::choice( __( 'Invoices and payments', 'openforms' ), 'receipt' ),
					'other'   => Kit::choice( __( 'Something else', 'openforms' ), 'message-circle' ),
				),
				array( 'required' => true, 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' )
			),
			Kit::field( 'order_number', 'text', __( 'Order number', 'openforms' ), array( 'help' => __( 'It is in the e-mail that confirmed your order.', 'openforms' ), 'icon' => 'package', 'logic' => Kit::show( 'topic', 'support' ) ) ),
			Kit::field( 'invoice_number', 'text', __( 'Invoice number', 'openforms' ), array( 'icon' => 'hash', 'logic' => Kit::show( 'topic', 'billing' ) ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone(),
			Kit::words( 'message', __( 'Message', 'openforms' ), array( 'required' => true ) ),
		),
		'submit'      => __( 'Send', 'openforms' ),
		'subject'     => __( '{field:topic}: message from {field:name}', 'openforms' ),
		'thanks'      => __( 'Thank you. Your message is on its way to the right person.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'We received your message', 'openforms' ),
			'title'   => __( 'Thank you for writing to us', 'openforms' ),
			'lines'   => array( __( 'we received your message and will reply as soon as we can. This is what you sent:', 'openforms' ) ),
			'answers' => array( 'topic', 'message' ),
			'theme'   => 'ribbon',
		),
	),
	'callback'    => array(
		'name'        => __( 'Call me back', 'openforms' ),
		'description' => __( 'A phone number and the best moment to call.', 'openforms' ),
		'words'       => __( 'phone, call, callback, ring, contact', 'openforms' ),
		'preset'      => 'filled',
		'fields'      => array(
			Kit::name(),
			Kit::phone( array( 'required' => true, 'width' => 'full' ) ),
			Kit::field( 'day', 'date', __( 'Best day', 'openforms' ), array( 'width' => 'half', 'icon' => 'calendar', 'min' => 'today', 'max' => '+30 days', 'blocked_days' => array( 'd6', 'd0' ) ) ),
			Kit::pick( 'moment', 'select', __( 'Best time', 'openforms' ), array( 'morning' => __( 'Morning', 'openforms' ), 'noon' => __( 'Around noon', 'openforms' ), 'afternoon' => __( 'Afternoon', 'openforms' ), 'evening' => __( 'Early evening', 'openforms' ) ), array( 'width' => 'half', 'icon' => 'clock', 'placeholder' => __( 'Any time', 'openforms' ) ) ),
			Kit::field( 'topic', 'text', __( 'What would you like to talk about?', 'openforms' ), array( 'maxlength' => 150, 'icon' => 'message-circle' ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'help' => __( 'Only if you want a confirmation in writing.', 'openforms' ) ) ),
		),
		'submit'      => __( 'Call me back', 'openforms' ),
		'subject'     => __( 'Call {field:name} back', 'openforms' ),
		'thanks'      => __( 'Thank you. We will call you at {field:phone}.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'We will call you back', 'openforms' ),
			'title'   => __( 'We will call you back', 'openforms' ),
			'lines'   => array( __( 'we have your number, {field:phone}, and will call you as soon as we can.', 'openforms' ) ),
			'theme'   => 'plain',
		),
	),
	'partnership' => array(
		'name'        => __( 'Partnership proposal', 'openforms' ),
		'description' => __( 'For companies that want to work with you.', 'openforms' ),
		'words'       => __( 'partner, reseller, affiliate, supplier, collaboration, company', 'openforms' ),
		'preset'      => 'corporate',
		'fields'      => array(
			Kit::field( 'company', 'text', __( 'Company', 'openforms' ), array( 'required' => true, 'autocomplete' => 'organization', 'width' => 'half', 'icon' => 'building-2' ) ),
			Kit::field( 'website', 'url', __( 'Website', 'openforms' ), array( 'width' => 'half', 'icon' => 'globe', 'placeholder' => 'https://…' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone(),
			Kit::pick( 'kind', 'checkboxes', __( 'Kind of partnership', 'openforms' ), array( 'resell' => __( 'Selling your products', 'openforms' ), 'supply' => __( 'Supplying you', 'openforms' ), 'project' => __( 'A project together', 'openforms' ), 'content' => __( 'Articles, videos or events', 'openforms' ) ), array( 'required' => true, 'layout' => '2' ) ),
			Kit::words( 'proposal', __( 'Tell us about your idea', 'openforms' ), array( 'required' => true, 'rows' => 5 ) ),
			Kit::field( 'presentation', 'file', __( 'Presentation', 'openforms' ), array( 'kinds' => array( 'document', 'slides' ), 'max_size' => '10', 'help' => __( 'If you have one: a document or slides, up to 10 MB.', 'openforms' ) ) ),
		),
		'submit'      => __( 'Send the proposal', 'openforms' ),
		'subject'     => __( 'Partnership proposal from {field:company}', 'openforms' ),
		'thanks'      => __( 'Thank you for your proposal. We read all of them and reply when it fits our plans.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'We received your proposal', 'openforms' ),
			'title'   => __( 'Thank you for your proposal', 'openforms' ),
			'lines'   => array( __( 'we received the proposal of {field:company}. The right person will read it and get in touch with you.', 'openforms' ) ),
			'theme'   => 'bulletin',
		),
	),
	'press'       => array(
		'name'        => __( 'Press request', 'openforms' ),
		'description' => __( 'For journalists: interview, pictures or information, and the deadline.', 'openforms' ),
		'words'       => __( 'press, media, journalist, interview, news', 'openforms' ),
		'preset'      => 'editorial',
		'fields'      => array(
			Kit::name(),
			Kit::field( 'outlet', 'text', __( 'Newspaper, channel or site', 'openforms' ), array( 'required' => true, 'icon' => 'newspaper' ) ),
			Kit::email(),
			Kit::phone(),
			Kit::pick( 'request', 'radio', __( 'What do you need?', 'openforms' ), array( 'interview' => __( 'An interview', 'openforms' ), 'pictures' => __( 'Pictures and logo', 'openforms' ), 'facts' => __( 'Facts and figures', 'openforms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::field( 'deadline', 'date', __( 'Your deadline', 'openforms' ), array( 'required' => true, 'min' => 'today', 'icon' => 'calendar-clock' ) ),
			Kit::words( 'questions', __( 'Subject and questions', 'openforms' ), array( 'required' => true ) ),
		),
		'submit'      => __( 'Send the request', 'openforms' ),
		'subject'     => __( 'Press request from {field:outlet}, by {field:deadline}', 'openforms' ),
		'thanks'      => __( 'Thank you. We know that deadlines are short and will answer as fast as we can.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'We received your press request', 'openforms' ),
			'title'   => __( 'Your request is with us', 'openforms' ),
			'lines'   => array( __( 'we received your request and have noted your deadline: {field:deadline}.', 'openforms' ) ),
			'answers' => array( 'request', 'questions' ),
			'theme'   => 'margin',
		),
	),
);
