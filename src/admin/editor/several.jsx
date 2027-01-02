// What can be changed at once for more fields.
import { h, __, _n, sprintf } from '../wp';
import { Button, Select } from '../ui';
import { fieldType } from './model';
import { breaks } from './rows';
import { WIDTH_NAMES } from './card';

export function Several( { fields, onChange, onDuplicate, onRemove, onBack } ) {
	const sized = fields.filter( ( f ) => ! breaks( f ) && f.type !== 'hidden' );
	const asked = fields.filter( ( f ) => fieldType( f.type ).is_input && f.type !== 'hidden' );
	const common = ( list, key, none ) => ( list.every( ( f ) => ( f[ key ] ?? none ) === ( list[ 0 ][ key ] ?? none ) ) ? list[ 0 ][ key ] ?? none : '-' );
	const mixed = { value: '-', label: __( 'Different', 'liberonda-forms' ) };
	const width = sized.length && common( sized, 'width', 'full' );
	const required = asked.length && common( asked, 'required', false );
	return (
		<aside className="lbf-a-inspector lbf-a-several" aria-label={ __( 'Field settings', 'liberonda-forms' ) }>
			<div className="lbf-a-inspector__head">
				<Button small kind="ghost" icon="back" className="lbf-a-inspector__back lbf-a-flip" onClick={ onBack } aria-label={ __( 'Back to the form', 'liberonda-forms' ) } />
				<h2>{ sprintf( _n( '%d field selected', '%d fields selected', fields.length, 'liberonda-forms' ), fields.length ) }</h2>
			</div>
			<div className="lbf-a-stack lbf-a-inspector__pad">
				{ sized.length > 0 && <Select label={ __( 'Width', 'liberonda-forms' ) } value={ width } onChange={ ( v ) => v !== '-' && onChange( ( f ) => ( sized.includes( f ) ? { width: v } : {} ) ) } options={ [ ...( width === '-' ? [ mixed ] : [] ), ...Object.entries( WIDTH_NAMES() ).map( ( [ value, label ] ) => ( { value, label } ) ) ] } /> }
				{ asked.length > 0 && <Select label={ __( 'Must be answered', 'liberonda-forms' ) } value={ required === '-' ? '-' : required ? '1' : '0' } onChange={ ( v ) => v !== '-' && onChange( ( f ) => ( asked.includes( f ) ? { required: v === '1' } : {} ) ) } options={ [ ...( required === '-' ? [ mixed ] : [] ), { value: '1', label: __( 'Yes', 'liberonda-forms' ) }, { value: '0', label: __( 'No', 'liberonda-forms' ) } ] } /> }
				<div className="lbf-a-row">
					<Button small icon="copy" onClick={ onDuplicate }>{ __( 'Duplicate', 'liberonda-forms' ) }</Button>
					<Button small icon="trash" onClick={ onRemove }>{ __( 'Remove', 'liberonda-forms' ) }</Button>
				</div>
				<p className="lbf-a-muted">{ __( 'Shift + click a field to add it to the selection or take it out.', 'liberonda-forms' ) }</p>
			</div>
		</aside>
	);
}
