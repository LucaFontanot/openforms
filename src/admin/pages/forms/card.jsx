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
		<details className="lbf-a-menu" ref={ ref } onKeyDown={ ( e ) => {
			if ( e.key === 'Escape' ) {
				ref.current.open = false;
				ref.current.querySelector( 'summary' ).focus();
			}
		} }>
			<summary className="lbf-a-btn lbf-a-btn--ghost lbf-a-btn--small lbf-a-btn--icon" aria-label={ sprintf( __( 'More actions for %s', 'liberonda-forms' ), form.title ) }><Icon name="more" /></summary>
			<div>
				<button type="button" onClick={ run( 'duplicate' ) }>{ __( 'Duplicate', 'liberonda-forms' ) }</button>
				<a href={ previewUrl( form.id ) } target="_blank" rel="noopener">{ __( 'Preview', 'liberonda-forms' ) }</a>
				{ boot().can.read_entries && <a href={ screen( 'liberonda-forms-statistics', { form_id: form.id } ) }>{ __( 'Statistics', 'liberonda-forms' ) }</a> }
				{ form.status === 'draft' && <button type="button" onClick={ run( 'publish' ) }>{ __( 'Publish', 'liberonda-forms' ) }</button> }
				{ form.status === 'closed' && <button type="button" onClick={ run( 'reopen' ) }>{ __( 'Reopen: accept answers again', 'liberonda-forms' ) }</button> }
				{ form.status === 'published' && <button type="button" onClick={ run( 'insert' ) }>{ __( 'Put it on a page', 'liberonda-forms' ) }</button> }
				{ form.status === 'published' && <button type="button" onClick={ run( 'close' ) }>{ __( 'Close: stop accepting answers', 'liberonda-forms' ) }</button> }
				<button type="button" onClick={ run( 'export' ) }>{ __( 'Export to a file', 'liberonda-forms' ) }</button>
				<button type="button" className="is-danger" onClick={ run( 'delete' ) }>{ __( 'Delete', 'liberonda-forms' ) }</button>
			</div>
		</details>
	);
}

export const nameOf = ( f ) => f.title || __( '(no name)', 'liberonda-forms' );
export const Status = ( { form } ) => <Badge tone={ ( STATUS()[ form.status ] || {} ).tone }>{ ( STATUS()[ form.status ] || { label: form.status } ).label }</Badge>;

export function Entries( { form, words } ) {
	const n = Number( form.entries ) || 0;
	const text = words ? sprintf( _n( '%d entry', '%d entries', n, 'liberonda-forms' ), n ) : n;
	return boot().can.read_entries ? <a href={ screen( 'liberonda-forms-entries', { form_id: form.id } ) } aria-label={ sprintf( _n( '%1$d entry of %2$s', '%1$d entries of %2$s', n, 'liberonda-forms' ), n, form.title ) }>{ text }</a> : <span>{ text }</span>;
}

export const Code = ( { form } ) => (
	<button type="button" className="lbf-a-shortcode" onClick={ () => copyText( `[liberonda_forms id="${ form.id }"]` ) } title={ __( 'Copy', 'liberonda-forms' ) }>
		<code dir="ltr">{ `[liberonda_forms id="${ form.id }"]` }</code><Icon name="copy" size={ 16 } /><span className="screen-reader-text">{ __( 'Copy', 'liberonda-forms' ) }</span>
	</button>
);

export function Card( { form, stats, onAction } ) {
	return (
		<li className="lbf-a-formcard">
			<a className="lbf-a-formcard__open" href={ screen( 'liberonda-forms', { form: form.id } ) } tabIndex={ -1 } aria-hidden="true"><FormThumb what={ { form: form.id } } stamp={ form.updated_at } /></a>
			<div className="lbf-a-formcard__text">
				<h2><a href={ screen( 'liberonda-forms', { form: form.id } ) }>{ nameOf( form ) }</a></h2>
				<Menu form={ form } onAction={ onAction } />
				<p>
					<Status form={ form } />
					<Entries form={ form } words />
					{ stats && stats.rate !== undefined && <a href={ screen( 'liberonda-forms-statistics', { form_id: form.id } ) } title={ sprintf( __( 'Last 30 days: %1$s views, %2$s sent', 'liberonda-forms' ), stats.views, stats.sent ) }>{ sprintf( __( '%s%% sent', 'liberonda-forms' ), Math.round( stats.rate ) ) }</a> }
					<time>{ formatDate( form.updated_at ) }</time>
				</p>
				<Code form={ form } />
			</div>
		</li>
	);
}
