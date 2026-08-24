<?php
include(__DIR__ . "/../includes/auth.php");

if (!tienePermiso('indicadores', 'indicadores_sep')) {
    header("Location: " . $base_url . "main.php?m=inicio");
    exit;
}

$db = $db;
$base_url_local = $base_url ?? '/';

$es_exportacion = isset($_GET['export']) && $_GET['export'] == '1';

$estado_seleccionado = $es_admin ? ($_GET['estado'] ?? $estado_id) : $estado_id;
$nombre_estado = '';
$res_estado = $db->query("SELECT nombre FROM estados WHERE id = " . intval($estado_seleccionado));
if ($res_estado && $row = $res_estado->fetch_assoc()) {
    $nombre_estado = $row['nombre'];
}

$municipios = [];
$res_mun = $db->query("SELECT id, nombre FROM municipios WHERE estado_id = " . intval($estado_seleccionado) . " ORDER BY nombre");
if ($res_mun) {
    while ($row = $res_mun->fetch_assoc()) {
        $municipios[] = $row;
    }
}

$municipio_seleccionado = $_GET['municipio'] ?? '';
$ciclo_seleccionado_id = intval($_GET['ciclo_id'] ?? 0);
$indicador_seleccionado = intval($_GET['indicador'] ?? 0);

$ciclos = [];
$res_ciclos = $db->query("SELECT id, nombre, posicion FROM ciclos ORDER BY posicion DESC");
if ($res_ciclos) {
    while ($row = $res_ciclos->fetch_assoc()) {
        $ciclos[] = $row;
    }
}

$indicadores = [];
$res_ind = $db->query("SELECT id, nombre, descripcion FROM indicadores_sep WHERE activo = 1 ORDER BY nombre");
if ($res_ind) {
    while ($row = $res_ind->fetch_assoc()) {
        $indicadores[] = $row;
    }
}

$resultados = [];
$errores = [];
$info_concentrado = [];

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
if ($ciclo_seleccionado_id > 0) {
    $res_ciclo_sel = $db->query("SELECT nombre FROM ciclos WHERE id = $ciclo_seleccionado_id");
    if ($row = $res_ciclo_sel->fetch_assoc()) {
        $ciclo_nombre = $row['nombre'];
    }
}

