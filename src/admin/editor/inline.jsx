// Typing over a word of the form, in the letters it is written in.
import { h, useState, useRef, useLayoutEffect, __, sprintf } from '../wp';
import { fieldLabel } from './model';
import { readPath } from './marks';
import { flat } from './inside';

const COPIED = [ 'fontFamily', 'fontSize', 'fontWeight', 'fontStyle', 'letterSpacing', 'textTransform', 'color', 'lineHeight' ];

const nameOf = ( field, path ) => {
	const [ key ] = path.split( '.' );
	const what = {
		label: __( 'Label of %s', 'liberonda-forms' ),
		help: __( 'Help text of %s', 'liberonda-forms' ),
		placeholder: __( 'Example text of %s', 'liberonda-forms' ),
		options: __( 'Choice of %s', 'liberonda-forms' ),
		part_labels: __( 'Label of a part of %s', 'liberonda-forms' ),
		part_placeholders: __( 'Example text of a part of %s', 'liberonda-forms' ),
	}[ key ];
	return what ? sprintf( what, fieldLabel( field ) ) : __( 'Text of the button', 'liberonda-forms' );
};

export function Inline( { id, mark, rect, sheet, zoom = 1, doc, onWrite, onDone, onTab } ) {
	const [ owner, path ] = id.split( '|' );
	const field = flat( doc.fields ).find( ( f ) => f.id === owner );
	const first = useRef( field ? readPath( field, path ) : doc.settings[ path ] || ( mark.node ? mark.node.data.trim() : '' ) );
	const [ text, setText ] = useState( first.current );
	const [ style, setStyle ] = useState( null );
	const input = useRef();
	const done = useRef( false );
	// The words of a choice are also its saved value: they are handed over once, when finished.
	const atEnd = path.startsWith( 'options.' );

	useLayoutEffect( () => {
		const r = rect();
		const base = sheet.current.getBoundingClientRect();
		const from = window.getComputedStyle( mark.input || ( mark.card ? sheet.current : mark.node.parentElement ) );
		const css = Object.fromEntries( COPIED.map( ( k ) => [ k, from[ k ] ] ) );
		if ( mark.input ) {
			setStyle( { ...css, left: r.left - base.left, top: r.top - base.top, width: r.width, height: r.height, padding: `${ from.paddingTop } ${ from.paddingRight } ${ from.paddingBottom } ${ from.paddingLeft }` } );
		} else if ( mark.button ) {
			const b = mark.button.getBoundingClientRect();
			setStyle( { ...css, left: b.left - base.left, top: b.top - base.top, width: Math.max( b.width, 120 ), height: b.height, padding: '0 10px', textAlign: 'center', background: window.getComputedStyle( mark.button ).backgroundColor, borderRadius: window.getComputedStyle( mark.button ).borderRadius } );
		} else {
			const room = base.right - r.left - 24;
			setStyle( { ...css, left: r.left - base.left - 5, top: r.top - base.top - 3, width: Math.min( room, Math.max( 180, r.width + 60 ) ), height: r.height + 6, padding: '0 4px' } );
		}
		// The drawing may be made smaller: the box gets the same letters and the same scale.
		setStyle( ( now ) => ( { ...now, zoom, ...Object.fromEntries( [ 'left', 'top', 'width', 'height' ].map( ( k ) => [ k, now[ k ] / zoom ] ) ) } ) );
	}, [ mark.card ] );

	useLayoutEffect( () => {
		input.current.focus( { preventScroll: true } );
		input.current.select();
	}, [] );

	const write = ( value ) => onWrite( owner, path, value );
	const end = ( back, keep = true ) => {
		if ( done.current ) {
			return;
		}
		done.current = true;
		if ( ! keep ) {
			! atEnd && write( first.current );
		} else if ( atEnd && text.trim() && text !== first.current ) {
			write( text );
		}
		onDone( back );
	};
	return (
		<input
			ref={ input }
			className="lbf-a-inline"
			style={ style || { opacity: 0 } }
			value={ text }
			dir="auto"
			aria-label={ nameOf( field, path ) }
			onChange={ ( e ) => {
				setText( e.target.value );
				! atEnd && write( e.target.value );
			} }
			onBlur={ () => end( false ) }
			onKeyDown={ ( e ) => {
				// Saving and undoing are heard by the window.
				if ( ! e.ctrlKey && ! e.metaKey ) {
					e.stopPropagation();
				}
				if ( e.key === 'Enter' ) {
					e.preventDefault();
					end( true );
				} else if ( e.key === 'Escape' ) {
					e.preventDefault();
					end( true, false );
				} else if ( e.key === 'Tab' ) {
					e.preventDefault();
					done.current = true;
					atEnd && text.trim() && text !== first.current && write( text );
					onTab( e.shiftKey ? -1 : 1 );
				}
			} }
		/>
	);
}
