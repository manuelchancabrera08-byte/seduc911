<?php
include(__DIR__ . "/../includes/conexion.php");

header('Content-Type: application/json');

$ciclo = isset($_GET['ciclo']) ? (int)$_GET['ciclo'] : 0;
$estado = isset($_GET['estado']) ? (int)$_GET['estado'] : 0;

$where = [];
if($ciclo > 0) $where[] = "c.ciclo_id = $ciclo";
if($estado > 0) $where[] = "c.estado_id = $estado";

$where_sql = count($where) > 0 ? "WHERE " . implode(" AND ", $where) : "";

$total = $db->query("SELECT COUNT(*) as total, COALESCE(SUM(c.registros), 0) as regs FROM cargas c $where_sql")->fetch_assoc();

$cargas_q = $db->query("SELECT c.*, e.id as estado_id, e.nombre as estado, cu.id as cuestionario_id, cu.nombre as cuestionario, 
                          ci.nombre as ciclo, p.nombre as periodo
                          FROM cargas c
                          JOIN estados e ON c.estado_id = e.id
                          JOIN cuestionarios cu ON c.cuestionario_id = cu.id
                          JOIN ciclos ci ON c.ciclo_id = ci.id
                          JOIN periodos p ON c.periodo_id = p.id
                          $where_sql
                          ORDER BY c.fecha_inicio DESC");

$cargas = [];
while($c = $cargas_q->fetch_assoc()) {
    $cargas[] = $c;
}

echo json_encode([
    'total_cargas' => $total['total'],
    'total_registros' => (int)$total['regs'],
    'cargas' => $cargas
]);
?>
