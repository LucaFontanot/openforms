// Builds includes/data/icons/: the icons of the library, from an unpacked copy of lucide-static.
//   npm pack lucide-static && tar xzf lucide-static-*.tgz && node tools/icons.mjs package
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const source = resolve( process.argv[ 2 ] || 'package' );
process.chdir( join( dirname( fileURLToPath( import.meta.url ) ), '..' ) );

const GROUPS = {
	people: 'user user-round users users-round user-plus user-minus user-check user-x user-cog user-search circle-user circle-user-round square-user contact contact-round id-card id-card-lanyard baby person-standing accessibility hand hand-heart hand-helping handshake smile laugh meh frown angry heart heart-handshake thumbs-up thumbs-down glasses crown venus mars footprints speech',
	contact: 'mail mail-open mail-plus mail-check mails inbox at-sign phone phone-call phone-incoming phone-outgoing smartphone tablet-smartphone message-circle message-circle-question-mark message-square message-square-text messages-square send send-horizontal reply forward voicemail megaphone bell bell-ring bell-off rss radio globe link link-2 external-link share share-2 qr-code signature stamp languages',
	places: 'map map-pin map-pin-house map-pinned map-pin-plus navigation navigation-2 compass locate locate-fixed house house-plus building building-2 warehouse store school university hospital hotel church landmark factory castle tent tent-tree trees mountain mountain-snow flag flag-triangle-right signpost milestone earth door-open door-closed fence parking-meter circle-parking square-parking',
	time: 'calendar calendar-days calendar-check calendar-plus calendar-clock calendar-heart calendar-range calendar-x calendar-search clock clock-3 clock-9 clock-alert alarm-clock alarm-clock-check watch timer hourglass history sunrise sunset',
	documents: 'file file-text file-plus file-check file-up file-down file-image file-video file-audio file-archive file-spreadsheet file-code file-search file-lock file-pen files folder folder-open folder-plus folder-up clipboard clipboard-list clipboard-check clipboard-pen notebook notebook-pen notebook-text book book-open bookmark newspaper sticky-note scroll scroll-text archive paperclip printer pencil pencil-line pen pen-line pen-tool eraser highlighter ruler ruler-dimension-line scissors tag tags ticket ticket-check ticket-percent',
	money: 'credit-card wallet wallet-cards banknote coins piggy-bank hand-coins receipt receipt-text receipt-euro euro dollar-sign pound-sterling japanese-yen swiss-franc indian-rupee bitcoin badge-percent percent badge-euro badge-dollar-sign shopping-cart shopping-bag shopping-basket gift gem trending-up trending-down chart-bar chart-column chart-line chart-pie chart-area chart-no-axes-column calculator scale landmark vault nfc barcode',
	work: 'briefcase briefcase-business briefcase-medical presentation projector target goal trophy award medal badge badge-check rocket lightbulb lightbulb-off brain puzzle wrench hammer drill paint-roller paintbrush palette pickaxe shovel axe construction hard-hat cog settings sliders-horizontal bot workflow network kanban list-checks layers component graduation-cap library school backpack microscope telescope test-tube flask-conical atom dna',
	delivery: 'package package-open package-check package-plus package-search package-x box boxes container truck forklift weight anchor',
	travel: 'car car-front car-taxi-front bus bike motorbike train-front tram-front plane plane-takeoff plane-landing ship sailboat luggage fuel ev-charger traffic-cone route road caravan cable-car ambulance tractor bed bed-single bed-double bath shower-head concierge-bell key key-round key-square tickets',
	food: 'utensils utensils-crossed chef-hat coffee cup-soda beer wine martini pizza sandwich hamburger salad soup egg-fried croissant cake cake-slice cookie ice-cream-cone apple banana cherry citrus grape carrot wheat wheat-off fish beef drumstick milk milk-off nut candy popcorn cooking-pot microwave refrigerator leafy-green bean',
	health: 'heart-pulse activity stethoscope syringe pill pill-bottle tablets thermometer bandage cross hospital ambulance bone brain-circuit eye eye-off ear ear-off droplet droplets shield-plus dumbbell biceps-flexed cigarette-off cigarette hand-metal scan-heart life-buoy',
	nature: 'leaf sprout flower flower-2 clover tree-pine tree-deciduous tree-palm sun sun-medium moon moon-star cloud cloud-rain cloud-snow cloud-sun cloud-lightning umbrella snowflake wind waves flame flame-kindling recycle paw-print dog cat bird rabbit turtle squirrel bug snail feather shell',
	leisure: 'music music-2 headphones mic mic-vocal guitar piano drum camera image images video film clapperboard tv monitor-play theater drama gamepad-2 dice-5 dices party-popper cake sparkles sparkle wand wand-sparkles star star-half volleyball swords palette ticket balloon spotlight',
	home: 'sofa armchair lamp lamp-desk lamp-floor bed-double washing-machine heater fan air-vent plug plug-zap zap battery battery-charging cctv alarm-smoke fire-extinguisher trash trash-2 shirt baby glass-water toilet',
	technology: 'laptop monitor keyboard mouse server database hard-drive cpu wifi wifi-off bluetooth usb cloud-upload cloud-download code code-xml terminal braces bug-off binary git-branch app-window panels-top-left layout-grid layout-dashboard scan scan-face scan-qr-code satellite-dish router',
	safety: 'lock lock-open lock-keyhole shield shield-check shield-alert shield-x shield-question-mark fingerprint-pattern scan-eye key-round user-lock siren gavel badge-alert badge-info octagon-alert triangle-alert circle-alert info circle-question-mark badge-question-mark ban',
	signs: 'check check-check circle-check circle-check-big square-check square-check-big x circle-x square-x plus circle-plus square-plus minus circle-minus square-minus equal divide hash asterisk infinity circle circle-dot square square-dot triangle diamond hexagon star-off heart-off search search-check zoom-in zoom-out filter funnel list list-ordered list-todo menu ellipsis ellipsis-vertical grip-vertical text-cursor-input type text-align-start whole-word quote letter-text case-sensitive binary omega pi sigma toggle-left toggle-right power refresh-cw refresh-ccw rotate-cw rotate-ccw undo redo upload download import save copy clipboard-paste maximize minimize move mouse-pointer-click pointer crosshair loader loader-circle',
	arrows: 'arrow-right arrow-left arrow-up arrow-down arrow-up-right arrow-down-right arrow-right-left arrow-left-right arrow-up-down circle-arrow-right circle-arrow-left square-arrow-right square-arrow-out-up-right chevron-right chevron-left chevron-up chevron-down chevrons-right chevrons-left chevrons-up-down circle-chevron-right circle-chevron-down move-right move-left corner-down-right corner-down-left log-in log-out play circle-play pause circle-stop skip-forward',
};

