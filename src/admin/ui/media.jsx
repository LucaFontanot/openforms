// Pictures from the media library of WordPress.
import { h, useState, useEffect, __, sprintf } from '../wp';
import { Button } from './index';

// id => address, asked once.
const known = {};
const small = ( m ) => ( ( m.media_details || {} ).sizes || {} ).medium || ( ( m.media_details || {} ).sizes || {} ).thumbnail || {};

export function useImage( id ) {
	const [ , setLoaded ] = useState( 0 );
	useEffect( () => {
		if ( id && ! ( id in known ) ) {
			known[ id ] = null;
			window.wp.apiFetch( { path: `/wp/v2/media/${ Number( id ) }` } ).then( ( m ) => {
				known[ id ] = { url: small( m ).source_url || m.source_url, alt: m.alt_text || ( m.title || {} ).rendered || '' };
				setLoaded( ( n ) => n + 1 );
			}, () => {
				known[ id ] = { url: '', alt: '' };
				setLoaded( ( n ) => n + 1 );
			} );
		}
	}, [ id ] );
	return id ? known[ id ] : null;
}

export function chooseImage( onPick, title ) {
	if ( ! window.wp || ! window.wp.media ) {
		return;
	}
	const frame = window.wp.media( { title: title || __( 'Choose a picture', 'openforms' ), library: { type: 'image' }, multiple: false, button: { text: __( 'Use this picture', 'openforms' ) } } );
	frame.on( 'select', () => {
		const m = frame.state().get( 'selection' ).first().toJSON();
		known[ m.id ] = { url: ( ( m.sizes || {} ).medium || {} ).url || m.url, alt: m.alt || m.title || '' };
		onPick( m.id );
	} );
	frame.open();
}

export function ImagePick( { value, label, onChange } ) {
	const image = useImage( value );
	return (
		<span className="of-imagepick">
			<button type="button" className="of-imagepick__art" onClick={ () => chooseImage( onChange, label ) } aria-label={ value ? sprintf( __( 'Change the picture: %s', 'openforms' ), label ) : sprintf( __( 'Choose a picture: %s', 'openforms' ), label ) }>
				{ image && image.url ? <img src={ image.url } alt="" /> : <span>{ value ? __( 'Picture', 'openforms' ) : __( 'Choose', 'openforms' ) }</span> }
			</button>
			{ value ? <Button small kind="ghost" icon="close" onClick={ () => onChange( '' ) } aria-label={ sprintf( __( 'Remove the picture: %s', 'openforms' ), label ) } /> : null }
		</span>
	);
}
