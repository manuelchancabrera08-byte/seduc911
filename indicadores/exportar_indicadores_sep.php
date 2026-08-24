<?php
/**
 * Exportar Indicadores SEP - Archivo standalone para exportación XLS
 */

include(__DIR__ . "/../includes/auth.php");

if (!tienePermiso('indicadores')) {
    header("Location: " . $base_url . "main.php?m=inicio");
    exit;
}

$db = $db;

$indicador_id = intval($_GET['indicador'] ?? 0);
$ciclo_id = intval($_GET['ciclo_id'] ?? 0);
$municipio = trim($_GET['municipio'] ?? '');

if (!$indicador_id || !$ciclo_id) {
    die("Parámetros inválidos");
}

$stmtInd = $db->prepare("SELECT nombre FROM indicadores_sep WHERE id = ?");
$stmtInd->bind_param("i", $indicador_id);
$stmtInd->execute();
$stmtInd->bind_result($nombre_ind);
$stmtInd->fetch();
$stmtInd->close();

if (!$nombre_ind) {
    die("Indicador no encontrado");
}

function detectarColumna($db, $tabla, $posiblesNombres) {
    $res = $db->query("SHOW COLUMNS FROM `$tabla`");
    if (!$res) return null;
    
    $columnasExistentes = [];
    while ($row = $res->fetch_assoc()) {
        $columnasExistentes[] = $row['Field'];
    }
    
    foreach ($posiblesNombres as $nombre) {
        foreach ($columnasExistentes as $col) {
            if (strtoupper($col) === strtoupper($nombre)) {
                return $col;
            }
        }
    }
    return null;
}

function escaparIdentificador($nombre) {
    return '`' . str_replace('`', '``', $nombre) . '`';
}

function obtenerCicloRelativo($db, $ciclo_id, $offset) {
    if ($offset == 0) {
        $res = $db->query("SELECT id, nombre FROM ciclos WHERE id = $ciclo_id");
        if ($row = $res->fetch_assoc()) {
            return ['id' => $row['id'], 'nombre' => $row['nombre']];
        }
        return null;
    }
    
    $res = $db->query("SELECT posicion FROM ciclos WHERE id = $ciclo_id");
    if (!$res || !$row = $res->fetch_assoc()) {
        return null;
    }
    
    $posicion_actual = intval($row['posicion']);
    $nueva_posicion = $posicion_actual + $offset;
    
    if ($nueva_posicion <= 0) {
        return null;
    }
    
    $res2 = $db->query("SELECT id, nombre FROM ciclos WHERE posicion = $nueva_posicion");
    if ($row2 = $res2->fetch_assoc()) {
        return ['id' => $row2['id'], 'nombre' => $row2['nombre']];
    }
    
    $res3 = $db->query("SELECT MAX(posicion) as max_pos FROM ciclos");
    $max_pos = $res3->fetch_assoc()['max_pos'] ?? 0;
    if ($nueva_posicion > $max_pos) {
        $nueva_posicion = $max_pos;
        $res4 = $db->query("SELECT id, nombre FROM ciclos WHERE posicion = $nueva_posicion");
        if ($row4 = $res4->fetch_assoc()) {
            return ['id' => $row4['id'], 'nombre' => $row4['nombre']];
        }
    }
    
    return null;
}

function validarFormula($formula) {
    $formula = trim($formula);
    if (preg_match('/^[0-9\s\+\-\*\/\(\)\.]+$/', $formula)) {
        if (strpos($formula, '/') !== false) {
            $partes = explode('/', $formula);
            foreach ($partes as $i => $parte) {
                if ($i == 0) continue;
                $parte = trim($parte);
                $parte = preg_replace('/[0-9\.\s]/', '', $parte);
                if (empty($parte)) {
                    return ['valida' => false, 'error' => 'División entre cero'];
                }
            }
        }
        return ['valida' => true, 'formula' => $formula];
    }
    return ['valida' => false, 'error' => 'Fórmula con caracteres inválidos'];
}

function evaluarFormula($formula, $valores_vars) {
    foreach ($valores_vars as $alias => $valor) {
        $formula = str_replace($alias, $valor, $formula);
    }
    
    $validacion = validarFormula($formula);
    if (!$validacion['valida']) {
        return ['error' => $validacion['error']];
    }
    
    eval("\$resultado = " . $formula . ";");
    if (!is_numeric($resultado) || !is_finite($resultado)) {
        return ['error' => 'Resultado no numérico'];
    }
    
    return ['resultado' => $resultado];
}

