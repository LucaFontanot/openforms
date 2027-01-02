// What the end-to-end tests of the public pages share: PHP run in the test site, the small
// must-use plugin that changes one request at a time, and fixtures that are deleted again.
const { execFileSync } = require( 'node:child_process' );
const { join } = require( 'node:path' );

const env = join( __dirname, '..', 'env' );
const inSite = ( args, input ) => execFileSync( 'docker', [ 'compose', 'exec', '-T', 'cli', ...args ], { cwd: env, input, encoding: 'utf8' } );
const php = ( code ) => inSite( [ 'wp', 'eval-file', '-' ], '<?php\n' + code );

const MU = `<?php
defined( 'ABSPATH' ) || exit;
if ( isset( $_GET['liberonda_forms_theme'] ) && 'twentytwentyone' === $_GET['liberonda_forms_theme'] ) {
	foreach ( array( 'pre_option_template', 'pre_option_stylesheet' ) as $liberonda_forms_hook ) {
		add_filter( $liberonda_forms_hook, static function () {
			return 'twentytwentyone';
		} );
	}
}
if ( isset( $_GET['liberonda_forms_format'] ) ) {
	add_filter( 'pre_option_date_format', static function () {
		return wp_unslash( $_GET['liberonda_forms_format'] );
	} );
}
// For the editor: a template that takes no blocks, and pages shown inside their template.
if ( isset( $_GET['liberonda_forms_lock'] ) ) {
	add_filter( 'block_editor_settings_all', static function ( $settings ) {
		$settings['templateLock'] = 'all';
		return $settings;
	} );
}
if ( isset( $_GET['liberonda_forms_template'] ) ) {
	add_action( 'init', static function () {
		add_post_type_support( 'page', 'editor', array( 'default-mode' => 'template-locked' ) );
	} );
}
// Places and runs of places.spec.js: forms in the header and the footer, the content run and
// thrown away at several moments, no wp_footer for the plugin, a theme that wraps all in a form.
if ( isset( $_GET['liberonda_forms_form'] ) ) {
	// Runs that happen only while the page is shown, not when it answers a post.
	if ( isset( $_GET['liberonda_forms_getonly'] ) && 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
		unset( $_GET['liberonda_forms_runs'] );
	}
	$liberonda_forms_read = static function () {
		static $busy = false;
		$post = get_queried_object();
		if ( $post && ! $busy ) {
			$busy = true;
			apply_filters( 'the_content', $post->post_content );
			$busy = false;
		}
	};
	foreach ( explode( ',', isset( $_GET['liberonda_forms_runs'] ) ? $_GET['liberonda_forms_runs'] : '' ) as $liberonda_forms_run ) {
		if ( 'head' === $liberonda_forms_run ) {
			add_action( 'wp_head', $liberonda_forms_read, 1 );
		} elseif ( 'body' === $liberonda_forms_run ) {
			add_action( 'wp_body_open', static function () use ( $liberonda_forms_read ) {
				$liberonda_forms_read();
			} );
		} elseif ( 'footer' === $liberonda_forms_run ) {
			add_action( 'wp_footer', $liberonda_forms_read, 3 );
		} elseif ( 'title' === $liberonda_forms_run ) {
			add_filter( 'the_title', static function ( $title, $id = 0 ) use ( $liberonda_forms_read ) {
				if ( in_the_loop() && $id === get_queried_object_id() ) {
					$liberonda_forms_read();
				}
				return $title;
			}, 10, 2 );
		} elseif ( 'thepost' === $liberonda_forms_run ) {
			add_action( 'the_post', static function ( $post, $query ) use ( $liberonda_forms_read ) {
				if ( $query->is_main_query() ) {
					$liberonda_forms_read();
				}
			}, 10, 2 );
		} elseif ( 'inner' === $liberonda_forms_run ) {
			// A table of contents renders the blocks and shortcodes itself and keeps the headings only.
			add_filter( 'the_content', static function ( $content ) {
				static $busy = false;
				if ( ! $busy ) {
					$busy = true;
					do_shortcode( do_blocks( $content ) );
					$busy = false;
				}
				return $content;
			}, 8 );
		} elseif ( 'direct' === $liberonda_forms_run ) {
			add_action( 'wp_body_open', static function () {
				$post = get_queried_object();
				do_shortcode( do_blocks( $post->post_content ) );
			}, 5 );
		} elseif ( 'excerpt' === $liberonda_forms_run ) {
			foreach ( array( 'wp_body_open', 'wp_footer' ) as $liberonda_forms_hook ) {
				add_action( $liberonda_forms_hook, static function () {
					get_the_excerpt( get_queried_object_id() );
				}, 4 );
			}
		}
	}
	foreach ( array( 'header' => array( 'wp_body_open', 20 ), 'footer' => array( 'wp_footer', 2 ) ) as $liberonda_forms_at => $liberonda_forms_hook ) {
		$liberonda_forms_what = isset( $_GET[ 'liberonda_forms_' . $liberonda_forms_at ] ) ? $_GET[ 'liberonda_forms_' . $liberonda_forms_at ] : '';
		if ( $liberonda_forms_what ) {
			add_action( $liberonda_forms_hook[0], static function () use ( $liberonda_forms_what ) {
				$form = (int) $_GET['liberonda_forms_form'];
				if ( 'whole' === $liberonda_forms_what ) {
					echo Liberonda\\Forms\\Renderer::form( $form );
					return;
				}
				echo Liberonda\\Forms\\Renderer::part( $form, 'field', array( 'field' => 'who' ) ) . Liberonda\\Forms\\Renderer::part( $form, 'submit' );
			}, $liberonda_forms_hook[1] );
		}
	}
	// A text of the theme through the content filters, under the same post: words, or the form.
	if ( isset( $_GET['liberonda_forms_text'] ) ) {
		add_action( 'footer' === ( isset( $_GET['liberonda_forms_at'] ) ? $_GET['liberonda_forms_at'] : 'footer' ) ? 'wp_footer' : 'wp_body_open', static function () {
			echo '<div class="lbf-theme-text">' . apply_filters( 'the_content', 'form' === $_GET['liberonda_forms_text'] ? '[liberonda_forms id="' . (int) $_GET['liberonda_forms_form'] . '"]' : 'Hello' ) . '</div>';
		}, 'footer' === ( isset( $_GET['liberonda_forms_at'] ) ? $_GET['liberonda_forms_at'] : 'footer' ) ? 2 : 1 );
	}
	// The post shown a second time.
	if ( isset( $_GET['liberonda_forms_again'] ) ) {
		add_action( 'wp_footer', static function () {
			echo '<div class="lbf-theme-text">' . apply_filters( 'the_content', get_queried_object()->post_content ) . '</div>';
		}, 2 );
	}
	if ( isset( $_GET['liberonda_forms_nofooter'] ) ) {
		add_action( 'wp_footer', static function () {
			remove_action( 'wp_footer', array( Liberonda\\Forms\\Renderer::class, 'footer' ), 5 );
		}, 1 );
	}
	if ( isset( $_GET['liberonda_forms_wrap'] ) ) {
		add_action( 'wp_body_open', static function () {
			echo '<form action="/">';
		}, 0 );
		add_action( 'wp_footer', static function () {
			echo '</form>';
		}, 99 );
	}
}
// What search engine and excerpt plugins do: the content is run before the page prints it.
if ( isset( $_GET['liberonda_forms_early'] ) ) {
	$liberonda_forms_early = static function () {
		$post = get_queried_object();
		for ( $i = 0; $post && $i < (int) $_GET['liberonda_forms_early']; $i++ ) {
			apply_filters( 'the_content', $post->post_content );
		}
	};
	add_action( 'wp', $liberonda_forms_early );
	add_action( 'wp_head', $liberonda_forms_early, 1 );
	// A reading time box: after the head, before the content, in a classic theme.
	add_action( 'wp_body_open', $liberonda_forms_early );
}
`;

