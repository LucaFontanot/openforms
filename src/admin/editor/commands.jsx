// One box that finds fields, settings and actions by name.
import { h, useState, useMemo, useRef, useEffect, useId, __, sprintf } from '../wp';
import { boot } from '../api';
import { Icon, Modal, cx } from '../ui';
import { fieldLabel, fieldType, newField } from './model';
import { countUse } from './catalogue';
import { flat, groupOf, allowed, withList } from './inside';
import { rows, GROUPS } from '../look/tokens';

const plain = ( text ) => String( text ).normalize( 'NFKD' ).replace( /[\u0300-\u036f]/g, '' ).toLowerCase();

export function Commands( { doc, tabs, go, selected, onClose } ) {
	const [ text, setText ] = useState( '' );
	const [ at, setAt ] = useState( 0 );
	const list = useRef();
	const box = useRef();
	// The dialog takes the focus when it opens; the box takes it from there.
	useEffect( () => {
		const timer = window.setTimeout( () => box.current.focus(), 0 );
		return () => window.clearTimeout( timer );
	}, [] );
	const id = useId();
	const all = useMemo( () => {
		const add = ( type ) => () => {
			const field = newField( doc.fields, type );
			// Beside the picked field: in its group too, when this kind may stand there.
			const group = groupOf( doc.fields, selected );
			const into = group && allowed( type ) ? group : null;
			const next = ( into || doc ).fields.slice();
			const i = next.findIndex( ( f ) => f.id === ( group && ! into ? group.id : selected ) );
			next.splice( i < 0 ? next.length : i + 1, 0, field );
			go.change( { ...doc, fields: withList( doc.fields, into && into.id, next ) } );
			countUse( type );
			go.setTab( 'build' );
			go.setSelected( field.id );
		};
		const groups = Object.fromEntries( GROUPS().map( ( g ) => [ g.id, g.label ] ) );
		return [
			{ name: __( 'Preview', 'liberonda-forms' ), icon: 'preview', run: go.preview },
			{ name: __( 'Publish', 'liberonda-forms' ), icon: 'check', run: go.publish },
			{ name: __( 'Save', 'liberonda-forms' ), icon: 'check', run: go.save },
			{ name: __( 'Undo', 'liberonda-forms' ), icon: 'undo', run: go.undo },
			{ name: __( 'Redo', 'liberonda-forms' ), icon: 'redo', run: go.redo },
			{ name: __( 'Keyboard shortcuts', 'liberonda-forms' ), icon: 'info', run: go.shortcuts },
			...tabs.map( ( t ) => ( { name: sprintf( __( 'Open: %s', 'liberonda-forms' ), t.label ), icon: t.icon, run: () => go.setTab( t.id ) } ) ),
			...flat( doc.fields ).map( ( f ) => ( { name: fieldLabel( f ), kind: sprintf( __( 'Field: %s', 'liberonda-forms' ), fieldType( f.type ).name ), icon: fieldType( f.type ).icon, run: () => {
				go.setTab( 'build' );
				go.setSelected( f.id );
			} } ) ),
			...boot().field_types.map( ( t ) => ( { name: sprintf( __( 'Add: %s', 'liberonda-forms' ), t.name ), kind: __( 'New field', 'liberonda-forms' ), icon: 'plus', deep: true, run: add( t.type ) } ) ),
			...rows().map( ( r ) => ( { name: `${ groups[ r.group ] || '' }: ${ r.label }`, kind: __( 'Design', 'liberonda-forms' ), icon: 'palette', deep: true, run: () => go.setTab( 'look', r.group ) } ) ),
		];
	}, [] );
	const q = plain( text.trim() );
	const found = all.filter( ( c ) => ( q ? q.split( /\s+/ ).every( ( w ) => plain( c.name + ' ' + ( c.kind || '' ) ).includes( w ) ) : ! c.deep ) ).slice( 0, 40 );
	const on = Math.min( at, found.length - 1 );
	useEffect( () => {
		const el = list.current && list.current.children[ on ];
		el && el.scrollIntoView( { block: 'nearest' } );
	}, [ on ] );
	const run = ( c ) => {
		onClose();
		// After the dialog has given the focus back.
		window.setTimeout( c.run, 0 );
	};
	return (
		<Modal title={ __( 'Find anything', 'liberonda-forms' ) } size="small" neutral onClose={ onClose }>
			<div className="lbf-a-commands">
				<input
					type="text"
					ref={ box }
					className="lbf-a-input"
					role="combobox"
					aria-expanded="true"
					aria-controls={ id }
					aria-activedescendant={ found.length ? id + on : undefined }
					aria-label={ __( 'Field, setting or action', 'liberonda-forms' ) }
					placeholder={ __( 'Field, setting or action', 'liberonda-forms' ) }
					value={ text }
					onChange={ ( e ) => {
						setText( e.target.value );
						setAt( 0 );
					} }
					onKeyDown={ ( e ) => {
						const step = { ArrowDown: 1, ArrowUp: -1 }[ e.key ];
						if ( step && found.length ) {
							e.preventDefault();
							setAt( ( on + step + found.length ) % found.length );
						} else if ( e.key === 'Enter' && found[ on ] ) {
							e.preventDefault();
							run( found[ on ] );
						}
					} }
				/>
				<ul id={ id } ref={ list } role="listbox" aria-label={ __( 'Results', 'liberonda-forms' ) }>
					{ found.map( ( c, i ) => (
						<li key={ i } id={ id + i } role="option" aria-selected={ i === on } className={ cx( i === on && 'is-on' ) } onClick={ () => run( c ) } onPointerMove={ () => i !== on && setAt( i ) }>
							<Icon name={ c.icon } size={ 18 } /><span>{ c.name }</span>{ c.kind && <small>{ c.kind }</small> }
						</li>
					) ) }
				</ul>
				{ ! found.length && <p className="lbf-a-muted" role="status">{ __( 'Nothing has that name.', 'liberonda-forms' ) }</p> }
			</div>
		</Modal>
	);
}
