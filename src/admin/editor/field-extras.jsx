// Settings every field type shares: a start value from the address, and its own error texts.
import { h, Fragment, __ } from '../wp';
import { Text } from '../ui';

const NAME = /^[A-Za-z0-9_-]{0,60}$/;

export function StartFromAddress( { field, problem, onChange } ) {
	const value = field.prefill || '';
	return (
		<Text
			label={ __( 'Start value from the address', 'liberonda-forms' ) }
			help={ __( 'Name of a parameter: with “city” here, an address ending in ?city=Rome fills the field. What the person typed is never replaced. Without JavaScript the field stays empty.', 'liberonda-forms' ) }
			error={ NAME.test( value ) ? problem || '' : __( 'Letters, numbers, _ and - only, at most 60.', 'liberonda-forms' ) }
			value={ value }
			onChange={ onChange }
		/>
	);
}

// codes: { code: label of the setting }, as the field type declares them.
export function ErrorTexts( { field, codes, onChange } ) {
	return Object.entries( codes || {} ).map( ( [ code, label ] ) => (
		<Text key={ field.id + code } label={ label } placeholder={ __( 'The standard message', 'liberonda-forms' ) } value={ ( field.errors || {} )[ code ] || '' } onChange={ ( v ) => {
			const errors = { ...( field.errors || {} ), [ code ]: v };
			if ( ! v ) {
				delete errors[ code ];
			}
			onChange( errors, 'err' + code );
		} } />
	) );
}
