// A formula: fields and functions are picked, mistakes are said in words, and it is tried at once.
import { h, Fragment, useState, useEffect, useRef, __, sprintf } from '../wp';
import { post } from '../api';
import { Field, Text, Select, Button, Notice } from '../ui';
import { Drop } from '../ui/popover';
import { fieldType, fieldLabel } from './model';
import { flat, inside, isGroup } from './inside';

const FUNCTIONS = () => [
	[ __( 'Decide', 'liberonda-forms' ), [
		[ 'if', 'if( {a} > 10, 5, 0 )', __( 'One value when the condition is true, another when it is not.', 'liberonda-forms' ) ],
	] ],
	[ __( 'Add up and compare', 'liberonda-forms' ), [
		[ 'sum', 'sum( {a}, {b} )', __( 'All of them added together.', 'liberonda-forms' ) ],
		[ 'min', 'min( {a}, 100 )', __( 'The smallest.', 'liberonda-forms' ) ],
		[ 'max', 'max( {a}, 0 )', __( 'The largest.', 'liberonda-forms' ) ],
		[ 'avg', 'avg( {a}, {b} )', __( 'The average of those that are filled in.', 'liberonda-forms' ) ],
		[ 'count', 'count( {a} )', __( 'How many answers, choices or rows there are.', 'liberonda-forms' ) ],
	] ],
	[ __( 'Round', 'liberonda-forms' ), [
		[ 'round', 'round( {a}, 2 )', __( 'To this many decimals.', 'liberonda-forms' ) ],
		[ 'floor', 'floor( {a} )', __( 'Down to a whole number.', 'liberonda-forms' ) ],
		[ 'ceil', 'ceil( {a} )', __( 'Up to a whole number.', 'liberonda-forms' ) ],
		[ 'abs', 'abs( {a} )', __( 'Without its minus sign.', 'liberonda-forms' ) ],
	] ],
	[ __( 'Dates and texts', 'liberonda-forms' ), [
		[ 'days_between', 'days_between( {a}, {b} )', __( 'Days from the first date to the second.', 'liberonda-forms' ) ],
		[ 'age', 'age( {a} )', __( 'Whole years since a date.', 'liberonda-forms' ) ],
		[ 'today', 'today()', __( 'The date of today, where the site is.', 'liberonda-forms' ) ],
		[ 'year', 'year( {a} )', __( 'The year of a date.', 'liberonda-forms' ) ],
		[ 'month', 'month( {a} )', __( 'The month of a date, from 1 to 12.', 'liberonda-forms' ) ],
		[ 'day', 'day( {a} )', __( 'The day of the month.', 'liberonda-forms' ) ],
		[ 'weekday', 'weekday( {a} )', __( 'The day of the week, from 1 for Monday to 7.', 'liberonda-forms' ) ],
		[ 'len', 'len( {a} )', __( 'Letters in a text.', 'liberonda-forms' ) ],
	] ],
];
const SIGNS = [ '+', '-', '*', '/', '(', ')' ];
const USED = /\{\s*([a-z0-9_]+)\s*(?:\.\s*([a-z0-9_]+)\s*)?\}/g;

const usable = ( f ) => fieldType( f.type ).is_input && ! [ 'password', 'file', 'signature', 'serial', 'privacy', 'terms', 'payment' ].includes( f.type );

// A box to try an answer in, of the kind of the field.
function Sample( { field, value, onChange } ) {
	const label = fieldLabel( field );
	const options = ( field.options || [] ).map( ( o ) => ( { value: o.value, label: o.label || o.value } ) );
	if ( options.length ) {
		return <Select inline label={ label } value={ Array.isArray( value ) ? value[ 0 ] || '' : value } onChange={ ( v ) => onChange( [ 'checkboxes', 'multiselect' ].includes( field.type ) ? ( v ? [ v ] : [] ) : v ) } options={ [ { value: '', label: __( 'No answer', 'liberonda-forms' ) }, ...options ] } />;
	}
	if ( [ 'toggle', 'yesno' ].includes( field.type ) || ( field.type === 'product' && field.sold === 'once' ) ) {
		return <Select inline label={ label } value={ value } onChange={ onChange } options={ [ { value: '0', label: __( 'No', 'liberonda-forms' ) }, { value: '1', label: __( 'Yes', 'liberonda-forms' ) } ] } />;
	}
	const parts = Object.entries( fieldType( field.type ).parts || {} );
	if ( parts.length ) {
		return parts.map( ( [ part, name ] ) => <Text key={ part } inline label={ `${ label }: ${ name }` } type={ field.type === 'daterange' ? 'date' : 'text' } value={ ( value || {} )[ part ] || '' } onChange={ ( v ) => onChange( { ...( value || {} ), [ part ]: v } ) } /> );
	}
	return <Text inline label={ label } type={ { date: 'date', time: 'time' }[ field.type ] || 'text' } value={ value } onChange={ onChange } />;
}

