<?php
$file = 'C:\xampp\htdocs\ESTADISTICA_911\f911\concentrados\configurador.php';
$content = file_get_contents($file);
$lines = explode("\n", $content);

// Encontrar el bloque if ($reporte_id_edicion) { ... }
$start = 64; // linea 65 (0-indexed)
$depth = 0;
$started = false;
$end = -1;
for ($i = $start; $i < count($lines); $i++) {
    $line = $lines[$i];
    for ($j = 0; $j < strlen($line); $j++) {
        $c = $line[$j];
        if ($c === '{') { $depth++; $started = true; }
        elseif ($c === '}') {
            $depth--;
            if ($started && $depth === 0) { $end = $i; break 2; }
        }
    }
}
echo "End line: " . ($end + 1) . PHP_EOL;

// Reemplazo el bloque con la version correcta
$nuevo_bloque = "if (\$reporte_id_edicion) {
    // Intentar leer del cache primero
    \$cached = readConfiguradorCache(\$reporte_id_edicion);
    if (\$cached && isset(\$cached['nombre_reporte'])) {
        \$nombre_reporte = \$cached['nombre_reporte'];
        \$arr_columnas = \$cached['arr_columnas'] ?? [];
        \$arr_bloques = \$cached['arr_bloques'] ?? [];
        \$arr_celdas = \$cached['arr_celdas'] ?? [];
        \$col_map = \$cached['col_map'] ?? [];
        \$bloq_map = \$cached['bloq_map'] ?? [];
        \$precarga = [
            'id' => \$reporte_id_edicion,
            'nombre' => \$nombre_reporte,
            'columnas' => \$arr_columnas,
            'bloques' => \$arr_bloques,
            'celdas' => (object)\$arr_celdas
        ];
    } else {
        \$stmtRep = \$db->prepare(\"SELECT nombre FROM reportes WHERE id = ?\");
        \$stmtRep->bind_param(\"i\", \$reporte_id_edicion);
        \$stmtRep->execute();
        \$stmtRep->bind_result(\$nombre_reporte);
        \$stmtRep->fetch();
        \$stmtRep->close();

        if (\$nombre_reporte) {
            \$stmtCols = \$db->prepare(\"SELECT id, nombre_columna FROM reporte_columnas WHERE reporte_id = ? ORDER BY orden ASC\");
            \$stmtCols->bind_param(\"i\", \$reporte_id_edicion);
            \$stmtCols->execute();
            \$cols = \$stmtCols->get_result()->fetch_all(MYSQLI_ASSOC);
            \$stmtCols->close();

            \$arr_columnas = array_column(\$cols, 'nombre_columna');
            \$col_map = [];
            foreach(\$cols as \$index => \$c) { \$col_map[\$c['id']] = \$index; }

            \$stmtBloques = \$db->prepare(\"SELECT id, cuestionario_id, alias_bloque FROM reporte_bloques WHERE reporte_id = ? ORDER BY orden ASC\");
            \$stmtBloques->bind_param(\"i\", \$reporte_id_edicion);
            \$stmtBloques->execute();
            \$bloqs = \$stmtBloques->get_result()->fetch_all(MYSQLI_ASSOC);
            \$stmtBloques->close();

            \$arr_bloques = []; \$bloq_map = [];

            foreach(\$bloqs as \$index => \$b) {
                \$cNombre = \"\";
                foreach(\$cuestionarios as \$c) { if(\$c['id'] == \$b['cuestionario_id']) \$cNombre = \$c['nombre']; }
                \$atributos_bloque = [];
                if (!empty(\$b['cuestionario_id'])) {
                    \$stmtAttr = \$db->prepare(\"SELECT DISTINCT a.id, a.nombre FROM atributos a JOIN valores v ON v.atributo_id = a.id JOIN entidades e ON e.id = v.entidad_id WHERE e.cuestionario_id = ? ORDER BY a.id\");
                    \$stmtAttr->bind_param(\"i\", \$b['cuestionario_id']);
                    \$stmtAttr->execute();
                    \$atributos_bloque = \$stmtAttr->get_result()->fetch_all(MYSQLI_ASSOC);
                    \$stmtAttr->close();
                }
                if (empty(\$atributos_bloque)) {
                    \$atributos_bloque = \$atributos;
                }
                \$arr_bloques[] = [
                    'cuestionario_id' => \$b['cuestionario_id'],
                    'cuestionario_nombre' => \$cNombre,
                    'alias' => \$b['alias_bloque'],
                    'nombre_mostrar' => \$b['alias_bloque'] ?: \$cNombre,
                    'atributos' => \$atributos_bloque
                ];
                \$bloq_map[\$b['id']] = \$index;
            }

            \$stmtCeldas = \$db->prepare(\"SELECT * FROM reporte_celdas WHERE columna_id IN (SELECT id FROM reporte_columnas WHERE reporte_id = ?)\");
            \$stmtCeldas->bind_param(\"i\", \$reporte_id_edicion);
            \$stmtCeldas->execute();
            \$celdasResult = \$stmtCeldas->get_result()->fetch_all(MYSQLI_ASSOC);
            \$stmtCeldas->close();

            \$arr_celdas = [];

            foreach(\$celdasResult as \$c) {
                if (!isset(\$bloq_map[\$c['bloque_id']]) || !isset(\$col_map[\$c['columna_id']])) continue;
                \$key = \$bloq_map[\$c['bloque_id']] . \"_\" . \$col_map[\$c['columna_id']];
                \$conf = ['tipo' => \$c['tipo_configuracion']];

                if (\$c['tipo_configuracion'] === 'DIRECTO') {
                    \$conf['attr'] = \$c['atributo_principal_id'];
                } elseif (\$c['tipo_configuracion'] === 'CONDICION') {
                    \$conf['attr'] = \$c['atributo_principal_id'];
                    \$conf['op'] = \$c['condicion_operador'];
                    \$conf['val'] = \$c['condicion_valor'];
                    \$conf['resVer'] = \$c['resultado_verdadero'];
                    \$conf['resFal'] = \$c['resultado_falso'];
                } elseif (\$c['tipo_configuracion'] === 'ASIGNAR') {
                    \$conf['valor'] = \$c['valor_fijo'] ?? '';
                } elseif (\$c['tipo_configuracion'] === 'FORMULA') {
                    \$conf['formula'] = [];
                    \$stmtForm = \$db->prepare(\"SELECT atributo_id, operador FROM reporte_celda_formulas WHERE celda_id = ? ORDER BY orden ASC\");
                    \$stmtForm->bind_param(\"i\", \$c['id']);
                    \$stmtForm->execute();
                    \$formulas = \$stmtForm->get_result()->fetch_all(MYSQLI_ASSOC);
                    \$stmtForm->close();
                    foreach(\$formulas as \$f) {
                        \$conf['formula'][] = ['op' => \$f['operador'], 'attr' => \$f['atributo_id']];
                    }
                } elseif (\$c['tipo_configuracion'] === 'CONDICION_MULTIPLE') {
                    \$condiciones_multi = !empty(\$c['condiciones_multi']) ? json_decode(\$c['condiciones_multi'], true) : [];
                    \$conf['condiciones'] = is_array(\$condiciones_multi) ? \$condiciones_multi : [];
                    \$conf['resDefault'] = \$c['resultado_default_multi'] ?? '';
                } elseif (\$c['tipo_configuracion'] === 'CRUCE_CONDICIONAL') {
                    \$conf['cr_enum'] = \$c['cruce_enumerar_attr_id'];
                    \$conf['cr_cuest'] = \$c['cruce_cuestionario_dest_id'];
                    \$conf['cr_orig'] = \$c['cruce_origen_attr_id'];
                    \$conf['cr_dest'] = \$c['cruce_dest_attr_id'];
                    \$cruceDevolver = \$c['cruce_devolver_attr_ids'] ?? \$c['cruce_devolver_attr_id'] ?? null;
                    if(\$cruceDevolver !== null) {
                        if(is_string(\$cruceDevolver)) \$conf['cr_devolver'] = json_decode(\$cruceDevolver, true) ?: [\$cruceDevolver];
                        else \$conf['cr_devolver'] = \$cruceDevolver;
                    } else {
                        \$conf['cr_devolver'] = [];
                    }
                    \$cm = !empty(\$c['condiciones_multi']) ? json_decode(\$c['condiciones_multi'], true) : [];
                    if(isset(\$cm['pregunta'])) \$conf['pregunta'] = \$cm['pregunta'];
                    if(isset(\$cm['condiciones'])) \$conf['condiciones'] = \$cm['condiciones'];
                } elseif (\$c['tipo_configuracion'] === 'CONTADOR') {
                    \$conf['agrupar'] = json_decode(\$c['agrupar_attr_ids'] ?? '[]', true);
                    \$conf['sumar'] = json_decode(\$c['sumar_attr_ids'] ?? '[]', true);
                    \$conf['contador_filtros'] = json_decode(\$c['contador_filtros'] ?? '[]', true);
                } elseif (\$c['tipo_configuracion'] === 'ASIGNAR') {
                    \$conf['valor'] = \$c['valor_fijo'] ?? '';
                }
                \$arr_celdas[\$key] = \$conf;
            }

            \$precarga = [
                'id' => \$reporte_id_edicion,
                'nombre' => \$nombre_reporte,
                'columnas' => \$arr_columnas,
                'bloques' => \$arr_bloques,
                'celdas' => (object)\$arr_celdas
            ];

            // Escribir cache para la proxima apertura
            writeConfiguradorCache(\$reporte_id_edicion, [
                'nombre_reporte' => \$nombre_reporte,
                'arr_columnas' => \$arr_columnas,
                'arr_bloques' => \$arr_bloques,
                'arr_celdas' => \$arr_celdas,
                'col_map' => \$col_map,
                'bloq_map' => \$bloq_map
            ]);
        }
    }
}";

// Reemplazar las lineas 65-257 (indices 64-256)
$lineas_inicio = $start;  // linea 65 (0-indexed: 64)
$lineas_fin = $end;        // linea 257 (0-indexed: 256)

$lineas_antes = array_slice($lines, 0, $lineas_inicio);
$lineas_despues = array_slice($lines, $lineas_fin + 1);

$lineas_nuevas = explode("\n", $nuevo_bloque);
$lineas_nuevas = array_slice($lineas_nuevas, 0, -1); // Quitar la ultima linea vacia si existe

$lineas_resultado = array_merge($lineas_antes, $lineas_nuevas, $lineas_despues);
$contenido_nuevo = implode("\n", $lineas_resultado);

file_put_contents($file, $contenido_nuevo);
echo "Archivo arreglado. Lineas: " . count($lineas_resultado) . PHP_EOL;
echo "Bloque original: lineas " . ($lineas_inicio+1) . " - " . ($lineas_fin+1) . PHP_EOL;
echo "Bloque nuevo: " . count($lineas_nuevas) . " lineas" . PHP_EOL;
?>
