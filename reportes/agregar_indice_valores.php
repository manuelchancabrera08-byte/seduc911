<?php
/**
 * agregar_indice_valores.php
 *
 * Agrega el índice compuesto (entidad_id, atributo_id) en la tabla `valores`
 * para acelerar el JOIN de la regeneración de vista_ubicaciones_optimizada.
 *
 * ¿Por qué este índice?
 * La regeneración hace:
 *   INNER JOIN valores v ON v.entidad_id = e.id
 *   WHERE v.atributo_id IN (1, 42934, 42935, 42927)
 *
 * Sin índice, MySQL escanea toda la tabla valores (4.6M filas).
 * Con índice (entidad_id, atributo_id), MySQL hace lookup directo por entidad.
 *
 * Es 100% SEGURO:
 *   - NO modifica datos
 *   - Solo crea una estructura auxiliar (B-tree)
 *   - Si la tabla valores se trunca, el índice se recrea automáticamente
 *
 * Ejecución: http://localhost/f911/reportes/agregar_indice_valores.php
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: text/plain; charset=utf-8');

require_once __DIR__ . '/../includes/conexion.php';

if(!isset($db) || $db->connect_error) {
    die("ERROR de conexión: " . ($db->connect_error ?? 'desconocido'));
}

echo "=== AGREGAR ÍNDICE COMPUESTO (entidad_id, atributo_id) EN TABLA valores ===\n\n";

$tabla = 'valores';
$indice_nombre = 'idx_valores_entidad_atributo';

// 1. Verificar que la tabla existe
$check = $db->query("SHOW TABLES LIKE '$tabla'");
if(!$check || $check->num_rows == 0) {
    die("ERROR: La tabla '$tabla' no existe.\n");
}
echo "✓ Tabla '$tabla' existe\n";

// 2. Verificar si el índice ya existe
$check_idx = $db->query("SHOW INDEX FROM `$tabla` WHERE Key_name = '$indice_nombre'");
if($check_idx && $check_idx->num_rows > 0) {
    echo "✓ El índice '$indice_nombre' YA EXISTE. No se hace nada.\n";
    echo "\nÍndices actuales en la tabla 'valores' (los más relevantes):\n";
    $res_idx = $db->query("SHOW INDEX FROM `$tabla` WHERE Key_name LIKE 'idx_%' ORDER BY Key_name");
    if($res_idx) {
        while($r = $res_idx->fetch_assoc()) {
            echo "  - {$r['Key_name']} ({$r['Column_name']}, seq: {$r['Seq_in_index']})\n";
        }
    } else {
        echo "  (no se encontraron índices con prefijo idx_)\n";
    }
    exit(0);
}

// 3. Contar registros para estimar el tiempo
$count_res = $db->query("SELECT COUNT(*) AS c FROM `$tabla`");
$count = $count_res->fetch_assoc()['c'];
echo "  Registros en la tabla: " . number_format($count) . "\n";
echo "  (el índice se creará sobre estos registros)\n\n";

// 4. Verificar espacio disponible
$size_res = $db->query("
    SELECT
        ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024 / 1024, 2) AS size_mb,
        ROUND(DATA_LENGTH / 1024 / 1024, 2) AS data_mb
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$tabla'
");
if($size_res) {
    $size_row = $size_res->fetch_assoc();
    echo "  Tamaño actual de la tabla: " . $size_row['size_mb'] . " MB (datos: " . $size_row['data_mb'] . " MB)\n";
    echo "  (el índice agregará aprox. " . round($size_row['data_mb'] * 0.5, 1) . " MB)\n\n";
}

// 5. Crear el índice
echo "Creando índice '$indice_nombre' (entidad_id, atributo_id)...\n";
echo "(esto puede tardar varios minutos en tablas grandes)\n\n";

$inicio = microtime(true);
$sql = "ALTER TABLE `$tabla` ADD INDEX `$indice_nombre` (entidad_id, atributo_id)";
if($db->query($sql)) {
    $duracion = round(microtime(true) - $inicio, 2);
    echo "✓ Índice creado exitosamente en {$duracion}s\n\n";

    // 6. Verificar
    $check_idx = $db->query("SHOW INDEX FROM `$tabla` WHERE Key_name = '$indice_nombre'");
    if($check_idx && $check_idx->num_rows > 0) {
        echo "✓ Verificación: el índice está activo\n";
    }

    // 7. Mostrar EXPLAIN de la query que se beneficia
    echo "\n=== EXPLAIN de queries que ahora usarán el índice ===\n\n";

    $queries = [
        'Regeneración (JOIN valores por entidad_id)' => "
            EXPLAIN SELECT v.valor FROM valores v
            WHERE v.entidad_id IN (1, 2, 3) AND v.atributo_id IN (1, 42934, 42935, 42927)
        ",
        'Filtro por atributo_id solo' => "
            EXPLAIN SELECT * FROM valores WHERE atributo_id = 42934
        ",
        'Filtro por entidad_id solo' => "
            EXPLAIN SELECT * FROM valores WHERE entidad_id = 1
        "
    ];

    foreach($queries as $titulo => $query) {
        echo "--- $titulo ---\n";
        $expl = $db->query($query);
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

    echo "=== IMPACTO ESPERADO ===\n";
    echo "La regeneración de vista_ubicaciones_optimizada debería pasar de:\n";
    echo "  ~66 segundos (escaneo completo) → ~5-10 segundos (con índice)\n";
    echo "\n";
    echo "Esto aplica a TODAS las queries que hacen JOIN con valores:\n";
    echo "  - guardar_reporte.php (regeneración del concentrado)\n";
    echo "  - resumenestadistico.php (auto-regeneración si aplica)\n";
    echo "  - cargar/index.php (inserciones de cuestionarios)\n";

} else {
    echo "✗ ERROR al crear el índice: " . $db->error . "\n";
    echo "\nSi el error es de timeout, ejecuta este SQL directamente en phpMyAdmin:\n";
    echo "  ALTER TABLE valores ADD INDEX idx_valores_entidad_atributo (entidad_id, atributo_id);\n";
    echo "\nSi la tabla está muy grande, puedes agregar ALGORITHM=INPLACE para evitar copiar:\n";
    echo "  ALTER TABLE valores ADD INDEX idx_valores_entidad_atributo (entidad_id, atributo_id), ALGORITHM=INPLACE, LOCK=NONE;\n";
}

echo "\n=== FIN ===\n";
