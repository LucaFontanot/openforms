// The editor of a condition group: all or any of some rules, groups inside groups.
import { h, useState, __, sprintf, speak } from '../wp';
import { Button, Check } from '../ui';
import { fieldType } from './model';
import { OPERATORS, noValue, listValue, choicesOf, ruleLabel } from './rules';
import { isNumeric } from './number';
import { NumberBox, NumberList } from './number-box';

// What can be asked of a number of rows.
const COUNTED = [ 'is', 'not', 'gt', 'gte', 'lt', 'lte', 'filled', 'empty' ];

// A new rule already looks at a field: it is no mistake before the owner has touched it.
const emptyRule = ( fields, exclude ) => ( { field: fields.find( ( f ) => f.key !== exclude && fieldType( f.type ).is_input )?.key || '', part: '', op: 'is', value: '' } );
export const emptyGroup = ( fields, exclude ) => ( { match: 'all', rules: [ emptyRule( fields, exclude ) ] } );

// Typed freely and kept as typed; the list follows every key.
function ListInput( { value, onChange } ) {
	const [ typed, setTyped ] = useState( null );
	return (
		<input
			className="of-input"
			aria-label={ __( 'Values, separated by commas', 'openforms' ) }
			placeholder={ __( 'one, two, three', 'openforms' ) }
			value={ typed === null ? value.join( ', ' ) : typed }
			onChange={ ( e ) => {
				setTyped( e.target.value );
				onChange( e.target.value.split( ',' ).map( ( v ) => v.trim() ).filter( Boolean ) );
			} }
			onBlur={ () => setTyped( null ) }
		/>
	);
}

function Value( { rule, field, onChange } ) {
	if ( noValue( rule.op ) ) {
		return null;
	}
	const choices = choicesOf( field, rule.part );
	const label = __( 'Value', 'openforms' );
	if ( listValue( rule.op ) ) {
		const list = Array.isArray( rule.value ) ? rule.value : rule.value ? [ rule.value ] : [];
		if ( isNumeric( field ) ) {
			return <NumberList key={ rule.field } value={ list } onChange={ onChange } />;
		}
		return choices ? (
			<fieldset className="of-rule__checks">
				<legend className="screen-reader-text">{ label }</legend>
				{ choices.map( ( c ) => <Check key={ c.value } label={ c.label } checked={ list.includes( c.value ) } onChange={ ( on ) => onChange( on ? [ ...list, c.value ] : list.filter( ( v ) => v !== c.value ) ) } /> ) }
			</fieldset>
		) : (
			<ListInput key={ rule.field + rule.part } value={ list } onChange={ onChange } />
		);
	}
	if ( choices ) {
		return (
			<select className="of-input of-select" aria-label={ label } value={ rule.value } onChange={ ( e ) => onChange( e.target.value ) }>
				<option value="">{ __( 'Choose…', 'openforms' ) }</option>
				{ choices.map( ( c ) => <option key={ c.value } value={ c.value }>{ c.label }</option> ) }
			</select>
		);
	}
	if ( isNumeric( field ) ) {
		return <NumberBox key={ rule.field } label={ label } value={ rule.value } onChange={ onChange } />;
	}
	const type = field && field.type === 'date' ? 'date' : field && field.type === 'time' ? 'time' : 'text';
	return <input className="of-input" type={ type } aria-label={ label } value={ rule.value ?? '' } onChange={ ( e ) => onChange( e.target.value ) } />;
}