if ($indicador_seleccionado && $ciclo_seleccionado_id) {

    $stmtInd = $db->prepare("SELECT id, nombre, descripcion FROM indicadores_sep WHERE id = ?");
    $stmtInd->bind_param("i", $indicador_seleccionado);
    $stmtInd->execute();
    $ind_info = $stmtInd->get_result()->fetch_assoc();
    $stmtInd->close();

    if ($ind_info) {

        $stmtFilas = $db->prepare("SELECT id, nombre_fila, orden, formula, formato, unidad FROM indicadores_sep_filas WHERE indicador_id = ? AND activo = 1 ORDER BY orden ASC");
        $stmtFilas->bind_param("i", $indicador_seleccionado);
        $stmtFilas->execute();
        $filasResult = $stmtFilas->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtFilas->close();

        $es_total_estado = empty($municipio_seleccionado) || $municipio_seleccionado === 'total';
        if ($es_total_estado) {
            $municipios_a_mostrar = [];
            $res_muns = $db->query("SELECT DISTINCT nombre FROM municipios WHERE estado_id = $estado_id AND nombre != '' ORDER BY nombre");
            if ($res_muns) {
                while ($rm = $res_muns->fetch_assoc()) $municipios_a_mostrar[] = $rm['nombre'];
            }
            if (empty($municipios_a_mostrar)) $municipios_a_mostrar = ['Total del Estado'];
        } else {
            $municipios_a_mostrar = [$municipio_seleccionado];
        }

        $vars_por_fila = [];
        foreach ($filasResult as $fila) {
            $stmtVars = $db->prepare("SELECT id, alias_variable, reporte_id, columna_nombre, tipo_agregacion, etiqueta, ciclo_offset, filas_filtro FROM indicadores_sep_variables WHERE fila_id = ? ORDER BY orden ASC");
            $stmtVars->bind_param("i", $fila['id']);
            $stmtVars->execute();
            $vars_por_fila[$fila['id']] = $stmtVars->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmtVars->close();
        }

        $etiquetas_vars = [];
        foreach ($vars_por_fila as $fid => $vlist) {
            foreach ($vlist as $vv) {
                $alias = $vv['alias_variable'];
                if (!isset($etiquetas_vars[$alias])) {
                    $etiquetas_vars[$alias] = $vv['columna_nombre'];
                }
            }
        }
        ksort($etiquetas_vars);

        foreach ($municipios_a_mostrar as $mun_actual) {
        $municipio_seleccionado_calc = $mun_actual;

        foreach ($filasResult as $fila) {
            
            $stmtVars = null;
            $varsResult = $vars_por_fila[$fila['id']];

            $valores_vars = [];
            $insumos = [];
            
            foreach ($varsResult as $var) {
                $table_name = "temp_reporte_" . $var['reporte_id'];
                
                $checkTable = $db->query("SHOW TABLES LIKE '$table_name'");
                if (!$checkTable || $checkTable->num_rows === 0) {
                    $errores[] = "El concentrado ID " . $var['reporte_id'] . " no existe o no ha sido generado.";
                    continue;
                }
                
                if (!isset($info_concentrado[$var['reporte_id']])) {
                    $rep_info = $db->query("SELECT nombre FROM reportes WHERE id = " . $var['reporte_id'])->fetch_assoc();
                    $info_concentrado[$var['reporte_id']] = [
                        'nombre' => $rep_info['nombre'] ?? 'Reporte ' . $var['reporte_id'],
                        'columna_ciclo' => null,
                        'columna_municipio' => null
                    ];
                    
                    $nombres_ciclo = ['ciclo', 'CICLO', 'Ciclo', 'CICLO ESCOLAR', 'Ciclo Escolar', 'ciclo_escolar', 'CICLO_ESCOLAR'];
                    $columna_ciclo = detectarColumna($db, $table_name, $nombres_ciclo);
                    
                    if ($columna_ciclo === null) {
                        $errores[] = "El concentrado '" . $info_concentrado[$var['reporte_id']]['nombre'] . "' no contiene columna de ciclo escolar.";
                        continue;
                    }
                    $info_concentrado[$var['reporte_id']]['columna_ciclo'] = $columna_ciclo;
                    
                    $nombres_municipio = ['MUNICIPIO', 'Municipio', 'municipio', 'C_NOM_MUN', 'NOM_MUN', 'NOMBRE_MUNICIPIO'];
                    $columna_municipio = detectarColumna($db, $table_name, $nombres_municipio);
                    
                    if ($columna_municipio === null) {
                        $errores[] = "El concentrado '" . $info_concentrado[$var['reporte_id']]['nombre'] . "' no contiene columna de municipio.";
                        continue;
                    }
                    $info_concentrado[$var['reporte_id']]['columna_municipio'] = $columna_municipio;
                }
                
                $col_info = $info_concentrado[$var['reporte_id']];
                
                $col_nombre_original = $var['columna_nombre'];
                
                $check_col = $db->query("SHOW COLUMNS FROM `$table_name` LIKE '" . $db->real_escape_string($col_nombre_original) . "'");
                if (!$check_col || $check_col->num_rows === 0) {
                    $errores[] = "Columna no encontrada en el concentrado fuente: " . htmlspecialchars($col_nombre_original);
                    continue;
                }
                
                $ciclo_relativo = obtenerCicloRelativo($db, $ciclo_seleccionado_id, intval($var['ciclo_offset']));
                
                if ($ciclo_relativo === null) {
                    $errores[] = "No disponible: ciclo relativo " . ($var['ciclo_offset'] > 0 ? '+' : '') . $var['ciclo_offset'] . " para la variable " . $var['alias_variable'];
                    continue;
                }
                
                $col_ciclo = escaparIdentificador($col_info['columna_ciclo']);
                $col_mun = escaparIdentificador($col_info['columna_municipio']);
                $col_data = escaparIdentificador($col_nombre_original);
                $ciclo_valor = $db->real_escape_string($ciclo_relativo['nombre']);
                
                $sql_where = "$col_ciclo = '$ciclo_valor'";
                
                if (!$es_total_estado) {
                    $sql_where .= " AND $col_mun = '" . $db->real_escape_string($municipio_seleccionado_calc) . "'";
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
                } elseif ($agregacion === 'MAX') {
                    $sql = "SELECT COALESCE(MAX(CAST(REPLACE(REPLACE(REPLACE($col_data, ',', ''), ' ', ''), '-', '') AS DECIMAL(15,2))), 0) as valor FROM `$table_name` WHERE $sql_where";
                } elseif ($agregacion === 'MIN') {
                    $sql = "SELECT COALESCE(MIN(CAST(REPLACE(REPLACE(REPLACE($col_data, ',', ''), ' ', ''), '-', '') AS DECIMAL(15,2))), 0) as valor FROM `$table_name` WHERE $sql_where";
                } else {
                    $sql = "SELECT COALESCE(SUM(CAST(REPLACE(REPLACE(REPLACE($col_data, ',', ''), ' ', ''), '-', '') AS DECIMAL(15,2))), 0) as valor FROM `$table_name` WHERE $sql_where";
                }
                
                $res_val = $db->query($sql);
                if ($res_val) {
                    $valor = $res_val->fetch_assoc()['valor'];
                    $valores_vars[$var['alias_variable']] = floatval($valor);
                    $insumos[] = [
                        'alias' => $var['alias_variable'],
                        'etiqueta' => $var['etiqueta'] ?? $var['columna_nombre'],
                        'ciclo' => $ciclo_relativo['nombre'],
                        'valor' => $valor
                    ];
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
                'fila_orden' => $fila['orden'],
                'formula' => $fila['formula'],
                'formato' => $fila['formato'],
                'unidad' => $fila['unidad'],
                'municipio' => $mun_actual,
                'insumos' => $insumos,
                'valores_vars' => $valores_vars,
                'resultado' => $resultado
            ];
        }
        }
    }
}

if ($es_exportacion && !empty($resultados)) {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="indicadores_sep_' . ($ind_info['nombre'] ?? 'reporte') . '_' . $ciclo_nombre . '.xls"');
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
        $max_insumos = 4;
        for ($i = 0; $i < $max_insumos; $i++) {
            $val = $row['insumos'][$i]['valor'] ?? '';
            $formatted = is_numeric($val) ? number_format($val, 2, '.', ',') : '-';
            echo "<td style='text-align:right;'>" . ($val !== '' ? $formatted : '-') . "</td>";
        }
        $res_fmt = $row['resultado'] === 'N.D.' ? 'N.D.' : ($row['formato'] === 'porcentaje' ? number_format($row['resultado'], 1, '.', ',') . '%' : number_format($row['resultado'], 2, '.', ','));
        echo "<td style='text-align:right; font-weight:bold;'>" . $res_fmt . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Indicadores SEP - Sistema 911</title>
<link rel="stylesheet" href="<?php echo $base_url_local; ?>assets/css/estilos.css">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f6f9; color: #333; min-height: 100vh; }

.sub-nav { background: white; border-bottom: 1px solid #e0e0e0; padding: 0 20px; display: flex; gap: 0; }
.sub-nav a { padding: 14px 20px; color: #666; text-decoration: none; font-size: 0.85rem; font-weight: 500; border-bottom: 2px solid transparent; display: flex; align-items: center; gap: 8px; transition: all 0.2s; }
.sub-nav a:hover { color: #611232; background: #fafafa; }
.sub-nav a.active { color: #611232; border-bottom-color: #611232; background: #f0f0f2; }

.page-content { padding: 20px; max-width: 1400px; margin: 0 auto; }

.filters-bar { background: white; border-radius: 10px; padding: 14px 20px; margin-bottom: 20px; display: flex; gap: 12px; align-items: center; flex-wrap: wrap; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
.filters-bar label { font-size: 0.75rem; color: #666; font-weight: 500; white-space: nowrap; }
.filters-bar select, .filters-bar input { padding: 8px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 0.8rem; background: #fff; }
.filters-bar select:focus, .filters-bar input:focus { outline: none; border-color: #611232; }
.filter-group { display: flex; align-items: center; gap: 6px; }
.btn { padding: 10px 20px; border: none; border-radius: 6px; font-size: 0.8rem; font-weight: 500; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; transition: all 0.2s; }
.btn-primary { background: #611232; color: white; }
.btn-primary:hover { background: #4a0f26; }
.btn-success { background: #28a745; color: white; }
.btn-success:hover { background: #218838; }

.card { background: white; border-radius: 12px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 16px; }
.card-title { font-size: 0.85rem; color: #611232; margin-bottom: 6px; font-weight: 600; }
.card-subtitle { font-size: 0.75rem; color: #888; margin-bottom: 16px; padding-bottom: 10px; border-bottom: 1px solid #eee; }
.card-subtitle span { color: #611232; font-weight: 500; }

.table-container { overflow-x: auto; border-radius: 8px; border: 1px solid #e0e0e0; }
table { width: 100%; border-collapse: collapse; font-size: 0.8rem; }
thead { background: #611232 !important; }
thead th { padding: 12px 14px; text-align: center; color: white !important; background: #611232 !important; font-weight: 600; text-transform: uppercase; font-size: 0.7rem; letter-spacing: 0.03em; border: 1px solid #4a0f26; }
thead th:first-child { text-align: left; border-left: none; }
tbody tr:nth-child(even) { background: #fafafa; }
tbody tr:nth-child(odd) { background: #ffffff; }
tbody tr:hover { background: #f0f0f2; }
tbody td { padding: 10px 14px; border: 1px solid #e8e8e8; vertical-align: middle; }
tbody td:first-child { text-align: left; font-weight: 500; }
tbody td:not(:first-child) { text-align: right; font-variant-numeric: tabular-nums; }

.no-data { text-align: center; padding: 60px 20px; color: #888; }
.no-data i { font-size: 3rem; color: #d0d0d0; margin-bottom: 15px; }
.no-data h3 { font-size: 1.1rem; margin-bottom: 8px; }
.no-data p { font-size: 0.85rem; }

.alert { background: #fff3cd; border: 1px solid #ffeeba; border-radius: 6px; padding: 12px 15px; margin-bottom: 15px; font-size: 0.85rem; color: #856404; }

@media (max-width: 1100px) { .filters-bar { flex-wrap: wrap; } }
@media (max-width: 768px) { .sub-nav { overflow-x: auto; flex-wrap: nowrap; } .filters-bar select { width: 130px; } }
</style>
</head>
<body>

<?php include __DIR__ . '/_subnav.php'; ?>

<div class="page-content">

<form method="get" class="filters-bar">
    <div class="filter-group">
        <label><i class="fa-solid fa-calendar"></i></label>
        <select name="ciclo_id" onchange="this.form.submit()">
            <option value="">Ciclo...</option>
            <?php foreach ($ciclos as $c): ?>
            <option value="<?php echo $c['id']; ?>" <?php echo $ciclo_seleccionado_id == $c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['nombre']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    
    <div class="filter-group">
        <label><i class="fa-solid fa-map-marker-alt"></i></label>
        <select name="municipio" onchange="this.form.submit()">
            <option value="">Municipio...</option>
            <option value="total" <?php echo $municipio_seleccionado === 'total' ? 'selected' : ''; ?>>Total del Estado</option>
            <?php foreach ($municipios as $m): ?>
            <option value="<?php echo htmlspecialchars($m['nombre']); ?>" <?php echo $municipio_seleccionado == $m['nombre'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($m['nombre']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    
    <div class="filter-group">
        <label><i class="fa-solid fa-chart-line"></i></label>
        <select name="indicador" onchange="this.form.submit()">
            <option value="">Indicador...</option>
            <?php foreach ($indicadores as $i): ?>
            <option value="<?php echo $i['id']; ?>" <?php echo $indicador_seleccionado == $i['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($i['nombre']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    
    <?php if (!empty($resultados)): ?>
    <a href="?export=1&ciclo_id=<?php echo $ciclo_seleccionado_id; ?>&municipio=<?php echo urlencode($municipio_seleccionado); ?>&indicador=<?php echo $indicador_seleccionado; ?>" class="btn btn-success" style="margin-left:auto;">
        <i class="fa-solid fa-file-excel"></i> Exportar XLS
    </a>
    <?php endif; ?>
</form>

<?php if (!empty($errores)): ?>
<?php foreach ($errores as $err): ?>
<div class="alert"><i class="fa-solid fa-exclamation-triangle"></i> <?php echo $err; ?></div>
<?php endforeach; ?>
<?php endif; ?>

<?php if ($ciclo_seleccionado_id && $indicador_seleccionado && !empty($resultados)): ?>

<div class="card">
    <h2 class="card-title"><i class="fa-solid fa-table"></i> INDICADORES EDUCATIVOS</h2>
    <div class="card-subtitle">
        Estado: <span><?php echo htmlspecialchars($nombre_estado); ?></span> &nbsp;|&nbsp;
        Municipio: <span><?php echo $municipio_seleccionado ? htmlspecialchars($municipio_seleccionado === 'total' ? 'Total del Estado' : $municipio_seleccionado) : 'Todos'; ?></span> &nbsp;|&nbsp;
        Ciclo: <span><?php echo htmlspecialchars($ciclo_nombre); ?></span>
    </div>
    
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th><?php echo $es_total_estado ? 'Municipio' : 'Fila'; ?></th>
                    <?php foreach ($etiquetas_vars as $alias => $etiqueta): ?>
                        <th title="<?php echo htmlspecialchars($etiqueta); ?>"><?php echo htmlspecialchars($alias . ' - ' . $etiqueta); ?></th>
                    <?php endforeach; ?>
                    <th>Resultado</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($resultados as $row): ?>
                <tr>
                    <td><?php echo htmlspecialchars($es_total_estado ? $row['municipio'] : ($row['nombre_fila'] . ' - ' . $row['municipio'])); ?></td>
                    <?php foreach ($etiquetas_vars as $alias => $etiqueta):
                        $v = $row['valores_vars'][$alias] ?? null;
                    ?>
                    <td>
                        <?php
                        if ($v !== null && is_numeric($v) && $v != 0) {
                            echo number_format($v, 0, '.', ',');
                        } else {
                            echo '-';
                        }
                        ?>
                    </td>
                    <?php endforeach; ?>
                    <td>
                        <?php
                        if ($row['resultado'] === 'N.D.') {
                            echo 'N.D.';
                        } elseif ($row['formato'] === 'porcentaje') {
                            echo number_format($row['resultado'], 1, '.', ',') . '%';
                        } elseif ($row['formato'] === 'decimal') {
                            echo number_format($row['resultado'], 2, '.', ',');
                        } else {
                            echo number_format($row['resultado'], 0, '.', ',');
                        }
                        ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif ($ciclo_seleccionado_id && $indicador_seleccionado): ?>
<div class="card">
    <div class="no-data">
        <i class="fa-solid fa-database"></i>
        <h3>Sin datos</h3>
        <p>No hay datos disponibles para los filtros seleccionados o el indicador no tiene filas configuradas.</p>
    </div>
</div>
<?php else: ?>
<div class="card">
    <div class="no-data">
        <i class="fa-solid fa-filter"></i>
        <h3>Selecciona filtros</h3>
        <p>Elige ciclo, municipio e indicador para ver los resultados.</p>
    </div>
</div>
<?php endif; ?>

</div>

</body>
</html>
<?php $db->close(); ?>