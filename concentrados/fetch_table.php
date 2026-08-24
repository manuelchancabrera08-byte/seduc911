<?php
include __DIR__ . "/../includes/conexion.php";
include __DIR__ . "/../includes/auth.php";

$reporte_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if($reporte_id <= 0) { echo json_encode(['error' => 'id inválido']); exit; }

$tablas_posibles = [
    "temp_reporte_{$reporte_id}",
    "vista_reporte_{$reporte_id}"
];
$tabla_encontrada = null;
foreach($tablas_posibles as $t) {
    $chk = $db->query("SHOW TABLES LIKE '" . $db->real_escape_string($t) . "'");
    if($chk && $chk->num_rows > 0) { $tabla_encontrada = $t; break; }
}
if(!$tabla_encontrada) { echo json_encode(['error' => 'Tabla no encontrada']); exit; }

$stmtRep = $db->prepare("SELECT nombre FROM reportes WHERE id = ?");
$stmtRep->bind_param("i", $reporte_id);
$stmtRep->execute();
$stmtRep->bind_result($nombreReporte);
$stmtRep->fetch();
$stmtRep->close();

$columnas_mostrar = ['ID_Registro', 'ciclo'];
$cols = $db->prepare("SELECT nombre_columna FROM reporte_columnas WHERE reporte_id = ? ORDER BY orden ASC");
$cols->bind_param("i", $reporte_id);
$cols->execute();
foreach($cols->get_result()->fetch_all(MYSQLI_ASSOC) as $c) $columnas_mostrar[] = $c['nombre_columna'];
$cols->close();

$filtros_sel = $_GET['fsel'] ?? [];
$filtros_texto = $_GET['f'] ?? [];
$ciclo_seleccionado = $_GET['ciclo'] ?? '';
$pagina = max(1, (int)($_GET['pagina'] ?? 1));
$limite = 500;
$offset = ($pagina - 1) * $limite;
$last_id = isset($_GET['last_id']) ? (int)$_GET['last_id'] : null;
$usar_cursor = $last_id !== null && $pagina > 1;

$where_parts = [];
$params = [];
if($ciclo_seleccionado) { $where_parts[] = "ciclo = ?"; $params[] = $ciclo_seleccionado; }
foreach($columnas_mostrar as $index => $colName) {
    $col_s = str_replace('`', '``', $colName);
    if(isset($filtros_sel[$index]) && trim($filtros_sel[$index]) !== '') {
        $vals = array_filter(array_map('trim', explode('|', $filtros_sel[$index])), function($v){return $v!=='';});
        if(!empty($vals)) {
            $ph = implode(',', array_fill(0, count($vals), '?'));
            $where_parts[] = "`$col_s` IN ($ph)";
            foreach($vals as $v) $params[] = $v;
        }
    } elseif(isset($filtros_texto[$index]) && trim($filtros_texto[$index]) !== '') {
        $where_parts[] = "`$col_s` LIKE ?";
        $params[] = "%" . trim($filtros_texto[$index]) . "%";
    }
}
$where_sql = count($where_parts) > 0 ? "WHERE " . implode(" AND ", $where_parts) : "WHERE 1=1";

$count_stmt = $db->prepare("SELECT COUNT(*) AS total FROM `$tabla_encontrada` $where_sql");
if(!empty($params)) $count_stmt->bind_param(str_repeat('s', count($params)), ...$params);
$count_stmt->execute();
$total_registros = $count_stmt->get_result()->fetch_assoc()['total'];
$count_stmt->close();
$total_paginas = max(1, ceil($total_registros / $limite));

if($usar_cursor) {
    $sql = "SELECT * FROM `$tabla_encontrada` $where_sql AND ID_Registro > ? ORDER BY orden_bloque, ID_Registro ASC LIMIT $limite";
    $stmt = $db->prepare($sql);
    $pw = array_merge($params, [$last_id]);
    $types = str_repeat('s', count($pw));
    $stmt->bind_param($types, ...$pw);
} else {
    $sql = "SELECT * FROM `$tabla_encontrada` $where_sql ORDER BY orden_bloque, ID_Registro ASC LIMIT $limite OFFSET $offset";
    $stmt = $db->prepare($sql);
    if(!empty($params)) $stmt->bind_param(str_repeat('s', count($params)), ...$params);
}
$stmt->execute();
$res = $stmt->get_result();
$datos = $res->fetch_all(MYSQLI_ASSOC);
$stmt->close();

ob_start();
if(empty($datos)) {
    $colspan = count($columnas_mostrar);
    echo "<tr><td colspan='{$colspan}'><div class='empty-state'><i class='fa-solid fa-magnifying-glass'></i><h3>No hay resultados</h3><p>Intenta con otras palabras en los filtros.</p></div></td></tr>";
} else {
    foreach($datos as $fila) {
        echo "<tr>";
        foreach($columnas_mostrar as $col) {
            $val = $fila[$col] ?? null;
            if($col === 'ID_Registro') {
                echo "<td><span style='background:#f3f4f6; padding:3px 7px; border-radius:4px; font-size:0.72rem; color:#6b7280; font-weight:600;'># {$val}</span></td>";
            } elseif($val === "" || $val === null) {
                echo "<td><span style='color: #d1d5db;'>-</span></td>";
            } else {
                echo "<td>" . htmlspecialchars($val) . "</td>";
            }
        }
        echo "</tr>";
    }
}
$rows_html = ob_get_clean();

echo json_encode([
    'rows' => $rows_html,
    'total' => (int)$total_registros,
    'pagina' => $pagina,
    'total_paginas' => $total_paginas,
    'columnas' => $columnas_mostrar,
    'filtros_sel' => $filtros_sel
]);
