<?php
require 'C:\xampp\htdocs\ESTADISTICA_911\f911\includes\conexion.php';

echo "=== COLUMNAS DE vista_reporte_6 ===\n";
$r = $db->query("SHOW COLUMNS FROM vista_reporte_6");
while($row = $r->fetch_assoc()) {
    echo "  - {$row['Field']}\n";
}

echo "\n=== TOTAL FILAS ===\n";
$r = $db->query("SELECT COUNT(*) c FROM vista_reporte_6");
$row = $r->fetch_assoc();
echo "  total: {$row['c']}\n";

echo "\n=== MUESTRA DE DATOS ===\n";
$r = $db->query("SELECT * FROM vista_reporte_6 LIMIT 2");
if($r) {
    while($row = $r->fetch_assoc()) {
        foreach($row as $k => $v) {
            if(strlen($v) > 50) $v = substr($v, 0, 50) . '...';
            echo "  $k = $v\n";
        }
        echo "  ---\n";
    }
}
@unlink(__FILE__);
