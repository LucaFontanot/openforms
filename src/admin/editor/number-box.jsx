// A number typed where a numeric answer is compared or given: the value of a rule, a sample answer.
import { h, useState, useEffect, __ } from '../wp';
import { readValue, doubt, written, readingNote } from './number';

const unreadable = () => __( 'Write a number, for example 10 or 2.5.', 'liberonda-forms' );
const oldWriting = () => __( 'This was not stored as a plain number. Type it again.', 'liberonda-forms' );
function Said( { note, error } ) {
	return (
		<span aria-live="polite">
			{ note && <small className="lbf-a-field__help">{ note }</small> }
			{ error && <small className="lbf-a-mailerror">{ error }</small> }
		</span>
	);
}

export function NumberBox( { value, onChange, label } ) {
	const [ typed, setTyped ] = useState( null );
	const stored = String( value ?? '' );
	useEffect( () => {
		setTyped( ( now ) => ( now !== null && readValue( now ) === stored ? now : null ) );
	}, [ stored ] );
	const wrong = doubt( stored );
	const error = wrong ? ( typed === null ? oldWriting() : unreadable() ) : '';
	return (
		<span className="lbf-a-draft">
			<input
				className="lbf-a-input"
				aria-label={ label }
				aria-invalid={ error ? true : undefined }
				inputMode="decimal"
				dir="ltr"
				value={ typed !== null ? typed : wrong ? stored : written( stored ) }
				onChange={ ( e ) => {
					setTyped( e.target.value );
					onChange( readValue( e.target.value ) );
				} }
			/>
			<Said note={ typed === null || typed.includes( '{' ) ? '' : readingNote( typed ) } error={ error } />
		</span>
	);
}

// Several numbers: a comma with no space after it belongs to the number.
const split = ( text ) => text.split( /;|\n|,\s+/ ).map( ( v ) => v.trim() ).filter( Boolean );

export function NumberList( { value, onChange } ) {
	const [ typed, setTyped ] = useState( null );
	const bad = value.some( ( v ) => doubt( v ) );
	const notes = typed === null ? '' : split( typed ).map( ( v ) => readingNote( v ) ).filter( Boolean ).join( ' ' );
	return (
		<span className="lbf-a-draft lbf-a-draft--list">
			<input
				className="lbf-a-input"
				aria-label={ __( 'Values, separated by semicolons', 'liberonda-forms' ) }
				aria-invalid={ bad ? true : undefined }
				placeholder="10; 20; 30"
				dir="ltr"
				value={ typed === null ? value.map( ( v ) => ( doubt( v ) ? v : written( v ) ) ).join( '; ' ) : typed }
				onChange={ ( e ) => {
					setTyped( e.target.value );
					onChange( split( e.target.value ).map( ( v ) => readValue( v ) ) );
				} }
				onBlur={ () => ! bad && ! notes && setTyped( null ) }
			/>
			<Said note={ notes } error={ bad ? ( typed === null ? oldWriting() : unreadable() ) : '' } />
		</span>
	);
}