// Words for the icons that Lucide gives none for, or only words of their own name.
const WORDS = {
	'person-standing': 'human figure body man woman stand',
	'accessibility': 'disabled access wheelchair inclusive a11y disability',
	'smile': 'happy face emoji satisfied good feedback',
	'laugh': 'happy funny face emoji joy excellent',
	'meh': 'neutral face emoji average indifferent',
	'frown': 'sad face emoji unhappy bad',
	'angry': 'mad face emoji upset terrible complaint',
	'link-2': 'chain url website address web',
	'navigation-2': 'gps direction arrow route pointer',
	'building-2': 'office company headquarters tower city',
	'circle-parking': 'car lot garage road sign',
	'square-parking': 'car lot garage road sign',
	'clock-alert': 'late deadline overdue urgent time warning',
	'history': 'past recent time previous back log',
	'file-video': 'movie film clip mp4 document',
	'file-audio': 'sound music recording mp3 document',
	'bike': 'bicycle cycling ride sport travel',
	'waves': 'sea water ocean pool swimming beach',
	'music': 'note song sound melody audio',
	'music-2': 'note song sound melody audio',
	'trash-2': 'delete remove bin waste garbage',
	'shield-alert': 'security warning danger risk protection',
	'badge-alert': 'warning important notice attention',
	'octagon-alert': 'warning stop danger error attention',
	'triangle-alert': 'warning danger caution attention hazard',
	'circle-alert': 'warning error important notice attention',
	'filter': 'funnel sort refine narrow search',
	'letter-text': 'write message document paragraph',
	'square-arrow-out-up-right': 'external link open new window',
};

const tags = JSON.parse( readFileSync( join( source, 'tags.json' ), 'utf8' ) );
const version = JSON.parse( readFileSync( join( source, 'package.json' ), 'utf8' ) ).version;
const shapes = {};
const groups = {};
const missing = [];
for ( const [ group, names ] of Object.entries( GROUPS ) ) {
	groups[ group ] = {};
	for ( const name of names.split( ' ' ) ) {
		const file = join( source, 'icons', name + '.svg' );
		if ( ! existsSync( file ) ) {
			missing.push( name );
			continue;
		}
		if ( ! shapes[ name ] ) {
			const inner = readFileSync( file, 'utf8' ).replace( /<!--.*?-->/gs, '' ).replace( /^[^]*?<svg[^>]*>|<\/svg>\s*$/g, '' ).replace( /\s*\n\s*/g, '' ).replace( / \/>/g, '/>' );
			// Shapes only: nothing that runs, loads or links.
			if ( ! /^(<(path|circle|rect|line|polyline|polygon|ellipse)( [a-z0-9-]+="[A-Za-z0-9 .,#-]*")+\/>)+$/.test( inner ) ) {
				throw new Error( `${ name }: ${ inner }` );
			}
			shapes[ name ] = inner;
		}
		groups[ group ][ name ] = ( tags[ name ] || [] ).filter( ( word ) => /^[a-z0-9 -]+$/.test( word ) && ! name.split( '-' ).includes( word ) ).slice( 0, 8 ).join( ' ' ) || WORDS[ name ] || '';
	}
}
if ( missing.length ) {
	console.warn( 'Not in this release: ' + missing.join( ' ' ) );
}
const head = ( what ) => `<?php\n/**\n * ${ what } Built by tools/icons.mjs from lucide-static ${ version } (ISC, see SOURCES.md).\n *\n * @package Liberonda\Forms\n */\n\ndefined( 'ABSPATH' ) || exit;\n\n// phpcs:ignoreFile\nreturn array(\n`;
writeFileSync( 'includes/data/icons/shapes.php', head( 'Shapes of the icons.' ) + Object.keys( shapes ).sort().map( ( name ) => `'${ name }'=>'${ shapes[ name ] }',\n` ).join( '' ) + ');\n' );
writeFileSync( 'includes/data/icons/groups.php', head( 'Icons by theme, with the words that find them.' ) + Object.entries( groups ).map( ( [ group, names ] ) => `'${ group }'=>array(${ Object.entries( names ).map( ( [ name, words ] ) => `'${ name }'=>'${ words }'` ).join( ',' ) }),\n` ).join( '' ) + ');\n' );
console.log( Object.keys( shapes ).length + ' icons' );
