<?php
/**
 * Teacher PWA shell. Same for every teacher: data comes from the REST API after login.
 *
 * @package AcademyManager
 *
 * @var array<string,mixed> $config Public app configuration.
 * @var string              $assets Assets base URL.
 */

defined( 'ABSPATH' ) || exit;

$academy_manager_ver = rawurlencode( $config['version'] );
?><!doctype html>
<html lang="cs">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#1F6F6B">
<meta name="apple-mobile-web-app-capable" content="yes">
<title>Academy Manager</title>
<link rel="manifest" href="<?php echo esc_url( \AcademyManager\Pwa\App::url( 'manifest.webmanifest' ) ); ?>">
<link rel="icon" href="<?php echo esc_url( $assets . 'icon.svg' ); ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?php echo esc_url( $assets . 'icon.svg' ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( $assets . 'app.css?ver=' . $academy_manager_ver ); ?>">
</head>
<body>
<div id="app" aria-live="polite"></div>
<script>window.AM_CONFIG = <?php echo wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ); ?>;</script>
<script src="<?php echo esc_url( $assets . 'app.js?ver=' . $academy_manager_ver ); ?>" defer></script>
</body>
</html>
