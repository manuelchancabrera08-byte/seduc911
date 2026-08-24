<?php
include(__DIR__ . "/../includes/auth.php");

$check_col = $db->query("SHOW COLUMNS FROM indicadores_sep_variables LIKE 'filas_filtro'");
if($check_col->num_rows === 0) {
    $db->query("ALTER TABLE indicadores_sep_variables ADD COLUMN filas_filtro TEXT NULL");
}

if (!tienePermiso('indicadores', 'constructor_sep')) {
    header("Location: " . $base_url . "main.php?m=inicio");
    exit;
}

$permisos_user = isset($_SESSION['permisos']['indicadores']) ? $_SESSION['permisos']['indicadores'] : [];
if (!in_array('constructor_sep', $permisos_user) && !$es_admin) {
    echo '<div class="card"><h2>Acceso denegado</h2><p>No tienes permiso para acceder al Constructor SEP.</p></div>';
    return;
}

$db = $db;
$base_url_local = $base_url ?? '/';

$indicador_id = intval($_GET['indicador'] ?? 0);

$reportes = $db->query("SELECT id, nombre FROM reportes ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC);
$indicadores = $db->query("SELECT id, nombre, descripcion FROM indicadores_sep ORDER BY id")->fetch_all(MYSQLI_ASSOC);

$filas_indicador = [];
$variables_fila = [];
if ($indicador_id) {
    $stmtFilas = $db->prepare("SELECT id, nombre_fila, orden, formula, formato, unidad FROM indicadores_sep_filas WHERE indicador_id = ? ORDER BY orden ASC");
    $stmtFilas->bind_param("i", $indicador_id);
    $stmtFilas->execute();
    $filasResult = $stmtFilas->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtFilas->close();
    
    foreach ($filasResult as $f) {
        $filas_indicador[] = $f;
        
        $stmtVars = $db->prepare("SELECT id, alias_variable, reporte_id, columna_nombre, tipo_agregacion, ciclo_offset, etiqueta, orden, filas_filtro FROM indicadores_sep_variables WHERE fila_id = ? ORDER BY orden ASC");
        $stmtVars->bind_param("i", $f['id']);
        $stmtVars->execute();
        $varsResult = $stmtVars->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtVars->close();
        $variables_fila[$f['id']] = $varsResult;
    }
}

$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['accion'])) {
        
        if ($_POST['accion'] === 'crear_indicador') {
            $nombre = trim($_POST['nombre'] ?? '');
            $descripcion = trim($_POST['descripcion'] ?? '');
            
            if (empty($nombre)) {
                $mensaje = "El nombre del indicador es obligatorio.";
                $tipo_mensaje = 'error';
            } else {
                $stmt = $db->prepare("INSERT INTO indicadores_sep (nombre, descripcion) VALUES (?, ?)");
                $stmt->bind_param("ss", $nombre, $descripcion);
                $stmt->execute();
                $nuevo_id = $db->insert_id;
                $stmt->close();
                
                header("Location: constructor_sep.php?indicador=$nuevo_id");
                exit;
            }
        }
        
        elseif ($_POST['accion'] === 'guardar_fila') {
            $indicador_id_post = intval($_POST['indicador_id'] ?? 0);
            $nombre_fila = trim($_POST['nombre_fila'] ?? '');
            $reporte_id = intval($_POST['reporte_id'] ?? 0);
            $formula = trim($_POST['formula'] ?? '');
            $formato = $_POST['formato'] ?? 'porcentaje';
            $unidad = trim($_POST['unidad'] ?? '');
            
            $errores_vars = [];
            
            $alias_disponibles = [];
            $var_num = intval($_POST['var_count'] ?? 0);
            for ($i = 1; $i <= $var_num; $i++) {
                $alias = strtoupper(trim($_POST["var_alias_$i"] ?? ''));
                if (!empty($alias)) {
                    if (in_array($alias, $alias_disponibles)) {
                        $errores_vars[] = "El alias '$alias' está duplicado.";
                    }
                    $alias_disponibles[] = $alias;
                }
            }
            
            if (empty($nombre_fila)) {
                $errores_vars[] = "El nombre de la fila es obligatorio.";
            }
            
            if (empty($formula)) {
                $errores_vars[] = "La fórmula es obligatoria.";
            } else {
                if (!preg_match('/^[A-Z\s\d\+\-\*\/\(\)\.]+$/i', $formula)) {
                    $errores_vars[] = "La fórmula contiene caracteres inválidos. Solo usar: A-Z, 0-9, +, -, *, /, (, ), espacios.";
                } else {
                    preg_match_all('/[A-Z]/', $formula, $matches);
                    $aliases_formula = array_unique(array_map('strtoupper', $matches[0]));
                    foreach ($aliases_formula as $alias) {
                        if (!in_array($alias, $alias_disponibles)) {
                            $errores_vars[] = "La fórmula usa la variable '$alias', pero no fue configurada.";
                        }
                    }
                }
            }
            
            if (count($errores_vars) > 0) {
                $mensaje = implode(' ', $errores_vars);
                $tipo_mensaje = 'error';
            } else {
                $edit_fila_id = intval($_POST['fila_id'] ?? 0);

                if($edit_fila_id > 0) {
                    $stmt = $db->prepare("UPDATE indicadores_sep_filas SET nombre_fila=?, reporte_id=?, formula=?, formato=?, unidad=? WHERE id=?");
                    $stmt->bind_param("sisssi", $nombre_fila, $reporte_id, $formula, $formato, $unidad, $edit_fila_id);
                    $stmt->execute();
                    $stmt->close();
                    $fila_id = $edit_fila_id;
                    $db->query("DELETE FROM indicadores_sep_variables WHERE fila_id = $fila_id");
                } else {
                    $stmtOrden = $db->query("SELECT COALESCE(MAX(orden), 0) + 1 as next_orden FROM indicadores_sep_filas WHERE indicador_id = $indicador_id_post");
                    $next_orden = $stmtOrden->fetch_assoc()['next_orden'];

                    $stmt = $db->prepare("INSERT INTO indicadores_sep_filas (indicador_id, nombre_fila, orden, formula, formato, unidad) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("isisss", $indicador_id_post, $nombre_fila, $next_orden, $formula, $formato, $unidad);
                    $stmt->execute();
                    $fila_id = $db->insert_id;
                    $stmt->close();
                }

                for ($i = 1; $i <= $var_num; $i++) {
                    $alias = strtoupper(trim($_POST["var_alias_$i"] ?? ''));
                    $col_nombre = trim($_POST["var_columna_$i"] ?? '');
                    $agregacion = $_POST["var_agregacion_$i"] ?? 'SUM';
                    $ciclo_offset = intval($_POST["var_ciclo_$i"] ?? 0);
                    $etiqueta = trim($_POST["var_etiqueta_$i"] ?? '');

                    $filas_sel = $_POST["var_filas_$i"] ?? [];
                    if(!is_array($filas_sel)) $filas_sel = [];
                    $filas_filtro = json_encode(array_values($filas_sel));
                    if($filas_filtro === '[]' || empty($filas_sel)) $filas_filtro = null;

                    if (!empty($alias) && !empty($col_nombre)) {
                        $stmtV = $db->prepare("INSERT INTO indicadores_sep_variables (fila_id, alias_variable, reporte_id, columna_nombre, tipo_agregacion, ciclo_offset, etiqueta, orden, filas_filtro) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmtV->bind_param("isisssiss", $fila_id, $alias, $reporte_id, $col_nombre, $agregacion, $ciclo_offset, $etiqueta, $i, $filas_filtro);
                        $stmtV->execute();
                        $stmtV->close();
                    }
                }

                header("Location: constructor_sep.php?indicador=$indicador_id_post&mensaje=Fila+guardada+correctamente");
                exit;
            }
        }
        
        elseif ($_POST['accion'] === 'eliminar_fila') {
            $fila_id = intval($_POST['fila_id'] ?? 0);
            if ($fila_id > 0) {
                $fila_info = $db->query("SELECT indicador_id FROM indicadores_sep_filas WHERE id = $fila_id")->fetch_assoc();
                $db->query("DELETE FROM indicadores_sep_filas WHERE id = $fila_id");
                header("Location: constructor_sep.php?indicador=" . $fila_info['indicador_id']);
                exit;
            }
        }

        elseif ($_POST['accion'] === 'eliminar_indicador') {
            $ind_id = intval($_POST['indicador_id'] ?? 0);
            if ($ind_id > 0) {
                $db->query("DELETE FROM indicadores_sep_filas WHERE indicador_id = $ind_id");
                $db->query("DELETE FROM indicadores_sep WHERE id = $ind_id");
                header("Location: constructor_sep.php?mensaje=Indicador+eliminado");
                exit;
            }
        }
    }
}

if (isset($_GET['mensaje'])) {
    $mensaje = htmlspecialchars($_GET['mensaje']);
    $tipo_mensaje = 'success';
}

$columnasPorReporte = [];
$filasPorReporte = [];
foreach ($reportes as $r) {
    $cols = $db->query("SELECT nombre_columna FROM reporte_columnas WHERE reporte_id = " . $r['id'] . " ORDER BY orden ASC")->fetch_all(MYSQLI_ASSOC);
    $columnasPorReporte[$r['id']] = array_column($cols, 'nombre_columna');

    $filas = [];
    $stmt_bloques = $db->prepare("SELECT rb.id, rb.alias_bloque, rb.orden, c.nombre AS cuest_nombre FROM reporte_bloques rb LEFT JOIN cuestionarios c ON rb.cuestionario_id = c.id WHERE rb.reporte_id = ? ORDER BY rb.orden ASC");
    $stmt_bloques->bind_param("i", $r['id']);
    $stmt_bloques->execute();
    $bloques_res = $stmt_bloques->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_bloques->close();
    foreach($bloques_res as $b) {
        $alias_b = trim($b['alias_bloque'] ?? '');
        $cuest = trim($b['cuest_nombre'] ?? '');
        $label = $alias_b !== '' ? $alias_b : ($cuest !== '' ? $cuest : 'Bloque ' . $b['orden']);
        $filas[] = ['tipo' => 'BLOQUE', 'valor' => $label, 'id' => $b['id']];
    }
    $filasPorReporte[$r['id']] = $filas;
}

$fila_seleccionada = intval($_GET['fila'] ?? 0);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Constructor SEP - Indicadores</title>
<link rel="stylesheet" href="<?php echo $base_url_local; ?>assets/css/estilos.css">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f6f9; color: #333; min-height: 100vh; }

.sub-nav { background: white; border-bottom: 1px solid #e0e0e0; padding: 0 20px; display: flex; gap: 0; }
.sub-nav a { padding: 14px 20px; color: #666; text-decoration: none; font-size: 0.85rem; font-weight: 500; border-bottom: 2px solid transparent; display: flex; align-items: center; gap: 8px; transition: all 0.2s; }
.sub-nav a:hover { color: #611232; background: #fafafa; }
.sub-nav a.active { color: #611232; border-bottom-color: #611232; background: #f0f0f2; }

.page-content { padding: 20px; max-width: 100%; margin: 0 auto; }

.card { background: white; border-radius: 12px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 16px; }
.card h2 { font-size: 1.15rem; color: #611232; margin: 0 0 16px; padding: 0; background: none; border-bottom: none; font-weight: 700; display: flex; align-items: center; gap: 8px; }
.card h3 { font-size: 0.85rem; color: #555; margin-bottom: 12px; font-weight: 600; }

.form-group { margin-bottom: 16px; }
.form-group label { display: block; font-size: 0.75rem; color: #666; margin-bottom: 6px; font-weight: 500; }
.form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 0.85rem; font-family: inherit; }
.form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: #611232; }
.form-group textarea { resize: vertical; min-height: 42px !important; height: 42px; }
.form-group small { font-size: 0.7rem; color: #888; margin-top: 4px; display: block; }
.form-horizontal { display: flex; gap: 12px; align-items: flex-end; flex-wrap: wrap; }
.form-horizontal .form-group { margin-bottom: 0; flex: 1 1 0; min-width: 0; }
.form-horizontal .form-group-button { flex: 0 0 auto; }
.form-horizontal .fg-nombre { flex: 0 1 200px; }
.formula-btn { background: #fff; border: 1px solid #ced4da; border-radius: 4px; padding: 4px 10px; font-size: 0.75rem; cursor: pointer; color: #495057; font-family: 'Courier New', monospace; }
.formula-btn:hover { background: #fce4ec; border-color: #611232; color: #611232; }
.formula-btn.formula-btn-clear { background: #fff5f5; color: #dc3545; border-color: #f5c6cb; }
.formula-btn.formula-btn-clear:hover { background: #dc3545; color: #fff; border-color: #dc3545; }
.alias-pill { background: #fce4ec; color: #611232; border: 1px solid #f0d4dc; border-radius: 12px; padding: 3px 10px; font-size: 0.72rem; font-weight: 700; cursor: pointer; }
.alias-pill:hover { background: #611232; color: #fff; }

.btn { padding: 10px 20px; border: none; border-radius: 6px; font-size: 0.8rem; font-weight: 500; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; transition: all 0.2s; }
.btn-primary { background: #611232; color: white; }
.btn-primary:hover { background: #4a0f26; }
.btn-secondary { background: #6c757d; color: white; }
.btn-secondary:hover { background: #5a6268; }
.btn-danger { background: #dc3545; color: white; }
.btn-danger:hover { background: #c82333; }
.btn-success { background: #28a745; color: white; }
.btn-success:hover { background: #218838; }
.btn-sm { padding: 6px 12px; font-size: 0.72rem; }
.btn-xs { padding: 4px 8px; font-size: 0.65rem; }

.one-col { display: block; }
.one-col > div { max-width: 100%; }
.three-col { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; }

.var-row { background: #f8f9fa; border: 1px solid #e0e0e0; border-radius: 6px; padding: 12px; margin-bottom: 10px; }
.var-row-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
.var-row-header strong { color: #611232; font-size: 0.8rem; }

.var-row { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 12px; margin-bottom: 10px; }
.var-row-header { display: flex; align-items: flex-end; gap: 10px; flex-wrap: wrap; }
.var-row-alias { display: flex; align-items: center; justify-content: center; min-width: 50px; }
.alias-chip { display: inline-flex; align-items: center; justify-content: center; background: #fce4ec; color: #611232; font-weight: 700; font-size: 0.95rem; padding: 8px 14px; border-radius: 6px; min-width: 36px; }
.var-row-main { display: flex; gap: 10px; flex: 1; flex-wrap: wrap; align-items: flex-end; }
.var-field { display: flex; flex-direction: column; flex: 1; min-width: 140px; }
.var-field label { font-size: 0.7rem; color: #666; font-weight: 600; margin-bottom: 3px; text-transform: uppercase; letter-spacing: 0.3px; }
.var-field select, .var-field input { padding: 7px 9px; font-size: 0.8rem; border: 1px solid #ced4da; border-radius: 4px; box-sizing: border-box; width: 100%; }
.var-row-actions { display: flex; gap: 4px; }
.btn-icon { background: #fff; border: 1px solid #ced4da; border-radius: 4px; width: 34px; height: 34px; cursor: pointer; color: #495057; display:flex; align-items:center; justify-content:center; }
.btn-icon:hover { background: #fce4ec; color: #611232; border-color: #611232; }
.btn-icon.btn-danger:hover { background: #dc3545; color: #fff; border-color: #dc3545; }
.fila-check input { margin: 0; cursor: pointer; }
.fila-check:hover { background: #fce4ec !important; border-color: #611232 !important; }
.var-table .alias-chip { display: inline-block; background: #fce4ec; color: #611232; font-weight: 700; font-size: 0.8rem; padding: 4px 10px; border-radius: 4px; min-width: 30px; text-align: center; }

.fila-card { background: #fff; border: 1px solid #e0e0e0; border-radius: 8px; padding: 15px; margin-bottom: 15px; }
.fila-card h4 { color: #611232; font-size: 0.9rem; margin-bottom: 8px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.fila-card h4 .badge { padding: 2px 8px; border-radius: 10px; font-size: 0.7rem; font-weight: normal; }
.fila-card h4 .badge-green { background: #28a745; color: white; }
.fila-card h4 .badge-yellow { background: #ffc107; color: #333; }

.var-summary { display: flex; gap: 8px; flex-wrap: wrap; margin: 8px 0; }
.var-chip { background: #fce4ec; color: #611232; padding: 4px 10px; border-radius: 12px; font-size: 0.7rem; font-weight: 600; }

.table-container { overflow-x: auto; }
.table-indicadores table thead { background: #611232; }
.table-indicadores table th { background: #611232 !important; color: white !important; }
.table-indicadores table td.td-num { text-align: center; width: 60px; }
.table-indicadores table th.th-num { text-align: center; width: 60px; }
.table-indicadores table td.td-acc { text-align: center; width: 180px; white-space: nowrap; }
.table-indicadores table th.th-acc { text-align: center; width: 180px; }
table { width: 100%; border-collapse: collapse; font-size: 0.82rem; }
table thead { background: #611232; color: white; }
table th { padding: 10px 12px; text-align: left; font-weight: 600; font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.4px; color: white; background: #611232; }
table td { padding: 10px 12px; border-bottom: 1px solid #f0f0f0; }
th { background: #611232; color: white; padding: 10px 12px; text-align: left; font-weight: 600; font-size: 0.7rem; text-transform: uppercase; }
td { padding: 10px 12px; border-bottom: 1px solid #eee; }
tr:hover td { background: #fafafa; }

.msg-box { padding: 12px 15px; border-radius: 6px; margin-bottom: 15px; font-size: 0.85rem; }
.msg-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
.msg-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }

.help-text { font-size: 0.7rem; color: #888; margin-top: 4px; }

@media (max-width: 768px) { .sub-nav { overflow-x: auto; flex-wrap: nowrap; } }
</style>
</head>
<body>

<nav class="sub-nav">
    <a href="index.php"><i class="fa-solid fa-chart-line"></i> Dashboard</a>
    <a href="explorador.php"><i class="fa-solid fa-magnifying-glass-chart"></i> Explorador</a>
    <a href="indicadores_sep.php"><i class="fa-solid fa-chart-simple"></i> Indicadores SEP</a>
    <a href="constructor_sep.php" class="active"><i class="fa-solid fa-wand-magic-sparkles"></i> Constructor SEP</a>
    <a href="historial.php"><i class="fa-solid fa-clock-rotate-left"></i> Historial</a>
</nav>

<div class="page-content">

<?php if ($mensaje): ?>
<div class="msg-box <?php echo $tipo_mensaje === 'error' ? 'msg-error' : 'msg-success'; ?>"><?php echo $mensaje; ?></div>
<?php endif; ?>

<div class="one-col">

<h2 style="font-size:1.15rem; color:#611232; margin:20px 0 12px; font-weight:700; display:flex; align-items:center; gap:8px;"><i class="fa-solid fa-plus"></i> Crear Nuevo Indicador</h2>
<form method="post" class="form-horizontal card" style="padding:16px;">
<input type="hidden" name="accion" value="crear_indicador">
<div class="form-group fg-nombre">
<label>Nombre del Indicador</label>
<input type="text" name="nombre" placeholder="Ej: Absorción" required>
</div>
<div class="form-group fg-descripcion">
<label>Descripción</label>
<textarea name="descripcion" placeholder="Describe qué mide este indicador..."></textarea>
</div>
<div class="form-group form-group-button">
<label>&nbsp;</label>
<button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Crear Indicador</button>
</div>
</form>

<?php if (!empty($indicadores)): ?>
<h2 style="font-size:1.15rem; color:#611232; margin:20px 0 12px; font-weight:700; display:flex; align-items:center; gap:8px;"><i class="fa-solid fa-list"></i> Indicadores Existentes</h2>
<div class="card table-indicadores" style="padding:0; overflow:hidden;">
<div class="table-container">
<table>
<thead>
<tr><th>Nombre</th><th>Descripción</th><th class="th-num">Filas</th><th class="th-acc">Acciones</th></tr>
</thead>
<tbody>
<?php foreach ($indicadores as $ind):
$count_filas = $db->query("SELECT COUNT(*) as c FROM indicadores_sep_filas WHERE indicador_id = " . $ind['id'])->fetch_assoc()['c'];
?>
<tr>
<td><?php echo htmlspecialchars($ind['nombre']); ?></td>
<td><?php echo htmlspecialchars($ind['descripcion'] ?? ''); ?></td>
<td class="td-num"><?php echo $count_filas; ?></td>
<td class="td-acc">
<a href="constructor_sep.php?indicador=<?php echo $ind['id']; ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-pen"></i> Editar</a>
<form method="post" style="display:inline;" onsubmit="return confirm('¿Eliminar este indicador y todas sus filas?');">
<input type="hidden" name="accion" value="eliminar_indicador">
<input type="hidden" name="indicador_id" value="<?php echo $ind['id']; ?>">
<button type="submit" class="btn btn-sm btn-danger"><i class="fa-solid fa-trash"></i> Eliminar</button>
</form>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>
<?php endif; ?>

<?php if ($indicador_id): ?>

<?php
$ind_info = $db->query("SELECT * FROM indicadores_sep WHERE id = $indicador_id")->fetch_assoc();
?>
<div class="card">
<h2><i class="fa-solid fa-edit"></i> Configurar: <?php echo htmlspecialchars($ind_info['nombre']); ?></h2>
<p style="color:#666; font-size:0.8rem; margin-bottom:15px;"><?php echo htmlspecialchars($ind_info['descripcion'] ?? ''); ?></p>

<h3 style="font-size:0.85rem; color:#555; margin:15px 0 10px;">Agregar nueva fila</h3>

<form method="post" id="formFila">
<input type="hidden" name="accion" value="guardar_fila">
<input type="hidden" name="indicador_id" value="<?php echo $indicador_id; ?>">
<input type="hidden" name="var_count" id="varCount" value="0">

<div class="form-group">
<label>Nombre de la fila</label>
<input type="text" name="nombre_fila" id="nombreFila" placeholder="Ej: Absorción secundaria" required>
</div>

<div class="form-group">
<label>Concentrado fuente</label>
<select name="reporte_id" id="reporteIdSelect" required>
<option value="">-- Seleccionar concentrado --</option>
<?php foreach ($reportes as $r): ?>
<option value="<?php echo $r['id']; ?>"><?php echo htmlspecialchars($r['nombre']); ?></option>
<?php endforeach; ?>
</select>
</div>

<h3 style="font-size:0.85rem; color:#555; margin:20px 0 10px;">Variables de la fórmula</h3>

<div id="variablesContainer">
<p style="font-size:0.8rem; color:#888; padding:10px; background:#f8f9fa; border-radius:6px; border:1px dashed #ccc;">
<i class="fa-solid fa-info-circle"></i> Selecciona un concentrado arriba, luego haz clic en "<strong>+ Agregar variable</strong>" para añadir variables A, B, C...
</p>
</div>

<button type="button" id="btnAgregarVariable" class="btn btn-secondary btn-sm">
<i class="fa-solid fa-plus"></i> Agregar variable
</button>

<h3 style="font-size:0.85rem; color:#555; margin:20px 0 10px;">Fórmula</h3>

<div class="form-group">
<label>Fórmula</label>
<div class="formula-builder">
    <input type="text" name="formula" id="formulaInput" value="(B / A) * 100" placeholder="Ej: (B / A) * 100" required autocomplete="off" style="font-family:'Courier New',monospace; font-size:0.95rem; font-weight:600; letter-spacing:0.5px;">
    <div id="formulaValidation" style="margin-top:6px; font-size:0.75rem; padding:6px 8px; border-radius:4px;"></div>
</div>
<div class="formula-toolbar" style="display:flex; flex-wrap:wrap; gap:4px; margin-top:6px; align-items:center;">
    <span style="font-size:0.7rem; color:#666; margin-right:4px;">Variables:</span>
    <div id="formulaAliases" style="display:flex; gap:4px; flex-wrap:wrap;"></div>
    <span style="border-left:1px solid #ddd; margin:0 6px; height:20px;"></span>
    <button type="button" class="formula-btn" data-insert="(">(</button>
    <button type="button" class="formula-btn" data-insert=")">)</button>
    <button type="button" class="formula-btn" data-insert=" + ">+</button>
    <button type="button" class="formula-btn" data-insert=" - ">-</button>
    <button type="button" class="formula-btn" data-insert=" * ">×</button>
    <button type="button" class="formula-btn" data-insert=" / ">÷</button>
    <span style="border-left:1px solid #ddd; margin:0 6px; height:20px;"></span>
    <button type="button" class="formula-btn" data-insert="SUM(">SUM( )</button>
    <button type="button" class="formula-btn" data-insert="AVG(">AVG( )</button>
    <button type="button" class="formula-btn" data-insert="MAX(">MAX( )</button>
    <button type="button" class="formula-btn" data-insert="MIN(">MIN( )</button>
    <button type="button" class="formula-btn" data-insert="IF(cond, si, no)">IF( )</button>
    <span style="border-left:1px solid #ddd; margin:0 6px; height:20px;"></span>
    <button type="button" class="formula-btn formula-btn-clear" data-clear="1">Limpiar</button>
</div>
<small style="display:block; margin-top:6px; color:#666;">Click en los botones para insertar en la posición del cursor. Operadores válidos: + - * / ( ). Funciones: SUM, AVG, MAX, MIN, IF.</small>
</div>

<div class="three-col">
<div class="form-group">
<label>Formato</label>
<select name="formato">
<option value="porcentaje">Porcentaje</option>
<option value="numero">Número</option>
<option value="decimal">Decimal</option>
</select>
</div>
<div class="form-group">
<label>Unidad</label>
<input type="text" name="unidad" placeholder="Ej: %">
</div>
<div class="form-group">
<label>&nbsp;</label>
<button type="submit" class="btn btn-primary" style="width:100%;">
<i class="fa-solid fa-save"></i> Guardar Fila
</button>
</div>
</div>
</form>

</div>

<?php if (!empty($filas_indicador)): ?>
<div class="card">
<h2><i class="fa-solid fa-list"></i> Filas configuradas</h2>
<?php foreach ($filas_indicador as $fila): ?>
<?php $vars = $variables_fila[$fila['id']] ?? []; ?>
<?php
$fila_data = [
    'id' => $fila['id'],
    'nombre_fila' => $fila['nombre_fila'],
    'reporte_id' => $vars[0]['reporte_id'] ?? null,
    'formula' => $fila['formula'],
    'formato' => $fila['formato'],
    'unidad' => $fila['unidad'],
    'vars' => []
];
foreach($vars as $v) {
    $fila_data['vars'][] = [
        'alias' => $v['alias_variable'],
        'columna' => $v['columna_nombre'],
        'agregacion' => $v['tipo_agregacion'],
        'ciclo' => $v['ciclo_offset'],
        'etiqueta' => $v['etiqueta'],
        'filas_filtro' => $v['filas_filtro']
    ];
}
?>
<div class="fila-card" data-fila-id="<?php echo $fila['id']; ?>">
<h4>
<span style="background:#611232; color:white; padding:2px 8px; border-radius:10px; font-size:0.7rem;"><?php echo $fila['orden']; ?></span>
<?php echo htmlspecialchars($fila['nombre_fila']); ?>
<?php if (!empty($fila['formula'])): ?>
<span class="badge badge-green"><i class="fa-solid fa-check"></i> Fórmula</span>
<?php else: ?>
<span class="badge badge-yellow"><i class="fa-solid fa-exclamation"></i> Sin fórmula</span>
<?php endif; ?>
</h4>

<?php if (!empty($vars)): ?>
<div class="var-summary">
<?php foreach ($vars as $v): ?>
<span class="var-chip"><?php echo $v['alias_variable']; ?>: <?php echo htmlspecialchars($v['columna_nombre']); ?></span>
<?php endforeach; ?>
</div>
<div style="font-size:0.75rem; color:#666; margin:5px 0;">
<strong>Fórmula:</strong> <code><?php echo htmlspecialchars($fila['formula']); ?></code>
</div>
<?php endif; ?>

<div style="margin-top:10px; display:flex; gap:10px;">
<button type="button" class="btn btn-sm btn-primary" onclick="cargarFilaEdicion(filasData[<?php echo $fila['id']; ?>])">
<i class="fa-solid fa-pen"></i> Editar
</button>
<form method="post" style="display:inline;">
<input type="hidden" name="accion" value="eliminar_fila">
<input type="hidden" name="fila_id" value="<?php echo $fila['id']; ?>">
<button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('¿Eliminar esta fila y todas sus variables?')">
<i class="fa-solid fa-trash"></i> Eliminar
</button>
</form>
</div>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php endif; ?>
</div>


<script>
var columnasPorReporte = <?php echo json_encode($columnasPorReporte); ?>;
var filasPorReporte = <?php echo json_encode($filasPorReporte); ?>;

var varCount = 0;
var siguienteAlias = 'A';
var editandoFilaId = null;

<?php
$datos_filas = [];
foreach ($filas_indicador as $fila) {
    $vars = $variables_fila[$fila['id']] ?? [];
    $vars_arr = [];
    foreach ($vars as $v) {
        $vars_arr[] = [
            'alias' => $v['alias_variable'],
            'columna' => $v['columna_nombre'],
            'agregacion' => $v['tipo_agregacion'],
            'ciclo' => (int)$v['ciclo_offset'],
            'etiqueta' => $v['etiqueta'],
            'filas_filtro' => $v['filas_filtro']
        ];
    }
    $datos_filas[$fila['id']] = [
        'id' => $fila['id'],
        'nombre_fila' => $fila['nombre_fila'],
        'reporte_id' => $vars[0]['reporte_id'] ?? null,
        'formula' => $fila['formula'],
        'formato' => $fila['formato'],
        'unidad' => $fila['unidad'],
        'vars' => $vars_arr
    ];
}
?>
var filasData = <?php echo json_encode($datos_filas); ?>;

function cargarFilaEdicion(data) {
    if(!data) return;
    editandoFilaId = data.id;

    document.getElementById('nombreFila').value = data.nombre_fila || '';
    var selRep = document.getElementById('reporteIdSelect');
    if(selRep && data.reporte_id) {
        selRep.value = data.reporte_id;
        selRep.dispatchEvent(new Event('change'));
    }
    var formFila = document.getElementById('formFila');
    if(formFila) {
        var editInput = formFila.querySelector('input[name="accion"]');
        if(editInput) editInput.value = 'guardar_fila';
        var idInput = formFila.querySelector('input[name="fila_id"]');
        if(!idInput) {
            idInput = document.createElement('input');
            idInput.type = 'hidden';
            idInput.name = 'fila_id';
            formFila.appendChild(idInput);
        }
        idInput.value = data.id;
    }

    var container = document.getElementById('variablesContainer');
    if(container) container.innerHTML = '';
    varCount = 0;
    if(typeof filterState !== 'undefined') {
        Object.keys(filterState).forEach(k => delete filterState[k]);
    }
    document.getElementById('varCount').value = (data.vars || []).length;

    (data.vars || []).forEach(function(v) {
        agregarVariable();
        var num = varCount;
        var row = document.getElementById('var-row-' + num);
        if(!row) return;
        var aliasInput = row.querySelector('.alias-input');
        if(aliasInput) aliasInput.value = v.alias;
        var aliasChip = row.querySelector('.alias-chip');
        if(aliasChip) aliasChip.textContent = v.alias;
        var colSel = row.querySelector('select[name="var_columna_' + num + '"]');
        if(colSel) colSel.value = v.columna;
        var agSel = row.querySelector('select[name="var_agregacion_' + num + '"]');
        if(agSel) agSel.value = v.agregacion;
        var ciSel = row.querySelector('select[name="var_ciclo_' + num + '"]');
        if(ciSel) ciSel.value = v.ciclo;
        var etInp = row.querySelector('input[name="var_etiqueta_' + num + '"]');
        if(etInp) etInp.value = v.etiqueta || '';
        if(v.filas_filtro) {
            try {
                var ffs = JSON.parse(v.filas_filtro);
                if(Array.isArray(ffs)) {
                    ffs.forEach(function(ff) {
                        var cb = row.querySelector('input.fila-tick-cb[data-val="' + ff.replace(/"/g,'\\"') + '"]');
                        if(cb && !cb.checked) { cb.checked = true; cb.dispatchEvent(new Event('change')); }
                    });
                }
            } catch(e) {}
        }
    });

    var formulaInput = document.getElementById('formulaInput');
    if(formulaInput) {
        formulaInput.value = data.formula || '';
        if(typeof validateFormula === 'function') validateFormula();
    }
    var formatoSel = formFila ? formFila.querySelector('select[name="formato"]') : null;
    if(formatoSel) formatoSel.value = data.formato || 'porcentaje';
    var unidadInp = formFila ? formFila.querySelector('input[name="unidad"]') : null;
    if(unidadInp) unidadInp.value = data.unidad || '';

    if(typeof initFormulaBuilder === 'function') initFormulaBuilder();

    document.getElementById('nombreFila').scrollIntoView({behavior: 'smooth', block: 'center'});
    var btnGuardar = document.querySelector('button[name="accion"][value="guardar_fila"], button[type="submit"]:not([name])');
    if(btnGuardar) {
        var btnText = btnGuardar.textContent;
        if(btnGuardar.tagName === 'BUTTON' && btnText.indexOf('Guardar') !== -1) {
            btnGuardar.textContent = btnText.replace('Guardar', 'Actualizar');
        }
    }
}

document.addEventListener('DOMContentLoaded', function() {
    var btn = document.getElementById('btnAgregarVariable');
    if(btn) btn.addEventListener('click', function() { agregarVariable(); });
});

function initFormulaBuilder() {
    var input = document.getElementById('formulaInput');
    if(!input) return;
    var aliases = [];
    document.querySelectorAll('.alias-input').forEach(function(el) {
        if(el.value && aliases.indexOf(el.value) === -1) aliases.push(el.value);
    });
    var cont = document.getElementById('formulaAliases');
    cont.innerHTML = '';
    if(aliases.length === 0) {
        cont.innerHTML = '<span style="font-size:0.72rem; color:#999;">Agrega variables primero</span>';
    } else {
        aliases.sort();
        aliases.forEach(function(a) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'alias-pill';
            btn.textContent = a;
            btn.dataset.insert = a;
            btn.title = 'Insertar ' + a;
            cont.appendChild(btn);
        });
    }
    validateFormula();
}

function insertAtCursor(input, text) {
    var start = input.selectionStart || 0;
    var end = input.selectionEnd || 0;
    var before = input.value.substring(0, start);
    var after = input.value.substring(end);
    input.value = before + text + after;
    var newPos = start + text.length;
    input.setSelectionRange(newPos, newPos);
    input.focus();
    validateFormula();
}

function validateFormula() {
    var input = document.getElementById('formulaInput');
    var val = input.value.trim();
    var box = document.getElementById('formulaValidation');
    if(!val) {
        box.innerHTML = '';
        box.style.background = '';
        return;
    }
    var aliases = [];
    document.querySelectorAll('.alias-input').forEach(function(el) {
        if(el.value) aliases.push(el.value);
    });
    var used = val.match(/[A-Z]/g) || [];
    var unknown = [];
    var i;
    for(i = 0; i < used.length; i++) {
        if(aliases.indexOf(used[i]) === -1 && unknown.indexOf(used[i]) === -1) {
            unknown.push(used[i]);
        }
    }
    var parensOpen = (val.match(/\(/g) || []).length;
    var parensClose = (val.match(/\)/g) || []).length;
    var chars = val.replace(/[A-Z0-9+\-*/().,\s]/g, '');
    var issues = [];
    if(unknown.length > 0) issues.push('Alias desconocido(s): ' + unknown.join(', '));
    if(parensOpen !== parensClose) issues.push('Paréntesis desbalanceados (' + parensOpen + ' abiertos, ' + parensClose + ' cerrados)');
    if(chars.length > 0) issues.push('Carácter(es) no válido(s): ' + chars);

    if(issues.length === 0) {
        box.style.background = '#e8f5e9';
        box.style.color = '#2e7d32';
        box.innerHTML = '✓ Fórmula válida';
    } else {
        box.style.background = '#ffebee';
        box.style.color = '#c62828';
        box.innerHTML = '✗ ' + issues.join('. ');
    }
}

document.addEventListener('click', function(e) {
    var btn = e.target.closest('.formula-btn');
    if(btn) {
        e.preventDefault();
        var input = document.getElementById('formulaInput');
        if(btn.dataset.clear === '1') {
            input.value = '';
            validateFormula();
            input.focus();
        } else if(btn.dataset.insert) {
            insertAtCursor(input, btn.dataset.insert);
        }
    }
    var pill = e.target.closest('.alias-pill');
    if(pill && pill.dataset.insert) {
        e.preventDefault();
        insertAtCursor(document.getElementById('formulaInput'), ' ' + pill.dataset.insert + ' ');
    }
});

document.addEventListener('DOMContentLoaded', function() {
    var fi = document.getElementById('formulaInput');
    if(fi) fi.addEventListener('input', validateFormula);
    initFormulaBuilder();
});

function agregarVariable() {
    var reporteId = parseInt(document.getElementById('reporteIdSelect').value);
    var container = document.getElementById('variablesContainer');
    
    if (!reporteId || reporteId === 0) {
        alert('Primero selecciona un concentrado fuente.');
        document.getElementById('reporteIdSelect').focus();
        return;
    }
    
    var columnas = columnasPorReporte[reporteId];
    
    if (!columnas || columnas.length === 0) {
        alert('Este concentrado no tiene columnas definidas.');
        return;
    }
    
    varCount++;
    document.getElementById('varCount').value = varCount;
    
    var aliasesUsados = [];
    var aliasInputs = document.querySelectorAll('.alias-input');
    for (var i = 0; i < aliasInputs.length; i++) {
        if(aliasInputs[i].value) {
            aliasesUsados.push(aliasInputs[i].value);
        }
    }
    
    var opcionesAlias = [];
    var todosAlias = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
    for (var i = 0; i < todosAlias.length; i++) {
        if (aliasesUsados.indexOf(todosAlias[i]) === -1) {
            opcionesAlias.push(todosAlias[i]);
        }
    }
    
    var aliasDefault = opcionesAlias.length > 0 ? opcionesAlias[0] : '';
    
    var opcionesColumnas = '';
    for (var i = 0; i < columnas.length; i++) {
        opcionesColumnas += '<option value="' + columnas[i] + '">' + columnas[i] + '</option>';
    }

    var filas = filasPorReporte[reporteId] || [];

    var filasInlineHtml = '<div class="filas-inline" id="filas-container-' + varCount + '" style="display:none; margin-top:8px; padding:8px; background:#f8f9fa; border-radius:6px; border:1px solid #e5e7eb;">';
    filasInlineHtml += '<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">';
    filasInlineHtml += '<strong style="color:#611232; font-size:0.78rem;">Filtrar por cuestionario (opcional)</strong>';
    filasInlineHtml += '<button type="button" onclick="document.getElementById(\'filas-container-' + varCount + '\').style.display=\'none\'" style="background:none; border:none; color:#888; cursor:pointer; font-size:0.85rem;">✕ Cerrar</button>';
    filasInlineHtml += '</div>';
    if (filas.length === 0) {
        filasInlineHtml += '<p style="font-size:0.75rem; color:#888; padding:4px;">Este concentrado no tiene bloques/cuestionarios configurados.</p>';
    } else {
        filasInlineHtml += '<div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap:6px;">';
        for (var fi = 0; fi < filas.length; fi++) {
            var val = filas[fi].valor;
            var tipo = filas[fi].tipo;
            var idVal = filas[fi].id !== undefined ? filas[fi].id : val;
            filasInlineHtml += '<label class="fila-check" data-val="' + tipo + ':' + idVal + '" data-num="' + varCount + '" style="display:flex; align-items:center; gap:6px; padding:4px 8px; background:#fff; border:1px solid #e5e7eb; border-radius:4px; cursor:pointer; font-size:0.75rem;">';
            filasInlineHtml += '<input type="checkbox" class="fila-tick-cb" onclick="toggleFilaTick(this)" data-val="' + tipo + ':' + idVal + '" data-num="' + varCount + '">';
            filasInlineHtml += '<span>' + val + '</span>';
            filasInlineHtml += '</label>';
        }
        filasInlineHtml += '</div>';
    }
    filasInlineHtml += '<div id="filas-hidden-' + varCount + '"></div>';
    filasInlineHtml += '</div>';

    var div = document.createElement('div');
    div.className = 'var-row';
    div.id = 'var-row-' + varCount;
    div.innerHTML =
        '<div class="var-row-header">' +
            '<div class="var-row-alias"><span class="alias-chip">' + aliasDefault + '</span></div>' +
            '<div class="var-row-main">' +
                '<div class="var-field">' +
                    '<label>Columna del concentrado</label>' +
                    '<select name="var_columna_' + varCount + '" required><option value="">-- Seleccionar --</option>' + opcionesColumnas + '</select>' +
                '</div>' +
                '<div class="var-field">' +
                    '<label>Agregación</label>' +
                    '<select name="var_agregacion_' + varCount + '" title="Función de agregación"><option value="SUM">SUM - Suma</option><option value="AVG">AVG - Promedio</option><option value="COUNT">COUNT - Cuenta</option><option value="FIRST">FIRST - Primer valor</option></select>' +
                '</div>' +
                '<div class="var-field">' +
                    '<label>Ciclo</label>' +
                    '<select name="var_ciclo_' + varCount + '"><option value="0">n (actual)</option><option value="-1">n-1 (anterior)</option><option value="-2">n-2</option><option value="-5">n-5</option><option value="1">n+1 (siguiente)</option></select>' +
                '</div>' +
                '<div class="var-field">' +
                    '<label>Etiqueta</label>' +
                    '<input type="text" name="var_etiqueta_' + varCount + '" placeholder="Ej: Egresados ciclo anterior">' +
                '</div>' +
            '</div>' +
            '<div class="var-row-actions">' +
                '<button type="button" class="btn-icon" title="Filtrar por cuestionarios" onclick="document.getElementById(\'filas-container-' + varCount + '\').style.display=\'block\'"><i class="fa-solid fa-filter"></i></button>' +
                '<button type="button" class="btn-icon btn-danger" title="Eliminar" onclick="eliminarVariable(' + varCount + ')"><i class="fa-solid fa-trash"></i></button>' +
            '</div>' +
            '<input type="hidden" class="alias-input" name="var_alias_' + varCount + '" value="' + aliasDefault + '">' +
        '</div>' +
        filasInlineHtml;

    container.appendChild(div);
    if(typeof initFormulaBuilder === 'function') initFormulaBuilder();
}

function eliminarVariable(num) {
    var row = document.getElementById('var-row-' + num);
    if (row && row.parentNode) {
        row.parentNode.removeChild(row);
    }
    if(typeof initFormulaBuilder === 'function') initFormulaBuilder();
}

function toggleFilaTick(cb) {
    var num = cb.dataset.num;
    var val = cb.dataset.val;
    var hidden = document.getElementById('filas-hidden-' + num);
    if(cb.checked) {
        var inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = 'var_filas_' + num + '[]';
        inp.value = val;
        hidden.appendChild(inp);
    } else {
        var existing = hidden.querySelector('input[value="' + val + '"]');
        if(existing) existing.remove();
    }
}

function toggleFilasDropdown(num, ev) {
    if(ev) ev.stopPropagation();
}

document.addEventListener('DOMContentLoaded', function() {
    var sel = document.getElementById('reporteIdSelect');
    if(sel) sel.addEventListener('change', function() {
        var reporteId = this.value;
        var container = document.getElementById('variablesContainer');
        container.innerHTML = '<p style="font-size:0.8rem; color:#888; padding:10px; background:#f8f9fa; border-radius:6px; border:1px dashed #ccc;"><i class="fa-solid fa-info-circle"></i> Concentrado seleccionado. Haz clic en "<strong>+ Agregar variable</strong>" para añadir variables A, B, C...</p>';
        varCount = 0;
        document.getElementById('varCount').value = 0;
        if(typeof initFormulaBuilder === 'function') initFormulaBuilder();
    });
});
</script>

</body>
</html>
<?php $db->close(); ?>