// The rules of one field, edited in place: on the Logic tab and beside the field itself.
import { h, Fragment, __, sprintf } from '../wp';
import { Button, Select, Text } from '../ui';
import { fieldType, fieldLabel } from './model';
import { ACTIONS, sentence } from './rules';
import { Group, emptyGroup } from './conditions';
import { isNumeric } from './number';
import { NumberBox } from './number-box';

export const newRule = ( fields, key ) => ( { action: 'show', when: emptyGroup( fields, key ), value: '' } );

export function RuleList( { field: f, fields, onChange } ) {
	const logic = f.logic || [];
	return (
		<Fragment>
			{ logic.map( ( rule, i ) => {
				const update = ( patch ) => onChange( logic.map( ( r, n ) => ( n === i ? { ...r, ...patch } : r ) ), f.id + 'rule' + i );
				const action = ACTIONS().find( ( a ) => a.value === rule.action ) || ACTIONS()[ 0 ];
				return (
					<div key={ i } className="of-logic__rule">
						<p className="of-logic__sentence">{ action.short } <strong>{ sentence( rule.when, fields ) }</strong></p>
						<div className="of-logic__head">
							<Select label={ __( 'What happens', 'openforms' ) } value={ rule.action } onChange={ ( v ) => update( { action: v } ) } options={ ACTIONS().filter( ( a ) => a.value !== 'set' || ( fieldType( f.type ).group !== 'consent' && f.type !== 'repeater' ) ) } />
							{ rule.action === 'set' && ( isNumeric( f ) ? (
								<label className="of-field">
									<span>{ __( 'Value to fill in', 'openforms' ) }</span>
									<NumberBox value={ rule.value } onChange={ ( v ) => update( { value: v } ) } />
								</label>
							) : <Text label={ __( 'Value to fill in', 'openforms' ) } value={ rule.value } onChange={ ( v ) => update( { value: v } ) } /> ) }
							<Button small kind="ghost" icon="trash" onClick={ () => onChange( logic.filter( ( r, n ) => n !== i ) ) } aria-label={ sprintf( __( 'Delete this rule of %s', 'openforms' ), fieldLabel( f ) ) } />
						</div>
						<Group group={ rule.when || emptyGroup( fields, f.key ) } fields={ fields } exclude={ f.key } onChange={ ( when ) => update( { when } ) } />
					</div>
				);
			} ) }
			<Button small icon="plus" onClick={ () => onChange( [ ...logic, newRule( fields, f.key ) ] ) }>{ logic.length ? __( 'Another action', 'openforms' ) : __( 'Add a rule', 'openforms' ) }</Button>
		</Fragment>
	);
}
