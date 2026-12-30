import { h, useState, useEffect, useRef, __, sprintf, speak } from '../wp';
import { Button, Area, Confirm, Switch } from '../ui';
import { useLeaveWarning } from '../hooks';
import { setPending } from './pending';
import { moveItem } from './model';
import { renameOption, usesOfOptions } from './rename';
import { fieldLabel } from './model';
import { Group } from './conditions';

const value = ( text ) => String( text ).normalize( 'NFKD' ).replace( /[\u0300-\u036f]/g, '' ).toLowerCase().replace( /[^\p{L}\p{N}]+/gu, '_' ).replace( /^_+|_+$/g, '' ).slice( 0, 60 );

function unique( list, wanted, own ) {
	const base = wanted || 'option';
	let v = base;
	for ( let n = 2; list.some( ( o, i ) => i !== own && o.value === v ); n++ ) {
		v = base + '_' + n;
	}
	return v;
}

// A pasted list as choices. A line keeps the saved value of the choice it was:
// same words, or its value written, or the same place when only the words changed.
function fromList( options, text ) {
	const lines = text.split( '\n' ).map( ( l ) => l.trim() ).filter( Boolean );
	const taken = new Set();
	const match = lines.map( () => null );
	const claim = ( test ) => lines.forEach( ( line, i ) => {
		if ( ! match[ i ] ) {
			const old = options.find( ( o, n ) => ! taken.has( o ) && test( o, line, n === i ) );
			if ( old ) {
				taken.add( old );
				match[ i ] = old;
			}
		}
	} );
	claim( ( o, line ) => o.label === line );
	claim( ( o, line ) => o.value === line );
	claim( ( o, line, samePlace ) => samePlace );
	const next = [];
	lines.forEach( ( label, i ) => {
		const old = match[ i ];
		next.push( old ? { ...old, label } : { value: unique( [ ...next, ...taken ], value( label ) ), label, when: null } );
	} );
	return next;
}

// Typed text that reaches the document only when the box is left.
function Draft( { saved, onCommit, onEnter, check, ...rest } ) {
	const [ typed, setTyped ] = useState( saved );
	useEffect( () => setTyped( saved ), [ saved ] );
	const error = typed !== saved && check ? check( typed ) : '';
	useLeaveWarning( typed !== saved );
	// A refused text stays in the box, with the reason beside it.
	const commit = () => {
		if ( error ) {
			speak( error, 'assertive' );
		} else if ( typed !== saved ) {
			onCommit( typed );
		}
	};
	return (
		<span className="of-draft">
			<input
				className="of-input"
				value={ typed }
				aria-invalid={ error ? true : undefined }
				onChange={ ( e ) => setTyped( e.target.value ) }
				onBlur={ commit }
				onKeyDown={ ( e ) => {
					if ( e.key === 'Enter' ) {
						e.preventDefault();
						commit();
						onEnter && onEnter();
					}
				} }
				{ ...rest }
			/>
			{ error && <span className="of-mailerror" role="alert">{ error }</span> }
		</span>
	);
}

