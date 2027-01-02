// The body of an e-mail as a list of blocks: written in place, moved by dragging or with the keyboard.
import { h, Fragment, useState, useEffect, useLayoutEffect, useRef, __, sprintf, speak } from '../../wp';
import { Button, Icon, cx } from '../../ui';
import { Popover } from '../../ui/popover';
import { fieldLabel } from '../model';
import { Rich } from './rich';
import { BlockSettings, Glyph, Picture } from './block-settings';
import { TYPES, typeName, newBlock, copyBlock, answerFields, kit } from './helpers';

// The blocks to choose from; typing filters, Enter takes the first.
function BlockMenu( { anchor, onPick, onClose, inner } ) {
	const [ find, setFind ] = useState( '' );
	const words = find.trim().toLowerCase();
	const list = TYPES().filter( ( t ) => ( ! inner || ! [ 'columns', 'social' ].includes( t.type ) ) && ( ! words || ( t.name + ' ' + t.words ).toLowerCase().includes( words ) ) );
	return (
		<Popover anchor={ anchor } label={ __( 'Add a block', 'liberonda-forms' ) } width={ 320 } onClose={ onClose }>
			<div className="lbf-a-blockmenu">
				<input className="lbf-a-input" type="search" value={ find } placeholder={ __( 'Search blocks', 'liberonda-forms' ) } aria-label={ __( 'Search blocks', 'liberonda-forms' ) } onChange={ ( e ) => setFind( e.target.value ) } onKeyDown={ ( e ) => {
					if ( e.key === 'Enter' ) {
						e.preventDefault();
						if ( list[ 0 ] ) {
							onPick( list[ 0 ].type );
						}
					}
				} } />
				<div className="lbf-a-blockmenu__grid">
					{ list.map( ( t ) => <button key={ t.type } type="button" onClick={ () => onPick( t.type ) }><Glyph type={ t.type } /><span>{ t.name }</span></button> ) }
				</div>
				{ ! list.length && <p className="lbf-a-muted">{ __( 'No block has that name.', 'liberonda-forms' ) }</p> }
			</div>
		</Popover>
	);
}

const HEADING = { 1: 24, 2: 20, 3: 17 };
const SIZE = { small: 13, normal: 15, large: 18 };
const CORNER = { square: 0, rounded: 6, pill: 99 };

