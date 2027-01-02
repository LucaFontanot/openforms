// Correcting the answers of an entry. What is sent is canonical: points in numbers, ISO dates.
import { h, useState, useRef, __ } from '../wp';
import { patch } from '../api';
import { errorText, useLeaveWarning } from '../hooks';
import { Button, Text, Area, Select, Check, toast } from '../ui';
import { fieldType, plain } from '../editor/model';
import { RowInputs } from './entry-rows';

const SIMPLE = { text: 'text', email: 'email', phone: 'tel', url: 'url', username: 'text', mask: 'text', number: 'text', currency: 'text', date: 'date', time: 'time', slider: 'text', rating: 'text', scale: 'text', quantity: 'text', product: 'text', color: 'text' };
const LONG = [ 'textarea', 'richtext' ];
const PARTS = [ 'name', 'address', 'daterange', 'range' ];
const DIGITS = [ 'number', 'currency', 'slider', 'rating', 'scale', 'quantity', 'product' ];
const CHOICES = [ 'select', 'radio', 'multiselect', 'checkboxes' ];

const NONE = '__none__';

const editable = ( field ) => SIMPLE[ field.type ] || LONG.includes( field.type ) || PARTS.includes( field.type ) || field.type === 'yesno' || field.type === 'toggle' || ( [ 'file', 'signature' ].includes( field.type ) && !! field.files ) || ( CHOICES.includes( field.type ) && !! field.options ) || ( field.type === 'repeater' && !! field.inner );

const canonical = ( field, value ) => {
	if ( field.type === 'repeater' ) {
		const kind = ( key ) => field.inner.find( ( f ) => f.key === key ) || {};
		return ( Array.isArray( value ) ? value : [] ).map( ( row ) => Object.fromEntries( Object.entries( row ).map( ( [ key, v ] ) => [ key, canonical( kind( key ), v ) ] ) ) );
	}
	return DIGITS.includes( field.type ) ? String( value ).trim().replace( ',', '.' ) : value;
};

// What the form offered, and what the entry holds that it does not offer any more.
const rows = ( options, held ) => [ ...options, ...[ held ].flat().filter( ( v ) => v && ! options.some( ( o ) => o.value === v ) ).map( ( v ) => ( { value: v, label: v } ) ) ];

