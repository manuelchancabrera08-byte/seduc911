<?php
include(__DIR__ . "/../includes/auth.php");

if (!tienePermiso('indicadores')) {
    header("Location: " . $base_url . "main.php?m=inicio");
    exit;
}

$es_exportacion = isset($_GET['export']) && $_GET['export'] == '1';

function buscarAtributo($db, $posiblesNombres) {
    $nombres = implode("','", array_map(function($n) use ($db) {
        return $db->real_escape_string($n);
    }, $posiblesNombres));
    
    $sql = "SELECT id FROM atributos WHERE nombre IN ('$nombres') LIMIT 1";
    $result = $db->query($sql);
    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        return $row['id'];
    }
    return null;
}

function obtenerValorAgregado($db, $atributoId, $whereConditions) {
    if (!$atributoId) return null;
    
    $sql = "SELECT SUM(CAST(REGEXP_REPLACE(v.valor, '[^0-9.-]', '') AS DECIMAL(15,2))) as total
            FROM valores v
            INNER JOIN entidades e ON v.entidad_id = e.id
            WHERE v.atributo_id = $atributoId
            AND " . implode(" AND ", $whereConditions);
    
    $result = $db->query($sql);
    if ($result && $row = $result->fetch_assoc()) {
        return $row['total'] ? floatval($row['total']) : 0;
    }
    return 0;
}

function formatearNumero($valor) {
    if ($valor === null || $valor === 'No disponible') {
        return 'No disponible';
    }
    if (is_numeric($valor)) {
        return number_format($valor, ($valor == floor($valor) ? 0 : 2), '.', ',');
    }
    return $valor;
}

$filtro_estado = ($es_admin && empty($_GET['estado'])) ? "" : "AND e.estado_id = " . (int)($_GET['estado'] ?? 0);
if (!$es_admin && $estado_id) {
    $filtro_estado = "AND e.estado_id = $estado_id";
}

$estados = [];
$res = $db->query("SELECT DISTINCT e.id, e.nombre FROM estados e JOIN cargas c ON e.id = c.estado_id WHERE c.estado = 'completado' ORDER BY e.nombre");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $estados[] = $row;
    }
}

$estado_seleccionado = $_GET['estado'] ?? ($es_admin ? ($estados[0]['id'] ?? '') : ($estado_id ?? ''));

$ciclos = [];
$res = $db->query("SELECT DISTINCT c.id, c.nombre FROM ciclos c JOIN cargas ca ON c.id = ca.ciclo_id JOIN estados e ON ca.estado_id = e.id WHERE 1=1 $filtro_estado ORDER BY c.nombre DESC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $ciclos[] = $row;
    }
}

$ciclo_seleccionado = $_GET['ciclo'] ?? ($ciclos[0]['id'] ?? '');

$periodos = [];
$res = $db->query("SELECT DISTINCT p.id, p.nombre FROM periodos p JOIN cargas c ON p.id = c.periodo_id JOIN estados e ON c.estado_id = e.id WHERE 1=1 $filtro_estado ORDER BY p.id");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $periodos[] = $row;
    }
}

$periodo_seleccionado = $_GET['periodo'] ?? ($periodos[0]['id'] ?? '');

$cuestionarios = [];
$res = $db->query("SELECT DISTINCT cu.id, cu.nombre FROM cuestionarios cu ORDER BY cu.nombre");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $cuestionarios[] = $row;
    }
}

$cuestionario_seleccionado = $_GET['cuestionario'] ?? ($cuestionarios[0]['id'] ?? '');

$indicador_seleccionado = $_GET['indicador'] ?? '';

$nombre_estado = '';
foreach ($estados as $e) {
    if ($e['id'] == $estado_seleccionado) {
        $nombre_estado = $e['nombre'];
        break;
    }
}

$nombre_ciclo = '';
foreach ($ciclos as $c) {
    if ($c['id'] == $ciclo_seleccionado) {
        $nombre_ciclo = $c['nombre'];
        break;
    }
}

