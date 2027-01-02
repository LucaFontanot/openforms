// The values a feed sends: one row for each value of the service, filled with answers or text.
import { h, useState, useEffect, useRef, __, sprintf } from '../wp';
import { post } from '../api';
import { errorText } from '../hooks';
import { Select, Switch, Field, Text, Button, Notice, Check } from '../ui';
import { TagText } from './tags';
import { fieldType, fieldLabel } from './model';

// What a value most likely takes from this form.
export function guess( what, fields ) {
	const first = ( ...types ) => fields.find( ( f ) => types.includes( f.type ) );
	const tag = ( f, part ) => ( f ? `{field:${ f.key }${ part ? '.' + part : '' }}` : '' );
	const name = first( 'name' );
	const has = ( part ) => name && ( fieldType( 'name' ).parts || {} )[ part ];
	switch ( what ) {
		case 'first': return has( 'first' ) ? tag( name, 'first' ) : tag( name );
		case 'last': return has( 'last' ) ? tag( name, 'last' ) : '';
		case 'company': return tag( fields.find( ( f ) => f.type === 'text' && /compan|organi[sz]|firm|aziend|societ|entrepris|empresa/i.test( f.label + f.key ) ) );
		case 'message': return tag( first( 'textarea', 'richtext' ) );
		default: return tag( first( what ) );
	}
}

export function startValues( action, fields ) {
	return Object.fromEntries( action.fields.map( ( f ) => [ f.name, f.default ?? ( f.guess ? guess( f.guess, fields ) : f.type === 'flag' ? false : f.type === 'many' ? [] : f.choices ? f.choices[ 0 ].value : '' ) ] ) );
}

const shown = ( when, values ) => ! when || Object.entries( when ).every( ( [ k, v ] ) => values[ k ] === v );

// A live list of the service. Asked again when what it depends on changes.
export function useChoices( service, source, needs, values ) {
	const [ state, setState ] = useState( { items: null, error: '' } );
	const used = Object.fromEntries( ( needs || [] ).map( ( n ) => [ n, values[ n ] || '' ] ) );
	const ready = !! source && Object.values( used ).every( Boolean );
	const key = service + source + JSON.stringify( used );
	const latest = useRef( key );
	const load = ( fresh ) => {
		latest.current = key;
		if ( ! ready ) {
			setState( { items: null, error: '', waiting: !! source } );
			return;
		}
		setState( ( s ) => ( { ...s, loading: true, error: '' } ) );
		post( `/integrations/${ service }/choices`, { source, values: used, fresh: !! fresh } ).then(
			( out ) => latest.current === key && setState( { items: out.items || [], error: '' } ),
			( e ) => latest.current === key && setState( { items: null, error: errorText( e ) } )
		);
	};
	useEffect( () => {
		load();
	}, [ key ] );
	return { ...state, reload: () => load( true ) };
}

const label = ( field ) => ( field.required ? field.label : sprintf( __( '%s (optional)', 'liberonda-forms' ), field.label ) );

const Reload = ( { list, name } ) => <Button small kind="ghost" busy={ list.loading } onClick={ list.reload }>{ __( 'Refresh', 'liberonda-forms' ) }<span className="screen-reader-text"> { name }</span></Button>;

