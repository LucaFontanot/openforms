// The design of the whole site: its controls, and a real form that follows them.
import { h, useState, useEffect, __ } from './wp';
import { Section, Switch, Choice } from './ui';
import { DesignEditor } from './look/editor';
import { useLooks, sampleHtml } from './look/thumb';
import { Stage } from './editor/stage';

export function SiteDesign( { draft, set } ) {
	const [ html, setHtml ] = useState( '' );
	const [ alone, setAlone ] = useState( false );
	useEffect( () => {
		sampleHtml().then( setHtml, () => {} );
	}, [] );
	const { site } = useLooks( { site: draft.design || {} } );
	const [ look, setLook ] = useState( null );
	useEffect( () => {
		if ( site ) {
			setLook( site );
		}
	}, [ site ] );
	return (
		<div className="of-look of-look--site">
			<div className="of-look__side">
				<DesignEditor site value={ draft.design } onChange={ ( design ) => set( 'design', design ) } css={ draft.custom_css } onCss={ ( code ) => set( 'custom_css', code ) } />
				<Section title={ __( 'Styles', 'openforms' ) }>
					<Switch label={ __( 'Load the OpenForms style sheet', 'openforms' ) } help={ __( 'Turn off only if your theme styles forms by itself.', 'openforms' ) } checked={ draft.css } onChange={ ( v ) => set( 'css', v ) } />
				</Section>
			</div>
			<aside className="of-live of-sample" aria-label={ __( 'Sample of the look', 'openforms' ) }>
				<div className="of-live__bar">
					<Choice label={ __( 'Where', 'openforms' ) } value={ alone ? 'alone' : 'theme' } onChange={ ( v ) => setAlone( v === 'alone' ) } options={ [ { value: 'theme', label: __( 'In your theme', 'openforms' ) }, { value: 'alone', label: __( 'Alone', 'openforms' ) } ] } />
					<p>{ __( 'A sample. Each form and each block can change this design.', 'openforms' ) }</p>
				</div>
				<div className="of-sample__stage"><Stage html={ html } look={ look } alone={ alone } air="clamp(16px, 4vw, 48px)" /></div>
			</aside>
		</div>
	);
}
