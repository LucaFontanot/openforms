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
		return <span className="lbf-a-muted">{ __( 'No answer', 'liberonda-forms' ) }</span>;
	}
	// A password is stored as bullets: there is nothing to show.
	if ( field.type === 'password' ) {
		return <span aria-label={ __( 'Hidden', 'liberonda-forms' ) }>••••••</span>;
	}
	if ( field.sensitive && ! shown ) {
		return (
			<span className="lbf-a-row">
				<span aria-label={ __( 'Hidden', 'liberonda-forms' ) }>••••••</span>
				<Button small onClick={ () => setShown( true ) }>{ __( 'Show', 'liberonda-forms' ) }<span className="screen-reader-text"> { label }</span></Button>
			</span>
		);
	}
	return <span className="lbf-a-cell" dir="auto">{ text }</span>;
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
		speak( sprintf( __( 'Position %1$d of %2$d', 'liberonda-forms' ), at + step + 1, next.length ) );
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
		<Modal title={ __( 'Columns of this list', 'liberonda-forms' ) } onClose={ onClose } error={ error } footer={ (
			<Fragment>
				<Button kind="ghost" disabled={ busy } onClick={ () => save( null ) }>{ __( 'Back to the usual ones', 'liberonda-forms' ) }</Button>
				<Button onClick={ onClose }>{ __( 'Cancel', 'liberonda-forms' ) }</Button>
				<Button kind="primary" busy={ busy } onClick={ () => save( picked ) }>{ __( 'Show these', 'liberonda-forms' ) }</Button>
			</Fragment>
		) }>
			<p className="lbf-a-muted">{ __( 'Your choice is yours only: other people keep theirs.', 'liberonda-forms' ) }</p>
			<ul className="lbf-a-columns">
				{ rows.map( ( a ) => {
					const at = picked.indexOf( a.key );
					return (
						<li key={ a.key }>
							<Check label={ a.sensitive ? sprintf( __( '%s (sensitive)', 'liberonda-forms' ), a.label ) : a.label } checked={ at >= 0 } onChange={ ( on ) => setPicked( on ? [ ...picked, a.key ] : picked.filter( ( k ) => k !== a.key ) ) } />
							{ at >= 0 && (
								<span className="lbf-a-row">
									<Button small kind="ghost" icon="up" aria-disabled={ at === 0 } onClick={ () => at > 0 && move( a.key, -1 ) } aria-label={ sprintf( __( 'Move %s earlier', 'liberonda-forms' ), a.label ) } />
									<Button small kind="ghost" icon="down" aria-disabled={ at === picked.length - 1 } onClick={ () => at < picked.length - 1 && move( a.key, 1 ) } aria-label={ sprintf( __( 'Move %s later', 'liberonda-forms' ), a.label ) } />
								</span>
							) }
						</li>
					);
				} ) }
			</ul>
		</Modal>
	);
}