function Rule( { rule, index, fields, exclude, onChange, onRemove } ) {
	// A rule may already look at its own field, as those of a ready form do: it must still say which.
	const list = fields.filter( ( f ) => ( f.key !== exclude || f.key === rule.field ) && fieldType( f.type ).is_input );
	const field = fields.find( ( f ) => f.key === rule.field );
	const parts = field ? Object.entries( fieldType( field.type ).parts || {} ) : [];
	return (
		<div className="of-rule" role="group" aria-label={ sprintf( __( 'Rule %d', 'openforms' ), index + 1 ) }>
			<select className="of-input of-select" aria-label={ __( 'Field', 'openforms' ) } value={ rule.field } aria-invalid={ rule.field && ! field ? true : undefined } onChange={ ( e ) => {
				const counted = ( fields.find( ( f ) => f.key === e.target.value ) || {} ).type === 'repeater';
				const op = counted && ! COUNTED.includes( rule.op ) ? 'gte' : rule.op;
				onChange( { field: e.target.value, part: '', op, value: listValue( op ) ? [] : '' } );
			} }>
				<option value="">{ __( 'Choose a field…', 'openforms' ) }</option>
				{ rule.field && ! field && <option value={ rule.field }>{ sprintf( __( 'Missing: %s', 'openforms' ), rule.field ) }</option> }
				{ list.map( ( f ) => <option key={ f.id } value={ f.key }>{ ruleLabel( f ) }</option> ) }
			</select>
			{ parts.length > 0 && (
				<select className="of-input of-select" aria-label={ __( 'Part of the answer', 'openforms' ) } value={ rule.part || '' } onChange={ ( e ) => onChange( { ...rule, part: e.target.value, value: listValue( rule.op ) ? [] : '' } ) }>
					<option value="">{ __( 'the whole answer', 'openforms' ) }</option>
					{ parts.map( ( [ k, v ] ) => <option key={ k } value={ k }>{ v }</option> ) }
				</select>
			) }
			<select className="of-input of-select of-rule__op" aria-label={ __( 'Comparison', 'openforms' ) } value={ rule.op } onChange={ ( e ) => {
				const op = e.target.value;
				onChange( { ...rule, op, value: listValue( op ) === listValue( rule.op ) ? rule.value : listValue( op ) ? ( rule.value ? [ rule.value ] : [] ) : ( rule.value || [] )[ 0 ] || '' } );
			} }>
				{ OPERATORS().filter( ( o ) => ! field || field.type !== 'repeater' || COUNTED.includes( o.value ) || o.value === rule.op ).map( ( o ) => <option key={ o.value } value={ o.value }>{ o.label }</option> ) }
			</select>
			<Value rule={ rule } field={ field } onChange={ ( value ) => onChange( { ...rule, value } ) } />
			<Button small kind="ghost" icon="close" className="of-rule__remove" onClick={ onRemove } aria-label={ sprintf( __( 'Remove rule %d', 'openforms' ), index + 1 ) } />
		</div>
	);
}

export function Group( { group, fields, exclude, onChange, onRemove, depth = 1 } ) {
	const rules = group.rules || [];
	const replace = ( i, value ) => onChange( { ...group, rules: rules.map( ( r, n ) => ( n === i ? value : r ) ) } );
	const remove = ( i ) => {
		const next = rules.filter( ( r, n ) => n !== i );
		speak( __( 'Rule removed', 'openforms' ) );
		if ( ! next.length && onRemove ) {
			onRemove();
		} else {
			onChange( { ...group, rules: next } );
		}
	};
	return (
		<div className="of-group">
			{ rules.length > 1 && (
				<p className="of-group__match">
					<select className="of-input of-select" aria-label={ __( 'How many must be true', 'openforms' ) } value={ group.match } onChange={ ( e ) => onChange( { ...group, match: e.target.value } ) }>
						<option value="all">{ __( 'All of these are true', 'openforms' ) }</option>
						<option value="any">{ __( 'At least one of these is true', 'openforms' ) }</option>
					</select>
				</p>
			) }
			{ rules.map( ( r, i ) =>
				r.rules ? (
					<Group key={ i } depth={ depth + 1 } group={ r } fields={ fields } exclude={ exclude } onChange={ ( v ) => replace( i, v ) } onRemove={ () => remove( i ) } />
				) : (
					<Rule key={ i } index={ i } rule={ r } fields={ fields } exclude={ exclude } onChange={ ( v ) => replace( i, v ) } onRemove={ () => remove( i ) } />
				)
			) }
			<div className="of-row">
				<Button small kind="ghost" icon="plus" onClick={ () => onChange( { ...group, rules: [ ...rules, emptyRule( fields, exclude ) ] } ) }>{ __( 'Another rule', 'openforms' ) }</Button>
				{ depth < 5 && <Button small kind="ghost" icon="split" onClick={ () => onChange( { ...group, rules: [ ...rules, { match: group.match === 'all' ? 'any' : 'all', rules: [ emptyRule( fields, exclude ), emptyRule( fields, exclude ) ] } ] } ) }>{ __( 'Add a group', 'openforms' ) }</Button> }
			</div>
		</div>
	);
}

// A condition that may be absent: "always" until the owner adds one.
export function When( { value, fields, onChange, label, always } ) {
	return (
		<div className="of-when">
			<p className="of-when__label">{ value ? label : always }</p>
			{ value ? (
				<div>
					<Group group={ value } fields={ fields } onChange={ onChange } onRemove={ () => onChange( null ) } />
					<Button small kind="ghost" onClick={ () => onChange( null ) }>{ __( 'Remove the condition', 'openforms' ) }</Button>
				</div>
			) : (
				<Button small icon="logic" onClick={ () => onChange( emptyGroup( fields ) ) }>{ __( 'Only in some cases', 'openforms' ) }</Button>
			) }
		</div>
	);
}
