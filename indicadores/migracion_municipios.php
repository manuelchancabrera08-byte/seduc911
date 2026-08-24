<?php
/**
 * Migración FASE 1 - Indicadores
 * Crea tabla municipios y agrega municipio_id a entidades
 * SOLO EJECUTAR UNA VEZ, luego eliminar este archivo
 */

include(__DIR__ . "/../includes/conexion.php");

echo "=== MIGRACIÓN FASE 1: MUNICIPIOS ===\n\n";

$errores = [];
$warnings = [];

function tableExists($db, $table) {
    $result = $db->query("SHOW TABLES LIKE '$table'");
    return $result && $result->num_rows > 0;
}

function columnExists($db, $table, $column) {
    $result = $db->query("SHOW COLUMNS FROM $table LIKE '$column'");
    return $result && $result->num_rows > 0;
}

function indexExists($db, $table, $index) {
    $result = $db->query("SHOW INDEX FROM $table WHERE Key_name = '$index'");
    return $result && $result->num_rows > 0;
}

echo "1. Verificando tabla 'municipios'...\n";
if (!tableExists($db, 'municipios')) {
    $sql = "CREATE TABLE IF NOT EXISTS municipios (
        id INT AUTO_INCREMENT PRIMARY KEY,
        estado_id INT NOT NULL,
        nombre VARCHAR(150) NOT NULL,
        cve_mun VARCHAR(10) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uk_estado_nombre (estado_id, nombre),
        INDEX idx_estado (estado_id),
        FOREIGN KEY (estado_id) REFERENCES estados(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    if ($db->query($sql)) {
        echo "   ✓ Tabla 'municipios' creada\n";
    } else {
        $errores[] = "Error creando tabla municipios: " . $db->error;
    }
} else {
    echo "   ✓ Tabla 'municipios' ya existe, saltando\n";
}

echo "\n2. Verificando columna 'municipio_id' en entidades...\n";
if (!columnExists($db, 'entidades', 'municipio_id')) {
    $sql = "ALTER TABLE entidades ADD COLUMN municipio_id INT NULL";
    if ($db->query($sql)) {
        echo "   ✓ Columna 'municipio_id' agregada a entidades\n";
        
        echo "   Agregando índice idx_municipio_id...\n";
        if (!indexExists($db, 'entidades', 'idx_municipio_id')) {
            $db->query("ALTER TABLE entidades ADD INDEX idx_municipio_id (municipio_id)");
            echo "   ✓ Índice idx_municipio_id creado\n";
        } else {
            echo "   ✓ Índice idx_municipio_id ya existe\n";
        }
        
        echo "   Agregando constraint fk_entidades_municipio...\n";
        $db->query("ALTER TABLE entidades ADD CONSTRAINT fk_entidades_municipio FOREIGN KEY (municipio_id) REFERENCES municipios(id)");
        echo "   ✓ Foreign key creado\n";
    } else {
        $errores[] = "Error agregando columna municipio_id: " . $db->error;
    }
} else {
    echo "   ✓ Columna 'municipio_id' ya existe, saltando\n";
}

echo "\n3. Verificando índices en tabla 'valores'...\n";
$indices_valores = ['idx_valores_atributo_valor', 'idx_valores_entidad_atributo'];
foreach ($indices_valores as $idx) {
    if (!indexExists($db, 'valores', $idx)) {
        if ($idx === 'idx_valores_atributo_valor') {
            $db->query("ALTER TABLE valores ADD INDEX idx_valores_atributo_valor (atributo_id, valor(100))");
            echo "   ✓ Índice $idx creado\n";
        } else {
            $db->query("ALTER TABLE valores ADD INDEX $idx (entidad_id, atributo_id)");
            echo "   ✓ Índice $idx creado\n";
        }
    } else {
        echo "   ✓ Índice $idx ya existe\n";
    }
}

echo "\n4. Verificando índices compuestos en 'entidades'...\n";
$indices_entidades = ['idx_entidades_estado_ciclo_periodo', 'idx_entidades_estado_cuestionario'];
foreach ($indices_entidades as $idx) {
    if (!indexExists($db, 'entidades', $idx)) {
        if ($idx === 'idx_entidades_estado_ciclo_periodo') {
            $db->query("ALTER TABLE entidades ADD INDEX idx_entidades_estado_ciclo_periodo (estado_id, ciclo_id, periodo_id)");
            echo "   ✓ Índice $idx creado\n";
        } else {
            $db->query("ALTER TABLE entidades ADD INDEX idx_entidades_estado_cuestionario (estado_id, cuestionario_id)");
            echo "   ✓ Índice $idx creado\n";
        }
    } else {
        echo "   ✓ Índice $idx ya existe\n";
    }
}

echo "\n=== RESUMEN DE MIGRACIÓN ===\n";
if (empty($errores)) {
    echo "✓ Migración completada sin errores\n";
    echo "\n AHORA DEBES:\n";
    echo "1. Subir este archivo al servidor\n";
    echo "2. Ejecutarlo UNA VEZ desde el navegador: sync_municipios.php\n";
    echo "3. ELIMINAR este archivo de migracion despues de ejecutar\n";
} else {
    echo "✗ Se encontraron errores:\n";
    foreach ($errores as $e) {
        echo "   - $e\n";
    }
}

echo "\n";
$db->close();