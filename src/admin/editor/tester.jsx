// Fill in sample answers and see which rule fired, and why. The server decides.
import { h, Fragment, useState, useEffect, __, sprintf } from '../wp';
import { post } from '../api';
import { errorText } from '../hooks';
import { Badge, Check } from '../ui';
import { fieldType, fieldLabel } from './model';
import { OPERATORS, choicesOf, ruleLabel } from './rules';
import { isNumeric, written } from './number';
import { NumberBox } from './number-box';
import { flat, groupOf, level } from './inside';

const used = ( doc ) => {
	const keys = new Set();
	const walk = ( g ) => ( ( g && g.rules ) || [] ).forEach( ( r ) => ( r.rules ? walk( r ) : keys.add( r.field + '|' + ( r.part || '' ) ) ) );
	flat( doc.fields ).forEach( ( f ) => {
		( f.logic || [] ).forEach( ( r ) => walk( r.when ) );
		( f.options || [] ).forEach( ( o ) => walk( o.when ) );
	} );
	return keys;
};

function Sample( { field, part, value, onChange } ) {
	const label = ruleLabel( field ) + ( part ? ' (' + ( fieldType( field.type ).parts[ part ] || part ) + ')' : '' );
	const choices = choicesOf( field, part );
	if ( choices && ( field.type === 'checkboxes' || field.type === 'multiselect' ) ) {
		const list = value || [];
		return (
			<fieldset className="of-field">
				<legend>{ label }</legend>
				{ choices.map( ( c ) => <Check key={ c.value } label={ c.label } checked={ list.includes( c.value ) } onChange={ ( on ) => onChange( on ? [ ...list, c.value ] : list.filter( ( v ) => v !== c.value ) ) } /> ) }
			</fieldset>
		);
	}
	return (
		<label className="of-field">
			<span>{ label }</span>
			{ isNumeric( field ) ? <NumberBox value={ value || '' } onChange={ onChange } /> : choices ? (
				<select className="of-input of-select" value={ value || '' } onChange={ ( e ) => onChange( e.target.value ) }>
					<option value="">{ __( 'No answer', 'openforms' ) }</option>
					{ choices.map( ( c ) => <option key={ c.value } value={ c.value }>{ c.label }</option> ) }
				</select>
			) : (
				<input className="of-input" type={ field.type === 'date' ? 'date' : 'text' } value={ value || '' } onChange={ ( e ) => onChange( e.target.value ) } />
			) }
		</label>
	);
}

