// The answers shown as columns in the list of entries of one form: each person their own.
import { h, Fragment, useState, useEffect, __, sprintf, speak } from '../wp';
import { get, put } from '../api';
import { errorText } from '../hooks';
import { Button, Check, Modal } from '../ui';
import { asText } from './entry-bits';

export function useColumns( formId ) {
	const [ data, setData ] = useState( null );
	useEffect( () => {
		setData( null );
		if ( formId ) {
			get( `/columns/${ formId }` ).then( setData, () => {} );
		}
	}, [ formId ] );
	const shown = data && String( data.form ?.id ?? data.form ) === String( formId ) ? data : null;
	return [ shown, setData ];
}

function Cell( { field, label } ) {
	const [ shown, setShown ] = useState( false );
	const text = field ? field.text || asText( field.value ) : '';
	if ( ! text ) {
		return <span className="of-muted">{ __( 'No answer', 'openforms' ) }</span>;
	}
	// A password is stored as bullets: there is nothing to show.
	if ( field.type === 'password' ) {
		return <span aria-label={ __( 'Hidden', 'openforms' ) }>••••••</span>;
	}
	if ( field.sensitive && ! shown ) {
		return (
			<span className="of-row">
				<span aria-label={ __( 'Hidden', 'openforms' ) }>••••••</span>
				<Button small onClick={ () => setShown( true ) }>{ __( 'Show', 'openforms' ) }<span className="screen-reader-text"> { label }</span></Button>
			</span>
		);
	}
	return <span className="of-cell" dir="auto">{ text }</span>;
}

export const answerColumns = ( data ) => ( data ? data.columns : [] ).map( ( key ) => {
	const known = data.available.find( ( a ) => a.key === key ) || {};
	const label = known.label || key;
	return { key: 'answer-' + key, label, render: ( entry ) => <Cell label={ label } field={ ( entry.fields || [] ).find( ( f ) => f.key === key ) } /> };
} );

export function ChooseColumns( { formId, data, onSaved, onClose } ) {
	const [ picked, setPicked ] = useState( data.columns );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	// The chosen ones first, in their order; then the others.
	const rows = [ ...picked.map( ( k ) => data.available.find( ( a ) => a.key === k ) ).filter( Boolean ), ...data.available.filter( ( a ) => ! picked.includes( a.key ) ) ];
	const move = ( key, step ) => {
		const next = picked.slice();
		const at = next.indexOf( key );
		next.splice( at, 1 );
		next.splice( at + step, 0, key );
		setPicked( next );
		speak( sprintf( __( 'Position %1$d of %2$d', 'openforms' ), at + step + 1, next.length ) );
	};
	const save = async ( keys ) => {
		setBusy( true );
		setError( '' );
		try {
			onSaved( await put( `/columns/${ formId }`, { keys } ) );
			onClose();
		} catch ( e ) {
			setError( errorText( e ) );
			setBusy( false );
		}
	};
	return (
		<Modal title={ __( 'Columns of this list', 'openforms' ) } onClose={ onClose } error={ error } footer={ (
			<Fragment>
				<Button kind="ghost" disabled={ busy } onClick={ () => save( null ) }>{ __( 'Back to the usual ones', 'openforms' ) }</Button>
				<Button onClick={ onClose }>{ __( 'Cancel', 'openforms' ) }</Button>
				<Button kind="primary" busy={ busy } onClick={ () => save( picked ) }>{ __( 'Show these', 'openforms' ) }</Button>
			</Fragment>
		) }>
			<p className="of-muted">{ __( 'Your choice is yours only: other people keep theirs.', 'openforms' ) }</p>
			<ul className="of-columns">
				{ rows.map( ( a ) => {
					const at = picked.indexOf( a.key );
					return (
						<li key={ a.key }>
							<Check label={ a.sensitive ? sprintf( __( '%s (sensitive)', 'openforms' ), a.label ) : a.label } checked={ at >= 0 } onChange={ ( on ) => setPicked( on ? [ ...picked, a.key ] : picked.filter( ( k ) => k !== a.key ) ) } />
							{ at >= 0 && (
								<span className="of-row">
									<Button small kind="ghost" icon="up" aria-disabled={ at === 0 } onClick={ () => at > 0 && move( a.key, -1 ) } aria-label={ sprintf( __( 'Move %s earlier', 'openforms' ), a.label ) } />
									<Button small kind="ghost" icon="down" aria-disabled={ at === picked.length - 1 } onClick={ () => at < picked.length - 1 && move( a.key, 1 ) } aria-label={ sprintf( __( 'Move %s later', 'openforms' ), a.label ) } />
								</span>
							) }
						</li>
					);
				} ) }
			</ul>
		</Modal>
	);
}
