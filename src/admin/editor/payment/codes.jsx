// Discount codes.
import { h, __, sprintf } from '../../wp';
import { Button, Choice, Field, Num, Text } from '../../ui';
import { uid } from '../model';
import { wrong } from './kit';

const clean = ( text ) => text.toUpperCase().replace( /[^A-Z0-9_-]+/g, '' ).slice( 0, 40 );
const Day = ( { label, value, onChange } ) => <Field label={ label }>{ ( p ) => <input { ...p } type="date" className="lbf-a-input" value={ value } onChange={ ( e ) => onChange( e.target.value ) } /> }</Field>;

export function Codes( { set, put, code: currency } ) {
	const list = set.codes;
	const edit = ( id, patch, tag ) => put( { codes: list.map( ( c ) => ( c.id === id ? { ...c, ...patch } : c ) ) }, tag && id + tag );
	return (
		<div className="lbf-a-stack">
			{ list.map( ( c ) => (
				<fieldset key={ c.id } className="lbf-a-code">
					<legend className="screen-reader-text">{ c.code || __( 'New code', 'liberonda-forms' ) }</legend>
					<div className="lbf-a-grid">
						<Text label={ __( 'Code', 'liberonda-forms' ) } placeholder="SPRING10" dir="ltr" maxLength={ 40 } value={ c.code } error={ c.code && list.some( ( x ) => x.id !== c.id && x.code === c.code ) ? __( 'This code is there already.', 'liberonda-forms' ) : undefined } onChange={ ( v ) => edit( c.id, { code: clean( v ) }, 'code' ) } />
						<Choice label={ __( 'Takes off', 'liberonda-forms' ) } value={ c.kind } onChange={ ( kind ) => edit( c.id, { kind } ) } options={ [ { value: 'percent', label: '%' }, { value: 'fixed', label: currency } ] } />
						<Text label={ __( 'How much', 'liberonda-forms' ) } inputMode="decimal" dir="ltr" value={ c.value } error={ wrong( c.value ) || ( c.kind === 'percent' && Number( c.value.replace( ',', '.' ) ) > 100 ? __( '100 at most.', 'liberonda-forms' ) : undefined ) } onChange={ ( v ) => edit( c.id, { value: v.trim() }, 'value' ) } />
					</div>
					<details className="lbf-a-more">
						<summary>{ __( 'Limits', 'liberonda-forms' ) }</summary>
						<div className="lbf-a-grid">
							<Num label={ __( 'How many times in all', 'liberonda-forms' ) } help={ __( '0 for no limit.', 'liberonda-forms' ) } value={ c.limit } onChange={ ( limit ) => edit( c.id, { limit }, 'limit' ) } />
							<Text label={ __( 'From a total of', 'liberonda-forms' ) } inputMode="decimal" dir="ltr" value={ c.minimum } error={ wrong( c.minimum ) } onChange={ ( v ) => edit( c.id, { minimum: v.trim() }, 'min' ) } />
							<Day label={ __( 'First day', 'liberonda-forms' ) } value={ c.from } onChange={ ( from ) => edit( c.id, { from } ) } />
							<Day label={ __( 'Last day', 'liberonda-forms' ) } value={ c.until } onChange={ ( until ) => edit( c.id, { until } ) } />
						</div>
					</details>
					<div><Button small kind="ghost" icon="trash" onClick={ () => put( { codes: list.filter( ( x ) => x.id !== c.id ) } ) } aria-label={ sprintf( __( 'Remove the code %s', 'liberonda-forms' ), c.code ) }>{ __( 'Remove', 'liberonda-forms' ) }</Button></div>
				</fieldset>
			) ) }
			<div><Button small icon="plus" onClick={ () => put( { codes: [ ...list, { id: uid( 'k' ), code: '', kind: 'percent', value: '', limit: 0, minimum: '', from: '', until: '' } ] } ) }>{ __( 'Add a code', 'liberonda-forms' ) }</Button></div>
		</div>
	);
}
