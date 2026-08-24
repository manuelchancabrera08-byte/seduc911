<?php
if(function_exists('opcache_reset')) {
    opcache_reset();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

if(!defined('PUBLIC_MENU_PROXY')) {
    define('PUBLIC_MENU_PROXY', true);
}

ob_start();
$__prev_dir = getcwd();
chdir(__DIR__ . "/../reportes");
include __DIR__ . "/../reportes/resumenestadistico.php";
$content = ob_get_clean();
chdir($__prev_dir);

// Eliminar el script de impresion problematico
$content = preg_replace('/function imprimirTabla\(\)\s*\{.*?^\}/sm', '', $content);

// Banner publico con FontAwesome Y favicon INLINE (para que funcione sin depender del orden)
$public_banner = '<link rel="icon" type="image/png" href="../favicon.png">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<div style="background:linear-gradient(135deg,#611232,#8f1f2c);color:white;padding:12px 20px;font-family:Inter,Arial,sans-serif;font-size:0.85rem;display:flex;align-items:center;gap:8px;justify-content:space-between;flex-wrap:wrap;margin-bottom:18px;">
    <div style="display:flex;align-items:center;gap:10px;">
        <a href="menu.php" style="color:white;text-decoration:none;background:rgba(255,255,255,0.18);padding:6px 14px;border-radius:20px;font-size:0.8rem;font-weight:500;display:inline-flex;align-items:center;gap:6px;">
            <i class="fa-solid fa-arrow-left" style="font-size:0.75rem;"></i> Volver al menú
        </a>
        <span style="opacity:0.9;">Vista pública · Resumen Estadístico</span>
    </div>
</div>';

// Inyectar el banner JUSTO DESPUES de <!DOCTYPE html>
$content = preg_replace('/(<!DOCTYPE html>)/i', '$1' . $public_banner, $content, 1);

// Fallback: si no encontró DOCTYPE, intentar con <html>
if(strpos($content, 'Volver al menú') === false) {
    $content = preg_replace('/(<html[^>]*>)/i', '$1' . $public_banner, $content, 1);
}

// Correcciones de rutas
$content = preg_replace('#href="ICONOS/#i', 'href="../reportes/ICONOS/', $content);
$content = preg_replace('#src="ICONOS/#i', 'src="../reportes/ICONOS/', $content);
$content = preg_replace('#src="ICON%20STREET\.png"#i', 'src="../reportes/ICON STREET.png"', $content);
$content = preg_replace('#<image href="([^"]+\.png)"#i', '<image href="../reportes/$1"', $content);

$icon_files = [
    'INICIAL.png', 'PREESCOLAR.png', 'PRIMARIA.png', 'SECUNDARIA.png',
    'MEDIA SUPERIOR.png', 'LICENCIATURA.png', 'TÉCNICO.png', 'TECNICO.png',
    'POSGRADO.png', 'ESPECIALIDAD.png',
    'FORMACION PARA EL TRABAJO.png', 'FORMACIÓN PARA EL TRABAJO.png',
    'ESCUELA.png', 'ICON STREET.png', 'ICON%20STREET.png'
];
foreach($icon_files as $icon) {
    $content = str_replace("img: '" . $icon . "'", "img: '../reportes/" . $icon . "'", $content);
}

$content = preg_replace('#href="detalle_subnivel\.php#i', 'href="../reportes/detalle_subnivel.php?_public=1&', $content);
$content = preg_replace('#action=""#i', 'action="resumen_publico.php"', $content);

// Cambiar titulo
if(strpos($content, '<title>') !== false) {
    $content = preg_replace('/<title>.*?<\/title>/i', '<title>Resumen Estadístico - Portal Público</title>', $content, 1);
}

// Estilo para que el body no tenga padding-top
if(strpos($content, '<body') !== false) {
    $body_style = '<style>body{padding-top:0!important;margin:0;}</style>';
    if(strpos($content, 'padding-top:0!important') === false) {
        $content = preg_replace('/<\/head>/i', $body_style . '</head>', $content, 1);
    }
}

echo $content;
