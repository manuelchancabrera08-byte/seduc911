<?php
/**
 * Migración rápida para agregar columna cruce_devolver_attr_ids a reporte_celdas
 * Ejecutar solo una vez, luego eliminar
 */

include(__DIR__ . "/../includes/conexion.php");

echo "Verificando columna cruce_devolver_attr_ids en reporte_celdas...\n";

// Verificar si la columna existe
$result = $db->query("SHOW COLUMNS FROM reporte_celdas LIKE 'cruce_devolver_attr_ids'");
if ($result && $result->num_rows > 0) {
    echo "La columna 'cruce_devolver_attr_ids' ya existe.\n";
} else {
    echo "Agregando columna 'cruce_devolver_attr_ids'...\n";
    if ($db->query("ALTER TABLE reporte_celdas ADD COLUMN cruce_devolver_attr_ids TEXT NULL AFTER cruce_devolver_attr_id")) {
        echo "Columna agregada exitosamente.\n";
    } else {
        echo "Error: " . $db->error . "\n";
    }
}

echo "\nVerificando estructura final de reporte_celdas:\n";
$result = $db->query("DESCRIBE reporte_celdas");
while ($row = $result->fetch_assoc()) {
    if (strpos($row['Field'], 'cruce') !== false) {
        echo "  - " . $row['Field'] . " (" . $row['Type'] . ")\n";
    }
}

echo "\nListo. Puedes eliminar este archivo.\n";
$db->close();