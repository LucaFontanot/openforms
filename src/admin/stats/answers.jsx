// The tab "Answers": a card for each question, as its type asks for.
import { h, Fragment, __, _n, sprintf } from '../wp';
import { screen } from '../api';
import { Section, Notice, Empty, Button, Select, cx, formatDate } from '../ui';
import { Columns, AsTable } from './plot';
import { Bars, Matrix, Split } from './bars';
import { num, percent } from './format';

export function AnswerFilters( { filters, choices, onChange } ) {
	const question = choices.find( ( c ) => c.key === filters.field );
	return (
		<div className="lbf-a-stats-bar">
			<Select label={ __( 'Entries', 'liberonda-forms' ) } value={ filters.status } onChange={ ( v ) => onChange( { status: v } ) } options={ [
				{ value: '', label: __( 'All in the inbox', 'liberonda-forms' ) },
				{ value: 'new', label: __( 'New', 'liberonda-forms' ) },
				{ value: 'read', label: __( 'Read', 'liberonda-forms' ) },
				{ value: 'archived', label: __( 'Archived', 'liberonda-forms' ) },
			] } />
			{ ( choices.length > 0 || filters.field ) && <Select label={ __( 'Only who answered', 'liberonda-forms' ) } value={ filters.field } onChange={ ( v ) => onChange( { field: v, value: '' } ) } options={ [ { value: '', label: __( 'Any question', 'liberonda-forms' ) }, ...choices.map( ( c ) => ( { value: c.key, label: c.label } ) ) ] } /> }
			{ question && <Select label={ __( 'With this answer', 'liberonda-forms' ) } value={ filters.value } onChange={ ( v ) => onChange( { value: v } ) } options={ [ { value: '', label: __( 'Choose an answer…', 'liberonda-forms' ) }, ...question.options ] } /> }
			{ ( filters.status || filters.field ) && <Button kind="ghost" onClick={ () => onChange( { status: '', field: '', value: '' } ) }>{ __( 'Clear', 'liberonda-forms' ) }</Button> }
		</div>
	);
}

const Facts = ( { facts } ) => <dl className="lbf-a-facts">{ facts.map( ( [ name, value ] ) => <div key={ name }><dt>{ name }</dt><dd>{ value }</dd></div> ) }</dl>;

// Columns while their names are short, else bars with the names in full.
function Series( { card, onPick } ) {
	const short = card.series.every( ( b ) => b.label.length <= 8 );
	const unit = __( 'answers', 'liberonda-forms' );
	if ( card.series.length <= 12 && ! short ) {
		return <Bars caption={ card.label } rows={ card.series } of={ card.rows } onPick={ onPick } />;
	}
	return (
		<Fragment>
			<Columns label={ sprintf( __( '%s: how the answers are spread. Use the arrow keys to read each column.', 'liberonda-forms' ), card.label ) } bars={ card.series } name={ unit } />
			<AsTable caption={ card.label } head={ [ __( 'Answer', 'liberonda-forms' ), __( 'How many', 'liberonda-forms' ), __( 'Share', 'liberonda-forms' ) ] } rows={ card.series.map( ( b ) => [ b.label, num( b.n ), percent( b.n, card.rows ) ] ) } />
		</Fragment>
	);
}

const Places = ( { places, caption } ) => (
	<table className="lbf-a-bars">
		<caption className="screen-reader-text">{ caption }</caption>
		<thead><tr><th scope="col">{ __( 'Choice', 'liberonda-forms' ) }</th><th scope="col">{ __( 'Average place', 'liberonda-forms' ) }</th><th scope="col">{ __( 'Times first', 'liberonda-forms' ) }</th></tr></thead>
		<tbody>
			{ places.map( ( p, i ) => (
				<tr key={ i }>
					<th scope="row">{ p.label }<span className="lbf-a-bars__bar" aria-hidden="true"><i style={ { inlineSize: Math.max( 4, ( 100 * ( places.length + 1 - p.average ) ) / places.length ) + '%' } } /></span></th>
					<td>{ p.text }</td>
					<td>{ num( p.first ) }</td>
				</tr>
			) ) }
		</tbody>
	</table>
);

const Latest = ( { title, latest } ) => (
	<div className="lbf-a-latest">
		<h3>{ title }</h3>
		<ul>{ latest.map( ( t, i ) => <li key={ i }><p>{ t.text }</p><a href={ screen( 'liberonda-forms-entries', { entry: t.entry } ) }>{ formatDate( t.date ) }<span className="screen-reader-text"> { sprintf( __( 'Entry %d', 'liberonda-forms' ), t.entry ) }</span></a></li> ) }</ul>
	</div>
);

