import { h, Fragment, useState, useEffect, useRef, useId, createPortal, __, sprintf } from '../wp';
import { Icon } from './icons';
import { errorText } from '../hooks';

export { Icon };
export { toast, Toasts } from './toast';

export const cx = ( ...names ) => names.filter( Boolean ).join( ' ' );

/* Structure */

export const Page = ( { title, intro, actions, children, wide } ) => (
	<div className={ cx( 'lbf-a-page', wide && 'lbf-a-page--wide' ) }>
		<div className="lbf-a-page__head">
			<div>
				<h1>{ title }</h1>
				{ intro && <p>{ intro }</p> }
			</div>
			{ actions && <div className="lbf-a-page__actions">{ actions }</div> }
		</div>
		{ children }
	</div>
);

export const Section = ( { title, intro, actions, children, className } ) => (
	<section className={ cx( 'lbf-a-section', className ) }>
		{ ( title || actions ) && (
			<div className="lbf-a-section__head">
				<div>
					{ title && <h2>{ title }</h2> }
					{ intro && <p>{ intro }</p> }
				</div>
				{ actions && <div className="lbf-a-section__actions">{ actions }</div> }
			</div>
		) }
		{ children }
	</section>
);

export function Tabs( { tabs, value, onChange, label } ) {
	const refs = useRef( {} );
	// On a phone the row scrolls: bring the open tab into view without moving the page.
	const counts = tabs.map( ( t ) => t.count ).join();
	useEffect( () => {
		const show = () => {
			const tab = refs.current[ value ];
			const row = tab && tab.parentNode;
			if ( row && row.scrollWidth > row.clientWidth ) {
				row.scrollLeft = tab.offsetLeft - row.offsetLeft - ( row.clientWidth - tab.offsetWidth ) / 2;
			}
		};
		show();
		document.fonts.ready.then( show );
	}, [ value, counts ] );
	// A row that goes on fades on that side.
	useEffect( () => {
		const row = refs.current[ tabs[ 0 ].id ].parentNode;
		const hint = () => {
			const at = Math.abs( row.scrollLeft );
			row.classList.toggle( 'is-before', at > 2 );
			row.classList.toggle( 'is-after', row.scrollWidth - row.clientWidth - at > 2 );
		};
		hint();
		row.addEventListener( 'scroll', hint, { passive: true } );
		const sized = window.ResizeObserver && new window.ResizeObserver( hint );
		sized && [ row, ...row.children ].forEach( ( el ) => sized.observe( el ) );
		return () => {
			row.removeEventListener( 'scroll', hint );
			sized && sized.disconnect();
		};
	}, [ tabs.length ] );
	const onKeyDown = ( e ) => {
		const rtl = document.documentElement.dir === 'rtl' ? -1 : 1;
		const step = { ArrowRight: rtl, ArrowLeft: -rtl }[ e.key ];
		if ( ! step ) {
			return;
		}
		const i = tabs.findIndex( ( t ) => t.id === value );
		const next = tabs[ ( i + step + tabs.length ) % tabs.length ];
		onChange( next.id );
		refs.current[ next.id ].focus();
	};
	return (
		<div className="lbf-a-tabs" role="tablist" aria-label={ label } onKeyDown={ onKeyDown }>
			{ tabs.map( ( t ) => (
				<button key={ t.id } type="button" role="tab" ref={ ( el ) => ( refs.current[ t.id ] = el ) } aria-selected={ t.id === value } tabIndex={ t.id === value ? 0 : -1 } onClick={ () => onChange( t.id ) }>
					{ t.icon && <Icon name={ t.icon } size={ 18 } /> }
					{ t.label }
					{ t.count > 0 && <span className="lbf-a-count">{ t.count }</span> }
				</button>
			) ) }
		</div>
	);
}

// Tab state kept in the address, so tabs can be linked and survive a reload.
export function useTab( first ) {
	const read = () => window.location.hash.slice( 1 ) || first;
	const [ tab, setTab ] = useState( read );
	useEffect( () => {
		const on = () => setTab( read() );
		window.addEventListener( 'hashchange', on );
		return () => window.removeEventListener( 'hashchange', on );
	}, [] );
	return [ tab, ( id ) => ( window.location.hash = id ) ];
}

/* Actions */

export function Button( { kind = 'secondary', icon, busy, href, children, small, className, disabled, ...rest } ) {
	const cls = cx( 'lbf-a-btn', `lbf-a-btn--${ kind }`, small && 'lbf-a-btn--small', ! children && 'lbf-a-btn--icon', className );
	const inner = (
		<Fragment>
			{ busy ? <span className="lbf-a-spin" aria-hidden="true" /> : icon && <Icon name={ icon } size={ small ? 16 : 18 } /> }
			{ children }
		</Fragment>
	);
	return href ? <a className={ cls } href={ href } { ...rest }>{ inner }</a> : <button type="button" className={ cls } { ...rest } disabled={ busy || disabled } aria-busy={ busy || undefined }>{ inner }</button>;
}

export function SaveBar( { dirty, saving, onSave, onDiscard } ) {
	if ( ! dirty && ! saving ) {
		return null;
	}
	return (
		<div className="lbf-a-savebar" role="region" aria-label={ __( 'Unsaved changes', 'liberonda-forms' ) }>
			<span>{ __( 'You have unsaved changes', 'liberonda-forms' ) }</span>
			<Button kind="ghost" onClick={ onDiscard } disabled={ saving }>{ __( 'Discard', 'liberonda-forms' ) }</Button>
			<Button kind="primary" onClick={ onSave } busy={ saving }>{ __( 'Save changes', 'liberonda-forms' ) }</Button>
		</div>
	);
}

export const Badge = ( { tone = 'neutral', children } ) => <span className={ `lbf-a-badge lbf-a-badge--${ tone }` }>{ children }</span>;

export const Notice = ( { tone = 'info', children, action } ) => (
	<div className={ `lbf-a-notice lbf-a-notice--${ tone }` }>
		<Icon name={ { ok: 'check', warn: 'warning', fail: 'warning' }[ tone ] || 'info' } />
		<div>{ children }</div>
		{ action }
	</div>
);

export const Empty = ( { icon = 'forms', title, children, action } ) => (
	<div className="lbf-a-empty">
		<Icon name={ icon } size={ 40 } />
		<h2>{ title }</h2>
		{ children && <p>{ children }</p> }
		{ action }
	</div>
);

export const Loading = ( { lines = 4 } ) => (
	<div className="lbf-a-loading" role="status">
		<span className="screen-reader-text">{ __( 'Loading', 'liberonda-forms' ) }</span>
		{ Array.from( { length: lines }, ( _, i ) => <i key={ i } style={ { width: 90 - i * 13 + '%' } } /> ) }
	</div>
);

// Render a useLoad() result: placeholder, error with retry, or content.
export function Loaded( { state, children, lines } ) {
	const failed = state.error && <Notice tone="fail" action={ <Button small onClick={ state.reload }>{ __( 'Try again', 'liberonda-forms' ) }</Button> }><span role="alert">{ errorText( state.error ) }</span></Notice>;
	if ( state.data ) {
		// A request that failed after a first answer must not pass for its result.
		return failed ? <Fragment>{ failed }{ children( state.data ) }</Fragment> : children( state.data );
	}
	return failed || <Loading lines={ lines } />;
}


export * from './fields';
export * from './overlays';