function Value( { field, service, values, onChange, fields } ) {
	const list = useChoices( service, field.source, field.needs, values );
	const value = values[ field.name ];
	if ( field.type === 'flag' ) {
		return <Switch label={ field.label } help={ field.help } checked={ !! value } onChange={ onChange } />;
	}
	if ( field.choices ) {
		return <Select label={ field.label } help={ field.help } value={ value } options={ field.choices } onChange={ onChange } />;
	}
	const trouble = list.error && <Notice tone="warn">{ list.error }</Notice>;
	if ( field.type === 'pick' ) {
		const items = list.items || [];
		const gone = value && ! items.some( ( i ) => i.value === value );
		return (
			<div className="lbf-a-feedvalue">
				<div className="lbf-a-feedvalue__pick">
					<Select label={ label( field ) } help={ list.waiting ? __( 'Choose what is above first.', 'liberonda-forms' ) : field.help } value={ value || '' } disabled={ !! list.waiting } onChange={ onChange } options={ [
						{ value: '', label: list.loading ? __( 'Loading…', 'liberonda-forms' ) : __( 'Choose…', 'liberonda-forms' ) },
						...( gone ? [ { value, label: list.items ? sprintf( __( '%s (no longer there)', 'liberonda-forms' ), value ) : value } ] : [] ),
						...items,
					] } />
					{ ! list.waiting && <Reload list={ list } name={ field.label } /> }
				</div>
				{ trouble }
			</div>
		);
	}
	if ( field.type === 'many' ) {
		const on = Array.isArray( value ) ? value : [];
		const items = list.items || [];
		const all = [ ...items, ...on.filter( ( v ) => ! items.some( ( i ) => i.value === v ) ).map( ( v ) => ( { value: v, label: v } ) ) ];
		return (
			<fieldset className="lbf-a-feedvalue lbf-a-feedvalue--many">
				<legend>{ label( field ) }</legend>
				{ list.waiting && <p className="lbf-a-muted">{ __( 'Choose what is above first.', 'liberonda-forms' ) }</p> }
				{ list.items && ! all.length && <p className="lbf-a-muted">{ __( 'The service has none.', 'liberonda-forms' ) }</p> }
				<div className="lbf-a-feedvalue__list">{ all.map( ( i ) => <Check key={ i.value } label={ i.label } checked={ on.includes( i.value ) } onChange={ ( v ) => onChange( v ? [ ...on, i.value ] : on.filter( ( x ) => x !== i.value ) ) } /> ) }</div>
				{ trouble }
			</fieldset>
		);
	}
	const hints = ( list.items || [] ).slice( 0, 200 );
	return (
		<div className="lbf-a-feedvalue">
			{ field.plain ? <Text label={ label( field ) } help={ field.help } value={ value || '' } onChange={ onChange } /> : <TagText label={ label( field ) } help={ field.help } value={ value || '' } onChange={ onChange } fields={ fields } multiline={ field.type === 'area' } rows={ 5 } /> }
			{ hints.length > 0 && (
				<Select label={ sprintf( __( 'Already in the service: %s', 'liberonda-forms' ), field.label ) } value="" onChange={ ( v ) => v && onChange( field.type === 'tags' && value ? `${ value }, ${ v }` : v ) } options={ [ { value: '', label: __( 'Choose…', 'liberonda-forms' ) }, ...hints ] } />
			) }
			{ trouble }
		</div>
	);
}

// Seen as the head of a column, heard with the number of its row.
const row = ( text, n ) => <span>{ text }<span className="screen-reader-text"> { sprintf( __( 'row %d', 'liberonda-forms' ), n ) }</span></span>;

