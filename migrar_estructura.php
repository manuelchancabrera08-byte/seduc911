<?php
include __DIR__ . "/../includes/conexion.php";

echo "Ejecutando migración de estructura...\n\n";

$errors = [];

$result = $db->query("DESCRIBE reportes");
$columns = [];
while($row = $result->fetch_assoc()) {
    $columns[] = $row['Field'];
}

if(!in_array('estado_id', $columns)) {
    $sql = "ALTER TABLE reportes ADD COLUMN estado_id INT DEFAULT NULL AFTER nombre";
    if($db->query($sql)) {
        echo "✓ Columna 'estado_id' agregada a reportes\n";
    } else {
        $errors[] = "Error agregando estado_id a reportes: " . $db->error;
    }
} else {
    echo "✓ Columna 'estado_id' ya existe en reportes\n";
}

if(!in_array('usuario_id', $columns)) {
    $sql = "ALTER TABLE reportes ADD COLUMN usuario_id INT DEFAULT NULL AFTER estado_id";
    if($db->query($sql)) {
        echo "✓ Columna 'usuario_id' agregada a reportes\n";
    } else {
        $errors[] = "Error agregando usuario_id a reportes: " . $db->error;
    }
} else {
    echo "✓ Columna 'usuario_id' ya existe en reportes\n";
}

$result = $db->query("DESCRIBE usuarios");
$columns = [];
while($row = $result->fetch_assoc()) {
    $columns[] = $row['Field'];
}

if(!in_array('tipo_admin_estado', $columns)) {
    $sql = "ALTER TABLE usuarios ADD COLUMN tipo_admin_estado TINYINT(1) DEFAULT 0 AFTER es_admin";
    if($db->query($sql)) {
        echo "✓ Columna 'tipo_admin_estado' agregada a usuarios\n";
    } else {
        $errors[] = "Error agregando tipo_admin_estado a usuarios: " . $db->error;
    }
} else {
    echo "✓ Columna 'tipo_admin_estado' ya existe en usuarios\n";
}

echo "\n";
if(empty($errors)) {
    echo "✓ Migración completada sin errores\n";
} else {
    echo "Errores encontrados:\n";
    foreach($errors as $e) {
        echo "  - $e\n";
    }
}
?>