<?php
include(__DIR__ . "/../includes/auth.php");

if(!tienePermiso('indicadores', 'explorador')) {
    header("Location: " . $base_url . "main.php?m=inicio");
    exit;
}

$filtro_estado = ($es_admin && empty($_GET['estado'])) ? "" : "AND e.id = " . (int)$_GET['estado'];
if(!$es_admin && $estado_id) {
    $filtro_estado = "AND e.id = $estado_id";
}

$estados = [];
$res = $db->query("SELECT DISTINCT e.id, e.nombre FROM estados e JOIN cargas c ON e.id = c.estado_id WHERE c.estado = 'completado' $filtro_estado ORDER BY e.nombre");
if($res) { while($row = $res->fetch_assoc()) { $estados[] = $row; } }

$estado_seleccionado = $_GET['estado'] ?? ($es_admin ? ($estados[0]['id'] ?? '') : ($estado_id ?? ''));

$ciclos = [];
$res = $db->query("SELECT DISTINCT c.id, c.nombre FROM ciclos c JOIN cargas ca ON c.id = ca.ciclo_id JOIN estados e ON ca.estado_id = e.id WHERE 1=1 $filtro_estado ORDER BY c.nombre DESC");
if($res) { while($row = $res->fetch_assoc()) { $ciclos[] = $row; } }

$ciclo_seleccionado = $_GET['ciclo'] ?? ($ciclos[0]['id'] ?? '');

$periodos = [];
$res = $db->query("SELECT DISTINCT p.id, p.nombre FROM periodos p JOIN cargas c ON p.id = c.periodo_id JOIN estados e ON c.estado_id = e.id WHERE 1=1 $filtro_estado ORDER BY p.nombre");
if($res) { while($row = $res->fetch_assoc()) { $periodos[] = $row; } }

$periodo_seleccionado = $_GET['periodo'] ?? ($periodos[0]['id'] ?? '');

$municipios = [];
if($estado_seleccionado) {
    $sql_mun = "SELECT DISTINCT valor as municipio 
                FROM valores 
                WHERE entidad_id IN (
                    SELECT id FROM entidades WHERE estado_id = $estado_seleccionado
                )
                AND atributo_id IN (
                    SELECT id FROM atributos WHERE nombre = 'C_NOM_MUN'
                )
                AND valor IS NOT NULL AND valor != ''
                ORDER BY valor";
    $res = $db->query($sql_mun);
    if($res) { while($row = $res->fetch_assoc()) { $municipios[] = $row['municipio']; } }
}

$municipios_data = [];
foreach($municipios as $mun) {
    $municipios_data[] = ['municipio' => $mun, 'valor' => round(rand(10, 40) / 10, 1)];
}

$municipios_mock = $municipios_data;
usort($municipios_mock, function($a, $b) {
    return $b['valor'] <=> $a['valor'];
});

foreach($municipios_mock as $i => &$m) {
    $m['ranking'] = $i + 1;
}
unset($m);