$ciclo_nombre = '';
$res_ciclo = $db->query("SELECT nombre FROM ciclos WHERE id = $ciclo_id");
if ($row = $res_ciclo->fetch_assoc()) {
    $ciclo_nombre = $row['nombre'];
}

$stmtFilas = $db->prepare("SELECT id, nombre_fila, orden, formula, formato, unidad FROM indicadores_sep_filas WHERE indicador_id = ? AND activo = 1 ORDER BY orden ASC");
$stmtFilas->bind_param("i", $indicador_id);
$stmtFilas->execute();
$filasResult = $stmtFilas->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtFilas->close();

$resultados = [];
$info_concentrado = [];

foreach ($filasResult as $fila) {
    $stmtVars = $db->prepare("SELECT alias_variable, reporte_id, columna_nombre, tipo_agregacion, etiqueta, ciclo_offset, filas_filtro FROM indicadores_sep_variables WHERE fila_id = ? ORDER BY orden ASC");
    $stmtVars->bind_param("i", $fila['id']);
    $stmtVars->execute();
    $varsResult = $stmtVars->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtVars->close();
    
    $valores_vars = [];
    $insumos = [];
    
    foreach ($varsResult as $var) {
        $table_name = "temp_reporte_" . $var['reporte_id'];
        
        $checkTable = $db->query("SHOW TABLES LIKE '$table_name'");
        if (!$checkTable || $checkTable->num_rows === 0) continue;
        
        if (!isset($info_concentrado[$var['reporte_id']])) {
            $rep_info = $db->query("SELECT nombre FROM reportes WHERE id = " . $var['reporte_id'])->fetch_assoc();
            $info_concentrado[$var['reporte_id']] = [
                'nombre' => $rep_info['nombre'] ?? 'Reporte ' . $var['reporte_id'],
                'columna_ciclo' => null,
                'columna_municipio' => null
            ];
            
            $nombres_ciclo = ['ciclo', 'CICLO', 'Ciclo', 'CICLO ESCOLAR', 'Ciclo Escolar', 'ciclo_escolar', 'CICLO_ESCOLAR'];
            $columna_ciclo = detectarColumna($db, $table_name, $nombres_ciclo);
            $info_concentrado[$var['reporte_id']]['columna_ciclo'] = $columna_ciclo;
            
            $nombres_municipio = ['MUNICIPIO', 'Municipio', 'municipio', 'C_NOM_MUN', 'NOM_MUN', 'NOMBRE_MUNICIPIO'];
            $columna_municipio = detectarColumna($db, $table_name, $nombres_municipio);
            $info_concentrado[$var['reporte_id']]['columna_municipio'] = $columna_municipio;
        }
        
        $col_info = $info_concentrado[$var['reporte_id']];
        
        if ($col_info['columna_ciclo'] === null || $col_info['columna_municipio'] === null) {
            continue;
        }
        
        $col_nombre_original = $var['columna_nombre'];
        $check_col = $db->query("SHOW COLUMNS FROM `$table_name` LIKE '" . $db->real_escape_string($col_nombre_original) . "'");
        if (!$check_col || $check_col->num_rows === 0) {
            continue;
        }
        
        $ciclo_relativo = obtenerCicloRelativo($db, $ciclo_id, intval($var['ciclo_offset']));
        if ($ciclo_relativo === null) {
            continue;
        }
        
        $col_ciclo = escaparIdentificador($col_info['columna_ciclo']);
        $col_mun = escaparIdentificador($col_info['columna_municipio']);
        $col_data = escaparIdentificador($col_nombre_original);
        $ciclo_valor = $db->real_escape_string($ciclo_relativo['nombre']);
        
        $sql_where = "$col_ciclo = '$ciclo_valor'";
        if ($municipio && $municipio !== 'total') {
            $sql_where .= " AND $col_mun = '" . $db->real_escape_string($municipio) . "'";
        }

        $filas_filtro = !empty($var['filas_filtro']) ? json_decode($var['filas_filtro'], true) : null;
        if(is_array($filas_filtro) && !empty($filas_filtro)) {
            $bloques = [];
            $niveles = [];
            $subniveles = [];
            foreach($filas_filtro as $ff) {
                $ff = trim((string)$ff);
                if(strpos($ff, 'BLOQUE:') === 0) {
                    $bloques[] = intval(trim(substr($ff, 7)));
                } elseif(strpos($ff, 'NIVEL:') === 0) {
                    $niveles[] = "'" . $db->real_escape_string(substr($ff, 6)) . "'";
                } elseif(strpos($ff, 'SUBNIVEL:') === 0) {
                    $subniveles[] = "'" . $db->real_escape_string(substr($ff, 9)) . "'";
                }
            }
            $bloques_safe = array_filter(array_unique($bloques), function($b){return $b>0;});
            $niveles_safe = array_filter(array_unique($niveles));
            $subniveles_safe = array_filter(array_unique($subniveles));
            if(!empty($bloques_safe)) {
                $sql_where .= " AND orden_bloque IN (" . implode(',', $bloques_safe) . ")";
            }
            if(!empty($niveles_safe)) {
                $sql_where .= " AND NIVEL IN (" . implode(',', $niveles_safe) . ")";
            }
            if(!empty($subniveles_safe)) {
                $sql_where .= " AND SUBNIVEL IN (" . implode(',', $subniveles_safe) . ")";
            }
        }
        
        $agregacion = strtoupper($var['tipo_agregacion']);
        
        if ($agregacion === 'SUM') {
            $sql = "SELECT COALESCE(SUM(CAST(REPLACE(REPLACE(REPLACE($col_data, ',', ''), ' ', ''), '-', '') AS DECIMAL(15,2))), 0) as valor FROM `$table_name` WHERE $sql_where";
        } elseif ($agregacion === 'AVG') {
            $sql = "SELECT COALESCE(AVG(CAST(REPLACE(REPLACE(REPLACE($col_data, ',', ''), ' ', ''), '-', '') AS DECIMAL(15,2))), 0) as valor FROM `$table_name` WHERE $sql_where";
        } elseif ($agregacion === 'COUNT') {
            $sql = "SELECT COUNT(*) as valor FROM `$table_name` WHERE $sql_where AND $col_data IS NOT NULL AND $col_data != '' AND $col_data != '-'";
        } else {
            $sql = "SELECT COALESCE(SUM(CAST(REPLACE(REPLACE(REPLACE($col_data, ',', ''), ' ', ''), '-', '') AS DECIMAL(15,2))), 0) as valor FROM `$table_name` WHERE $sql_where";
        }
        
        $res_val = $db->query($sql);
        if ($res_val) {
            $valor = floatval($res_val->fetch_assoc()['valor']);
            $valores_vars[$var['alias_variable']] = $valor;
            $insumos[] = ['etiqueta' => $var['etiqueta'] ?? $var['columna_nombre'], 'valor' => $valor];
        }
    }
    
    $evaluacion = evaluarFormula($fila['formula'], $valores_vars);
    
    if (isset($evaluacion['error'])) {
        $resultado = 'N.D.';
    } else {
        $resultado = $evaluacion['resultado'];
    }
    
    $resultados[] = [
        'nombre_fila' => $fila['nombre_fila'],
        'insumos' => $insumos,
        'resultado' => $resultado,
        'formato' => $fila['formato']
    ];
}

