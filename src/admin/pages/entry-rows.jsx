// The rows of a repeating group in an entry: a table to read, boxes to correct them.
import { h, __, sprintf, speak } from '../wp';
import { Button } from '../ui';

const titleOf = ( field, n ) => String( field.row_title || '{n}' ).replace( /\{n\}/g, String( n ) );

export function RowTable( { table, label } ) {
	return (
		<div className="lbf-a-rowtable" tabIndex={ 0 } role="region" aria-label={ label }>
			<table>
				<thead>
					<tr><td><span className="screen-reader-text">{ __( 'Title', 'liberonda-forms' ) }</span></td>{ table.columns.map( ( c ) => <th key={ c.key } scope="col">{ c.label }</th> ) }</tr>
				</thead>
				<tbody>
					{ table.rows.map( ( r, n ) => <tr key={ n }><th scope="row">{ r.title }</th>{ r.cells.map( ( text, i ) => <td key={ table.columns[ i ].key }><span dir="auto">{ text || '\u2013' }</span></td> ) }</tr> ) }
				</tbody>
			</table>
		</div>
	);
}

// input( props ) draws one box; canEdit says which answers can be corrected here.
export function RowInputs( { field, label, value, error, input: One, canEdit, onChange } ) {
	const rows = ( Array.isArray( value ) ? value : [] ).map( ( r ) => ( r && ! Array.isArray( r ) ? r : {} ) );
	const held = Array.isArray( field.value ) ? field.value : [];
	const inner = ( field.inner || [] ).filter( canEdit );
	return (
		<fieldset className="lbf-a-rowedit">
			<legend>{ label }</legend>
			{ rows.map( ( row, n ) => (
				<div key={ n } className="lbf-a-rowedit__one" role="group" aria-label={ titleOf( field, n + 1 ) }>
					<div className="lbf-a-rowedit__head">
						<strong>{ titleOf( field, n + 1 ) }</strong>
						<Button small kind="ghost" icon="trash" onClick={ () => {
							onChange( rows.filter( ( r, i ) => i !== n ) );
							speak( sprintf( __( '%s removed', 'liberonda-forms' ), titleOf( field, n + 1 ) ) );
						} } aria-label={ sprintf( __( 'Remove %s', 'liberonda-forms' ), titleOf( field, n + 1 ) ) } />
					</div>
					<div className="lbf-a-grid">
						{ inner.map( ( f ) => <One key={ f.key } field={ { ...f, value: ( held[ n ] || {} )[ f.key ] ?? '' } } value={ row[ f.key ] ?? '' } onChange={ ( v ) => onChange( rows.map( ( r, i ) => ( i === n ? { ...r, [ f.key ]: v } : r ) ) ) } /> ) }
					</div>
				</div>
			) ) }
			{ error && <p className="lbf-a-mailerror">{ error }</p> }
			<p><Button small icon="plus" onClick={ () => onChange( [ ...rows, {} ] ) }>{ __( 'Add another', 'liberonda-forms' ) }</Button></p>
		</fieldset>
	);
}
