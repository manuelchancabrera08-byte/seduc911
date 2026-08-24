<?php
/**
 * agregar_indice_tipo_nivel_subnivel.php
 *
 * Agrega el índice compuesto (TIPO, NIVEL, SUBNIVEL) a vista_ubicaciones_optimizada
 * para acelerar:
 *   - sql_reporte (GROUP BY TIPO, NIVEL, SUBNIVEL)
 *   - pivotSourceData (filtros con WHERE TIPO/NIVEL)
 *   - cualquier consulta que filtre o agrupe por estas 3 columnas
 *
 * Es 100% SEGURO:
 *   - NO modifica datos
 *   - Solo crea una estructura auxiliar (B-tree)
 *   - Si la tabla se regenera, el índice se pierde (luego lo agregamos al CREATE TABLE)
 *
 * Ejecución: http://localhost/f911/reportes/agregar_indice_tipo_nivel_subnivel.php
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: text/plain; charset=utf-8');

require_once __DIR__ . '/../includes/conexion.php';

if(!isset($db) || $db->connect_error) {
    die("ERROR de conexión: " . ($db->connect_error ?? 'desconocido'));
}

echo "=== AGREGAR ÍNDICE COMPUESTO (TIPO, NIVEL, SUBNIVEL) ===\n\n";

$tabla = 'vista_ubicaciones_optimizada';
$indice_nombre = 'idx_tipo_nivel_subnivel';

// 1. Verificar que la tabla existe
$check = $db->query("SHOW TABLES LIKE '$tabla'");
if(!$check || $check->num_rows == 0) {
    die("ERROR: La tabla '$tabla' no existe. Sube el archivo después de que se haya creado al menos una vez.\n");
}
echo "✓ Tabla '$tabla' existe\n";

// 2. Verificar si el índice ya existe
$check_idx = $db->query("SHOW INDEX FROM `$tabla` WHERE Key_name = '$indice_nombre'");
if($check_idx && $check_idx->num_rows > 0) {
    echo "✓ El índice '$indice_nombre' YA EXISTE. No se hace nada.\n";
    echo "\nÍndices actuales en la tabla:\n";
    $res_idx = $db->query("SHOW INDEX FROM `$tabla`");
    while($r = $res_idx->fetch_assoc()) {
        echo "  - {$r['Key_name']} ({$r['Column_name']}, seq: {$r['Seq_in_index']})\n";
    }
    exit(0);
}

// 3. Contar registros para estimar el tiempo
$count_res = $db->query("SELECT COUNT(*) AS c FROM `$tabla`");
$count = $count_res->fetch_assoc()['c'];
echo "  Registros en la tabla: " . number_format($count) . "\n";
echo "  (el índice se creará sobre estos registros)\n\n";

// 4. Crear el índice
echo "Creando índice '$indice_nombre'...\n";
$inicio = microtime(true);
$sql = "ALTER TABLE `$tabla` ADD INDEX `$indice_nombre` (TIPO, NIVEL, SUBNIVEL)";
if($db->query($sql)) {
    $duracion = round(microtime(true) - $inicio, 2);
    echo "✓ Índice creado exitosamente en {$duracion}s\n\n";

    // 5. Verificar
    $check_idx = $db->query("SHOW INDEX FROM `$tabla` WHERE Key_name = '$indice_nombre'");
    if($check_idx && $check_idx->num_rows > 0) {
        echo "✓ Verificación: el índice está activo\n";
    }

    // 6. Mostrar EXPLAIN de las queries que se beneficiarán
    echo "\n=== EXPLAIN de queries que ahora usan el índice ===\n\n";

    $queries_a_probar = [
        'sql_reporte (GROUP BY TIPO, NIVEL, SUBNIVEL)' => "
            SELECT TIPO, NIVEL, SUBNIVEL, SUM(MATRICULA) AS ALUMNOS
            FROM vista_ubicaciones_optimizada
            WHERE CICLO='2025-2026'
            GROUP BY TIPO, NIVEL, SUBNIVEL
        ",
        'filtro TIPO' => "
            SELECT SUM(MATRICULA) FROM vista_ubicaciones_optimizada
            WHERE TIPO='BÁSICA' AND CICLO='2025-2026'
        ",
        'filtro TIPO+NIVEL' => "
            SELECT SUM(MATRICULA) FROM vista_ubicaciones_optimizada
            WHERE TIPO='BÁSICA' AND NIVEL='PRIMARIA' AND CICLO='2025-2026'
        ",
        'filtro TIPO+NIVEL+SUBNIVEL' => "
            SELECT SUM(MATRICULA) FROM vista_ubicaciones_optimizada
            WHERE TIPO='BÁSICA' AND NIVEL='PRIMARIA' AND SUBNIVEL='GENERAL' AND CICLO='2025-2026'
        "
    ];

    foreach($queries_a_probar as $titulo => $query) {
        echo "--- $titulo ---\n";
        $expl = $db->query("EXPLAIN $query");
        if($expl) {
            while($r = $expl->fetch_assoc()) {
                $key = $r['key'] ?? '(ninguno)';
                $key_len = $r['key_len'] ?? '-';
                $rows = $r['rows'] ?? '-';
                $extra = $r['Extra'] ?? '';
                echo "  key usado: $key (len=$key_len) | filas estimadas: $rows | $extra\n";
            }
        }
        echo "\n";
    }

    echo "=== NOTA ===\n";
    echo "El índice también aplica automáticamente a:\n";
    echo "  - tarjetas (tarjeta_nivel, tarjeta_nivel_sexo, tarjeta_nivel_subnivel)\n";
    echo "  - cualquier GROUP BY o WHERE sobre TIPO, NIVEL, SUBNIVEL\n";

} else {
    echo "✗ ERROR al crear el índice: " . $db->error . "\n";
    echo "\nSi la tabla está siendo usada por otro proceso, intenta de nuevo.\n";
    echo "Si el error persiste, ejecuta este SQL manualmente en phpMyAdmin:\n";
    echo "  ALTER TABLE vista_ubicaciones_optimizada ADD INDEX idx_tipo_nivel_subnivel (TIPO, NIVEL, SUBNIVEL);\n";
}

echo "\n=== FIN ===\n";
