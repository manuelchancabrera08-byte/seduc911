<?php
if(function_exists('opcache_reset')) {
    opcache_reset();
}

if(!defined('PUBLIC_MENU_PROXY')) {
    define('PUBLIC_MENU_PROXY', true);
}

ob_start();
$__prev_dir = getcwd();
chdir(__DIR__ . "/../reportes");
include __DIR__ . "/../reportes/ubicaciones.php";
$content = ob_get_clean();
chdir($__prev_dir);

$content = preg_replace('#href="ICONOS/#i', 'href="../reportes/ICONOS/', $content);
$content = preg_replace('#src="ICONOS/#i', 'src="../reportes/ICONOS/', $content);
$content = preg_replace('#<image href="([^"]+\.png)"#i', '<image href="../reportes/$1"', $content);

$icon_files = [
    'INICIAL.png',
    'PREESCOLAR.png',
    'PRIMARIA.png',
    'SECUNDARIA.png',
    'MEDIA SUPERIOR.png',
    'LICENCIATURA.png',
    'TÉCNICO.png',
    'TECNICO.png',
    'POSGRADO.png',
    'ESPECIALIDAD.png',
    'FORMACION PARA EL TRABAJO.png',
    'FORMACIÓN PARA EL TRABAJO.png',
    'ESCUELA.png',
    'ICON STREET.png',
    'ICON%20STREET.png'
];
foreach($icon_files as $icon) {
    $content = str_replace("img: '" . $icon . "'", "img: '../reportes/" . $icon . "'", $content);
}

if(strpos($content, '<title>') !== false) {
    $content = preg_replace('/<title>.*?<\/title>/i', '<title>Mapa de Ubicaciones - Portal Público</title>', $content, 1);
}

if(strpos($content, '<head>') !== false) {
    $public_banner = '<div style="background:linear-gradient(135deg,#611232,#8f1f2c);color:white;padding:12px 20px;font-family:Inter,Arial,sans-serif;font-size:0.85rem;display:flex;align-items:center;gap:8px;justify-content:space-between;flex-wrap:wrap;">
        <div style="display:flex;align-items:center;gap:10px;">
            <a href="menu.php" style="color:white;text-decoration:none;background:rgba(255,255,255,0.18);padding:6px 14px;border-radius:20px;font-size:0.8rem;font-weight:500;display:inline-flex;align-items:center;gap:6px;">
                <i class="fa-solid fa-arrow-left" style="font-size:0.75rem;"></i> Volver al menú
            </a>
            <span style="opacity:0.9;">Vista pública · Mapa de Ubicaciones</span>
        </div>
    </div>';
    $public_styles = '<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet"><style>
        body { padding-top: 0 !important; margin: 0; }
        .public-map-banner-spacer { height: 12px; }
    </style>';
    $content = preg_replace('/<body>/i', '<body>' . $public_banner, $content, 1);
    $content = preg_replace('/<\/head>/i', $public_styles . '</head>', $content, 1);
}

echo $content;
