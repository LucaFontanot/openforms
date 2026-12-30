// Correcting the answers of an entry. What is sent is canonical: points in numbers, ISO dates.
import { h, useState, useRef, __ } from '../wp';
import { boot, patch } from '../api';
import { useLoad, errorText, useLeaveWarning } from '../hooks';
import { Button, Text, Area, Select, Check, toast } from '../ui';
import { fieldType, plain } from '../editor/model';

const SIMPLE = { text: 'text', email: 'email', phone: 'tel', url: 'url', username: 'text', mask: 'text', number: 'text', currency: 'text', date: 'date', time: 'time' };
const LONG = [ 'textarea', 'richtext' ];
const PARTS = [ 'name', 'address', 'daterange' ];
const CHOICES = [ 'select', 'radio', 'multiselect', 'checkboxes' ];

const editable = ( field, options ) => SIMPLE[ field.type ] || LONG.includes( field.type ) || PARTS.includes( field.type ) || field.type === 'yesno' || ( CHOICES.includes( field.type ) && options[ field.key ] );

const canonical = ( field, value ) => ( field.type === 'number' || field.type === 'currency' ? String( value ).trim().replace( ',', '.' ) : value );

function Input( { field, value, options, error, onChange } ) {
	const label = plain( field.label ) || field.key;
	if ( LONG.includes( field.type ) ) {
		return <Area label={ label } error={ error } rows={ 5 } value={ value } onChange={ onChange } />;
	}
	if ( field.type === 'yesno' ) {
		return <Select label={ label } value={ value } onChange={ onChange } options={ [ { value: '', label: __( 'No answer', 'openforms' ) }, { value: '1', label: __( 'Yes', 'openforms' ) }, { value: '0', label: __( 'No', 'openforms' ) } ] } />;
	}
	if ( field.type === 'select' || field.type === 'radio' ) {
		const list = options[ field.key ];
		const extra = value && ! list.some( ( o ) => o.value === value ) ? [ { value, label: value } ] : [];
		return <Select label={ label } value={ value } onChange={ onChange } options={ [ { value: '', label: __( 'No answer', 'openforms' ) }, ...list, ...extra ] } />;
	}
	if ( field.type === 'multiselect' || field.type === 'checkboxes' ) {
		const list = Array.isArray( value ) ? value : [];
		return (
			<fieldset className="of-field">
				<legend>{ label }</legend>
				{ options[ field.key ].map( ( o ) => <Check key={ o.value } label={ o.label } checked={ list.includes( o.value ) } onChange={ ( on ) => onChange( on ? [ ...list, o.value ] : list.filter( ( v ) => v !== o.value ) ) } /> ) }
				{ error && <p className="of-mailerror">{ error }</p> }
			</fieldset>
		);
	}
	if ( PARTS.includes( field.type ) ) {
		const parts = Object.entries( fieldType( field.type ).parts || {} );
		const current = value && ! Array.isArray( value ) && typeof value === 'object' ? value : {};
		return (
			<fieldset className="of-field">
				<legend>{ label }</legend>
				<div className="of-grid">
					{ parts.map( ( [ part, name ] ) => <Text key={ part } label={ name } type={ field.type === 'daterange' ? 'date' : 'text' } value={ current[ part ] } onChange={ ( v ) => onChange( { ...current, [ part ]: v } ) } /> ) }
				</div>
				{ error && <p className="of-mailerror">{ error }</p> }
			</fieldset>
		);
	}
	return <Text label={ label } error={ error } type={ SIMPLE[ field.type ] } inputMode={ field.type === 'number' || field.type === 'currency' ? 'decimal' : undefined } value={ value } onChange={ onChange } />;
}

export function EditAnswers( { entry, onDone } ) {
	// The choices live in the form; without the right to read it, choices stay as they are.
	const form = boot().can.manage_forms ? useLoad( `/forms/${ entry.form_id }` ) : null;
	const [ changed, setChanged ] = useState( {} );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	useLeaveWarning( Object.keys( changed ).length > 0 );
	const latest = useRef( changed );
	latest.current = changed;
	const options = Object.fromEntries( ( ( form && form.data && form.data.doc.fields ) || [] ).filter( ( f ) => f.options && f.options.length ).map( ( f ) => [ f.key, f.options.map( ( o ) => ( { value: o.value, label: o.label } ) ) ] ) );
	const fields = entry.fields.filter( ( f ) => editable( f, options ) );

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
				toast( __( 'Answers changed', 'openforms' ) );
				onDone( true );
			} else {
				toast( __( 'Saved. What you typed while saving is not saved yet.', 'openforms' ) );
				setBusy( false );
			}
		} catch ( err ) {
			setErrors( ( err && err.data && err.data.errors ) || {} );
			toast( errorText( err ), 'error' );
			setBusy( false );
		}
	};

	return (
		<form className="of-stack" onSubmit={ save } noValidate>
			{ fields.map( ( f ) => <Input key={ f.key } field={ f } options={ options } error={ errors[ f.key ] } value={ f.key in changed ? changed[ f.key ] : f.value ?? '' } onChange={ ( v ) => setChanged( ( c ) => ( { ...c, [ f.key ]: v } ) ) } /> ) }
			<div className="of-row">
				<Button kind="primary" busy={ busy } onClick={ save }>{ __( 'Save answers', 'openforms' ) }</Button>
				<Button onClick={ () => onDone() }>{ __( 'Cancel', 'openforms' ) }</Button>
			</div>
		</form>
	);
}
