<?php
include __DIR__ . "/../includes/conexion.php";

echo "=== Muestra de vista_ubicaciones_optimizada (con coordenadas) ===\n";
$r = $db->query("SELECT CV_CCT, NOMBRE, LATITUD, LONGITUD, AMBITO, MATRICULA FROM vista_ubicaciones_optimizada WHERE LATITUD IS NOT NULL AND LATITUD != 0 LIMIT 5");
if ($r && $r->num_rows > 0) {
    while ($row = $r->fetch_assoc()) {
        echo str_pad($row['CV_CCT'], 12) . " | " .
             str_pad(mb_substr($row['NOMBRE'] ?? '', 0, 30), 30) . " | " .
             str_pad($row['LATITUD'] ?? '', 12) . " | " .
             str_pad($row['LONGITUD'] ?? '', 12) . " | " .
             str_pad($row['AMBITO'] ?? '', 10) . " | MAT=" . $row['MATRICULA'] . "\n";
    }
} else {
    echo "Sin filas con coordenadas\n";
}

echo "\n=== Conteos ===\n";
$total = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada")->fetch_assoc()['c'];
$coords = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE LATITUD IS NOT NULL AND LATITUD != 0")->fetch_assoc()['c'];
$ambito = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE AMBITO IS NOT NULL AND AMBITO != ''")->fetch_assoc()['c'];
$both = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE LATITUD IS NOT NULL AND LATITUD != 0 AND AMBITO IS NOT NULL AND AMBITO != ''")->fetch_assoc()['c'];
echo "Total: $total\n";
echo "Con LATITUD: $coords\n";
echo "Con AMBITO: $ambito\n";
echo "Con ambos: $both\n";
