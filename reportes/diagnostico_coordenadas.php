<?php
/**
 * diagnostico_coordenadas.php
 * Verifica por qué la vista no tiene coordenadas
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: text/plain; charset=utf-8');

require_once __DIR__ . '/../includes/conexion.php';

if(!isset($db) || $db->connect_error) {
    die("ERROR de conexión: " . ($db->connect_error ?? 'desconocido'));
}

echo "=== DIAGNÓSTICO DE COORDENADAS EN vista_ubicaciones_optimizada ===\n\n";

echo "--- 1. Conteos básicos ---\n";
$res = $db->query("SELECT 
    COUNT(*) AS total,
    COUNT(CASE WHEN LATITUD IS NOT NULL AND LATITUD != 0 THEN 1 END) AS con_lat,
    COUNT(CASE WHEN LONGITUD IS NOT NULL AND LONGITUD != 0 THEN 1 END) AS con_lng,
    COUNT(CASE WHEN (LATITUD IS NULL OR LATITUD = 0) AND (LONGITUD IS NULL OR LONGITUD = 0) THEN 1 END) AS sin_coords
    FROM vista_ubicaciones_optimizada");
if($res) {
    $r = $res->fetch_assoc();
    echo "  Total registros: " . number_format($r['total']) . "\n";
    echo "  Con latitud: " . number_format($r['con_lat']) . "\n";
    echo "  Con longitud: " . number_format($r['con_lng']) . "\n";
    echo "  SIN coordenadas: " . number_format($r['sin_coords']) . "\n";
}

echo "\n--- 2. Valores únicos de atributo_id para entidades de SIC (cuestionario 50) ---\n";
echo "    (atributo_id 1, 42927, 42934, 42935, 43178)\n";
$res = $db->query("SELECT atributo_id, COUNT(*) AS total, COUNT(DISTINCT entidad_id) AS entidades
    FROM valores v
    INNER JOIN entidades e ON e.id = v.entidad_id
    WHERE e.cuestionario_id = 50
      AND v.atributo_id IN (1, 42927, 42934, 42935, 43178)
    GROUP BY atributo_id");
if($res) {
    while($r = $res->fetch_assoc()) {
        echo "  atributo_id=" . str_pad($r['atributo_id'], 6) . " | total=" . str_pad($r['total'], 7) . " | entidades=" . $r['entidades'] . "\n";
    }
}

echo "\n--- 3. Cuáles atributo_id tienen CCT (1 o 43178) Y coordenadas (42934, 42935) ---\n";
echo "    Para el cuestionario 50:\n";
$res = $db->query("SELECT 
    COUNT(CASE WHEN v.atributo_id IN (1, 43178) THEN 1 END) AS con_cct,
    COUNT(CASE WHEN v.atributo_id IN (42934, 42935) THEN 1 END) AS con_coord,
    COUNT(CASE WHEN v.atributo_id = 42927 THEN 1 END) AS con_ambito
    FROM valores v
    INNER JOIN entidades e ON e.id = v.entidad_id
    WHERE e.cuestionario_id = 50");
if($res) {
    $r = $res->fetch_assoc();
    echo "  Con CCT (1 o 43178): " . number_format($r['con_cct']) . "\n";
    echo "  Con coordenadas (42934, 42935): " . number_format($r['con_coord']) . "\n";
    echo "  Con ámbito (42927): " . number_format($r['con_ambito']) . "\n";
}

echo "\n--- 4. Muestra de 5 registros de la vista ---\n";
$res = $db->query("SELECT CV_CCT, LATITUD, LONGITUD, AMBITO FROM vista_ubicaciones_optimizada LIMIT 5");
if($res) {
    echo "  CV_CCT              | LATITUD     | LONGITUD    | AMBITO\n";
    echo "  -------------------|-------------|-------------|---------\n";
    while($r = $res->fetch_assoc()) {
        echo "  " . str_pad($r['CV_CCT'] ?? 'NULL', 18) . " | " . 
             str_pad($r['LATITUD'] ?? 'NULL', 11) . " | " . 
             str_pad($r['LONGITUD'] ?? 'NULL', 11) . " | " . 
             ($r['AMBITO'] ?? 'NULL') . "\n";
    }
}

echo "\n--- 5. Cuántos registros tienen CCT pero NO coordenadas (o viceversa) ---\n";
$res = $db->query("SELECT
    COUNT(CASE WHEN CV_CCT IS NOT NULL AND CV_CCT != '' AND (LATITUD IS NULL OR LATITUD = 0) THEN 1 END) AS cct_sin_coord,
    COUNT(CASE WHEN (CV_CCT IS NULL OR CV_CCT = '') AND LATITUD IS NOT NULL AND LATITUD != 0 THEN 1 END) AS coord_sin_cct
    FROM vista_ubicaciones_optimizada");
if($res) {
    $r = $res->fetch_assoc();
    echo "  Con CCT pero SIN coordenadas: " . number_format($r['cct_sin_coord']) . "\n";
    echo "  Con coordenadas pero SIN CCT: " . number_format($r['coord_sin_cct']) . "\n";
}

echo "\n=== FIN ===\n";
echo "Si 'Con coordenadas' es > 0 pero 'Con CCT' es 0, hay desajuste entre atributo_id del CCT y el de coordenadas.\n";
