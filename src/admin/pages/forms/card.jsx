// One form of the list: its picture, its numbers, what can be done with it.
import { h, useRef, useEffect, __, _n, sprintf } from '../../wp';
import { boot, screen } from '../../api';
import { Badge, Icon, formatDate } from '../../ui';
import { copyText } from '../../ui/copy';
import { STATUS } from '../../editor';
import { previewUrl } from '../../editor/preview';
import { FormThumb } from '../../look/thumb';

export function Menu( { form, onAction } ) {
	const ref = useRef();
	useEffect( () => {
		const close = ( e ) => ref.current && ref.current.open && ! ref.current.contains( e.target ) && ( ref.current.open = false );
		document.addEventListener( 'click', close );
		return () => document.removeEventListener( 'click', close );
	}, [] );
	const run = ( action ) => () => {
		ref.current.open = false;
		onAction( action, form );
	};
	return (
		<details className="of-menu" ref={ ref } onKeyDown={ ( e ) => {
			if ( e.key === 'Escape' ) {
				ref.current.open = false;
				ref.current.querySelector( 'summary' ).focus();
			}
		} }>
			<summary className="of-btn of-btn--ghost of-btn--small of-btn--icon" aria-label={ sprintf( __( 'More actions for %s', 'openforms' ), form.title ) }><Icon name="more" /></summary>
			<div>
				<button type="button" onClick={ run( 'duplicate' ) }>{ __( 'Duplicate', 'openforms' ) }</button>
				<a href={ previewUrl( form.id ) } target="_blank" rel="noopener">{ __( 'Preview', 'openforms' ) }</a>
				{ boot().can.read_entries && <a href={ screen( 'openforms-statistics', { form_id: form.id } ) }>{ __( 'Statistics', 'openforms' ) }</a> }
				{ form.status === 'draft' && <button type="button" onClick={ run( 'publish' ) }>{ __( 'Publish', 'openforms' ) }</button> }
				{ form.status === 'closed' && <button type="button" onClick={ run( 'reopen' ) }>{ __( 'Reopen: accept answers again', 'openforms' ) }</button> }
				{ form.status === 'published' && <button type="button" onClick={ run( 'insert' ) }>{ __( 'Put it on a page', 'openforms' ) }</button> }
				{ form.status === 'published' && <button type="button" onClick={ run( 'close' ) }>{ __( 'Close: stop accepting answers', 'openforms' ) }</button> }
				<button type="button" onClick={ run( 'export' ) }>{ __( 'Export to a file', 'openforms' ) }</button>
				<button type="button" className="is-danger" onClick={ run( 'delete' ) }>{ __( 'Delete', 'openforms' ) }</button>
			</div>
		</details>
	);
}

export const nameOf = ( f ) => f.title || __( '(no name)', 'openforms' );
export const Status = ( { form } ) => <Badge tone={ ( STATUS()[ form.status ] || {} ).tone }>{ ( STATUS()[ form.status ] || { label: form.status } ).label }</Badge>;

export function Entries( { form, words } ) {
	const n = Number( form.entries ) || 0;
	const text = words ? sprintf( _n( '%d entry', '%d entries', n, 'openforms' ), n ) : n;
	return boot().can.read_entries ? <a href={ screen( 'openforms-entries', { form_id: form.id } ) } aria-label={ sprintf( _n( '%1$d entry of %2$s', '%1$d entries of %2$s', n, 'openforms' ), n, form.title ) }>{ text }</a> : <span>{ text }</span>;
}

export const Code = ( { form } ) => (
	<button type="button" className="of-shortcode" onClick={ () => copyText( `[openforms id="${ form.id }"]` ) } title={ __( 'Copy', 'openforms' ) }>
		<code dir="ltr">{ `[openforms id="${ form.id }"]` }</code><Icon name="copy" size={ 16 } /><span className="screen-reader-text">{ __( 'Copy', 'openforms' ) }</span>
	</button>
);

export function Card( { form, stats, onAction } ) {
	return (
		<li className="of-formcard">
			<a className="of-formcard__open" href={ screen( 'openforms', { form: form.id } ) } tabIndex={ -1 } aria-hidden="true"><FormThumb what={ { form: form.id } } stamp={ form.updated_at } /></a>
			<div className="of-formcard__text">
				<h2><a href={ screen( 'openforms', { form: form.id } ) }>{ nameOf( form ) }</a></h2>
				<Menu form={ form } onAction={ onAction } />
				<p>
					<Status form={ form } />
					<Entries form={ form } words />
					{ stats && stats.rate !== undefined && <a href={ screen( 'openforms-statistics', { form_id: form.id } ) } title={ sprintf( __( 'Last 30 days: %1$s views, %2$s sent', 'openforms' ), stats.views, stats.sent ) }>{ sprintf( __( '%s%% sent', 'openforms' ), Math.round( stats.rate ) ) }</a> }
					<time>{ formatDate( form.updated_at ) }</time>
				</p>
				<Code form={ form } />
			</div>
		</li>
	);
}
