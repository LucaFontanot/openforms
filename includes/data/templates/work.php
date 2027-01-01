<?php
/**
 * Ready forms: work.
 *
 * @package OpenForms
 */

use OpenForms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'application'   => array(
		'name'        => __( 'Job application', 'openforms' ),
		'description' => __( 'Contact details, position, CV and a short introduction.', 'openforms' ),
		'words'       => __( 'job, application, cv, resume, career, hiring, position', 'openforms' ),
		'preset'      => 'corporate',
		'fields'      => array(
			Kit::name(),
			Kit::email(),
			Kit::phone(),
			Kit::field( 'position', 'text', __( 'Position', 'openforms' ), array( 'required' => true, 'width' => 'half', 'prefill' => 'position', 'icon' => 'briefcase' ) ),
			Kit::field( 'start', 'date', __( 'You can start from', 'openforms' ), array( 'width' => 'half', 'min' => 'today', 'icon' => 'calendar' ) ),
			Kit::field( 'cv', 'file', __( 'Your CV', 'openforms' ), array( 'required' => true, 'kinds' => array( 'document' ), 'max_size' => '10', 'help' => __( 'A PDF or a document, up to 10 MB. No picture and no date of birth needed.', 'openforms' ) ) ),
			Kit::field( 'profile', 'url', __( 'Link to your profile or work', 'openforms' ), array( 'icon' => 'link', 'placeholder' => 'https://…' ) ),
			Kit::words( 'about', __( 'About you', 'openforms' ), array( 'required' => true, 'rows' => 5, 'placeholder' => __( 'Why this job, and what are you proud of?', 'openforms' ) ) ),
		),
		'submit'      => __( 'Send my application', 'openforms' ),
		'subject'     => __( 'Application of {field:name}: {field:position}', 'openforms' ),
		'thanks'      => __( 'Thank you. We have received your application.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'We received your application', 'openforms' ),
			'title'   => __( 'Thank you for your application', 'openforms' ),
			'lines'   => array( __( 'we received your application for "{field:position}". We read all of them with care and will answer you in any case.', 'openforms' ) ),
			'theme'   => 'letter',
		),
	),
	'referral'      => array(
		'name'        => __( 'Recommend a colleague', 'openforms' ),
		'description' => __( 'Staff suggest somebody for a job, with that person\'s agreement.', 'openforms' ),
		'words'       => __( 'referral, recommend, friend, hiring, staff, candidate', 'openforms' ),
		'preset'      => 'compact',
		'fields'      => array(
			Kit::title( 'you_title', __( 'You', 'openforms' ) ),
			Kit::name(),
			Kit::email( array( 'width' => 'full' ) ),
			Kit::title( 'person_title', __( 'The person you recommend', 'openforms' ) ),
			Kit::field( 'agrees', 'terms', __( 'I asked this person, who agrees that I give you these details.', 'openforms' ), array( 'required' => true, 'help' => __( 'Please ask first: we may only write to people who agree.', 'openforms' ) ) ),
			Kit::field( 'candidate', 'name', __( 'Name', 'openforms' ), array( 'required' => true ) ),
			Kit::field( 'candidate_email', 'email', __( 'E-mail', 'openforms' ), array( 'required' => true, 'width' => 'half', 'icon' => 'mail' ) ),
			Kit::field( 'position', 'text', __( 'For which job?', 'openforms' ), array( 'width' => 'half', 'icon' => 'briefcase' ) ),
			Kit::words( 'why', __( 'Why this person?', 'openforms' ), array( 'required' => true ) ),
		),
		'submit'      => __( 'Recommend', 'openforms' ),
		'subject'     => __( '{field:name} recommends {field:candidate}', 'openforms' ),
		'thanks'      => __( 'Thank you. Good people know good people.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for your recommendation', 'openforms' ),
			'title'   => __( 'Good people know good people', 'openforms' ),
			'lines'   => array( __( 'thank you for recommending {field:candidate}. We will tell you how it goes.', 'openforms' ) ),
			'theme'   => 'ribbon',
		),
	),
	'leave_request' => array(
		'name'        => __( 'Holiday request', 'openforms' ),
		'description' => __( 'Days off that a manager accepts or refuses from the entry.', 'openforms' ),
		'words'       => __( 'leave, holiday, vacation, days off, absence, staff, hr', 'openforms' ),
		'preset'      => 'material',
		'fields'      => array(
			Kit::name( array( 'from_user' => true ) ),
			Kit::email( array( 'width' => 'full' ) ),
			Kit::pick( 'kind', 'radio', __( 'Kind of leave', 'openforms' ), array( 'holiday' => Kit::choice( __( 'Holiday', 'openforms' ), 'umbrella' ), 'unpaid' => Kit::choice( __( 'Unpaid leave', 'openforms' ), 'calendar' ), 'other' => Kit::choice( __( 'Other', 'openforms' ), 'circle' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row', 'help' => __( 'Do not write health reasons here: talk to the office.', 'openforms' ) ) ),
			Kit::field( 'days', 'daterange', __( 'First and last day', 'openforms' ), array( 'required' => true, 'min' => 'today' ) ),
			Kit::field( 'count', 'calculation', __( 'Days, weekends included', 'openforms' ), array( 'formula' => 'if( {days.to} != "", days_between( {days.from}, {days.to} ) + 1, 0 )', 'decimals' => 0, 'total_look' => 'bar' ) ),
			Kit::field( 'stand_in', 'text', __( 'Who takes over your work?', 'openforms' ), array( 'icon' => 'users' ) ),
			Kit::words( 'notes', __( 'Notes', 'openforms' ), array( 'rows' => 2 ) ),
		),
		'submit'      => __( 'Ask for the days', 'openforms' ),
		'subject'     => __( 'Leave {field:days}: {field:name}', 'openforms' ),
		'thanks'      => __( 'Your request is in. You will get an e-mail when it is decided.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Your request for {field:days}', 'openforms' ),
			'title'   => __( 'Your request is in', 'openforms' ),
			'lines'   => array( __( 'you asked for these days. We will write to you when it is decided.', 'openforms' ) ),
			'answers' => array( 'kind', 'days', 'count' ),
			'theme'   => 'plain',
		),
		'settings'    => array(
			'approval' => array( 'enabled' => true, 'email_field' => 'email', 'mail_yes' => true, 'yes_subject' => __( 'Your days off are approved', 'openforms' ), 'yes_message' => '<p>' . __( 'Your leave, {field:days}, is approved. Enjoy it!', 'openforms' ) . '</p>', 'mail_no' => true, 'no_subject' => __( 'About your days off', 'openforms' ), 'no_message' => '<p>' . __( 'We cannot approve your leave, {field:days}. Please talk to us, and we will look for other days.', 'openforms' ) . '</p>' ),
		),
	),
	'expenses'      => array(
		'name'        => __( 'Expense claim', 'openforms' ),
		'description' => __( 'Travel, meals and distance added up, with receipts and a PDF for the books.', 'openforms' ),
		'words'       => __( 'expenses, refund, travel, receipts, mileage, staff, accounting', 'openforms' ),
		'preset'      => 'finance',
		'fields'      => array(
			Kit::name( array( 'from_user' => true ) ),
			Kit::email( array( 'width' => 'full' ) ),
			Kit::field( 'reason', 'text', __( 'Reason for the trip', 'openforms' ), array( 'required' => true, 'icon' => 'briefcase' ) ),
			Kit::field( 'days', 'daterange', __( 'From and to', 'openforms' ), array( 'required' => true, 'max' => 'today' ) ),
			Kit::group( 'costs', __( 'What you paid', 'openforms' ), array(
				Kit::pick( 'kind', 'select', __( 'Kind', 'openforms' ), array( 'tickets' => __( 'Tickets', 'openforms' ), 'meals' => __( 'Meals', 'openforms' ), 'hotel' => __( 'Hotel', 'openforms' ), 'other' => __( 'Other', 'openforms' ) ), array( 'required' => true, 'width' => 'half' ) ),
				Kit::field( 'paid', 'currency', __( 'Amount', 'openforms' ), array( 'required' => true, 'width' => 'half', 'min' => '0', 'currency' => 'EUR' ) ),
			), array( 'layout' => 'table', 'row_title' => __( 'Receipt {n}', 'openforms' ), 'add_text' => __( 'Add a receipt', 'openforms' ), 'max_rows' => 40 ) ),
			Kit::field( 'distance', 'number', __( 'Kilometres with your car', 'openforms' ), array( 'min' => '0', 'max' => '20000', 'after_text' => 'km', 'help' => __( '0.30 euros for each kilometre.', 'openforms' ) ) ),
			Kit::field( 'total', 'calculation', __( 'To pay back', 'openforms' ), array( 'formula' => 'sum({costs.paid}) + {distance} * 0.3', 'format' => 'currency', 'currency' => 'EUR', 'total' => true, 'total_look' => 'bar' ) ),
			Kit::field( 'receipts', 'file', __( 'Receipts', 'openforms' ), array( 'required' => true, 'kinds' => array( 'image', 'document' ), 'max_files' => 20, 'max_size' => '10', 'camera' => 'environment' ) ),
		),
		'submit'      => __( 'Send the claim', 'openforms' ),
		'subject'     => __( 'Expenses of {field:name}: {field:total}', 'openforms' ),
		'thanks'      => __( 'Thank you. We will check the receipts and pay you back.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Your expenses: {field:total}', 'openforms' ),
			'title'   => __( 'We received your expenses', 'openforms' ),
			'lines'   => array( __( 'we will check the receipts and pay you back. A summary is attached for your records.', 'openforms' ) ),
			'answers' => array( 'reason', 'days', 'costs', 'total' ),
			'theme'   => 'ledger',
		),
		'settings'    => array(
			'pdf' => array( 'enabled' => true, 'template' => 'summary', 'title' => __( 'Expense claim {entry:id}', 'openforms' ), 'attach' => array( 'n00000a', 'n00000b' ), 'on_screen' => false ),
		),
	),
	'new_colleague' => array(
		'name'        => __( 'New colleague', 'openforms' ),
		'description' => __( 'What the office must prepare before the first day.', 'openforms' ),
		'words'       => __( 'onboarding, new employee, first day, equipment, access, hr', 'openforms' ),
		'preset'      => 'nature',
		'fields'      => array(
			Kit::field( 'colleague', 'name', __( 'Name of the new colleague', 'openforms' ), array( 'required' => true ) ),
			Kit::field( 'job', 'text', __( 'Job', 'openforms' ), array( 'required' => true, 'width' => 'half', 'icon' => 'briefcase' ) ),
			Kit::field( 'first_day', 'date', __( 'First day', 'openforms' ), array( 'required' => true, 'width' => 'half', 'min' => 'today', 'icon' => 'calendar' ) ),
			Kit::pick( 'place', 'radio', __( 'Works', 'openforms' ), array( 'office' => __( 'In the office', 'openforms' ), 'home' => __( 'From home', 'openforms' ), 'both' => __( 'Both', 'openforms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::pick( 'equipment', 'checkboxes', __( 'To prepare', 'openforms' ), array( 'laptop' => Kit::choice( __( 'Laptop', 'openforms' ), 'laptop' ), 'phone' => Kit::choice( __( 'Phone', 'openforms' ), 'smartphone' ), 'keys' => Kit::choice( __( 'Keys or badge', 'openforms' ), 'key' ), 'car' => Kit::choice( __( 'Company car', 'openforms' ), 'car' ) ), array( 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' ) ),
			Kit::field( 'access', 'text', __( 'Programs and folders to open', 'openforms' ), array( 'icon' => 'folder' ) ),
			Kit::field( 'buddy', 'text', __( 'Who shows them around?', 'openforms' ), array( 'icon' => 'users' ) ),
			Kit::title( 'you_title', __( 'You', 'openforms' ) ),
			Kit::name( array( 'from_user' => true ) ),
			Kit::email( array( 'width' => 'full' ) ),
		),
		'submit'      => __( 'Send to the office', 'openforms' ),
		'subject'     => __( '{field:colleague} starts on {field:first_day}', 'openforms' ),
		'thanks'      => __( 'Thank you. We will have everything ready.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Everything for {field:colleague}', 'openforms' ),
			'title'   => __( 'We are preparing the first day', 'openforms' ),
			'lines'   => array( __( 'this is what we will have ready on {field:first_day}:', 'openforms' ) ),
			'answers' => array( 'job', 'place', 'equipment', 'access' ),
			'theme'   => 'plain',
		),
	),
);
