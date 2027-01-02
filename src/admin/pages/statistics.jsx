// How many people see, start and send the forms, and what they answer.
import { h, Fragment, useState, useEffect, __, sprintf } from '../wp';
import { boot, screen } from '../api';
import { useLoad } from '../hooks';
import { Page, Tabs, useTab, Button, Loaded, Notice, Empty, Select } from '../ui';
import { PeriodBar, periodOf } from '../stats/period';
import { Visits } from '../stats/visits';
import { Answers, AnswerFilters } from '../stats/answers';

const KEEP = [ 'form_id', 'range', 'from', 'to', 'status', 'field', 'value' ];

const readFilters = () => {
	const params = new URLSearchParams( window.location.search );
	return Object.fromEntries( KEEP.map( ( k ) => [ k, params.get( k ) || '' ] ) );
};

const csvUrl = ( what, query ) => {
	const url = new URL( boot().modules.stats.csv, window.location.href );
	url.searchParams.set( 'what', what );
	Object.entries( query ).forEach( ( [ k, v ] ) => v !== '' && url.searchParams.set( k, v ) );
	return url.toString();
};

export function StatisticsPage() {
	const [ filters, setFilters ] = useState( readFilters );
	const [ hash, setTab ] = useTab( 'visits' );
	const tab = hash === 'answers' ? 'answers' : 'visits';
	const forms = useLoad( '/forms/names' );
	const list = Array.isArray( forms.data ) ? forms.data : ( forms.data && ( forms.data.items || forms.data.forms ) ) || [];
	const update = ( patch ) => setFilters( ( old ) => ( {
		...old,
		// The questions of one form are not those of another.
		...( patch.form_id !== undefined ? { field: '', value: '' } : {} ),
		...patch,
	} ) );
	useEffect( () => {
		const url = new URL( window.location.href );
		KEEP.forEach( ( k ) => ( filters[ k ] ? url.searchParams.set( k, filters[ k ] ) : url.searchParams.delete( k ) ) );
		window.history.replaceState( null, '', url );
	}, [ filters ] );

	const period = periodOf( filters, tab === 'answers' );
	const query = { form: filters.form_id, from: period.from, to: period.to };
	const asked = tab === 'answers' ? { ...query, status: filters.status, ...( filters.field && filters.value ? { field: filters.field, value: filters.value } : {} ) } : query;
	const ready = ! period.error && ( tab === 'visits' || filters.form_id );
	const name = ( list.find( ( f ) => String( f.id ) === filters.form_id ) || {} ).title;

	return (
		<Page
			title={ __( 'Statistics', 'liberonda-forms' ) }
			intro={ tab === 'answers' ? __( 'What people answered, question by question.', 'liberonda-forms' ) : __( 'How many people see your forms, begin to fill them in and send them.', 'liberonda-forms' ) }
			actions={ ready && (
				<Fragment>
					<Button icon="download" href={ csvUrl( tab, asked ) }>{ __( 'Download as CSV', 'liberonda-forms' ) }</Button>
					<Button onClick={ () => window.print() }>{ __( 'Print', 'liberonda-forms' ) }</Button>
				</Fragment>
			) }
		>
			<Tabs label={ __( 'Statistics', 'liberonda-forms' ) } value={ tab } onChange={ setTab } tabs={ [
				{ id: 'visits', label: __( 'Visits', 'liberonda-forms' ), icon: 'chart' },
				{ id: 'answers', label: __( 'Answers', 'liberonda-forms' ), icon: 'inbox' },
			] } />
			<div className="lbf-a-stats-bar">
				<Select label={ __( 'Form', 'liberonda-forms' ) } value={ filters.form_id } onChange={ ( v ) => update( { form_id: v } ) } options={ [
					{ value: '', label: tab === 'answers' ? __( 'Choose a form…', 'liberonda-forms' ) : __( 'All forms', 'liberonda-forms' ) },
					...list.map( ( f ) => ( { value: String( f.id ), label: f.title || sprintf( __( 'Form %d', 'liberonda-forms' ), f.id ) } ) ),
				] } />
				<PeriodBar filters={ filters } period={ period } all={ tab === 'answers' } onChange={ update } />
				{ filters.form_id && boot().can.manage_forms && <a className="lbf-a-stats-bar__link" href={ screen( 'liberonda-forms', { form: filters.form_id } ) }>{ __( 'Open the form', 'liberonda-forms' ) }</a> }
			</div>
			<p className="lbf-a-stats-printed">{ [ name || ( tab === 'visits' ? __( 'All forms', 'liberonda-forms' ) : '' ), period.words ].filter( Boolean ).join( ', ' ) }</p>
			{ period.error && <Notice tone="warn"><span role="alert">{ period.error }</span></Notice> }
			{ tab === 'answers' && ! filters.form_id && ! period.error && (
				<Empty icon="forms" title={ __( 'Choose a form', 'liberonda-forms' ) }>{ __( 'Each question of the form gets a card with its answers summed up.', 'liberonda-forms' ) }</Empty>
			) }
			{ ready && tab === 'visits' && <VisitsOf key="visits" query={ query } /> }
			{ ready && tab === 'answers' && <AnswersOf key="answers" query={ asked } filters={ filters } update={ update } /> }
		</Page>
	);
}

function VisitsOf( { query } ) {
	const state = useLoad( '/statistics', query );
	return <div className={ state.stale ? 'lbf-a-stats is-stale' : 'lbf-a-stats' } aria-busy={ state.stale }><Loaded state={ state } lines={ 8 }>{ ( data ) => <Visits data={ data } /> }</Loaded></div>;
}

function AnswersOf( { query, filters, update } ) {
	const state = useLoad( '/statistics/answers', query );
	// The choices stay while the next answer is on its way.
	const choices = state.data && String( state.data.form ) === String( query.form ) ? state.data.filters : [];
	return (
		<Fragment>
			<AnswerFilters filters={ filters } choices={ choices } onChange={ update } />
			<div className={ state.stale ? 'lbf-a-stats is-stale' : 'lbf-a-stats' } aria-busy={ state.stale }>
				<Loaded state={ state } lines={ 8 }>{ ( data ) => <Answers data={ data } filtered={ !! ( query.from || query.to || query.status || query.field ) } onPick={ ( field, value ) => update( { field, value } ) } /> }</Loaded>
			</div>
		</Fragment>
	);
}
