<?php
/**
 * Panel de STATS en modo independiente (sin BXC Agency Core). Variables: $styles, $scripts, $boot, $theme, $title.
 *
 * @package BXC\Stats
 */
defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>" data-theme="<?php echo esc_attr( $theme ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo $title; // phpcs:ignore -- escapado en App::render. ?></title>
<?php wp_print_styles( $styles ); ?>
<script>
(function(){try{var t=document.documentElement.getAttribute('data-theme');if(t==='system'||!t){t=window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';}document.documentElement.setAttribute('data-resolved-theme',t);}catch(e){}})();
</script>
</head>
<body class="bxc-body">
<a class="bxc-skip" href="#bxc-main">Saltar al contenido</a>
<div id="bxc-app" class="bxc-app" aria-busy="true">
	<div class="bxc-boot"><div class="bxc-spinner" role="status" aria-label="Cargando"></div></div>
</div>
<script id="bxc-boot" type="application/json"><?php echo wp_json_encode( $boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
<?php wp_print_scripts( $scripts ); ?>
</body>
</html>
