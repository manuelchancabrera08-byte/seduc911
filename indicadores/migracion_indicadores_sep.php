<?php
/**
 * Migración Indicadores SEP
 * Crea tablas para el módulo de indicadores SEP
 * SOLO EJECUTAR UNA VEZ, luego eliminar
 */

include(__DIR__ . "/../includes/auth.php");

if (empty($_SESSION['es_admin'])) {
    exit("Acceso restringido a administradores.");
}

$db = $db;
$mensajes = [];

function tableExists($db, $table) {
    $result = $db->query("SHOW TABLES LIKE '$table'");
    return $result && $result->num_rows > 0;
}

function createTableIfNotExists($db, $name, $sql, &$mensajes) {
    if (tableExists($db, $name)) {
        $mensajes[] = "✓ Tabla '$name' ya existe";
        return true;
    }
    
    if ($db->query($sql)) {
        $mensajes[] = "✓ Tabla '$name' creada exitosamente";
        return true;
    } else {
        $mensajes[] = "✗ Error creando '$name': " . $db->error;
        return false;
    }
}

echo "<!DOCTYPE html>";
echo "<html><head>";
echo "<meta charset='UTF-8'>";
echo "<title>Migración Indicadores SEP</title>";
echo "<style>";
echo "body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f6f9; color: #333; padding: 40px; }";
echo ".container { max-width: 700px; margin: 0 auto; background: white; padding: 30px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }";
echo "h1 { color: #611232; }";
echo ".msg { padding: 8px 12px; margin: 4px 0; border-radius: 4px; font-size: 0.85rem; }";
echo ".ok { background: #d4edda; color: #155724; }";
echo ".error { background: #f8d7da; color: #721c24; }";
echo ".warning { background: #fff3cd; color: #856404; }";
echo ".btn { display: inline-block; padding: 12px 24px; background: #611232; color: white; text-decoration: none; border-radius: 6px; margin-top: 20px; }";
echo ".btn:hover { background: #4a0f26; }";
echo ".note { background: #e8f5e9; border: 1px solid #c8e6c9; padding: 15px; border-radius: 8px; margin: 15px 0; font-size: 0.85rem; }";
echo "</style></head><body>";
echo "<div class='container'>";
echo "<h1>📊 Migración Indicadores SEP</h1>";

$tablas = [
    'indicadores_sep' => "CREATE TABLE IF NOT EXISTS indicadores_sep (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(200) NOT NULL,
        descripcion TEXT NULL,
        activo TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    
    'indicadores_sep_filas' => "CREATE TABLE IF NOT EXISTS indicadores_sep_filas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        indicador_id INT NOT NULL,
        nombre_fila VARCHAR(200) NOT NULL,
        orden INT DEFAULT 0,
        formula VARCHAR(255) NOT NULL,
        formato VARCHAR(30) DEFAULT 'porcentaje',
        unidad VARCHAR(50) NULL,
        activo TINYINT(1) DEFAULT 1,
        FOREIGN KEY (indicador_id) REFERENCES indicadores_sep(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    
    'indicadores_sep_variables' => "CREATE TABLE IF NOT EXISTS indicadores_sep_variables (
        id INT AUTO_INCREMENT PRIMARY KEY,
        fila_id INT NOT NULL,
        alias_variable VARCHAR(20) NOT NULL,
        reporte_id INT NOT NULL,
        columna_nombre VARCHAR(200) NOT NULL,
        tipo_agregacion VARCHAR(20) DEFAULT 'SUM',
        etiqueta VARCHAR(200) NULL,
        orden INT DEFAULT 0,
        FOREIGN KEY (fila_id) REFERENCES indicadores_sep_filas(id) ON DELETE CASCADE,
        FOREIGN KEY (reporte_id) REFERENCES reportes(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
];

echo "<h3>Creando tablas...</h3>";
foreach ($tablas as $nombre => $sql) {
    createTableIfNotExists($db, $nombre, $sql, $mensajes);
}

echo "<h3>Verificando columnas...</h3>";
$check_col = $db->query("SHOW COLUMNS FROM indicadores_sep_variables LIKE 'ciclo_offset'");
if ($check_col && $check_col->num_rows === 0) {
    if ($db->query("ALTER TABLE indicadores_sep_variables ADD COLUMN ciclo_offset INT DEFAULT 0 AFTER tipo_agregacion")) {
        $mensajes[] = "✓ Columna 'ciclo_offset' agregada a indicadores_sep_variables";
    } else {
        $mensajes[] = "✗ Error agregando 'ciclo_offset': " . $db->error;
    }
} else {
    $mensajes[] = "✓ Columna 'ciclo_offset' ya existe en indicadores_sep_variables";
}

echo "<div>";
foreach ($mensajes as $m) {
    $tipo = strpos($m, '✗') === 0 ? 'error' : (strpos($m, '⚠') === 0 ? 'warning' : 'ok');
    echo "<div class='msg $tipo'>$m</div>";
}
echo "</div>";

echo "<div class='note'>";
echo "<strong>✓ Migración completada</strong><br>";
echo "Las tablas creadas son:<br>";
echo "• <strong>indicadores_sep</strong> - Catálogo de indicadores SEP<br>";
echo "• <strong>indicadores_sep_filas</strong> - Filas/versiones de cada indicador<br>";
echo "• <strong>indicadores_sep_variables</strong> - Variables que alimentan cada fila<br>";
echo "<br>";
echo "<strong>Recuerda:</strong> Elimina este archivo después de ejecutar.";
echo "</div>";

echo "<a href='constructor_sep.php' class='btn'>Ir al Constructor SEP</a>";
echo "<a href='index.php' class='btn' style='background:#6c757d; margin-left:10px;'>Volver</a>";

echo "</div></body></html>";
$db->close();