// A form that opens over or beside the page: how it looks and what opens it.
import { h, Fragment, __ } from '../../wp';
import { Text, Switch, Choice, Num, Notice } from '../../ui';
import { Fold } from '../../ui/fold';
import { ImagePick } from '../../ui/media';
import { IconPicker } from '../../ui/icon-picker';
import { Rich } from '../mail/rich';
import { Pages, People, Often } from './audience';

const places = ( way ) => ( {
	popup: [ [ 'center', __( 'In the middle', 'openforms' ) ], [ 'top', __( 'At the top', 'openforms' ) ], [ 'bottom', __( 'At the bottom', 'openforms' ) ] ],
	slide: [ [ 'end', __( 'Right corner', 'openforms' ) ], [ 'start', __( 'Left corner', 'openforms' ) ] ],
	panel: [ [ 'end', __( 'Right side', 'openforms' ) ], [ 'start', __( 'Left side', 'openforms' ) ] ],
	bar: [ [ 'bottom', __( 'At the bottom', 'openforms' ) ], [ 'top', __( 'At the top', 'openforms' ) ] ],
}[ way ] || [] ).map( ( [ value, label ] ) => ( { value, label } ) );

const AUTO = [ 'after', 'scroll', 'leave', 'idle', 'seen' ];

// A trigger with the number or the text it needs, which is there only when it is on.
const When = ( { label, help, on, onChange, children } ) => (
	<div className="of-show__when">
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
			<div className="of-show__pair">
				{ spots.length > 0 && <Choice label={ __( 'Place', 'openforms' ) } value={ layer.place || spots[ 0 ].value } onChange={ ( place ) => look( { place } ) } options={ spots } /> }
				{ layer.way !== 'bar' && <Choice label={ __( 'Size', 'openforms' ) } value={ layer.size } onChange={ ( size ) => look( { size } ) } options={ [ { value: 's', label: __( 'Small', 'openforms' ) }, { value: 'm', label: __( 'Medium', 'openforms' ) }, { value: 'l', label: __( 'Large', 'openforms' ) } ] } /> }
			</div>
			{ layer.way === 'bar' && <p className="of-muted">{ __( 'One or two questions fit in the bar. A longer form opens from a button in it.', 'openforms' ) }</p> }
			<Text label={ __( 'Title', 'openforms' ) } optional value={ show.layer_title } onChange={ text( 'layer_title' ) } />
			<Rich label={ __( 'Text above the form', 'openforms' ) } optional value={ show.layer_message } onChange={ text( 'layer_message' ) } />

			<Fold id="show-layer-look" title={ __( 'Picture and movement', 'openforms' ) } open={ false }>
				<div className="of-stack">
					{ ( layer.way === 'popup' || layer.way === 'slide' || layer.way === 'screen' ) && (
						<div className="of-show__pair">
							<div className="of-field"><span className="of-show__name">{ __( 'Picture', 'openforms' ) }</span><ImagePick label={ __( 'Picture beside the form', 'openforms' ) } value={ layer.picture } onChange={ ( v ) => look( { picture: v || 0, ...( layer.way === 'slide' ? { side: 'top' } : {} ) } ) } /></div>
							{ layer.picture && layer.way !== 'slide' ? <Choice label={ __( 'Where it stands', 'openforms' ) } value={ layer.side } onChange={ ( side ) => look( { side } ) } options={ [ { value: 'start', label: __( 'Before', 'openforms' ) }, { value: 'end', label: __( 'After', 'openforms' ) }, { value: 'top', label: __( 'Above', 'openforms' ) } ] } /> : null }
						</div>
					) }
					<Choice label={ __( 'How it arrives', 'openforms' ) } value={ layer.enter } onChange={ ( enter ) => look( { enter } ) } options={ [ { value: 'rise', label: __( 'Slides in', 'openforms' ) }, { value: 'fade', label: __( 'Fades in', 'openforms' ) }, { value: 'zoom', label: __( 'Grows', 'openforms' ) }, { value: 'none', label: __( 'At once', 'openforms' ) } ] } />
					{ covers && <Switch label={ __( 'Darken the page behind', 'openforms' ) } help={ __( 'Without it visitors can go on using the page while the form is open.', 'openforms' ) } checked={ layer.veil } onChange={ ( veil ) => look( { veil } ) } /> }
					{ covers && layer.veil && <Switch label={ __( 'A click outside closes it', 'openforms' ) } checked={ layer.outside } onChange={ ( outside ) => look( { outside } ) } /> }
				</div>
			</Fold>

			<h3 className="of-show__title">{ __( 'What opens it', 'openforms' ) }</h3>
			<Choice label={ __( 'The form is reached', 'openforms' ) } value={ where.pages } onChange={ ( pages ) => put( 'where', { pages } ) } options={ [
				{ value: 'links', label: __( 'Only from a button I place', 'openforms' ) },
				{ value: 'all', label: __( 'On the whole site', 'openforms' ) },
				{ value: 'some', label: __( 'On some pages', 'openforms' ) },
			] } />
			{ where.pages === 'links' ? (
				<p className="of-muted">{ __( 'The ready button and link are below, under “Put it on your site”.', 'openforms' ) }</p>
			) : (
				<Fragment>
					<Pages where={ where } put={ put } />
					{ nothing && <Notice tone="warn">{ __( 'Nothing opens this form yet. Switch on at least one of these.', 'openforms' ) }</Notice> }
					<div className="of-show__whens">
						<When label={ __( 'A button that stays on the page', 'openforms' ) } on={ layer.button } onChange={ ( button ) => look( { button } ) }>
							<Text label={ __( 'Text of the button', 'openforms' ) } placeholder={ __( 'Open the form', 'openforms' ) } value={ show.button_text } onChange={ text( 'button_text' ) } />
							<Choice label={ __( 'Where it stands', 'openforms' ) } value={ layer.button_at } onChange={ ( v ) => look( { button_at: v } ) } options={ [
								{ value: 'corner-end', label: __( 'Right corner', 'openforms' ) },
								{ value: 'corner-start', label: __( 'Left corner', 'openforms' ) },
								{ value: 'edge-end', label: __( 'Right edge', 'openforms' ) },
								{ value: 'edge-start', label: __( 'Left edge', 'openforms' ) },
							] } />
							<div className="of-field"><span className="of-show__name">{ __( 'Icon', 'openforms' ) }</span><IconPicker value={ layer.button_icon } label={ __( 'Icon of the button', 'openforms' ) } onChange={ ( v ) => look( { button_icon: v } ) } /></div>
						</When>
						<When label={ __( 'After some seconds', 'openforms' ) } on={ opens.after } onChange={ ( after ) => open( { after } ) }>
							<Num label={ __( 'Seconds', 'openforms' ) } inline value={ opens.seconds } onChange={ ( v ) => open( { seconds: v }, 'seconds' ) } />
						</When>
						<When label={ __( 'While scrolling down', 'openforms' ) } on={ opens.scroll } onChange={ ( scroll ) => open( { scroll } ) }>
							<Num label={ __( 'Part of the page that was read, in percent', 'openforms' ) } value={ opens.percent } onChange={ ( v ) => open( { percent: v }, 'percent' ) } />
						</When>
						<When label={ __( 'When somebody is about to leave', 'openforms' ) } help={ __( 'When the mouse goes up to close the page. Only on computers.', 'openforms' ) } on={ opens.leave } onChange={ ( leave ) => open( { leave } ) } />
						<When label={ __( 'When nothing happens for a while', 'openforms' ) } on={ opens.idle } onChange={ ( idle ) => open( { idle } ) }>
							<Num label={ __( 'Seconds', 'openforms' ) } inline value={ opens.idle_for } onChange={ ( v ) => open( { idle_for: v }, 'idle' ) } />
						</When>
						<Fold id="show-parts" title={ __( 'With a part of the page', 'openforms' ) } note={ opens.click || opens.seen ? __( 'In use', 'openforms' ) : undefined } open={ opens.click || opens.seen }>
							<div className="of-stack">
								<p className="of-muted">{ __( 'For who knows the code of the page: write the CSS selector of the part, such as .price-list or #offers.', 'openforms' ) }</p>
								<When label={ __( 'When it is clicked', 'openforms' ) } on={ opens.click } onChange={ ( click ) => open( { click } ) }>
									<Text label={ __( 'CSS selector', 'openforms' ) } dir="ltr" value={ opens.click_what } onChange={ ( v ) => open( { click_what: v }, 'click' ) } />
								</When>
								<When label={ __( 'When it comes into view', 'openforms' ) } on={ opens.seen } onChange={ ( seen ) => open( { seen } ) }>
									<Text label={ __( 'CSS selector', 'openforms' ) } dir="ltr" value={ opens.seen_what } onChange={ ( v ) => open( { seen_what: v }, 'seen' ) } />
								</When>
							</div>
						</Fold>
					</div>
					{ alone && <Choice label={ __( 'On phones, when it opens by itself', 'openforms' ) } value={ opens.phone } onChange={ ( phone ) => open( { phone } ) } options={ [
						{ value: 'gentle', label: __( 'A small strip first', 'openforms' ) },
						{ value: 'same', label: __( 'The whole form', 'openforms' ) },
						{ value: 'never', label: __( 'Nothing', 'openforms' ) },
					] } help={ opens.phone === 'same' ? __( 'Search engines lower pages that are covered as soon as they open on a phone.', 'openforms' ) : undefined } /> }
					{ alone && <Often stops={ show.stops } put={ put } /> }
					<People who={ show.who } stops={ show.stops } put={ put } id={ id } />
				</Fragment>
			) }
		</Fragment>
	);
}
