<?php
error_reporting(0);
ini_set('display_errors', 0);
set_time_limit(3600);
ini_set('memory_limit', '256M');

while(ob_get_level()) ob_end_clean();

include(__DIR__ . "/../includes/conexion.php");

$c = (int)($_GET['c'] ?? 0);
$e = (int)($_GET['e'] ?? 0);
$p = (int)($_GET['p'] ?? 0);
$ci = (int)($_GET['ci'] ?? 0);

if(!$c || !$e || !$p || !$ci) {
    die("Parámetros inválidos");
}

$carga = $db->query("SELECT id, registros FROM cargas WHERE cuestionario_id=$c AND estado_id=$e AND periodo_id=$p AND ciclo_id=$ci ORDER BY id DESC LIMIT 1")->fetch_assoc();

if(!$carga) {
    die("Carga no encontrada");
}

$carga_id = $carga['id'];
$total_rows = $carga['registros'];

$headers_q = $db->query("SELECT datos FROM vista_horizontal WHERE carga_id=$carga_id ORDER BY num_registro LIMIT 1");
$headers_row = $headers_q->fetch_assoc();
$hdrs = [];
if($headers_row) {
    $datos_sample = json_decode($headers_row['datos'], true) ?: [];
    $hdrs = array_keys($datos_sample);
}

$batch_size = 5000;
$flush_every = 1000;
$offset = 0;

$filename = 'export_911_' . date('Ymd_His') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');
header('Cache-Control: no-store, no-cache, must-revalidate');

$output = fopen('php://output', 'w');

fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

$header_row = ['#', 'CV_CCT'];
foreach($hdrs as $h) {
    $header_row[] = $h;
}
fputcsv($output, $header_row);

$num_registro = 0;

while($offset < $total_rows) {
    $vista = $db->query("
        SELECT num_registro, cv_cct, datos 
        FROM vista_horizontal 
        WHERE carga_id=$carga_id 
        ORDER BY num_registro 
        LIMIT $batch_size OFFSET $offset
    ");
    
    while($row = $vista->fetch_assoc()) {
        $num_registro++;
        $datos = json_decode($row['datos'], true) ?: [];
        
        $csv_row = [
            $row['num_registro'],
            $row['cv_cct'] ?? ''
        ];
        
        foreach($hdrs as $h) {
            $csv_row[] = $datos[$h] ?? '';
        }
        
        fputcsv($output, $csv_row);
        
        if($num_registro % $flush_every === 0) {
            fflush($output);
            flush();
        }
        
        unset($datos, $csv_row);
    }
    
    $vista->free();
    $offset += $batch_size;
}

fclose($output);
$db->close();
exit;
?>
