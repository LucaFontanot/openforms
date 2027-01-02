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
		<div className="lbf-a-line">
			<span className="lbf-a-line__name">{ __( 'Picture', 'liberonda-forms' ) }</span>
			<span className="lbf-a-row">
				{ image && image.url && <img className="lbf-a-option__image" src={ image.url } alt="" /> }
				<Button small icon="image" onClick={ () => chooseImage( onChange, label ) }>{ value ? __( 'Change', 'liberonda-forms' ) : __( 'Choose', 'liberonda-forms' ) }</Button>
				{ value ? <Button small kind="ghost" icon="close" onClick={ () => onChange( 0 ) } aria-label={ __( 'Remove the picture', 'liberonda-forms' ) } /> : null }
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
		const inputs = list.current.querySelectorAll( '.lbf-a-option__label' );
		inputs[ i ] && inputs[ i ].focus();
	} );
	const add = ( at ) => {
		apply( ( d, now ) => {
			const next = now.slice();
			const n = now.length + 1;
			next.splice( at, 0, { value: unique( now, 'option_' + n ), label: sprintf( __( 'Option %d', 'liberonda-forms' ), n ), when: null } );
			return inDoc( d, next );
		} );
		focus( at );
	};
	const move = ( i, to ) => {
		set( moveItem( options, i, to ) );
		window.requestAnimationFrame( () => list.current && list.current.querySelectorAll( '.lbf-a-grip' )[ to ].focus() );
		speak( sprintf( __( '%1$s is now in position %2$d of %3$d', 'liberonda-forms' ), options[ i ].label, to + 1, options.length ) );
	};
	const sort = useSort( list, move );
	const rename = ( i, label ) => apply( ( d ) => relabel( d, field.id, i, label, published ) );
	const patch = ( i, extra, tag ) => set( options.map( ( o, n ) => ( n === i ? clean( { ...o, ...extra } ) : o ) ), tag );
	const checkValue = ( i ) => ( typed ) => {
		if ( ! typed.trim() ) {
			return __( 'The saved value cannot be empty.', 'liberonda-forms' );
		}
		return options.some( ( o, n ) => n !== i && o.value === typed.trim() ) ? __( 'Another choice already saves this value.', 'liberonda-forms' ) : '';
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
		<Confirm title={ sprintf( __( 'Remove choices of “%s”?', 'liberonda-forms' ), fieldLabel( field ) ) } action={ __( 'Remove anyway', 'liberonda-forms' ) } onClose={ () => setDoomed( null ) } onConfirm={ () => {
			set( doomed.next );
			doomed.after && doomed.after();
			setDoomed( null );
		} }>
			<p>{ __( 'Other parts of the form compare the answer with what you are removing and will stop working:', 'liberonda-forms' ) }</p>
			<ul className="lbf-a-reasons">{ doomed.uses.map( ( u ) => <li key={ u }>{ u }</li> ) }</ul>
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
			<div className="lbf-a-stack">
				<Area label={ __( 'Choices, one per line', 'liberonda-forms' ) } rows={ 8 } value={ bulk } onChange={ setBulk } />
				<div className="lbf-a-row">
					<Button kind="primary" small onClick={ useList }>{ __( 'Use this list', 'liberonda-forms' ) }</Button>
					<Button small onClick={ () => {
						setPending( null );
						setBulk( null );
					} }>{ __( 'Cancel', 'liberonda-forms' ) }</Button>
				</div>
				{ question }
			</div>
		);
	}

	return (
		<fieldset className="lbf-a-options">
			<legend>{ __( 'Choices', 'liberonda-forms' ) }</legend>
			<ul ref={ list }>
				{ options.map( ( o, i ) => (
					<li key={ i } className={ cx( opened === i && 'is-open', sort.mark( i ) ) }>
						<div className="lbf-a-option">
							<Grip index={ i } total={ options.length } sort={ sort } onMove={ move } name={ sprintf( __( 'Move choice %d', 'liberonda-forms' ), i + 1 ) } />
							<Draft className="lbf-a-option__label" saved={ o.label } aria-label={ sprintf( __( 'Choice %d', 'liberonda-forms' ), i + 1 ) } onCommit={ ( label ) => rename( i, label ) } onEnter={ () => add( i + 1 ) } />
							<IconPicker small value={ o.icon || '' } label={ sprintf( __( 'Icon of choice %d', 'liberonda-forms' ), i + 1 ) } onChange={ ( icon ) => patch( i, { icon } ) } />
							<button type="button" className={ cx( 'lbf-a-icobtn lbf-a-option__open', ( o.when || o.description || o.amount || o.image || placeOf( doc, field.key, o.value ) !== '' ) && 'has-more' ) } aria-expanded={ opened === i } aria-label={ sprintf( __( 'Details of choice %d', 'liberonda-forms' ), i + 1 ) } title={ o.when ? __( 'Details. Offered only in some cases.', 'liberonda-forms' ) : __( 'Details', 'liberonda-forms' ) } onClick={ () => setOpened( opened === i ? null : i ) }><Icon name={ o.when ? 'logic' : 'chevron' } size={ 14 } /></button>
							<button type="button" className="lbf-a-icobtn" disabled={ options.length < 2 } onClick={ () => replace( options.filter( ( x, n ) => n !== i ), () => setOpened( null ) ) } aria-label={ sprintf( __( 'Remove choice %d', 'liberonda-forms' ), i + 1 ) } title={ __( 'Remove', 'liberonda-forms' ) }><Icon name="close" size={ 14 } /></button>
						</div>
						{ opened === i && <div className="lbf-a-option__more" role="group" aria-label={ sprintf( __( 'Details of “%s”', 'liberonda-forms' ), o.label ) }>
							<Text label={ __( 'Description', 'liberonda-forms' ) } value={ o.description || '' } onChange={ ( description ) => patch( i, { description }, field.id + 'optd' + i ) } />
							<Picture value={ o.image } label={ o.label } onChange={ ( image ) => patch( i, { image } ) } />
							<Text label={ __( 'Amount for calculations and prices', 'liberonda-forms' ) } inputMode="decimal" dir="ltr" placeholder="0" error={ o.amount && ! /^-?\d{1,12}(\.\d{1,6})?$/.test( o.amount ) ? __( 'Write a number with a point, such as 12.50.', 'liberonda-forms' ) : '' } value={ o.amount || '' } onChange={ ( amount ) => patch( i, { amount: amount.trim() }, field.id + 'opta' + i ) } />
							{ ! groupOf( doc.fields, field.id ) && <OptionPlaces doc={ doc } change={ change } field={ field } value={ o.value } /> }
							<label className="lbf-a-field">
								<span>{ __( 'Saved value', 'liberonda-forms' ) }</span>
								<Draft saved={ o.value } check={ checkValue( i ) } onCommit={ ( typed ) => apply( ( d, now ) => renameOption( d, field.key, now[ i ].value, typed.trim() ) ) } />
							</label>
							<div>
								<p className="lbf-a-field__help">{ o.when ? __( 'Offer this choice only when', 'liberonda-forms' ) : __( 'This choice is always offered.', 'liberonda-forms' ) }</p>
								{ o.when ? (
									<Group group={ o.when } fields={ scope( doc.fields, field ) } exclude={ field.key } onChange={ ( when ) => patch( i, { when }, field.id + 'when' + i ) } onRemove={ () => patch( i, { when: null } ) } />
								) : (
									<Button small icon="logic" onClick={ () => patch( i, { when: { match: 'all', rules: [ { field: '', part: '', op: 'is', value: '' } ] } } ) }>{ __( 'Add a condition', 'liberonda-forms' ) }</Button>
								) }
							</div>
						</div> }
					</li>
				) ) }
			</ul>
			<div className="lbf-a-options__do">
				<Button small icon="plus" onClick={ () => add( options.length ) }>{ __( 'Add a choice', 'liberonda-forms' ) }</Button>
				<Button small kind="ghost" icon="paste" onClick={ () => setBulk( listed() ) }>{ __( 'Paste a list', 'liberonda-forms' ) }</Button>
				<Drop label={ __( 'Ready lists', 'liberonda-forms' ) } width={ 300 } button={ ( p ) => <Button small kind="ghost" icon="wand" { ...p }>{ __( 'Ready lists', 'liberonda-forms' ) }</Button> }>
					{ ( close ) => (
						<ul className="lbf-a-ready">{ readyLists().filter( ( l ) => l.items.length ).map( ( l ) => <li key={ l.id }><button type="button" onClick={ () => {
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
