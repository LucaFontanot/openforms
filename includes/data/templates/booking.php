<?php
/**
 * Ready forms: bookings.
 *
 * @package OpenForms
 */

use OpenForms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'appointment'  => array(
		'name'        => __( 'Appointment', 'openforms' ),
		'description' => __( 'Day and time on working days, with a file for the calendar.', 'openforms' ),
		'words'       => __( 'appointment, booking, calendar, visit, meeting, date, time', 'openforms' ),
		'preset'      => 'cloud',
		'fields'      => array(
			Kit::pick( 'reason', 'select', __( 'What is it about?', 'openforms' ), array( 'first' => __( 'First meeting', 'openforms' ), 'follow' => __( 'Follow-up', 'openforms' ), 'advice' => __( 'Some advice', 'openforms' ), 'other' => __( 'Something else', 'openforms' ) ), array( 'required' => true, 'icon' => 'list' ) ),
			Kit::field( 'day', 'date', __( 'Day', 'openforms' ), array( 'required' => true, 'date_look' => 'inline', 'min' => '+1 day', 'max' => '+60 days', 'blocked_days' => array( 'd6', 'd0' ) ) ),
			Kit::field( 'time', 'time', __( 'Time', 'openforms' ), array( 'required' => true, 'min' => '09:00', 'max' => '17:30', 'step' => 30, 'time_look' => 'buttons' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone(),
			Kit::words( 'notes', __( 'Anything we should know?', 'openforms' ), array( 'rows' => 3 ) ),
		),
		'submit'      => __( 'Ask for this time', 'openforms' ),
		'subject'     => __( 'Appointment on {field:day} at {field:time}: {field:name}', 'openforms' ),
		'thanks'      => __( 'Thank you. You asked for {field:day} at {field:time}. We will confirm by e-mail.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Your request for {field:day} at {field:time}', 'openforms' ),
			'title'   => __( 'We received your request', 'openforms' ),
			'lines'   => array( __( 'you asked for an appointment on {field:day} at {field:time}. We will confirm it soon.', 'openforms' ) ),
			'theme'   => 'lobby',
		),
		'settings'    => array(
			'calendar' => array( 'enabled' => true, 'source' => 'field', 'date_field' => 'day', 'time_field' => 'time', 'minutes' => 30, 'title' => __( 'To be confirmed: {field:reason}, {site:name}', 'openforms' ) ),
		),
	),
	'consultation' => array(
		'name'        => __( 'Online consultation', 'openforms' ),
		'description' => __( 'For advisers and coaches: length, way to meet, questions prepared in advance.', 'openforms' ),
		'words'       => __( 'consultation, video call, coaching, lawyer, adviser, online, session', 'openforms' ),
		'preset'      => 'glass',
		'fields'      => array(
			Kit::pick( 'length', 'radio', __( 'Length', 'openforms' ), array( '30' => Kit::choice( __( '30 minutes', 'openforms' ), '', '', __( 'One clear question', 'openforms' ) ), '60' => Kit::choice( __( 'One hour', 'openforms' ), '', '', __( 'A first look at your case', 'openforms' ) ), '90' => Kit::choice( __( 'An hour and a half', 'openforms' ), '', '', __( 'A plan to start with', 'openforms' ) ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			Kit::pick( 'way', 'radio', __( 'How shall we meet?', 'openforms' ), array( 'video' => Kit::choice( __( 'Video call', 'openforms' ), 'video' ), 'phone' => Kit::choice( __( 'Phone', 'openforms' ), 'phone' ), 'office' => Kit::choice( __( 'In the office', 'openforms' ), 'building' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row', 'default' => 'video' ) ),
			Kit::field( 'day', 'date', __( 'Day', 'openforms' ), array( 'required' => true, 'width' => 'half', 'min' => '+1 day', 'max' => '+60 days', 'blocked_days' => array( 'd6', 'd0' ), 'icon' => 'calendar' ) ),
			Kit::field( 'time', 'time', __( 'Time', 'openforms' ), array( 'required' => true, 'width' => 'half', 'min' => '09:00', 'max' => '18:00', 'step' => 30, 'time_look' => 'menu', 'icon' => 'clock' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone( array( 'logic' => array( Kit::action( 'require', Kit::rule( 'way', 'phone' ) ) ) ) ),
			Kit::words( 'question', __( 'What would you like to talk about?', 'openforms' ), array( 'required' => true, 'help' => __( 'Do not write health or other delicate details here: we will talk about them.', 'openforms' ) ) ),
		),
		'submit'      => __( 'Ask for the session', 'openforms' ),
		'subject'     => __( 'Consultation on {field:day} at {field:time}: {field:name}', 'openforms' ),
		'thanks'      => __( 'Thank you. We will confirm your session on {field:day} at {field:time} by e-mail.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Your session on {field:day} at {field:time}', 'openforms' ),
			'title'   => __( 'Your session is almost set', 'openforms' ),
			'lines'   => array( __( 'you asked for a session on {field:day} at {field:time}. We will confirm it and tell you how to join.', 'openforms' ) ),
			'answers' => array( 'length', 'way', 'question' ),
			'theme'   => 'studio',
		),
		'settings'    => array(
			'calendar' => array( 'enabled' => true, 'source' => 'field', 'date_field' => 'day', 'time_field' => 'time', 'minutes' => 60, 'title' => __( 'To be confirmed: session with {site:name}', 'openforms' ) ),
		),
	),
	'salon'        => array(
		'name'        => __( 'Hair and beauty', 'openforms' ),
		'description' => __( 'Treatments with length and price added up, day and time.', 'openforms' ),
		'words'       => __( 'hairdresser, barber, beauty, nails, massage, spa, treatment', 'openforms' ),
		'preset'      => 'pastel',
		'fields'      => array(
			Kit::pick(
				'treatments',
				'checkboxes',
				__( 'Which treatments?', 'openforms' ),
				array(
					'cut'      => Kit::choice( __( 'Cut and styling', 'openforms' ), 'scissors', '35', __( '45 minutes, 35 euros', 'openforms' ) ),
					'colour'   => Kit::choice( __( 'Colour', 'openforms' ), 'palette', '55', __( '90 minutes, 55 euros', 'openforms' ) ),
					'manicure' => Kit::choice( __( 'Manicure', 'openforms' ), 'sparkles', '25', __( '40 minutes, 25 euros', 'openforms' ) ),
					'face'     => Kit::choice( __( 'Face treatment', 'openforms' ), 'flower', '45', __( '60 minutes, 45 euros', 'openforms' ) ),
				),
				array( 'required' => true, 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' )
			),
			Kit::field( 'total', 'calculation', __( 'Together', 'openforms' ), array( 'formula' => 'sum( {treatments} )', 'format' => 'currency', 'currency' => 'EUR', 'total' => true, 'total_look' => 'bar' ) ),
			Kit::field( 'day', 'date', __( 'Day', 'openforms' ), array( 'required' => true, 'width' => 'half', 'min' => 'today', 'max' => '+60 days', 'blocked_days' => array( 'd1', 'd0' ), 'icon' => 'calendar-heart' ) ),
			Kit::field( 'time', 'time', __( 'Time', 'openforms' ), array( 'required' => true, 'width' => 'half', 'min' => '09:00', 'max' => '18:30', 'step' => 30, 'time_look' => 'menu', 'icon' => 'clock' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone( array( 'required' => true ) ),
			Kit::field( 'notes', 'text', __( 'Wishes', 'openforms' ), array( 'placeholder' => __( 'The person you prefer', 'openforms' ) ) ),
		),
		'submit'      => __( 'Book now', 'openforms' ),
		'subject'     => __( '{field:day} at {field:time}: {field:treatments} for {field:name}', 'openforms' ),
		'thanks'      => __( 'Thank you. We will confirm your place on {field:day} at {field:time}.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Your request for {field:day} at {field:time}', 'openforms' ),
			'title'   => __( 'Time for yourself', 'openforms' ),
			'lines'   => array( __( 'you asked for {field:day} at {field:time}. We will confirm soon. If something comes up, let us know the day before.', 'openforms' ) ),
			'answers' => array( 'treatments', 'total' ),
			'theme'   => 'garden',
		),
		'settings'    => array(
			'calendar' => array( 'enabled' => true, 'source' => 'field', 'date_field' => 'day', 'time_field' => 'time', 'minutes' => 60, 'title' => __( 'To be confirmed: {field:treatments}, {site:name}', 'openforms' ) ),
		),
	),
	'rental'       => array(
		'name'        => __( 'Rental', 'openforms' ),
		'description' => __( 'Cars, vans, bikes or tools: days and price counted while the person chooses.', 'openforms' ),
		'words'       => __( 'rent, hire, car, van, bike, scooter, tools, days', 'openforms' ),
		'preset'      => 'shop',
		'fields'      => array(
			Kit::pick(
				'vehicle',
				'radio',
				__( 'What would you like to rent?', 'openforms' ),
				array(
					'bike'    => Kit::choice( __( 'City bike', 'openforms' ), 'bike', '18', __( '18 euros a day', 'openforms' ) ),
					'electro' => Kit::choice( __( 'Electric bike', 'openforms' ), 'zap', '35', __( '35 euros a day', 'openforms' ) ),
					'car'     => Kit::choice( __( 'Small car', 'openforms' ), 'car', '49', __( '49 euros a day', 'openforms' ) ),
					'van'     => Kit::choice( __( 'Van', 'openforms' ), 'truck', '79', __( '79 euros a day', 'openforms' ) ),
				),
				array( 'required' => true, 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' )
			),
			Kit::field( 'days', 'daterange', __( 'From and to', 'openforms' ), array( 'required' => true, 'min' => 'today', 'max_days' => 30 ) ),
			Kit::pick( 'extras', 'checkboxes', __( 'Extras for each day', 'openforms' ), array( 'cover' => Kit::choice( __( 'Full cover, 9 euros', 'openforms' ), 'shield-check', '9' ), 'seat' => Kit::choice( __( 'Child seat, 4 euros', 'openforms' ), 'baby', '4' ), 'delivery' => Kit::choice( __( 'Brought to your door, 6 euros', 'openforms' ), 'map-pin', '6' ) ), array( 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			Kit::field( 'total', 'calculation', __( 'Total', 'openforms' ), array( 'formula' => '( {vehicle} + sum( {extras} ) ) * if( {days.to} != "", days_between( {days.from}, {days.to} ) + 1, 0 )', 'format' => 'currency', 'currency' => 'EUR', 'total' => true, 'total_look' => 'bar' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone( array( 'required' => true ) ),
		),
		'submit'      => __( 'Ask if it is free', 'openforms' ),
		'subject'     => __( 'Rental {field:days}: {field:vehicle} for {field:name}', 'openforms' ),
		'thanks'      => __( 'Thank you. We are checking whether it is free and will write to you soon.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Your rental, {field:days}', 'openforms' ),
			'title'   => __( 'Almost on the road', 'openforms' ),
			'lines'   => array( __( 'thank you for your request. We are checking whether it is free and will confirm soon.', 'openforms' ) ),
			'answers' => array( 'vehicle', 'days', 'extras', 'total' ),
			'theme'   => 'banner',
		),
	),
	'meeting_room' => array(
		'name'        => __( 'Room booking', 'openforms' ),
		'description' => __( 'Meeting rooms and halls, with an owner who accepts or refuses.', 'openforms' ),
		'words'       => __( 'room, meeting, hall, office, coworking, space, reservation', 'openforms' ),
		'preset'      => 'corporate',
		'fields'      => array(
			Kit::pick( 'room', 'radio', __( 'Meeting room', 'openforms' ), array( 'small' => Kit::choice( __( 'Small room', 'openforms' ), 'users', '', __( 'Up to 6 people', 'openforms' ) ), 'large' => Kit::choice( __( 'Large room', 'openforms' ), 'presentation', '', __( 'Up to 20 people', 'openforms' ) ), 'hall' => Kit::choice( __( 'Hall', 'openforms' ), 'landmark', '', __( 'Up to 80 people', 'openforms' ) ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			Kit::field( 'day', 'date', __( 'Day', 'openforms' ), array( 'required' => true, 'min' => 'today', 'icon' => 'calendar' ) ),
			Kit::field( 'from', 'time', __( 'Starts at', 'openforms' ), array( 'required' => true, 'width' => 'half', 'min' => '08:00', 'max' => '21:00', 'step' => 30, 'time_look' => 'menu' ) ),
			Kit::field( 'to', 'time', __( 'Ends at', 'openforms' ), array( 'required' => true, 'width' => 'half', 'min' => '08:30', 'max' => '22:00', 'step' => 30, 'time_look' => 'menu' ) ),
			Kit::field( 'people', 'number', __( 'Number of people', 'openforms' ), array( 'required' => true, 'width' => 'half', 'min' => '1', 'max' => '80', 'stepper' => true ) ),
			Kit::pick( 'layout', 'select', __( 'Tables', 'openforms' ), array( 'table' => __( 'One large table', 'openforms' ), 'rows' => __( 'Rows of chairs', 'openforms' ), 'groups' => __( 'Small groups', 'openforms' ) ), array( 'width' => 'half' ) ),
			Kit::pick( 'needs', 'checkboxes', __( 'You need', 'openforms' ), array( 'screen' => __( 'Screen or projector', 'openforms' ), 'video' => __( 'Video calls', 'openforms' ), 'coffee' => __( 'Coffee and water', 'openforms' ), 'access' => __( 'Access without steps', 'openforms' ) ), array( 'layout' => '2' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone(),
		),
		'submit'      => __( 'Ask for the room', 'openforms' ),
		'subject'     => __( '{field:room} on {field:day}, {field:from} to {field:to}', 'openforms' ),
		'thanks'      => __( 'Thank you. You will get an e-mail as soon as the booking is accepted.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Your request for {field:day}', 'openforms' ),
			'title'   => __( 'We received your request', 'openforms' ),
			'lines'   => array( __( 'you asked for this room. We will tell you soon whether it is yours.', 'openforms' ) ),
			'answers' => array( 'room', 'day', 'from', 'to', 'people' ),
			'theme'   => 'lobby',
		),
		'settings'    => array(
			'approval' => array( 'enabled' => true, 'email_field' => 'email', 'mail_yes' => true, 'yes_subject' => __( 'The room is yours on {field:day}', 'openforms' ), 'yes_message' => '<p>' . __( 'Good news: {field:room} is booked for you on {field:day}, from {field:from} to {field:to}.', 'openforms' ) . '</p>', 'mail_no' => true, 'no_subject' => __( 'The room is taken on {field:day}', 'openforms' ), 'no_message' => '<p>' . __( 'We are sorry: {field:room} is not free on {field:day} at that time. Answer this e-mail and we will look for another moment.', 'openforms' ) . '</p>' ),
		),
	),
);
