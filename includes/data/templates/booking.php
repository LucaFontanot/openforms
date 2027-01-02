<?php
/**
 * Ready forms: bookings.
 *
 * @package Liberonda\Forms
 */

use Liberonda\Forms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'appointment'  => array(
		'name'        => __( 'Appointment', 'liberonda-forms' ),
		'description' => __( 'Day and time on working days, with a file for the calendar.', 'liberonda-forms' ),
		'words'       => __( 'appointment, booking, calendar, visit, meeting, date, time', 'liberonda-forms' ),
		'preset'      => 'cloud',
		'fields'      => array(
			Kit::pick( 'reason', 'select', __( 'What is it about?', 'liberonda-forms' ), array( 'first' => __( 'First meeting', 'liberonda-forms' ), 'follow' => __( 'Follow-up', 'liberonda-forms' ), 'advice' => __( 'Some advice', 'liberonda-forms' ), 'other' => __( 'Something else', 'liberonda-forms' ) ), array( 'required' => true, 'icon' => 'list' ) ),
			Kit::field( 'day', 'date', __( 'Day', 'liberonda-forms' ), array( 'required' => true, 'date_look' => 'inline', 'min' => '+1 day', 'max' => '+60 days', 'blocked_days' => array( 'd6', 'd0' ) ) ),
			Kit::field( 'time', 'time', __( 'Time', 'liberonda-forms' ), array( 'required' => true, 'min' => '09:00', 'max' => '17:30', 'step' => 30, 'time_look' => 'buttons' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone(),
			Kit::words( 'notes', __( 'Anything we should know?', 'liberonda-forms' ), array( 'rows' => 3 ) ),
		),
		'submit'      => __( 'Ask for this time', 'liberonda-forms' ),
		'subject'     => __( 'Appointment on {field:day} at {field:time}: {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. You asked for {field:day} at {field:time}. We will confirm by e-mail.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your request for {field:day} at {field:time}', 'liberonda-forms' ),
			'title'   => __( 'We received your request', 'liberonda-forms' ),
			'lines'   => array( __( 'you asked for an appointment on {field:day} at {field:time}. We will confirm it soon.', 'liberonda-forms' ) ),
			'theme'   => 'lobby',
		),
		'settings'    => array(
			'calendar' => array( 'enabled' => true, 'source' => 'field', 'date_field' => 'day', 'time_field' => 'time', 'minutes' => 30, 'title' => __( 'To be confirmed: {field:reason}, {site:name}', 'liberonda-forms' ) ),
		),
	),
	'consultation' => array(
		'name'        => __( 'Online consultation', 'liberonda-forms' ),
		'description' => __( 'For advisers and coaches: length, way to meet, questions prepared in advance.', 'liberonda-forms' ),
		'words'       => __( 'consultation, video call, coaching, lawyer, adviser, online, session', 'liberonda-forms' ),
		'preset'      => 'glass',
		'fields'      => array(
			Kit::pick( 'length', 'radio', __( 'Length', 'liberonda-forms' ), array( '30' => Kit::choice( __( '30 minutes', 'liberonda-forms' ), '', '', __( 'One clear question', 'liberonda-forms' ) ), '60' => Kit::choice( __( 'One hour', 'liberonda-forms' ), '', '', __( 'A first look at your case', 'liberonda-forms' ) ), '90' => Kit::choice( __( 'An hour and a half', 'liberonda-forms' ), '', '', __( 'A plan to start with', 'liberonda-forms' ) ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			Kit::pick( 'way', 'radio', __( 'How shall we meet?', 'liberonda-forms' ), array( 'video' => Kit::choice( __( 'Video call', 'liberonda-forms' ), 'video' ), 'phone' => Kit::choice( __( 'Phone', 'liberonda-forms' ), 'phone' ), 'office' => Kit::choice( __( 'In the office', 'liberonda-forms' ), 'building' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row', 'default' => 'video' ) ),
			Kit::field( 'day', 'date', __( 'Day', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'min' => '+1 day', 'max' => '+60 days', 'blocked_days' => array( 'd6', 'd0' ), 'icon' => 'calendar' ) ),
			Kit::field( 'time', 'time', __( 'Time', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'min' => '09:00', 'max' => '18:00', 'step' => 30, 'time_look' => 'menu', 'icon' => 'clock' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone( array( 'logic' => array( Kit::action( 'require', Kit::rule( 'way', 'phone' ) ) ) ) ),
			Kit::words( 'question', __( 'What would you like to talk about?', 'liberonda-forms' ), array( 'required' => true, 'help' => __( 'Do not write health or other delicate details here: we will talk about them.', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Ask for the session', 'liberonda-forms' ),
		'subject'     => __( 'Consultation on {field:day} at {field:time}: {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We will confirm your session on {field:day} at {field:time} by e-mail.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your session on {field:day} at {field:time}', 'liberonda-forms' ),
			'title'   => __( 'Your session is almost set', 'liberonda-forms' ),
			'lines'   => array( __( 'you asked for a session on {field:day} at {field:time}. We will confirm it and tell you how to join.', 'liberonda-forms' ) ),
			'answers' => array( 'length', 'way', 'question' ),
			'theme'   => 'studio',
		),
		'settings'    => array(
			'calendar' => array( 'enabled' => true, 'source' => 'field', 'date_field' => 'day', 'time_field' => 'time', 'minutes' => 60, 'title' => __( 'To be confirmed: session with {site:name}', 'liberonda-forms' ) ),
		),
	),
	'salon'        => array(
		'name'        => __( 'Hair and beauty', 'liberonda-forms' ),
		'description' => __( 'Treatments with length and price added up, day and time.', 'liberonda-forms' ),
		'words'       => __( 'hairdresser, barber, beauty, nails, massage, spa, treatment', 'liberonda-forms' ),
		'preset'      => 'pastel',
		'fields'      => array(
			Kit::pick(
				'treatments',
				'checkboxes',
				__( 'Which treatments?', 'liberonda-forms' ),
				array(
					'cut'      => Kit::choice( __( 'Cut and styling', 'liberonda-forms' ), 'scissors', '35', __( '45 minutes, 35 euros', 'liberonda-forms' ) ),
					'colour'   => Kit::choice( __( 'Colour', 'liberonda-forms' ), 'palette', '55', __( '90 minutes, 55 euros', 'liberonda-forms' ) ),
					'manicure' => Kit::choice( __( 'Manicure', 'liberonda-forms' ), 'sparkles', '25', __( '40 minutes, 25 euros', 'liberonda-forms' ) ),
					'face'     => Kit::choice( __( 'Face treatment', 'liberonda-forms' ), 'flower', '45', __( '60 minutes, 45 euros', 'liberonda-forms' ) ),
				),
				array( 'required' => true, 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' )
			),
			Kit::field( 'total', 'calculation', __( 'Together', 'liberonda-forms' ), array( 'formula' => 'sum( {treatments} )', 'format' => 'currency', 'currency' => 'EUR', 'total' => true, 'total_look' => 'bar' ) ),
			Kit::field( 'day', 'date', __( 'Day', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'min' => 'today', 'max' => '+60 days', 'blocked_days' => array( 'd1', 'd0' ), 'icon' => 'calendar-heart' ) ),
			Kit::field( 'time', 'time', __( 'Time', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'min' => '09:00', 'max' => '18:30', 'step' => 30, 'time_look' => 'menu', 'icon' => 'clock' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone( array( 'required' => true ) ),
			Kit::field( 'notes', 'text', __( 'Wishes', 'liberonda-forms' ), array( 'placeholder' => __( 'The person you prefer', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Book now', 'liberonda-forms' ),
		'subject'     => __( '{field:day} at {field:time}: {field:treatments} for {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We will confirm your place on {field:day} at {field:time}.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your request for {field:day} at {field:time}', 'liberonda-forms' ),
			'title'   => __( 'Time for yourself', 'liberonda-forms' ),
			'lines'   => array( __( 'you asked for {field:day} at {field:time}. We will confirm soon. If something comes up, let us know the day before.', 'liberonda-forms' ) ),
			'answers' => array( 'treatments', 'total' ),
			'theme'   => 'garden',
		),
		'settings'    => array(
			'calendar' => array( 'enabled' => true, 'source' => 'field', 'date_field' => 'day', 'time_field' => 'time', 'minutes' => 60, 'title' => __( 'To be confirmed: {field:treatments}, {site:name}', 'liberonda-forms' ) ),
		),
	),
	'rental'       => array(
		'name'        => __( 'Rental', 'liberonda-forms' ),
		'description' => __( 'Cars, vans, bikes or tools: days and price counted while the person chooses.', 'liberonda-forms' ),
		'words'       => __( 'rent, hire, car, van, bike, scooter, tools, days', 'liberonda-forms' ),
		'preset'      => 'shop',
		'fields'      => array(
			Kit::pick(
				'vehicle',
				'radio',
				__( 'What would you like to rent?', 'liberonda-forms' ),
				array(
					'bike'    => Kit::choice( __( 'City bike', 'liberonda-forms' ), 'bike', '18', __( '18 euros a day', 'liberonda-forms' ) ),
					'electro' => Kit::choice( __( 'Electric bike', 'liberonda-forms' ), 'zap', '35', __( '35 euros a day', 'liberonda-forms' ) ),
					'car'     => Kit::choice( __( 'Small car', 'liberonda-forms' ), 'car', '49', __( '49 euros a day', 'liberonda-forms' ) ),
					'van'     => Kit::choice( __( 'Van', 'liberonda-forms' ), 'truck', '79', __( '79 euros a day', 'liberonda-forms' ) ),
				),
				array( 'required' => true, 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' )
			),
			Kit::field( 'days', 'daterange', __( 'From and to', 'liberonda-forms' ), array( 'required' => true, 'min' => 'today', 'max_days' => 30 ) ),
			Kit::pick( 'extras', 'checkboxes', __( 'Extras for each day', 'liberonda-forms' ), array( 'cover' => Kit::choice( __( 'Full cover, 9 euros', 'liberonda-forms' ), 'shield-check', '9' ), 'seat' => Kit::choice( __( 'Child seat, 4 euros', 'liberonda-forms' ), 'baby', '4' ), 'delivery' => Kit::choice( __( 'Brought to your door, 6 euros', 'liberonda-forms' ), 'map-pin', '6' ) ), array( 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			Kit::field( 'total', 'calculation', __( 'Total', 'liberonda-forms' ), array( 'formula' => '( {vehicle} + sum( {extras} ) ) * if( {days.to} != "", days_between( {days.from}, {days.to} ) + 1, 0 )', 'format' => 'currency', 'currency' => 'EUR', 'total' => true, 'total_look' => 'bar' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone( array( 'required' => true ) ),
		),
		'submit'      => __( 'Ask if it is free', 'liberonda-forms' ),
		'subject'     => __( 'Rental {field:days}: {field:vehicle} for {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We are checking whether it is free and will write to you soon.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your rental, {field:days}', 'liberonda-forms' ),
			'title'   => __( 'Almost on the road', 'liberonda-forms' ),
			'lines'   => array( __( 'thank you for your request. We are checking whether it is free and will confirm soon.', 'liberonda-forms' ) ),
			'answers' => array( 'vehicle', 'days', 'extras', 'total' ),
			'theme'   => 'banner',
		),
	),
	'meeting_room' => array(
		'name'        => __( 'Room booking', 'liberonda-forms' ),
		'description' => __( 'Meeting rooms and halls, with an owner who accepts or refuses.', 'liberonda-forms' ),
		'words'       => __( 'room, meeting, hall, office, coworking, space, reservation', 'liberonda-forms' ),
		'preset'      => 'corporate',
		'fields'      => array(
			Kit::pick( 'room', 'radio', __( 'Meeting room', 'liberonda-forms' ), array( 'small' => Kit::choice( __( 'Small room', 'liberonda-forms' ), 'users', '', __( 'Up to 6 people', 'liberonda-forms' ) ), 'large' => Kit::choice( __( 'Large room', 'liberonda-forms' ), 'presentation', '', __( 'Up to 20 people', 'liberonda-forms' ) ), 'hall' => Kit::choice( __( 'Hall', 'liberonda-forms' ), 'landmark', '', __( 'Up to 80 people', 'liberonda-forms' ) ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			Kit::field( 'day', 'date', __( 'Day', 'liberonda-forms' ), array( 'required' => true, 'min' => 'today', 'icon' => 'calendar' ) ),
			Kit::field( 'from', 'time', __( 'Starts at', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'min' => '08:00', 'max' => '21:00', 'step' => 30, 'time_look' => 'menu' ) ),
			Kit::field( 'to', 'time', __( 'Ends at', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'min' => '08:30', 'max' => '22:00', 'step' => 30, 'time_look' => 'menu' ) ),
			Kit::field( 'people', 'number', __( 'Number of people', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'min' => '1', 'max' => '80', 'stepper' => true ) ),
			Kit::pick( 'layout', 'select', __( 'Tables', 'liberonda-forms' ), array( 'table' => __( 'One large table', 'liberonda-forms' ), 'rows' => __( 'Rows of chairs', 'liberonda-forms' ), 'groups' => __( 'Small groups', 'liberonda-forms' ) ), array( 'width' => 'half' ) ),
			Kit::pick( 'needs', 'checkboxes', __( 'You need', 'liberonda-forms' ), array( 'screen' => __( 'Screen or projector', 'liberonda-forms' ), 'video' => __( 'Video calls', 'liberonda-forms' ), 'coffee' => __( 'Coffee and water', 'liberonda-forms' ), 'access' => __( 'Access without steps', 'liberonda-forms' ) ), array( 'layout' => '2' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone(),
		),
		'submit'      => __( 'Ask for the room', 'liberonda-forms' ),
		'subject'     => __( '{field:room} on {field:day}, {field:from} to {field:to}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. You will get an e-mail as soon as the booking is accepted.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your request for {field:day}', 'liberonda-forms' ),
			'title'   => __( 'We received your request', 'liberonda-forms' ),
			'lines'   => array( __( 'you asked for this room. We will tell you soon whether it is yours.', 'liberonda-forms' ) ),
			'answers' => array( 'room', 'day', 'from', 'to', 'people' ),
			'theme'   => 'lobby',
		),
		'settings'    => array(
			'approval' => array( 'enabled' => true, 'email_field' => 'email', 'mail_yes' => true, 'yes_subject' => __( 'The room is yours on {field:day}', 'liberonda-forms' ), 'yes_message' => '<p>' . __( 'Good news: {field:room} is booked for you on {field:day}, from {field:from} to {field:to}.', 'liberonda-forms' ) . '</p>', 'mail_no' => true, 'no_subject' => __( 'The room is taken on {field:day}', 'liberonda-forms' ), 'no_message' => '<p>' . __( 'We are sorry: {field:room} is not free on {field:day} at that time. Answer this e-mail and we will look for another moment.', 'liberonda-forms' ) . '</p>' ),
		),
	),
);