// Two rows to try, with the answers the formula reads; or only how many there are.
function SampleRows( { field, parts, value, onChange } ) {
	const fields = inside( field ).filter( ( f ) => parts.includes( f.key ) );
	if ( ! fields.length ) {
		return <Text inline inputMode="numeric" label={ sprintf( __( '%s (how many)', 'liberonda-forms' ), fieldLabel( field ) ) } value={ Array.isArray( value ) ? '' : value } onChange={ ( v ) => onChange( v.replace( /\D/g, '' ).slice( 0, 3 ) ) } />;
	}
	const rows = Array.isArray( value ) ? value : [ {}, {} ];
	return [ 0, 1 ].map( ( n ) => (
		<div key={ n } className="lbf-a-formula__rows" role="group" aria-label={ `${ fieldLabel( field ) } ${ n + 1 }` }>
			<small aria-hidden="true">{ fieldLabel( field ) } { n + 1 }</small>
			{ fields.map( ( f ) => <Sample key={ f.id } field={ f } value={ rows[ n ][ f.key ] ?? '' } onChange={ ( v ) => onChange( rows.map( ( r, i ) => ( i === n ? { ...r, [ f.key ]: v } : r ) ) ) } /> ) }
		</div>
	) );
}

export function FormulaEditor( { item, value = '', field, fields, onChange } ) {
	const ref = useRef();
	const text = String( value || '' );
	const [ samples, setSamples ] = useState( {} );
	const [ found, setFound ] = useState( null );
	const others = fields.filter( ( f ) => f.id !== field.id && usable( f ) );
	const uses = [ ...text.matchAll( USED ) ];
	const names = [ ...new Set( uses.map( ( m ) => m[ 1 ] ) ) ];
	const partsOf = ( f ) => uses.filter( ( m ) => m[ 1 ] === f.key && m[ 2 ] ).map( ( m ) => m[ 2 ] );
	const used = others.filter( ( f ) => names.includes( f.key ) );

	const insert = ( what ) => {
		const el = ref.current;
		const from = el.selectionStart ?? text.length;
		const to = el.selectionEnd ?? text.length;
		const space = from && ! /[\s({]$/.test( text.slice( 0, from ) ) ? ' ' : '';
		onChange( text.slice( 0, from ) + space + what + text.slice( to ) );
		// The first field of an example is what will be replaced next.
		const mark = what.search( /\{[ab]\}/ );
		window.requestAnimationFrame( () => {
			el.focus();
			const at = from + space.length;
			el.setSelectionRange( at + ( mark < 0 ? what.length : mark ), at + ( mark < 0 ? what.length : mark + 3 ) );
		} );
	};

	const signature = JSON.stringify( [ text, samples, flat( fields ).map( ( f ) => [ f.key, f.type, f.formula, f.price, f.amount, f.options ] ), field.format, field.decimals, field.currency, field.prefix, field.suffix ] );
	useEffect( () => {
		if ( ! text.trim() ) {
			setFound( null );
			return undefined;
		}
		let gone = false;
		const wait = setTimeout( () => {
			post( '/formula', { fields: fields.map( ( f ) => ( f.id === field.id ? { ...field, formula: text } : f ) ), key: field.key, values: samples } ).then(
				( answer ) => ! gone && setFound( answer ),
				() => ! gone && setFound( null )
			);
		}, 350 );
		return () => {
			gone = true;
			clearTimeout( wait );
		};
	}, [ signature ] );

	const error = text.trim() && found ? found.error : '';
	return (
		<div className="lbf-a-formula">
			<Field label={ item.label } help={ item.help } error={ error }>
				{ ( p ) => <textarea ref={ ref } className="lbf-a-input lbf-a-formula__text" dir="ltr" spellCheck="false" rows={ 4 } placeholder="{price} * {quantity}" value={ text } onChange={ ( e ) => onChange( e.target.value ) } { ...p } /> }
			</Field>
			{ error && found.at >= 0 && (
				<p className="lbf-a-formula__where" dir="ltr" aria-hidden="true"><code>{ text.slice( Math.max( 0, found.at - 18 ), found.at ) }<mark>{ text.slice( found.at, found.at + 1 ) || '\u00a0' }</mark>{ text.slice( found.at + 1, found.at + 14 ) }</code></p>
			) }
			<div className="lbf-a-formula__tools">
				{ SIGNS.map( ( sign ) => <button key={ sign } type="button" className="lbf-a-formula__sign" onClick={ () => insert( sign ) }>{ sign }</button> ) }
				<Drop label={ __( 'Functions', 'liberonda-forms' ) } width={ 340 } button={ ( p ) => <Button small { ...p }>{ __( 'Functions', 'liberonda-forms' ) }</Button> }>
					{ ( close ) => (
						<div className="lbf-a-formula__help">
							{ FUNCTIONS().map( ( [ group, list ] ) => (
								<Fragment key={ group }>
									<h4>{ group }</h4>
									{ list.map( ( [ name, example, about ] ) => (
										<button key={ name } type="button" onClick={ () => {
											close();
											insert( example );
										} }><code dir="ltr">{ example }</code><span>{ about }</span></button>
									) ) }
								</Fragment>
							) ) }
							<p>{ __( 'Compare with =, !=, <, <=, > and >=, and join conditions with and, or, not. Dividing by zero gives 0, and an empty answer counts as 0.', 'liberonda-forms' ) }</p>
						</div>
					) }
				</Drop>
			</div>
			<div className="lbf-a-formula__fields" role="group" aria-label={ __( 'Fields to insert', 'liberonda-forms' ) }>
				{ others.length ? others.map( ( f ) => (
					<button key={ f.id } type="button" className="lbf-a-formula__chip" title={ sprintf( __( 'Insert “%s”', 'liberonda-forms' ), fieldLabel( f ) ) } onClick={ () => insert( `{${ f.key }}` ) }>+ { isGroup( f ) ? sprintf( __( '%s (how many)', 'liberonda-forms' ), fieldLabel( f ) ) : fieldLabel( f ) }</button>
				) ).concat( others.flatMap( ( f ) => inside( f ).filter( usable ).map( ( x ) => (
					<button key={ x.id } type="button" className="lbf-a-formula__chip" title={ sprintf( __( 'Insert the sum of “%s”', 'liberonda-forms' ), fieldLabel( x ) ) } onClick={ () => insert( `sum({${ f.key }.${ x.key }})` ) }>+ { `${ fieldLabel( f ) }: ${ fieldLabel( x ) }` }</button>
				) ) ) ) : <p className="lbf-a-field__help">{ __( 'Add fields to the form, and they show here to be used in the formula.', 'liberonda-forms' ) }</p> }
			</div>
			{ found && ! error && ( found.issues || [] ).map( ( text2 ) => <Notice key={ text2 } tone="warn">{ text2 }</Notice> ) }
			{ text.trim() && (
				<div className="lbf-a-formula__try">
					<strong>{ __( 'Try it', 'liberonda-forms' ) }</strong>
					{ used.map( ( f ) => {
						const props = { key: f.id, field: f, value: samples[ f.key ] ?? '', onChange: ( v ) => setSamples( ( now ) => ( { ...now, [ f.key ]: v } ) ) };
						return isGroup( f ) ? <SampleRows { ...props } parts={ partsOf( f ) } /> : <Sample { ...props } />;
					} ) }
					<p className="lbf-a-formula__result" aria-live="polite"><span>{ __( 'Result', 'liberonda-forms' ) }</span><output>{ found && ! error ? found.shown || '\u2013' : '\u2013' }</output></p>
				</div>
			) }
		</div>
	);
}
