<?php

include __DIR__ . "/../includes/conexion.php";
include __DIR__ . "/../includes/auth.php";

if(file_exists(__DIR__ . "/../vendor/autoload.php")) {
    require_once __DIR__ . "/../vendor/autoload.php";
}

class CountCache {
    private static $cache_dir;
    private static $ttl = 60;
    
    public static function init() {
        self::$cache_dir = sys_get_temp_dir();
    }
    
    public static function get($key) {
        $cache_file = self::$cache_dir . '/count_cache_' . md5($key) . '.json';
        if(!file_exists($cache_file)) return false;
        
        $mtime = filemtime($cache_file);
        if((time() - $mtime) > self::$ttl) return false;
        
        $content = file_get_contents($cache_file);
        if($content === false) return false;
        
        return json_decode($content, true);
    }
    
    public static function set($key, $data) {
        $cache_file = self::$cache_dir . '/count_cache_' . md5($key) . '.json';
        $json = json_encode($data);
        
        $temp_file = $cache_file . '.tmp';
        $written = file_put_contents($temp_file, $json, LOCK_EX);
        if($written === false) return false;
        
        if(!rename($temp_file, $cache_file)) {
            @unlink($temp_file);
            return false;
        }
        
        return true;
    }
    
    public static function clear($key) {
        $cache_file = self::$cache_dir . '/count_cache_' . md5($key) . '.json';
        @unlink($cache_file);
    }
}

class DataCache {
    private static $cache_dir;
    private static $ttl = 30;
    
    public static function init() {
        self::$cache_dir = sys_get_temp_dir();
    }
    
    public static function get($key) {
        $cache_file = self::$cache_dir . '/data_cache_' . md5($key) . '.json.gz';
        if(!file_exists($cache_file)) return false;
        
        $mtime = filemtime($cache_file);
        if((time() - $mtime) > self::$ttl) return false;
        
        $content = file_get_contents($cache_file);
        if($content === false) return false;
        
        return json_decode(gzdecode($content), true);
    }
    
    public static function set($key, $data) {
        $cache_file = self::$cache_dir . '/data_cache_' . md5($key) . '.json.gz';
        $json = json_encode($data);
        $compressed = gzencode($json, 6);
        
        $temp_file = $cache_file . '.tmp';
        $written = file_put_contents($temp_file, $compressed, LOCK_EX);
        if($written === false) return false;
        
        if(!rename($temp_file, $cache_file)) {
            @unlink($temp_file);
            return false;
        }
        
        return true;
    }
    
    public static function clear($key) {
        $cache_file = self::$cache_dir . '/data_cache_' . md5($key) . '.json.gz';
        @unlink($cache_file);
    }
}

CountCache::init();
DataCache::init();

CountCache::init();

$es_admin_global = $es_admin && is_null($estado_id);

$reportes_query = "SELECT id, nombre, estado_id FROM reportes";
if(!$es_admin_global) {
    $reportes_query .= " WHERE estado_id = " . (int)$estado_id;
}
$reportes_query .= " ORDER BY id DESC";
$reportes = $db->query($reportes_query)->fetch_all(MYSQLI_ASSOC);
$reporte_id = $_GET['id'] ?? null;

