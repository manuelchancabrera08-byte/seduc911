<?php
include(__DIR__ . "/../includes/auth.php");

header('Content-Type: application/json; charset=utf-8');

$c = (int)($_GET['c'] ?? 0);
$e = (int)($_GET['e'] ?? 0);
$p = (int)($_GET['p'] ?? 0);
$ci = (int)($_GET['ci'] ?? 0);
$carga_id_param = (int)($_GET['carga'] ?? 0);
$pagina = (int)($_GET['pagina'] ?? 1);
$limite = 100;
$buscar = isset($_GET['q']) ? trim($_GET['q']) : '';

if($carga_id_param > 0) {
    $carga_id = $carga_id_param;
} elseif(!$c || !$e || !$p || !$ci) {
    echo json_encode(['error' => 'Faltan parámetros', 'd' => [], 't' => 0]);
    exit;
} else {
    $carga_result = $db->query("SELECT id FROM cargas WHERE cuestionario_id=$c AND estado_id=$e AND periodo_id=$p AND ciclo_id=$ci AND estado='completado' ORDER BY id DESC LIMIT 1");
    if(!$carga_result || $carga_result->num_rows === 0) {
        echo json_encode(['error' => 'No hay datos cargados para esta selección', 'd' => [], 't' => 0]);
        exit;
    }
    $carga = $carga_result->fetch_assoc();
    $carga_id = $carga['id'];
}

$where_buscar = '';
if($buscar !== '') {
    $buscar_esc = $db->real_escape_string($buscar);
    $where_buscar = " AND (
        cv_cct LIKE '%$buscar_esc%' COLLATE utf8mb4_general_ci
        OR JSON_UNQUOTE(JSON_EXTRACT(datos, '$.NOMBRECT')) LIKE '%$buscar_esc%' COLLATE utf8mb4_general_ci
        OR JSON_UNQUOTE(JSON_EXTRACT(datos, '$.\"NOMBRE CT\"')) LIKE '%$buscar_esc%' COLLATE utf8mb4_general_ci
    )";
}

if($pagina === 1) {
    $count_sql = "SELECT COUNT(*) as c FROM vista_horizontal WHERE carga_id=$carga_id $where_buscar";
    $count_result = $db->query($count_sql);
    $total = (int)$count_result->fetch_assoc()['c'];
    $total_paginas = ceil($total / $limite);
    
    $sample_res = $db->query("SELECT datos FROM vista_horizontal WHERE carga_id=$carga_id LIMIT 1");
    $sample = $sample_res->fetch_assoc();
    $hdrs = $sample ? array_keys(json_decode($sample['datos'], true)) : [];
    
    $data_sql = "SELECT num_registro, cv_cct, datos FROM vista_horizontal WHERE carga_id=$carga_id $where_buscar ORDER BY entidad_id LIMIT $limite";
    $res = $db->query($data_sql);
    
    $out = [];
    while($row = $res->fetch_assoc()) {
        $out[] = [$row['num_registro'], $row['cv_cct'], $row['datos']];
    }
    
    echo json_encode(['h' => $hdrs, 't' => $total, 'tp' => $total_paginas, 'p' => $pagina, 'd' => $out, 'q' => $buscar]);
    exit;
}

$offset = ($pagina - 1) * $limite;

$count_sql = "SELECT COUNT(*) as c FROM vista_horizontal WHERE carga_id=$carga_id $where_buscar";
$count_result = $db->query($count_sql);
$total = (int)$count_result->fetch_assoc()['c'];
$total_paginas = ceil($total / $limite);

$data_sql = "SELECT num_registro, cv_cct, datos FROM vista_horizontal WHERE carga_id=$carga_id $where_buscar ORDER BY entidad_id LIMIT $limite OFFSET $offset";
$res = $db->query($data_sql);

$out = [];
while($row = $res->fetch_assoc()) {
    $out[] = [$row['num_registro'], $row['cv_cct'], $row['datos']];
}

echo json_encode(['t' => $total, 'tp' => $total_paginas, 'p' => $pagina, 'd' => $out, 'q' => $buscar]);
?>