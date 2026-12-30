// Puts the form on a page that is already there. Nothing published changes without the person.
import { h, Fragment, useState, useEffect, __, sprintf } from '../wp';
import { get } from '../api';
import { errorText } from '../hooks';
import { Button, Text, Icon, Badge, Notice } from '../ui';
import { copyText } from '../ui/copy';

const statusName = ( status ) => ( {
	publish: __( 'Published', 'openforms' ),
	draft: __( 'Draft', 'openforms' ),
	pending: __( 'Waiting for review', 'openforms' ),
	private: __( 'Private', 'openforms' ),
	future: __( 'Scheduled', 'openforms' ),
}[ status ] || status );

export function AddToPage( { formId } ) {
	const [ search, setSearch ] = useState( '' );
	const [ items, setItems ] = useState( null );
	const [ chosen, setChosen ] = useState( null );
	const [ error, setError ] = useState( '' );
	useEffect( () => {
		let current = true;
		const timer = window.setTimeout( () => get( '/pages', { search } ).then( ( out ) => current && setItems( out.items ), ( e ) => current && setError( errorText( e ) ) ), search ? 300 : 0 );
		return () => {
			current = false;
			window.clearTimeout( timer );
		};
	}, [ search ] );
	const pick = async ( page ) => {
		setError( '' );
		try {
			const out = await get( `/forms/${ formId }/place`, { post: page.id } );
			if ( out.editor === 'block' ) {
				// The editor opens with the block at the end, not saved.
				window.location.assign( out.url );
			} else {
				setChosen( { ...out, title: page.title } );
			}
		} catch ( e ) {
			setError( errorText( e ) );
		}
	};
	return (
		<div className="of-stack of-add-page">
			<Text label={ __( 'Search pages and posts', 'openforms' ) } type="search" value={ search } onChange={ setSearch } />
			{ error && <Notice tone="fail">{ error }</Notice> }
			{ items && ! items.length && <p className="of-muted" role="status">{ __( 'Nothing found.', 'openforms' ) }</p> }
			{ items && items.length > 0 && (
				<ul className="of-pagelist">
					{ items.map( ( p ) => (
						<li key={ p.id }>
							<button type="button" onClick={ () => pick( p ) }>
								<span dir="auto">{ p.title }</span>
								<Badge>{ p.type === 'post' ? __( 'Post', 'openforms' ) : __( 'Page', 'openforms' ) }</Badge>
								<Badge tone={ p.status === 'publish' ? 'ok' : 'neutral' }>{ statusName( p.status ) }</Badge>
							</button>
						</li>
					) ) }
				</ul>
			) }
			{ chosen && (
				<div className="of-stack" role="status">
					<p>{ sprintf( __( '“%s” is not written with blocks. Copy this shortcode and paste it where you want the form.', 'openforms' ), chosen.title ) }</p>
					<button type="button" className="of-shortcode" onClick={ () => copyText( chosen.shortcode ) }><code dir="ltr">{ chosen.shortcode }</code><Icon name="copy" size={ 16 } /><span className="screen-reader-text">{ __( 'Copy', 'openforms' ) }</span></button>
					<div><Button small href={ chosen.url }>{ __( 'Edit that page', 'openforms' ) }</Button></div>
				</div>
			) }
		</div>
	);
}
