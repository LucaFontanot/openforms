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
		<div className="of-stats-bar">
			<Select label={ __( 'Entries', 'openforms' ) } value={ filters.status } onChange={ ( v ) => onChange( { status: v } ) } options={ [
				{ value: '', label: __( 'All in the inbox', 'openforms' ) },
				{ value: 'new', label: __( 'New', 'openforms' ) },
				{ value: 'read', label: __( 'Read', 'openforms' ) },
				{ value: 'archived', label: __( 'Archived', 'openforms' ) },
			] } />
			{ ( choices.length > 0 || filters.field ) && <Select label={ __( 'Only who answered', 'openforms' ) } value={ filters.field } onChange={ ( v ) => onChange( { field: v, value: '' } ) } options={ [ { value: '', label: __( 'Any question', 'openforms' ) }, ...choices.map( ( c ) => ( { value: c.key, label: c.label } ) ) ] } /> }
			{ question && <Select label={ __( 'With this answer', 'openforms' ) } value={ filters.value } onChange={ ( v ) => onChange( { value: v } ) } options={ [ { value: '', label: __( 'Choose an answer…', 'openforms' ) }, ...question.options ] } /> }
			{ ( filters.status || filters.field ) && <Button kind="ghost" onClick={ () => onChange( { status: '', field: '', value: '' } ) }>{ __( 'Clear', 'openforms' ) }</Button> }
		</div>
	);
}

const Facts = ( { facts } ) => <dl className="of-facts">{ facts.map( ( [ name, value ] ) => <div key={ name }><dt>{ name }</dt><dd>{ value }</dd></div> ) }</dl>;

// Columns while their names are short, else bars with the names in full.
function Series( { card, onPick } ) {
	const short = card.series.every( ( b ) => b.label.length <= 8 );
	const unit = __( 'answers', 'openforms' );
	if ( card.series.length <= 12 && ! short ) {
		return <Bars caption={ card.label } rows={ card.series } of={ card.rows } onPick={ onPick } />;
	}
	return (
		<Fragment>
			<Columns label={ sprintf( __( '%s: how the answers are spread. Use the arrow keys to read each column.', 'openforms' ), card.label ) } bars={ card.series } name={ unit } />
			<AsTable caption={ card.label } head={ [ __( 'Answer', 'openforms' ), __( 'How many', 'openforms' ), __( 'Share', 'openforms' ) ] } rows={ card.series.map( ( b ) => [ b.label, num( b.n ), percent( b.n, card.rows ) ] ) } />
		</Fragment>
	);
}

const Places = ( { places, caption } ) => (
	<table className="of-bars">
		<caption className="screen-reader-text">{ caption }</caption>
		<thead><tr><th scope="col">{ __( 'Choice', 'openforms' ) }</th><th scope="col">{ __( 'Average place', 'openforms' ) }</th><th scope="col">{ __( 'Times first', 'openforms' ) }</th></tr></thead>
		<tbody>
			{ places.map( ( p, i ) => (
				<tr key={ i }>
					<th scope="row">{ p.label }<span className="of-bars__bar" aria-hidden="true"><i style={ { inlineSize: Math.max( 4, ( 100 * ( places.length + 1 - p.average ) ) / places.length ) + '%' } } /></span></th>
					<td>{ p.text }</td>
					<td>{ num( p.first ) }</td>
				</tr>
			) ) }
		</tbody>
	</table>
);

const Latest = ( { title, latest } ) => (
	<div className="of-latest">
		<h3>{ title }</h3>
		<ul>{ latest.map( ( t, i ) => <li key={ i }><p>{ t.text }</p><a href={ screen( 'openforms-entries', { entry: t.entry } ) }>{ formatDate( t.date ) }<span className="screen-reader-text"> { sprintf( __( 'Entry %d', 'openforms' ), t.entry ) }</span></a></li> ) }</ul>
	</div>
);

