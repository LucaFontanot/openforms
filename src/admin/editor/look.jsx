// The real form, in the theme, with the design being chosen applied on top as it changes.
import { h, useState, useEffect, useRef, __ } from '../wp';
import { boot } from '../api';
import { Section } from '../ui';
import { DesignControls, designAttributes } from '../design';
import { previewUrl } from './preview';

export function Look( { doc, change, formId, dirty } ) {
	const frame = useRef();
	// Loaded again after each save, never just because something was touched.
	const [ saves, setSaves ] = useState( 0 );
	const was = useRef( dirty );
	useEffect( () => {
		if ( was.current && ! dirty ) {
			setSaves( ( n ) => n + 1 );
		}
		was.current = dirty;
	}, [ dirty ] );
	const [ ready, setReady ] = useState( 0 );
	// Site first, then the form: the same order the server follows.
	const look = designAttributes( { ...( boot().design || {} ), ...doc.design } );

	useEffect( () => {
		const inside = frame.current && frame.current.contentDocument;
		if ( ! inside ) {
			return;
		}
		inside.querySelectorAll( '.opf' ).forEach( ( form ) => {
			[ ...form.classList ].filter( ( c ) => /^opf-(p|d|scheme)-/.test( c ) ).forEach( ( c ) => form.classList.remove( c ) );
			form.classList.add( ...look.classes );
			[ ...form.style ].filter( ( p ) => p.startsWith( '--opf-' ) ).forEach( ( p ) => form.style.removeProperty( p ) );
			Object.entries( look.style ).forEach( ( [ p, v ] ) => form.style.setProperty( p, v ) );
		} );
	}, [ ready, JSON.stringify( look ) ] );

	const loaded = () => {
		const inside = frame.current.contentDocument;
		const form = inside && inside.querySelector( '.opf' );
		if ( form ) {
			// A little air above, so that no title is cut in half.
			const view = inside.defaultView;
			view.scrollTo( 0, Math.max( 0, form.getBoundingClientRect().top + view.scrollY - 90 ) );
		}
		setReady( ( n ) => n + 1 );
	};

	return (
		<div className="of-look">
			<div>
				<Section title={ __( 'Look of this form', 'openforms' ) } intro={ __( 'Anything you leave on “Theme” follows your site design under OpenForms, Settings, and then your theme.', 'openforms' ) }>
					<DesignControls value={ doc.design } onChange={ ( design, tag ) => change( { ...doc, design }, tag ) } />
				</Section>
			</div>
			<div className="of-live">
				<p>{ dirty ? __( 'Your colours and shapes show at once. Changes to fields and texts appear after you save.', 'openforms' ) : __( 'Your form in your theme. Nothing sent from here is saved.', 'openforms' ) }</p>
				<iframe key={ saves } ref={ frame } src={ previewUrl( formId ) } title={ __( 'Your form with this look', 'openforms' ) } onLoad={ loaded } />
			</div>
		</div>
	);
}
