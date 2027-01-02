// Puts the form on a page that is already there. Nothing published changes without the person.
import { h, Fragment, useState, useEffect, __, sprintf } from '../wp';
import { get } from '../api';
import { errorText } from '../hooks';
import { Button, Text, Icon, Badge, Notice } from '../ui';
import { copyText } from '../ui/copy';

const statusName = ( status ) => ( {
	publish: __( 'Published', 'liberonda-forms' ),
	draft: __( 'Draft', 'liberonda-forms' ),
	pending: __( 'Waiting for review', 'liberonda-forms' ),
	private: __( 'Private', 'liberonda-forms' ),
	future: __( 'Scheduled', 'liberonda-forms' ),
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
		<div className="lbf-a-stack lbf-a-add-page">
			<Text label={ __( 'Search pages and posts', 'liberonda-forms' ) } type="search" value={ search } onChange={ setSearch } />
			{ error && <Notice tone="fail">{ error }</Notice> }
			{ items && ! items.length && <p className="lbf-a-muted" role="status">{ __( 'Nothing found.', 'liberonda-forms' ) }</p> }
			{ items && items.length > 0 && (
				<ul className="lbf-a-pagelist">
					{ items.map( ( p ) => (
						<li key={ p.id }>
							<button type="button" onClick={ () => pick( p ) }>
								<span dir="auto">{ p.title }</span>
								<Badge>{ p.type === 'post' ? __( 'Post', 'liberonda-forms' ) : __( 'Page', 'liberonda-forms' ) }</Badge>
								<Badge tone={ p.status === 'publish' ? 'ok' : 'neutral' }>{ statusName( p.status ) }</Badge>
							</button>
						</li>
					) ) }
				</ul>
			) }
			{ chosen && (
				<div className="lbf-a-stack" role="status">
					<p>{ sprintf( __( '“%s” is not written with blocks. Copy this shortcode and paste it where you want the form.', 'liberonda-forms' ), chosen.title ) }</p>
					<button type="button" className="lbf-a-shortcode" onClick={ () => copyText( chosen.shortcode ) }><code dir="ltr">{ chosen.shortcode }</code><Icon name="copy" size={ 16 } /><span className="screen-reader-text">{ __( 'Copy', 'liberonda-forms' ) }</span></button>
					<div><Button small href={ chosen.url }>{ __( 'Edit that page', 'liberonda-forms' ) }</Button></div>
				</div>
			) }
		</div>
	);
}
