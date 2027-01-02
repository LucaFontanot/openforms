import { h, Fragment, useState, useEffect, useId, __, sprintf } from '../wp';
import { Icon } from './icons';
import { cx } from './index';
import { isWhole, readWhole, readingNote } from '../editor/number';

/* Fields */

export function Field( { label, help, error, children, inline, optional } ) {
	const id = useId();
	const describedBy = help || error ? id + '-d' : undefined;
	return (
		<div className={ cx( 'lbf-a-field', inline && 'lbf-a-field--inline', error && 'lbf-a-field--error' ) }>
			<label htmlFor={ id }>
				{ label }
				{ optional && <span className="lbf-a-field__opt">{ __( 'optional', 'liberonda-forms' ) }</span> }
			</label>
			{ children( { id, 'aria-describedby': describedBy, 'aria-invalid': error ? true : undefined } ) }
			{ ( error || help ) && <p id={ id + '-d' } className="lbf-a-field__help">{ error || help }</p> }
		</div>
	);
}

export const Text = ( { label, help, error, value, onChange, optional, inline, ...rest } ) => (
	<Field { ...{ label, help, error, optional, inline } }>{ ( p ) => <input className="lbf-a-input" type="text" value={ value ?? '' } onChange={ ( e ) => onChange( e.target.value ) } { ...p } { ...rest } /> }</Field>
);

export const Area = ( { label, help, error, value, onChange, optional, rows = 3, ...rest } ) => (
	<Field { ...{ label, help, error, optional } }>{ ( p ) => <textarea className="lbf-a-input" rows={ rows } value={ value ?? '' } onChange={ ( e ) => onChange( e.target.value ) } { ...p } { ...rest } /> }</Field>
);

export const Select = ( { label, help, error, value, onChange, options, inline, ...rest } ) => (
	<Field { ...{ label, help, error, inline } }>
		{ ( p ) => (
			<select className="lbf-a-input lbf-a-select" value={ value ?? '' } onChange={ ( e ) => onChange( e.target.value ) } { ...p } { ...rest }>
				{ options.map( ( o ) => <option key={ o.value } value={ o.value }>{ o.label }</option> ) }
			</select>
		) }
	</Field>
);

export function Switch( { label, help, checked, onChange, disabled } ) {
	const id = useId();
	return (
		<div className="lbf-a-switch">
			<input type="checkbox" role="switch" id={ id } checked={ !! checked } disabled={ disabled } onChange={ ( e ) => onChange( e.target.checked ) } aria-describedby={ help ? id + '-d' : undefined } />
			<div>
				<label htmlFor={ id }>{ label }</label>
				{ help && <p id={ id + '-d' }>{ help }</p> }
			</div>
		</div>
	);
}

export function Check( { label, checked, onChange, disabled } ) {
	return (
		<label className="lbf-a-check">
			<input type="checkbox" checked={ !! checked } disabled={ disabled } onChange={ ( e ) => onChange( e.target.checked ) } />
			<span>{ label }</span>
		</label>
	);
}

// One choice out of a few, shown as adjacent buttons; options may carry an icon or a drawing.
export function Choice( { label, value, onChange, options, tiles, help } ) {
	const name = useId();
	return (
		<fieldset className={ cx( 'lbf-a-choice', tiles && 'lbf-a-choice--tiles' ) }>
			<legend>{ label }</legend>
			<div>
				{ options.map( ( o ) => (
					<label key={ o.value } className={ cx( value === o.value && 'is-on' ) } title={ o.title }>
						<input type="radio" name={ name } checked={ value === o.value } onChange={ () => onChange( o.value ) } />
						{ o.art }
						{ o.icon && <Icon name={ o.icon } size={ 18 } /> }
						{ o.label && <span>{ o.label }</span> }
						{ o.help && <small>{ o.help }</small> }
					</label>
				) ) }
			</div>
			{ help && <p className="lbf-a-field__help">{ help }</p> }
		</fieldset>
	);
}

export function Range( { label, value, onChange, min, max, unit = 'px', zero } ) {
	return (
		<Field label={ label } inline>
			{ ( p ) => (
				<span className="lbf-a-range">
					<input type="range" min={ min } max={ max } value={ value } onChange={ ( e ) => onChange( Number( e.target.value ) ) } style={ { '--p': ( ( value - min ) / ( max - min ) ) * 100 + '%' } } { ...p } />
					<output>{ zero && ! value ? zero : value + unit }</output>
				</span>
			) }
		</Field>
	);
}

