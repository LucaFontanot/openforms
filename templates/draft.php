<?php
/**
 * The page after "Save and continue later" in a browser without JavaScript.
 *
 * $data, not escaped: form, title, site, text, said, link, token, until, back (address of the form),
 * mail (bool), never (names of fields that are not kept), code (locale), lang, rtl.
 *
 * @package Liberonda\Forms
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;
?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $data['lang'] ); ?>" dir="<?php echo $data['rtl'] ? 'rtl' : 'ltr'; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<title><?php echo esc_html( $data['title'] . ' - ' . $data['site'] ); ?></title>
<?php
wp_register_style( 'liberonda_forms_draft_page', false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- No file.
ob_start();
?>
	body { margin: 0; padding: 1.5rem; font-family: system-ui, sans-serif; line-height: 1.5; }
	main { max-width: 40rem; margin-inline: auto; overflow-wrap: anywhere; }
	label { display: block; }
	input { box-sizing: border-box; inline-size: 100%; }
	input, button { min-block-size: 2.75rem; padding-inline: .75rem; font: inherit; }
	button { margin-block-start: .5rem; }
<?php
wp_add_inline_style( 'liberonda_forms_draft_page', ob_get_clean() );
wp_print_styles( 'liberonda_forms_draft_page' );
?>
</head>
<body>
<main>
	<p><?php echo esc_html( $data['site'] ); ?></p>
	<h1><?php echo esc_html( $data['title'] ); ?></h1>
	<?php if ( '' !== $data['said'] ) : ?>
		<p role="status"><strong><?php echo esc_html( $data['said'] ); ?></strong></p>
	<?php endif; ?>
	<?php if ( '' !== $data['text'] ) : ?>
		<p><?php echo esc_html( $data['text'] ); ?></p>
		<p><?php esc_html_e( 'Go back with your browser: what you wrote is still there.', 'liberonda-forms' ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== $data['link'] ) : ?>
		<p><?php
			/* translators: %s: date. */
			echo esc_html( sprintf( __( 'Use this link to continue on any device, until %s. Whoever has it can read your answers.', 'liberonda-forms' ), $data['until'] ) );
		?></p>
		<p><label><?php esc_html_e( 'Your link', 'liberonda-forms' ); ?> <input type="text" readonly value="<?php echo esc_attr( $data['link'] ); ?>"></label></p>
		<p><?php esc_html_e( 'In a browser without JavaScript, open the page of the form and paste the link under it.', 'liberonda-forms' ); ?></p>
		<?php if ( $data['never'] ) : ?>
			<p><?php
				/* translators: %s: names of fields. */
				echo esc_html( sprintf( __( 'These are never kept, please fill them in again: %s.', 'liberonda-forms' ), implode( ', ', $data['never'] ) ) );
			?></p>
		<?php endif; ?>
		<?php if ( $data['mail'] ) : ?>
			<form method="post" action="<?php echo esc_url( $data['back'] ); ?>">
				<input type="hidden" name="liberonda_forms_form" value="<?php echo (int) $data['form']; ?>">
				<input type="hidden" name="liberonda_forms_lang" value="<?php echo esc_attr( $data['code'] ); ?>">
				<input type="hidden" name="liberonda_forms_draft_token" value="<?php echo esc_attr( $data['token'] ); ?>">
				<label><?php esc_html_e( 'Or send it to this e-mail address', 'liberonda-forms' ); ?> <input type="email" name="liberonda_forms_draft_email" autocomplete="email" required></label>
				<button type="submit" name="liberonda_forms_draft" value="mail"><?php esc_html_e( 'Send', 'liberonda-forms' ); ?></button>
			</form>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( $data['back'] ); ?>">
			<input type="hidden" name="liberonda_forms_form" value="<?php echo (int) $data['form']; ?>">
			<input type="hidden" name="liberonda_forms_lang" value="<?php echo esc_attr( $data['code'] ); ?>">
			<input type="hidden" name="liberonda_forms_draft_token" value="<?php echo esc_attr( $data['token'] ); ?>">
			<button type="submit" name="liberonda_forms_draft" value="open"><?php esc_html_e( 'Continue now', 'liberonda-forms' ); ?></button>
		</form>
	<?php endif; ?>
</main>
</body>
</html>