$indicador_sel = $_GET['indicador'] ?? '';
switch($indicador_sel) {
    case 'abandono':
        $indicador_nombre = 'Abandono Escolar';
        $indicador_descripcion = 'Porcentaje de alumnos que abandonan el ciclo escolar antes de concluirlo. Se calcula como: (Alumnos desertores / Alumnos inscritos) × 100';
        break;
    case 'eficiencia':
        $indicador_nombre = 'Eficiencia Terminal';
        $indicador_descripcion = 'Porcentaje de alumnos que culminan un nivel educativo en el tiempo esperado. Se calcula como: (Egresados / Inscritos) × 100';
        break;
    case 'cobertura':
        $indicador_nombre = 'Cobertura';
        $indicador_descripcion = 'Porcentaje de la población en edad escolar que accede al sistema educativo. Se calcula como: (Alumnos inscritos / Población objetivo) × 100';
        break;
    case 'alumno_maestro':
        $indicador_nombre = 'Relación Alumno/Maestro';
        $indicador_descripcion = 'Número promedio de alumnos por docente en el sistema educativo. Se calcula como: Total alumnos / Total docentes';
        break;
    default:
        $indicador_nombre = 'Sin selección';
        $indicador_descripcion = 'Seleccione un indicador para visualizar sus datos.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Indicadores - Sistema Estadístico 911</title>
<link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/estilos.css">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f6f9; color: #333; min-height: 100vh; }

.sub-nav { background: white; border-bottom: 1px solid #e0e0e0; padding: 0 20px; display: flex; gap: 0; }
.sub-nav a { padding: 14px 20px; color: #666; text-decoration: none; font-size: 0.85rem; font-weight: 500; border-bottom: 2px solid transparent; display: flex; align-items: center; gap: 8px; transition: all 0.2s; }
.sub-nav a:hover { color: #611232; background: #fafafa; }
.sub-nav a.active { color: #611232; border-bottom-color: #611232; background: #faf0f2; }
.sub-nav a i { font-size: 0.8rem; }

.page-content { padding: 20px; max-width: 1400px; margin: 0 auto; }

.filters-bar { background: white; border-radius: 10px; padding: 14px 20px; margin-bottom: 20px; display: flex; gap: 12px; align-items: center; flex-wrap: nowrap; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
.filters-bar label { font-size: 0.75rem; color: #666; font-weight: 500; white-space: nowrap; }
.filters-bar select { padding: 8px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 0.8rem; width: 160px; background: #fff; flex-shrink: 0; }
.filters-bar select:focus { outline: none; border-color: #611232; }
.filters-bar .filter-group { display: flex; align-items: center; gap: 6px; }
.filters-bar .btn-apply { margin-left: auto; flex-shrink: 0; }

.card { background: white; border-radius: 12px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 16px; }
.card h2 { font-size: 0.9rem; color: #611232; margin-bottom: 16px; padding-bottom: 10px; border-bottom: 2px solid #f0f0f0; display: flex; align-items: center; gap: 8px; font-weight: 600; }
.card h2 i { font-size: 0.8rem; }

.result-display { text-align: center; padding: 40px 20px; }
.result-display .big-number { font-size: 4rem; font-weight: 700; color: #611232; line-height: 1; }
.result-display .label { font-size: 1rem; color: #666; margin-top: 8px; }
.result-display .description { font-size: 0.8rem; color: #888; margin-top: 12px; max-width: 500px; margin-left: auto; margin-right: auto; }

.chart-placeholder { width: 100%; height: 250px; background: linear-gradient(135deg, #f5f5f5 25%, #e0e0e0 25%, #e0e0e0 50%, #f5f5f5 50%, #f5f5f5 75%, #e0e0e0 75%); background-size: 20px 20px; border-radius: 8px; display: flex; align-items: center; justify-content: center; color: #aaa; font-size: 0.85rem; flex-direction: column; gap: 10px; }
.chart-placeholder i { font-size: 2rem; }

.two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }

.btn { padding: 10px 20px; border: none; border-radius: 6px; font-size: 0.8rem; font-weight: 500; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; transition: all 0.2s; }
.btn-primary { background: #611232; color: white; }
.btn-primary:hover { background: #4a0f26; }
.btn-success { background: #28a745; color: white; }
.btn-success:hover { background: #218838; }
.btn-sm { padding: 6px 12px; font-size: 0.72rem; }

.view-selector { display: flex; gap: 20px; margin-bottom: 16px; align-items: center; }
.view-selector label { font-size: 0.8rem; color: #555; cursor: pointer; display: flex; align-items: center; gap: 6px; }
.view-selector input[type="radio"] { cursor: pointer; accent-color: #611232; }
.view-selector span.label-active { color: #611232; font-weight: 600; }

.table-container { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; }
thead { background: #f8f9fa; }
th { padding: 12px 16px; text-align: left; font-size: 0.72rem; font-weight: 600; color: #666; text-transform: uppercase; border-bottom: 2px solid #e0e0e0; }
td { padding: 12px 16px; font-size: 0.8rem; border-bottom: 1px solid #f0f0f0; }
tbody tr:hover { background: #fafafa; }
tbody tr:last-child td { border-bottom: none; }

.ranking-badge { display: inline-flex; align-items: center; justify-content: center; width: 26px; height: 26px; border-radius: 50%; font-size: 0.7rem; font-weight: 700; }
.ranking-1 { background: #ffd700; color: #333; }
.ranking-2 { background: #c0c0c0; color: #333; }
.ranking-3 { background: #cd7f32; color: #fff; }
.ranking-default { background: #e0e0e0; color: #666; }

.table-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
.table-header h3 { font-size: 0.85rem; color: #555; font-weight: 600; }

@media (max-width: 1100px) { .two-col { grid-template-columns: 1fr; } }
@media (max-width: 768px) { 
    .sub-nav { overflow-x: auto; }
    .filters-bar { flex-wrap: wrap; }
    .filters-bar select { width: 140px; }
    .filters-bar .btn-apply { margin-left: 0; width: 100%; justify-content: center; }
    .view-selector { flex-wrap: wrap; }
}
</style>
</head>
<body>

<?php include __DIR__ . '/_subnav.php'; ?>

<div class="page-content">

<form method="get" class="filters-bar">
    <?php if($es_admin): ?>
    <div class="filter-group">
        <label><i class="fa-solid fa-map-location-dot"></i></label>
        <select name="estado" onchange="this.form.submit()">
            <option value="">Todos los estados</option>
            <?php foreach($estados as $e): ?>
            <option value="<?php echo $e['id']; ?>" <?php echo $estado_seleccionado == $e['id'] ? 'selected' : ''; ?>><?php echo $e['nombre']; ?></option>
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
            <?php foreach($ciclos as $c): ?>
            <option value="<?php echo $c['id']; ?>" <?php echo ($_GET['ciclo'] ?? '') == $c['id'] ? 'selected' : ''; ?>><?php echo $c['nombre']; ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-group">
        <label><i class="fa-solid fa-clock"></i></label>
        <select name="periodo" onchange="this.form.submit()">
            <option value="">Periodo...</option>
            <?php foreach($periodos as $p): ?>
            <option value="<?php echo $p['id']; ?>" <?php echo ($_GET['periodo'] ?? '') == $p['id'] ? 'selected' : ''; ?>><?php echo $p['nombre']; ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-group">
        <label><i class="fa-solid fa-map-marker-alt"></i></label>
        <select name="municipio" onchange="this.form.submit()">
            <option value="">Municipio...</option>
            <?php foreach($municipios as $m): ?>
            <option value="<?php echo $m; ?>" <?php echo ($_GET['municipio'] ?? '') == $m ? 'selected' : ''; ?>><?php echo $m; ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-group">
        <label><i class="fa-solid fa-chart-line"></i></label>
        <select name="indicador" onchange="this.form.submit()">
            <option value="">Indicador...</option>
            <option value="abandono" <?php echo ($_GET['indicador'] ?? '') === 'abandono' ? 'selected' : ''; ?>>Abandono Escolar</option>
            <option value="eficiencia" <?php echo ($_GET['indicador'] ?? '') === 'eficiencia' ? 'selected' : ''; ?>>Eficiencia Terminal</option>
            <option value="cobertura" <?php echo ($_GET['indicador'] ?? '') === 'cobertura' ? 'selected' : ''; ?>>Cobertura</option>
            <option value="alumno_maestro" <?php echo ($_GET['indicador'] ?? '') === 'alumno_maestro' ? 'selected' : ''; ?>>Relación Alumno/Maestro</option>
        </select>
    </div>
</form>

<div class="card">
    <h2><i class="fa-solid fa-chart-line"></i> <?php echo $indicador_nombre; ?></h2>
    
    <div id="vista-general">
        <div class="result-display">
            <div class="big-number"><?php echo number_format($municipios_mock[0]['valor'] ?? 0, 1); ?>%</div>
            <div class="label">Tasa de <?php echo strtolower($indicador_nombre); ?> general</div>
            <div class="description">
                <?php echo $indicador_descripcion; ?>
            </div>
        </div>
    </div>

    <div id="vista-municipio" style="display: none;">
        <div class="table-header">
            <h3><i class="fa-solid fa-list"></i> Resultados por Municipio</h3>
            <button class="btn btn-success btn-sm" onclick="exportarExcel()">
                <i class="fa-solid fa-file-excel"></i> Exportar a Excel
            </button>
        </div>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th style="width: 70px;">Ranking</th>
                        <th>Municipio</th>
                        <th style="width: 100px; text-align: right;">Valor</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($municipios_mock as $m): ?>
                    <tr>
                        <td>
                            <?php
                            $rankClass = $m['ranking'] == 1 ? 'ranking-1' : ($m['ranking'] == 2 ? 'ranking-2' : ($m['ranking'] == 3 ? 'ranking-3' : 'ranking-default'));
                            ?>
                            <span class="ranking-badge <?php echo $rankClass; ?>"><?php echo $m['ranking']; ?></span>
                        </td>
                        <td><?php echo $m['municipio']; ?></td>
                        <td style="text-align: right; font-weight: 600; color: #611232;"><?php echo number_format($m['valor'], 1); ?>%</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="two-col">
    <div class="card">
        <h2><i class="fa-solid fa-chart-simple"></i> Tendencia Histórica - <?php echo $indicador_nombre; ?></h2>
        <div class="chart-placeholder">
            <i class="fa-solid fa-chart-area"></i>
            <span><?php echo $_GET['indicador'] ? 'Cargando datos...' : 'Seleccione un indicador'; ?></span>
        </div>
    </div>
    <div class="card">
        <h2><i class="fa-solid fa-scale-balanced"></i> Comparativa por Estado</h2>
        <div class="chart-placeholder">
            <i class="fa-solid fa-chart-bar"></i>
            <span><?php echo $_GET['indicador'] ? 'Cargando datos...' : 'Seleccione un indicador'; ?></span>
        </div>
    </div>
</div>

</div>

<form id="exportForm" method="post" action="" style="display: none;">
    <input type="hidden" name="csv_data" id="csvData">
</form>

<script>
function exportarExcel() {
    const csv = 'Municipio,Valor,Ranking\n<?php foreach($municipios_mock as $m) { echo $m['municipio'] . "," . $m['valor'] . "," . $m['ranking'] . "\n"; } ?>';
    
    const blob = new Blob([csv], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'indicadores_municipio_<?php echo date('Ymd'); ?>.csv';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    window.URL.revokeObjectURL(url);
}
</script>

</body>
</html>