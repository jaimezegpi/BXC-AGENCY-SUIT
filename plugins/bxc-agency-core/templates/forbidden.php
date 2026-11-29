<?php
/**
 * Página de acceso denegado.
 *
 * @package BXC\Core
 */
defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?php echo $brand; // phpcs:ignore ?> — Acceso restringido</title>
<?php wp_print_styles( array( 'bxc-design-system' ) ); ?>
</head>
<body class="bxc-body">
<main class="bxc-center-page">
	<div class="bxc-card bxc-card--narrow">
		<h1 class="bxc-h2">Acceso restringido</h1>
		<p class="bxc-muted">Su usuario no tiene autorización para usar <?php echo $brand; // phpcs:ignore ?>. Solicite acceso a un administrador.</p>
		<p><a class="bxc-btn bxc-btn--secondary" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">Cerrar sesión</a></p>
	</div>
</main>
</body>
</html>
