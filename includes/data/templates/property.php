<?php
/**
 * Ready forms: homes and property.
 *
 * @package OpenForms
 */

use OpenForms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'viewing'            => array(
		'name'        => __( 'Visit a property', 'openforms' ),
		'description' => __( 'Which home, when, and what the person is looking for.', 'openforms' ),
		'words'       => __( 'real estate, house, flat, viewing, visit, buy, rent, agency', 'openforms' ),
		'preset'      => 'estate',
		'fields'      => array(
			Kit::field( 'reference', 'text', __( 'Reference or address of the property', 'openforms' ), array( 'required' => true, 'prefill' => 'reference', 'icon' => 'house' ) ),
			Kit::pick( 'purpose', 'radio', __( 'You want to', 'openforms' ), array( 'buy' => __( 'Buy', 'openforms' ), 'rent' => __( 'Rent', 'openforms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::field( 'loan', 'yesno', __( 'Will you need a loan?', 'openforms' ), array( 'display' => 'buttons', 'layout' => 'row', 'logic' => Kit::show( 'purpose', 'buy' ) ) ),
			Kit::field( 'move_in', 'date', __( 'When would you move in?', 'openforms' ), array( 'min' => 'today', 'icon' => 'calendar', 'logic' => Kit::show( 'purpose', 'rent' ) ) ),
			Kit::field( 'day', 'date', __( 'Day of the visit', 'openforms' ), array( 'required' => true, 'width' => 'half', 'min' => '+1 day', 'max' => '+30 days', 'blocked_days' => array( 'd0' ), 'icon' => 'calendar' ) ),
			Kit::field( 'time', 'time', __( 'Time', 'openforms' ), array( 'required' => true, 'width' => 'half', 'min' => '09:00', 'max' => '19:00', 'step' => 30, 'time_look' => 'menu', 'icon' => 'clock' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone( array( 'required' => true ) ),
			Kit::words( 'notes', __( 'Questions', 'openforms' ), array( 'rows' => 3 ) ),
		),
		'submit'      => __( 'Ask for a visit', 'openforms' ),
		'subject'     => __( 'Visit to {field:reference} on {field:day}', 'openforms' ),
		'thanks'      => __( 'Thank you. The agent will call you to confirm the visit.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Your visit to {field:reference}', 'openforms' ),
			'title'   => __( 'We will show you around', 'openforms' ),
			'lines'   => array( __( 'you asked to visit {field:reference} on {field:day} at {field:time}. The agent will call you to confirm.', 'openforms' ) ),
			'theme'   => 'lobby',
		),
		'settings'    => array(
			'calendar' => array( 'enabled' => true, 'source' => 'field', 'date_field' => 'day', 'time_field' => 'time', 'minutes' => 45, 'title' => __( 'To be confirmed: visit to {field:reference}', 'openforms' ) ),
		),
	),
	'valuation'          => array(
		'name'        => __( 'What is my home worth?', 'openforms' ),
		'description' => __( 'Kind, size and state of a home, for a free valuation.', 'openforms' ),
		'words'       => __( 'valuation, sell, house, flat, estimate, real estate, price', 'openforms' ),
		'preset'      => 'glass',
		'fields'      => array(
			Kit::pick( 'kind', 'radio', __( 'Your property', 'openforms' ), array( 'flat' => Kit::choice( __( 'Flat', 'openforms' ), 'building-2' ), 'house' => Kit::choice( __( 'House', 'openforms' ), 'house' ), 'land' => Kit::choice( __( 'Land', 'openforms' ), 'trees' ), 'shop' => Kit::choice( __( 'Shop or office', 'openforms' ), 'store' ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' ) ),
			Kit::field( 'address', 'address', __( 'Where is it?', 'openforms' ), array( 'required' => true, 'country_mode' => 'none', 'ask_state' => 'optional', 'ask_line2' => 'off' ) ),
			Kit::field( 'size', 'number', __( 'Floor area', 'openforms' ), array( 'required' => true, 'min' => '10', 'max' => '100000', 'after_text' => 'm²' ) ),
			Kit::field( 'rooms', 'number', __( 'Rooms', 'openforms' ), array( 'min' => '1', 'max' => '50', 'stepper' => true, 'logic' => Kit::show( 'kind', array( 'flat', 'house' ) ) ) ),
			Kit::pick( 'state', 'radio', __( 'State', 'openforms' ), array( 'new' => __( 'Like new', 'openforms' ), 'good' => __( 'In good condition', 'openforms' ), 'work' => __( 'Needs work', 'openforms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row', 'logic' => Kit::show( 'kind', array( 'flat', 'house', 'shop' ) ) ) ),
			Kit::pick( 'plus', 'checkboxes', __( 'It has', 'openforms' ), array( 'garden' => __( 'A garden', 'openforms' ), 'garage' => __( 'A garage', 'openforms' ), 'lift' => __( 'A lift', 'openforms' ), 'terrace' => __( 'A terrace', 'openforms' ) ), array( 'layout' => '2', 'logic' => Kit::show( 'kind', array( 'flat', 'house' ) ) ) ),
			Kit::field( 'pictures', 'file', __( 'Pictures', 'openforms' ), array( 'kinds' => array( 'image' ), 'max_files' => 10, 'max_size' => '10' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone( array( 'required' => true ) ),
		),
		'submit'      => __( 'Get my valuation', 'openforms' ),
		'subject'     => __( 'Valuation: {field:kind}, {field:size} m², {field:name}', 'openforms' ),
		'thanks'      => __( 'Thank you. An agent will call you with a first idea of the price.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Your valuation', 'openforms' ),
			'title'   => __( 'What is it worth?', 'openforms' ),
			'lines'   => array( __( 'thank you for your trust. An agent will study prices in your area and call you with a first idea, free and without obligation.', 'openforms' ) ),
			'answers' => array( 'kind', 'address', 'size' ),
			'theme'   => 'lobby',
		),
	),
	'tenant'             => array(
		'name'        => __( 'Rental application', 'openforms' ),
		'description' => __( 'Who wants to rent, from when, with whom and with what income. No papers yet.', 'openforms' ),
		'words'       => __( 'tenant, rent, flat, application, landlord, lease', 'openforms' ),
		'preset'      => 'underline',
		'fields'      => array(
			Kit::field( 'property', 'text', __( 'Which home?', 'openforms' ), array( 'required' => true, 'prefill' => 'property', 'icon' => 'house' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone( array( 'required' => true ) ),
			Kit::field( 'from', 'date', __( 'Move in on', 'openforms' ), array( 'required' => true, 'width' => 'half', 'min' => 'today', 'icon' => 'calendar' ) ),
			Kit::field( 'people', 'number', __( 'People who will live there', 'openforms' ), array( 'required' => true, 'width' => 'half', 'min' => '1', 'max' => '12', 'default' => '1', 'stepper' => true ) ),
			Kit::field( 'pets', 'text', __( 'Pets', 'openforms' ), array( 'icon' => 'paw-print', 'placeholder' => __( 'None, or one cat', 'openforms' ) ) ),
			Kit::pick( 'work', 'select', __( 'You are', 'openforms' ), array( 'employee' => __( 'Employed', 'openforms' ), 'self' => __( 'Self-employed', 'openforms' ), 'student' => __( 'A student', 'openforms' ), 'retired' => __( 'Retired', 'openforms' ), 'other' => __( 'Other', 'openforms' ) ), array( 'required' => true, 'width' => 'half' ) ),
			Kit::pick( 'income', 'select', __( 'Income of the household each month', 'openforms' ), array( 'low' => __( 'Up to 1,500', 'openforms' ), 'middle' => __( '1,500 to 3,000', 'openforms' ), 'high' => __( 'Over 3,000', 'openforms' ) ), array( 'required' => true, 'width' => 'half' ) ),
			Kit::note( 'papers', __( 'Do not send payslips or identity papers now. We ask for them only if the home may be yours.', 'openforms' ), 'info' ),
			Kit::words( 'about', __( 'A few words about you', 'openforms' ), array( 'rows' => 3 ) ),
		),
		'submit'      => __( 'Apply for this home', 'openforms' ),
		'subject'     => __( '{field:property}: application of {field:name}', 'openforms' ),
		'thanks'      => __( 'Thank you. We will tell you in any case, also if the home goes to somebody else.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Your application for {field:property}', 'openforms' ),
			'title'   => __( 'We received your application', 'openforms' ),
			'lines'   => array( __( 'thank you for your interest in {field:property}. We will tell you in any case, also if it goes to somebody else.', 'openforms' ) ),
			'theme'   => 'letter',
		),
	),
	'tenant_maintenance' => array(
		'name'        => __( 'Fault in a rented home', 'openforms' ),
		'description' => __( 'Tenants report what is broken, where, with pictures and when they are in.', 'openforms' ),
		'words'       => __( 'maintenance, tenant, repair, building, condominium, leak, fault', 'openforms' ),
		'preset'      => 'compact',
		'fields'      => array(
			Kit::field( 'building', 'text', __( 'Building and flat', 'openforms' ), array( 'required' => true, 'icon' => 'building-2', 'placeholder' => __( '12 Garden Street, flat 4', 'openforms' ) ) ),
			Kit::pick( 'fault', 'select', __( 'What is it about?', 'openforms' ), array( 'water' => __( 'Water or drains', 'openforms' ), 'heating' => __( 'Heating', 'openforms' ), 'electric' => __( 'Electricity', 'openforms' ), 'doors' => __( 'Doors and windows', 'openforms' ), 'shared' => __( 'Stairs, lift, garden', 'openforms' ), 'other' => __( 'Something else', 'openforms' ) ), array( 'required' => true, 'width' => 'half' ) ),
			Kit::pick( 'urgency', 'select', __( 'How urgent is it?', 'openforms' ), array( 'now' => __( 'Water is running or it is dangerous', 'openforms' ), 'soon' => __( 'In a few days', 'openforms' ), 'later' => __( 'When you can', 'openforms' ) ), array( 'required' => true, 'width' => 'half' ) ),
			Kit::note( 'close_water', __( 'Close the main water tap or switch off the electricity, then call us. Do not wait for an e-mail.', 'openforms' ), 'danger' ) + array( 'logic' => Kit::show( 'urgency', 'now' ) ),
			Kit::words( 'details', __( 'What happens?', 'openforms' ), array( 'required' => true ) ),
			Kit::field( 'pictures', 'file', __( 'Pictures', 'openforms' ), array( 'kinds' => array( 'image', 'video' ), 'max_files' => 5, 'max_size' => '30', 'camera' => 'environment' ) ),
			Kit::field( 'enter', 'yesno', __( 'May we come in if you are out?', 'openforms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row' ) ),
			Kit::field( 'at_home', 'text', __( 'When are you at home?', 'openforms' ), array( 'required' => true, 'icon' => 'clock', 'logic' => Kit::show( 'enter', '0' ) ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone( array( 'required' => true ) ),
		),
		'submit'      => __( 'Report the fault', 'openforms' ),
		'subject'     => __( '{field:building}: {field:fault}, {field:urgency}', 'openforms' ),
		'thanks'      => __( 'Thank you. We will tell you who comes and when.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'We received your report', 'openforms' ),
			'title'   => __( 'We are on it', 'openforms' ),
			'lines'   => array( __( 'thank you for telling us. We will let you know who comes and when.', 'openforms' ) ),
			'answers' => array( 'building', 'fault', 'details' ),
			'theme'   => 'plain',
		),
	),
);
