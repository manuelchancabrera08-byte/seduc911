<?php
include __DIR__ . "/../includes/conexion.php";

$reporte_id = isset($_GET['id']) ? (int)$_GET['id'] : 6;
$col = isset($_GET['col']) ? $_GET['col'] : '';

if($reporte_id <= 0 || trim($col) === '') {
    echo json_encode(['error' => 'Parámetros inválidos']);
    exit;
}

$tablas_posibles = [
    "temp_reporte_{$reporte_id}",
    "temp_rep_{$reporte_id}_concentrado_general",
    "vista_rep_{$reporte_id}_concentrado_general"
];

$tabla_encontrada = null;
foreach($tablas_posibles as $t) {
    $chk = $db->query("SHOW TABLES LIKE '" . $db->real_escape_string($t) . "'");
    if($chk && $chk->num_rows > 0) {
        $tabla_encontrada = $t;
        break;
    }
}

if(!$tabla_encontrada) {
    echo json_encode(['error' => 'Tabla no encontrada', 'valores' => []]);
    exit;
}

$col_safe = str_replace('`', '``', $col);

$sql = "SELECT DISTINCT `$col_safe` AS v FROM `$tabla_encontrada` WHERE `$col_safe` IS NOT NULL AND `$col_safe` != '' ORDER BY `$col_safe` ASC LIMIT 500";
$res = $db->query($sql);
$valores = [];
if($res) {
    while($row = $res->fetch_assoc()) {
        $val = $row['v'];
        $valores[] = ['val' => $val, 'txt' => $val];
    }
    $valores[] = ['val' => '', 'txt' => '(Vacío)'];
}

echo json_encode(['valores' => $valores, 'tabla' => $tabla_encontrada]);