$nombre_periodo = '';
foreach ($periodos as $p) {
    if ($p['id'] == $periodo_seleccionado) {
        $nombre_periodo = $p['nombre'];
        break;
    }
}

$nombre_cuestionario = '';
foreach ($cuestionarios as $c) {
    if ($c['id'] == $cuestionario_seleccionado) {
        $nombre_cuestionario = $c['nombre'];
        break;
    }
}

$resultados = [];
$mensaje_error = '';
$hay_datos = false;

if ($estado_seleccionado && $ciclo_seleccionado && $periodo_seleccionado && $cuestionario_seleccionado) {
    
    $where_base = [
        "e.estado_id = " . intval($estado_seleccionado),
        "e.ciclo_id = " . intval($ciclo_seleccionado),
        "e.periodo_id = " . intval($periodo_seleccionado),
        "e.cuestionario_id = " . intval($cuestionario_seleccionado),
        "m.id IS NOT NULL"
    ];
    
    $municipios_del_estado = [];
    $res_mun = $db->query("SELECT id, nombre FROM municipios WHERE estado_id = " . intval($estado_seleccionado) . " ORDER BY nombre");
    if ($res_mun) {
        while ($row = $res_mun->fetch_assoc()) {
            $municipios_del_estado[] = $row;
        }
    }
    
    if (empty($municipios_del_estado)) {
        $mensaje_error = "No hay municipios sincronizados para este estado. Ejecuta primero sync_municipios.php.";
    } else {
        
        $atrib_matricula = buscarAtributo($db, ['MATRICULA_TOTAL', 'MATRICULA', 'TOTAL_ALUMNOS', 'C_MATRICULA', 'MATRICULA_INICIAL']);
        $atrib_docentes = buscarAtributo($db, ['DOCENTES', 'TOTAL_DOCENTES', 'MAESTROS', 'C_DOCENTES', 'PERSONAL_DOCENTE']);
        $atrib_grupos = buscarAtributo($db, ['GRUPOS', 'TOTAL_GRUPOS', 'C_GRUPOS', 'GRUPOS_EXISTENTES']);
        
        $indicadores_definidos = [
            'matricula' => [
                'nombre' => 'Matrícula Total',
                'campos' => ['insumo1' => 'No aplica', 'insumo2' => 'No aplica', 'insumo3' => 'No aplica'],
                'calculo' => 'directo',
                'atributo' => $atrib_matricula
            ],
            'escuelas' => [
                'nombre' => 'Total de Escuelas',
                'campos' => ['insumo1' => 'No aplica', 'insumo2' => 'No aplica', 'insumo3' => 'No aplica'],
                'calculo' => 'contar_entidades'
            ],
            'docentes' => [
                'nombre' => 'Total de Docentes',
                'campos' => ['insumo1' => 'No aplica', 'insumo2' => 'No aplica', 'insumo3' => 'No aplica'],
                'calculo' => 'directo',
                'atributo' => $atrib_docentes
            ],
            'grupos' => [
                'nombre' => 'Total de Grupos',
                'campos' => ['insumo1' => 'No aplica', 'insumo2' => 'No aplica', 'insumo3' => 'No aplica'],
                'calculo' => 'directo',
                'atributo' => $atrib_grupos
            ],
            'alumno_maestro' => [
                'nombre' => 'Relación Alumno/Maestro',
                'campos' => ['insumo1' => 'Matrícula', 'insumo2' => 'Docentes', 'insumo3' => 'No aplica'],
                'calculo' => 'ratio',
                'num1' => 'matricula',
                'num2' => 'docentes'
            ],
            'alumno_grupo' => [
                'nombre' => 'Relación Alumno/Grupo',
                'campos' => ['insumo1' => 'Matrícula', 'insumo2' => 'Grupos', 'insumo3' => 'No aplica'],
                'calculo' => 'ratio',
                'num1' => 'matricula',
                'num2' => 'grupos'
            ],
            'alumno_escuela' => [
                'nombre' => 'Relación Alumno/Escuela',
                'campos' => ['insumo1' => 'Matrícula', 'insumo2' => 'Escuelas', 'insumo3' => 'No aplica'],
                'calculo' => 'ratio',
                'num1' => 'matricula',
                'num2' => 'escuelas'
            ],
            'grupo_escuela' => [
                'nombre' => 'Relación Grupo/Escuela',
                'campos' => ['insumo1' => 'Grupos', 'insumo2' => 'Escuelas', 'insumo3' => 'No aplica'],
                'calculo' => 'ratio',
                'num1' => 'grupos',
                'num2' => 'escuelas'
            ],
            'maestro_escuela' => [
                'nombre' => 'Relación Maestro/Escuela',
                'campos' => ['insumo1' => 'Docentes', 'insumo2' => 'Escuelas', 'insumo3' => 'No aplica'],
                'calculo' => 'ratio',
                'num1' => 'docentes',
                'num2' => 'escuelas'
            ]
        ];
        
        foreach ($municipios_del_estado as $mun) {
            $where_mun = $where_base;
            $where_mun[] = "e.municipio_id = " . intval($mun['id']);
            
            $row_result = [
                'municipio' => $mun['nombre'],
                'municipio_id' => $mun['id']
            ];
            
            foreach ($indicadores_definidos as $key => $ind) {
                $insumo1 = 'No disponible';
                $insumo2 = 'No disponible';
                $insumo3 = 'No disponible';
                $resultado = 'No disponible';
                
                if ($ind['calculo'] === 'contar_entidades') {
                    $sql = "SELECT COUNT(DISTINCT e.id) as total FROM entidades e INNER JOIN municipios m ON e.municipio_id = m.id WHERE " . implode(" AND ", $where_mun);
                    $res_count = $db->query($sql);
                    if ($res_count && $row_count = $res_count->fetch_assoc()) {
                        $insumo1 = '-';
                        $insumo2 = '-';
                        $insumo3 = '-';
                        $resultado = intval($row_count['total']);
                    }
                } elseif ($ind['calculo'] === 'directo') {
                    if ($ind['atributo']) {
                        $valor = obtenerValorAgregado($db, $ind['atributo'], $where_mun);
                        $insumo1 = '-';
                        $insumo2 = '-';
                        $insumo3 = '-';
                        $resultado = $valor > 0 ? $valor : 0;
                    }
                } elseif ($ind['calculo'] === 'ratio') {
                    $num1_val = $resultados[$mun['id']][$ind['num1']]['resultado'] ?? null;
                    $num2_val = $resultados[$mun['id']][$ind['num2']]['resultado'] ?? null;
                    
                    if ($num1_val !== null && $num1_val !== 'No disponible' && $num1_val > 0 &&
                        $num2_val !== null && $num2_val !== 'No disponible' && $num2_val > 0) {
                        $insumo1 = formatearNumero($num1_val);
                        $insumo2 = formatearNumero($num2_val);
                        $insumo3 = '-';
                        $resultado = round($num1_val / $num2_val, 2);
                    }
                }
                
                $row_result[$key] = [
                    'insumo1' => $insumo1,
                    'insumo2' => $insumo2,
                    'insumo3' => $insumo3,
                    'resultado' => $resultado
                ];
            }
            
            $resultados[$mun['id']] = $row_result;
        }
        
        $hay_datos = true;
    }
}