// Colour with optional opacity, stored as #rrggbb or #rrggbbaa.
export function Color( { label, value, onChange, alpha, warning } ) {
	const solid = ( value || '#000000' ).slice( 0, 7 );
	const a = value && value.length === 9 ? Math.round( ( parseInt( value.slice( 7 ), 16 ) / 255 ) * 100 ) : 100;
	const [ typed, setTyped ] = useState( solid );
	useEffect( () => setTyped( solid ), [ solid ] );
	const emit = ( hex, pct ) => onChange( hex + ( pct < 100 ? Math.round( pct * 2.55 ).toString( 16 ).padStart( 2, '0' ) : '' ) );
	return (
		<div className={ cx( 'lbf-a-color', warning && 'lbf-a-color--warn' ) }>
			<label>
				<span className="lbf-a-color__chip" style={ { '--c': value } }><input type="color" value={ solid } onChange={ ( e ) => emit( e.target.value, a ) } /></span>
				<span>{ label }</span>
			</label>
			<input
				className="lbf-a-input lbf-a-color__hex"
				dir="ltr"
				value={ typed }
				aria-label={ sprintf( __( '%s, colour code', 'liberonda-forms' ), label ) }
				onChange={ ( e ) => {
					setTyped( e.target.value );
					if ( /^#[0-9a-f]{6}$/i.test( e.target.value ) ) {
						emit( e.target.value.toLowerCase(), a );
					}
				} }
				onBlur={ () => setTyped( solid ) }
			/>
			{ alpha && <input type="range" min="0" max="100" value={ a } style={ { '--p': a + '%' } } onChange={ ( e ) => emit( solid, Number( e.target.value ) ) } aria-label={ sprintf( __( '%s, opacity', 'liberonda-forms' ), label ) } /> }
			{ warning && <p className="lbf-a-field__help">{ warning }</p> }
		</div>
	);
}

// WCAG contrast ratio between two hex colours.
export function contrast( a, b ) {
	const lum = ( hex ) => {
		const [ r, g, bl ] = [ 1, 3, 5 ].map( ( i ) => {
			const c = parseInt( ( hex || '#000000' ).slice( i, i + 2 ), 16 ) / 255;
			return c <= 0.03928 ? c / 12.92 : ( ( c + 0.055 ) / 1.055 ) ** 2.4;
		} );
		return 0.2126 * r + 0.7152 * g + 0.0722 * bl;
	};
	const [ x, y ] = [ lum( a ), lum( b ) ].sort( ( m, n ) => n - m );
	return ( x + 0.05 ) / ( y + 0.05 );
}


// A whole number, read in the language of the panel. What cannot be read stays as typed,
// with an error: it is never turned into another number.
export function Num( { label, help, error, value, onChange, optional, inline } ) {
	const [ typed, setTyped ] = useState( null );
	const stored = String( value ?? '' );
	// Discard and undo change the value under the box: then the box follows.
	useEffect( () => {
		setTyped( ( now ) => ( now !== null && String( readWhole( now ) ) === stored ? now : null ) );
	}, [ stored ] );
	const wrong = stored !== '' && ! isWhole( stored );
	let note = '';
	if ( typed !== null && ! wrong ) {
		note = typed.trim() === '' ? sprintf( __( 'Read as %s', 'liberonda-forms' ), '0' ) : readingNote( typed );
	}
	return (
		<Field { ...{ label, optional, inline } } help={ [ note, help ].filter( Boolean ).join( ' ' ) || undefined } error={ wrong ? __( 'Write a whole number, without decimals.', 'liberonda-forms' ) : error }>
			{ ( p ) => (
				<input
					className="lbf-a-input lbf-a-input--num"
					type="text"
					inputMode="numeric"
					dir="ltr"
					value={ typed ?? stored }
					onChange={ ( e ) => {
						setTyped( e.target.value );
						onChange( readWhole( e.target.value ) );
					} }
					{ ...p }
				/>
			) }
		</Field>
	);
}