// What a block says, written where it stands.
function Inside( { block, set, fields, look, fresh, onSlash, remove } ) {
	const place = { textAlign: block.align };
	const line = ( key, label, rest ) => <Rich line bare label={ label } placeholder={ label } value={ block[ key ] } fields={ fields } onChange={ ( v ) => set( { [ key ]: v }, key ) } { ...rest } />;
	switch ( block.type ) {
		case 'heading':
			return line( 'text', __( 'Heading', 'liberonda-forms' ), { autoFocus: fresh, onEmptyBack: remove, style: { ...place, fontWeight: 700, lineHeight: 1.25, fontSize: HEADING[ block.level ], color: block.color || undefined } } );
		case 'text':
			return <Rich bare autoFocus={ fresh } label={ __( 'Text', 'liberonda-forms' ) } placeholder={ __( 'Write, or type / for a block and { for an answer', 'liberonda-forms' ) } value={ block.html } fields={ fields } onSlash={ onSlash } onEmptyBack={ remove } style={ { ...place, fontSize: SIZE[ block.size ] } } onChange={ ( v ) => set( { html: v }, 'html' ) } />;
		case 'answers': {
			const all = answerFields( fields );
			const shown = block.fields.length ? block.fields.map( ( k ) => all.find( ( f ) => f.key === k ) ).filter( Boolean ) : all;
			return (
				<div className={ 'lbf-a-mailanswers is-' + block.layout }>
					{ shown.slice( 0, 4 ).map( ( f ) => <div key={ f.key }><span>{ fieldLabel( f ) }</span><i aria-hidden="true" /></div> ) }
					{ shown.length > 4 && <p>{ sprintf( __( 'and %d more', 'liberonda-forms' ), shown.length - 4 ) }</p> }
					{ ! shown.length && <p>{ __( 'The form has no questions yet.', 'liberonda-forms' ) }</p> }
				</div>
			);
		}
		case 'button':
			return (
				<div style={ place }>
					<div className={ cx( 'lbf-a-mailbtn', block.wide && 'is-wide', block.style === 'outline' && 'is-outline' ) } style={ { '--c': block.color || look.accent, borderRadius: CORNER[ look.button ] ?? 6 } }>
						{ line( 'label', __( 'Words on the button', 'liberonda-forms' ), { autoFocus: fresh } ) }
					</div>
					{ ! block.url && <p className="lbf-a-mailwarn">{ __( 'Say where the button leads, or it is left out.', 'liberonda-forms' ) }</p> }
				</div>
			);
		case 'image':
			return <Picture id={ block.image } onPick={ ( file ) => set( { image: file.id, alt: block.alt || file.alt || '' } ) } onRemove={ () => set( { image: 0 } ) } />;
		case 'divider':
			return <hr className={ 'lbf-a-maildivider is-' + block.style } style={ { color: block.color || ( block.style === 'thick' ? look.accent : undefined ) } } />;
		case 'spacer':
			return <div className="lbf-a-mailspace" style={ { height: Math.min( 120, Math.max( 24, Number( block.height ) || 0 ) ) } }>{ sprintf( __( '%s pixels of space', 'liberonda-forms' ), block.height ) }</div>;
		case 'signature':
			return (
				<div className="lbf-a-mailsign">
					<Picture small id={ block.image } onPick={ ( file ) => set( { image: file.id } ) } onRemove={ () => set( { image: 0 } ) } />
					<div>
						{ line( 'name', __( 'Name', 'liberonda-forms' ), { style: { fontWeight: 700 } } ) }
						{ line( 'role', __( 'Role or department', 'liberonda-forms' ) ) }
						{ line( 'details', __( 'Phone, opening hours', 'liberonda-forms' ) ) }
					</div>
				</div>
			);
		case 'social': {
			const names = Object.keys( kit().social ).filter( ( k ) => kit().brand[ k ] );
			return names.length ? <p className="lbf-a-mailsocial" style={ place }>{ names.map( ( k ) => <img key={ k } src={ `${ kit().icons }${ k }.png` } width="32" height="32" alt={ kit().social[ k ] } /> ) }</p> : <p className="lbf-a-mailwarn">{ __( 'There are no social links yet. Write them once for the whole site, in Settings under E-mail.', 'liberonda-forms' ) }</p>;
		}
		case 'columns': {
			const last = block.columns.length - 1;
			const widths = block.columns.map( ( c, i ) => ( ( block.split === 'start' && ! i ) || ( block.split === 'end' && i === last ) ? 'minmax(0,1.7fr)' : 'minmax(0,1fr)' ) );
			return (
				<div className="lbf-a-mailcols" style={ { gridTemplateColumns: widths.join( ' ' ) } }>
					{ block.columns.map( ( column, i ) => <BlockList key={ i } inner label={ sprintf( __( 'Column %d', 'liberonda-forms' ), i + 1 ) } blocks={ column } fields={ fields } look={ look } onChange={ ( next, tag ) => set( { columns: block.columns.map( ( c, n ) => ( n === i ? next : c ) ) }, tag ) } /> ) }
				</div>
			);
		}
	}
	return null;
}

