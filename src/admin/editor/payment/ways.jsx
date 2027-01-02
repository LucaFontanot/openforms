// How people can pay: what is ready first, the rest one click away.
import { h, __, sprintf } from '../../wp';
import { boot, screen } from '../../api';
import { Badge, Button } from '../../ui';
import { Mark } from '../../integrations/kit';
import { shop, currencyOf } from './kit';

const State = ( { way } ) => ( ! way.ready
	? <Badge tone="warn">{ __( 'Not connected', 'liberonda-forms' ) }</Badge>
	: way.offline
		? <Badge>{ __( 'You check it yourself', 'liberonda-forms' ) }</Badge>
		: way.mode === 'test'
			? <Badge tone="warn">{ __( 'Test: no money moves', 'liberonda-forms' ) }</Badge>
			: <Badge tone="ok">{ __( 'Live', 'liberonda-forms' ) }</Badge> );

const connect = ( id ) => screen( 'liberonda-forms-integrations', { service: id } );

export function Ways( { doc, set, put } ) {
	const all = shop().providers;
	const code = currencyOf( doc, set );
	const chosen = set.providers.filter( ( id ) => all[ id ] );
	const shown = [ ...chosen, ...Object.keys( all ).filter( ( id ) => all[ id ].ready && ! chosen.includes( id ) ) ];
	const others = Object.keys( all ).filter( ( id ) => ! shown.includes( id ) );
	const up = ( id ) => {
		const next = chosen.slice();
		const at = next.indexOf( id );
		next.splice( at, 1 );
		next.splice( at - 1, 0, id );
		put( { providers: next } );
	};
	const why = ( way ) => {
		if ( way.currencies.length && ! way.currencies.includes( code ) ) {
			return sprintf( __( 'It does not take %s, so nobody will see it.', 'liberonda-forms' ), code );
		}
		if ( set.repeat !== 'off' && ! way.repeats ) {
			return __( 'It cannot repeat a payment, so it is offered for single payments only.', 'liberonda-forms' );
		}
		return '';
	};
	return (
		<div className="lbf-a-stack">
			{ shown.length > 0 ? (
				<ul className="lbf-a-ways">
					{ shown.map( ( id ) => {
						const way = all[ id ];
						const on = chosen.includes( id );
						return (
							<li key={ id } className={ on ? 'is-on' : '' } data-lbf-a-way={ id }>
								<label>
									<input type="checkbox" checked={ on } onChange={ ( e ) => put( { providers: e.target.checked ? [ ...chosen, id ] : chosen.filter( ( x ) => x !== id ) } ) } />
									<Mark id={ id } size={ 32 } />
									<span><strong>{ way.name }</strong>{ on && why( way ) && <small>{ why( way ) }</small> }</span>
								</label>
								<State way={ way } />
								{ ! way.ready && boot().can.manage_settings && <Button small href={ connect( id ) }>{ __( 'Connect', 'liberonda-forms' ) }</Button> }
								{ on && chosen.length > 1 && <Button small kind="ghost" icon="up" disabled={ chosen[ 0 ] === id } onClick={ () => up( id ) } aria-label={ sprintf( __( 'Move %s up', 'liberonda-forms' ), way.name ) } title={ __( 'People see them in this order', 'liberonda-forms' ) } /> }
							</li>
						);
					} ) }
				</ul>
			) : <p className="lbf-a-muted">{ __( 'No way to pay is ready yet. Connect one: it takes a few minutes, and you can try everything without money first.', 'liberonda-forms' ) }</p> }
			{ others.length > 0 && (
				<details className="lbf-a-more" open={ ! shown.length || undefined }>
					<summary>{ __( 'Connect another way to pay', 'liberonda-forms' ) }</summary>
					{ boot().can.manage_settings ? (
						<ul className="lbf-a-ways lbf-a-ways--more">
							{ others.map( ( id ) => <li key={ id }><a href={ connect( id ) }><Mark id={ id } size={ 28 } /><span>{ all[ id ].name }</span></a></li> ) }
						</ul>
					) : <p className="lbf-a-muted">{ __( 'Ask who manages the settings of Liberonda Forms to connect it.', 'liberonda-forms' ) }</p> }
				</details>
			) }
		</div>
	);
}