// Short names for the fixtures written in PHP.
const HEAD = `
use Liberonda\\Forms\\Forms;
$make = static function ( $doc, $publish = true ) {
	$id = Forms::create( $doc );
	if ( $publish ) {
		Forms::publish( $id );
	}
	return $id;
};
$f = static function ( $type, $key, $label, $more = array() ) {
	return array( 'type' => $type, 'key' => $key, 'label' => $label ) + $more;
};
$req = array( 'required' => true );
$when = static function ( $field, $value ) {
	return array( 'match' => 'all', 'rules' => array( array( 'field' => $field, 'op' => 'is', 'value' => $value ) ) );
};
$block = static function ( $name, $attrs, $inner = null ) {
	$open = '<!-- wp:liberonda-forms/' . $name . ' ' . wp_json_encode( $attrs );
	return null === $inner ? $open . ' /-->' : $open . ' -->' . $inner . '<!-- /wp:liberonda-forms/' . $name . ' -->';
};
$page = static function ( $slug, $content ) {
	return wp_insert_post( array( 'post_title' => $slug, 'post_name' => 'lbf-p-' . $slug, 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => wp_slash( $content ) ) );
};
$ids = static function ( $form ) {
	$out = array();
	foreach ( Forms::published( $form )['fields'] as $field ) {
		$out[ $field['key'] ] = $field['id'];
	}
	return $out;
};
$contact_doc = array(
	'title'         => 'E2E pages contact',
	'fields'        => array(
		$f( 'text', 'who', 'Your name', $req ),
		$f( 'email', 'email', 'Email', $req ),
		$f( 'textarea', 'message', 'Message', $req ),
		$f( 'privacy', 'privacy', '', $req ),
	),
	'confirmations' => array( array( 'message' => 'Thank you, {field:who}.' ) ),
);
`;

