<?php
/**
 * Ready forms: feedback.
 *
 * @package OpenForms
 */

use OpenForms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'feedback'       => array(
		'name'        => __( 'Feedback', 'openforms' ),
		'description' => __( 'A rating and a comment.', 'openforms' ),
		'words'       => __( 'feedback, opinion, rating, comment, faces, satisfaction', 'openforms' ),
		'preset'      => 'filled',
		'fields'      => array(
			Kit::field( 'rating', 'rating', __( 'How was your experience?', 'openforms' ), array( 'required' => true, 'symbol' => 'faces', 'symbol_size' => 'large', 'point_names' => __( "Very bad\nBad\nSo-so\nGood\nExcellent", 'openforms' ) ) ),
			Kit::words( 'wrong', __( 'We are sorry. What went wrong?', 'openforms' ), array( 'required' => true, 'logic' => array( Kit::action( 'show', Kit::rule( 'rating', array( '1', '2' ), 'in' ) ) ) ) ),
			Kit::words( 'comment', __( 'What should we know?', 'openforms' ), array( 'rows' => 3 ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'label' => __( 'E-mail, for an answer', 'openforms' ) ) ),
		),
		'submit'      => __( 'Send feedback', 'openforms' ),
		'subject'     => __( 'New feedback: {field:rating}', 'openforms' ),
		'thanks'      => __( 'Thank you for your feedback.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for your feedback', 'openforms' ),
			'title'   => __( 'Thank you for your feedback', 'openforms' ),
			'lines'   => array( __( 'we read every word, and we will answer you if there is something to put right.', 'openforms' ) ),
			'theme'   => 'plain',
		),
	),
	'nps'            => array(
		'name'        => __( 'Would you recommend us? (NPS)', 'openforms' ),
		'description' => __( 'The 0 to 10 question, with a second one that fits the answer.', 'openforms' ),
		'words'       => __( 'nps, net promoter score, recommend, loyalty, satisfaction', 'openforms' ),
		'preset'      => 'floating',
		'fields'      => array(
			Kit::field( 'score', 'scale', __( 'How likely are you to recommend us to a friend?', 'openforms' ), array( 'required' => true, 'min' => 0, 'max' => 10, 'low_label' => __( 'Not at all likely', 'openforms' ), 'high_label' => __( 'Extremely likely', 'openforms' ), 'tones' => 'traffic' ) ),
			Kit::words( 'missing', __( 'What disappointed you most?', 'openforms' ), array( 'rows' => 3, 'logic' => array( Kit::action( 'show', Kit::rule( 'score', '6', 'lte' ) ) ) ) ),
			Kit::words( 'better', __( 'What would make it a 10?', 'openforms' ), array( 'rows' => 3, 'logic' => array( Kit::action( 'show', Kit::rule( 'score', array( '7', '8' ), 'in' ) ) ) ) ),
			Kit::words( 'best', __( 'What do you like most?', 'openforms' ), array( 'rows' => 3, 'logic' => array( Kit::action( 'show', Kit::rule( 'score', '9', 'gte' ) ) ) ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'label' => __( 'E-mail, if we may write', 'openforms' ) ) ),
		),
		'submit'      => __( 'Send', 'openforms' ),
		'subject'     => __( 'Recommendation: {field:score}', 'openforms' ),
		'confirmations' => array(
			array( 'message' => '<p>' . __( 'Thank you for being honest. We will work on it.', 'openforms' ) . '</p>', 'when' => Kit::all( Kit::rule( 'score', '6', 'lte' ) ) ),
		),
		'thanks'      => __( 'Thank you! It means a lot to us.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for your answer', 'openforms' ),
			'title'   => __( 'Thank you for your answer', 'openforms' ),
			'lines'   => array( __( 'your answer was {field:score}. We read every comment and will write to you if we have a question.', 'openforms' ) ),
			'theme'   => 'plain',
		),
	),
	'after_service'  => array(
		'name'        => __( 'After a purchase or repair', 'openforms' ),
		'description' => __( 'Stars for speed, kindness and result, linked to the order.', 'openforms' ),
		'words'       => __( 'customer satisfaction, csat, order, service, delivery, stars', 'openforms' ),
		'preset'      => 'material',
		'fields'      => array(
			Kit::field( 'order_number', 'text', __( 'Order number', 'openforms' ), array( 'icon' => 'package', 'prefill' => 'order_number' ) ),
			Kit::table( 'marks', __( 'How did we do?', 'openforms' ), array( 'speed' => __( 'Speed', 'openforms' ), 'kindness' => __( 'Kindness', 'openforms' ), 'clarity' => __( 'Clear information', 'openforms' ), 'result' => __( 'Result', 'openforms' ) ), array(), array( 'required' => true, 'row_answer' => 'rating', 'points' => 5 ) ),
			Kit::field( 'solved', 'yesno', __( 'Did you get what you needed?', 'openforms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row' ) ),
			Kit::words( 'open_point', __( 'What is still missing?', 'openforms' ), array( 'required' => true, 'rows' => 3, 'logic' => Kit::show( 'solved', '0' ) ) ),
			Kit::words( 'comment', __( 'Anything else?', 'openforms' ), array( 'rows' => 3 ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'label' => __( 'E-mail, for an answer', 'openforms' ), 'logic' => array( Kit::action( 'require', Kit::rule( 'solved', '0' ) ) ) ) ),
		),
		'submit'      => __( 'Send', 'openforms' ),
		'subject'     => __( 'Service of order {field:order_number}', 'openforms' ),
		'thanks'      => __( 'Thank you. If something is still missing, we will write to you.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for your feedback', 'openforms' ),
			'title'   => __( 'Thank you for your feedback', 'openforms' ),
			'lines'   => array( __( 'we read every word, and we will answer you if there is something to put right.', 'openforms' ) ),
			'theme'   => 'ribbon',
		),
	),
	'testimonial'    => array(
		'name'        => __( 'Testimonial', 'openforms' ),
		'description' => __( 'Kind words with name, picture and the permission to publish them.', 'openforms' ),
		'words'       => __( 'testimonial, review, quote, reference, publish, stars', 'openforms' ),
		'examples'    => true,
		'preset'      => 'editorial',
		'fields'      => array(
			Kit::field( 'stars', 'rating', __( 'Your rating', 'openforms' ), array( 'required' => true, 'symbol' => 'star', 'symbol_size' => 'large' ) ),
			Kit::words( 'review', __( 'In your words', 'openforms' ), array( 'required' => true, 'rows' => 5, 'maxlength' => 800, 'placeholder' => __( 'What was the problem, what did we do, what changed?', 'openforms' ) ) ),
			Kit::name(),
			Kit::field( 'role', 'text', __( 'What you do, and where', 'openforms' ), array( 'width' => 'half', 'icon' => 'briefcase', 'placeholder' => __( 'Owner, Bakery Rossi', 'openforms' ) ) ),
			Kit::email(),
			Kit::field( 'picture', 'file', __( 'Your picture', 'openforms' ), array( 'kinds' => array( 'image' ), 'max_size' => '5', 'camera' => 'user' ) ),
			Kit::pick( 'publish', 'radio', __( 'May we publish it?', 'openforms' ), array( 'full' => __( 'Yes, with my name and picture', 'openforms' ), 'first' => __( 'Yes, with my first name only', 'openforms' ), 'no' => __( 'No, it is for you', 'openforms' ) ), array( 'required' => true, 'help' => __( 'You can change your mind at any time: write to us and we will take it down.', 'openforms' ) ) ),
		),
		'submit'      => __( 'Send my words', 'openforms' ),
		'subject'     => __( 'Testimonial of {field:name}: {field:stars}', 'openforms' ),
		'thanks'      => __( 'Thank you! You made our day.', 'openforms' ),
		'screen'      => array( 'confetti' => true ),
		'letter'      => array(
			'subject' => __( 'Thank you for your words', 'openforms' ),
			'title'   => __( 'You made our day', 'openforms' ),
			'lines'   => array( __( 'thank you for taking the time. This is what you sent us and how we may use it:', 'openforms' ) ),
			'answers' => array( 'review', 'publish' ),
			'theme'   => 'margin',
		),
	),
	'suggestion'     => array(
		'name'        => __( 'Idea box', 'openforms' ),
		'description' => __( 'Ideas from customers or colleagues, with a name or without.', 'openforms' ),
		'words'       => __( 'suggestion, idea, improvement, box, anonymous', 'openforms' ),
		'preset'      => 'playful',
		'fields'      => array(
			Kit::pick( 'about', 'radio', __( 'Your idea is about', 'openforms' ), array( 'product' => Kit::choice( __( 'Our products', 'openforms' ), 'package' ), 'service' => Kit::choice( __( 'Our service', 'openforms' ), 'handshake' ), 'site' => Kit::choice( __( 'The website', 'openforms' ), 'monitor' ), 'other' => Kit::choice( __( 'Something else', 'openforms' ), 'lightbulb' ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' ) ),
			Kit::words( 'idea', __( 'Your idea', 'openforms' ), array( 'required' => true, 'rows' => 5 ) ),
			Kit::field( 'helps', 'text', __( 'Whom does it help?', 'openforms' ) ),
			Kit::field( 'known', 'yesno', __( 'May we know who you are?', 'openforms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row', 'yes_label' => __( 'Yes, here I am', 'openforms' ), 'no_label' => __( 'I prefer not', 'openforms' ) ) ),
			Kit::name( array( 'logic' => Kit::show( 'known', '1' ) ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'logic' => Kit::show( 'known', '1' ) ) ),
		),
		'submit'      => __( 'Drop it in the box', 'openforms' ),
		'subject'     => __( 'New idea: {field:about}', 'openforms' ),
		'thanks'      => __( 'Thank you. Good things often start with one idea.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for your idea', 'openforms' ),
			'title'   => __( 'Thank you for your idea', 'openforms' ),
			'lines'   => array( __( 'it is in the box. We read all of them, and will write to you if we use yours.', 'openforms' ) ),
			'theme'   => 'studio',
		),
	),
);
