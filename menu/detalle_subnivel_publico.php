<?php
if(function_exists('opcache_reset')) {
    opcache_reset();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

if(!defined('PUBLIC_MENU_PROXY')) {
    define('PUBLIC_MENU_PROXY', true);
}

// Banner publico (mismo estilo que resumen_publico.php)
$public_banner = '<link rel="icon" type="image/png" href="../favicon.png">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<div style="background:linear-gradient(135deg,#611232,#8f1f2c);color:white;padding:12px 20px;font-family:Inter,Arial,sans-serif;font-size:0.85rem;display:flex;align-items:center;gap:8px;justify-content:space-between;flex-wrap:wrap;margin-bottom:18px;">
    <div style="display:flex;align-items:center;gap:10px;">
        <a href="resumen_publico.php" style="color:white;text-decoration:none;background:rgba(255,255,255,0.18);padding:6px 14px;border-radius:20px;font-size:0.8rem;font-weight:500;display:inline-flex;align-items:center;gap:6px;">
            <i class="fa-solid fa-arrow-left" style="font-size:0.75rem;"></i> Volver al resumen
        </a>
        <span style="opacity:0.9;">Vista pública · Detalle de Estadísticas</span>
    </div>
</div>
<style>body{padding-top:0!important;margin:0;}</style>';

// Capturar el output de detalle_subnivel.php
ob_start();
$__prev_dir = getcwd();
chdir(__DIR__ . "/../reportes");
include __DIR__ . "/../reportes/detalle_subnivel.php";
$content = ob_get_clean();
chdir($__prev_dir);

// Corregir rutas de assets
$content = preg_replace('#href="favicon\.png"#i', 'href="../favicon.png"', $content);
$content = preg_replace('#src="ICON%20STREET\.png"#i', 'src="../reportes/ICON STREET.png"', $content);
$content = preg_replace('#<image href="([^"]+\.png)"#i', '<image href="../reportes/$1"', $content);
$content = preg_replace('#href="resumenestadistico\.php#i', 'href="resumen_publico.php?', $content);
$content = preg_replace('#action=""#i', 'action="detalle_subnivel_publico.php"', $content);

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

// Inyectar el banner al inicio del body
$content = preg_replace('/(<!DOCTYPE html>)/i', '$1' . $public_banner, $content, 1);

// Si el archivo se carga sin sesión, puede que devuelva el login. En ese caso,
// mostrar un mensaje.
if(strpos($content, 'Acceso al sistema') !== false || strpos($content, 'name="usuario"') !== false) {
    // El auth.php redirigió al login porque no hay sesión
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Detalle - Vista Pública</title>';
    echo '<link rel="icon" type="image/png" href="../favicon.png">';
    echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">';
    echo '<style>body{margin:0;padding:20px;font-family:Inter,Arial,sans-serif;background:#f4f4f4;}</style>';
    echo '</head><body>';
    echo $public_banner;
    echo '<div style="background:#fff8e1;border:1px solid #ffe082;padding:15px;border-radius:6px;color:#7c5a00;margin-top:20px;">';
    echo '<p><strong>Atención:</strong> El detalle no se puede mostrar en la vista pública porque el sistema requiere autenticación.</p>';
    echo '<p>Por favor, accede desde la versión autenticada del sistema en <a href="../main.php?m=reportes&s=resumen">Resumen Estadístico</a>.</p>';
    echo '</div></body></html>';
    exit;
}

echo $content;
