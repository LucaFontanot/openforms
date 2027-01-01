import { h, useState, useEffect, useRef, __, sprintf, speak } from '../wp';
import { Button, Icon, Area, Confirm, Text, cx } from '../ui';
import { Drop } from '../ui/popover';
import { IconPicker } from '../ui/icon-picker';
import { chooseImage, useImage } from '../ui/media';
import { useLeaveWarning } from '../hooks';
import { setPending } from './pending';
import { moveItem, fieldLabel } from './model';
import { renameOption, usesOfOptions } from './rename';
import { Group } from './conditions';
import { Draft, Grip, useSort } from './option-rows';
import { fromList, relabel, unique, value as valueOf } from './options-edit';
import { readyLists } from './ready-lists';
import { flat, editField, scope, groupOf } from './inside';
import { OptionPlaces, placeOf, withoutGone } from './limits/places';

// Only what is there is kept.
const clean = ( option ) => Object.fromEntries( Object.entries( option ).filter( ( [ k, v ] ) => ! ( [ 'icon', 'image', 'description', 'amount' ].includes( k ) && ! v ) ) );

function Picture( { value, label, onChange } ) {
	const image = useImage( value );
	return (
		<div className="of-line">
			<span className="of-line__name">{ __( 'Picture', 'openforms' ) }</span>
			<span className="of-row">
				{ image && image.url && <img className="of-option__image" src={ image.url } alt="" /> }
				<Button small icon="image" onClick={ () => chooseImage( onChange, label ) }>{ value ? __( 'Change', 'openforms' ) : __( 'Choose', 'openforms' ) }</Button>
				{ value ? <Button small kind="ghost" icon="close" onClick={ () => onChange( 0 ) } aria-label={ __( 'Remove the picture', 'openforms' ) } /> : null }
			</span>
		</div>
	);
}