if ($es_exportacion && $hay_datos) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="reporte_municipal_indicadores.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    
    $headers = ['Municipio', 'Indicador', 'Insumo 1', 'Insumo 2', 'Insumo 3', 'Resultado', 'Posicion'];
    fputcsv($output, $headers);
    
    foreach ($indicadores_definidos as $key => $ind) {
        $resultados_para_ranking = [];
        foreach ($resultados as $mun_id => $data) {
            $res_val = $data[$key]['resultado'];
            if ($res_val !== 'No disponible' && is_numeric($res_val)) {
                $resultados_para_ranking[$mun_id] = floatval($res_val);
            }
        }
        arsort($resultados_para_ranking);
        $posiciones = array_keys($resultados_para_ranking);
        
        foreach ($resultados as $mun_id => $data) {
            $pos = array_search($mun_id, $posiciones);
            $posicion = $pos !== false ? ($pos + 1) : '-';
            
            $row = [
                $data['municipio'],
                $ind['nombre'],
                $data[$key]['insumo1'],
                $data[$key]['insumo2'],
                $data[$key]['insumo3'],
                $data[$key]['resultado'] === 'No disponible' ? 'No disponible' : $data[$key]['resultado'],
                $posicion
            ];
            fputcsv($output, $row);
        }
    }
    
    fclose($output);
    $db->close();
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reporte Municipal - Indicadores</title>
<link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/estilos.css">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f6f9; color: #333; min-height: 100vh; }