function Card( { card, read, onPick } ) {
	const pick = onPick && ( ( value ) => onPick( card.key, value ) );
	const wide = card.kind === 'matrix' || ( card.kind === 'text' && card.answered > 0 );
	return (
		<section className={ cx( 'lbf-a-section lbf-a-answer', wide && 'is-wide' ) }>
			<div className="lbf-a-answer__head">
				<h2>{ card.group && <small>{ card.group }</small> }{ card.label }</h2>
				<p className="lbf-a-muted">
					{ sprintf( __( '%1$s of %2$s answered (%3$s)', 'liberonda-forms' ), num( card.answered ), num( read ), percent( card.answered, read ) ) }
					{ card.rows > card.answered && <span> { sprintf( _n( '%s row', '%s rows', card.rows, 'liberonda-forms' ), num( card.rows ) ) }</span> }
					{ card.gone && <span> { __( 'Not in the form any more.', 'liberonda-forms' ) }</span> }
				</p>
			</div>
			{ ! card.answered && <p className="lbf-a-muted">{ __( 'No answers yet.', 'liberonda-forms' ) }</p> }
			{ card.nps && (
				<div className="lbf-a-nps">
					<p><strong>{ card.nps.score > 0 ? '+' + num( card.nps.score ) : num( card.nps.score ) }</strong> { __( 'Recommendation score (NPS), from -100 to +100', 'liberonda-forms' ) }</p>
					<Split caption={ __( 'Who would recommend', 'liberonda-forms' ) } parts={ card.nps.groups } />
				</div>
			) }
			{ card.facts && <Facts facts={ card.facts } /> }
			{ card.bars && <Bars caption={ card.label } rows={ card.bars } of={ card.rows } onPick={ pick } /> }
			{ card.more > 0 && <p className="lbf-a-muted">{ sprintf( _n( 'And %s more answer.', 'And %s more answers.', card.more, 'liberonda-forms' ), num( card.more ) ) }</p> }
			{ card.series && <Series card={ card } onPick={ pick } /> }
			{ card.places && <Places places={ card.places } caption={ card.label } /> }
			{ card.table && <Matrix table={ card.table } caption={ card.label } /> }
			{ card.words && card.words.length > 0 && (
				<div className="lbf-a-words">
					<h3>{ __( 'Words used most', 'liberonda-forms' ) }</h3>
					<ul>{ card.words.map( ( w ) => <li key={ w.label }>{ w.label } <b>{ num( w.n ) }</b></li> ) }</ul>
				</div>
			) }
			{ card.latest && card.latest.length > 0 && <Latest title={ card.kind === 'text' ? __( 'Latest answers', 'liberonda-forms' ) : __( 'Written under "Other"', 'liberonda-forms' ) } latest={ card.latest } /> }
			{ card.kind === 'count' && card.answered > 0 && <p className="lbf-a-muted">{ __( 'These answers are different for everyone: read them in the entries.', 'liberonda-forms' ) }</p> }
		</section>
	);
}

export function Answers( { data, filtered, onPick } ) {
	const own = data.filters.map( ( f ) => f.key );
	if ( ! data.total ) {
		return (
			<Section>
				<Empty icon="inbox" title={ filtered ? __( 'No entries fit these filters', 'liberonda-forms' ) : __( 'No entries yet', 'liberonda-forms' ) }>
					{ filtered ? __( 'Choose a longer period or clear the filters.', 'liberonda-forms' ) : __( 'When people send this form, their answers are summed up here.', 'liberonda-forms' ) }
				</Empty>
			</Section>
		);
	}
	return (
		<Fragment>
			{ data.read < data.total && <Notice>{ sprintf( __( 'There are %1$s entries: these are the answers of the newest %2$s. Choose a shorter period to see the others.', 'liberonda-forms' ), num( data.total ), num( data.read ) ) }</Notice> }
			<p className="lbf-a-answers__sum" role="status"><strong>{ sprintf( _n( '%s entry', '%s entries', data.read, 'liberonda-forms' ), num( data.read ) ) }</strong>{ data.hidden > 0 && <span className="lbf-a-muted"> { sprintf( _n( '%d question marked as sensitive is not shown.', '%d questions marked as sensitive are not shown.', data.hidden, 'liberonda-forms' ), data.hidden ) }</span> }</p>
			<div className="lbf-a-answers">
				{ data.cards.map( ( c ) => <Card key={ c.key } card={ c } read={ data.read } onPick={ own.includes( c.key ) ? onPick : undefined } /> ) }
			</div>
			{ ! data.cards.length && <Section><Empty icon="forms" title={ __( 'Nothing to sum up', 'liberonda-forms' ) }>{ __( 'This form has no questions that can be shown here.', 'liberonda-forms' ) }</Empty></Section> }
		</Fragment>
	);
}
