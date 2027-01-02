<?php
/**
 * The page of a private link to one's answers.
 *
 * @package Liberonda\Forms
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;

$data = isset( $data ) && is_array( $data ) ? $data : get_defined_vars();
// What a visitor typed never starts a shortcode, also where a theme handles this page further.
$show = static function ( $text ) {
	return str_replace( array( '[', ']' ), array( '&#091;', '&#093;' ), esc_html( $text ) );
};
?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $data['lang'] ); ?>" dir="<?php echo empty( $data['rtl'] ) ? 'ltr' : 'rtl'; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<meta name="color-scheme" content="light dark">
<title><?php echo $show( $data['title'] . ' - ' . $data['site'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></title>
<?php
wp_register_style( 'liberonda_forms_receipt_page', false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- No file.
ob_start();
?>
	body { margin: 0; padding: 1.5rem; font-family: system-ui, sans-serif; line-height: 1.5; }
	main { max-width: 40rem; margin-inline: auto; overflow-wrap: anywhere; }
	dt { font-weight: 600; margin-block-start: 1rem; }
	dd { margin: 0; white-space: pre-wrap; }
<?php
wp_add_inline_style( 'liberonda_forms_receipt_page', ob_get_clean() );
wp_print_styles( 'liberonda_forms_receipt_page' );
?>
</head>
<body>
<main>
	<p><?php echo esc_html( $data['site'] ); ?></p>
	<h1><?php echo $show( $data['title'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></h1>
	<?php if ( ! empty( $data['available'] ) ) : ?>
		<p><?php echo esc_html( $data['date'] ); ?></p>
		<dl>
			<?php foreach ( $data['rows'] as $row ) : ?>
				<dt><?php echo $show( $row['label'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></dt>
				<dd><?php echo $show( $row['text'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></dd>
			<?php endforeach; ?>
		</dl>
		<?php if ( $data['expires'] ) : ?>
			<p><?php
				/* translators: %s: date. */
				echo esc_html( sprintf( __( 'This link works until %s.', 'liberonda-forms' ), $data['expires'] ) );
			?></p>
		<?php endif; ?>
	<?php endif; ?>
</main>
</body>
</html>
