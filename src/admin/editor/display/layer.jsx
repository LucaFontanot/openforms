// A form that opens over or beside the page: how it looks and what opens it.
import { h, Fragment, __ } from '../../wp';
import { Text, Switch, Choice, Num, Notice } from '../../ui';
import { Fold } from '../../ui/fold';
import { ImagePick } from '../../ui/media';
import { IconPicker } from '../../ui/icon-picker';
import { Rich } from '../mail/rich';
import { Pages, People, Often } from './audience';

const places = ( way ) => ( {
	popup: [ [ 'center', __( 'In the middle', 'liberonda-forms' ) ], [ 'top', __( 'At the top', 'liberonda-forms' ) ], [ 'bottom', __( 'At the bottom', 'liberonda-forms' ) ] ],
	slide: [ [ 'end', __( 'Right corner', 'liberonda-forms' ) ], [ 'start', __( 'Left corner', 'liberonda-forms' ) ] ],
	panel: [ [ 'end', __( 'Right side', 'liberonda-forms' ) ], [ 'start', __( 'Left side', 'liberonda-forms' ) ] ],
	bar: [ [ 'bottom', __( 'At the bottom', 'liberonda-forms' ) ], [ 'top', __( 'At the top', 'liberonda-forms' ) ] ],
}[ way ] || [] ).map( ( [ value, label ] ) => ( { value, label } ) );

const AUTO = [ 'after', 'scroll', 'leave', 'idle', 'seen' ];

// A trigger with the number or the text it needs, which is there only when it is on.
const When = ( { label, help, on, onChange, children } ) => (
	<div className="lbf-a-show__when">
		<Switch label={ label } help={ help } checked={ on } onChange={ onChange } />
		{ on && children && <div>{ children }</div> }
	</div>
);