function Card( { card, read, onPick } ) {
	const pick = onPick && ( ( value ) => onPick( card.key, value ) );
	const wide = card.kind === 'matrix' || ( card.kind === 'text' && card.answered > 0 );
	return (
		<section className={ cx( 'of-section of-answer', wide && 'is-wide' ) }>
			<div className="of-answer__head">
				<h2>{ card.group && <small>{ card.group }</small> }{ card.label }</h2>
				<p className="of-muted">
					{ sprintf( __( '%1$s of %2$s answered (%3$s)', 'openforms' ), num( card.answered ), num( read ), percent( card.answered, read ) ) }
					{ card.rows > card.answered && <span> { sprintf( _n( '%s row', '%s rows', card.rows, 'openforms' ), num( card.rows ) ) }</span> }
					{ card.gone && <span> { __( 'Not in the form any more.', 'openforms' ) }</span> }
				</p>
			</div>
			{ ! card.answered && <p className="of-muted">{ __( 'No answers yet.', 'openforms' ) }</p> }
			{ card.nps && (
				<div className="of-nps">
					<p><strong>{ card.nps.score > 0 ? '+' + num( card.nps.score ) : num( card.nps.score ) }</strong> { __( 'Recommendation score (NPS), from -100 to +100', 'openforms' ) }</p>
					<Split caption={ __( 'Who would recommend', 'openforms' ) } parts={ card.nps.groups } />
				</div>
			) }
			{ card.facts && <Facts facts={ card.facts } /> }
			{ card.bars && <Bars caption={ card.label } rows={ card.bars } of={ card.rows } onPick={ pick } /> }
			{ card.more > 0 && <p className="of-muted">{ sprintf( _n( 'And %s more answer.', 'And %s more answers.', card.more, 'openforms' ), num( card.more ) ) }</p> }
			{ card.series && <Series card={ card } onPick={ pick } /> }
			{ card.places && <Places places={ card.places } caption={ card.label } /> }
			{ card.table && <Matrix table={ card.table } caption={ card.label } /> }
			{ card.words && card.words.length > 0 && (
				<div className="of-words">
					<h3>{ __( 'Words used most', 'openforms' ) }</h3>
					<ul>{ card.words.map( ( w ) => <li key={ w.label }>{ w.label } <b>{ num( w.n ) }</b></li> ) }</ul>
				</div>
			) }
			{ card.latest && card.latest.length > 0 && <Latest title={ card.kind === 'text' ? __( 'Latest answers', 'openforms' ) : __( 'Written under "Other"', 'openforms' ) } latest={ card.latest } /> }
			{ card.kind === 'count' && card.answered > 0 && <p className="of-muted">{ __( 'These answers are different for everyone: read them in the entries.', 'openforms' ) }</p> }
		</section>
	);
}

export function Answers( { data, filtered, onPick } ) {
	const own = data.filters.map( ( f ) => f.key );
	if ( ! data.total ) {
		return (
			<Section>
				<Empty icon="inbox" title={ filtered ? __( 'No entries fit these filters', 'openforms' ) : __( 'No entries yet', 'openforms' ) }>
					{ filtered ? __( 'Choose a longer period or clear the filters.', 'openforms' ) : __( 'When people send this form, their answers are summed up here.', 'openforms' ) }
				</Empty>
			</Section>
		);
	}
	return (
		<Fragment>
			{ data.read < data.total && <Notice>{ sprintf( __( 'There are %1$s entries: these are the answers of the newest %2$s. Choose a shorter period to see the others.', 'openforms' ), num( data.total ), num( data.read ) ) }</Notice> }
			<p className="of-answers__sum" role="status"><strong>{ sprintf( _n( '%s entry', '%s entries', data.read, 'openforms' ), num( data.read ) ) }</strong>{ data.hidden > 0 && <span className="of-muted"> { sprintf( _n( '%d question marked as sensitive is not shown.', '%d questions marked as sensitive are not shown.', data.hidden, 'openforms' ), data.hidden ) }</span> }</p>
			<div className="of-answers">
				{ data.cards.map( ( c ) => <Card key={ c.key } card={ c } read={ data.read } onPick={ own.includes( c.key ) ? onPick : undefined } /> ) }
			</div>
			{ ! data.cards.length && <Section><Empty icon="forms" title={ __( 'Nothing to sum up', 'openforms' ) }>{ __( 'This form has no questions that can be shown here.', 'openforms' ) }</Empty></Section> }
		</Fragment>
	);
}
