// A numeric setting of a field: typed freely, stored plain.
import { h, useState, useEffect } from '../wp';
import { Text } from '../ui';
import { read, written, readingNote } from './number';
import { settingError } from './validate';

export function NumberInput( { field, name, label, help, value, onChange } ) {
	const [ typed, setTyped ] = useState( null );
	const stored = String( value ?? '' );
	// Undo and another field change the value under the box: then the box follows.
	useEffect( () => {
		setTyped( ( now ) => ( now !== null && ( read( now ) ?? now.trim() ) === stored ? now : null ) );
	}, [ stored, field.id ] );
	const note = typed === null ? '' : readingNote( typed );
	return (
		<Text
			label={ label }
			help={ [ note, help ].filter( Boolean ).join( ' ' ) || undefined }
			error={ settingError( field, name, stored ) }
			inputMode="decimal"
			dir="ltr"
			value={ typed === null ? written( stored ) : typed }
			onChange={ ( text ) => {
				setTyped( text );
				onChange( read( text ) ?? text.trim() );
			} }
		/>
	);
}
