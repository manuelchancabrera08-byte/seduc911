<?php
include(__DIR__ . "/../includes/auth.php");
ini_set('max_execution_time', 600);
ini_set('memory_limit', '2048M');

$c = (int)($_GET['c'] ?? 0);
$e = (int)($_GET['e'] ?? 0);
$p = (int)($_GET['p'] ?? 0);
$ci = (int)($_GET['ci'] ?? 0);

if($c == 0 || $e == 0 || $p == 0 || $ci == 0) {
    die("Parámetros incompletos");
}

header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename=datos_completos_911.xls');

$sql_ent = "SELECT id FROM entidades WHERE cuestionario_id=$c AND estado_id=$e AND periodo_id=$p AND ciclo_id=$ci";
$entidades = $db->query($sql_ent);
$data = $entidades->fetch_all(MYSQLI_ASSOC);

if(count($data) > 0) {
    $ids = array_column($data, 'id');
    $ids_str = implode(",", $ids);
    
    $headers_res = $db->query("SELECT DISTINCT a.id, a.nombre FROM atributos a 
                               JOIN valores v ON v.atributo_id = a.id 
                               WHERE v.entidad_id IN ($ids_str)
                               ORDER BY a.id ASC");
    $headers = [];
    while($h = $headers_res->fetch_assoc()) {
        $headers[$h['id']] = $h['nombre'];
    }
    
    $cv_cct_id = 3577;
    array_unshift($headers, 'CV_CCT');
    
    echo "<table border='1'>";
    echo "<thead><tr><th>#</th>";
    foreach($headers as $h) { echo "<th>" . htmlspecialchars($h) . "</th>"; }
    echo "</tr></thead><tbody>";
    
    $idx = 1;
    $batch_size = 500;
    $batches = array_chunk($data, $batch_size);
    
    foreach($batches as $batch) {
        $batch_ids = array_column($batch, 'id');
        $batch_ids_str = implode(",", $batch_ids);
        
        $valores = $db->query("SELECT entidad_id, atributo_id, valor FROM valores WHERE entidad_id IN ($batch_ids_str)");
        $valores_indexados = [];
        while($v = $valores->fetch_assoc()) {
            $valores_indexados[$v['entidad_id']][$v['atributo_id']] = $v['valor'];
        }
        
        foreach($batch as $ent) {
            $eid = $ent['id'];
            $cv_cct = $valores_indexados[$eid][$cv_cct_id] ?? '';
            echo "<tr><td>$idx</td><td>" . htmlspecialchars($cv_cct) . "</td>";
            foreach($headers as $aid => $nombre) {
                if($aid === 0) continue;
                echo "<td>" . htmlspecialchars($valores_indexados[$eid][$aid] ?? '') . "</td>";
            }
            echo "</tr>";
            $idx++;
        }
        flush();
    }
    
    echo "</tbody></table>";
}
exit;
