import { h, Fragment, useState, __, sprintf } from '../wp';
import { Button, Select, Empty, Text } from '../ui';
import { fieldType, fieldLabel } from './model';
import { ACTIONS, sentence } from './rules';
import { Group, emptyGroup } from './conditions';
import { Tester } from './tester';
import { isNumeric } from './number';
import { NumberBox } from './number-box';

export function Logic( { doc, change, selected, setSelected, setTab } ) {
	const fields = doc.fields;
	const ruled = fields.filter( ( f ) => ( f.logic || [] ).length );
	const free = fields.filter( ( f ) => ! ( f.logic || [] ).length && f.type !== 'hidden' );
	const [ choice, setChoice ] = useState( '' );
	const set = ( id, logic, tag ) => change( { ...doc, fields: fields.map( ( f ) => ( f.id === id ? { ...f, logic } : f ) ) }, tag );
	const newRule = ( key ) => ( { action: 'show', when: emptyGroup( fields, key ), value: '' } );

	if ( ! fields.some( ( f ) => fieldType( f.type ).is_input ) ) {
		return <Empty icon="logic" title={ __( 'No rules yet', 'openforms' ) } action={ <Button kind="primary" onClick={ () => setTab( 'build' ) }>{ __( 'Add fields first', 'openforms' ) }</Button> }>{ __( 'Rules depend on answers, so the form needs at least one field that asks something.', 'openforms' ) }</Empty>;
	}

	// The field picked in the form comes first.
	const ordered = [ ...ruled ].sort( ( a, b ) => ( b.id === selected ) - ( a.id === selected ) );
	const picked = fields.find( ( f ) => f.id === selected );

	return (
		<div className="of-logic">
			<div className="of-logic__rules">
				<div className="of-logic__add">
					<Select
						label={ __( 'Add a rule for', 'openforms' ) }
						value={ choice }
						onChange={ setChoice }
						options={ [ { value: '', label: __( 'Choose a field, page or section…', 'openforms' ) }, ...fields.filter( ( f ) => f.type !== 'hidden' ).map( ( f ) => ( { value: f.id, label: fieldLabel( f ) } ) ) ] }
					/>
					<Button disabled={ ! choice } onClick={ () => {
						const f = fields.find( ( x ) => x.id === choice );
						if ( f ) {
							set( f.id, [ ...( f.logic || [] ), newRule( f.key ) ] );
							setSelected( f.id );
							setChoice( '' );
						}
					} }>{ __( 'Add', 'openforms' ) }</Button>
					{ picked && free.includes( picked ) && <Button icon="plus" onClick={ () => set( picked.id, [ newRule( picked.key ) ] ) }>{ sprintf( __( 'Add a rule for “%s”', 'openforms' ), fieldLabel( picked ) ) }</Button> }
				</div>
				{ ! ruled.length && <Empty icon="logic" title={ __( 'No rules yet', 'openforms' ) }>{ __( 'A rule shows, hides or requires a field depending on the other answers. For example: show “Company name” only when “I am a company” is yes.', 'openforms' ) }</Empty> }
				{ ordered.map( ( f ) => (
					<section key={ f.id } className={ 'of-section of-logic__field' + ( f.id === selected ? ' is-on' : '' ) }>
						<h2>{ fieldLabel( f ) }</h2>
						{ f.logic.map( ( rule, i ) => {
							const update = ( patch ) => set( f.id, f.logic.map( ( r, n ) => ( n === i ? { ...r, ...patch } : r ) ), f.id + 'rule' + i );
							const action = ACTIONS().find( ( a ) => a.value === rule.action ) || ACTIONS()[ 0 ];
							return (
								<div key={ i } className="of-logic__rule">
									<p className="of-logic__sentence">{ action.short } <strong>{ sentence( rule.when, fields ) }</strong></p>
									<div className="of-logic__head">
										<Select label={ __( 'What happens', 'openforms' ) } value={ rule.action } onChange={ ( v ) => update( { action: v } ) } options={ ACTIONS().filter( ( a ) => a.value !== 'set' || fieldType( f.type ).group !== 'consent' ) } />
										{ rule.action === 'set' && ( isNumeric( f ) ? (
											<label className="of-field">
												<span>{ __( 'Value to fill in', 'openforms' ) }</span>
												<NumberBox value={ rule.value } onChange={ ( v ) => update( { value: v } ) } />
											</label>
										) : <Text label={ __( 'Value to fill in', 'openforms' ) } value={ rule.value } onChange={ ( v ) => update( { value: v } ) } /> ) }
										<Button small kind="ghost" icon="trash" onClick={ () => set( f.id, f.logic.filter( ( r, n ) => n !== i ) ) } aria-label={ sprintf( __( 'Delete this rule of %s', 'openforms' ), fieldLabel( f ) ) } />
									</div>
									<Group group={ rule.when || emptyGroup( fields, f.key ) } fields={ fields } exclude={ f.key } onChange={ ( when ) => update( { when } ) } />
								</div>
							);
						} ) }
						<Button small icon="plus" onClick={ () => set( f.id, [ ...f.logic, newRule( f.key ) ] ) }>{ __( 'Another action', 'openforms' ) }</Button>
					</section>
				) ) }
			</div>
			<Tester doc={ doc } />
		</div>
	);
}
