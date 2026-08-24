<?php
include(__DIR__ . "/../includes/auth.php");

if(!tienePermiso('indicadores')) {
    header("Location: " . $base_url . "main.php?m=inicio");
    exit;
}

$current_sub = 'dashboard';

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

$municipio_seleccionado = $_GET['municipio'] ?? '';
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

.stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 20px; }
.stat-card { background: white; border-radius: 12px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
.stat-card .icon { width: 48px; height: 48px; border-radius: 10px; display: flex; align-items: center; justify-content: center; margin-bottom: 12px; font-size: 1.2rem; }
.stat-card .icon.red { background: #fdeaea; color: #dc3545; }
.stat-card .icon.green { background: #e8f5e9; color: #28a745; }
.stat-card .icon.blue { background: #e3f2fd; color: #1976d2; }
.stat-card .icon.purple { background: #f3e5f5; color: #7b1fa2; }
.stat-card h3 { font-size: 0.7rem; color: #888; text-transform: uppercase; margin-bottom: 6px; font-weight: 600; }
.stat-card .value { font-size: 2rem; font-weight: 700; color: #333; margin-bottom: 4px; }
.stat-card .subtitle { font-size: 0.72rem; color: #999; }

.card { background: white; border-radius: 12px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 16px; }
.card h2 { font-size: 0.9rem; color: #611232; margin-bottom: 16px; padding-bottom: 10px; border-bottom: 2px solid #f0f0f0; display: flex; align-items: center; gap: 8px; font-weight: 600; }
.card h2 i { font-size: 0.8rem; }

.chart-placeholder { width: 100%; height: 250px; background: linear-gradient(135deg, #f5f5f5 25%, #e0e0e0 25%, #e0e0e0 50%, #f5f5f5 50%, #f5f5f5 75%, #e0e0e0 75%); background-size: 20px 20px; border-radius: 8px; display: flex; align-items: center; justify-content: center; color: #aaa; font-size: 0.85rem; flex-direction: column; gap: 10px; }
.chart-placeholder i { font-size: 2rem; }

@media (max-width: 1100px) { .stats-grid { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 768px) { 
    .stats-grid { grid-template-columns: 1fr; }
    .sub-nav { overflow-x: auto; }
    .filters-bar { flex-wrap: wrap; }
    .filters-bar select { width: 140px; }
    .filters-bar .btn-apply { margin-left: 0; width: 100%; justify-content: center; }
}
</style>
</head>
<body>

<nav class="sub-nav">
    <?php if(tienePermiso('indicadores', 'dashboard')): ?>
    <a href="index.php" class="active">
        <i class="fa-solid fa-chart-line"></i> Dashboard
    </a>
    <?php endif; ?>
    <?php if(tienePermiso('indicadores', 'explorador')): ?>
    <a href="explorador.php">
        <i class="fa-solid fa-magnifying-glass-chart"></i> Explorador
    </a>
    <?php endif; ?>
    <?php if(tienePermiso('indicadores', 'indicadores_sep')): ?>
    <a href="indicadores_sep.php">
        <i class="fa-solid fa-chart-simple"></i> Indicadores SEP
    </a>
    <?php endif; ?>
    <?php if(tienePermiso('indicadores', 'constructor_sep')): ?>
    <a href="constructor_sep.php">
        <i class="fa-solid fa-wand-magic-sparkles"></i> Constructor SEP
    </a>
    <?php endif; ?>
    <?php if(tienePermiso('indicadores', 'historial')): ?>
    <a href="historial.php">
        <i class="fa-solid fa-clock-rotate-left"></i> Historial
    </a>
    <?php endif; ?>
</nav>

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
            <option value="<?php echo $c['id']; ?>" <?php echo $ciclo_seleccionado == $c['id'] ? 'selected' : ''; ?>><?php echo $c['nombre']; ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-group">
        <label><i class="fa-solid fa-clock"></i></label>
        <select name="periodo" onchange="this.form.submit()">
            <option value="">Periodo...</option>
            <?php foreach($periodos as $p): ?>
            <option value="<?php echo $p['id']; ?>" <?php echo $periodo_seleccionado == $p['id'] ? 'selected' : ''; ?>><?php echo $p['nombre']; ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-group">
        <label><i class="fa-solid fa-map-marker-alt"></i></label>
        <select name="municipio" onchange="this.form.submit()">
            <option value="">Municipio...</option>
            <?php foreach($municipios as $m): ?>
            <option value="<?php echo $m; ?>" <?php echo $municipio_seleccionado == $m ? 'selected' : ''; ?>><?php echo $m; ?></option>
            <?php endforeach; ?>
        </select>
    </div>
</form>

<div class="stats-grid">
    <div class="stat-card">
        <div class="icon red"><i class="fa-solid fa-person-running"></i></div>
        <h3>Abandono Escolar</h3>
        <div class="value">2.3%</div>
        <div class="subtitle">Nivel primaria</div>
    </div>
    <div class="stat-card">
        <div class="icon green"><i class="fa-solid fa-graduation-cap"></i></div>
        <h3>Eficiencia Terminal</h3>
        <div class="value">92.5%</div>
        <div class="subtitle">Nivel secundaria</div>
    </div>
    <div class="stat-card">
        <div class="icon blue"><i class="fa-solid fa-school"></i></div>
        <h3>Cobertura</h3>
        <div class="value">96.8%</div>
        <div class="subtitle">Nivel preescolar</div>
    </div>
    <div class="stat-card">
        <div class="icon purple"><i class="fa-solid fa-chalkboard-user"></i></div>
        <h3>Relación Alumno/Maestro</h3>
        <div class="value">18:1</div>
        <div class="subtitle">Promedio estatal</div>
    </div>
</div>

<div class="card">
    <h2><i class="fa-solid fa-chart-bar"></i> Resumen por Nivel Educativo</h2>
    <div class="chart-placeholder">
        <i class="fa-solid fa-chart-simple"></i>
        <span>Gráfica de indicadores por nivel educativo</span>
    </div>
</div>

</div>

</body>
</html>