.sub-nav { background: white; border-bottom: 1px solid #e0e0e0; padding: 0 20px; display: flex; gap: 0; }
.sub-nav a { padding: 14px 20px; color: #666; text-decoration: none; font-size: 0.85rem; font-weight: 500; border-bottom: 2px solid transparent; display: flex; align-items: center; gap: 8px; transition: all 0.2s; }
.sub-nav a:hover { color: #611232; background: #fafafa; }
.sub-nav a.active { color: #611232; border-bottom-color: #611232; background: #f0f0f2; }
.sub-nav a i { font-size: 0.8rem; }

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
thead { background: #611232; }
thead th { padding: 12px 14px; text-align: center; color: white; font-weight: 600; text-transform: uppercase; font-size: 0.7rem; letter-spacing: 0.03em; border: 1px solid #4a0f26; }
thead th:first-child { text-align: left; border-left: none; }
tbody tr:nth-child(even) { background: #fafafa; }
tbody tr:nth-child(odd) { background: #ffffff; }
tbody tr:hover { background: #f0f0f2; }
tbody td { padding: 10px 14px; border: 1px solid #e8e8e8; vertical-align: middle; }
tbody td:first-child { text-align: left; font-weight: 500; }
tbody td:not(:first-child):not(:nth-child(2)) { text-align: right; font-variant-numeric: tabular-nums; }
.indicator-name { text-align: center !important; font-weight: 500; color: #333; }
.no-data { text-align: center; padding: 60px 20px; color: #888; }
.no-data i { font-size: 3rem; color: #d0d0d0; margin-bottom: 15px; }
.no-data h3 { font-size: 1.1rem; margin-bottom: 8px; }
.no-data p { font-size: 0.85rem; }

.ranking-cell { text-align: center !important; font-weight: 700; }
.ranking-1 { color: #ffd700; text-shadow: 0 0 1px #333; }
.ranking-2 { color: #c0c0c0; }
.ranking-3 { color: #cd7f32; }

.info-box { background: #e8f5e9; border: 1px solid #c8e6c9; border-radius: 8px; padding: 15px; margin-bottom: 15px; display: flex; align-items: center; gap: 12px; }
.info-box i { font-size: 1.5rem; color: #2e7d32; }
.info-box p { font-size: 0.85rem; color: #2e7d32; }

@media (max-width: 1100px) { .filters-bar { flex-wrap: wrap; } }
@media (max-width: 768px) {
    .sub-nav { overflow-x: auto; flex-wrap: nowrap; }
    .filters-bar select { width: 130px; }
}
</style>
</head>
<body>

<nav class="sub-nav">
    <a href="index.php">
        <i class="fa-solid fa-chart-line"></i> Dashboard
    </a>
    <a href="explorador.php">
        <i class="fa-solid fa-magnifying-glass-chart"></i> Explorador
    </a>
    <a href="indicadores_sep.php">
        <i class="fa-solid fa-chart-simple"></i> Indicadores SEP
    </a>
    <a href="constructor_sep.php">
        <i class="fa-solid fa-wand-magic-sparkles"></i> Constructor SEP
    </a>
    <a href="historial.php">
        <i class="fa-solid fa-clock-rotate-left"></i> Historial
    </a>
</nav>

<div class="page-content">

<form method="get" class="filters-bar">
    <?php if ($es_admin): ?>
    <div class="filter-group">
        <label><i class="fa-solid fa-map-location-dot"></i></label>
        <select name="estado" onchange="this.form.submit()">
            <option value="">Estado...</option>
            <?php foreach ($estados as $e): ?>
            <option value="<?php echo $e['id']; ?>" <?php echo $estado_seleccionado == $e['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($e['nombre']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php else: ?>
    <div class="filter-group">
        <label><i class="fa-solid fa-map-location-dot"></i></label>
        <select disabled>
            <option selected><?php echo htmlspecialchars($nombre_estado); ?></option>
        </select>
        <input type="hidden" name="estado" value="<?php echo $estado_id; ?>">
    </div>
    <?php endif; ?>
    
    <div class="filter-group">
        <label><i class="fa-solid fa-calendar"></i></label>
        <select name="ciclo" onchange="this.form.submit()">
            <option value="">Ciclo...</option>
            <?php foreach ($ciclos as $c): ?>
            <option value="<?php echo $c['id']; ?>" <?php echo $ciclo_seleccionado == $c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['nombre']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    
    <div class="filter-group">
        <label><i class="fa-solid fa-clock"></i></label>
        <select name="periodo" onchange="this.form.submit()">
            <option value="">Periodo...</option>
            <?php foreach ($periodos as $p): ?>
            <option value="<?php echo $p['id']; ?>" <?php echo $periodo_seleccionado == $p['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($p['nombre']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    
    <div class="filter-group">
        <label><i class="fa-solid fa-file-alt"></i></label>
        <select name="cuestionario" onchange="this.form.submit()">
            <option value="">Nivel...</option>
            <?php foreach ($cuestionarios as $c): ?>
            <option value="<?php echo $c['id']; ?>" <?php echo $cuestionario_seleccionado == $c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['nombre']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    
    <div class="filter-group">
        <label><i class="fa-solid fa-chart-line"></i></label>
        <select name="indicador">
            <option value="">Todos...</option>
            <?php
            $ind_opciones = [
                'matricula' => 'Matrícula Total',
                'escuelas' => 'Total de Escuelas',
                'docentes' => 'Total de Docentes',
                'grupos' => 'Total de Grupos',
                'alumno_maestro' => 'Relación Alumno/Maestro',
                'alumno_grupo' => 'Relación Alumno/Grupo',
                'alumno_escuela' => 'Relación Alumno/Escuela',
                'grupo_escuela' => 'Relación Grupo/Escuela',
                'maestro_escuela' => 'Relación Maestro/Escuela'
            ];
            foreach ($ind_opciones as $k => $v):
            ?>
            <option value="<?php echo $k; ?>" <?php echo $indicador_seleccionado == $k ? 'selected' : ''; ?>><?php echo $v; ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    
    <button type="submit" class="btn btn-primary">
        <i class="fa-solid fa-magnifying-glass"></i> Consultar
    </button>
    
    <?php if ($hay_datos): ?>
    <a href="?export=1&estado=<?php echo $estado_seleccionado; ?>&ciclo=<?php echo $ciclo_seleccionado; ?>&periodo=<?php echo $periodo_seleccionado; ?>&cuestionario=<?php echo $cuestionario_seleccionado; ?>&indicador=<?php echo $indicador_seleccionado; ?>" class="btn btn-success">
        <i class="fa-solid fa-file-csv"></i> Exportar CSV
    </a>
    <?php endif; ?>
</form>

<?php if ($hay_datos): ?>

<div class="card">
    <h2 class="card-title"><i class="fa-solid fa-table"></i> INDICADORES EDUCATIVOS POR MUNICIPIO</h2>
    <div class="card-subtitle">
        Estado: <span><?php echo htmlspecialchars($nombre_estado); ?></span> &nbsp;|&nbsp;
        Ciclo: <span><?php echo htmlspecialchars($nombre_ciclo); ?></span> &nbsp;|&nbsp;
        Periodo: <span><?php echo htmlspecialchars($nombre_periodo); ?></span> &nbsp;|&nbsp;
        Nivel: <span><?php echo htmlspecialchars($nombre_cuestionario); ?></span>
    </div>
    
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Municipio</th>
                    <th>Indicador</th>
                    <th>Insumo 1</th>
                    <th>Insumo 2</th>
                    <th>Insumo 3</th>
                    <th>Resultado</th>
                    <th>Posición Estatal</th>
                </tr>
            </thead>
            <tbody>
                <?php
                foreach ($indicadores_definidos as $key => $ind):
                    if ($indicador_seleccionado && $indicador_seleccionado !== $key) continue;
                    
                    $resultados_para_ranking = [];
                    foreach ($resultados as $mun_id => $data) {
                        $res_val = $data[$key]['resultado'];
                        if ($res_val !== 'No disponible' && is_numeric($res_val)) {
                            $resultados_para_ranking[$mun_id] = floatval($res_val);
                        }
                    }
                    arsort($resultados_para_ranking);
                    $posiciones = array_keys($resultados_para_ranking);
                    
                    $pos_global = 0;
                    foreach ($resultados as $mun_id => $data):
                        $pos_global++;
                        $res_val = $data[$key]['resultado'];
                        $pos = array_search($mun_id, $posiciones);
                        $posicion = $pos !== false ? ($pos + 1) : '-';
                        
                        $rank_class = '';
                        if ($posicion == 1) $rank_class = 'ranking-1';
                        elseif ($posicion == 2) $rank_class = 'ranking-2';
                        elseif ($posicion == 3) $rank_class = 'ranking-3';
                        
                        $res_display = formatearNumero($res_val);
                        if ($res_val !== 'No disponible' && is_numeric($res_val) && $res_val != floor($res_val)) {
                            $res_display = number_format($res_val, 2, '.', ',');
                        } elseif ($res_val === 'No disponible' || $res_val === 0) {
                            $res_display = '-';
                        }
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($data['municipio']); ?></td>
                    <td class="indicator-name"><?php echo htmlspecialchars($ind['nombre']); ?></td>
                    <td><?php echo $data[$key]['insumo1'] === 'No disponible' ? '-' : htmlspecialchars($data[$key]['insumo1']); ?></td>
                    <td><?php echo $data[$key]['insumo2'] === 'No disponible' ? '-' : htmlspecialchars($data[$key]['insumo2']); ?></td>
                    <td><?php echo $data[$key]['insumo3'] === 'No disponible' ? '-' : htmlspecialchars($data[$key]['insumo3']); ?></td>
                    <td><strong><?php echo $res_display; ?></strong></td>
                    <td class="ranking-cell <?php echo $rank_class; ?>"><?php echo $posicion; ?></td>
                </tr>
                <?php endforeach; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif ($mensaje_error): ?>

<div class="card">
    <div class="no-data">
        <i class="fa-solid fa-exclamation-triangle"></i>
        <h3>Atención</h3>
        <p><?php echo htmlspecialchars($mensaje_error); ?></p>
    </div>
</div>

<?php else: ?>

<div class="card">
    <div class="no-data">
        <i class="fa-solid fa-database"></i>
        <h3>Sin datos</h3>
        <p>Selecciona los filtros y haz clic en "Consultar" para ver los indicadores.</p>
    </div>
</div>

<?php endif; ?>

</div>

</body>
</html>
<?php $db->close(); ?>