export function Tester( { doc: form } ) {
	// One row of each group is tried, as if its fields were in the form.
	const doc = { ...form, fields: level( form.fields ) };
	const shownIn = ( f, state ) => {
		const group = groupOf( form.fields, f.id );
		return ! group || ! state[ group.key ] || state[ group.key ].visible;
	};
	const [ values, setValues ] = useState( {} );
	const [ state, setState ] = useState( null );
	const [ error, setError ] = useState( '' );
	const refs = [ ...used( doc ) ].map( ( k ) => k.split( '|' ) );
	const inputs = refs.map( ( [ key, part ] ) => ( { part, field: doc.fields.find( ( f ) => f.key === key ) } ) ).filter( ( i ) => i.field );
	const ruled = doc.fields.filter( ( f ) => ( f.logic || [] ).length );
	const body = JSON.stringify( { doc, values } );

	useEffect( () => {
		if ( ! ruled.length ) {
			return undefined;
		}
		let live = true;
		const timer = window.setTimeout( () => {
			post( '/logic', { doc, values } ).then(
				( result ) => live && ( setState( result.state || result ), setError( '' ) ),
				( e ) => live && setError( errorText( e ) )
			);
		}, 350 );
		return () => {
			live = false;
			window.clearTimeout( timer );
		};
	}, [ body ] );

	const set = ( field, part, v ) => setValues( ( all ) => ( { ...all, [ field.key ]: part ? { ...( all[ field.key ] || {} ), [ part ]: v } : v } ) );

	const why = ( r ) => {
		const field = doc.fields.find( ( f ) => f.key === r.field );
		const choices = field && choicesOf( field, r.part );
		const show = ( v ) => [].concat( v ?? '' ).map( ( x ) => ( ( choices && choices.find( ( c ) => c.value === x ) ) || { label: isNumeric( field ) ? written( x ) : x } ).label ).join( ', ' );
		const op = ( OPERATORS().find( ( o ) => o.value === r.op ) || { label: r.op } ).label;
		const actual = r.actual === '' || r.actual === null || ( Array.isArray( r.actual ) && ! r.actual.length ) ? __( 'empty', 'openforms' ) : typeof r.actual === 'object' && ! Array.isArray( r.actual ) ? Object.values( r.actual ).filter( Boolean ).join( ' ' ) : show( r.actual );
		return sprintf( __( '%1$s %2$s %3$s: the answer is %4$s', 'openforms' ), field ? ruleLabel( field ) : r.field, op, r.value === '' || r.value === null ? '' : '“' + show( r.value ) + '”', actual );
	};

	return (
		<aside className="of-tester" aria-label={ __( 'Try the rules', 'openforms' ) }>
			<h2>{ __( 'Try the rules', 'openforms' ) }</h2>
			{ ! ruled.length ? (
				<p className="of-muted">{ __( 'When you add a rule, you can fill in sample answers here and see what happens.', 'openforms' ) }</p>
			) : (
				<Fragment>
					<p className="of-muted">{ __( 'Fill in sample answers. Nothing is saved.', 'openforms' ) }</p>
					<div className="of-stack">{ inputs.map( ( i ) => <Sample key={ i.field.id + i.part } field={ i.field } part={ i.part } value={ i.part ? ( values[ i.field.key ] || {} )[ i.part ] : values[ i.field.key ] } onChange={ ( v ) => set( i.field, i.part, v ) } /> ) }</div>
					{ error && <p className="of-tester__error" role="alert">{ error }</p> }
					<div className="of-tester__out" aria-live="polite">
						<h3>{ __( 'What the visitor gets', 'openforms' ) }</h3>
						{ state && ruled.map( ( f ) => {
							const own = state[ f.key ];
							if ( ! own ) {
								return null;
							}
							const s = shownIn( f, state ) ? own : { ...own, visible: false, required: false };
							return (
								<div key={ f.id } className="of-tester__field" data-of-key={ f.key }>
									<p><strong>{ fieldLabel( f ) }</strong></p>
									<p className="of-row">
										<Badge tone={ s.visible ? 'ok' : 'neutral' }>{ s.visible ? __( 'Visible', 'openforms' ) : __( 'Hidden', 'openforms' ) }</Badge>
										{ s.required && <Badge tone="warn">{ __( 'Required', 'openforms' ) }</Badge> }
										{ s.disabled && <Badge tone="neutral">{ __( 'Locked', 'openforms' ) }</Badge> }
										{ ( f.logic || [] ).some( ( r ) => r.action === 'set' ) && <Badge tone="info">{ sprintf( __( 'Value: %s', 'openforms' ), [].concat( s.value ?? '' ).map( ( x ) => ( isNumeric( f ) ? written( x ) : x ) ).join( ', ' ) ) }</Badge> }
									</p>
									<ul>
										{ ( s.reasons || [] ).map( ( reason, n ) => (
											<li key={ n }>
												<span>{ reason.result ? __( 'Rule applies', 'openforms' ) : __( 'Rule does not apply', 'openforms' ) }: { ( ACTIONS_SHORT()[ reason.action ] ) }</span>
												<ul>{ ( reason.rules || [] ).map( ( r, x ) => <li key={ x } className={ r.result ? 'is-yes' : 'is-no' }><b>{ r.result ? __( 'Yes', 'openforms' ) : __( 'No', 'openforms' ) }</b> { why( r ) }</li> ) }</ul>
											</li>
										) ) }
									</ul>
								</div>
							);
						} ) }
					</div>
				</Fragment>
			) }
		</aside>
	);
}

const ACTIONS_SHORT = () => ( { show: __( 'show', 'openforms' ), hide: __( 'hide', 'openforms' ), require: __( 'require', 'openforms' ), disable: __( 'lock', 'openforms' ), set: __( 'fill in', 'openforms' ) } );