header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename="indicadores_sep_' . preg_replace('/[^a-zA-Z0-9]/', '_', $nombre_ind) . '_' . $ciclo_nombre . '.xls"');
header('Pragma: no-cache');
header('Expires: 0');

echo "\xEF\xBB\xBF";
echo "<meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\">";

echo "<table border='1'>";
echo "<tr>";
echo "<th style='background-color:#611232; color:white;'>Indicador</th>";
echo "<th style='background-color:#611232; color:white;'>Insumo 1</th>";
echo "<th style='background-color:#611232; color:white;'>Insumo 2</th>";
echo "<th style='background-color:#611232; color:white;'>Insumo 3</th>";
echo "<th style='background-color:#611232; color:white;'>Insumo 4</th>";
echo "<th style='background-color:#611232; color:white;'>Resultado</th>";
echo "</tr>";

foreach ($resultados as $row) {
    echo "<tr>";
    echo "<td>" . htmlspecialchars($row['nombre_fila']) . "</td>";
    for ($i = 0; $i < 4; $i++) {
        $val = $row['insumos'][$i]['valor'] ?? '';
        echo "<td style='text-align:right;'>" . (is_numeric($val) && $val != 0 ? number_format($val, 0, '.', ',') : '-') . "</td>";
    }
    $res_fmt = $row['resultado'] === 'N.D.' ? 'N.D.' : ($row['formato'] === 'porcentaje' ? number_format($row['resultado'], 1, '.', ',') . '%' : number_format($row['resultado'], 2, '.', ','));
    echo "<td style='text-align:right; font-weight:bold;'>" . $res_fmt . "</td>";
    echo "</tr>";
}

echo "</table>";
$db->close();
exit;