// The forms this run has made.
const made = new Set();

// Runs PHP that fills $forms and $pages (both name => id); returns them.
const make = ( code ) => {
	const site = JSON.parse( php( HEAD + '$forms = array(); $pages = array();\n' + code + '\necho wp_json_encode( array( "forms" => $forms, "pages" => $pages ) );' ) );
	Object.values( site.forms ).forEach( ( id ) => made.add( Number( id ) ) );
	return site;
};

const unmake = ( site ) =>
	site &&
	php( `foreach ( json_decode( '${ JSON.stringify( Object.values( site.forms ) ) }' ) as $id ) { Liberonda\\Forms\\Forms::delete( $id ); }
		foreach ( json_decode( '${ JSON.stringify( Object.values( site.pages ) ) }' ) as $id ) { wp_delete_post( $id, true ); }` );

const entries = ( form ) =>
	JSON.parse( php( `global $wpdb; echo wp_json_encode( array_map( static function ( $row ) { return json_decode( $row, true ); }, $wpdb->get_col( $wpdb->prepare( 'SELECT data FROM %i WHERE form_id = %d ORDER BY id DESC', Liberonda\\Forms\\Install::table( 'entries' ), ${ form } ) ) ) );` ) );

// Forgets what would hold back a tenth message from one address: the entries of this run's forms,
// nobody else's, and the counters of the anti-bot, which belong to the address of the tests.
const calm = () =>
	php( `global $wpdb;
		foreach ( json_decode( '${ JSON.stringify( [ ...made ] ) }' ) as $id ) { $wpdb->delete( Liberonda\\Forms\\Install::table( 'entries' ), array( 'form_id' => $id ) ); }
		$wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE '%transient%liberonda_forms\\_r\\_%'" );
		wp_cache_flush();` );

// What the editor remembers of the administrator: no guide, and the choice of a starter pattern
// on empty pages only when a test wants it. Set on the server, so it counts from the first paint.
const editorPreferences = ( patterns = false ) =>
	php( `update_user_meta( get_user_by( 'login', 'admin' )->ID, $GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences', array( 'core' => array( 'enableChoosePatternModal' => ${ patterns } ), 'core/edit-post' => array( 'welcomeGuide' => false ), '_modified' => gmdate( 'c' ) ) );` );

const install = () => inSite( [ 'sh', '-c', 'mkdir -p wp-content/mu-plugins && cat > wp-content/mu-plugins/lbf-pages.php' ], MU );
const uninstall = () => inSite( [ 'rm', '-f', 'wp-content/mu-plugins/lbf-pages.php' ] );

module.exports = { env, inSite, php, make, unmake, entries, calm, install, uninstall, editorPreferences };
