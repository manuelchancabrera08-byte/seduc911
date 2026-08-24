<?php
include __DIR__ . "/../includes/conexion.php";

echo "<h2>Estado actual de vista_ubicaciones_optimizada</h2><pre>";
$total = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada")->fetch_assoc()['c'];
$coords = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE LATITUD IS NOT NULL AND LATITUD != 0")->fetch_assoc()['c'];
$ambito = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE AMBITO IS NOT NULL AND AMBITO != ''")->fetch_assoc()['c'];
echo "Total: $total | Con coordenadas: $coords | Con ámbito: $ambito\n";

// Mostrar algunas filas para verificar
echo "\nMuestra (5 filas):\n";
$r = $db->query("SELECT CV_CCT, LATITUD, LONGITUD, AMBITO, MATRICULA FROM vista_ubicaciones_optimizada LIMIT 5");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        echo str_pad($row['CV_CCT'] ?? 'NULL', 12) . " | LAT=" . str_pad($row['LATITUD'] ?? 'NULL', 11) . " | LNG=" . str_pad($row['LONGITUD'] ?? 'NULL', 11) . " | AMB=" . str_pad($row['AMBITO'] ?? 'NULL', 10) . " | MAT=" . $row['MATRICULA'] . "\n";
    }
}
echo "</pre>";
