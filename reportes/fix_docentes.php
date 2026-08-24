<?php
include __DIR__ . "/../includes/conexion.php";

echo "=== PASO 1: Ver atributos con id=81 ===\n";
$res = $db->query("SELECT id, nombre, cuestionario_id, orden FROM atributos WHERE id = 81");
$atributos_81 = [];
if($res) {
    while($r = $res->fetch_assoc()) {
        echo "  id=" . $r['id'] . " | cuest=" . $r['cuestionario_id'] . " | nombre=" . $r['nombre'] . " | orden=" . $r['orden'] . "\n";
        $atributos_81[$r['cuestionario_id']] = $r;
    }
}

echo "\n=== PASO 2: Renombrar atributo 81 a 'DOCENTES TOTAL' para cuest 45 y 46 ===\n";
foreach([45, 46] as $cid) {
    if(isset($atributos_81[$cid])) {
        $stmt = $db->prepare("UPDATE atributos SET nombre = 'DOCENTES TOTAL' WHERE id = 81 AND cuestionario_id = ?");
        $stmt->bind_param("i", $cid);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        echo "  Cuest $cid: $affected fila(s) actualizada(s)\n";
        $stmt->close();
    } else {
        echo "  Cuest $cid: no existe atributo 81, se creara\n";
        $stmt = $db->prepare("INSERT INTO atributos (id, cuestionario_id, nombre, orden) VALUES (81, ?, 'DOCENTES TOTAL', 100)");
        $stmt->bind_param("i", $cid);
        $stmt->execute();
        echo "  Cuest $cid: creado\n";
        $stmt->close();
    }
}

echo "\n=== PASO 3: Verificar reporte_columnas (DOCENTES TOTAL) ===\n";
$res = $db->query("SELECT id, nombre_columna, orden FROM reporte_columnas WHERE nombre_columna = 'DOCENTES TOTAL' AND reporte_id = 6");
if($res) {
    $col_docentes_id = null;
    while($r = $res->fetch_assoc()) {
        echo "  id=" . $r['id'] . " | nombre=" . $r['nombre_columna'] . " | orden=" . $r['orden'] . "\n";
        $col_docentes_id = $r['id'];
    }
    if(!$col_docentes_id) {
        echo "  No existe columna DOCENTES TOTAL, buscando la ultima\n";
        $res2 = $db->query("SELECT MAX(orden) AS max FROM reporte_columnas WHERE reporte_id = 6");
        $r2 = $res2->fetch_assoc();
        $new_orden = ($r2['max'] ?? 0) + 1;
        $stmt = $db->prepare("INSERT INTO reporte_columnas (reporte_id, nombre_columna, orden) VALUES (6, 'DOCENTES TOTAL', ?)");
        $stmt->bind_param("i", $new_orden);
        $stmt->execute();
        $col_docentes_id = $db->insert_id;
        echo "  Creada columna DOCENTES TOTAL con id=$col_docentes_id\n";
        $stmt->close();
    }
} else {
    echo "ERROR: no se pudo consultar columnas\n";
    exit;
}

echo "\n=== PASO 4: Ver bloques Superior y Posgrado ===\n";
$res = $db->query("SELECT id, alias_bloque, cuestionario_id FROM reporte_bloques WHERE reporte_id = 6 AND (alias_bloque = 'Superior' OR alias_bloque = 'Posgrado')");
$bloques = [];
if($res) {
    while($r = $res->fetch_assoc()) {
        echo "  bloque=" . $r['id'] . " | alias=" . $r['alias_bloque'] . " | cuest=" . $r['cuestionario_id'] . "\n";
        $bloques[$r['alias_bloque']] = $r;
    }
}

echo "\n=== PASO 5: Configurar celda DOCENTES TOTAL para Superior y Posgrado (DIRECTO atributo 81) ===\n";
foreach(['Superior', 'Posgrado'] as $alias) {
    if(!isset($bloques[$alias])) {
        echo "  No existe bloque $alias, saltando\n";
        continue;
    }
    $bloque_id = $bloques[$alias]['id'];

    // Eliminar celda previa
    $stmt = $db->prepare("DELETE FROM reporte_celdas WHERE bloque_id = ? AND columna_id = ?");
    $stmt->bind_param("ii", $bloque_id, $col_docentes_id);
    $stmt->execute();
    $deleted = $stmt->affected_rows;
    $stmt->close();
    if($deleted > 0) {
        echo "  $alias: eliminada(s) $deleted celda(s) previa(s)\n";
    }

    // Insertar celda directa
    $tipo = 'DIRECTO';
    $attr = 81;
    $stmt = $db->prepare("INSERT INTO reporte_celdas (columna_id, bloque_id, tipo_configuracion, atributo_principal_id, condicion_operador, condicion_valor, resultado_verdadero, resultado_falso, cruce_enumerar_attr_id, cruce_cuestionario_dest_id, cruce_origen_attr_id, cruce_dest_attr_id, cruce_devolver_attr_ids, agrupar_attr_ids, sumar_attr_ids, condiciones_multi, resultado_default_multi, valor_fijo) VALUES (?, ?, ?, ?, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL)");
    $stmt->bind_param("iisi", $col_docentes_id, $bloque_id, $tipo, $attr);
    $stmt->execute();
    echo "  $alias: celda DOCENTES TOTAL creada con DIRECTO atributo 81\n";
    $stmt->close();
}

echo "\n=== PASO 6: Verificar resultados ===\n";
$res = $db->query("
    SELECT rb.alias_bloque, rc.tipo_configuracion, rc.atributo_principal_id
    FROM reporte_celdas rc
    JOIN reporte_bloques rb ON rc.bloque_id = rb.id
    WHERE rb.reporte_id = 6 AND rb.alias_bloque IN ('Superior', 'Posgrado')
    AND rc.columna_id = $col_docentes_id
");
if($res) {
    while($r = $res->fetch_assoc()) {
        echo "  " . $r['alias_bloque'] . " | " . $r['tipo_configuracion'] . " | attr=" . $r['atributo_principal_id'] . "\n";
    }
}
