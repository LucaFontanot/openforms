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
			<Choice label={ __( 'Room for the questions', 'liberonda-forms' ) } value={ one.fill } onChange={ ( fill ) => set( { fill } ) } options={ [
				{ value: 'box', label: __( 'A part of the page', 'liberonda-forms' ) },
				{ value: 'window', label: __( 'The whole window', 'liberonda-forms' ) },
			] } help={ one.fill === 'window' ? __( 'A page that holds this form shows only the form: no menu and no footer.', 'liberonda-forms' ) : undefined } />
			<Fold id="show-welcome" title={ __( 'Welcome', 'liberonda-forms' ) } note={ one.welcome ? __( 'In use', 'liberonda-forms' ) : undefined } open={ one.welcome }>
				<div className="lbf-a-stack">
					<Switch label={ __( 'Begin with a welcome', 'liberonda-forms' ) } help={ __( 'A few words and a button, before the first question.', 'liberonda-forms' ) } checked={ one.welcome } onChange={ ( welcome ) => set( { welcome } ) } />
					{ one.welcome && (
						<Fragment>
							<Text label={ __( 'Title', 'liberonda-forms' ) } placeholder={ __( 'The title of the form', 'liberonda-forms' ) } value={ show.welcome_title } onChange={ text( 'welcome_title' ) } />
							<Rich label={ __( 'Text', 'liberonda-forms' ) } value={ show.welcome_message } onChange={ text( 'welcome_message' ) } optional />
							<Text label={ __( 'Button', 'liberonda-forms' ) } placeholder={ __( 'Start', 'liberonda-forms' ) } value={ show.welcome_button } onChange={ text( 'welcome_button' ) } />
							<Switch label={ __( 'Say how long it takes', 'liberonda-forms' ) } help={ __( 'Worked out from the number of questions.', 'liberonda-forms' ) } checked={ one.time } onChange={ ( time ) => set( { time } ) } />
						</Fragment>
					) }
				</div>
			</Fold>
			<Fold id="show-picture" title={ __( 'Picture or colour', 'liberonda-forms' ) } note={ one.side !== 'none' ? __( 'In use', 'liberonda-forms' ) : undefined } open={ one.side !== 'none' }>
				<div className="lbf-a-stack">
					<Choice label={ __( 'Where it stands', 'liberonda-forms' ) } value={ one.side } onChange={ ( side ) => set( { side } ) } options={ [
						{ value: 'none', label: __( 'None', 'liberonda-forms' ) },
						{ value: 'start', label: __( 'Before the questions', 'liberonda-forms' ) },
						{ value: 'end', label: __( 'After the questions', 'liberonda-forms' ) },
						{ value: 'behind', label: __( 'Behind', 'liberonda-forms' ) },
					] } />
					{ one.side !== 'none' && (
						<div className="lbf-a-show__pair">
							<div className="lbf-a-field"><span className="lbf-a-show__name">{ __( 'Picture', 'liberonda-forms' ) }</span><ImagePick label={ __( 'Picture beside the questions', 'liberonda-forms' ) } value={ one.picture } onChange={ ( v ) => set( { picture: v || 0 } ) } /></div>
							<Color label={ __( 'Colour', 'liberonda-forms' ) } value={ one.color } onChange={ ( color ) => set( { color }, 'one-color' ) } />
							{ one.side === 'behind' && one.picture ? <Range label={ __( 'Darken the picture', 'liberonda-forms' ) } min={ 0 } max={ 90 } unit="%" value={ Number( one.shade ) } onChange={ ( shade ) => set( { shade }, 'one-shade' ) } /> : null }
						</div>
					) }
				</div>
			</Fold>
			<Fold id="show-moving" title={ __( 'Moving through the questions', 'liberonda-forms' ) } open={ false }>
				<div className="lbf-a-stack">
					<Move value={ show.move } onChange={ ( move ) => put( '', { move } ) } />
					<Switch label={ __( 'Show “Question 2 of 8”', 'liberonda-forms' ) } checked={ one.numbers } onChange={ ( numbers ) => set( { numbers } ) } />
					<Switch label={ __( 'Go on by itself after a choice', 'liberonda-forms' ) } help={ __( 'When a question takes one answer and somebody chooses it.', 'liberonda-forms' ) } checked={ one.onward } onChange={ ( onward ) => set( { onward } ) } />
					<Switch label={ __( 'Choose with the letters of the keyboard', 'liberonda-forms' ) } help={ __( 'A, B, C… beside the answers, where there is a keyboard.', 'liberonda-forms' ) } checked={ one.letters } onChange={ ( v ) => set( { letters: v } ) } />
				</div>
			</Fold>
		</Fragment>
	);
}

export const Move = ( { value, onChange } ) => (
	<Choice label={ __( 'Movement', 'liberonda-forms' ) } value={ value } onChange={ onChange } options={ [
		{ value: 'none', label: __( 'None', 'liberonda-forms' ) },
		{ value: 'fade', label: __( 'Fade', 'liberonda-forms' ) },
		{ value: 'slide', label: __( 'Slide', 'liberonda-forms' ) },
	] } />
);
