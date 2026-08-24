<?php

function invalidateOptionsCache() {
    $cache_dir = sys_get_temp_dir();
    $marker_file = $cache_dir . '/opts_cache_marker.json';
    $marker = ['last_updated' => time()];
    file_put_contents($marker_file, json_encode($marker), LOCK_EX);
}

// =============================================
// Cache del configurador de concentrados
// =============================================

/**
 * Devuelve la ruta del archivo de cache para un reporte.
 */
function configurador_cache_path($reporte_id) {
    return sys_get_temp_dir() . '/configurador_cache_' . intval($reporte_id) . '.json';
}

/**
 * Lee la configuración cacheada de un reporte.
 * Retorna null si no existe o está corrupta.
 */
function readConfiguradorCache($reporte_id) {
    $path = configurador_cache_path($reporte_id);
    if (!file_exists($path)) return null;
    $content = @file_get_contents($path);
    if ($content === false) return null;
    $data = @json_decode($content, true);
    if (!is_array($data) || !isset($data['celdas'])) return null;
    return $data;
}

/**
 * Escribe la configuración de un reporte al cache.
 */
function writeConfiguradorCache($reporte_id, $data) {
    $path = configurador_cache_path($reporte_id);
    $payload = [
        'timestamp' => time(),
        'reporte_id' => intval($reporte_id),
        'data' => $data
    ];
    @file_put_contents($path, json_encode($payload, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

/**
 * Invalida (elimina) el cache de un reporte.
 */
function invalidateConfiguradorCache($reporte_id) {
    $path = configurador_cache_path($reporte_id);
    if (file_exists($path)) {
        @unlink($path);
    }
}

?>