if ($reporte_id) {
    $stmtRep = $db->prepare("SELECT nombre FROM reportes WHERE id = ?");
    $stmtRep->bind_param("i", $reporte_id);
    $stmtRep->execute();
    $stmtRep->bind_result($nombreReporte);
    $stmtRep->fetch();
    $stmtRep->close();
    
    if (!$nombreReporte) die("El reporte no existe.");

    $table_name = "temp_reporte_" . $reporte_id;
    
    $checkTable = $db->query("SHOW TABLES LIKE '$table_name'");
    $tablaExiste = $checkTable && $checkTable->num_rows > 0;
    
    $vistaExiste = $tablaExiste;
    
    // Si no existe la tabla ni la vista, mostrar opción de regenerar
    if (!$vistaExiste && !isset($_GET['regenerando'])) {
        $msgErrorRegenerar = '';
        if (isset($_GET['regenerar_intento'])) {
            $msgErrorRegenerar = '<p style="color:#dc3545;margin-top:10px;">La regeneración automática falló. Por favor, usa el configurador para regenerar la vista.</p>';
        }
        $vistaExiste = false;
    }
    
    $data_source = $table_name;

    $datos = [];
    $columnas_mostrar = ['ID_Registro', 'ciclo'];
    
    $ciclos = [];
    $resCiclos = $db->query("SELECT id, nombre FROM ciclos ORDER BY nombre DESC");
    if($resCiclos) {
        while($row = $resCiclos->fetch_assoc()) $ciclos[$row['id']] = $row['nombre'];
    }
    
    $ciclo_seleccionado = $_GET['ciclo'] ?? '';
    $last_id = isset($_GET['last_id']) ? (int)$_GET['last_id'] : null;
    $pagina = (int)($_GET['pagina'] ?? 1);
    $limite = 500;
    $offset = ($pagina - 1) * $limite;
    $usar_cursor = $last_id !== null && $pagina > 1;
    
    if ($vistaExiste) {
        $cols = $db->prepare("SELECT nombre_columna FROM reporte_columnas WHERE reporte_id = ? ORDER BY orden ASC");
        $cols->bind_param("i", $reporte_id);
        $cols->execute();
        $colsResult = $cols->get_result()->fetch_all(MYSQLI_ASSOC);
        $cols->close();
        foreach ($colsResult as $c) {
            $columnas_mostrar[] = $c['nombre_columna'];
        }

        $filtros_sel = $_GET['fsel'] ?? [];
        $filtros_texto = $_GET['f'] ?? [];

        $where_parts = [];
        $params = [];

        if($ciclo_seleccionado) {
            $where_parts[] = "ciclo = ?";
            $params[] = $ciclo_seleccionado;
        }

        foreach ($columnas_mostrar as $index => $colName) {
            $col_s = str_replace('`', '``', $colName);
            if (isset($filtros_sel[$index]) && trim($filtros_sel[$index]) !== '') {
                $vals = array_filter(array_map('trim', explode('|', $filtros_sel[$index])), function($v) { return $v !== ''; });
                if(!empty($vals)) {
                    $placeholders = implode(',', array_fill(0, count($vals), '?'));
                    $where_parts[] = "`$col_s` IN ($placeholders)";
                    foreach($vals as $v) $params[] = $v;
                }
            } elseif (isset($filtros_texto[$index]) && trim($filtros_texto[$index]) !== '') {
                $where_parts[] = "`$col_s` LIKE ?";
                $params[] = "%" . trim($filtros_texto[$index]) . "%";
            }
        }
        
        $where_sql = count($where_parts) > 0 ? "WHERE " . implode(" AND ", $where_parts) : "WHERE 1=1";
        
        $cache_key = $data_source . '|' . $where_sql . '|' . json_encode($params);
        $cached_count = CountCache::get($cache_key);
        
        if($cached_count !== false) {
            $total_registros = $cached_count;
        } else {
            $count_stmt = $db->prepare("SELECT COUNT(*) as total FROM `$data_source` $where_sql");
            if(!empty($params)) {
                $count_stmt->bind_param(str_repeat('s', count($params)), ...$params);
            }
            $count_stmt->execute();
            $total_registros = $count_stmt->get_result()->fetch_assoc()['total'];
            $count_stmt->close();
            CountCache::set($cache_key, $total_registros);
        }
        
        $total_paginas = ceil($total_registros / $limite);
        
        $es_exportacion = isset($_GET['export']) && $_GET['export'] === 'excel';
        
        if($es_exportacion) {
            if($usar_cursor) {
                $sql = "SELECT * FROM `$data_source` $where_sql AND ID_Registro > ? ORDER BY CAST(orden_bloque AS SIGNED), ID_Registro ASC";
                $stmt = $db->prepare($sql);
                $params_with_cursor = array_merge($params, [$last_id]);
                $types = str_repeat('s', count($params_with_cursor));
                $stmt->bind_param($types, ...$params_with_cursor);
            } else {
                $sql = "SELECT * FROM `$data_source` $where_sql ORDER BY CAST(orden_bloque AS SIGNED), ID_Registro ASC";
                $stmt = $db->prepare($sql);
                if (!empty($params)) {
                    $types = str_repeat('s', count($params));
                    $stmt->bind_param($types, ...$params);
                }
            }
            $stmt->execute();
            $datos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            
            header("Content-Type: application/vnd.ms-excel; charset=utf-8");
            header("Content-Disposition: attachment; filename=\"{$nombreReporte}.xls\"");
            header("Pragma: no-cache");
            header("Expires: 0");
            
            echo "\xEF\xBB\xBF";
            echo "<meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\">";
            
            echo "<table border='1'>";
            echo "<tr>";
            foreach ($columnas_mostrar as $col) {
                echo "<th style='background-color:#611232; color:white;'>" . htmlspecialchars($col) . "</th>";
            }
            echo "</tr>";
            
            foreach ($datos as $fila) {
                echo "<tr>";
                foreach ($columnas_mostrar as $col) {
                    echo "<td>" . htmlspecialchars($fila[$col] ?? '') . "</td>";
                }
                echo "</tr>";
            }
            echo "</table>";
            exit;
        }
        
        $data_cache_key = $data_source . '|' . $where_sql . '|' . json_encode($params) . '|pag' . $pagina . '|last' . ($last_id ?? '0');
        $cached_data = DataCache::get($data_cache_key);
        
        if($cached_data !== false) {
            $datos_render = $cached_data['datos'];
            $prev_last_id = $cached_data['prev_last_id'];
        } else {
            if($usar_cursor) {
                $sql = "SELECT * FROM `$data_source` $where_sql AND ID_Registro > ? ORDER BY CAST(orden_bloque AS SIGNED), ID_Registro ASC LIMIT $limite";
                $stmt = $db->prepare($sql);
                if (!$stmt) {
                    die("Error en prepare: " . $db->error . "<br>SQL: " . htmlspecialchars($sql));
                }
                $params_with_cursor = array_merge($params, [$last_id]);
                $types = str_repeat('s', count($params_with_cursor));
                $stmt->bind_param($types, ...$params_with_cursor);
            } else {
                $sql = "SELECT * FROM `$data_source` $where_sql ORDER BY CAST(orden_bloque AS SIGNED), ID_Registro ASC LIMIT $limite OFFSET $offset";
                $stmt = $db->prepare($sql);
                if (!$stmt) {
                    die("Error en prepare: " . $db->error . "<br>SQL: " . htmlspecialchars($sql));
                }
                if (!empty($params)) {
                    $types = str_repeat('s', count($params));
                    $stmt->bind_param($types, ...$params);
                }
            }
            if (!$stmt->execute()) {
                die("Error en execute: " . $stmt->error . "<br>SQL: " . htmlspecialchars($sql));
            }
            $result = $stmt->get_result();
            $stmt->close();
            
            $prev_last_id = null;
            $primer_row = true;
            $datos_render = [];
            while ($row = $result->fetch_assoc()) {
                if($primer_row) {
                    $prev_last_id = $row['ID_Registro'];
                    $primer_row = false;
                }
                $datos_render[] = $row;
            }
            
            DataCache::set($data_cache_key, ['datos' => $datos_render, 'prev_last_id' => $prev_last_id]);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Visor de Concentrados</title>
    <link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/estilos.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    
    <style>
        :root { --primary: #611232; --primary-hover: #4a0f26; --bg-body: #f3f4f6; --card-bg: #ffffff; --text-main: #111827; --text-muted: #6b7280; --border: #e5e7eb; --bloque-bg: #fce4ec; --bloque-text: #611232; }
        body { font-family: 'Inter', sans-serif; background-color: var(--bg-body); color: var(--text-main); margin: 0; padding: 30px 20px; }
        .container { max-width: 100%; margin: 0 auto; padding: 0 20px; }
        input[type="checkbox"].fc-chk, input[type="checkbox"].fc-all {
            width: 16px !important;
            height: 16px !important;
            accent-color: #007bff !important;
            cursor: pointer !important;
            flex-shrink: 0;
            -webkit-appearance: checkbox !important;
            -moz-appearance: checkbox !important;
            appearance: checkbox !important;
        }
        .card { background: var(--card-bg); border-radius: 12px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05), 0 2px 4px -1px rgba(0,0,0,0.03); padding: 24px; margin-bottom: 24px; }
        h1, h2, h3 { margin-top: 0; font-weight: 600; }
        .page-title { font-size: 1.5rem; color: var(--text-main); display: flex; align-items: center; gap: 10px; }
        .btn { display: inline-flex; align-items: center; gap: 8px; padding: 10px 16px; border: none; border-radius: 8px; font-size: 0.875rem; font-weight: 500; cursor: pointer; text-decoration: none; transition: all 0.2s ease; }
        .btn-primary { background: var(--primary); color: white; }
        .btn-primary:hover { background: var(--primary-hover); box-shadow: 0 4px 12px rgba(97, 18, 50, 0.2); }
        .btn-outline { background: white; color: var(--text-main); border: 1px solid var(--border); }
        .btn-outline:hover { background: var(--bg-body); }
        .btn-yellow { background: #ffc107; color: black; }
        .btn-green { background: #28a745; color: white; }
        .table-container { overflow-x: auto; border-radius: 10px; border: 1px solid var(--border); background: var(--card-bg); max-height: 75vh; }
        table { width: 100%; border-collapse: separate; border-spacing: 0; text-align: left; }
        th { background: #611232; color: white; font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; padding: 14px 20px; border-bottom: 1px solid var(--border); position: sticky; top: 0; z-index: 10; }
        td { padding: 14px 20px; font-size: 0.875rem; border-bottom: 1px solid var(--border); color: var(--text-main); }
        tr:last-child td { border-bottom: none; }
        tbody tr:hover { background-color: #f9fafb; }
        .tr-bloque td { background-color: var(--bloque-bg) !important; color: var(--bloque-text); font-weight: 600; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.05em; padding: 12px 20px; border-bottom: 1px solid #f8bbd0; }
        .reporte-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 16px; margin-top: 20px; }
        .reporte-card { background: white; border: 1px solid var(--border); padding: 20px; border-radius: 10px; text-decoration: none; color: var(--text-main); transition: all 0.2s; display: flex; align-items: center; gap: 15px; }
        .reporte-card i { font-size: 1.5rem; color: var(--primary); background: #fce4ec; padding: 12px; border-radius: 8px; }
        .reporte-card:hover { border-color: var(--primary); transform: translateY(-2px); box-shadow: 0 10px 15px -3px rgba(0,0,0,0.05); }
        .reporte-card h3 { margin: 0; font-size: 1rem; }
        .empty-state { text-align: center; padding: 40px 20px; color: var(--text-muted); }
        .empty-state i { font-size: 3rem; color: #d1d5db; margin-bottom: 15px; }
        
        .row-filters th { background: #611232; padding: 8px 10px; border-bottom: 2px solid var(--border); top: 45px; z-index: 9; color: white; }
        .input-filter { width: 100%; padding: 8px; border: 1px solid #ced4da; border-radius: 4px; font-size: 0.8rem; box-sizing: border-box; transition: 0.2s; }
        .input-filter:focus { border-color: var(--primary); outline: none; box-shadow: 0 0 0 2px rgba(97, 18, 50, 0.1); }
        .filter-dropdown { position: relative; width: 100%; }
        .filter-btn { width: 100%; background: #fff; border: 1px solid #ced4da; border-radius: 4px; padding: 6px 8px; font-size: 0.78rem; cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: 4px; color: #495057; }
        .filter-btn:hover { border-color: var(--primary); }
        .filter-btn.has-values { background: #611232; border-color: #611232; color: #fff; font-weight: 600; }
        .filter-btn.has-values .filter-icon { color: #fff; }
        .filter-btn.has-values .filter-btn-label { color: #fff; }
        .filter-icon { font-size: 0.85rem; }
        .filter-popup { position: absolute; top: calc(100% + 4px); left: 0; min-width: 240px; max-width: 320px; width: 280px; background: #fff; border: 1px solid #d1d5db; border-radius: 6px; box-shadow: 0 8px 20px rgba(0,0,0,0.15); z-index: 1000; display: flex; flex-direction: column; max-height: 80vh; }
        .filter-popup-header { padding: 8px; border-bottom: 1px solid #e5e7eb; flex-shrink: 0; }
        .filter-search { width: 100%; padding: 5px 8px; border: 1px solid #d1d5db; border-radius: 4px; font-size: 0.75rem; box-sizing: border-box; }
        .filter-popup-body { flex: 1 1 auto; overflow-y: auto; padding: 4px 0; min-height: 150px; max-height: 60vh; }
        .filter-popup-body label { display: flex; align-items: center; gap: 6px; padding: 4px 10px; font-size: 0.78rem; cursor: pointer; user-select: none; color: #111827; }
        .filter-popup-body label:hover { background: #f3f4f6; }
        .filter-popup-footer { display: flex; gap: 4px; padding: 8px; border-top: 1px solid #e5e7eb; justify-content: space-between; }
        .btn-tiny { padding: 4px 10px; border: 1px solid #d1d5db; background: #fff; border-radius: 4px; font-size: 0.72rem; cursor: pointer; }
        .btn-tiny:hover { background: #f3f4f6; }
        .btn-primary-tiny { background: var(--primary); color: #fff; border-color: var(--primary); }
        .btn-primary-tiny:hover { background: var(--primary-hover); }
        .filter-loading { padding: 14px; text-align: center; color: #6b7280; font-size: 0.78rem; }
        
        .loading-overlay { position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(255,255,255,0.9); display: flex; justify-content: center; align-items: center; z-index: 9999; }
        .loading-spinner { width: 50px; height: 50px; border: 5px solid #f3f3f3; border-top: 5px solid #611232; border-radius: 50%; animation: spin 1s linear infinite; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
    </style>
</head>
<body>

<div class="loading-overlay" id="loadingOverlay" style="display:none;"><div class="loading-spinner"></div></div>

<div class="container">

<?php if (!$reporte_id) { ?>
    <div class="card">
        <h2 class="page-title"><i class="fa-solid fa-chart-pie"></i> Mis Concentrados</h2>
        
        <div class="reporte-grid">
            <?php foreach ($reportes as $rep): ?>
                <a href="?id=<?= $rep['id'] ?>" class="reporte-card" onclick="document.getElementById('loadingOverlay').style.display='flex'">
                    <i class="fa-solid fa-table"></i>
                    <div>
                        <h3><?= htmlspecialchars($rep['nombre']) ?></h3>
                        <span style="font-size: 0.75rem; color: var(--text-muted);">Hacer clic para abrir</span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
        
        <?php if(empty($reportes)): ?>
            <div class="empty-state">
                <i class="fa-regular fa-folder-open"></i>
                <h3>No tienes concentrados creados</h3>
                <p>Usa el configurador para crear tu primer reporte.</p>
                <a href="configurador.php" class="btn btn-primary" style="margin-top:15px;">Ir al Configurador</a>
            </div>
        <?php endif; ?>
    </div>

<?php } else { ?>

    <div class="card" style="padding-bottom: 15px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px;">
            <h1 class="page-title" style="margin:0;"><i class="fa-solid fa-chart-bar"></i> <?= htmlspecialchars($nombreReporte) ?></h1>
            
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <button type="submit" form="formFiltros" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Buscar / Filtrar</button>
                <a href="?id=<?= $reporte_id ?>" class="btn btn-outline"><i class="fa-solid fa-eraser"></i> Limpiar Filtros</a>
                
                <button type="submit" name="export" value="excel" form="formFiltros" class="btn" style="background:#107c41; color:white;">
                    <i class="fa-solid fa-file-excel"></i> Exportar a Excel
                </button>
                
                <a href="configurador.php?id=<?= htmlspecialchars($reporte_id) ?>" class="btn btn-yellow"><i class="fa-solid fa-pen"></i> Editar Configuración</a>
                <a href="ver_concentrado.php" class="btn btn-outline"><i class="fa-solid fa-arrow-left"></i> Volver</a>
            </div>
        </div>
    </div>

    <?php if (!$vistaExiste) { ?>
        <div class='card'><div class='empty-state'><i class='fa-solid fa-triangle-exclamation'></i><h3>Vista no encontrada</h3><p>La vista SQL para este concentrado no se ha generado o necesita actualizarse.</p><a href="configurador.php?id=<?= $reporte_id ?>" class="btn btn-primary" style="margin-top:15px;"><i class="fa-solid fa-pen"></i> Ir al Configurador y guardar para regenerar</a></div></div>
    <?php } else { ?>

    <form id="formFiltros" method="GET" action="">
        <input type="hidden" name="id" value="<?= htmlspecialchars($reporte_id) ?>">
        <input type="hidden" name="pagina" value="<?= $pagina ?>" id="inputPagina">
        
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; padding:12px 15px; background:#f8f9fa; border-radius:6px;">
            <span class="pagination-info" style="color:#666; font-size:13px;"><?= number_format($total_registros) ?> registros | pág. <?= $pagina ?> de <?= $total_paginas ?></span>
            <div class="pagination-buttons" style="display:flex; gap:5px; align-items:center;">
                <?php if($pagina > 1): ?>
                    <a href="#" onclick="goToPage(1);return false;" class="btn btn-outline" style="padding:5px 10px; font-size:12px;" title="Primera">«</a>
                    <a href="#" onclick="goToPage(<?= $pagina - 1 ?>);return false;" class="btn btn-outline" style="padding:5px 10px; font-size:12px;" title="Anterior">‹</a>
                <?php endif; ?>
                
                <?php
                $rango = 2;
                $paginas_rango = [];
                
                $inicio = max(1, $pagina - $rango);
                $fin = min($total_paginas, $pagina + $rango);
                
                if ($inicio > 1) {
                    $paginas_rango[] = 1;
                    if ($inicio > 2) $paginas_rango[] = '...';
                }
                
                for ($i = $inicio; $i <= $fin; $i++) {
                    $paginas_rango[] = $i;
                }
                
                if ($fin < $total_paginas) {
                    if ($fin < $total_paginas - 1) $paginas_rango[] = '...';
                    $paginas_rango[] = $total_paginas;
                }
                
                foreach ($paginas_rango as $p):
                    if ($p === '...'): ?>
                        <span style="color:#999; padding:0 5px;">...</span>
                    <?php elseif ($p == $pagina): ?>
                        <span style="background:var(--primary); color:white; padding:5px 12px; border-radius:4px; font-size:12px; font-weight:600;"><?= $p ?></span>
                    <?php else: ?>
                        <a href="#" onclick="goToPage(<?= $p ?>);return false;" style="padding:5px 10px; font-size:12px; color:var(--primary); text-decoration:none; border:1px solid #e5e7eb; border-radius:4px;"><?= $p ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php if($pagina < $total_paginas): ?>
                    <a href="#" onclick="goToPage(<?= $pagina + 1 ?>);return false;" class="btn btn-outline" style="padding:5px 10px; font-size:12px;" title="Siguiente">›</a>
                    <a href="#" onclick="goToPage(<?= $total_paginas ?>);return false;" class="btn btn-outline" style="padding:5px 10px; font-size:12px;" title="Última">»</a>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="table-container shadow-sm">
            <table>
                <thead>
                    <tr>
                        <?php foreach ($columnas_mostrar as $col): ?>
                            <th style="background:#611232;color:white;"><?= htmlspecialchars($col) ?></th>
                        <?php endforeach; ?>
                    </tr>
                    
                    <tr class="row-filters">
                        <?php foreach ($columnas_mostrar as $index => $col): ?>
                            <th class="filter-cell" data-col="<?= htmlspecialchars($col) ?>" data-index="<?= $index ?>">
                                <div class="filter-dropdown" id="fd-<?= $index ?>">
                                    <button type="button" class="filter-btn" onclick="toggleFilterDropdown(<?= $index ?>)">
                                        <i class="fa-solid fa-filter filter-icon"></i> <span class="filter-btn-label">Filtrar</span>
                                    </button>
                                    <div class="filter-popup" id="fp-<?= $index ?>" style="display:none;">
                                        <div class="filter-popup-header">
                                            <input type="text" class="filter-search" placeholder="Buscar..." oninput="filterSearchInPopup(<?= $index ?>)">
                                        </div>
                                        <div class="filter-popup-body" id="fpb-<?= $index ?>">
                                            <div class="filter-loading">Cargando...</div>
                                        </div>
                                        <div class="filter-popup-footer">
                                            <button type="button" class="btn-tiny" onclick="filterSelectAll(<?= $index ?>)">Todos</button>
                                            <button type="button" class="btn-tiny" onclick="filterSelectNone(<?= $index ?>)">Ninguno</button>
                                            <button type="button" class="btn-tiny btn-primary-tiny" onclick="applyFilterPopup(<?= $index ?>)">Aplicar</button>
                                        </div>
                                    </div>
                                </div>
                                <input type="hidden" name="fsel[<?= $index ?>]" id="fsel-<?= $index ?>" value="<?= htmlspecialchars($_GET['fsel'][$index] ?? '') ?>">
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    if (empty($datos_render)) {
                        $colspan = count($columnas_mostrar);
                        echo "<tr><td colspan='{$colspan}'><div class='empty-state'><i class='fa-solid fa-magnifying-glass'></i><h3>No hay resultados</h3><p>Intenta con otras palabras en los filtros.</p></div></td></tr>";
                    } else {
                        foreach ($datos_render as $fila) {
                            echo "<tr>";
                            foreach ($columnas_mostrar as $col) {
                                $val = $fila[$col];
                                
                                if ($col === 'ID_Registro') {
                                    echo "<td><span style='background:#f3f4f6; padding:4px 8px; border-radius:4px; font-size:0.75rem; color:#6b7280; font-weight:600;'># {$val}</span></td>";
                                } 
                                else if ($val === "" || $val === null) {
                                    echo "<td><span style='color: #d1d5db;'>-</span></td>";
                                } else {
                                    echo "<td>" . htmlspecialchars($val) . "</td>";
                                }
                            }
                            echo "</tr>";
                        }
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </form>
    
    <?php } ?>

<?php } ?>
</div>

<script>
function cambiarCiclo(ciclo) {
    let url = new URL(window.location.href);
    url.searchParams.set('ciclo', ciclo);
    url.searchParams.delete('f');
    window.location.href = url.toString();
}

// Mostrar spinner cuando hay un reporte seleccionado (no al exportar, solo al hacer click)
(function() {
    const urlParams = new URLSearchParams(window.location.search);
    const hasId = urlParams.has('id');
    const overlay = document.getElementById('loadingOverlay');

    if (hasId && !urlParams.has('export')) {
        if(overlay) overlay.style.display = 'flex';

        window.addEventListener('load', function() {
            setTimeout(function() {
                if(overlay) overlay.style.display = 'none';
            }, 800);
        });
    }
})();

const REPORTE_ID = <?= (int)$reporte_id ?>;
const filterState = {};
const filterStateTotal = {};

document.addEventListener('click', function(e) {
    if(!e.target.closest('.filter-dropdown')) {
        document.querySelectorAll('.filter-popup').forEach(p => p.style.display = 'none');
    }
});

function toggleFilterDropdown(idx) {
    const popup = document.getElementById('fp-' + idx);
    const isVisible = popup.style.display === 'block';
    document.querySelectorAll('.filter-popup').forEach(p => p.style.display = 'none');
    if(!isVisible) {
        popup.style.display = 'block';
        loadFilterValues(idx);
    }
}

function loadFilterValues(idx) {
    const cell = document.querySelector('.filter-cell[data-index="' + idx + '"]');
    const col = cell.dataset.col;
    const body = document.getElementById('fpb-' + idx);
    body.innerHTML = '<div class="filter-loading">Cargando...</div>';

    const otherFilters = {};
    document.querySelectorAll('.filter-cell').forEach(c => {
        const i = c.dataset.index;
        if(parseInt(i) === idx) return;
        const sel = filterState[i];
        if(sel && sel.length > 0) otherFilters[c.dataset.col] = sel;
    });

    const basePath = window.location.pathname.substring(0, window.location.pathname.lastIndexOf('/') + 1);
    const params = 'id=' + REPORTE_ID + '&col=' + encodeURIComponent(col);
    const filtrosParams = Object.keys(otherFilters).map(k => '&filtros[' + encodeURIComponent(k) + '][]=' + encodeURIComponent(otherFilters[k].join('|'))).join('');
    const url = basePath + 'get_column_values.php?' + params + filtrosParams;

    fetch(url, {cache: 'no-store'})
        .then(r => { if(!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
        .then(data => {
            if(data.error) {
                body.innerHTML = '<div class="filter-loading">Error: ' + data.error + '</div>';
                return;
            }
            const hadPrevSelection = Array.isArray(filterState[idx]) && filterState[idx].length > 0;
            const allVals = data.valores.map(v => v.val);
            const isFullSelection = hadPrevSelection && filterState[idx].length === allVals.length && allVals.every(v => filterState[idx].includes(v));
            const selected = hadPrevSelection ? filterState[idx] : null;
            let html = '<label style="font-weight:600; border-bottom:1px solid #e5e7eb;"><input type="checkbox" class="fc-all" onchange="filterToggleAllInPopup(' + idx + ', this.checked)"> (Seleccionar todo)</label>';
            data.valores.forEach(v => {
                let checked;
                if(selected === null) {
                    checked = 'checked';
                } else {
                    checked = selected.includes(v.val) ? 'checked' : '';
                }
                html += '<label class="fc-item" data-txt="' + escapeAttr(v.txt) + '"><input type="checkbox" class="fc-chk" value="' + escapeAttr(v.val) + '" ' + checked + '> ' + escapeHtml(v.txt) + '</label>';
            });
            body.innerHTML = html;

            if(selected === null && data.valores.length > 0) {
                filterState[idx] = data.valores.map(v => v.val);
            }
            filterStateTotal[idx] = data.valores.length;
            if(isFullSelection) {
                const allBox = body.querySelector('.fc-all');
                if(allBox) { allBox.checked = true; allBox.indeterminate = false; }
            }
            syncSelectAllCheckbox(idx);
            updateButtonLabel(idx);
        })
        .catch(err => {
            body.innerHTML = '<div class="filter-loading">Error de red</div>';
        });
}

function syncSelectAllCheckbox(idx) {
    const chks = document.querySelectorAll('#fpb-' + idx + ' .fc-chk');
    const checked = document.querySelectorAll('#fpb-' + idx + ' .fc-chk:checked');
    const allBox = document.querySelector('#fpb-' + idx + ' .fc-all');
    if(!allBox) return;
    if(checked.length === 0) {
        allBox.checked = false;
        allBox.indeterminate = false;
    } else if(checked.length === chks.length) {
        allBox.checked = true;
        allBox.indeterminate = false;
    } else {
        allBox.checked = false;
        allBox.indeterminate = true;
    }
}

function updateButtonLabel(idx) {
    const btn = document.querySelector('#fd-' + idx + ' .filter-btn');
    const label = btn.querySelector('.filter-btn-label');
    const vals = filterState[idx] || [];
    const totalAvailable = filterStateTotal[idx] || 0;
    const isFullSelection = totalAvailable > 0 && vals.length >= totalAvailable;
    if(vals.length === 0 || isFullSelection) {
        btn.classList.remove('has-values');
        label.textContent = 'Filtrar';
    } else {
        btn.classList.add('has-values');
        label.textContent = vals.length + ' sel.';
    }
}

function filterSearchInPopup(idx) {
    const q = document.getElementById('fp-' + idx).querySelector('.filter-search').value.toLowerCase();
    document.querySelectorAll('#fpb-' + idx + ' .fc-item').forEach(l => {
        l.style.display = l.dataset.txt.toLowerCase().includes(q) ? '' : 'none';
    });
}

function filterToggleAllInPopup(idx, checked) {
    document.querySelectorAll('#fpb-' + idx + ' .fc-item').forEach(l => {
        if(l.style.display !== 'none') {
            l.querySelector('.fc-chk').checked = checked;
        }
    });
}

function filterSelectAll(idx) {
    document.querySelectorAll('#fpb-' + idx + ' .fc-chk').forEach(c => {
        if(c.closest('.fc-item').style.display !== 'none') c.checked = true;
    });
}

function filterSelectNone(idx) {
    document.querySelectorAll('#fpb-' + idx + ' .fc-chk').forEach(c => c.checked = false);
}

function applyFilterPopup(idx) {
    const vals = Array.from(document.querySelectorAll('#fpb-' + idx + ' .fc-chk:checked')).map(c => c.value);
    filterState[idx] = vals;
    updateButtonLabel(idx);
    document.getElementById('fsel-' + idx).value = vals.join('|');
    document.getElementById('fp-' + idx).style.display = 'none';
    document.getElementById('inputPagina').value = '1';
    fetchTableAjax();
}

function fetchTableAjax() {
    const tbody = document.querySelector('.table-container table tbody');
    if(!tbody) return;
    tbody.style.opacity = '0.5';

    const form = document.getElementById('formFiltros');
    const fd = new FormData(form);
    const params = new URLSearchParams();
    for(const [k,v] of fd.entries()) {
        if(k === 'pagina') continue;
        if(v !== '') params.append(k, v);
    }
    params.set('pagina', document.getElementById('inputPagina').value || '1');
    const url = 'fetch_table.php?' + params.toString();

    fetch(url, {cache: 'no-store'})
        .then(r => r.json())
        .then(data => {
            if(data.error) { tbody.style.opacity = '1'; return; }
            tbody.innerHTML = data.rows;
            tbody.style.opacity = '1';
            const info = document.querySelector('.pagination-info');
            if(info) info.textContent = data.total.toLocaleString() + ' registros | pág. ' + data.pagina + ' de ' + data.total_paginas;
            renderPagination(data.pagina, data.total_paginas);
            const newUrl = window.location.pathname + '?' + params.toString();
            window.history.replaceState({}, '', newUrl);
        })
        .catch(err => {
            tbody.style.opacity = '1';
            console.error('Error al filtrar:', err);
        });
}

function renderPagination(pagina, total_paginas) {
    const container = document.querySelector('.pagination-buttons');
    if(!container) return;
    let html = '';
    if(pagina > 1) {
        html += '<a href="#" onclick="goToPage(1);return false;" class="btn btn-outline" style="padding:4px 8px;font-size:11px;" title="Primera">«</a>';
        html += '<a href="#" onclick="goToPage(' + (pagina-1) + ');return false;" class="btn btn-outline" style="padding:4px 8px;font-size:11px;" title="Anterior">‹</a>';
    }
    const rango = 2;
    const inicio = Math.max(1, pagina - rango);
    const fin = Math.min(total_paginas, pagina + rango);
    const paginas_rango = [];
    if(inicio > 1) {
        paginas_rango.push(1);
        if(inicio > 2) paginas_rango.push('...');
    }
    for(let i = inicio; i <= fin; i++) paginas_rango.push(i);
    if(fin < total_paginas) {
        if(fin < total_paginas - 1) paginas_rango.push('...');
        paginas_rango.push(total_paginas);
    }
    paginas_rango.forEach(p => {
        if(p === '...') {
            html += '<span style="color:#999;padding:0 4px;">...</span>';
        } else if(p === pagina) {
            html += '<span style="background:var(--primary);color:white;padding:4px 10px;border-radius:4px;font-size:11px;font-weight:600;">' + p + '</span>';
        } else {
            html += '<a href="#" onclick="goToPage(' + p + ');return false;" style="padding:4px 8px;font-size:11px;color:var(--primary);text-decoration:none;border:1px solid #e5e7eb;border-radius:4px;">' + p + '</a>';
        }
    });
    if(pagina < total_paginas) {
        html += '<a href="#" onclick="goToPage(' + (pagina+1) + ');return false;" class="btn btn-outline" style="padding:4px 8px;font-size:11px;" title="Siguiente">›</a>';
        html += '<a href="#" onclick="goToPage(' + total_paginas + ');return false;" class="btn btn-outline" style="padding:4px 8px;font-size:11px;" title="Última">»</a>';
    }
    container.innerHTML = html;
}

function goToPage(p) {
    document.getElementById('inputPagina').value = p;
    fetchTableAjax();
}

function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}
function escapeAttr(s) {
    return String(s).replace(/"/g, '&quot;');
}

document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.filter-cell').forEach(cell => {
        const idx = parseInt(cell.dataset.index);
        const hidden = document.getElementById('fsel-' + idx);
        if(hidden && hidden.value) {
            filterState[idx] = hidden.value.split('|');
        }
    });
});
</script>
</body>
</html>