<?php
if(!defined('IN_PUBLIC_MENU')) {
    $current_page = basename($_SERVER['PHP_SELF']);
    echo '<nav class="sub-nav">';
    if(tienePermiso('indicadores', 'dashboard')) {
        echo '<a href="index.php"' . ($current_page === 'index.php' ? ' class="active"' : '') . '><i class="fa-solid fa-chart-line"></i> Dashboard</a>';
    }
    if(tienePermiso('indicadores', 'explorador')) {
        echo '<a href="explorador.php"' . ($current_page === 'explorador.php' ? ' class="active"' : '') . '><i class="fa-solid fa-magnifying-glass-chart"></i> Explorador</a>';
    }
    if(tienePermiso('indicadores', 'indicadores_sep')) {
        echo '<a href="indicadores_sep.php"' . ($current_page === 'indicadores_sep.php' ? ' class="active"' : '') . '><i class="fa-solid fa-chart-simple"></i> Indicadores SEP</a>';
    }
    if(tienePermiso('indicadores', 'constructor_sep')) {
        echo '<a href="constructor_sep.php"' . ($current_page === 'constructor_sep.php' ? ' class="active"' : '') . '><i class="fa-solid fa-wand-magic-sparkles"></i> Constructor SEP</a>';
    }
    if(tienePermiso('indicadores', 'reporte_municipal')) {
        echo '<a href="reporte_municipal.php"' . ($current_page === 'reporte_municipal.php' ? ' class="active"' : '') . '><i class="fa-solid fa-map-location-dot"></i> Reporte Municipal</a>';
    }
    if(tienePermiso('indicadores', 'constructor')) {
        echo '<a href="constructor.php"' . ($current_page === 'constructor.php' ? ' class="active"' : '') . '><i class="fa-solid fa-wand-magic-sparkles"></i> Constructor (legacy)</a>';
    }
    if(tienePermiso('indicadores', 'historial')) {
        echo '<a href="historial.php"' . ($current_page === 'historial.php' ? ' class="active"' : '') . '><i class="fa-solid fa-clock-rotate-left"></i> Historial</a>';
    }
    echo '</nav>';
}
?>
