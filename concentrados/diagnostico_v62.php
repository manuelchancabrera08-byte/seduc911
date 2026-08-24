<?php
/**
 * diagnostico_v62.php
 * Diagnóstico completo para entender por qué V62 (y similares)
 * no aparecen correctamente en el constructor
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: text/plain; charset=utf-8');

require_once __DIR__ . '/../includes/conexion.php';

if(!isset($db) || $db->connect_error) {
    die("ERROR de conexión: " . ($db->connect_error ?? 'desconocido'));
}

echo "=== DIAGNÓSTICO COMPLETO - V62 Y CONCENTRADO CCAPI ===\n\n";

echo "═══════════════════════════════════════════════════════════════\n";
echo " 1. BÚSQUEDA EXACTA DE 'V62' EN TABLA atributos\n";
echo "═══════════════════════════════════════════════════════════════\n";
$res = $db->query("SELECT id, nombre, HEX(nombre) as hex FROM atributos WHERE nombre = 'V62'");
if($res && $res->num_rows > 0) {
    while($r = $res->fetch_assoc()) {
        echo "  ✓ id={$r['id']} | nombre='{$r['nombre']}' | hex={$r['hex']}\n";
    }
} else {
    echo "  ✗ NO existe un atributo con nombre EXACTO 'V62'\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo " 2. BÚSQUEDA DE CUALQUIER ATRIBUTO QUE CONTENGA '62'\n";
echo "═══════════════════════════════════════════════════════════════\n";
$res = $db->query("SELECT id, nombre, HEX(nombre) as hex, LENGTH(nombre) as len FROM atributos WHERE nombre LIKE '%62%' ORDER BY id");
if($res && $res->num_rows > 0) {
    while($r = $res->fetch_assoc()) {
        echo "  id={$r['id']} | nombre='{$r['nombre']}' | hex={$r['hex']} | length={$r['len']}\n";
    }
} else {
    echo "  ✗ No hay atributos que contengan '62'\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo " 3. BÚSQUEDA DE V62 EN valores (registros de datos)\n";
echo "═══════════════════════════════════════════════════════════════\n";
$res = $db->query("SELECT v.atributo_id, a.nombre, COUNT(*) as total
    FROM valores v
    LEFT JOIN atributos a ON a.id = v.atributo_id
    WHERE a.nombre LIKE '%62%'
    GROUP BY v.atributo_id, a.nombre
    ORDER BY total DESC");
if($res && $res->num_rows > 0) {
    while($r = $res->fetch_assoc()) {
        echo "  atributo_id={$r['atributo_id']} | nombre='{$r['nombre']}' | total_registros={$r['total']}\n";
    }
} else {
    echo "  ✗ No hay registros de valores para atributos con '62'\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo " 4. DATOS EN vista_horizontal PARA CCAPI (CAMPECHE, 2025-2026)\n";
echo "═══════════════════════════════════════════════════════════════\n";
$res = $db->query("
    SELECT vh.datos
    FROM vista_horizontal vh
    JOIN cargas c ON c.id = vh.carga_id
    JOIN cuestionarios cu ON cu.id = c.cuestionario_id
    JOIN entidades e ON e.id = vh.entidad_id
    WHERE cu.nombre LIKE '%Comunitarios%' OR cu.nombre LIKE '%Primera Infancia%'
    LIMIT 1
");
if($res && $res->num_rows > 0) {
    $row = $res->fetch_assoc();
    $datos = json_decode($row['datos'], true);
    if($datos) {
        echo "  Llaves del JSON en vista_horizontal (muestra 1 registro):\n";
        $keys_con_62 = 0;
        $keys_total = 0;
        foreach(array_keys($datos) as $k) {
            $keys_total++;
            if(stripos($k, '62') !== false) {
                $keys_con_62++;
                echo "    >>> MATCH: '$k' (hex: " . bin2hex($k) . ")\n";
            }
        }
        echo "  Total llaves: $keys_total, llaves con '62': $keys_con_62\n";
    }
} else {
    echo "  ✗ No se encontraron registros en vista_horizontal para CCAPI\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo " 5. CUESTIONARIO CCAPI - DETECCIÓN\n";
echo "═══════════════════════════════════════════════════════════════\n";
$res = $db->query("SELECT id, nombre FROM cuestionarios WHERE nombre LIKE '%Comunitari%' OR nombre LIKE '%Primera Infancia%'");
if($res && $res->num_rows > 0) {
    while($r = $res->fetch_assoc()) {
        echo "  Cuestionario id={$r['id']} | nombre='{$r['nombre']}'\n";
    }
} else {
    echo "  ✗ Cuestionario CCAPI no encontrado\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo " 6. ATRIBUTOS QUE EL CCAPI HA REPORTADO (que están en valores)\n";
echo "═══════════════════════════════════════════════════════════════\n";
$res = $db->query("
    SELECT DISTINCT a.id, a.nombre, HEX(a.nombre) as hex
    FROM atributos a
    JOIN valores v ON v.atributo_id = a.id
    JOIN entidades e ON e.id = v.entidad_id
    JOIN cuestionarios c ON c.id = e.cuestionario_id
    WHERE c.nombre LIKE '%Comunitari%' OR c.nombre LIKE '%Primera Infancia%'
    ORDER BY a.id
");
if($res && $res->num_rows > 0) {
    $count = 0;
    while($r = $res->fetch_assoc()) {
        echo "  id={$r['id']} | nombre='{$r['nombre']}' | hex={$r['hex']}\n";
        $count++;
    }
    echo "  Total: $count atributos distintos\n";
} else {
    echo "  ✗ No hay atributos asociados a CCAPI\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo " 7. BUSCAR 'V21' (caso del usuario)\n";
echo "═══════════════════════════════════════════════════════════════\n";
$res = $db->query("SELECT id, nombre, HEX(nombre) as hex FROM atributos WHERE nombre = 'V21'");
if($res && $res->num_rows > 0) {
    while($r = $res->fetch_assoc()) {
        echo "  ✓ id={$r['id']} | nombre='{$r['nombre']}' | hex={$r['hex']}\n";
    }
} else {
    echo "  ✗ NO existe atributo con nombre EXACTO 'V21'\n";
}
echo "\n  Atributos que contienen 'V21' (no 'V210'/'V211'):\n";
$res = $db->query("SELECT id, nombre, HEX(nombre) as hex FROM atributos WHERE nombre LIKE '%V21%' ORDER BY id");
if($res && $res->num_rows > 0) {
    while($r = $res->fetch_assoc()) {
        echo "    id={$r['id']} | nombre='{$r['nombre']}' | hex={$r['hex']}\n";
    }
} else {
    echo "    (ninguno)\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo " 8. CONTEO TOTAL\n";
echo "═══════════════════════════════════════════════════════════════\n";
$res = $db->query("SELECT COUNT(*) as c FROM atributos");
echo "  Total atributos en BD: " . $res->fetch_assoc()['c'] . "\n";
$res = $db->query("SELECT COUNT(*) as c FROM valores");
echo "  Total valores: " . $res->fetch_assoc()['c'] . "\n";
$res = $db->query("SELECT COUNT(*) as c FROM entidades");
echo "  Total entidades: " . $res->fetch_assoc()['c'] . "\n";
$res = $db->query("SELECT COUNT(*) as c FROM cargas");
echo "  Total cargas: " . $res->fetch_assoc()['c'] . "\n";

echo "\n═══════════════════════════════════════════════════════════════\n";
echo " 9. VERIFICACIÓN DEL ÚLTIMO INSERT EN atributos (¿se está insertando?)\n";
echo "═══════════════════════════════════════════════════════════════\n";
$res = $db->query("SELECT id, nombre FROM atributos ORDER BY id DESC LIMIT 10");
if($res) {
    echo "  Últimos 10 atributos insertados:\n";
    while($r = $res->fetch_assoc()) {
        echo "    id={$r['id']} | nombre='{$r['nombre']}'\n";
    }
}

echo "\n=== FIN DEL DIAGNÓSTICO ===\n";