export function LayerOptions( { show, put, text, id } ) {
	const { layer, opens, where } = show;
	const look = ( patch, tag ) => put( 'layer', patch, tag );
	const open = ( patch, tag ) => put( 'opens', patch, tag );
	const spots = places( layer.way );
	const covers = layer.way === 'popup' || layer.way === 'panel';
	const alone = AUTO.some( ( name ) => opens[ name ] );
	const nothing = where.pages !== 'links' && ! alone && ! opens.click && ! layer.button;
	return (
		<Fragment>
			<div className="lbf-a-show__pair">
				{ spots.length > 0 && <Choice label={ __( 'Place', 'liberonda-forms' ) } value={ layer.place || spots[ 0 ].value } onChange={ ( place ) => look( { place } ) } options={ spots } /> }
				{ layer.way !== 'bar' && <Choice label={ __( 'Size', 'liberonda-forms' ) } value={ layer.size } onChange={ ( size ) => look( { size } ) } options={ [ { value: 's', label: __( 'Small', 'liberonda-forms' ) }, { value: 'm', label: __( 'Medium', 'liberonda-forms' ) }, { value: 'l', label: __( 'Large', 'liberonda-forms' ) } ] } /> }
			</div>
			{ layer.way === 'bar' && <p className="lbf-a-muted">{ __( 'One or two questions fit in the bar. A longer form opens from a button in it.', 'liberonda-forms' ) }</p> }
			<Text label={ __( 'Title', 'liberonda-forms' ) } optional value={ show.layer_title } onChange={ text( 'layer_title' ) } />
			<Rich label={ __( 'Text above the form', 'liberonda-forms' ) } optional value={ show.layer_message } onChange={ text( 'layer_message' ) } />

			<Fold id="show-layer-look" title={ __( 'Picture and movement', 'liberonda-forms' ) } open={ false }>
				<div className="lbf-a-stack">
					{ ( layer.way === 'popup' || layer.way === 'slide' || layer.way === 'screen' ) && (
						<div className="lbf-a-show__pair">
							<div className="lbf-a-field"><span className="lbf-a-show__name">{ __( 'Picture', 'liberonda-forms' ) }</span><ImagePick label={ __( 'Picture beside the form', 'liberonda-forms' ) } value={ layer.picture } onChange={ ( v ) => look( { picture: v || 0, ...( layer.way === 'slide' ? { side: 'top' } : {} ) } ) } /></div>
							{ layer.picture && layer.way !== 'slide' ? <Choice label={ __( 'Where it stands', 'liberonda-forms' ) } value={ layer.side } onChange={ ( side ) => look( { side } ) } options={ [ { value: 'start', label: __( 'Before', 'liberonda-forms' ) }, { value: 'end', label: __( 'After', 'liberonda-forms' ) }, { value: 'top', label: __( 'Above', 'liberonda-forms' ) } ] } /> : null }
						</div>
					) }
					<Choice label={ __( 'How it arrives', 'liberonda-forms' ) } value={ layer.enter } onChange={ ( enter ) => look( { enter } ) } options={ [ { value: 'rise', label: __( 'Slides in', 'liberonda-forms' ) }, { value: 'fade', label: __( 'Fades in', 'liberonda-forms' ) }, { value: 'zoom', label: __( 'Grows', 'liberonda-forms' ) }, { value: 'none', label: __( 'At once', 'liberonda-forms' ) } ] } />
					{ covers && <Switch label={ __( 'Darken the page behind', 'liberonda-forms' ) } help={ __( 'Without it visitors can go on using the page while the form is open.', 'liberonda-forms' ) } checked={ layer.veil } onChange={ ( veil ) => look( { veil } ) } /> }
					{ covers && layer.veil && <Switch label={ __( 'A click outside closes it', 'liberonda-forms' ) } checked={ layer.outside } onChange={ ( outside ) => look( { outside } ) } /> }
				</div>
			</Fold>

			<h3 className="lbf-a-show__title">{ __( 'What opens it', 'liberonda-forms' ) }</h3>
			<Choice label={ __( 'The form is reached', 'liberonda-forms' ) } value={ where.pages } onChange={ ( pages ) => put( 'where', { pages } ) } options={ [
				{ value: 'links', label: __( 'Only from a button I place', 'liberonda-forms' ) },
				{ value: 'all', label: __( 'On the whole site', 'liberonda-forms' ) },
				{ value: 'some', label: __( 'On some pages', 'liberonda-forms' ) },
			] } />
			{ where.pages === 'links' ? (
				<p className="lbf-a-muted">{ __( 'The ready button and link are below, under “Put it on your site”.', 'liberonda-forms' ) }</p>
			) : (
				<Fragment>
					<Pages where={ where } put={ put } />
					{ nothing && <Notice tone="warn">{ __( 'Nothing opens this form yet. Switch on at least one of these.', 'liberonda-forms' ) }</Notice> }
					<div className="lbf-a-show__whens">
						<When label={ __( 'A button that stays on the page', 'liberonda-forms' ) } on={ layer.button } onChange={ ( button ) => look( { button } ) }>
							<Text label={ __( 'Text of the button', 'liberonda-forms' ) } placeholder={ __( 'Open the form', 'liberonda-forms' ) } value={ show.button_text } onChange={ text( 'button_text' ) } />
							<Choice label={ __( 'Where it stands', 'liberonda-forms' ) } value={ layer.button_at } onChange={ ( v ) => look( { button_at: v } ) } options={ [
								{ value: 'corner-end', label: __( 'Right corner', 'liberonda-forms' ) },
								{ value: 'corner-start', label: __( 'Left corner', 'liberonda-forms' ) },
								{ value: 'edge-end', label: __( 'Right edge', 'liberonda-forms' ) },
								{ value: 'edge-start', label: __( 'Left edge', 'liberonda-forms' ) },
							] } />
							<div className="lbf-a-field"><span className="lbf-a-show__name">{ __( 'Icon', 'liberonda-forms' ) }</span><IconPicker value={ layer.button_icon } label={ __( 'Icon of the button', 'liberonda-forms' ) } onChange={ ( v ) => look( { button_icon: v } ) } /></div>
						</When>
						<When label={ __( 'After some seconds', 'liberonda-forms' ) } on={ opens.after } onChange={ ( after ) => open( { after } ) }>
							<Num label={ __( 'Seconds', 'liberonda-forms' ) } inline value={ opens.seconds } onChange={ ( v ) => open( { seconds: v }, 'seconds' ) } />
						</When>
						<When label={ __( 'While scrolling down', 'liberonda-forms' ) } on={ opens.scroll } onChange={ ( scroll ) => open( { scroll } ) }>
							<Num label={ __( 'Part of the page that was read, in percent', 'liberonda-forms' ) } value={ opens.percent } onChange={ ( v ) => open( { percent: v }, 'percent' ) } />
						</When>
						<When label={ __( 'When somebody is about to leave', 'liberonda-forms' ) } help={ __( 'When the mouse goes up to close the page. Only on computers.', 'liberonda-forms' ) } on={ opens.leave } onChange={ ( leave ) => open( { leave } ) } />
						<When label={ __( 'When nothing happens for a while', 'liberonda-forms' ) } on={ opens.idle } onChange={ ( idle ) => open( { idle } ) }>
							<Num label={ __( 'Seconds', 'liberonda-forms' ) } inline value={ opens.idle_for } onChange={ ( v ) => open( { idle_for: v }, 'idle' ) } />
						</When>
						<Fold id="show-parts" title={ __( 'With a part of the page', 'liberonda-forms' ) } note={ opens.click || opens.seen ? __( 'In use', 'liberonda-forms' ) : undefined } open={ opens.click || opens.seen }>
							<div className="lbf-a-stack">
								<p className="lbf-a-muted">{ __( 'For who knows the code of the page: write the CSS selector of the part, such as .price-list or #offers.', 'liberonda-forms' ) }</p>
								<When label={ __( 'When it is clicked', 'liberonda-forms' ) } on={ opens.click } onChange={ ( click ) => open( { click } ) }>
									<Text label={ __( 'CSS selector', 'liberonda-forms' ) } dir="ltr" value={ opens.click_what } onChange={ ( v ) => open( { click_what: v }, 'click' ) } />
								</When>
								<When label={ __( 'When it comes into view', 'liberonda-forms' ) } on={ opens.seen } onChange={ ( seen ) => open( { seen } ) }>
									<Text label={ __( 'CSS selector', 'liberonda-forms' ) } dir="ltr" value={ opens.seen_what } onChange={ ( v ) => open( { seen_what: v }, 'seen' ) } />
								</When>
							</div>
						</Fold>
					</div>
					{ alone && <Choice label={ __( 'On phones, when it opens by itself', 'liberonda-forms' ) } value={ opens.phone } onChange={ ( phone ) => open( { phone } ) } options={ [
						{ value: 'gentle', label: __( 'A small strip first', 'liberonda-forms' ) },
						{ value: 'same', label: __( 'The whole form', 'liberonda-forms' ) },
						{ value: 'never', label: __( 'Nothing', 'liberonda-forms' ) },
					] } help={ opens.phone === 'same' ? __( 'Search engines lower pages that are covered as soon as they open on a phone.', 'liberonda-forms' ) : undefined } /> }
					{ alone && <Often stops={ show.stops } put={ put } /> }
					<People who={ show.who } stops={ show.stops } put={ put } id={ id } />
				</Fragment>
			) }
		</Fragment>
	);
}