function Input( { field, value, error, onChange } ) {
	const label = plain( field.label ) || field.key;
	if ( field.type === 'repeater' ) {
		return <RowInputs field={ field } label={ label } value={ value } error={ error } input={ Input } canEdit={ editable } onChange={ onChange } />;
	}
	if ( LONG.includes( field.type ) ) {
		return <Area label={ label } error={ error } rows={ 5 } value={ value } onChange={ onChange } />;
	}
	// Files can be taken away here, not added.
	if ( field.files ) {
		const list = Array.isArray( value ) ? value : [ value ].filter( Boolean );
		const all = Array.isArray( field.value ) ? field.value : [ field.value ];
		return (
			<fieldset className="lbf-a-field">
				<legend>{ label }</legend>
				{ all.map( ( one ) => <Check key={ one } label={ one.slice( 33 ) } checked={ list.includes( one ) } onChange={ ( on ) => onChange( field.type === 'signature' ? ( on ? one : '' ) : on ? [ ...list, one ] : list.filter( ( v ) => v !== one ) ) } /> ) }
				<p className="lbf-a-field__help">{ __( 'A file you leave out is deleted when you save.', 'liberonda-forms' ) }</p>
				{ error && <p className="lbf-a-mailerror">{ error }</p> }
			</fieldset>
		);
	}
	if ( field.type === 'yesno' || field.type === 'toggle' ) {
		return <Select label={ label } value={ value } onChange={ onChange } options={ [ { value: '', label: __( 'No answer', 'liberonda-forms' ) }, { value: '1', label: __( 'Yes', 'liberonda-forms' ) }, { value: '0', label: __( 'No', 'liberonda-forms' ) } ] } />;
	}
	if ( field.type === 'select' || field.type === 'radio' ) {
		return <Select label={ label } error={ error } value={ value } onChange={ onChange } options={ [ { value: '', label: __( 'No answer', 'liberonda-forms' ) }, ...rows( field.options, field.value ) ] } />;
	}
	if ( field.type === 'multiselect' || field.type === 'checkboxes' ) {
		const list = Array.isArray( value ) ? value : [];
		// "None of these" goes with no other answer.
		const tick = ( one ) => ( one === NONE ? [ NONE ] : [ ...list.filter( ( v ) => v !== NONE ), one ] );
		return (
			<fieldset className="lbf-a-field">
				<legend>{ label }</legend>
				{ rows( field.options, field.value ).map( ( o ) => <Check key={ o.value } label={ o.label } checked={ list.includes( o.value ) } onChange={ ( on ) => onChange( on ? tick( o.value ) : list.filter( ( v ) => v !== o.value ) ) } /> ) }
				{ error && <p className="lbf-a-mailerror">{ error }</p> }
			</fieldset>
		);
	}
	if ( field.times ) {
		const day = ( /\d{4}-\d\d-\d\d/.exec( value ) || [ '' ] )[ 0 ];
		const time = ( /\d\d:\d\d$/.exec( value ) || [ '' ] )[ 0 ];
		const held = ( /\d\d:\d\d$/.exec( field.value ) || [ '' ] )[ 0 ];
		return (
			<fieldset className="lbf-a-field">
				<legend>{ label }</legend>
				<div className="lbf-a-grid">
					<Text label={ __( 'Date', 'liberonda-forms' ) } type="date" max="9999-12-31" value={ day } onChange={ ( v ) => onChange( `${ v } ${ time }`.trim() ) } />
					<Select label={ __( 'Time', 'liberonda-forms' ) } value={ time } onChange={ ( v ) => onChange( `${ day } ${ v }`.trim() ) } options={ [ { value: '', label: __( 'No answer', 'liberonda-forms' ) }, ...rows( field.times, held ) ] } />
				</div>
				{ error && <p className="lbf-a-mailerror">{ error }</p> }
			</fieldset>
		);
	}
	if ( PARTS.includes( field.type ) ) {
		const parts = Object.entries( fieldType( field.type ).parts || {} );
		const current = value && ! Array.isArray( value ) && typeof value === 'object' ? value : {};
		return (
			<fieldset className="lbf-a-field">
				<legend>{ label }</legend>
				<div className="lbf-a-grid">
					{ parts.map( ( [ part, name ] ) => <Text key={ part } label={ name } type={ field.type === 'daterange' ? 'date' : 'text' } max={ field.type === 'daterange' ? '9999-12-31' : undefined } value={ current[ part ] } onChange={ ( v ) => onChange( { ...current, [ part ]: v } ) } /> ) }
				</div>
				{ error && <p className="lbf-a-mailerror">{ error }</p> }
			</fieldset>
		);
	}
	return <Text label={ label } error={ error } type={ SIMPLE[ field.type ] } max={ field.type === 'date' ? '9999-12-31' : undefined } inputMode={ DIGITS.includes( field.type ) ? 'decimal' : undefined } value={ value } onChange={ onChange } />;
}

export function EditAnswers( { entry, onDone } ) {
	const [ changed, setChanged ] = useState( {} );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	useLeaveWarning( Object.keys( changed ).length > 0 );
	const latest = useRef( changed );
	latest.current = changed;
	const fields = entry.fields.filter( editable );

	const save = async ( e ) => {
		e.preventDefault();
		const values = Object.fromEntries( fields.filter( ( f ) => f.key in changed ).map( ( f ) => [ f.key, canonical( f, changed[ f.key ] ) ] ) );
		if ( ! Object.keys( values ).length ) {
			onDone();
			return;
		}
		setBusy( true );
		try {
			const sent = changed;
			await patch( `/entries/${ entry.id }`, { values } );
			if ( latest.current === sent ) {
				toast( __( 'Answers changed', 'liberonda-forms' ) );
				onDone( true );
			} else {
				toast( __( 'Saved. What you typed while saving is not saved yet.', 'liberonda-forms' ) );
				setBusy( false );
			}
		} catch ( err ) {
			setErrors( ( err && err.data && err.data.errors ) || {} );
			toast( errorText( err ), 'error' );
			setBusy( false );
		}
	};

	return (
		<form className="lbf-a-stack" onSubmit={ save } noValidate>
			{ fields.map( ( f ) => <Input key={ f.key } field={ f } error={ errors[ f.key ] } value={ f.key in changed ? changed[ f.key ] : f.value ?? '' } onChange={ ( v ) => setChanged( ( c ) => ( { ...c, [ f.key ]: v } ) ) } /> ) }
			<div className="lbf-a-row">
				<Button kind="primary" busy={ busy } onClick={ save }>{ __( 'Save answers', 'liberonda-forms' ) }</Button>
				<Button onClick={ () => onDone() }>{ __( 'Cancel', 'liberonda-forms' ) }</Button>
			</div>
		</form>
	);
}
