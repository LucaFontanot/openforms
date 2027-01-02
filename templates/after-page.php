<?php
/**
 * The page a private link shows when it has nothing to give: expired, or still waiting.
 *
 * @package Liberonda\Forms
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;

$data = isset( $data ) && is_array( $data ) ? $data : get_defined_vars();
?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $data['lang'] ); ?>" dir="<?php echo empty( $data['rtl'] ) ? 'ltr' : 'rtl'; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<title><?php echo esc_html( $data['title'] . ' - ' . $data['site'] ); ?></title>
<style>
	body { margin: 0; min-height: 100vh; display: grid; place-content: center; padding: 1.5rem; box-sizing: border-box; font: 1.0625rem/1.6 system-ui, sans-serif; }
	main { max-width: 30rem; }
	h1 { font-size: 1.75rem; line-height: 1.2; margin: 0 0 .75rem; }
	p { margin: 0 0 1.5rem; }
</style>
</head>
<body>
<main>
	<h1><?php echo esc_html( $data['title'] ); ?></h1>
	<p><?php echo esc_html( $data['text'] ); ?></p>
	<p><a href="<?php echo esc_url( $data['home'] ); ?>"><?php echo esc_html( $data['site'] ); ?></a></p>
</main>
</body>
</html>
