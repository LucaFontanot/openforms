<?php
/**
 * Ready forms: surveys and quizzes.
 *
 * @package OpenForms
 */

use OpenForms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'customer_survey' => array(
		'name'        => __( 'Customer survey', 'openforms' ),
		'description' => __( 'Three short steps: how people found you, what they think, what they miss.', 'openforms' ),
		'words'       => __( 'survey, customers, satisfaction, research, questions, market', 'openforms' ),
		'preset'      => 'cloud',
		'fields'      => array(
			Kit::field( 'step_first', 'page', __( 'To begin with', 'openforms' ) ),
			Kit::pick( 'found', 'radio', __( 'How did you find us?', 'openforms' ), array( 'friend' => __( 'From a friend', 'openforms' ), 'search' => __( 'With a search', 'openforms' ), 'social' => __( 'On social media', 'openforms' ), 'passing' => __( 'Passing by', 'openforms' ) ), array( 'required' => true, 'other' => true ) ),
			Kit::pick( 'often', 'radio', __( 'How often do you buy from us?', 'openforms' ), array( 'first' => __( 'It was the first time', 'openforms' ), 'year' => __( 'A few times a year', 'openforms' ), 'month' => __( 'Every month', 'openforms' ), 'week' => __( 'Every week', 'openforms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::field( 'step_opinion', 'page', __( 'Your opinion', 'openforms' ) ),
			Kit::table( 'agree', __( 'How much do you agree?', 'openforms' ), array( 'quality' => __( 'The quality is good', 'openforms' ), 'price' => __( 'The price is fair', 'openforms' ), 'staff' => __( 'The staff is kind', 'openforms' ), 'easy' => __( 'It is easy to buy', 'openforms' ) ), array( '1' => __( 'No', 'openforms' ), '2' => __( 'Not really', 'openforms' ), '3' => __( 'In part', 'openforms' ), '4' => __( 'Yes', 'openforms' ) ), array( 'required' => true ) ),
			Kit::pick( 'matters', 'ranking', __( 'What matters most to you?', 'openforms' ), array( 'price' => __( 'Price', 'openforms' ), 'quality' => __( 'Quality', 'openforms' ), 'speed' => __( 'Speed', 'openforms' ), 'nature' => __( 'Respect for nature', 'openforms' ) ), array( 'help' => __( 'The most important first.', 'openforms' ) ) ),
			Kit::field( 'step_last', 'page', __( 'Last question', 'openforms' ) ),
			Kit::words( 'missing', __( 'What do you miss?', 'openforms' ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'label' => __( 'E-mail, if you want to know the results', 'openforms' ) ) ),
		),
		'submit'      => __( 'Finish', 'openforms' ),
		'subject'     => __( 'New answers to the survey', 'openforms' ),
		'thanks'      => __( 'Thank you for your time. Your answers help us decide what to do next.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for your answers', 'openforms' ),
			'title'   => __( 'Thank you for your time', 'openforms' ),
			'lines'   => array( __( 'when the survey is over we will send you the results.', 'openforms' ) ),
			'theme'   => 'bulletin',
		),
		'settings'    => array( 'progress' => 'bar' ),
	),
	'staff_survey'    => array(
		'name'        => __( 'Staff survey', 'openforms' ),
		'description' => __( 'Without names: how people feel at work and what would help.', 'openforms' ),
		'words'       => __( 'employees, team, anonymous, climate, work, wellbeing', 'openforms' ),
		'preset'      => 'corporate',
		'fields'      => array(
			Kit::note( 'anonymous', __( 'We do not ask who you are. Please do not write names in your answers.', 'openforms' ), 'info' ),
			Kit::field( 'mood', 'rating', __( 'How do you feel at work these days?', 'openforms' ), array( 'required' => true, 'symbol' => 'faces', 'symbol_size' => 'large' ) ),
			Kit::table( 'agree', __( 'How true is it for you?', 'openforms' ), array( 'clear' => __( 'I know what is expected of me', 'openforms' ), 'tools' => __( 'I have what I need to work well', 'openforms' ), 'heard' => __( 'My ideas are heard', 'openforms' ), 'learn' => __( 'I am learning new things', 'openforms' ), 'balance' => __( 'Work leaves room for my life', 'openforms' ) ), array( '1' => __( 'Never', 'openforms' ), '2' => __( 'Sometimes', 'openforms' ), '3' => __( 'Often', 'openforms' ), '4' => __( 'Always', 'openforms' ) ), array( 'required' => true ) ),
			Kit::field( 'recommend', 'scale', __( 'Would you tell a friend to work here?', 'openforms' ), array( 'required' => true, 'min' => 0, 'max' => 10, 'low_label' => __( 'Not at all', 'openforms' ), 'high_label' => __( 'Of course', 'openforms' ) ) ),
			Kit::words( 'keep', __( 'What should we keep?', 'openforms' ), array( 'rows' => 3, 'width' => 'half' ) ),
			Kit::words( 'change', __( 'What should we change?', 'openforms' ), array( 'rows' => 3, 'width' => 'half' ) ),
		),
		'submit'      => __( 'Send', 'openforms' ),
		'subject'     => __( 'New answers to the staff survey', 'openforms' ),
		// Nothing here says who answers.
		'consent'     => false,
		'thanks'      => __( 'Thank you. We read every answer, and we will tell everybody what changes.', 'openforms' ),
	),
	'event_survey'    => array(
		'name'        => __( 'After an event', 'openforms' ),
		'description' => __( 'What participants liked and would like next time.', 'openforms' ),
		'words'       => __( 'event, survey, participants, evaluation, conference, workshop', 'openforms' ),
		'preset'      => 'sunset',
		'fields'      => array(
			Kit::field( 'overall', 'rating', __( 'The event as a whole', 'openforms' ), array( 'required' => true, 'symbol' => 'star', 'symbol_size' => 'large' ) ),
			Kit::table( 'parts', __( 'And in detail', 'openforms' ), array( 'topics' => __( 'Topics', 'openforms' ), 'speakers' => __( 'Speakers', 'openforms' ), 'place' => __( 'Place', 'openforms' ), 'food' => __( 'Food and drinks', 'openforms' ) ), array(), array( 'row_answer' => 'rating', 'points' => 5 ) ),
			Kit::pick( 'length', 'radio', __( 'It was', 'openforms' ), array( 'short' => __( 'Too short', 'openforms' ), 'right' => __( 'Just right', 'openforms' ), 'long' => __( 'Too long', 'openforms' ) ), array( 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::words( 'best', __( 'The moment you will remember', 'openforms' ), array( 'rows' => 3 ) ),
			Kit::words( 'next', __( 'A topic for next time', 'openforms' ), array( 'rows' => 2 ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'label' => __( 'E-mail, if you want to hear about the next event', 'openforms' ) ) ),
		),
		'submit'      => __( 'Send', 'openforms' ),
		'subject'     => __( 'Event: {field:overall}', 'openforms' ),
		'thanks'      => __( 'Thank you for coming, and for telling us.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for coming', 'openforms' ),
			'title'   => __( 'Thank you for coming', 'openforms' ),
			'lines'   => array( __( 'we will write to you when the next event has a date.', 'openforms' ) ),
			'theme'   => 'banner',
		),
	),
	'poll'            => array(
		'name'        => __( 'Quick poll', 'openforms' ),
		'description' => __( 'One question and one tap. No personal data.', 'openforms' ),
		'words'       => __( 'poll, vote, question, choice, anonymous, quick', 'openforms' ),
		'preset'      => 'neon',
		'fields'      => array(
			Kit::pick( 'vote', 'radio', __( 'Where should our next trip go?', 'openforms' ), array( 'mountains' => Kit::choice( __( 'Mountains', 'openforms' ), 'mountain' ), 'sea' => Kit::choice( __( 'Sea', 'openforms' ), 'waves' ), 'city' => Kit::choice( __( 'A city', 'openforms' ), 'building-2' ), 'forest' => Kit::choice( __( 'Forest', 'openforms' ), 'trees' ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' ) ),
			Kit::field( 'reason', 'text', __( 'Why?', 'openforms' ), array( 'maxlength' => 200 ) ),
		),
		'submit'      => __( 'Vote', 'openforms' ),
		'subject'     => __( 'New vote: {field:vote}', 'openforms' ),
		// Nothing here says who answers.
		'consent'     => false,
		'thanks'      => __( 'Your vote counts. Thank you!', 'openforms' ),
		'screen'      => array( 'confetti' => true ),
	),
	'quiz'            => array(
		'name'        => __( 'Quiz with points', 'openforms' ),
		'description' => __( 'Five questions, points worked out at once and a message that fits the result.', 'openforms' ),
		'words'       => __( 'quiz, game, points, score, questions, test, trivia', 'openforms' ),
		'preset'      => 'playful',
		'fields'      => array(
			Kit::pick( 'q_planet', 'radio', __( 'Which planet is the largest?', 'openforms' ), array( 'saturn' => Kit::choice( __( 'Saturn', 'openforms' ), '', '0' ), 'jupiter' => Kit::choice( __( 'Jupiter', 'openforms' ), '', '1' ), 'earth' => Kit::choice( __( 'Earth', 'openforms' ), '', '0' ) ), array( 'required' => true, 'display' => 'buttons', 'shuffle' => true ) ),
			Kit::pick( 'q_river', 'radio', __( 'Which river flows through Paris?', 'openforms' ), array( 'seine' => Kit::choice( __( 'The Seine', 'openforms' ), '', '1' ), 'rhone' => Kit::choice( __( 'The Rhone', 'openforms' ), '', '0' ), 'loire' => Kit::choice( __( 'The Loire', 'openforms' ), '', '0' ) ), array( 'required' => true, 'display' => 'buttons', 'shuffle' => true ) ),
			Kit::pick( 'q_bees', 'radio', __( 'How many legs does a bee have?', 'openforms' ), array( 'four' => Kit::choice( __( 'Four', 'openforms' ), '', '0' ), 'six' => Kit::choice( __( 'Six', 'openforms' ), '', '1' ), 'eight' => Kit::choice( __( 'Eight', 'openforms' ), '', '0' ) ), array( 'required' => true, 'display' => 'buttons' ) ),
			Kit::pick( 'q_painter', 'radio', __( 'Who painted the Mona Lisa?', 'openforms' ), array( 'raphael' => Kit::choice( __( 'Raphael', 'openforms' ), '', '0' ), 'leonardo' => Kit::choice( __( 'Leonardo da Vinci', 'openforms' ), '', '1' ), 'titian' => Kit::choice( __( 'Titian', 'openforms' ), '', '0' ) ), array( 'required' => true, 'display' => 'buttons', 'shuffle' => true ) ),
			Kit::pick( 'q_water', 'radio', __( 'At how many degrees does water freeze?', 'openforms' ), array( 'zero' => Kit::choice( __( '0 °C', 'openforms' ), '', '1' ), 'four' => Kit::choice( __( '4 °C', 'openforms' ), '', '0' ), 'ten' => Kit::choice( __( '-10 °C', 'openforms' ), '', '0' ) ), array( 'required' => true, 'display' => 'buttons', 'shuffle' => true ) ),
			Kit::field( 'points', 'calculation', __( 'Points', 'openforms' ), array( 'formula' => '{q_planet} + {q_river} + {q_bees} + {q_painter} + {q_water}', 'decimals' => 0, 'hide' => true, 'suffix' => "\u{00A0}/ 5" ) ),
			Kit::email( array( 'required' => false, 'width' => 'full', 'label' => __( 'E-mail, if you want the result in writing', 'openforms' ) ) ),
		),
		'submit'      => __( 'Show my points', 'openforms' ),
		'subject'     => __( 'Quiz: {field:points}', 'openforms' ),
		'confirmations' => array(
			array( 'message' => '<p>' . __( '{field:points}. Perfect! You know it all.', 'openforms' ) . '</p>', 'when' => Kit::all( Kit::rule( 'points', '5' ) ), 'confetti' => true, 'buttons' => array( array( 'id' => 'b000001', 'type' => 'again', 'label' => __( 'Play again', 'openforms' ) ) ) ),
			array( 'message' => '<p>' . __( '{field:points}. Well done!', 'openforms' ) . '</p>', 'when' => Kit::all( Kit::rule( 'points', '3', 'gte' ) ), 'buttons' => array( array( 'id' => 'b000001', 'type' => 'again', 'label' => __( 'Play again', 'openforms' ) ) ) ),
		),
		'thanks'      => __( '{field:points}. Try again: you will do better!', 'openforms' ),
		'screen'      => array( 'buttons' => array( array( 'id' => 'b000001', 'type' => 'again', 'label' => __( 'Play again', 'openforms' ) ) ) ),
		'letter'      => array(
			'subject' => __( 'Your result: {field:points}', 'openforms' ),
			'title'   => __( 'Your result: {field:points}', 'openforms' ),
			'lines'   => array( __( 'thank you for playing. Send the quiz to a friend and see who wins.', 'openforms' ) ),
			'theme'   => 'studio',
		),
	),
	'knowledge_test'  => array(
		'name'        => __( 'Test with certificate', 'openforms' ),
		'description' => __( 'A final test: who passes gets a certificate as a PDF.', 'openforms' ),
		'words'       => __( 'exam, test, certificate, training, course, safety, pass', 'openforms' ),
		'preset'      => 'corporate',
		'fields'      => array(
			Kit::field( 'step_person', 'page', __( 'Your details', 'openforms' ) ),
			Kit::name( array( 'help' => __( 'As it should be on the certificate.', 'openforms' ) ) ),
			Kit::email( array( 'width' => 'full' ) ),
			Kit::field( 'step_test', 'page', __( 'The test', 'openforms' ) ),
			Kit::pick( 'q_fire', 'radio', __( 'You see a small fire in the office. What do you do first?', 'openforms' ), array( 'alarm' => Kit::choice( __( 'I raise the alarm', 'openforms' ), '', '1' ), 'bag' => Kit::choice( __( 'I fetch my bag', 'openforms' ), '', '0' ), 'window' => Kit::choice( __( 'I open the windows', 'openforms' ), '', '0' ) ), array( 'required' => true ) ),
			Kit::pick( 'q_lift', 'radio', __( 'How do you leave the building?', 'openforms' ), array( 'lift' => Kit::choice( __( 'With the lift', 'openforms' ), '', '0' ), 'stairs' => Kit::choice( __( 'By the stairs', 'openforms' ), '', '1' ) ), array( 'required' => true ) ),
			Kit::pick( 'q_cable', 'radio', __( 'A cable is damaged.', 'openforms' ), array( 'tape' => Kit::choice( __( 'I fix it with tape', 'openforms' ), '', '0' ), 'report' => Kit::choice( __( 'I stop using it and report it', 'openforms' ), '', '1' ), 'ignore' => Kit::choice( __( 'I am careful and go on', 'openforms' ), '', '0' ) ), array( 'required' => true ) ),
			Kit::pick( 'q_exit', 'radio', __( 'What may stand in front of an emergency exit?', 'openforms' ), array( 'boxes' => Kit::choice( __( 'Boxes, for a short time', 'openforms' ), '', '0' ), 'plants' => Kit::choice( __( 'Plants', 'openforms' ), '', '0' ), 'nothing' => Kit::choice( __( 'Nothing, ever', 'openforms' ), '', '1' ) ), array( 'required' => true ) ),
			Kit::field( 'result', 'calculation', __( 'Result', 'openforms' ), array( 'formula' => '( {q_fire} + {q_lift} + {q_cable} + {q_exit} ) * 25', 'decimals' => 0, 'suffix' => '%', 'hide' => true ) ),
		),
		'submit'      => __( 'Hand in the test', 'openforms' ),
		'subject'     => __( 'Test of {field:name}: {field:result}', 'openforms' ),
		'confirmations' => array(
			array( 'message' => '<p>' . __( 'You passed with {field:result}. Here is your certificate.', 'openforms' ) . '</p>', 'when' => Kit::all( Kit::rule( 'result', '75', 'gte' ) ), 'confetti' => true ),
		),
		'thanks'      => __( 'You got {field:result}, and 75% is needed. Read the material again and try once more.', 'openforms' ),
		'screen'      => array( 'buttons' => array( array( 'id' => 'b000001', 'type' => 'again', 'label' => __( 'Try again', 'openforms' ) ) ) ),
		'letter'      => array(
			'subject' => __( 'Your test: {field:result}', 'openforms' ),
			'title'   => __( 'Your result: {field:result}', 'openforms' ),
			'lines'   => array( __( 'you need 75% to pass. If you did, your certificate is attached. If not, read the material again and try once more.', 'openforms' ) ),
			'theme'   => 'ledger',
		),
		'settings'    => array(
			'progress' => 'steps',
			'pdf'      => array( 'enabled' => true, 'template' => 'certificate', 'landscape' => true, 'font' => 'display', 'numbers' => false, 'margin' => 24, 'color' => '#8a6a1f', 'title' => __( 'Test certificate', 'openforms' ), 'attach' => array( 'n00000b' ), 'on_screen' => true, 'when' => Kit::all( Kit::rule( 'result', '75', 'gte' ) ), 'blocks' => array(
				array( 'id' => 'p000001', 'type' => 'text', 'html' => '<p>' . __( 'This is to certify that', 'openforms' ) . '</p>', 'align' => 'center' ),
				array( 'id' => 'p000002', 'type' => 'heading', 'text' => '{field:name}', 'align' => 'center', 'size' => 'large' ),
				array( 'id' => 'p000003', 'type' => 'text', 'html' => '<p>' . __( 'passed the test on safety at work with {field:result} on {entry:day}.', 'openforms' ) . '</p>', 'align' => 'center' ),
			) ),
		),
	),
);
