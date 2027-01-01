// Asking the server for the drawing of a form that is not saved yet.
import { useState, useEffect, useRef } from '../wp';
import { post } from '../api';
import { flat } from './inside';

const SHAPE = [ 'id', 'key', 'type', 'width', 'required', 'label_position', 'help_position', 'icon', 'icon_position', 'layout', 'start_rows', 'rows_from' ];
// What moves things about is drawn at once; words are already on the screen and can wait for a pause.
const shapeOf = ( doc ) => JSON.stringify( [ flat( doc.fields ).map( ( f ) => [ ...SHAPE.map( ( k ) => f[ k ] ), ( f.options || [] ).length ] ), doc.settings.label_position, doc.settings.progress, doc.settings.required_mark ] );
// E-mails, rules of delivery and translations have no part in the drawing.
const visible = ( doc ) => ( { schema: doc.schema, title: doc.title, language: doc.language, fields: doc.fields, settings: doc.settings, design: doc.design } );

export function useDrawn( doc, formId ) {
	const [ drawn, setDrawn ] = useState( null );
	const [ failed, setFailed ] = useState( false );
	const [ again, setAgain ] = useState( 0 );
	const turn = useRef( 0 );
	const shape = useRef( '' );
	const body = JSON.stringify( visible( doc ) );
	useEffect( () => {
		const now = shapeOf( doc );
		const wait = shape.current === now ? 320 : 20;
		shape.current = now;
		const timer = window.setTimeout( () => {
			const mine = ++turn.current;
			post( '/render', { id: formId || 0, doc: visible( doc ) } ).then(
				( out ) => {
					if ( mine === turn.current ) {
						setDrawn( { html: out.html, fonts: out.fonts, doc } );
						setFailed( false );
					}
				},
				() => mine === turn.current && setFailed( true )
			);
		}, wait );
		return () => window.clearTimeout( timer );
	}, [ body, again ] );
	return { drawn, failed, retry: () => setAgain( ( n ) => n + 1 ) };
}
