// How visitors meet the form: all together or one question at a time, in the page or over it.
import { h, __ } from '../../wp';
import { Section, Text, Switch, Choice } from '../../ui';
import { Rich } from '../mail/rich';
import { displayOf, Sketch } from './kit';
import { OneOptions, Move } from './one';
import { LayerOptions } from './layer';
import { Share } from './share';
import { Sample } from './sample';

export function DisplayTab( { doc, change, formId } ) {
	const show = displayOf( doc );
	// group: one of the groups of the settings, or '' for what stands beside them.
	const put = ( group, patch, tag ) => change( ( now ) => {
		const was = displayOf( now );
		return { ...now, settings: { ...now.settings, display: { ...was, ...( group ? { [ group ]: { ...was[ group ], ...patch } } : patch ) } } };
	}, tag && 'display-' + tag );
	const text = ( key ) => ( value ) => put( '', { [ key ]: value }, key );
	const pages = doc.fields.some( ( f ) => f.type === 'page' );
	const way = show.layer.way;
	const card = ( value, label, help ) => ( { value, label, help, art: <Sketch name={ value === 'form' ? 'together' : value } /> } );
	return (
		<div className="lbf-a-show">
			<div className="lbf-a-show__settings">
				<Section title={ __( 'How the questions come', 'liberonda-forms' ) }>
					<div className="lbf-a-stack">
						<Choice tiles label={ __( 'The questions', 'liberonda-forms' ) } value={ show.mode } onChange={ ( mode ) => put( '', { mode, move: mode === 'one' ? 'slide' : 'none' } ) } options={ [
							card( 'form', __( 'All together', 'liberonda-forms' ), __( 'The usual form.', 'liberonda-forms' ) ),
							card( 'one', __( 'One question at a time', 'liberonda-forms' ), __( 'Calm and quick, also on a phone.', 'liberonda-forms' ) ),
						] } />
						{ show.mode === 'one' && <OneOptions show={ show } put={ put } text={ text } /> }
						{ show.mode !== 'one' && pages && <Move value={ show.move } onChange={ ( move ) => put( '', { move } ) } /> }
						<Switch label={ __( 'A last look before sending', 'liberonda-forms' ) } help={ __( 'The answers on one page, each with a way to change it.', 'liberonda-forms' ) } checked={ show.review } onChange={ ( review ) => put( '', { review } ) } />
						{ show.review && (
							<div className="lbf-a-stack lbf-a-show__inner">
								<Text label={ __( 'Title', 'liberonda-forms' ) } placeholder={ __( 'Check your answers', 'liberonda-forms' ) } value={ show.review_title } onChange={ text( 'review_title' ) } />
								<Rich label={ __( 'Text', 'liberonda-forms' ) } optional value={ show.review_message } onChange={ text( 'review_message' ) } />
							</div>
						) }
					</div>
				</Section>
				<Section title={ __( 'Where the form opens', 'liberonda-forms' ) }>
					<div className="lbf-a-stack">
						<Choice tiles label={ __( 'Place of the form', 'liberonda-forms' ) } value={ way } onChange={ ( value ) => put( 'layer', { way: value, place: '' } ) } options={ [
							card( 'none', __( 'In the page', 'liberonda-forms' ), __( 'Where you put it.', 'liberonda-forms' ) ),
							card( 'popup', __( 'Pop-up', 'liberonda-forms' ), __( 'Over the page.', 'liberonda-forms' ) ),
							card( 'slide', __( 'Corner box', 'liberonda-forms' ), __( 'The page stays in use.', 'liberonda-forms' ) ),
							card( 'panel', __( 'Side panel', 'liberonda-forms' ), __( 'Good for longer forms.', 'liberonda-forms' ) ),
							card( 'screen', __( 'Full screen', 'liberonda-forms' ), __( 'Nothing else in sight.', 'liberonda-forms' ) ),
							card( 'bar', __( 'Bar', 'liberonda-forms' ), __( 'A line at an edge.', 'liberonda-forms' ) ),
						] } />
						{ way !== 'none' && <LayerOptions show={ show } put={ put } text={ text } /> }
					</div>
				</Section>
				<Section title={ __( 'Put it on your site', 'liberonda-forms' ) }>
					<Share show={ show } put={ put } formId={ formId } />
				</Section>
			</div>
			<Sample doc={ doc } formId={ formId } over={ way !== 'none' } title={ __( 'The form as visitors will see it', 'liberonda-forms' ) } />
		</div>
	);
}