export function BlockList( { blocks, onChange, fields, look, label, inner } ) {
	const [ open, setOpen ] = useState( '' );
	const [ fresh, setFresh ] = useState( '' );
	const [ menu, setMenu ] = useState( null );
	const [ drag, setDrag ] = useState( null );
	const [ over, setOver ] = useState( -1 );
	const root = useRef();
	const held = useRef( null );

	const add = ( type, at, instead ) => {
		const block = newBlock( type );
		const next = blocks.slice();
		next.splice( at, instead ? 1 : 0, block );
		onChange( next );
		setMenu( null );
		setFresh( block.id );
		setOpen( block.id );
		speak( sprintf( __( '%s added', 'liberonda-forms' ), typeName( type ) ) );
	};
	// What has no text of its own takes the focus as a whole.
	useEffect( () => {
		const el = fresh && root.current.querySelector( `[data-block="${ fresh }"]` );
		if ( el && ! el.contains( document.activeElement ) ) {
			el.querySelector( '.lbf-a-mblock__grip' ).focus();
		}
	}, [ fresh ] );
	// A block that moves in the page loses the focus: the next arrow must find it.
	useLayoutEffect( () => {
		if ( held.current ) {
			held.current.focus();
			held.current = null;
		}
	} );
	const move = ( from, to ) => {
		if ( to < 0 || to >= blocks.length || from === to ) {
			return;
		}
		const next = blocks.slice();
		next.splice( to, 0, next.splice( from, 1 )[ 0 ] );
		onChange( next );
		speak( sprintf( __( 'Moved to place %1$d of %2$d', 'liberonda-forms' ), to + 1, blocks.length ) );
	};
	const remove = ( i ) => {
		onChange( blocks.filter( ( b, n ) => n !== i ) );
		speak( __( 'Block removed', 'liberonda-forms' ) );
		window.requestAnimationFrame( () => {
			const grips = root.current ? root.current.querySelectorAll( ':scope > .lbf-a-mblock > .lbf-a-mblock__grip' ) : [];
			const el = grips[ Math.max( 0, i - 1 ) ] || ( root.current && root.current.querySelector( '.lbf-a-madd button' ) );
			if ( el ) {
				el.focus();
			}
		} );
	};
	const endDrag = () => {
		setDrag( null );
		setOver( -1 );
	};
	const plus = ( at ) => {
		const last = at === blocks.length;
		return (
			<div className={ cx( 'lbf-a-madd', last && 'lbf-a-madd--last', drag !== null && over === at && 'is-target' ) }>
				<button type="button" aria-haspopup="dialog" onClick={ ( e ) => setMenu( { at, anchor: e.currentTarget } ) }><Icon name="plus" size={ 16 } /><span className={ last ? '' : 'screen-reader-text' }>{ last ? __( 'Add a block', 'liberonda-forms' ) : sprintf( __( 'Add a block before place %d', 'liberonda-forms' ), at + 1 ) }</span></button>
			</div>
		);
	};
	return (
		<div
			ref={ root }
			className={ cx( 'lbf-a-mblocks', inner && 'is-inner' ) }
			role="group"
			aria-label={ label }
			onDragOver={ ( e ) => drag !== null && e.preventDefault() }
			onDrop={ ( e ) => {
				if ( drag !== null ) {
					e.preventDefault();
					e.stopPropagation();
					if ( over >= 0 ) {
						move( drag, over > drag ? over - 1 : over );
					}
					endDrag();
				}
			} }
		>
			{ blocks.map( ( b, i ) => {
				const on = open === b.id;
				const set = ( patch, tag ) => onChange( blocks.map( ( x ) => ( x.id === b.id ? { ...x, ...patch } : x ) ), tag && ( tag.includes( ':' ) ? tag : b.id + ':' + tag ) );
				return (
					<Fragment key={ b.id }>
						{ plus( i ) }
						<div
							data-block={ b.id }
							data-type={ b.type }
							className={ cx( 'lbf-a-mblock', on && 'is-open', drag === i && 'is-dragged' ) }
							role="group"
							aria-label={ sprintf( __( '%1$s, %2$d of %3$d', 'liberonda-forms' ), typeName( b.type ), i + 1, blocks.length ) }
							onFocus={ () => ! on && setOpen( b.id ) }
							onDragOver={ ( e ) => {
								if ( drag !== null ) {
									const r = e.currentTarget.getBoundingClientRect();
									setOver( e.clientY > r.top + r.height / 2 ? i + 1 : i );
								}
							} }
						>
							<button
								type="button"
								className="lbf-a-mblock__grip"
								draggable
								aria-label={ sprintf( __( '%s: drag it, or press the up and down arrows to move it', 'liberonda-forms' ), typeName( b.type ) ) }
								title={ typeName( b.type ) }
								onDragStart={ ( e ) => {
									e.stopPropagation();
									e.dataTransfer.effectAllowed = 'move';
									e.dataTransfer.setData( 'text/plain', '' );
									e.dataTransfer.setDragImage( e.currentTarget.parentElement, 12, 12 );
									setDrag( i );
								} }
								onDragEnd={ endDrag }
								onKeyDown={ ( e ) => {
									if ( e.key === 'ArrowUp' || e.key === 'ArrowDown' ) {
										e.preventDefault();
										held.current = e.currentTarget;
										move( i, i + ( e.key === 'ArrowUp' ? -1 : 1 ) );
									} else if ( e.key === 'Delete' || e.key === 'Backspace' ) {
										e.preventDefault();
										remove( i );
									}
								} }
							><Glyph type={ b.type } size={ 18 } /></button>
							<div className="lbf-a-mblock__main">
								<Inside block={ b } set={ set } fields={ fields } look={ look } fresh={ fresh === b.id } remove={ () => remove( i ) } onSlash={ ( anchor ) => setMenu( { at: i, anchor, instead: true } ) } />
								{ on && (
									<div className="lbf-a-mailset">
										<BlockSettings block={ b } set={ set } fields={ fields } />
										<div className="lbf-a-row">
											<Button small kind="ghost" icon="copy" onClick={ () => onChange( [ ...blocks.slice( 0, i + 1 ), copyBlock( b ), ...blocks.slice( i + 1 ) ] ) }>{ __( 'Duplicate', 'liberonda-forms' ) }</Button>
											<Button small kind="ghost" icon="trash" onClick={ () => remove( i ) }>{ __( 'Remove', 'liberonda-forms' ) }</Button>
										</div>
									</div>
								) }
							</div>
						</div>
					</Fragment>
				);
			} ) }
			{ plus( blocks.length ) }
			{ menu && <BlockMenu anchor={ menu.anchor } inner={ inner } onClose={ () => setMenu( null ) } onPick={ ( type ) => add( type, menu.at, menu.instead ) } /> }
		</div>
	);
}