export function Options( { doc, change, field, published } ) {
	const options = field.options || [];
	const [ bulk, setBulk ] = useState( null );
	const list = useRef();
	const latest = useRef( doc );
	latest.current = doc;
	const inDoc = ( d, next ) => ( { ...d, fields: d.fields.map( ( f ) => ( f.id === field.id ? { ...f, options: next } : f ) ) } );
	const set = ( next, tag ) => change( inDoc( latest.current, next ), tag );
	const mine = ( d ) => d.fields.find( ( f ) => f.id === field.id ).options;
	const apply = ( edit ) => change( ( d ) => edit( d, mine( d ) ) );
	const focus = ( i ) => window.requestAnimationFrame( () => {
		const inputs = list.current.querySelectorAll( '.of-option__label' );
		inputs[ i ] && inputs[ i ].focus();
	} );
	const add = ( at ) => {
		apply( ( d, now ) => {
			const next = now.slice();
			const n = now.length + 1;
			next.splice( at, 0, { value: unique( now, 'option_' + n ), label: sprintf( __( 'Option %d', 'openforms' ), n ), when: null } );
			return inDoc( d, next );
		} );
		focus( at );
	};
	const move = ( i, to ) => {
		set( moveItem( options, i, to ) );
		speak( sprintf( __( '%1$s is now in position %2$d of %3$d', 'openforms' ), options[ i ].label, to + 1, options.length ) );
	};
	const rename = ( i, label ) => apply( ( d, now ) => {
		const old = now[ i ];
		let next = inDoc( d, now.map( ( o, n ) => ( n === i ? { ...o, label } : o ) ) );
		// A value the panel made up follows the label, but only while the form was never published.
		if ( ! published && /^option(_\d+)?$/.test( old.value ) && value( label ) && ! /^option_\d+$/.test( value( label ) ) ) {
			next = renameOption( next, field.key, old.value, unique( now, value( label ), i ) );
		}
		return next;
	} );
	const checkValue = ( i ) => ( typed ) => {
		if ( ! typed.trim() ) {
			return __( 'The saved value cannot be empty.', 'openforms' );
		}
		return options.some( ( o, n ) => n !== i && o.value === typed.trim() ) ? __( 'Another choice already saves this value.', 'openforms' ) : '';
	};

	// Removing a choice that something compares with is asked about first.
	const [ doomed, setDoomed ] = useState( null );
	const replace = ( next, after ) => {
		const gone = mine( latest.current ).map( ( o ) => o.value ).filter( ( v ) => ! next.some( ( o ) => o.value === v ) );
		const uses = gone.length ? usesOfOptions( latest.current, field, gone ) : [];
		if ( uses.length ) {
			setDoomed( { next, uses, after } );
			return false;
		}
		set( next );
		after && after();
		return true;
	};
	const listed = () => options.map( ( o ) => o.label ).join( '\n' );
	const typedList = bulk !== null && bulk !== listed();
	const useList = () => replace( fromList( options, bulk ), () => {
		setBulk( null );
		setPending( null );
	} );
	const run = useRef();
	run.current = useList;
	useLeaveWarning( typedList );
	useEffect( () => {
		setPending( typedList ? { apply: () => run.current() } : null );
	}, [ typedList ] );
	useEffect( () => () => setPending( null ), [] );

	const question = doomed && (
		<Confirm title={ sprintf( __( 'Remove choices of “%s”?', 'openforms' ), fieldLabel( field ) ) } action={ __( 'Remove anyway', 'openforms' ) } onClose={ () => setDoomed( null ) } onConfirm={ () => {
			set( doomed.next );
			doomed.after && doomed.after();
			setDoomed( null );
		} }>
			<p>{ __( 'Other parts of the form compare the answer with what you are removing and will stop working:', 'openforms' ) }</p>
			<ul className="of-reasons">{ doomed.uses.map( ( u ) => <li key={ u }>{ u }</li> ) }</ul>
		</Confirm>
	);

	// Folded away until somebody wants them; a condition is never hidden.
	const [ wanted, setWanted ] = useState( false );
	const details = wanted || options.some( ( o ) => o.when );

	if ( bulk !== null ) {
		return (
			<div className="of-stack">
				<Area label={ __( 'Choices, one per line', 'openforms' ) } rows={ 8 } value={ bulk } onChange={ setBulk } />
				<div className="of-row">
					<Button kind="primary" small onClick={ useList }>{ __( 'Use this list', 'openforms' ) }</Button>
					<Button small onClick={ () => {
						setPending( null );
						setBulk( null );
					} }>{ __( 'Cancel', 'openforms' ) }</Button>
				</div>
				{ question }
			</div>
		);
	}

	return (
		<fieldset className="of-options">
			<legend>{ __( 'Choices', 'openforms' ) }</legend>
			<ul ref={ list }>
				{ options.map( ( o, i ) => (
					<li key={ i }>
						<div className="of-option">
							<Draft className="of-input of-option__label" saved={ o.label } aria-label={ sprintf( __( 'Choice %d', 'openforms' ), i + 1 ) } onCommit={ ( label ) => rename( i, label ) } onEnter={ () => add( i + 1 ) } />
							<Button small kind="ghost" icon="up" aria-disabled={ i === 0 } onClick={ () => i > 0 && move( i, i - 1 ) } aria-label={ sprintf( __( 'Move choice %d up', 'openforms' ), i + 1 ) } />
							<Button small kind="ghost" icon="down" aria-disabled={ i === options.length - 1 } onClick={ () => i < options.length - 1 && move( i, i + 1 ) } aria-label={ sprintf( __( 'Move choice %d down', 'openforms' ), i + 1 ) } />
							<Button small kind="ghost" icon="close" disabled={ options.length < 2 } onClick={ () => replace( options.filter( ( x, n ) => n !== i ) ) } aria-label={ sprintf( __( 'Remove choice %d', 'openforms' ), i + 1 ) } />
						</div>
						{ details && <div className="of-option__more" role="group" aria-label={ sprintf( __( 'Saved value and condition of “%s”', 'openforms' ), o.label ) }>
							<div className="of-stack">
								<label className="of-field">
									<span>{ __( 'Saved value', 'openforms' ) }</span>
									<Draft saved={ o.value } check={ checkValue( i ) } onCommit={ ( typed ) => apply( ( d, now ) => renameOption( d, field.key, now[ i ].value, typed.trim() ) ) } />
								</label>
								<div>
									<p className="of-field__help">{ o.when ? __( 'Offer this choice only when', 'openforms' ) : __( 'This choice is always offered.', 'openforms' ) }</p>
									{ o.when ? (
										<Group group={ o.when } fields={ doc.fields } exclude={ field.key } onChange={ ( when ) => set( options.map( ( x, n ) => ( n === i ? { ...x, when } : x ) ), field.id + 'when' + i ) } onRemove={ () => set( options.map( ( x, n ) => ( n === i ? { ...x, when: null } : x ) ) ) } />
									) : (
										<Button small icon="plus" onClick={ () => set( options.map( ( x, n ) => ( n === i ? { ...x, when: { match: 'all', rules: [ { field: '', part: '', op: 'is', value: '' } ] } } : x ) ) ) }>{ __( 'Add a condition', 'openforms' ) }</Button>
									) }
								</div>
							</div>
						</div> }
					</li>
				) ) }
			</ul>
			<Switch label={ __( 'Saved values and conditions', 'openforms' ) } checked={ details } disabled={ options.some( ( o ) => o.when ) } onChange={ setWanted } />
			<div className="of-row">
				<Button small icon="plus" onClick={ () => add( options.length ) }>{ __( 'Add a choice', 'openforms' ) }</Button>
				<Button small kind="ghost" onClick={ () => setBulk( options.map( ( o ) => o.label ).join( '\n' ) ) }>{ __( 'Paste a list', 'openforms' ) }</Button>
			</div>
			{ question }
		</fieldset>
	);
}
