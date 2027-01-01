// How people can pay: what is ready first, the rest one click away.
import { h, __, sprintf } from '../../wp';
import { boot, screen } from '../../api';
import { Badge, Button } from '../../ui';
import { Mark } from '../../integrations/kit';
import { shop, currencyOf } from './kit';

const State = ( { way } ) => ( ! way.ready
	? <Badge tone="warn">{ __( 'Not connected', 'openforms' ) }</Badge>
	: way.offline
		? <Badge>{ __( 'You check it yourself', 'openforms' ) }</Badge>
		: way.mode === 'test'
			? <Badge tone="warn">{ __( 'Test: no money moves', 'openforms' ) }</Badge>
			: <Badge tone="ok">{ __( 'Live', 'openforms' ) }</Badge> );

const connect = ( id ) => screen( 'openforms-integrations', { service: id } );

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
			return sprintf( __( 'It does not take %s, so nobody will see it.', 'openforms' ), code );
		}
		if ( set.repeat !== 'off' && ! way.repeats ) {
			return __( 'It cannot repeat a payment, so it is offered for single payments only.', 'openforms' );
		}
		return '';
	};
	return (
		<div className="of-stack">
			{ shown.length > 0 ? (
				<ul className="of-ways">
					{ shown.map( ( id ) => {
						const way = all[ id ];
						const on = chosen.includes( id );
						return (
							<li key={ id } className={ on ? 'is-on' : '' } data-of-way={ id }>
								<label>
									<input type="checkbox" checked={ on } onChange={ ( e ) => put( { providers: e.target.checked ? [ ...chosen, id ] : chosen.filter( ( x ) => x !== id ) } ) } />
									<Mark id={ id } size={ 32 } />
									<span><strong>{ way.name }</strong>{ on && why( way ) && <small>{ why( way ) }</small> }</span>
								</label>
								<State way={ way } />
								{ ! way.ready && boot().can.manage_settings && <Button small href={ connect( id ) }>{ __( 'Connect', 'openforms' ) }</Button> }
								{ on && chosen.length > 1 && <Button small kind="ghost" icon="up" disabled={ chosen[ 0 ] === id } onClick={ () => up( id ) } aria-label={ sprintf( __( 'Move %s up', 'openforms' ), way.name ) } title={ __( 'People see them in this order', 'openforms' ) } /> }
							</li>
						);
					} ) }
				</ul>
			) : <p className="of-muted">{ __( 'No way to pay is ready yet. Connect one: it takes a few minutes, and you can try everything without money first.', 'openforms' ) }</p> }
			{ others.length > 0 && (
				<details className="of-more" open={ ! shown.length || undefined }>
					<summary>{ __( 'Connect another way to pay', 'openforms' ) }</summary>
					{ boot().can.manage_settings ? (
						<ul className="of-ways of-ways--more">
							{ others.map( ( id ) => <li key={ id }><a href={ connect( id ) }><Mark id={ id } size={ 28 } /><span>{ all[ id ].name }</span></a></li> ) }
						</ul>
					) : <p className="of-muted">{ __( 'Ask who manages the settings of OpenForms to connect it.', 'openforms' ) }</p> }
				</details>
			) }
		</div>
	);
}