function More( { more, service, values, rows, onChange, fields } ) {
	const list = useChoices( service, more.source, more.needs, values );
	const items = list.items || [];
	// Whole answers, then their parts: a service often wants the first name alone.
	const answers = fields.filter( ( f ) => fieldType( f.type ).is_input && f.type !== 'password' ).flatMap( ( f ) => [
		{ tag: `{field:${ f.key }}`, label: fieldLabel( f ), names: [ f.key, fieldLabel( f ) ] },
		...Object.entries( fieldType( f.type ).parts || {} ).map( ( [ part, text ] ) => ( { tag: `{field:${ f.key }.${ part }}`, label: `${ fieldLabel( f ) }: ${ text }`, names: [ text, part, part + 'name' ].concat( { first: 'FNAME', last: 'LNAME' }[ part ] || [] ) } ) ),
	] );
	const set = ( i, patch ) => onChange( rows.map( ( r, n ) => ( n === i ? { ...r, ...patch } : r ) ) );
	const left = items.filter( ( i ) => ! rows.some( ( r ) => r.name === i.value ) );
	// Same name on both sides: nothing to think about.
	const flat = ( t ) => String( t ).toLowerCase().replace( /[^\p{L}\p{N}]/gu, '' );
	const match = () => onChange( [ ...rows, ...left.flatMap( ( i ) => {
		const a = answers.find( ( one ) => one.names.some( ( n ) => [ i.value, i.label ].some( ( m ) => flat( n ) === flat( m ) ) ) );
		return a ? [ { name: i.value, value: a.tag } ] : [];
	} ) ] );
	const lacking = left.filter( ( i ) => i.required );
	return (
		<div className="lbf-a-mapping">
			<div className="lbf-a-mapping__head">
				<h3>{ __( 'More fields', 'liberonda-forms' ) }</h3>
				{ more.source && ! list.waiting && <Reload list={ list } name={ __( 'the fields of the service', 'liberonda-forms' ) } /> }
			</div>
			{ more.help && <p className="lbf-a-muted">{ more.help }</p> }
			{ list.waiting && <p className="lbf-a-muted">{ __( 'Choose what is above first: the fields depend on it.', 'liberonda-forms' ) }</p> }
			{ list.error && <Notice tone="warn">{ list.error }</Notice> }
			{ lacking.length > 0 && <Notice tone="warn">{ sprintf( __( 'The service requires: %s.', 'liberonda-forms' ), lacking.map( ( i ) => i.label ).join( ', ' ) ) }</Notice> }
			{ rows.length > 0 && (
				<ul>
					{ rows.map( ( r, i ) => {
						const plain = answers.some( ( a ) => r.value === a.tag );
						const n = i + 1;
						return (
							<li key={ i }>
								{ more.source
									? <Select label={ row( __( 'Field of the service', 'liberonda-forms' ), n ) } value={ r.name } onChange={ ( v ) => set( i, { name: v } ) } options={ [ { value: '', label: __( 'Choose…', 'liberonda-forms' ) }, ...( r.name && ! items.some( ( x ) => x.value === r.name ) ? [ { value: r.name, label: r.name } ] : [] ), ...items.filter( ( x ) => x.value === r.name || left.includes( x ) ) ] } />
									: <Text label={ row( __( 'Name', 'liberonda-forms' ), n ) } value={ r.name } onChange={ ( v ) => set( i, { name: v } ) } /> }
								<div className="lbf-a-mapping__value">
									<Select label={ row( __( 'What it gets', 'liberonda-forms' ), n ) } value={ r.text || ( ! plain && r.value ) ? '=' : r.value } onChange={ ( v ) => set( i, v === '=' ? { text: true } : { value: v, text: false } ) } options={ [ { value: '', label: __( 'Choose an answer…', 'liberonda-forms' ) }, ...answers.map( ( a ) => ( { value: a.tag, label: a.label } ) ), { value: '=', label: __( 'Text of my own…', 'liberonda-forms' ) } ] } />
									{ ( r.text || ( ! plain && r.value ) ) && <TagText label={ sprintf( __( 'Text, row %d', 'liberonda-forms' ), n ) } value={ r.value } onChange={ ( v ) => set( i, { value: v } ) } fields={ fields } /> }
								</div>
								<Button kind="ghost" icon="trash" aria-label={ sprintf( __( 'Remove row %d', 'liberonda-forms' ), n ) } onClick={ () => onChange( rows.filter( ( x, at ) => at !== i ) ) } />
							</li>
						);
					} ) }
				</ul>
			) }
			<div className="lbf-a-mapping__foot">
				<Button small icon="plus" disabled={ !! more.source && ! left.length } onClick={ () => onChange( [ ...rows, { name: '', value: '' } ] ) }>{ __( 'Add a field', 'liberonda-forms' ) }</Button>
				{ left.length > 0 && <Button small onClick={ match }>{ __( 'Match fields with the same name', 'liberonda-forms' ) }</Button> }
			</div>
		</div>
	);
}

export function FeedValues( { service, action, feed, fields, onChange } ) {
	const values = feed.values || {};
	return (
		<div className="lbf-a-stack">
			{ action.fields.filter( ( f ) => shown( f.when, values ) ).map( ( f ) => (
				<Value key={ action.id + f.name } field={ f } service={ service } values={ values } fields={ fields } onChange={ ( v ) => onChange( { values: { ...values, [ f.name ]: v } }, f.name ) } />
			) ) }
			{ action.more && shown( action.more.when, values ) && <More key={ action.id } more={ action.more } service={ service } values={ values } rows={ feed.custom || [] } fields={ fields } onChange={ ( custom ) => onChange( { custom }, 'custom' ) } /> }
		</div>
	);
}
