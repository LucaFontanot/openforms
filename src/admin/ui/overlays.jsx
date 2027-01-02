import { h, Fragment, useEffect, useRef, createPortal, __, sprintf } from '../wp';
import { boot } from '../api';
import { Button, cx } from './index';

/* Overlays */

export function Modal( { title, onClose, children, footer, size, error, neutral } ) {
	const ref = useRef();
	useEffect( () => {
		const d = ref.current;
		const opener = document.activeElement;
		d.showModal();
		// A question with no safe answer: nothing is chosen until the person chooses.
		if ( neutral ) {
			d.tabIndex = -1;
			d.focus();
		}
		return () => {
			d.close();
			// Back to what opened it; when that is gone, the focus keeper picks a neighbour.
			window.requestAnimationFrame( () => opener && opener.isConnected && opener !== document.body && opener.focus() );
		};
	}, [] );
	return createPortal(
		<dialog
			ref={ ref }
			className={ cx( 'lbf-a-app lbf-a-modal', size && `lbf-a-modal--${ size }` ) }
			aria-label={ title }
			onCancel={ ( e ) => {
				e.preventDefault();
				onClose();
			} }
			onMouseDown={ ( e ) => e.target === ref.current && onClose() }
		>
			<div className="lbf-a-modal__in">
				<div className="lbf-a-modal__head">
					<h2>{ title }</h2>
					<Button kind="ghost" icon="close" onClick={ onClose } aria-label={ __( 'Close', 'liberonda-forms' ) } />
				</div>
				<div className="lbf-a-modal__body">
					{ children }
					{ error && <p className="lbf-a-modal__error" role="alert">{ error }</p> }
				</div>
				{ footer && <footer>{ footer }</footer> }
			</div>
		</dialog>,
		document.body
	);
}

export const Confirm = ( { title, children, action, onConfirm, onClose, busy, error } ) => (
	<Modal
		title={ title }
		error={ error }
		onClose={ onClose }
		size="small"
		footer={
			<Fragment>
				<Button onClick={ onClose }>{ __( 'Cancel', 'liberonda-forms' ) }</Button>
				<Button kind="danger" busy={ busy } onClick={ onConfirm }>{ action }</Button>
			</Fragment>
		}
	>
		{ children }
	</Modal>
);

export function Table( { columns, rows, getKey, onRow, empty, className } ) {
	if ( ! rows.length ) {
		return empty || null;
	}
	return (
		<div className={ cx( 'lbf-a-table', className ) }>
			<table>
				<thead><tr>{ columns.map( ( c ) => <th key={ c.key } scope="col" style={ c.width ? { width: c.width } : null }>{ c.head || c.label }</th> ) }</tr></thead>
				<tbody>
					{ rows.map( ( r, i ) => (
						<tr key={ getKey ? getKey( r ) : i } className={ onRow ? 'is-link' : '' } onClick={ onRow ? ( e ) => ! e.target.closest( 'a,button,input,label,select' ) && onRow( r ) : undefined }>
							{ columns.map( ( c ) => <td key={ c.key } className={ `lbf-a-col-${ c.key }` } data-label={ c.label }>{ c.render ? c.render( r ) : r[ c.key ] }</td> ) }
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

export function Pager( { page, total, perPage, onChange } ) {
	const pages = Math.ceil( total / perPage );
	if ( pages < 2 ) {
		return null;
	}
	return (
		<nav className="lbf-a-pager" aria-label={ __( 'Pages', 'liberonda-forms' ) }>
			<Button small icon="chevron" className="lbf-a-prev" disabled={ page <= 1 } onClick={ () => onChange( page - 1 ) } aria-label={ __( 'Previous page', 'liberonda-forms' ) } />
			<span>{ sprintf( __( 'Page %1$d of %2$d', 'liberonda-forms' ), page, pages ) }</span>
			<Button small icon="chevron" className="lbf-a-next" disabled={ page >= pages } onClick={ () => onChange( page + 1 ) } aria-label={ __( 'Next page', 'liberonda-forms' ) } />
		</nav>
	);
}

export const formatDate = ( value, time ) => {
	if ( ! value ) {
		return '';
	}
	const d = new Date( /[TZ]/.test( value ) ? value : value.replace( ' ', 'T' ) + ( value.length > 10 ? 'Z' : '' ) );
	const style = time ? { dateStyle: 'medium', timeStyle: 'short' } : { dateStyle: 'medium' };
	const lang = document.documentElement.lang || undefined;
	try {
		// The clock of the site, as in the e-mails.
		return d.toLocaleString( lang, { ...style, timeZone: boot().zone } );
	} catch ( e ) {
		// Old browsers do not know zones written as an offset.
		return d.toLocaleString( lang, style );
	}
};
