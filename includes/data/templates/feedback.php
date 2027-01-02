<?php
/**
 * Ready forms: feedback.
 *
 * @package Liberonda\Forms
 */

use Liberonda\Forms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'feedback'       => array(
		'name'        => __( 'Feedback', 'liberonda-forms' ),
		'description' => __( 'A rating and a comment.', 'liberonda-forms' ),
		'words'       => __( 'feedback, opinion, rating, comment, faces, satisfaction', 'liberonda-forms' ),
		'preset'      => 'filled',
		'fields'      => array(
			Kit::field( 'rating', 'rating', __( 'How was your experience?', 'liberonda-forms' ), array( 'required' => true, 'symbol' => 'faces', 'symbol_size' => 'large', 'point_names' => __( "Very bad\nBad\nSo-so\nGood\nExcellent", 'liberonda-forms' ) ) ),
			Kit::words( 'wrong', __( 'We are sorry. What went wrong?', 'liberonda-forms' ), array( 'required' => true, 'logic' => array( Kit::action( 'show', Kit::rule( 'rating', array( '1', '2' ), 'in' ) ) ) ) ),
			Kit::words( 'comment', __( 'What should we know?', 'liberonda-forms' ), array( 'rows' => 3 ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'label' => __( 'E-mail, for an answer', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Send feedback', 'liberonda-forms' ),
		'subject'     => __( 'New feedback: {field:rating}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you for your feedback.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for your feedback', 'liberonda-forms' ),
			'title'   => __( 'Thank you for your feedback', 'liberonda-forms' ),
			'lines'   => array( __( 'we read every word, and we will answer you if there is something to put right.', 'liberonda-forms' ) ),
			'theme'   => 'plain',
		),
	),
	'nps'            => array(
		'name'        => __( 'Would you recommend us? (NPS)', 'liberonda-forms' ),
		'description' => __( 'The 0 to 10 question, with a second one that fits the answer.', 'liberonda-forms' ),
		'words'       => __( 'nps, net promoter score, recommend, loyalty, satisfaction', 'liberonda-forms' ),
		'preset'      => 'floating',
		'fields'      => array(
			Kit::field( 'score', 'scale', __( 'How likely are you to recommend us to a friend?', 'liberonda-forms' ), array( 'required' => true, 'min' => 0, 'max' => 10, 'low_label' => __( 'Not at all likely', 'liberonda-forms' ), 'high_label' => __( 'Extremely likely', 'liberonda-forms' ), 'tones' => 'traffic' ) ),
			Kit::words( 'missing', __( 'What disappointed you most?', 'liberonda-forms' ), array( 'rows' => 3, 'logic' => array( Kit::action( 'show', Kit::rule( 'score', '6', 'lte' ) ) ) ) ),
			Kit::words( 'better', __( 'What would make it a 10?', 'liberonda-forms' ), array( 'rows' => 3, 'logic' => array( Kit::action( 'show', Kit::rule( 'score', array( '7', '8' ), 'in' ) ) ) ) ),
			Kit::words( 'best', __( 'What do you like most?', 'liberonda-forms' ), array( 'rows' => 3, 'logic' => array( Kit::action( 'show', Kit::rule( 'score', '9', 'gte' ) ) ) ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'label' => __( 'E-mail, if we may write', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Send', 'liberonda-forms' ),
		'subject'     => __( 'Recommendation: {field:score}', 'liberonda-forms' ),
		'confirmations' => array(
			array( 'message' => '<p>' . __( 'Thank you for being honest. We will work on it.', 'liberonda-forms' ) . '</p>', 'when' => Kit::all( Kit::rule( 'score', '6', 'lte' ) ) ),
		),
		'thanks'      => __( 'Thank you! It means a lot to us.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for your answer', 'liberonda-forms' ),
			'title'   => __( 'Thank you for your answer', 'liberonda-forms' ),
			'lines'   => array( __( 'your answer was {field:score}. We read every comment and will write to you if we have a question.', 'liberonda-forms' ) ),
			'theme'   => 'plain',
		),
	),
	'after_service'  => array(
		'name'        => __( 'After a purchase or repair', 'liberonda-forms' ),
		'description' => __( 'Stars for speed, kindness and result, linked to the order.', 'liberonda-forms' ),
		'words'       => __( 'customer satisfaction, csat, order, service, delivery, stars', 'liberonda-forms' ),
		'preset'      => 'material',
		'fields'      => array(
			Kit::field( 'order_number', 'text', __( 'Order number', 'liberonda-forms' ), array( 'icon' => 'package', 'prefill' => 'order_number' ) ),
			Kit::table( 'marks', __( 'How did we do?', 'liberonda-forms' ), array( 'speed' => __( 'Speed', 'liberonda-forms' ), 'kindness' => __( 'Kindness', 'liberonda-forms' ), 'clarity' => __( 'Clear information', 'liberonda-forms' ), 'result' => __( 'Result', 'liberonda-forms' ) ), array(), array( 'required' => true, 'row_answer' => 'rating', 'points' => 5 ) ),
			Kit::field( 'solved', 'yesno', __( 'Did you get what you needed?', 'liberonda-forms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row' ) ),
			Kit::words( 'open_point', __( 'What is still missing?', 'liberonda-forms' ), array( 'required' => true, 'rows' => 3, 'logic' => Kit::show( 'solved', '0' ) ) ),
			Kit::words( 'comment', __( 'Anything else?', 'liberonda-forms' ), array( 'rows' => 3 ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'label' => __( 'E-mail, for an answer', 'liberonda-forms' ), 'logic' => array( Kit::action( 'require', Kit::rule( 'solved', '0' ) ) ) ) ),
		),
		'submit'      => __( 'Send', 'liberonda-forms' ),
		'subject'     => __( 'Service of order {field:order_number}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. If something is still missing, we will write to you.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for your feedback', 'liberonda-forms' ),
			'title'   => __( 'Thank you for your feedback', 'liberonda-forms' ),
			'lines'   => array( __( 'we read every word, and we will answer you if there is something to put right.', 'liberonda-forms' ) ),
			'theme'   => 'ribbon',
		),
	),
	'testimonial'    => array(
		'name'        => __( 'Testimonial', 'liberonda-forms' ),
		'description' => __( 'Kind words with name, picture and the permission to publish them.', 'liberonda-forms' ),
		'words'       => __( 'testimonial, review, quote, reference, publish, stars', 'liberonda-forms' ),
		'examples'    => true,
		'preset'      => 'editorial',
		'fields'      => array(
			Kit::field( 'stars', 'rating', __( 'Your rating', 'liberonda-forms' ), array( 'required' => true, 'symbol' => 'star', 'symbol_size' => 'large' ) ),
			Kit::words( 'review', __( 'In your words', 'liberonda-forms' ), array( 'required' => true, 'rows' => 5, 'maxlength' => 800, 'placeholder' => __( 'What was the problem, what did we do, what changed?', 'liberonda-forms' ) ) ),
			Kit::name(),
			Kit::field( 'role', 'text', __( 'What you do, and where', 'liberonda-forms' ), array( 'width' => 'half', 'icon' => 'briefcase', 'placeholder' => __( 'Owner, Bakery Rossi', 'liberonda-forms' ) ) ),
			Kit::email(),
			Kit::field( 'picture', 'file', __( 'Your picture', 'liberonda-forms' ), array( 'kinds' => array( 'image' ), 'max_size' => '5', 'camera' => 'user' ) ),
			Kit::pick( 'publish', 'radio', __( 'May we publish it?', 'liberonda-forms' ), array( 'full' => __( 'Yes, with my name and picture', 'liberonda-forms' ), 'first' => __( 'Yes, with my first name only', 'liberonda-forms' ), 'no' => __( 'No, it is for you', 'liberonda-forms' ) ), array( 'required' => true, 'help' => __( 'You can change your mind at any time: write to us and we will take it down.', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Send my words', 'liberonda-forms' ),
		'subject'     => __( 'Testimonial of {field:name}: {field:stars}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you! You made our day.', 'liberonda-forms' ),
		'screen'      => array( 'confetti' => true ),
		'letter'      => array(
			'subject' => __( 'Thank you for your words', 'liberonda-forms' ),
			'title'   => __( 'You made our day', 'liberonda-forms' ),
			'lines'   => array( __( 'thank you for taking the time. This is what you sent us and how we may use it:', 'liberonda-forms' ) ),
			'answers' => array( 'review', 'publish' ),
			'theme'   => 'margin',
		),
	),
	'suggestion'     => array(
		'name'        => __( 'Idea box', 'liberonda-forms' ),
		'description' => __( 'Ideas from customers or colleagues, with a name or without.', 'liberonda-forms' ),
		'words'       => __( 'suggestion, idea, improvement, box, anonymous', 'liberonda-forms' ),
		'preset'      => 'playful',
		'fields'      => array(
			Kit::pick( 'about', 'radio', __( 'Your idea is about', 'liberonda-forms' ), array( 'product' => Kit::choice( __( 'Our products', 'liberonda-forms' ), 'package' ), 'service' => Kit::choice( __( 'Our service', 'liberonda-forms' ), 'handshake' ), 'site' => Kit::choice( __( 'The website', 'liberonda-forms' ), 'monitor' ), 'other' => Kit::choice( __( 'Something else', 'liberonda-forms' ), 'lightbulb' ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' ) ),
			Kit::words( 'idea', __( 'Your idea', 'liberonda-forms' ), array( 'required' => true, 'rows' => 5 ) ),
			Kit::field( 'helps', 'text', __( 'Whom does it help?', 'liberonda-forms' ) ),
			Kit::field( 'known', 'yesno', __( 'May we know who you are?', 'liberonda-forms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row', 'yes_label' => __( 'Yes, here I am', 'liberonda-forms' ), 'no_label' => __( 'I prefer not', 'liberonda-forms' ) ) ),
			Kit::name( array( 'logic' => Kit::show( 'known', '1' ) ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'logic' => Kit::show( 'known', '1' ) ) ),
		),
		'submit'      => __( 'Drop it in the box', 'liberonda-forms' ),
		'subject'     => __( 'New idea: {field:about}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. Good things often start with one idea.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for your idea', 'liberonda-forms' ),
			'title'   => __( 'Thank you for your idea', 'liberonda-forms' ),
			'lines'   => array( __( 'it is in the box. We read all of them, and will write to you if we use yours.', 'liberonda-forms' ) ),
			'theme'   => 'studio',
		),
	),
);
