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
		<div className="of-show">
			<div className="of-show__settings">
				<Section title={ __( 'How the questions come', 'openforms' ) }>
					<div className="of-stack">
						<Choice tiles label={ __( 'The questions', 'openforms' ) } value={ show.mode } onChange={ ( mode ) => put( '', { mode, move: mode === 'one' ? 'slide' : 'none' } ) } options={ [
							card( 'form', __( 'All together', 'openforms' ), __( 'The usual form.', 'openforms' ) ),
							card( 'one', __( 'One question at a time', 'openforms' ), __( 'Calm and quick, also on a phone.', 'openforms' ) ),
						] } />
						{ show.mode === 'one' && <OneOptions show={ show } put={ put } text={ text } /> }
						{ show.mode !== 'one' && pages && <Move value={ show.move } onChange={ ( move ) => put( '', { move } ) } /> }
						<Switch label={ __( 'A last look before sending', 'openforms' ) } help={ __( 'The answers on one page, each with a way to change it.', 'openforms' ) } checked={ show.review } onChange={ ( review ) => put( '', { review } ) } />
						{ show.review && (
							<div className="of-stack of-show__inner">
								<Text label={ __( 'Title', 'openforms' ) } placeholder={ __( 'Check your answers', 'openforms' ) } value={ show.review_title } onChange={ text( 'review_title' ) } />
								<Rich label={ __( 'Text', 'openforms' ) } optional value={ show.review_message } onChange={ text( 'review_message' ) } />
							</div>
						) }
					</div>
				</Section>
				<Section title={ __( 'Where the form opens', 'openforms' ) }>
					<div className="of-stack">
						<Choice tiles label={ __( 'Place of the form', 'openforms' ) } value={ way } onChange={ ( value ) => put( 'layer', { way: value, place: '' } ) } options={ [
							card( 'none', __( 'In the page', 'openforms' ), __( 'Where you put it.', 'openforms' ) ),
							card( 'popup', __( 'Pop-up', 'openforms' ), __( 'Over the page.', 'openforms' ) ),
							card( 'slide', __( 'Corner box', 'openforms' ), __( 'The page stays in use.', 'openforms' ) ),
							card( 'panel', __( 'Side panel', 'openforms' ), __( 'Good for longer forms.', 'openforms' ) ),
							card( 'screen', __( 'Full screen', 'openforms' ), __( 'Nothing else in sight.', 'openforms' ) ),
							card( 'bar', __( 'Bar', 'openforms' ), __( 'A line at an edge.', 'openforms' ) ),
						] } />
						{ way !== 'none' && <LayerOptions show={ show } put={ put } text={ text } /> }
					</div>
				</Section>
				<Section title={ __( 'Put it on your site', 'openforms' ) }>
					<Share show={ show } put={ put } formId={ formId } />
				</Section>
			</div>
			<Sample doc={ doc } formId={ formId } over={ way !== 'none' } title={ __( 'The form as visitors will see it', 'openforms' ) } />
		</div>
	);
}
