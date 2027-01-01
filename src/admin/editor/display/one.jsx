// One question at a time: what is before, around and after the questions.
import { h, Fragment, __ } from '../../wp';
import { Text, Switch, Choice, Color, Range } from '../../ui';
import { Fold } from '../../ui/fold';
import { ImagePick } from '../../ui/media';
import { Rich } from '../mail/rich';

export function OneOptions( { show, put, text } ) {
	const one = show.one;
	const set = ( patch, tag ) => put( 'one', patch, tag );
	return (
		<Fragment>
			<Choice label={ __( 'Room for the questions', 'openforms' ) } value={ one.fill } onChange={ ( fill ) => set( { fill } ) } options={ [
				{ value: 'box', label: __( 'A part of the page', 'openforms' ) },
				{ value: 'window', label: __( 'The whole window', 'openforms' ) },
			] } help={ one.fill === 'window' ? __( 'A page that holds this form shows only the form: no menu and no footer.', 'openforms' ) : undefined } />
			<Fold id="show-welcome" title={ __( 'Welcome', 'openforms' ) } note={ one.welcome ? __( 'In use', 'openforms' ) : undefined } open={ one.welcome }>
				<div className="of-stack">
					<Switch label={ __( 'Begin with a welcome', 'openforms' ) } help={ __( 'A few words and a button, before the first question.', 'openforms' ) } checked={ one.welcome } onChange={ ( welcome ) => set( { welcome } ) } />
					{ one.welcome && (
						<Fragment>
							<Text label={ __( 'Title', 'openforms' ) } placeholder={ __( 'The title of the form', 'openforms' ) } value={ show.welcome_title } onChange={ text( 'welcome_title' ) } />
							<Rich label={ __( 'Text', 'openforms' ) } value={ show.welcome_message } onChange={ text( 'welcome_message' ) } optional />
							<Text label={ __( 'Button', 'openforms' ) } placeholder={ __( 'Start', 'openforms' ) } value={ show.welcome_button } onChange={ text( 'welcome_button' ) } />
							<Switch label={ __( 'Say how long it takes', 'openforms' ) } help={ __( 'Worked out from the number of questions.', 'openforms' ) } checked={ one.time } onChange={ ( time ) => set( { time } ) } />
						</Fragment>
					) }
				</div>
			</Fold>
			<Fold id="show-picture" title={ __( 'Picture or colour', 'openforms' ) } note={ one.side !== 'none' ? __( 'In use', 'openforms' ) : undefined } open={ one.side !== 'none' }>
				<div className="of-stack">
					<Choice label={ __( 'Where it stands', 'openforms' ) } value={ one.side } onChange={ ( side ) => set( { side } ) } options={ [
						{ value: 'none', label: __( 'None', 'openforms' ) },
						{ value: 'start', label: __( 'Before the questions', 'openforms' ) },
						{ value: 'end', label: __( 'After the questions', 'openforms' ) },
						{ value: 'behind', label: __( 'Behind', 'openforms' ) },
					] } />
					{ one.side !== 'none' && (
						<div className="of-show__pair">
							<div className="of-field"><span className="of-show__name">{ __( 'Picture', 'openforms' ) }</span><ImagePick label={ __( 'Picture beside the questions', 'openforms' ) } value={ one.picture } onChange={ ( v ) => set( { picture: v || 0 } ) } /></div>
							<Color label={ __( 'Colour', 'openforms' ) } value={ one.color } onChange={ ( color ) => set( { color }, 'one-color' ) } />
							{ one.side === 'behind' && one.picture ? <Range label={ __( 'Darken the picture', 'openforms' ) } min={ 0 } max={ 90 } unit="%" value={ Number( one.shade ) } onChange={ ( shade ) => set( { shade }, 'one-shade' ) } /> : null }
						</div>
					) }
				</div>
			</Fold>
			<Fold id="show-moving" title={ __( 'Moving through the questions', 'openforms' ) } open={ false }>
				<div className="of-stack">
					<Move value={ show.move } onChange={ ( move ) => put( '', { move } ) } />
					<Switch label={ __( 'Show “Question 2 of 8”', 'openforms' ) } checked={ one.numbers } onChange={ ( numbers ) => set( { numbers } ) } />
					<Switch label={ __( 'Go on by itself after a choice', 'openforms' ) } help={ __( 'When a question takes one answer and somebody chooses it.', 'openforms' ) } checked={ one.onward } onChange={ ( onward ) => set( { onward } ) } />
					<Switch label={ __( 'Choose with the letters of the keyboard', 'openforms' ) } help={ __( 'A, B, C… beside the answers, where there is a keyboard.', 'openforms' ) } checked={ one.letters } onChange={ ( v ) => set( { letters: v } ) } />
				</div>
			</Fold>
		</Fragment>
	);
}

export const Move = ( { value, onChange } ) => (
	<Choice label={ __( 'Movement', 'openforms' ) } value={ value } onChange={ onChange } options={ [
		{ value: 'none', label: __( 'None', 'openforms' ) },
		{ value: 'fade', label: __( 'Fade', 'openforms' ) },
		{ value: 'slide', label: __( 'Slide', 'openforms' ) },
	] } />
);
