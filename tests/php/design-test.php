<?php
/**
 * The look of forms: the table, the ready looks and their contrast, what cannot get out of a
 * style attribute, icons and tooltips of fields, the owner's CSS.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';

use Liberonda\Forms\Custom_Css;
use Liberonda\Forms\Design;
use Liberonda\Forms\Design_Presets;
use Liberonda\Forms\Design_Scheme;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Renderer;
use Liberonda\Forms\Schema;

liberonda_forms_isolate( 'lbfdesign ' );
wp_set_current_user( get_user_by( 'login', 'admin' )->ID );

// The table.
$tokens = Design::tokens();
$keys   = array_column( $tokens, 'key' );
$css    = '';
foreach ( glob( WP_PLUGIN_DIR . '/liberonda-forms/assets/public/*.css' ) as $sheet ) {
	$css .= '.min.css' === substr( $sheet, -8 ) ? '' : file_get_contents( $sheet );
}
$quiet  = array( 'scheme', 'label_float', 'choice_variant', 'button_icon', 'button_icon_position' );
liberonda_forms_eq( count( $keys ), count( array_unique( $keys ) ), 'each key once' );
liberonda_forms_ok( count( $keys ) >= 80, 'at least 80 things can be styled' );
$ungrouped = array();
$unruled   = array();
foreach ( $tokens as $row ) {
	if ( ! in_array( $row['group'], array( 'form', 'label', 'help', 'box', 'focus', 'error', 'choice', 'button', 'button_hover', 'progress', 'section', 'message', 'icon' ), true ) || '' === $row['label'] ) {
		$ungrouped[] = $row['key'];
	}
	if ( ! in_array( $row['key'], $quiet, true ) && ! preg_match( '/lbf-d-' . $row['key'] . '\b|--lbf-' . $row['key'] . '\b/', $css ) ) {
		$unruled[] = $row['key'];
	}
}
liberonda_forms_eq( array(), $ungrouped, 'each key has a group and a name' );
liberonda_forms_eq( array(), $unruled, 'each key has a rule in the style sheets' );
liberonda_forms_ok( ! array_diff( array( 'accent', 'text', 'background', 'field_background', 'border', 'error', 'radius', 'border_width', 'gap', 'field_padding', 'font', 'font_size', 'label_weight', 'button_background', 'button_text', 'button_radius', 'button_width', 'scheme' ), $keys ), 'the keys of the first version are still there' );

// Nothing gets out of the attribute.
$evil = array( 'red;background:url(//x)', 'red}', '"><script>', "red' onload='", 'url(javascript:1)', 'expression(1)', 'red/*', "red\n;x:y", '\\', '1px;x', 'var(--a);x', '</style>' );
$bad  = array();
foreach ( $keys as $key ) {
	foreach ( $evil as $value ) {
		if ( Design::sanitize( array( $key => $value ) ) ) {
			$bad[] = $key . ' ' . $value;
		}
	}
}
liberonda_forms_eq( array(), $bad, 'no value of a design holds a declaration, a quote or a tag' );
liberonda_forms_eq( array(), Design::sanitize( array( 'nothing' => 'red', 'accent' => array( 'red' ), 'preset' => 'none-such' ) ), 'unknown keys, lists and presets are dropped' );
liberonda_forms_eq( array( 'radius' => '8px', 'field_shadow' => '0 1px 2px rgba(0,0,0,0.2)', 'accent' => '#abc' ), Design::sanitize( array( 'radius' => '8', 'field_shadow' => '0 1px 2px rgba(0,0,0,0.2)', 'accent' => '#abc' ) ), 'good values stay' );

// Ready looks.
$presets = Design::presets();
liberonda_forms_ok( count( $presets ) >= 28, 'at least 24 looks and those that follow the theme' );
$lost = array();
foreach ( $presets as $preset ) {
	if ( Design::sanitize( $preset['design'] ) !== $preset['design'] ) {
		$lost[] = $preset['id'];
	}
	liberonda_forms_ok( isset( Design_Presets::categories()[ $preset['category'] ] ), $preset['id'] . ' is in a category' );
}
liberonda_forms_eq( array(), $lost, 'the looks hold only valid values' );

// Text and lines of each look against what is behind them (WCAG 2.2 AA).
$rgb   = static function ( $color ) {
	if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/iD', $color, $m ) ) {
		$hex = 3 === strlen( $m[1] ) ? preg_replace( '/(.)/', '$1$1', $m[1] ) : $m[1];
		return array_merge( array_map( 'hexdec', str_split( $hex, 2 ) ), array( 1 ) );
	}
	preg_match_all( '/[\d.]+/', $color, $m );
	return array_map( 'floatval', $m[0] ) + array( 0, 0, 0, 1 );
};
$over  = static function ( $top, $under ) use ( $rgb ) {
	$a = $rgb( $top );
	$b = $rgb( $under );
	return sprintf( 'rgb(%d,%d,%d)', ...array_map( static function ( $i ) use ( $a, $b ) { return (int) round( $a[ $i ] * $a[3] + $b[ $i ] * ( 1 - $a[3] ) ); }, array( 0, 1, 2 ) ) );
};
$clear = 'rgba(0,0,0,0)';
$weak  = array();
foreach ( $presets as $preset ) {
	$d = $preset['design'];
	if ( ! Design::is_complete( $preset['id'] ) ) {
		continue;
	}
	$pick = static function ( ...$names ) use ( $d ) {
		foreach ( $names as $name ) {
			if ( isset( $d[ $name ] ) ) {
				return $d[ $name ];
			}
		}
		return 'rgba(0,0,0,0)';
	};
	foreach ( array_filter( array( $d['background'], isset( $d['background_gradient'] ) ? $d['background_gradient'] : '' ) ) as $page ) {
		$page  = $over( $page, '#ffffff' );
		$box   = $over( $pick( 'field_background' ), $page );
		$plain = ! isset( $d['choice_variant'] ) || 'plain' === $d['choice_variant'];
		$pairs = array(
			array( 'text', $pick( 'text' ), $page, 4.5 ),
			array( 'label', $pick( 'label_color', 'text' ), $page, 4.5 ),
			array( 'help', $pick( 'help_color', 'text' ), $page, 4.5 ),
			array( 'section', $pick( 'section_color', 'text' ), $page, 4.5 ),
			array( 'typed text', $pick( 'field_text', 'text' ), $box, 4.5 ),
			array( 'placeholder', $pick( 'placeholder_color' ), $box, 4.5 ),
			array( 'error', $pick( 'error' ), $page, 4.5 ),
			array( 'border', $pick( 'border' ), $page, 3 ),
			array( 'focus', $pick( 'focus_ring', 'accent' ), $page, 3 ),
			array( 'choice', $pick( 'choice_text', 'text' ), $over( $pick( 'choice_background', 'field_background' ), $page ), 4.5 ),
			array( 'chosen', $pick( 'choice_checked_text', 'choice_text', 'text' ), $over( $pick( 'choice_checked_background' ), $page ), 4.5 ),
			array( 'mark', $pick( 'choice_color', 'accent' ), $plain ? $page : $over( $pick( 'choice_checked_background' ), $page ), 3 ),
			array( 'success', $pick( 'success_text', 'text' ), $over( $pick( 'success_background' ), $page ), 4.5 ),
			array( 'alert', $pick( 'alert_text', 'text' ), $over( $pick( 'alert_background' ), $page ), 4.5 ),
			array( 'button', $pick( 'button_text' ), $over( $pick( 'button_background', 'accent' ), $page ), 4.5 ),
			array( 'end of the button', $pick( 'button_text' ), $over( $pick( 'button_gradient', 'button_background', 'accent' ), $page ), 4.5 ),
			array( 'button under the pointer', $pick( 'button_hover_text', 'button_text' ), $over( $pick( 'button_hover_background', 'button_background', 'accent' ), $page ), 4.5 ),
		);
		foreach ( $pairs as $pair ) {
			$ratio = Design::contrast( $over( $pair[1], $pair[2] ), $pair[2] );
			if ( $ratio < $pair[3] ) {
				$weak[] = $preset['id'] . ' ' . $pair[0] . ' ' . round( $ratio, 2 );
			}
		}
	}
}
liberonda_forms_eq( array(), $weak, 'every look can be read' );

// Every look in the other scheme: painted again, readable, and only while it is asked for.
$weak = array();
foreach ( $presets as $preset ) {
	if ( ! Design::is_complete( $preset['id'] ) ) {
		liberonda_forms_eq( array( 'preset' => $preset['id'], 'scheme' => 'dark' ), Design::expand( array( 'preset' => $preset['id'], 'scheme' => 'dark' ) ), $preset['id'] . ' leaves the scheme to the style sheet' );
		continue;
	}
	$other = 'dark' === $preset['scheme'] ? 'light' : 'dark';
	$d     = Design::expand( array( 'preset' => $preset['id'], 'scheme' => $other ) );
	if ( Design_Scheme::of( $d ) !== $other || Design::expand( array( 'preset' => $preset['id'], 'scheme' => $preset['scheme'] ) ) != array_merge( $preset['design'], array( 'scheme' => $preset['scheme'] ) ) || array_diff_assoc( $preset['other'], $d ) || Design::sanitize( $preset['other'] ) !== $preset['other'] ) {
		$weak[] = $preset['id'];
	}
	foreach ( array( array( 'text', 'background', 4.5 ), array( 'help_color', 'background', 4.5 ), array( 'error', 'background', 4.5 ), array( 'field_text', 'field_background', 4.5 ), array( 'placeholder_color', 'field_background', 4.5 ), array( 'border', 'background', 3 ), array( 'accent', 'background', 3 ), array( 'button_text', 'button_background', 4.5 ), array( 'button_text', 'button_hover_background', 4.5 ), array( 'choice_checked_text', 'choice_checked_background', 4.5 ) ) as $pair ) {
		$behind = isset( $d[ $pair[1] ] ) ? $d[ $pair[1] ] : $d['background'];
		if ( Design::contrast( $d[ $pair[0] ], $behind ) < $pair[2] ) {
			$weak[] = $preset['id'] . ' ' . $pair[0];
		}
	}
}
liberonda_forms_eq( array(), $weak, 'every look has a light and a dark side that can be read' );
$own = Design::expand( array( 'preset' => 'minimal', 'scheme' => 'dark', 'background' => '#002b36' ) );
liberonda_forms_ok( '#002b36' === $own['background'] && Design::contrast( $own['text'], 'black' ) > 10, 'a colour of the owner stays in the other scheme' );

// No indent where there is no frame; what 0.1.0 could make keeps its class and its space.
$frame = static function ( array $design ) {
	return preg_match( '/lbf-(flat|bare)/', Design::attributes( $design )['class'], $m ) ? $m[1] : '';
};
liberonda_forms_eq( array( 'flat', 'flat', 'flat' ), array_map( $frame, array( array( 'preset' => 'minimal' ), array( 'preset' => 'underline' ), array( 'preset' => 'filled', 'scheme' => 'light' ) ) ), 'plain paper is in line with the page' );
liberonda_forms_eq( array( 'bare', 'bare' ), array_map( $frame, array( array( 'preset' => 'medical', 'background' => 'transparent' ), array( 'preset' => 'cloud', 'background' => '#ffffff00', 'form_shadow' => 'none' ) ) ), 'nothing behind it, no indent' );
liberonda_forms_eq( array( '', '', '', '', '' ), array_map( $frame, array( array( 'preset' => 'minimal', 'padding' => '32px' ), array( 'preset' => 'minimal', 'scheme' => 'dark' ), array( 'preset' => 'minimal', 'background' => '#ffeeaa' ), array( 'preset' => 'compact' ), array( 'preset' => 'cloud', 'background' => 'transparent' ) ) ), 'a frame, or a space that was chosen, stays' );
liberonda_forms_eq( array( '', '', '' ), array_map( $frame, array( array(), array( 'background' => 'transparent' ), array( 'preset' => 'soft', 'background' => '#ffffff', 'scheme' => 'dark' ) ) ), 'forms made with 0.1.0 are as they were' );

// Layers.
$merged = Design::merge( array( 'accent' => '#123456' ), array( 'preset' => 'soft' ) );
ksort( $merged );
liberonda_forms_eq( array( 'accent' => '#123456', 'preset' => 'soft' ), $merged, 'a look that follows the theme keeps the choices of the site' );
liberonda_forms_eq( array( 'preset' => 'neon' ), Design::merge( array( 'accent' => '#123456' ), array( 'preset' => 'neon' ) ), 'a complete look replaces them' );
$look = Design::attributes( array( 'preset' => 'neon', 'accent' => '#ffffff' ) );
liberonda_forms_ok( false !== strpos( $look['class'], 'lbf-p-neon lbf-full' ) && false !== strpos( $look['style'], '--lbf-accent:#ffffff;' ), 'the owner wins over the look' );
liberonda_forms_eq( 'lbf-p-soft lbf-d-accent', Design::attributes( array( 'preset' => 'soft', 'accent' => '#123456' ) )['class'], 'the first looks print what they always did' );
liberonda_forms_eq( '', Design::field( array( 'max_width' => '10px', 'preset' => 'neon' ) )['class'], 'a field takes only what belongs to a field' );
liberonda_forms_eq( 'inside', Design::floating( array( 'preset' => 'material' ), array() ), 'labels of the material look move' );
liberonda_forms_eq( '', Design::floating( array( 'preset' => 'material' ), array( 'label_float' => 'none' ) ), 'one field may keep its label still' );

// Fields.
$id = liberonda_forms_make(
	array(
		'title'    => 'lbfdesign Form',
		'design'   => array( 'preset' => 'material', 'button_icon' => 'send' ),
		'settings' => array( 'css' => array( 'code' => 'input { color: red } </style><script>x</script>' ) ),
		'fields'   => array(
			array( 'key' => 'a', 'type' => 'text', 'label' => 'First', 'icon' => 'user', 'tooltip' => 'Why <b>we</b> ask', 'style' => array( 'label_color' => '#aa0000' ), 'width' => 'three-quarters' ),
			array( 'key' => 'b', 'type' => 'text', 'label' => 'Second', 'icon' => 'mail', 'icon_position' => 'label', 'help' => 'Read this', 'help_position' => 'above', 'label_position' => 'hidden' ),
			array( 'key' => 'c', 'type' => 'radio', 'label' => 'Third', 'icon' => 'star', 'style' => array( 'choice_variant' => 'cards' ), 'options' => array( array( 'value' => 'x', 'label' => 'X' ) ) ),
		),
	),
	true
);
Renderer::reset();
$html  = Renderer::form( $id );
$field = static function ( $key ) use ( $html ) {
	return preg_match( '~<div class="lbf-field[^>]*data-lbf-field="' . $key . '".*?(?=<div class="lbf-field|<div class="lbf-actions|</form>)~s', $html, $m ) ? $m[0] : '';
};
liberonda_forms_ok( false !== strpos( $html, 'lbf-f-' . $id . ' ' ), 'the form carries a class of its own' );
liberonda_forms_ok( 1 === preg_match( '~class="lbf-ico lbf-ico-start"><span class="lbf-ico-mark"><svg[^>]*aria-hidden="true".*?</svg></span><input~s', $html ), 'an icon stands in the box' );
liberonda_forms_ok( false !== strpos( $html, 'lbf-w-three-quarters' ) && false !== strpos( $html, 'style="--lbf-label_color:#aa0000;"' ), 'a field has its own width and colours' );
liberonda_forms_ok( 1 === preg_match( '~aria-describedby="([^"]+-tip)">\?</button><span class="lbf-tip-text" role="tooltip" id="\1">Why &lt;b&gt;we&lt;/b&gt; ask</span>~', $html ), 'a tooltip is tied to its button and escaped' );
liberonda_forms_ok( false !== strpos( $html, 'lbf-float-inside' ) && false !== strpos( $html, 'placeholder=" "' ), 'the labels of the material look move' );
liberonda_forms_ok( 1 === preg_match( '~lbf-no-label.*?<label class="lbf-label"[^>]*><svg.*?Second.*?</label>.*?lbf-help.*?<input~s', $html ), 'a hidden label is still there, the help stands above' );
liberonda_forms_ok( false !== strpos( $html, 'lbf-choices lbf-as-cards lbf-auto' ), 'choices as cards for one field' );
liberonda_forms_ok( 1 === preg_match( '~<span class="lbf-button-text">[^<]+</span><svg~', $html ), 'an icon after the text of the button' );
liberonda_forms_ok( wp_style_is( 'liberonda_forms_design' ) && wp_script_is( 'liberonda_forms_tooltip' ), 'the files it needs are queued' );
liberonda_forms_eq( false, Design::needs_sheet( array( 'preset' => 'soft' ), array( 'fields' => array() ) ), 'a form without choices needs no more files' );

// The owner's CSS.
$scope = static function ( $code ) {
	return Custom_Css::scope( $code, '.lbf' );
};
$root  = '.lbf:not(#lbf-)';
liberonda_forms_eq( $root . ' input{color:red;}', $scope( 'input { color: red }' ), 'a rule reaches only the form' );
liberonda_forms_eq( $root . '{color:red;}', $scope( '& { color: red }' ), 'the form itself' );
liberonda_forms_eq( $root . ' a,' . $root . ' b{color:red;}', $scope( 'a, b { color: red; }' ), 'each selector of a list' );
liberonda_forms_eq( '@media (max-width: 40em){' . $root . ' a{color:red;}}', $scope( '@media (max-width: 40em) { a { color: red } }' ), 'media queries stay' );
liberonda_forms_eq( $root . ' a::before{content:"}; b {";}', $scope( 'a::before { content: "}; b {" }' ), 'braces in quotes are text' );
foreach ( array( '@import url(//x.test/a.css);', 'a { background: url(javascript:alert(1)) }', 'a { width: expression(alert(1)) }', 'a { width: \65xpression(alert(1)) }', 'a { -moz-binding: url(//x) }', 'a { behavior: url(x.htc) }', 'a { color: red' . "\0" . '; } </sty</style>le>' ) as $code ) {
	$out = $scope( $code );
	liberonda_forms_ok( ! preg_match( '/import|javascript|xpression|binding|behavior|<|\x00/i', $out ), 'left out: ' . $code );
}
$stored = Forms::get( $id )['doc'];
liberonda_forms_ok( false === stripos( $stored['settings']['css']['code'], '<' ), 'no tag is stored' );
liberonda_forms_ok( false !== strpos( Custom_Css::for_form( array( 'id' => $id, 'doc' => $stored ) ), '.lbf.lbf-f-' . $id . ':not(#lbf-) input{color:red;}' ), 'tied to this form' );
$no = static function ( $caps ) {
	unset( $caps['unfiltered_html'] );
	return $caps;
};
add_filter( 'user_has_cap', $no );
$given = $stored;

$given['settings']['css']['code'] = 'a { color: blue }';
liberonda_forms_eq( $stored['settings']['css'], Custom_Css::keep( Schema::sanitize( $given ), $stored )['settings']['css'], 'who may not write HTML does not change the CSS' );
liberonda_forms_eq( '', Custom_Css::keep( Schema::sanitize( $given ), array() )['settings']['css']['code'], 'nor bring it in with a new form' );
remove_filter( 'user_has_cap', $no );

// The panel.
list( $status, $data ) = liberonda_forms_rest( 'POST', '/admin/design', array( 'design' => array( 'preset' => 'dark', 'accent' => 'x;y' ) ) );
liberonda_forms_ok( 200 === $status && false !== strpos( $data['class'], 'lbf-p-dark' ) && false === strpos( $data['style'], 'x;y' ), 'the panel asks how a design looks' );
$looks = Liberonda\Forms\Blocks::looks();
liberonda_forms_ok( count( $looks['tokens'] ) > 80 && count( $looks['presets'] ) === count( $presets ), 'the blocks offer the same looks' );
wp_set_current_user( 0 );
liberonda_forms_ok( liberonda_forms_rest( 'POST', '/admin/design', array( 'design' => array() ) )[0] >= 401, 'not for visitors' );

// The styles of the controls load only with the forms that have them, always in one order.
$parts = static function ( array ...$fields ) {
	return Liberonda\Forms\Style_Parts::of( Liberonda\Forms\Schema::sanitize( array( 'title' => 'Parts', 'fields' => $fields ) ) );
};
$opts  = array( array( 'value' => 'a', 'label' => 'A' ), array( 'value' => 'b', 'label' => 'B' ) );
liberonda_forms_eq( array(), $parts( array( 'type' => 'text', 'key' => 'a' ), array( 'type' => 'email', 'key' => 'b' ), array( 'type' => 'radio', 'key' => 'c', 'options' => $opts ), array( 'type' => 'privacy', 'key' => 'd' ) ), 'a plain form needs no styles of its own' );
liberonda_forms_eq( array( 'choices' ), $parts( array( 'type' => 'radio', 'key' => 'c', 'options' => $opts, 'style' => array( 'choice_variant' => 'pills' ) ) ), 'choices that look like buttons need theirs' );
liberonda_forms_eq( array( 'boxes', 'slider', 'rating' ), $parts( array( 'type' => 'rating', 'key' => 'a' ), array( 'type' => 'slider', 'key' => 'b' ) ), 'the order does not depend on the fields' );
foreach ( Liberonda\Forms\Style_Parts::ORDER as $name ) {
	liberonda_forms_ok( '' !== Liberonda\Forms\Assets::url( $name, 'css' ), "the file $name.css is there" );
}

liberonda_forms_done();
