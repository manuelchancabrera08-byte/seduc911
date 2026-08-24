<?php
include __DIR__ . "/../includes/conexion.php";

echo "=== RECREANDO ATRIBUTO 81 (DOCENTES TOTAL) ===\n";

// Verificar si ya existe
$res = $db->query("SELECT id, nombre FROM atributos WHERE id = 81");
if($res && $r = $res->fetch_assoc()) {
    echo "Ya existe: id=" . $r['id'] . " | nombre=" . $r['nombre'] . "\n";
} else {
    echo "No existe, se va a crear\n";
}

// Verificar si existe con nombre DOCENTES TOTAL
$res = $db->query("SELECT id, nombre, cuestionario_id FROM atributos WHERE nombre = 'DOCENTES TOTAL'");
if($res) {
    while($r = $res->fetch_assoc()) {
        echo "  Atributo 'DOCENTES TOTAL' existe: id=" . $r['id'] . " | cuest=" . $r['cuestionario_id'] . "\n";
    }
}

// Verificar atributo 81 y 79 (los que tenemos) en cuest 45 y 46
echo "\n=== Verificación atributo 81 en cuest 45 (Superior) y 46 (Posgrado) ===\n";
foreach([45, 46] as $cid) {
    $res = $db->query("SELECT COUNT(*) AS c FROM valores WHERE atributo_id = 81 AND entidad_id IN (SELECT e.id FROM entidades e JOIN cargas c ON e.carga_id = c.id WHERE c.cuestionario_id = $cid)");
    if($res) {
        $r = $res->fetch_assoc();
        echo "  Cuest $cid: " . $r['c'] . " valores con atributo_id=81\n";
    }
}

// Mostrar algunas filas de cuest 45 con atributo 81
echo "\n=== Muestra de valores atributo 81 en cuest 45 ===\n";
$res = $db->query("
    SELECT v.entidad_id, v.valor
    FROM valores v
    JOIN entidades e ON v.entidad_id = e.id
    JOIN cargas c ON e.carga_id = c.id
    WHERE c.cuestionario_id = 45 AND v.atributo_id = 81
    LIMIT 5
");
if($res) {
    while($r = $res->fetch_assoc()) {
        echo "  ent=" . $r['entidad_id'] . " | valor=" . $r['valor'] . "\n";
    }
}
