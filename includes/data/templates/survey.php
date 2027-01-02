<?php
/**
 * Ready forms: surveys and quizzes.
 *
 * @package Liberonda\Forms
 */

use Liberonda\Forms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'customer_survey' => array(
		'name'        => __( 'Customer survey', 'liberonda-forms' ),
		'description' => __( 'Three short steps: how people found you, what they think, what they miss.', 'liberonda-forms' ),
		'words'       => __( 'survey, customers, satisfaction, research, questions, market', 'liberonda-forms' ),
		'preset'      => 'cloud',
		'fields'      => array(
			Kit::field( 'step_first', 'page', __( 'To begin with', 'liberonda-forms' ) ),
			Kit::pick( 'found', 'radio', __( 'How did you find us?', 'liberonda-forms' ), array( 'friend' => __( 'From a friend', 'liberonda-forms' ), 'search' => __( 'With a search', 'liberonda-forms' ), 'social' => __( 'On social media', 'liberonda-forms' ), 'passing' => __( 'Passing by', 'liberonda-forms' ) ), array( 'required' => true, 'other' => true ) ),
			Kit::pick( 'often', 'radio', __( 'How often do you buy from us?', 'liberonda-forms' ), array( 'first' => __( 'It was the first time', 'liberonda-forms' ), 'year' => __( 'A few times a year', 'liberonda-forms' ), 'month' => __( 'Every month', 'liberonda-forms' ), 'week' => __( 'Every week', 'liberonda-forms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::field( 'step_opinion', 'page', __( 'Your opinion', 'liberonda-forms' ) ),
			Kit::table( 'agree', __( 'How much do you agree?', 'liberonda-forms' ), array( 'quality' => __( 'The quality is good', 'liberonda-forms' ), 'price' => __( 'The price is fair', 'liberonda-forms' ), 'staff' => __( 'The staff is kind', 'liberonda-forms' ), 'easy' => __( 'It is easy to buy', 'liberonda-forms' ) ), array( '1' => __( 'No', 'liberonda-forms' ), '2' => __( 'Not really', 'liberonda-forms' ), '3' => __( 'In part', 'liberonda-forms' ), '4' => __( 'Yes', 'liberonda-forms' ) ), array( 'required' => true ) ),
			Kit::pick( 'matters', 'ranking', __( 'What matters most to you?', 'liberonda-forms' ), array( 'price' => __( 'Price', 'liberonda-forms' ), 'quality' => __( 'Quality', 'liberonda-forms' ), 'speed' => __( 'Speed', 'liberonda-forms' ), 'nature' => __( 'Respect for nature', 'liberonda-forms' ) ), array( 'help' => __( 'The most important first.', 'liberonda-forms' ) ) ),
			Kit::field( 'step_last', 'page', __( 'Last question', 'liberonda-forms' ) ),
			Kit::words( 'missing', __( 'What do you miss?', 'liberonda-forms' ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'label' => __( 'E-mail, if you want to know the results', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Finish', 'liberonda-forms' ),
		'subject'     => __( 'New answers to the survey', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you for your time. Your answers help us decide what to do next.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for your answers', 'liberonda-forms' ),
			'title'   => __( 'Thank you for your time', 'liberonda-forms' ),
			'lines'   => array( __( 'when the survey is over we will send you the results.', 'liberonda-forms' ) ),
			'theme'   => 'bulletin',
		),
		'settings'    => array( 'progress' => 'bar' ),
	),
	'staff_survey'    => array(
		'name'        => __( 'Staff survey', 'liberonda-forms' ),
		'description' => __( 'Without names: how people feel at work and what would help.', 'liberonda-forms' ),
		'words'       => __( 'employees, team, anonymous, climate, work, wellbeing', 'liberonda-forms' ),
		'preset'      => 'corporate',
		'fields'      => array(
			Kit::note( 'anonymous', __( 'We do not ask who you are. Please do not write names in your answers.', 'liberonda-forms' ), 'info' ),
			Kit::field( 'mood', 'rating', __( 'How do you feel at work these days?', 'liberonda-forms' ), array( 'required' => true, 'symbol' => 'faces', 'symbol_size' => 'large' ) ),
			Kit::table( 'agree', __( 'How true is it for you?', 'liberonda-forms' ), array( 'clear' => __( 'I know what is expected of me', 'liberonda-forms' ), 'tools' => __( 'I have what I need to work well', 'liberonda-forms' ), 'heard' => __( 'My ideas are heard', 'liberonda-forms' ), 'learn' => __( 'I am learning new things', 'liberonda-forms' ), 'balance' => __( 'Work leaves room for my life', 'liberonda-forms' ) ), array( '1' => __( 'Never', 'liberonda-forms' ), '2' => __( 'Sometimes', 'liberonda-forms' ), '3' => __( 'Often', 'liberonda-forms' ), '4' => __( 'Always', 'liberonda-forms' ) ), array( 'required' => true ) ),
			Kit::field( 'recommend', 'scale', __( 'Would you tell a friend to work here?', 'liberonda-forms' ), array( 'required' => true, 'min' => 0, 'max' => 10, 'low_label' => __( 'Not at all', 'liberonda-forms' ), 'high_label' => __( 'Of course', 'liberonda-forms' ) ) ),
			Kit::words( 'keep', __( 'What should we keep?', 'liberonda-forms' ), array( 'rows' => 3, 'width' => 'half' ) ),
			Kit::words( 'change', __( 'What should we change?', 'liberonda-forms' ), array( 'rows' => 3, 'width' => 'half' ) ),
		),
		'submit'      => __( 'Send', 'liberonda-forms' ),
		'subject'     => __( 'New answers to the staff survey', 'liberonda-forms' ),
		// Nothing here says who answers.
		'consent'     => false,
		'thanks'      => __( 'Thank you. We read every answer, and we will tell everybody what changes.', 'liberonda-forms' ),
	),
	'event_survey'    => array(
		'name'        => __( 'After an event', 'liberonda-forms' ),
		'description' => __( 'What participants liked and would like next time.', 'liberonda-forms' ),
		'words'       => __( 'event, survey, participants, evaluation, conference, workshop', 'liberonda-forms' ),
		'preset'      => 'sunset',
		'fields'      => array(
			Kit::field( 'overall', 'rating', __( 'The event as a whole', 'liberonda-forms' ), array( 'required' => true, 'symbol' => 'star', 'symbol_size' => 'large' ) ),
			Kit::table( 'parts', __( 'And in detail', 'liberonda-forms' ), array( 'topics' => __( 'Topics', 'liberonda-forms' ), 'speakers' => __( 'Speakers', 'liberonda-forms' ), 'place' => __( 'Place', 'liberonda-forms' ), 'food' => __( 'Food and drinks', 'liberonda-forms' ) ), array(), array( 'row_answer' => 'rating', 'points' => 5 ) ),
			Kit::pick( 'length', 'radio', __( 'It was', 'liberonda-forms' ), array( 'short' => __( 'Too short', 'liberonda-forms' ), 'right' => __( 'Just right', 'liberonda-forms' ), 'long' => __( 'Too long', 'liberonda-forms' ) ), array( 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::words( 'best', __( 'The moment you will remember', 'liberonda-forms' ), array( 'rows' => 3 ) ),
			Kit::words( 'next', __( 'A topic for next time', 'liberonda-forms' ), array( 'rows' => 2 ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'label' => __( 'E-mail, if you want to hear about the next event', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Send', 'liberonda-forms' ),
		'subject'     => __( 'Event: {field:overall}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you for coming, and for telling us.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for coming', 'liberonda-forms' ),
			'title'   => __( 'Thank you for coming', 'liberonda-forms' ),
			'lines'   => array( __( 'we will write to you when the next event has a date.', 'liberonda-forms' ) ),
			'theme'   => 'banner',
		),
	),
	'poll'            => array(
		'name'        => __( 'Quick poll', 'liberonda-forms' ),
		'description' => __( 'One question and one tap. No personal data.', 'liberonda-forms' ),
		'words'       => __( 'poll, vote, question, choice, anonymous, quick', 'liberonda-forms' ),
		'preset'      => 'neon',
		'fields'      => array(
			Kit::pick( 'vote', 'radio', __( 'Where should our next trip go?', 'liberonda-forms' ), array( 'mountains' => Kit::choice( __( 'Mountains', 'liberonda-forms' ), 'mountain' ), 'sea' => Kit::choice( __( 'Sea', 'liberonda-forms' ), 'waves' ), 'city' => Kit::choice( __( 'A city', 'liberonda-forms' ), 'building-2' ), 'forest' => Kit::choice( __( 'Forest', 'liberonda-forms' ), 'trees' ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' ) ),
			Kit::field( 'reason', 'text', __( 'Why?', 'liberonda-forms' ), array( 'maxlength' => 200 ) ),
		),
		'submit'      => __( 'Vote', 'liberonda-forms' ),
		'subject'     => __( 'New vote: {field:vote}', 'liberonda-forms' ),
		// Nothing here says who answers.
		'consent'     => false,
		'thanks'      => __( 'Your vote counts. Thank you!', 'liberonda-forms' ),
		'screen'      => array( 'confetti' => true ),
	),
	'quiz'            => array(
		'name'        => __( 'Quiz with points', 'liberonda-forms' ),
		'description' => __( 'Five questions, points worked out at once and a message that fits the result.', 'liberonda-forms' ),
		'words'       => __( 'quiz, game, points, score, questions, test, trivia', 'liberonda-forms' ),
		'preset'      => 'playful',
		'fields'      => array(
			Kit::pick( 'q_planet', 'radio', __( 'Which planet is the largest?', 'liberonda-forms' ), array( 'saturn' => Kit::choice( __( 'Saturn', 'liberonda-forms' ), '', '0' ), 'jupiter' => Kit::choice( __( 'Jupiter', 'liberonda-forms' ), '', '1' ), 'earth' => Kit::choice( __( 'Earth', 'liberonda-forms' ), '', '0' ) ), array( 'required' => true, 'display' => 'buttons', 'shuffle' => true ) ),
			Kit::pick( 'q_river', 'radio', __( 'Which river flows through Paris?', 'liberonda-forms' ), array( 'seine' => Kit::choice( __( 'The Seine', 'liberonda-forms' ), '', '1' ), 'rhone' => Kit::choice( __( 'The Rhone', 'liberonda-forms' ), '', '0' ), 'loire' => Kit::choice( __( 'The Loire', 'liberonda-forms' ), '', '0' ) ), array( 'required' => true, 'display' => 'buttons', 'shuffle' => true ) ),
			Kit::pick( 'q_bees', 'radio', __( 'How many legs does a bee have?', 'liberonda-forms' ), array( 'four' => Kit::choice( __( 'Four', 'liberonda-forms' ), '', '0' ), 'six' => Kit::choice( __( 'Six', 'liberonda-forms' ), '', '1' ), 'eight' => Kit::choice( __( 'Eight', 'liberonda-forms' ), '', '0' ) ), array( 'required' => true, 'display' => 'buttons' ) ),
			Kit::pick( 'q_painter', 'radio', __( 'Who painted the Mona Lisa?', 'liberonda-forms' ), array( 'raphael' => Kit::choice( __( 'Raphael', 'liberonda-forms' ), '', '0' ), 'leonardo' => Kit::choice( __( 'Leonardo da Vinci', 'liberonda-forms' ), '', '1' ), 'titian' => Kit::choice( __( 'Titian', 'liberonda-forms' ), '', '0' ) ), array( 'required' => true, 'display' => 'buttons', 'shuffle' => true ) ),
			Kit::pick( 'q_water', 'radio', __( 'At how many degrees does water freeze?', 'liberonda-forms' ), array( 'zero' => Kit::choice( __( '0 °C', 'liberonda-forms' ), '', '1' ), 'four' => Kit::choice( __( '4 °C', 'liberonda-forms' ), '', '0' ), 'ten' => Kit::choice( __( '-10 °C', 'liberonda-forms' ), '', '0' ) ), array( 'required' => true, 'display' => 'buttons', 'shuffle' => true ) ),
			Kit::field( 'points', 'calculation', __( 'Points', 'liberonda-forms' ), array( 'formula' => '{q_planet} + {q_river} + {q_bees} + {q_painter} + {q_water}', 'decimals' => 0, 'hide' => true, 'suffix' => "\u{00A0}/ 5" ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'label' => __( 'E-mail, if you want the result in writing', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Show my points', 'liberonda-forms' ),
		'subject'     => __( 'Quiz: {field:points}', 'liberonda-forms' ),
		'confirmations' => array(
			array( 'message' => '<p>' . __( '{field:points}. Perfect! You know it all.', 'liberonda-forms' ) . '</p>', 'when' => Kit::all( Kit::rule( 'points', '5' ) ), 'confetti' => true, 'buttons' => array( array( 'id' => 'b000001', 'type' => 'again', 'label' => __( 'Play again', 'liberonda-forms' ) ) ) ),
			array( 'message' => '<p>' . __( '{field:points}. Well done!', 'liberonda-forms' ) . '</p>', 'when' => Kit::all( Kit::rule( 'points', '3', 'gte' ) ), 'buttons' => array( array( 'id' => 'b000001', 'type' => 'again', 'label' => __( 'Play again', 'liberonda-forms' ) ) ) ),
		),
		'thanks'      => __( '{field:points}. Try again: you will do better!', 'liberonda-forms' ),
		'screen'      => array( 'buttons' => array( array( 'id' => 'b000001', 'type' => 'again', 'label' => __( 'Play again', 'liberonda-forms' ) ) ) ),
		'letter'      => array(
			'subject' => __( 'Your result: {field:points}', 'liberonda-forms' ),
			'title'   => __( 'Your result: {field:points}', 'liberonda-forms' ),
			'lines'   => array( __( 'thank you for playing. Send the quiz to a friend and see who wins.', 'liberonda-forms' ) ),
			'theme'   => 'studio',
		),
	),
	'knowledge_test'  => array(
		'name'        => __( 'Test with certificate', 'liberonda-forms' ),
		'description' => __( 'A final test: who passes gets a certificate as a PDF.', 'liberonda-forms' ),
		'words'       => __( 'exam, test, certificate, training, course, safety, pass', 'liberonda-forms' ),
		'preset'      => 'corporate',
		'fields'      => array(
			Kit::field( 'step_person', 'page', __( 'Your details', 'liberonda-forms' ) ),
			Kit::name( array( 'help' => __( 'As it should be on the certificate.', 'liberonda-forms' ) ) ),
			Kit::email( array( 'width' => 'full' ) ),
			Kit::field( 'step_test', 'page', __( 'The test', 'liberonda-forms' ) ),
			Kit::pick( 'q_fire', 'radio', __( 'You see a small fire in the office. What do you do first?', 'liberonda-forms' ), array( 'alarm' => Kit::choice( __( 'I raise the alarm', 'liberonda-forms' ), '', '1' ), 'bag' => Kit::choice( __( 'I fetch my bag', 'liberonda-forms' ), '', '0' ), 'window' => Kit::choice( __( 'I open the windows', 'liberonda-forms' ), '', '0' ) ), array( 'required' => true ) ),
			Kit::pick( 'q_lift', 'radio', __( 'How do you leave the building?', 'liberonda-forms' ), array( 'lift' => Kit::choice( __( 'With the lift', 'liberonda-forms' ), '', '0' ), 'stairs' => Kit::choice( __( 'By the stairs', 'liberonda-forms' ), '', '1' ) ), array( 'required' => true ) ),
			Kit::pick( 'q_cable', 'radio', __( 'A cable is damaged.', 'liberonda-forms' ), array( 'tape' => Kit::choice( __( 'I fix it with tape', 'liberonda-forms' ), '', '0' ), 'report' => Kit::choice( __( 'I stop using it and report it', 'liberonda-forms' ), '', '1' ), 'ignore' => Kit::choice( __( 'I am careful and go on', 'liberonda-forms' ), '', '0' ) ), array( 'required' => true ) ),
			Kit::pick( 'q_exit', 'radio', __( 'What may stand in front of an emergency exit?', 'liberonda-forms' ), array( 'boxes' => Kit::choice( __( 'Boxes, for a short time', 'liberonda-forms' ), '', '0' ), 'plants' => Kit::choice( __( 'Plants', 'liberonda-forms' ), '', '0' ), 'nothing' => Kit::choice( __( 'Nothing, ever', 'liberonda-forms' ), '', '1' ) ), array( 'required' => true ) ),
			Kit::field( 'result', 'calculation', __( 'Result', 'liberonda-forms' ), array( 'formula' => '( {q_fire} + {q_lift} + {q_cable} + {q_exit} ) * 25', 'decimals' => 0, 'suffix' => '%', 'hide' => true ) ),
		),
		'submit'      => __( 'Hand in the test', 'liberonda-forms' ),
		'subject'     => __( 'Test of {field:name}: {field:result}', 'liberonda-forms' ),
		'confirmations' => array(
			array( 'message' => '<p>' . __( 'You passed with {field:result}. Here is your certificate.', 'liberonda-forms' ) . '</p>', 'when' => Kit::all( Kit::rule( 'result', '75', 'gte' ) ), 'confetti' => true ),
		),
		'thanks'      => __( 'You got {field:result}, and 75% is needed. Read the material again and try once more.', 'liberonda-forms' ),
		'screen'      => array( 'buttons' => array( array( 'id' => 'b000001', 'type' => 'again', 'label' => __( 'Try again', 'liberonda-forms' ) ) ) ),
		'letter'      => array(
			'subject' => __( 'Your test: {field:result}', 'liberonda-forms' ),
			'title'   => __( 'Your result: {field:result}', 'liberonda-forms' ),
			'lines'   => array( __( 'you need 75% to pass. If you did, your certificate is attached. If not, read the material again and try once more.', 'liberonda-forms' ) ),
			'theme'   => 'ledger',
		),
		'settings'    => array(
			'progress' => 'steps',
			'pdf'      => array( 'enabled' => true, 'template' => 'certificate', 'landscape' => true, 'font' => 'display', 'numbers' => false, 'margin' => 24, 'color' => '#8a6a1f', 'title' => __( 'Test certificate', 'liberonda-forms' ), 'attach' => array( 'n00000b' ), 'on_screen' => true, 'when' => Kit::all( Kit::rule( 'result', '75', 'gte' ) ), 'blocks' => array(
				array( 'id' => 'p000001', 'type' => 'text', 'html' => '<p>' . __( 'This is to certify that', 'liberonda-forms' ) . '</p>', 'align' => 'center' ),
				array( 'id' => 'p000002', 'type' => 'heading', 'text' => '{field:name}', 'align' => 'center', 'size' => 'large' ),
				array( 'id' => 'p000003', 'type' => 'text', 'html' => '<p>' . __( 'passed the test on safety at work with {field:result} on {entry:day}.', 'liberonda-forms' ) . '</p>', 'align' => 'center' ),
			) ),
		),
	),
);