export function Options( { doc, change, field, published } ) {
	const options = field.options || [];
	const [ bulk, setBulk ] = useState( null );
	const list = useRef();
	const latest = useRef( doc );
	latest.current = doc;
	const inDoc = ( d, next ) => withoutGone( { ...d, fields: editField( d.fields, field.id, ( f ) => ( { ...f, options: next } ) ) }, field.key, next );
	const set = ( next, tag ) => change( inDoc( latest.current, next ), tag );
	const mine = ( d ) => flat( d.fields ).find( ( f ) => f.id === field.id ).options;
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
		window.requestAnimationFrame( () => list.current && list.current.querySelectorAll( '.of-grip' )[ to ].focus() );
		speak( sprintf( __( '%1$s is now in position %2$d of %3$d', 'openforms' ), options[ i ].label, to + 1, options.length ) );
	};
	const sort = useSort( list, move );
	const rename = ( i, label ) => apply( ( d ) => relabel( d, field.id, i, label, published ) );
	const patch = ( i, extra, tag ) => set( options.map( ( o, n ) => ( n === i ? clean( { ...o, ...extra } ) : o ) ), tag );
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

	const [ opened, setOpened ] = useState( null );
	// A list nobody has touched is replaced; one somebody wrote is added to.
	const fill = ( items ) => {
		const fresh = options.every( ( o ) => /^option_\d+$/.test( o.value ) && ! o.when );
		const next = fresh ? [] : options.slice();
		items.forEach( ( it ) => {
			const label = it.label || it;
			if ( ! next.some( ( o ) => o.label === label ) ) {
				next.push( { value: unique( next, it.value || valueOf( label ) ), label, when: null } );
			}
		} );
		replace( next );
	};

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
					<li key={ i } className={ cx( opened === i && 'is-open', sort.mark( i ) ) }>
						<div className="of-option">
							<Grip index={ i } total={ options.length } sort={ sort } onMove={ move } name={ sprintf( __( 'Move choice %d', 'openforms' ), i + 1 ) } />
							<Draft className="of-option__label" saved={ o.label } aria-label={ sprintf( __( 'Choice %d', 'openforms' ), i + 1 ) } onCommit={ ( label ) => rename( i, label ) } onEnter={ () => add( i + 1 ) } />
							<IconPicker small value={ o.icon || '' } label={ sprintf( __( 'Icon of choice %d', 'openforms' ), i + 1 ) } onChange={ ( icon ) => patch( i, { icon } ) } />
							<button type="button" className={ cx( 'of-icobtn of-option__open', ( o.when || o.description || o.amount || o.image || placeOf( doc, field.key, o.value ) !== '' ) && 'has-more' ) } aria-expanded={ opened === i } aria-label={ sprintf( __( 'Details of choice %d', 'openforms' ), i + 1 ) } title={ o.when ? __( 'Details. Offered only in some cases.', 'openforms' ) : __( 'Details', 'openforms' ) } onClick={ () => setOpened( opened === i ? null : i ) }><Icon name={ o.when ? 'logic' : 'chevron' } size={ 14 } /></button>
							<button type="button" className="of-icobtn" disabled={ options.length < 2 } onClick={ () => replace( options.filter( ( x, n ) => n !== i ), () => setOpened( null ) ) } aria-label={ sprintf( __( 'Remove choice %d', 'openforms' ), i + 1 ) } title={ __( 'Remove', 'openforms' ) }><Icon name="close" size={ 14 } /></button>
						</div>
						{ opened === i && <div className="of-option__more" role="group" aria-label={ sprintf( __( 'Details of “%s”', 'openforms' ), o.label ) }>
							<Text label={ __( 'Description', 'openforms' ) } value={ o.description || '' } onChange={ ( description ) => patch( i, { description }, field.id + 'optd' + i ) } />
							<Picture value={ o.image } label={ o.label } onChange={ ( image ) => patch( i, { image } ) } />
							<Text label={ __( 'Amount for calculations and prices', 'openforms' ) } inputMode="decimal" dir="ltr" placeholder="0" error={ o.amount && ! /^-?\d{1,12}(\.\d{1,6})?$/.test( o.amount ) ? __( 'Write a number with a point, such as 12.50.', 'openforms' ) : '' } value={ o.amount || '' } onChange={ ( amount ) => patch( i, { amount: amount.trim() }, field.id + 'opta' + i ) } />
							{ ! groupOf( doc.fields, field.id ) && <OptionPlaces doc={ doc } change={ change } field={ field } value={ o.value } /> }
							<label className="of-field">
								<span>{ __( 'Saved value', 'openforms' ) }</span>
								<Draft saved={ o.value } check={ checkValue( i ) } onCommit={ ( typed ) => apply( ( d, now ) => renameOption( d, field.key, now[ i ].value, typed.trim() ) ) } />
							</label>
							<div>
								<p className="of-field__help">{ o.when ? __( 'Offer this choice only when', 'openforms' ) : __( 'This choice is always offered.', 'openforms' ) }</p>
								{ o.when ? (
									<Group group={ o.when } fields={ scope( doc.fields, field ) } exclude={ field.key } onChange={ ( when ) => patch( i, { when }, field.id + 'when' + i ) } onRemove={ () => patch( i, { when: null } ) } />
								) : (
									<Button small icon="logic" onClick={ () => patch( i, { when: { match: 'all', rules: [ { field: '', part: '', op: 'is', value: '' } ] } } ) }>{ __( 'Add a condition', 'openforms' ) }</Button>
								) }
							</div>
						</div> }
					</li>
				) ) }
			</ul>
			<div className="of-options__do">
				<Button small icon="plus" onClick={ () => add( options.length ) }>{ __( 'Add a choice', 'openforms' ) }</Button>
				<Button small kind="ghost" icon="paste" onClick={ () => setBulk( listed() ) }>{ __( 'Paste a list', 'openforms' ) }</Button>
				<Drop label={ __( 'Ready lists', 'openforms' ) } width={ 300 } button={ ( p ) => <Button small kind="ghost" icon="wand" { ...p }>{ __( 'Ready lists', 'openforms' ) }</Button> }>
					{ ( close ) => (
						<ul className="of-ready">{ readyLists().filter( ( l ) => l.items.length ).map( ( l ) => <li key={ l.id }><button type="button" onClick={ () => {
							close();
							fill( l.items );
						} }><b>{ l.name }</b><small>{ l.items.slice( 0, 4 ).map( ( x ) => x.label || x ).join( ', ' ) }{ l.items.length > 4 ? '…' : '' }</small></button></li> ) }</ul>
					) }
				</Drop>
			</div>
			{ question }
		</fieldset>
	);
}
