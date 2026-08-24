<?php
if(function_exists('opcache_reset')) {
    opcache_reset();
}

include __DIR__ . "/../includes/conexion.php";
include __DIR__ . "/../includes/auth.php";

// Auto-fix: actualizar registros NULL que coincidan con el usuario actual
if(!is_null($estado_id)) {
    $stmt_fix = $db->prepare("UPDATE reportes SET estado_id = ? WHERE estado_id IS NULL");
    $stmt_fix->bind_param("i", $estado_id);
    $stmt_fix->execute();
    $stmt_fix->close();
}

if(isset($_POST['nombre']) && !isset($_GET['id'])) {
    $nombre = $db->real_escape_string($_POST['nombre']);
    $estado_id_val = !is_null($estado_id) ? (int)$estado_id : null;
    $usuario_id_val = (int)$usuario_id;
    
    if($estado_id_val === null) {
        $stmt = $db->prepare("INSERT INTO reportes (nombre, estado_id, usuario_id) VALUES (?, NULL, ?)");
        $stmt->bind_param("si", $nombre, $usuario_id_val);
    } else {
        $stmt = $db->prepare("INSERT INTO reportes (nombre, estado_id, usuario_id) VALUES (?, ?, ?)");
        $stmt->bind_param("sii", $nombre, $estado_id_val, $usuario_id_val);
    }
    $stmt->execute();
    $nuevo_id = $stmt->insert_id;
    $stmt->close();
    header("Location: configurador.php?id=" . $nuevo_id);
    exit;
}

if(isset($_GET['eliminar'])) {
    $id = (int)$_GET['eliminar'];
    $db->query("DELETE FROM reporte_celdas WHERE columna_id IN (SELECT id FROM reporte_columnas WHERE reporte_id = $id)");
    $db->query("DELETE FROM reporte_columnas WHERE reporte_id = $id");
    $db->query("DELETE FROM reporte_bloques WHERE reporte_id = $id");
    $db->query("DELETE FROM reportes WHERE id = $id");
    header("Location: configurador.php");
    exit;
}

$es_admin_global = $es_admin && is_null($estado_id);

$todos_reportes_query = "SELECT r.*, 
    (SELECT COUNT(*) FROM reporte_columnas WHERE reporte_id = r.id) as num_columnas,
    (SELECT COUNT(*) FROM reporte_bloques WHERE reporte_id = r.id) as num_bloques
    FROM reportes r";
if(!$es_admin_global) {
    $todos_reportes_query .= " WHERE r.estado_id = " . (int)$estado_id;
}
$todos_reportes_query .= " ORDER BY r.id DESC";
$todos_reportes = $db->query($todos_reportes_query)->fetch_all(MYSQLI_ASSOC);

$cuestionarios = $db->query("SELECT DISTINCT c.id, c.nombre FROM cuestionarios c JOIN entidades e ON c.id = e.cuestionario_id ORDER BY c.nombre")->fetch_all(MYSQLI_ASSOC);
$atributos = $db->query("SELECT id, nombre FROM atributos ORDER BY id")->fetch_all(MYSQLI_ASSOC);

$reporte_id_edicion = $_GET['id'] ?? null;
$precarga = null;

if ($reporte_id_edicion) {
    $stmtRep = $db->prepare("SELECT nombre FROM reportes WHERE id = ?");
    $stmtRep->bind_param("i", $reporte_id_edicion);
    $stmtRep->execute();
    $stmtRep->bind_result($nombre_reporte);
    $stmtRep->fetch();
    $stmtRep->close();

    if ($nombre_reporte) {
        $stmtCols = $db->prepare("SELECT id, nombre_columna FROM reporte_columnas WHERE reporte_id = ? ORDER BY orden ASC");
        $stmtCols->bind_param("i", $reporte_id_edicion);
        $stmtCols->execute();
        $cols = $stmtCols->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtCols->close();
        
        $arr_columnas = array_column($cols, 'nombre_columna');
        $col_map =[];
        foreach($cols as $index => $c) { $col_map[$c['id']] = $index; }

        $stmtBloques = $db->prepare("SELECT id, cuestionario_id, alias_bloque FROM reporte_bloques WHERE reporte_id = ? ORDER BY orden ASC");
        $stmtBloques->bind_param("i", $reporte_id_edicion);
        $stmtBloques->execute();
        $bloqs = $stmtBloques->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtBloques->close();
        
        $arr_bloques = []; $bloq_map =[];

        foreach($bloqs as $index => $b) {
            $cNombre = "";
            foreach($cuestionarios as $c) { if($c['id'] == $b['cuestionario_id']) $cNombre = $c['nombre']; }

            $atributos_bloque = [];
            if (!empty($b['cuestionario_id'])) {
                $stmtAttr = $db->prepare("
                    SELECT DISTINCT a.id, a.nombre
                    FROM atributos a
                    JOIN valores v ON v.atributo_id = a.id
                    JOIN entidades e ON e.id = v.entidad_id
                    WHERE e.cuestionario_id = ?
                    ORDER BY a.id
                ");
                $stmtAttr->bind_param("i", $b['cuestionario_id']);
                $stmtAttr->execute();
                $atributos_bloque = $stmtAttr->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmtAttr->close();
            }
            if (empty($atributos_bloque)) {
                $atributos_bloque = $atributos;
            }

            $arr_bloques[] =[
                'cuestionario_id' => $b['cuestionario_id'],
                'cuestionario_nombre' => $cNombre,
                'alias' => $b['alias_bloque'],
                'nombre_mostrar' => $b['alias_bloque'] ?: $cNombre,
                'atributos' => $atributos_bloque
            ];
            $bloq_map[$b['id']] = $index;
        }

        $stmtCeldas = $db->prepare("SELECT * FROM reporte_celdas WHERE columna_id IN (SELECT id FROM reporte_columnas WHERE reporte_id = ?)");
        $stmtCeldas->bind_param("i", $reporte_id_edicion);
        $stmtCeldas->execute();
        $celdasResult = $stmtCeldas->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtCeldas->close();
        
        $arr_celdas =[];

        foreach($celdasResult as $c) {
            if (!isset($bloq_map[$c['bloque_id']]) || !isset($col_map[$c['columna_id']])) continue;
            
            $key = $bloq_map[$c['bloque_id']] . "_" . $col_map[$c['columna_id']];
            $conf = ['tipo' => $c['tipo_configuracion']];

            if ($c['tipo_configuracion'] === 'DIRECTO') { 
                $conf['attr'] = $c['atributo_principal_id']; 
            } 
            elseif ($c['tipo_configuracion'] === 'CONDICION') {
                $conf['attr'] = $c['atributo_principal_id']; 
                $conf['op'] = $c['condicion_operador'];
                $conf['val'] = $c['condicion_valor']; 
                $conf['resVer'] = $c['resultado_verdadero']; 
                $conf['resFal'] = $c['resultado_falso'];
            } 
            elseif ($c['tipo_configuracion'] === 'CRUCE') {
                $conf['cr_enum'] = $c['cruce_enumerar_attr_id']; 
                $conf['cr_cuest'] = $c['cruce_cuestionario_dest_id'];
                $conf['cr_orig'] = $c['cruce_origen_attr_id']; 
                $conf['cr_dest'] = $c['cruce_dest_attr_id']; 
                $cruceDevolver = $c['cruce_devolver_attr_ids'] ?? $c['cruce_devolver_attr_id'] ?? null;
                if($cruceDevolver !== null) {
                    if(is_string($cruceDevolver)) {
                        $conf['cr_devolver'] = json_decode($cruceDevolver, true);
                    } else {
                        $conf['cr_devolver'] = $cruceDevolver;
                    }
                } else {
                    $conf['cr_devolver'] = [];
                }
            } 
            elseif ($c['tipo_configuracion'] === 'CRUCE_BD') {
                $conf['cr_cuest'] = $c['cruce_cuestionario_dest_id'];
                $conf['cr_orig'] = $c['cruce_origen_attr_id']; 
                $conf['cr_dest'] = $c['cruce_dest_attr_id']; 
                $cruceDevolver = $c['cruce_devolver_attr_ids'] ?? $c['cruce_devolver_attr_id'] ?? null;
                if($cruceDevolver !== null) {
                    if(is_string($cruceDevolver)) {
                        $conf['cr_devolver'] = json_decode($cruceDevolver, true);
                    } else {
                        $conf['cr_devolver'] = $cruceDevolver;
                    }
                } else {
                    $conf['cr_devolver'] = [];
                }
            } 
            elseif ($c['tipo_configuracion'] === 'FORMULA') {
                $conf['formula'] =[];
                $stmtForm = $db->prepare("SELECT atributo_id, operador FROM reporte_celda_formulas WHERE celda_id = ? ORDER BY orden ASC");
                $stmtForm->bind_param("i", $c['id']);
                $stmtForm->execute();
                $formulas = $stmtForm->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmtForm->close();
                foreach($formulas as $f) { 
                    $conf['formula'][] =['op' => $f['operador'], 'attr' => $f['atributo_id']]; 
                }
            }
            elseif ($c['tipo_configuracion'] === 'CONTADOR') {
                $agrupar_ids = !empty($c['agrupar_attr_ids']) ? json_decode($c['agrupar_attr_ids'], true) : [];
                $sumar_ids = !empty($c['sumar_attr_ids']) ? json_decode($c['sumar_attr_ids'], true) : [];
                $conf['agrupar'] = is_array($agrupar_ids) ? $agrupar_ids : [];
                $conf['sumar'] = is_array($sumar_ids) ? $sumar_ids : [];
            }
            elseif ($c['tipo_configuracion'] === 'CONDICION_MULTIPLE') {
                $condiciones_multi = !empty($c['condiciones_multi']) ? json_decode($c['condiciones_multi'], true) : [];
                $conf['condiciones'] = is_array($condiciones_multi) ? $condiciones_multi : [];
                $conf['resDefault'] = $c['resultado_default_multi'] ?? '';
            }
            elseif ($c['tipo_configuracion'] === 'CRUCE_CONDICIONAL') {
                $conf['cr_enum'] = $c['cruce_enumerar_attr_id'];
                $conf['cr_cuest'] = $c['cruce_cuestionario_dest_id'];
                $conf['cr_orig'] = $c['cruce_origen_attr_id'];
                $conf['cr_dest'] = $c['cruce_dest_attr_id'];
                $cruceDevolver = $c['cruce_devolver_attr_ids'] ?? $c['cruce_devolver_attr_id'] ?? null;
                if($cruceDevolver !== null) {
                    if(is_string($cruceDevolver)) $conf['cr_devolver'] = json_decode($cruceDevolver, true) ?: [$cruceDevolver];
                    else $conf['cr_devolver'] = $cruceDevolver;
                }
                $cm = !empty($c['condiciones_multi']) ? json_decode($c['condiciones_multi'], true) : [];
                if(isset($cm['pregunta'])) $conf['pregunta'] = $cm['pregunta'];
                if(isset($cm['condiciones'])) $conf['condiciones'] = $cm['condiciones'];
            }
            elseif ($c['tipo_configuracion'] === 'ASIGNAR') {
                $conf['valor'] = $c['valor_fijo'] ?? '';
            }
            $arr_celdas[$key] = $conf;
        }

        $precarga =[ 
            'id' => $reporte_id_edicion, 
            'nombre' => $nombre_reporte, 
            'columnas' => $arr_columnas, 
            'bloques' => $arr_bloques, 
            'celdas' => (object)$arr_celdas
        ];
    }
}

if(isset($_GET['eliminar'])) {
    $id = (int)$_GET['eliminar'];
    $db->query("DELETE FROM reporte_celdas WHERE columna_id IN (SELECT id FROM reporte_columnas WHERE reporte_id = $id)");
    $db->query("DELETE FROM reporte_columnas WHERE reporte_id = $id");
    $db->query("DELETE FROM reporte_bloques WHERE reporte_id = $id");
    $db->query("DELETE FROM reportes WHERE id = $id");
    header("Location: configurador.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Constructor de Concentrados</title>
    <link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/estilos.css">
    <style>
        body { font-family: "Segoe UI", Arial, sans-serif; background: #f4f7f6; padding: 20px; color: #333; }
        h2 { color: #611232; margin: 0 0 20px 0; }
        
        .card { background: white; border-radius: 8px; padding: 20px; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
        .card h3 { color: #611232; margin: 0 0 15px 0; font-size: 1.1rem; }
        
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 6px 12px; border: none; border-radius: 4px; font-size: 12px; font-weight: 500; cursor: pointer; text-decoration: none; transition: all 0.2s; height: 32px; box-sizing: border-box; }
        .btn-primary { background: #611232; color: white; }
        .btn-primary:hover { background: #4a0f26; }
        .btn-green { background: #28a745; color: white; }
        .btn-green:hover { background: #1e7a32; }
        .btn-red { background: #dc3545; color: white; }
        .btn-red:hover { background: #c82333; }
        .btn-blue { background: #007bff; color: white; }
        .btn-blue:hover { background: #0056b3; }
        .btn-yellow { background: #ffc107; color: #333; }
        .btn-yellow:hover { background: #e0a800; }
        .btn-sm { padding: 4px 8px; font-size: 11px; height: 26px; }

        .form-group { margin-bottom: 8px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 3px; color: #333; font-size: 12px; }
        .form-group input[type="text"] { width: 100%; padding: 6px 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 12px; height: 32px; box-sizing: border-box; }
        .form-group select { width: 100%; padding: 6px 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 12px; height: 32px; box-sizing: border-box; }
        .lista-atributos-input { width: 100% !important; max-width: 100% !important; }
        
        table { width: 100%; border-collapse: collapse; background: white; margin-top: 10px; font-size: 12px; }
        th, td { border: 1px solid #ddd; padding: 6px 10px; text-align: center; white-space: nowrap; }
        th { background: #611232 !important; color: white !important; font-weight: 600; font-size: 11px; }
        .row-header { background: #f8f9fa; font-weight: 600; text-align: left; width: 150px; font-size: 11px; max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .row-header-text { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: inline-block; max-width: 160px; }
        
        .celda-config { background: #f8f9fa; cursor: pointer; border: 1px dashed #ccc; padding: 4px; border-radius: 3px; min-height: 30px; display: flex; align-items: center; justify-content: center; font-size: 10px; }
        .celda-config:hover { border-color: #611232; background: #fce4ec; }
        .celda-config.activa { background: #e8f5e9; border: 1px solid #28a745; color: #155724; font-weight: bold; font-size: 10px; }
.celda-config.highlighted, .celda-config.activa.highlighted { outline: 2px solid #611232; outline-offset: -2px; box-shadow: 0 0 0 2px rgba(97, 18, 50, 0.3); }
.col-header.highlighted { background: #fce4ec !important; color: #611232 !important; }
.row-header.highlighted { background: #fce4ec !important; color: #611232 !important; }
        
        .modal-checkbox { width: 14px; height: 14px; cursor: pointer; margin: 0; }
        
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center; }
        .modal-content { background: white; width: 420px; margin: 15px auto; padding: 14px 16px; border-radius: 8px; max-height: 92vh; overflow-y: auto; box-sizing: border-box; }
        .modal-content.seccion-grande { width: 760px; max-width: 95vw; padding: 12px 14px; }
        .modal-content.seccion-grande .form-group { margin-bottom: 6px; }
        .modal-content.seccion-grande input[type="text"],
        .modal-content.seccion-grande select { padding: 5px 8px; font-size: 11px; height: 28px; }
        .modal-content.seccion-grande label { font-size: 11px; margin-bottom: 2px; }
        .modal-content.seccion-grande .btn { padding: 5px 10px; font-size: 11px; height: 28px; }
        .modal-content .form-group { margin-bottom: 14px; }
        .modal-content label { font-size: 12px; margin-bottom: 4px; }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; border-bottom: 2px solid #611232; padding-bottom: 5px; }
        .modal-header h3 { margin: 0; color: #611232; font-size: 15px; font-weight: 600; }
        .modal-close { background: none; border: none; font-size: 18px; cursor: pointer; color: #666; line-height: 1; padding: 0 4px; }
        .modal-close:hover { color: #333; }
        
        select { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; }
        .formula-row { display: flex; gap: 6px; margin-bottom: 6px; align-items: center; }
        .formula-row select.op { width: 50px; height: 32px; }
        .formula-row input[type="text"] { flex: 1; height: 32px; padding: 6px 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 12px; }
        .formula-row select { flex: 1; height: 32px; padding: 6px 8px; border: 1px solid #ddd; border-radius: 4px; font-size: 12px; }
        
        .cruce-box { background: #fce4ec; padding: 12px; border-radius: 6px; border: 1px solid #f8bbd0; margin-bottom: 10px; }
        .modal-content.seccion-grande .cruce-box,
        .modal-content.seccion-grande #secCruceCondicional { padding: 10px !important; margin-bottom: 8px !important; }
        .modal-content.seccion-grande .cruce-box label,
        .modal-content.seccion-grande #secCruceCondicional label { font-size: 11px !important; margin-bottom: 2px !important; font-weight: 600; }
        .modal-content.seccion-grande hr { margin: 6px 0 !important; }
        
        .reporte-list { list-style: none; padding: 0; margin: 0; }
        .reporte-list li { display: flex; justify-content: space-between; align-items: center; padding: 12px 15px; border-bottom: 1px solid #eee; }
        .reporte-list li:hover { background: #fafafa; }
        .reporte-list li:last-child { border-bottom: none; }
        .reporte-info strong { color: #333; font-size: 14px; }
        .reporte-info span { color: #666; font-size: 12px; margin-left: 10px; }
        .reporte-actions { display: flex; gap: 8px; }
        
        .btn-sm { padding: 3px 8px; font-size: 11px; }
        
        .toolbar { background: #f8f9fa; padding: 15px; border-radius: 6px; margin-bottom: 15px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .toolbar input { padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; }
        
        .empty-state { text-align: center; padding: 40px; color: #666; }
        .empty-state i { font-size: 2.5rem; color: #ccc; margin-bottom: 5px; display: block; }
        
        .toast-container { position: fixed; bottom: 20px; right: 20px; z-index: 9999; }
        .toast { 
            background: white; 
            padding: 15px 20px; 
            border-radius: 8px; 
            box-shadow: 0 4px 12px rgba(0,0,0,0.15); 
            margin-top: 10px; 
            display: flex; 
            align-items: center; 
            gap: 10px;
            animation: slideIn 0.3s ease-out;
            min-width: 250px;
            border-left: 4px solid #611232;
        }
        .toast.success { border-left-color: #28a745; }
        .toast.error { border-left-color: #dc3545; }
        .toast-icon { font-size: 18px; }
        .toast.success .toast-icon { color: #28a745; }
        .toast.error .toast-icon { color: #dc3545; }
        @keyframes slideIn {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        
        .del-col, .del-bloq { 
            cursor: pointer; 
            color: #dc3545; 
            font-weight: bold; 
            font-size: 14px; 
            margin-left: 5px;
        }
        .del-col:hover, .del-bloq:hover { color: #a71d2a; }
        
        .col-header {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
        }
        .col-header-text {
            cursor: pointer;
            padding: 2px 6px;
            border-radius: 3px;
            transition: background 0.2s;
        }
        .col-header-text:hover {
            background: rgba(255,255,255,0.2);
        }
        .col-header-input {
            width: 80px;
            padding: 2px 4px;
            border: 1px solid #fff;
            border-radius: 3px;
            font-size: 12px;
            text-align: center;
        }
        .col-header-input:focus {
            outline: none;
            border-color: #fff;
            background: #fff;
        }
        .edit-col, .drag-col {
            cursor: pointer;
            opacity: 0.7;
            transition: opacity 0.2s;
        }
        .edit-col:hover, .drag-col:hover {
            opacity: 1;
        }
        .drag-col {
            cursor: grab;
        }
        .drag-col:active {
            cursor: grabbing;
        }
        .col-header.dragging {
            opacity: 0.5;
            background: rgba(255,255,255,0.3);
        }
        .col-header.drag-over {
            background: rgba(255,255,255,0.4);
            border-left: 2px solid #fff;
        }
        
        .row-header {
            cursor: grab;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .row-header:active {
            cursor: grabbing;
        }
        .row-header.dragging {
            opacity: 0.5;
            background: rgba(97, 18, 50, 0.2);
        }
        .row-header.drag-over {
            background: rgba(97, 18, 50, 0.3);
            border-bottom: 2px solid #611132;
        }
        .drag-handle {
            color: #999;
            font-size: 10px;
            opacity: 0.5;
            transition: opacity 0.2s;
        }
        .row-header:hover .drag-handle {
            opacity: 1;
            color: #611232;
        }
        
        .loading-overlay { 
            position: fixed; top: 0; left: 0; right: 0; bottom: 0; 
            background: rgba(255,255,255,0.9); 
            display: none; 
            justify-content: center; 
            align-items: center; 
            z-index: 9999; 
        }
        .loading-spinner { 
            width: 50px; height: 50px; 
            border: 5px solid #f3f3f3; 
            border-top: 5px solid #611232; 
            border-radius: 50%; 
            animation: spin 1s linear infinite; 
        }
        @keyframes spin { 
            0% { transform: rotate(0deg); } 
            100% { transform: rotate(360deg); } 
        }
    </style>
</head>
<body>

<div class="loading-overlay" id="loadingOverlay">
    <div class="loading-spinner"></div>
</div>

<?php if (!$reporte_id_edicion): ?>
    <h2>Constructor de Concentrados</h2>
    
    <div class="card">
        <h3>➕ Crear nuevo concentrado</h3>
        <div class="form-group">
            <label>Nombre del concentrado:</label>
            <input type="text" id="nombreNuevo" placeholder="Ej. Concentrado 2026" style="max-width: 400px;">
        </div>
        <button class="btn btn-primary" onclick="crearNuevo()">Crear concentrado</button>
    </div>

    <script>
    function crearNuevo() {
        let nombre = document.getElementById('nombreNuevo').value.trim();
        if(!nombre) { showToast('Ingresa un nombre', 'error'); return; }
        
        fetch('guardar_reporte.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                nombre_reporte: nombre,
                columnas: [],
                bloques: [],
                celdas: {}
            })
        }).then(r => r.json()).then(res => {
            if(res.id) window.location.href = '?id=' + res.id;
            else showToast('Error: ' + res.message, 'error');
        });
    }
    </script>

    <div class="card">
        <h3>📋 Concentrados disponibles (<?= count($todos_reportes) ?>)</h3>
        <?php if(count($todos_reportes) > 0): ?>
        <ul class="reporte-list">
            <?php foreach($todos_reportes as $rep): ?>
            <li>
                <div class="reporte-info">
                    <strong><?= htmlspecialchars($rep['nombre']) ?></strong>
                    <span><?= $rep['num_columnas'] ?> columnas, <?= $rep['num_bloques'] ?> cuestionarios</span>
                </div>
                <div class="reporte-actions">
                    <a href="?id=<?= $rep['id'] ?>" class="btn btn-primary btn-sm" onclick="document.getElementById('loadingOverlay').style.display='flex'; this.innerHTML='⏳ Cargando...'; this.style.pointerEvents='none';">✏️ Editar</a>
                    <button class="btn btn-red btn-sm" onclick="confirmarEliminarReporte(<?= $rep['id'] ?>)">🗑️ Eliminar</button>
                </div>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php else: ?>
        <div class="empty-state">
            <i>📁</i>
            <p>No hay concentrados creados. Crea uno nuevo arriba.</p>
        </div>
        <?php endif; ?>
    </div>

    <!-- Modal de confirmación (fuera del if/else para que esté siempre disponible) -->
    <div id="modalConfirmar" class="modal">
        <div class="modal-content" style="width: 400px; text-align: center;">
            <div class="modal-header">
                <h3 id="confirmTitle">Confirmar</h3>
            </div>
            <p id="confirmMsg" style="margin: 20px 0; font-size: 14px;"></p>
            <div style="display: flex; gap: 10px; justify-content: center;">
                <button class="btn btn-red" id="btnConfirmOk">Eliminar</button>
                <button class="btn btn-primary" onclick="cerrarModal('modalConfirmar')">Cancelar</button>
            </div>
        </div>
    </div>

<?php else: ?>

    <div class="card">
        <div class="toolbar">
            <a href="configurador.php" class="btn btn-blue">← Volver a la lista</a>
            <div style="flex-grow:1"></div>
            <label style="font-weight:600; color:#611232;">Nombre:</label>
            <input type="text" id="nombreReporte" value="<?= htmlspecialchars($precarga['nombre'] ?? '') ?>" style="width: 250px;">
            <button class="btn btn-primary" onclick="guardarReporte()">💾 Guardar</button>
        </div>
        
        <div class="toolbar">
            <button class="btn btn-green" onclick="agregarColumna()">+ Añadir Columna</button>
            <button class="btn btn-green" onclick="abrirModalBloque()">+ Añadir Cuestionario</button>
        </div>
    </div>

    <div class="card">
        <div id="cellLocator" style="position:sticky; top:0; z-index:10; background:#fce4ec; border:1px solid #f0d4dc; border-radius:6px; padding:6px 12px; margin-bottom:8px; font-size:0.8rem; color:#611232; font-weight:600; display:flex; gap:18px; align-items:center;">
            <span><i class="fa-solid fa-location-crosshairs"></i> <strong>Fila:</strong> <span id="locRow">—</span></span>
            <span><strong>Columna:</strong> <span id="locCol">—</span></span>
            <span style="opacity:0.7; font-weight:400;">Pasa el mouse sobre una celda para identificarla</span>
        </div>
        <div style="overflow-x: auto;">
            <table id="matriz" style="min-width: 600px;">
                <thead><tr id="filaCabeceras"><th style="min-width:150px;">Cuestionarios</th></tr></thead>
                <tbody id="cuerpoMatriz">
                    <tr><td style="padding: 30px; color: gray;">Agrega columnas y cuestionarios para comenzar...</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div id="modalBloque" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Añadir Cuestionario</h3>
                <button class="modal-close" style="background:none;border:none;font-size:18px;cursor:pointer;color:#666;line-height:1;padding:0;" onclick="cerrarModal('modalBloque')">&times;</button>
            </div>
            <div class="form-group">
                <label>Selecciona el Cuestionario:</label>
                <select id="selCuestionario"></select>
            </div>
            <div class="form-group">
                <label>Alias (Opcional):</label>
                <input type="text" id="txtAliasBloque" placeholder="Ej. Parte 1">
            </div>
            <div class="form-group" style="margin-bottom:8px;">
                <label style="display:flex; align-items:center; gap:8px; cursor:pointer; font-size:11px; color:#555;">
                    <input type="checkbox" id="chkCopiarConfig" onchange="toggleCopiarDesde()" class="modal-checkbox">
                    <span>Copiar configuración de otro cuestionario</span>
                </label>
            </div>
            <div id="divCopiarDesde" class="form-group" style="display:none;">
                <label>Copiar configuración de:</label>
                <select id="selCopiarDesde"></select>
            </div>
            <div style="display:flex; gap:10px;">
                <button class="btn btn-primary" onclick="confirmarBloque()">Agregar</button>
                <button class="btn btn-red" onclick="cerrarModal('modalBloque')">Cancelar</button>
            </div>
        </div>
    </div>

    <div id="modalColumna" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Añadir Columna</h3>
                <button class="modal-close" style="background:none;border:none;font-size:18px;cursor:pointer;color:#666;line-height:1;padding:0;" onclick="cerrarModal('modalColumna')">&times;</button>
            </div>
            <div class="form-group">
                <label>Nombre de la columna:</label>
                <input type="text" id="txtNombreColumna" placeholder="Ej. Total Alumnos">
            </div>
            <div style="display:flex; gap:10px;">
                <button class="btn btn-primary" onclick="confirmarColumna()">Agregar</button>
                <button class="btn btn-red" onclick="cerrarModal('modalColumna')">Cancelar</button>
            </div>
        </div>
    </div>

    <datalist id="datalistAtributos"></datalist>

    <div id="modalConfig" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Configurar Celda</h3>
                <button class="modal-close" style="background:none;border:none;font-size:18px;cursor:pointer;color:#666;line-height:1;padding:0;" onclick="cerrarModal('modalConfig')">&times;</button>
            </div>
            <div class="form-group">
                <label>Tipo de configuración:</label>
                <select id="tipoConfig" onchange="cambiarSeccion()">
                    <option value="VACIA">Dejar Vacía</option>
                    <option value="DIRECTO">Una Variable Directa</option>
                    <option value="ASIGNAR">Asignar Valor</option>
                    <option value="FORMULA">Fórmula (Sumas/Restas)</option>
                    <option value="CONDICION">Condición Lógica</option>
                    <option value="CONDICION_MULTIPLE">Condición Múltiple</option>
                    <option value="CRUCE">Cruce Especial (JOIN) 1er Registro</option>
                    <option value="CRUCE_BD">Cruce de Datos (Bases de Datos)</option>
                    <option value="CRUCE_CONDICIONAL">Cruce Condicional (con Pregunta Previa)</option>
                    <option value="CONTADOR">Contador de Escuelas</option>
                </select>
            </div>
            
            <div id="secDirecto" style="display:none;">
                <label style="font-size:11px; display:block; margin-bottom:3px;">Selecciona la Variable:</label>
                <input type="text" id="attrDirecto" class="lista-atributos-input" list="datalistAtributos" placeholder="Escribe para buscar..." style="width:100%; height:32px; padding:6px 10px; border:1px solid #ddd; border-radius:4px; font-size:12px; box-sizing:border-box;">
            </div>

            <div id="secAsignar" style="display:none; background:#e8f5e9; padding:8px 10px; border-radius:5px; margin-bottom:8px; border:1px solid #81c784;">
                <label style="font-size:11px; display:block; margin-bottom:3px;">Valor fijo a asignar:</label>
                <input type="text" id="valorAsignado" placeholder="Ej. 0, N/A, Sin datos, etc." style="width:100%; height:32px; padding:6px 10px; border:1px solid #ddd; border-radius:4px; font-size:12px; box-sizing:border-box;">
                <div style="font-size:10px; color:#666; margin-top:4px;">
                    <b>Nota:</b> Este valor se mostrará tal como lo escribas, sin consultar la base de datos.
                </div>
            </div>

            <div id="secFormula" style="display:none; background:#f8f9fa; padding:8px 10px; border-radius:5px; margin-bottom:8px;">
                <label style="font-size:11px; display:block; margin-bottom:4px;">Construye la fórmula:</label>
                <div id="contenedorFormulas"></div>
                <button class="btn btn-primary btn-sm" style="width:100%; margin-top:4px;" onclick="agregarFilaFormula()">+ Añadir Variable</button>
            </div>

            <div id="secCondicion" style="display:none; background:#f8f9fa; padding:8px 10px; border-radius:5px; margin-bottom:8px;">
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px 8px;">
                    <div>
                        <label style="font-size:10px; display:block; margin-bottom:1px;">Variable a evaluar:</label>
                        <input type="text" id="attrCondicion" class="lista-atributos-input" list="datalistAtributos" placeholder="Variable" style="width:100%; height:28px; padding:5px 8px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;">
                    </div>
                    <div>
                        <label style="font-size:10px; display:block; margin-bottom:1px;">Condición:</label>
                        <select id="opCondicion" style="width:100%; height:28px; padding:5px 8px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;">
                            <option value="EMPIEZA_CON">Empieza con</option>
                            <option value="TERMINA_CON">Termina con</option>
                            <option value="ES_IGUAL_A">Es igual a</option>
                            <option value="CONTIENE">Contiene</option>
                            <option value="NO_CONTIENE">No contiene</option>
                            <option value="ES_DIFERENTE_A">Es diferente a</option>
                        </select>
                    </div>
                </div>
                <div style="margin-top:6px;">
                    <label style="font-size:10px; display:block; margin-bottom:1px;">Valor a buscar:</label>
                    <input type="text" id="valCondicion" style="width:100%; height:28px; padding:5px 8px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;">
                </div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px; margin-top:6px;">
                    <div>
                        <label style="font-size:10px; display:block; margin-bottom:1px;">Si cumple:</label>
                        <input type="text" id="resVerdadero" style="width:100%; height:28px; padding:5px 8px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;">
                    </div>
                    <div>
                        <label style="font-size:10px; display:block; margin-bottom:1px;">Si NO cumple:</label>
                        <input type="text" id="resFalso" style="width:100%; height:28px; padding:5px 8px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;">
                    </div>
                </div>
            </div>

            <div id="secCondicionMultiple" style="display:none; background:#fff3e0; padding:8px 10px; border-radius:5px; margin-bottom:8px; border:1px solid #ffcc80;">
                <div style="font-size:10px; color:#666; margin-bottom:6px; padding:4px 6px; background:#fff; border-radius:3px; line-height:1.3;">
                    <b>Nota:</b> Evalúa múltiples condiciones en orden. La primera que se cumpla determina el resultado.
                </div>
                <div id="contenedorCondicionesMulti"></div>
                <button type="button" class="btn btn-primary btn-sm" style="width:100%; margin-top:4px;" onclick="agregarCondicionMulti()">+ Añadir Condición</button>
            </div>

            <div id="secCruce" class="cruce-box" style="display:none;">
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px 8px;">
                    <div>
                        <label style="font-size:10px; display:block; margin-bottom:1px;">1. Variable a enumerar (Ej. CCT):</label>
                        <input type="text" id="crEnum" class="lista-atributos-input" list="datalistAtributos" placeholder="CV_CCT" style="width:100%; height:28px; padding:5px 8px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;">
                    </div>
                    <div>
                        <label style="font-size:10px; display:block; margin-bottom:1px;">2. Cuestionario Destino:</label>
                        <select id="crCuestDest" class="lista-cuestionarios" style="width:100%; height:28px; padding:5px 8px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;"></select>
                    </div>
                    <div>
                        <label style="font-size:10px; display:block; margin-bottom:1px;">3. Variable Origen (Cruce):</label>
                        <input type="text" id="crOrig" class="lista-atributos-input" list="datalistAtributos" style="width:100%; height:28px; padding:5px 8px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;">
                    </div>
                    <div>
                        <label style="font-size:10px; display:block; margin-bottom:1px;">4. Variable Destino (Cruce):</label>
                        <input type="text" id="crDest" class="lista-atributos-input" list="datalistAtributos" style="width:100%; height:28px; padding:5px 8px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;">
                    </div>
                </div>
                <div style="margin-top:6px;">
                    <label style="font-size:10px; display:block; margin-bottom:2px;">5. Variables a devolver (Resultado) - Suma:</label>
                    <div id="cruceDevolverContainer"></div>
                    <button type="button" class="btn btn-secondary btn-sm" style="width:100%; margin-top:3px;" onclick="agregarFilaCruceDevolver()">+ Añadir Variable a Sumar</button>
                </div>
            </div>

            <div id="secCruceBD" class="cruce-box" style="display:none;">
                <div style="font-size:10px; color:#666; margin-bottom:6px; padding:4px 6px; background:#fff; border-radius:3px; line-height:1.3;">
                    <b>Nota:</b> Trae datos para todos los registros según el cruce (sin filtrar por 1er registro).
                </div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px 8px;">
                    <div>
                        <label style="font-size:10px; display:block; margin-bottom:1px;">1. Cuestionario Destino:</label>
                        <select id="crbdCuestDest" class="lista-cuestionarios" style="width:100%; height:28px; padding:5px 8px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;"></select>
                    </div>
                    <div>
                        <label style="font-size:10px; display:block; margin-bottom:1px;">2. Variable Origen (Cruce):</label>
                        <input type="text" id="crbdOrig" class="lista-atributos-input" list="datalistAtributos" style="width:100%; height:28px; padding:5px 8px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;">
                    </div>
                    <div>
                        <label style="font-size:10px; display:block; margin-bottom:1px;">3. Variable Destino (Cruce):</label>
                        <input type="text" id="crbdDest" class="lista-atributos-input" list="datalistAtributos" style="width:100%; height:28px; padding:5px 8px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;">
                    </div>
                </div>
                <div style="margin-top:6px;">
                    <label style="font-size:10px; display:block; margin-bottom:2px;">4. Variables a devolver (Resultado) - Suma:</label>
                    <div id="cruceBDDevolverContainer"></div>
                    <button type="button" class="btn btn-secondary btn-sm" style="width:100%; margin-top:3px;" onclick="agregarFilaCruceBDDevolver()">+ Añadir Variable a Sumar</button>
                </div>
            </div>

            <div id="secCruceCondicional" style="display:none; background:#f3e5f5; padding:10px; border-radius:5px; margin-bottom:10px; border:1px solid #ce93d8;">
                <div style="font-size:10px; color:#4a148c; margin-bottom:8px; padding:6px 8px; background:#ede7f6; border-radius:4px; line-height:1.35;">
                    <b>Cruce Condicional:</b> Hace un cruce JOIN entre cuestionarios, pero antes evalúa una <b>pregunta previa</b>. Si se cumple → resultado = 0.
                    <b>Orden:</b> (1) Pregunta de cuestionario → (2) Cruce JOIN → (3) Condición múltiple.
                </div>

                <div style="display:grid; grid-template-columns:1.2fr 1fr 1fr; gap:8px;">
                    <div style="background:#fff; padding:8px; border-radius:4px; border:1px solid #ce93d8;">
                        <div style="font-weight:600; font-size:11px; color:#6a1b9a; margin-bottom:4px; text-align:center; padding-bottom:3px; border-bottom:1px solid #ce93d8;">
                            1. CONDICIÓN DE CUESTIONARIO
                        </div>
                        <div style="font-size:9px; color:#666; margin-bottom:6px; line-height:1.2;">
                            Si se cumple, el cruce devuelve <b>0</b>.
                        </div>
                        <div style="margin-bottom:4px;">
                            <label style="font-size:10px; display:block; margin-bottom:1px; font-weight:600;">Cuestionario:</label>
                            <select id="ccCuest" class="lista-cuestionarios" style="width:100%; height:26px; padding:3px 6px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;"></select>
                        </div>
                        <div id="ccPreguntaContainer"></div>
                        <button type="button" class="btn btn-primary btn-sm" style="width:100%; margin-top:3px; height:24px; font-size:10px; padding:2px;" onclick="agregarCondicionPregunta()">+ Añadir</button>
                    </div>

                    <div style="background:#fce4ec; padding:8px; border-radius:4px; border:1px solid #f8bbd0;">
                        <div style="font-weight:600; font-size:11px; color:#880e4f; margin-bottom:4px; text-align:center; padding-bottom:3px; border-bottom:1px solid #f8bbd0;">
                            2. CRUCE JOIN
                        </div>
                        <div style="font-size:9px; color:#666; margin-bottom:6px; line-height:1.2;">
                          Trae datos del cuestionario destino.
                        </div>
                        <div style="margin-bottom:4px;">
                            <label style="font-size:10px; display:block; margin-bottom:1px; font-weight:600;">Variable a enumerar:</label>
                            <input type="text" id="ccEnum" class="lista-atributos-input" list="datalistAtributos" placeholder="CV_CCT" style="width:100%; height:26px; padding:3px 6px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;">
                        </div>
                        <div style="margin-bottom:4px;">
                            <label style="font-size:10px; display:block; margin-bottom:1px; font-weight:600;">Cuestionario Destino:</label>
                            <select id="ccCuestDest" class="lista-cuestionarios" style="width:100%; height:26px; padding:3px 6px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;"></select>
                        </div>
                        <div style="margin-bottom:4px;">
                            <label style="font-size:10px; display:block; margin-bottom:1px; font-weight:600;">Variable Origen:</label>
                            <input type="text" id="ccOrig" class="lista-atributos-input" list="datalistAtributos" style="width:100%; height:26px; padding:3px 6px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;">
                        </div>
                        <div style="margin-bottom:4px;">
                            <label style="font-size:10px; display:block; margin-bottom:1px; font-weight:600;">Variable Destino:</label>
                            <input type="text" id="ccDest" class="lista-atributos-input" list="datalistAtributos" style="width:100%; height:26px; padding:3px 6px; border:1px solid #ddd; border-radius:3px; font-size:11px; box-sizing:border-box;">
                        </div>
                        <div>
                            <label style="font-size:10px; display:block; margin-bottom:1px; font-weight:600;">Variables a sumar:</label>
                            <div id="ccDevolverContainer"></div>
                            <button type="button" class="btn btn-secondary btn-sm" style="width:100%; margin-top:3px; height:24px; font-size:10px; padding:2px;" onclick="agregarFilaCCDevolver()">+ Añadir</button>
                        </div>
                    </div>

                    <div style="background:#fff3e0; padding:8px; border-radius:4px; border:1px solid #ffcc80;">
                        <div style="font-weight:600; font-size:11px; color:#e65100; margin-bottom:4px; text-align:center; padding-bottom:3px; border-bottom:1px solid #ffcc80;">
                            3. CONDICIÓN MÚLTIPLE
                        </div>
                        <div style="font-size:9px; color:#666; margin-bottom:6px; line-height:1.2;">
                            Opcional. Ajusta el resultado.
                        </div>
                        <div id="ccCondicionesContainer"></div>
                        <button type="button" class="btn btn-primary btn-sm" style="width:100%; margin-top:3px; height:24px; font-size:10px; padding:2px;" onclick="agregarCondicionCC()">+ Añadir</button>
                    </div>
                </div>
            </div>

            <div id="secContador" style="display:none; background:#e3f2fd; padding:8px 10px; border-radius:5px; margin-bottom:8px; border:1px solid #90caf9;">
                <div style="font-size:10px; color:#666; margin-bottom:6px; padding:4px 6px; background:#fff; border-radius:3px; line-height:1.3;">
                    <b>Nota:</b> ciclo y periodo se agrupan automáticamente. Solo selecciona las otras variables que definen el grupo.
                </div>
                <div>
                    <label style="font-size:10px; display:block; margin-bottom:2px;">1. Variables de Agrupación (además de ciclo y periodo):</label>
                    <div id="contadorAgruparContainer"></div>
                    <button type="button" class="btn btn-primary btn-sm" style="width:100%; margin-top:3px;" onclick="agregarFilaAgrupar()">+ Añadir Variable de Agrupación</button>
                </div>
                <hr style="border:0; border-top:1px dashed #90caf9; margin:6px 0;">
                <div>
                    <label style="font-size:10px; display:block; margin-bottom:2px;">2. Variables a Sumar:</label>
                    <div id="contadorSumarContainer"></div>
                    <button type="button" class="btn btn-primary btn-sm" style="width:100%; margin-top:3px;" onclick="agregarFilaSumar()">+ Añadir Variable a Sumar</button>
                </div>
                <div style="font-size:10px; color:#666; margin-top:4px;">
                    <b>Resultado:</b> Retorna 1 en el primer registro del grupo si la suma > 0, si no retorna 0.
                </div>
                <hr style="border:0; border-top:1px dashed #90caf9; margin:6px 0;">
                <div>
                    <label style="font-size:10px; display:block; margin-bottom:2px;">3. Filtros adicionales (opcional):</label>
                    <div style="font-size:10px; color:#666; margin-top:0; margin-bottom:2px;">
                        Condiciones tipo <b>variable = valor</b>. Solo se cuentan los registros que las cumplan.
                    </div>
                    <div id="contadorFiltrosContainer"></div>
                    <button type="button" class="btn btn-primary btn-sm" style="width:100%; margin-top:3px;" onclick="agregarFilaFiltroContador()">+ Añadir Filtro</button>
                </div>
            </div>

            <div style="display:flex; gap:10px; margin-top:12px; padding-top:10px; border-top:1px solid #eee;">
                <button class="btn btn-primary" onclick="guardarCelda()">Aplicar</button>
                <button class="btn btn-red" onclick="cerrarModal('modalConfig')">Cancelar</button>
            </div>
        </div>
    </div>

    <!-- Modal de confirmacion para eliminar -->
    <div id="modalConfirmar" class="modal">
        <div class="modal-content" style="width: 400px; text-align: center;">
            <div class="modal-header">
                <h3 id="confirmTitle">Confirmar</h3>
            </div>
            <p id="confirmMsg" style="margin: 20px 0; font-size: 14px;"></p>
            <div style="display: flex; gap: 10px; justify-content: center;">
                <button class="btn btn-red" id="btnConfirmOk">Eliminar</button>
                <button class="btn btn-primary" onclick="cerrarModal('modalConfirmar')">Cancelar</button>
            </div>
        </div>
    </div>

<?php endif; ?>

<script>
const cuestionariosBD = <?= json_encode($cuestionarios) ?>;
const atributosBD = <?= json_encode($atributos) ?>;
const dataPrecarga = <?= $precarga ? json_encode($precarga) : 'null' ?>;

let reporteIdActual = null;
let columnas = [], bloques =[], celdas = {}, celdaActiva = null;
let atributosBloqueActivo = null;

function getAtributosActivos() {
    if (atributosBloqueActivo && atributosBloqueActivo.length > 0) {
        return atributosBloqueActivo;
    }
    return atributosBD;
}

function actualizarDatalistAtributos() {
    let datalistHtml = '';
    getAtributosActivos().forEach(a => datalistHtml += `<option value="${a.nombre}">`);
    if (document.getElementById('datalistAtributos')) {
        document.getElementById('datalistAtributos').innerHTML = datalistHtml;
    }
}

window.onload = function() {
    // Llenar cuestionarios
    let htmlC = '<option value="">-- Seleccionar Cuestionario --</option>';
    cuestionariosBD.forEach(c => htmlC += `<option value="${c.id}">${c.nombre}</option>`);
    if(document.getElementById('selCuestionario')) document.getElementById('selCuestionario').innerHTML = htmlC;
    if(document.getElementById('crCuestDest')) document.getElementById('crCuestDest').innerHTML = htmlC;
    if(document.getElementById('crbdCuestDest')) document.getElementById('crbdCuestDest').innerHTML = htmlC;
    if(document.getElementById('ccCuest')) document.getElementById('ccCuest').innerHTML = htmlC;
    if(document.getElementById('ccCuestDest')) document.getElementById('ccCuestDest').innerHTML = htmlC;

    // Llenar datalist de atributos
    actualizarDatalistAtributos();

    // Cargar datos de edición si existen
    if (dataPrecarga && typeof dataPrecarga === 'object') {
        reporteIdActual = dataPrecarga.id;
        if(document.getElementById('nombreReporte')) document.getElementById('nombreReporte').value = dataPrecarga.nombre;
        columnas = dataPrecarga.columnas;
        bloques = dataPrecarga.bloques;
        celdas = dataPrecarga.celdas || {};
        renderTabla();
    }
    
    // Event delegation para eliminar columnas y bloques
    document.addEventListener('click', function(e) {
        if(e.target && e.target.classList.contains('del-col')) {
            let idx = parseInt(e.target.getAttribute('data-idx'));
            eliminarColumna(idx);
        }
        if(e.target && e.target.classList.contains('del-bloq')) {
            let idx = parseInt(e.target.getAttribute('data-idx'));
            eliminarBloque(idx);
        }
    });
};

function escapeAttr(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function agregarColumna() { 
    let el = document.getElementById('txtNombreColumna');
    if(el) el.value = '';
    let modal = document.getElementById('modalColumna');
    if(modal) modal.style.display = 'block';
}

function confirmarColumna() {
    let el = document.getElementById('txtNombreColumna');
    let col = el ? el.value.trim() : '';
    if(col) { 
        columnas.push(col); 
        renderTabla(); 
        cerrarModal('modalColumna');
    }
}

function eliminarColumna(idx) {
    document.getElementById('confirmTitle').innerText = 'Eliminar Columna';
    document.getElementById('confirmMsg').innerText = '¿Eliminar la columna "' + columnas[idx] + '"? Se perderán las configuraciones de las celdas.';
    document.getElementById('btnConfirmOk').onclick = function() {
        columnas.splice(idx, 1);
        let nuevosCeldas = {};
        Object.keys(celdas).forEach(k => {
            let [b, c] = k.split('_');
            if(c < idx) {
                nuevosCeldas[`${b}_${c}`] = celdas[k];
            } else if(c > idx) {
                nuevosCeldas[`${b}_${c-1}`] = celdas[k];
            }
        });
        celdas = nuevosCeldas;
        renderTabla();
        cerrarModal('modalConfirmar');
    };
    document.getElementById('modalConfirmar').style.display = 'flex';
}

function eliminarBloque(idx) {
    document.getElementById('confirmTitle').innerText = 'Eliminar Cuestionario';
    document.getElementById('confirmMsg').innerText = '¿Eliminar el cuestionario "' + bloques[idx].nombre_mostrar + '"? Se perderán las configuraciones de las celdas.';
    document.getElementById('btnConfirmOk').onclick = function() {
        bloques.splice(idx, 1);
        let nuevosCeldas = {};
        Object.keys(celdas).forEach(k => {
            let [b, c] = k.split('_');
            if(b < idx) {
                nuevosCeldas[`${b}_${c}`] = celdas[k];
            } else if(b > idx) {
                nuevosCeldas[`${b-1}_${c}`] = celdas[k];
            }
        });
        celdas = nuevosCeldas;
        renderTabla();
        cerrarModal('modalConfirmar');
    };
    document.getElementById('modalConfirmar').style.display = 'flex';
}

function abrirModalBloque() { 
    let elAlias = document.getElementById('txtAliasBloque');
    let elChk = document.getElementById('chkCopiarConfig');
    let elDiv = document.getElementById('divCopiarDesde');
    let elSel = document.getElementById('selCopiarDesde');
    let elModal = document.getElementById('modalBloque');
    
    if(elAlias) elAlias.value = ''; 
    if(elChk) elChk.checked = false;
    if(elDiv) elDiv.style.display = 'none';
    
    // Llenar dropdown de bloques existentes para copiar
    let htmlCopiar = '<option value="">-- Seleccionar --</option>';
    bloques.forEach((b, index) => {
        let titleCopiar = b.alias ? 'Cuestionario: ' + b.cuestionario_nombre + ' — Alias: ' + b.alias : b.cuestionario_nombre;
        htmlCopiar += `<option value="${index}" title="${escapeAttr(titleCopiar)}">${b.nombre_mostrar}</option>`;
    });
    if(elSel) elSel.innerHTML = htmlCopiar;
    
    if(elModal) elModal.style.display = 'block'; 
}

function toggleCopiarDesde() {
    const checked = document.getElementById('chkCopiarConfig').checked;
    document.getElementById('divCopiarDesde').style.display = checked ? 'block' : 'none';
}

function cerrarModal(id) {
    document.getElementById(id).style.display = 'none';
}

function confirmarEliminarReporte(id) {
    console.log('confirmarEliminarReporte called with id:', id);
    console.trace();
    document.getElementById('confirmTitle').innerText = 'Eliminar Concentrado';
    document.getElementById('confirmMsg').innerText = '¿Estás seguro de eliminar este concentrado? Esta acción no se puede deshacer.';
    document.getElementById('btnConfirmOk').onclick = function() {
        window.location.href = '?eliminar=' + id;
    };
    document.getElementById('modalConfirmar').style.display = 'flex';
}

function confirmarBloque() {
    let sel = document.getElementById('selCuestionario');
    let aliasEl = document.getElementById('txtAliasBloque');
    let chkEl = document.getElementById('chkCopiarConfig');
    let selCopiarEl = document.getElementById('selCopiarDesde');
    let modalEl = document.getElementById('modalBloque');
    
    let id = sel ? sel.value : '';
    let nombreReal = sel && sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].text : '';
    let alias = aliasEl ? aliasEl.value.trim() : '';

    let nuevoBloque = { cuestionario_id: id, cuestionario_nombre: nombreReal, alias: alias, nombre_mostrar: alias ? alias : nombreReal };
    
    // Verificar si copiar configuración
    const copiarCheck = chkEl ? chkEl.checked : false;
    const copiarDesdeIndex = selCopiarEl ? selCopiarEl.value : '';
    
    if (copiarCheck && copiarDesdeIndex !== "" && columnas.length > 0) {
        // Copiar configuraciones de celdas del bloque seleccionado
        let origenIndex = parseInt(copiarDesdeIndex);
        for (let i_col = 0; i_col < columnas.length; i_col++) {
            let keyOrigen = `${origenIndex}_${i_col}`;
            if (celdas[keyOrigen]) {
                celdas[`${bloques.length}_${i_col}`] = JSON.parse(JSON.stringify(celdas[keyOrigen]));
            }
        }
    }
    
    bloques.push(nuevoBloque); 
    if(modalEl) modalEl.style.display = 'none'; 
    renderTabla();
}

function renderTabla() {
    if(columnas.length === 0 && bloques.length === 0) {
        document.getElementById('cuerpoMatriz').innerHTML = '<tr><td style="padding: 40px; color: gray;">Agrega columnas y cuestionarios para comenzar...</td></tr>';
        return;
    }
    let head = '<th style="min-width:150px;">Cuestionarios</th>';
    columnas.forEach((c, idx) => {
        head += `<th>
            <div class="col-header" draggable="true" data-col-idx="${idx}">
                <span class="drag-col" title="Arrastrar para reorder">☰</span>
                <span class="col-header-text" onclick="editarNombreColumna(${idx})">${c}</span>
                <span class="edit-col" onclick="editarNombreColumna(${idx})" title="Editar nombre">✏️</span>
                <span class="del-col" data-action="del-col" data-idx="${idx}" title="Eliminar columna">×</span>
            </div>
        </th>`;
    });
    document.getElementById('filaCabeceras').innerHTML = head;
    
    // Agregar event listeners para drag & drop de columnas y filas
    setTimeout(() => {
        // Columnas
        document.querySelectorAll('.col-header[draggable="true"]').forEach(header => {
            header.addEventListener('dragstart', handleDragStart);
            header.addEventListener('dragover', handleDragOver);
            header.addEventListener('dragleave', handleDragLeave);
            header.addEventListener('drop', handleDrop);
            header.addEventListener('dragend', handleDragEnd);
        });
        // Filas (bloques/cuestionarios)
        document.querySelectorAll('tr[draggable="true"][data-bloque-idx]').forEach(row => {
            row.addEventListener('dragstart', handleRowDragStart);
            row.addEventListener('dragover', handleRowDragOver);
            row.addEventListener('dragleave', handleRowDragLeave);
            row.addEventListener('drop', handleRowDrop);
            row.addEventListener('dragend', handleRowDragEnd);
        });
    }, 0);

    let body = '';
    bloques.forEach((b, i_b) => {
        let titleBloque = b.alias ? 'Cuestionario: ' + b.cuestionario_nombre + ' — Alias: ' + b.alias : b.cuestionario_nombre;
        let attrsBloque = b.atributos || atributosBD;
        body += `<tr draggable="true" data-bloque-idx="${i_b}"><td class="row-header"><span class="drag-handle">☰</span><span class="row-header-text" title="${escapeAttr(titleBloque)}">${b.nombre_mostrar}</span> <span class="del-bloq" data-action="del-bloq" data-idx="${i_b}" title="Eliminar cuestionario">×</span></td>`;
        columnas.forEach((c, i_c) => {
            let key = `${i_b}_${i_c}`, conf = celdas[key];
            let clase = (conf && conf.tipo && conf.tipo !== 'VACIA') ? 'celda-config activa' : 'celda-config';

            let txt = '⚙️ Configurar';
            if (conf && conf.tipo && conf.tipo !== 'VACIA') {
                let tipoTxt = conf.tipo;
                // Get attribute name if available
                if (conf.attr) {
                    let attr = attrsBloque.find(a => a.id == conf.attr);
                    if (!attr) attr = atributosBD.find(a => a.id == conf.attr);
                    if (attr) {
                        tipoTxt += ' - ' + attr.nombre;
                    } else if (typeof conf.attr === 'string' && conf.attr !== 'true' && conf.attr !== 'false') {
                        tipoTxt += ' - ' + conf.attr;
                    }
                }
                // For formulas, show count
                if (conf.tipo === 'FORMULA' && conf.formula) {
                    tipoTxt += ' (' + conf.formula.length + ' vars)';
                }
                // For CONTADOR, show grouping and sum info
                if (conf.tipo === 'CONTADOR') {
                    let gCount = conf.agrupar ? conf.agrupar.length : 0;
                    let sCount = conf.sumar ? conf.sumar.length : 0;
                    tipoTxt += ' (ciclo+periodo+' + gCount + ' grp / ' + sCount + 'sum)';
                }
                // For ASIGNAR, show the fixed value
                if (conf.tipo === 'ASIGNAR' && conf.valor) {
                    let valMostrar = conf.valor.length > 15 ? conf.valor.substring(0, 15) + '...' : conf.valor;
                    tipoTxt += ' - ' + valMostrar;
                }
                txt = '✅ ' + tipoTxt;
            }
            
            body += `<td><div class="${clase}" data-row-name="${escapeAttr(b.nombre_mostrar)}" data-col-name="${escapeAttr(c)}" data-row-idx="${i_b}" data-col-idx="${i_c}" title="Fila: ${escapeAttr(b.nombre_mostrar)} | Columna: ${escapeAttr(c)}" onclick="abrirConfig(${i_b},${i_c})">${txt}</div></td>`;
        });
        body += `</tr>`;
    });
    document.getElementById('cuerpoMatriz').innerHTML = body;
}

// Variable para drag & drop
let draggedColIdx = null;

function editarNombreColumna(idx) {
    let headerSpan = document.querySelector(`.col-header[data-col-idx="${idx}"] .col-header-text`);
    if (!headerSpan) return;
    
    let nombreActual = columnas[idx];
    let input = document.createElement('input');
    input.type = 'text';
    input.className = 'col-header-input';
    input.value = nombreActual;
    input.style.width = Math.max(nombreActual.length * 8, 80) + 'px';
    
    headerSpan.innerHTML = '';
    headerSpan.appendChild(input);
    input.focus();
    input.select();
    
    let guardado = false;
    
    function guardar() {
        if (guardado) return;
        guardado = true;
        
        let nuevoNombre = input.value.trim();
        if (nuevoNombre && nuevoNombre !== nombreActual) {
            columnas[idx] = nuevoNombre;
            renderTabla();
            showToast("Columna renombrada a: " + nuevoNombre);
        } else {
            renderTabla();
        }
    }
    
    input.addEventListener('blur', guardar);
    input.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            guardar();
        } else if (e.key === 'Escape') {
            guardado = true;
            renderTabla();
        }
    });
}

function handleDragStart(e) {
    draggedColIdx = parseInt(e.currentTarget.getAttribute('data-col-idx'));
    e.currentTarget.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', draggedColIdx);
}

function handleDragOver(e) {
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
    let colIdx = parseInt(e.currentTarget.getAttribute('data-col-idx'));
    if (colIdx !== draggedColIdx) {
        e.currentTarget.classList.add('drag-over');
    }
}

function handleDragLeave(e) {
    e.currentTarget.classList.remove('drag-over');
}

function handleDrop(e) {
    e.preventDefault();
    e.currentTarget.classList.remove('drag-over');
    let targetColIdx = parseInt(e.currentTarget.getAttribute('data-col-idx'));
    
    if (draggedColIdx !== null && targetColIdx !== draggedColIdx) {
        // Reordenar columnas
        let colName = columnas[draggedColIdx];
        let newCeldas = {};
        
        // Reordenar el array de columnas
        columnas.splice(draggedColIdx, 1);
        columnas.splice(targetColIdx, 0, colName);
        
        // Reordenar las celdas correspondientemente
        Object.keys(celdas).forEach(key => {
            let [b, c] = key.split('_').map(Number);
            let newC = c;
            
            if (c === draggedColIdx) {
                newC = targetColIdx;
            } else if (draggedColIdx < targetColIdx) {
                if (c > draggedColIdx && c <= targetColIdx) {
                    newC = c - 1;
                }
            } else {
                if (c >= targetColIdx && c < draggedColIdx) {
                    newC = c + 1;
                }
            }
            
            newCeldas[`${b}_${newC}`] = celdas[key];
        });
        
        celdas = newCeldas;
        renderTabla();
        showToast("Columna reordenada");
    }
}

function handleDragEnd(e) {
    e.currentTarget.classList.remove('dragging');
    document.querySelectorAll('.col-header').forEach(h => h.classList.remove('drag-over'));
    draggedColIdx = null;
}

// Variables para drag & drop de filas
let draggedRowIdx = null;

function handleRowDragStart(e) {
    draggedRowIdx = parseInt(e.currentTarget.getAttribute('data-bloque-idx'));
    e.currentTarget.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', draggedRowIdx);
}

function handleRowDragOver(e) {
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
    let rowIdx = parseInt(e.currentTarget.getAttribute('data-bloque-idx'));
    if (rowIdx !== draggedRowIdx) {
        e.currentTarget.classList.add('drag-over');
    }
}

function handleRowDragLeave(e) {
    e.currentTarget.classList.remove('drag-over');
}

function handleRowDrop(e) {
    e.preventDefault();
    e.currentTarget.classList.remove('drag-over');
    let targetRowIdx = parseInt(e.currentTarget.getAttribute('data-bloque-idx'));
    
    if (draggedRowIdx !== null && targetRowIdx !== draggedRowIdx) {
        // Reordenar bloques
        let bloqueObj = bloques[draggedRowIdx];
        let newCeldas = {};
        
        // Reordenar el array de bloques
        bloques.splice(draggedRowIdx, 1);
        bloques.splice(targetRowIdx, 0, bloqueObj);
        
        // Reordenar las celdas correspondientemente
        Object.keys(celdas).forEach(key => {
            let [b, c] = key.split('_').map(Number);
            let newB = b;
            
            if (b === draggedRowIdx) {
                newB = targetRowIdx;
            } else if (draggedRowIdx < targetRowIdx) {
                if (b > draggedRowIdx && b <= targetRowIdx) {
                    newB = b - 1;
                }
            } else {
                if (b >= targetRowIdx && b < draggedRowIdx) {
                    newB = b + 1;
                }
            }
            
            newCeldas[`${newB}_${c}`] = celdas[key];
        });
        
        celdas = newCeldas;
        renderTabla();
        showToast("Cuestionario reordenado");
    }
}

function handleRowDragEnd(e) {
    e.currentTarget.classList.remove('dragging');
    document.querySelectorAll('tr[data-bloque-idx]').forEach(r => r.classList.remove('drag-over'));
    draggedRowIdx = null;
}

function abrirConfig(b, c) {
    celdaActiva = {b: b, c: c};
    atributosBloqueActivo = (bloques[b] && bloques[b].atributos) ? bloques[b].atributos : null;
    actualizarDatalistAtributos();
    document.getElementById('modalTitle').innerText = `Configurando: ${columnas[c]} en ${bloques[b].nombre_mostrar}`;
    document.getElementById('tipoConfig').value = 'VACIA';
    document.getElementById('contenedorFormulas').innerHTML = '';
    
    document.getElementById('attrDirecto').value = '';
    document.getElementById('valorAsignado').value = '';
    document.getElementById('attrCondicion').value = '';
    document.getElementById('crEnum').value = '';
    document.getElementById('crCuestDest').value = '';
    document.getElementById('crOrig').value = '';
    document.getElementById('crDest').value = '';
    
    document.getElementById('cruceDevolverContainer').innerHTML = '';
    
    document.getElementById('crbdCuestDest').value = '';
    document.getElementById('crbdOrig').value = '';
    document.getElementById('crbdDest').value = '';
    document.getElementById('cruceBDDevolverContainer').innerHTML = '';
    
    document.getElementById('contadorAgruparContainer').innerHTML = '';
    document.getElementById('contadorSumarContainer').innerHTML = '';
    document.getElementById('contadorFiltrosContainer').innerHTML = '';
    document.getElementById('contenedorCondicionesMulti').innerHTML = '';
    document.getElementById('contenedorCondicionesMulti').innerHTML = '';
    
    let conf = celdas[`${b}_${c}`];
    if(conf) {
        document.getElementById('tipoConfig').value = conf.tipo || 'VACIA';
        cambiarSeccion();
        
        function getAttrNameById(id) {
            if(!id) return '';
            let idStr = String(id);
            let idNum = Number(id);
            let lista = getAtributosActivos();
            let attr = lista.find(a => String(a.id) === idStr || a.id === idNum);
            if (attr) return attr.nombre;
            attr = atributosBD.find(a => String(a.id) === idStr || a.id === idNum);
            return attr ? attr.nombre : (typeof id === 'string' ? id : '');
        }
        
        if(conf.tipo === 'ASIGNAR') {
            document.getElementById('valorAsignado').value = conf.valor || '';
        }
        if(conf.tipo === 'DIRECTO') {
            document.getElementById('attrDirecto').value = getAttrNameById(conf.attr);
        }
        if(conf.tipo === 'CONDICION') {
            document.getElementById('attrCondicion').value = getAttrNameById(conf.attr); 
            document.getElementById('opCondicion').value = conf.op || '';
            document.getElementById('valCondicion').value = conf.val || ''; 
            document.getElementById('resVerdadero').value = conf.resVer || ''; 
            document.getElementById('resFalso').value = conf.resFal || '';
        }
        if(conf.tipo === 'FORMULA' && conf.formula) {
            conf.formula.forEach(f => agregarFilaFormula(f.op, getAttrNameById(f.attr)));
        }
        if(conf.tipo === 'CRUCE') {
            console.log('CRUCE conf to load:', JSON.stringify(conf));
            document.getElementById('crEnum').value = getAttrNameById(conf.cr_enum); 
            document.getElementById('crCuestDest').value = conf.cr_cuest || '';
            document.getElementById('crOrig').value = getAttrNameById(conf.cr_orig); 
            document.getElementById('crDest').value = getAttrNameById(conf.cr_dest); 
            document.getElementById('cruceDevolverContainer').innerHTML = '';
            console.log('cr_devolver value:', conf.cr_devolver, 'type:', typeof conf.cr_devolver);
            if(conf.cr_devolver && Array.isArray(conf.cr_devolver) && conf.cr_devolver.length > 0) {
                console.log('CRUCE - iterating cr_devolver items:', conf.cr_devolver);
                conf.cr_devolver.forEach((id, idx) => {
                    console.log('CRUCE - calling agregarFilaCruceDevolver with id:', id, 'idx:', idx);
                    agregarFilaCruceDevolver(id);
                });
            }
        }
        if(conf.tipo === 'CRUCE_BD') {
            document.getElementById('crbdCuestDest').value = conf.cr_cuest || '';
            document.getElementById('crbdOrig').value = getAttrNameById(conf.cr_orig); 
            document.getElementById('crbdDest').value = getAttrNameById(conf.cr_dest); 
            document.getElementById('cruceBDDevolverContainer').innerHTML = '';
            if(conf.cr_devolver && Array.isArray(conf.cr_devolver) && conf.cr_devolver.length > 0) {
                conf.cr_devolver.forEach((id) => {
                    agregarFilaCruceBDDevolver(id);
                });
            }
        }
        if(conf.tipo === 'CRUCE_CONDICIONAL') {
            if(conf.pregunta) {
                document.getElementById('ccCuest').value = conf.pregunta.cuestionario_id || '';
            }
            document.getElementById('ccPreguntaContainer').innerHTML = '';
            if(conf.pregunta && conf.pregunta.condiciones && Array.isArray(conf.pregunta.condiciones)) {
                conf.pregunta.condiciones.forEach(c => agregarCondicionPregunta(c.attr || '', c.op || 'ES_IGUAL_A', c.val || ''));
            }
            document.getElementById('ccEnum').value = getAttrNameById(conf.cr_enum);
            document.getElementById('ccCuestDest').value = conf.cr_cuest || '';
            document.getElementById('ccOrig').value = getAttrNameById(conf.cr_orig);
            document.getElementById('ccDest').value = getAttrNameById(conf.cr_dest);
            document.getElementById('ccDevolverContainer').innerHTML = '';
            if(conf.cr_devolver && Array.isArray(conf.cr_devolver)) {
                conf.cr_devolver.forEach(id => agregarFilaCCDevolver(id));
            }
            document.getElementById('ccCondicionesContainer').innerHTML = '';
            if(conf.condiciones && Array.isArray(conf.condiciones)) {
                conf.condiciones.forEach(c => agregarCondicionCC(c.attr || '', c.op || 'ES_IGUAL_A', c.val || ''));
            }
        }
        if(conf.tipo === 'CONTADOR') {
            document.getElementById('contadorAgruparContainer').innerHTML = '';
            document.getElementById('contadorSumarContainer').innerHTML = '';
            document.getElementById('contadorFiltrosContainer').innerHTML = '';
            if(conf.agrupar && Array.isArray(conf.agrupar)) {
                conf.agrupar.forEach(id => agregarFilaAgrupar(id));
            }
            if(conf.sumar && Array.isArray(conf.sumar)) {
                conf.sumar.forEach(id => agregarFilaSumar(id));
            }
            if(conf.contador_filtros && Array.isArray(conf.contador_filtros)) {
                conf.contador_filtros.forEach(f => agregarFilaFiltroContador(f.var || '', f.val || ''));
            }
        }
        if(conf.tipo === 'CONDICION_MULTIPLE') {
            document.getElementById('contenedorCondicionesMulti').innerHTML = '';
            if(conf.condiciones && Array.isArray(conf.condiciones)) {
                conf.condiciones.forEach((cond, idx) => {
                    agregarCondicionMulti(cond);
                });
            }
        }
    }
    if(document.getElementById('contenedorFormulas').innerHTML === '') agregarFilaFormula();
    if(document.getElementById('contenedorCondicionesMulti').innerHTML === '') agregarCondicionMulti();
    cambiarSeccion(); 
    document.getElementById('modalConfig').style.display = 'block';
}

function cambiarSeccion() {
    let t = document.getElementById('tipoConfig').value;
    document.getElementById('secDirecto').style.display = t === 'DIRECTO' ? 'block' : 'none';
    document.getElementById('secAsignar').style.display = t === 'ASIGNAR' ? 'block' : 'none';
    document.getElementById('secFormula').style.display = t === 'FORMULA' ? 'block' : 'none';
    document.getElementById('secCondicion').style.display = t === 'CONDICION' ? 'block' : 'none';
    document.getElementById('secCondicionMultiple').style.display = t === 'CONDICION_MULTIPLE' ? 'block' : 'none';
    document.getElementById('secCruce').style.display = t === 'CRUCE' ? 'block' : 'none';
    document.getElementById('secCruceBD').style.display = t === 'CRUCE_BD' ? 'block' : 'none';
    document.getElementById('secCruceCondicional').style.display = t === 'CRUCE_CONDICIONAL' ? 'block' : 'none';
    document.getElementById('secContador').style.display = t === 'CONTADOR' ? 'block' : 'none';

    let tiposGrandes = ['CRUCE', 'CRUCE_BD', 'CRUCE_CONDICIONAL', 'CONTADOR', 'FORMULA', 'CONDICION'];
    let tiposExtraGrande = ['CRUCE_CONDICIONAL'];
    let modalContent = document.querySelector('#modalConfig .modal-content');
    if(tiposGrandes.includes(t)) {
        modalContent.classList.add('seccion-grande');
    } else {
        modalContent.classList.remove('seccion-grande');
    }
    if(tiposExtraGrande.includes(t)) {
        modalContent.style.width = '920px';
    } else if(tiposGrandes.includes(t)) {
        modalContent.style.width = '760px';
    } else {
        modalContent.style.width = '420px';
    }
}

function agregarCondicionMulti(cond) {
    if(typeof cond === 'undefined') cond = null;
    let container = document.getElementById('contenedorCondicionesMulti');
    let div = document.createElement('div');
    div.style.cssText = 'background:#fff; padding:8px; border-radius:4px; border:1px solid #ffe0b2; display:flex; flex-wrap:wrap; gap:5px; align-items:center;';
    
    let attrVal = '';
    if(cond && cond.attr) {
        if(typeof cond.attr === 'number') {
            var found = atributosBD.find(function(a){ return String(a.id) === String(cond.attr); });
            attrVal = found ? found.nombre : String(cond.attr);
        } else {
            attrVal = cond.attr;
        }
    }
    let opVal = cond && cond.op ? cond.op : 'CONTIENE';
    let valVal = cond && cond.val ? cond.val : '';
    let resVal = cond && cond.res ? cond.res : '';
    
    function sel(opt) { return opVal===opt ? ' selected' : ''; }
    
    div.innerHTML = '<input type="text" class="attr-multi" list="datalistAtributos" value="' + attrVal + '" placeholder="Variable" style="flex:2; min-width:100px; padding:6px;">' +
        '<select class="op-multi" style="flex:1; min-width:80px; padding:6px;">' +
        '<option value="CONTIENE"' + sel('CONTIENE') + '>Contiene</option>' +
        '<option value="ES_IGUAL_A"' + sel('ES_IGUAL_A') + '>Es igual</option>' +
        '<option value="NO_CONTIENE"' + sel('NO_CONTIENE') + '>No contiene</option>' +
        '<option value="EMPIEZA_CON"' + sel('EMPIEZA_CON') + '>Empieza con</option>' +
        '<option value="TERMINA_CON"' + sel('TERMINA_CON') + '>Termina con</option>' +
        '<option value="MAYOR_QUE"' + sel('MAYOR_QUE') + '>Mayor que</option>' +
        '<option value="MENOR_QUE"' + sel('MENOR_QUE') + '>Menor que</option>' +
        '<option value="ES_DIFERENTE_A"' + sel('ES_DIFERENTE_A') + '>Es diferente a</option>' +
        '</select>' +
        '<input type="text" class="val-multi" value="' + valVal + '" placeholder="Valor" style="flex:2; min-width:80px; padding:6px;">' +
        '<input type="text" class="res-multi" value="' + resVal + '" placeholder="Resultado" style="flex:2; min-width:80px; padding:6px;">' +
        '<button type="button" onclick="this.parentElement.remove()" class="btn btn-red btn-sm" style="padding:0; width:28px; height:32px; font-size:14px;">x</button>';
    container.appendChild(div);
}

function agregarFilaFormula(op = '+', attr = '') {
    let attrName = attr;
    if(attr && typeof attr === 'number') {
        let found = atributosBD.find(a => a.id === attr);
        attrName = found ? found.nombre : '';
    }
    let div = document.createElement('div');
    div.className = 'formula-row';
    div.innerHTML = `
        <select class="op" style="width:50px; height:32px; padding:4px; border:1px solid #ddd; border-radius:4px; font-size:13px;">
            <option value="+" ${op==='+'?'selected':''}>+</option>
            <option value="-" ${op==='-'?'selected':''}>-</option>
        </select>
        <input type="text" class="attr" list="datalistAtributos" value="${attrName}" placeholder="Escribe para buscar..." style="flex:1; height:32px; padding:6px 10px; border:1px solid #ddd; border-radius:4px; font-size:12px; box-sizing:border-box;">
        <button type="button" class="btn btn-red btn-sm" onclick="this.parentElement.remove()">✕</button>
    `;
    document.getElementById('contenedorFormulas').appendChild(div);
}

function agregarFilaAgrupar(attr = '') {
    let attrName = '';
    if(attr && typeof attr === 'string') {
        attrName = attr;
    }
    let div = document.createElement('div');
    div.className = 'formula-row';
    div.innerHTML = `
        <input type="text" class="attr-agrupar" list="datalistAtributos" value="${attrName}" placeholder="Escribe para buscar..." style="flex:1;padding:8px;border:1px solid #ddd;border-radius:4px;">
        <button type="button" class="btn btn-red btn-sm" onclick="this.parentElement.remove()">✕</button>
    `;
    document.getElementById('contadorAgruparContainer').appendChild(div);
}

function agregarFilaSumar(attr = '') {
    let attrName = attr;
    if(attr && typeof attr === 'number') {
        let found = atributosBD.find(a => a.id == attr);
        attrName = found ? found.nombre : '';
    }
    let div = document.createElement('div');
    div.className = 'formula-row';
    div.innerHTML = `
        <select class="op" style="width:60px;">
            <option value="+">+</option>
        </select>
        <input type="text" class="attr-sumar" list="datalistAtributos" value="${attrName}" placeholder="Escribe para buscar..." style="flex:1;padding:8px;border:1px solid #ddd;border-radius:4px;">
        <button type="button" class="btn btn-red btn-sm" onclick="this.parentElement.remove()">✕</button>
    `;
    document.getElementById('contadorSumarContainer').appendChild(div);
}

function agregarFilaFiltroContador(variable = '', valor = '') {
    let div = document.createElement('div');
    div.className = 'formula-row filtro-contador-row';
    div.style.cssText = 'display:flex; gap:6px; align-items:center; margin-bottom:6px;';
    div.innerHTML = `
        <input type="text" class="filtro-var" list="datalistAtributos" value="${variable.replace(/"/g,'&quot;')}" placeholder="Variable (ej. SUBNIVEL)" style="flex:1;padding:8px;border:1px solid #ddd;border-radius:4px;">
        <span style="color:#666; font-weight:600;">=</span>
        <input type="text" class="filtro-val" value="${valor.replace(/"/g,'&quot;')}" placeholder="Valor (ej. CEBAS)" style="flex:1;padding:8px;border:1px solid #ddd;border-radius:4px;">
        <button type="button" class="btn btn-red btn-sm" onclick="this.parentElement.remove()">✕</button>
    `;
    document.getElementById('contadorFiltrosContainer').appendChild(div);
}

function agregarFilaCruceDevolver(attr = '') {
    let attrName = '';
    if(attr) {
        let found = atributosBD.find(a => String(a.id) === String(attr));
        attrName = found ? found.nombre : '';
    }
    let div = document.createElement('div');
    div.className = 'formula-row';
    div.innerHTML = `
        <input type="text" class="attr-cruce-dev" list="datalistAtributos" value="${attrName}" placeholder="Escribe para buscar..." style="flex:1;padding:8px;border:1px solid #ddd;border-radius:4px;">
        <button type="button" class="btn btn-red btn-sm" onclick="this.parentElement.remove()">✕</button>
    `;
    document.getElementById('cruceDevolverContainer').appendChild(div);
}

function agregarFilaCruceBDDevolver(attr = '') {
    let attrName = '';
    if(attr) {
        let found = atributosBD.find(a => String(a.id) === String(attr));
        attrName = found ? found.nombre : '';
    }
    let div = document.createElement('div');
    div.className = 'formula-row';
    div.innerHTML = `
        <input type="text" class="attr-crbd-dev" list="datalistAtributos" value="${attrName}" placeholder="Escribe para buscar..." style="flex:1;padding:8px;border:1px solid #ddd;border-radius:4px;">
        <button type="button" class="btn btn-red btn-sm" onclick="this.parentElement.remove()">✕</button>
    `;
    document.getElementById('cruceBDDevolverContainer').appendChild(div);
}

function agregarFilaCCDevolver(attr = '') {
    let attrName = '';
    if(attr) {
        let found = atributosBD.find(a => String(a.id) === String(attr));
        attrName = found ? found.nombre : '';
    }
    let div = document.createElement('div');
    div.className = 'formula-row';
    div.style.cssText = 'display:flex; gap:4px; align-items:center; margin-bottom:4px;';
    div.innerHTML = `
        <input type="text" class="attr-cc-dev" list="datalistAtributos" value="${attrName}" placeholder="Variable a sumar" style="flex:1;padding:5px;border:1px solid #ddd;border-radius:3px;font-size:11px;">
        <button type="button" class="btn btn-red btn-sm" style="padding:2px 6px; font-size:10px;" onclick="this.parentElement.remove()">✕</button>
    `;
    document.getElementById('ccDevolverContainer').appendChild(div);
}

function agregarCondicionCC(attr = '', op = 'ES_IGUAL_A', val = '') {
    let attrName = attr;
    if(attr) {
        let found = atributosBD.find(a => String(a.id) === String(attr));
        attrName = found ? found.nombre : attr;
    }
    let div = document.createElement('div');
    div.className = 'formula-row cc-cond-row';
    div.style.cssText = 'display:grid; grid-template-columns:1.4fr 0.8fr 1fr auto; gap:3px; align-items:center; margin-bottom:4px;';
    div.innerHTML = `
        <input type="text" class="cc-cond-attr" list="datalistAtributos" value="${attrName}" placeholder="Variable" style="width:100%; height:24px; padding:3px 5px; border:1px solid #ddd; border-radius:3px; font-size:10px; box-sizing:border-box;">
        <select class="cc-cond-op" style="width:100%; height:24px; padding:3px 5px; border:1px solid #ddd; border-radius:3px; font-size:10px; box-sizing:border-box;">
            <option value="CONTIENE" ${op==='CONTIENE'?'selected':''}>Contiene</option>
            <option value="ES_IGUAL_A" ${op==='ES_IGUAL_A'?'selected':''}>Es igual</option>
            <option value="NO_CONTIENE" ${op==='NO_CONTIENE'?'selected':''}>No contiene</option>
            <option value="EMPIEZA_CON" ${op==='EMPIEZA_CON'?'selected':''}>Empieza con</option>
            <option value="TERMINA_CON" ${op==='TERMINA_CON'?'selected':''}>Termina con</option>
            <option value="MAYOR_QUE" ${op==='MAYOR_QUE'?'selected':''}>Mayor que</option>
            <option value="MENOR_QUE" ${op==='MENOR_QUE'?'selected':''}>Menor que</option>
            <option value="ES_DIFERENTE_A" ${op==='ES_DIFERENTE_A'?'selected':''}>Es diferente a</option>
        </select>
        <input type="text" class="cc-cond-val" value="${val}" placeholder="Valor" style="width:100%; height:24px; padding:3px 5px; border:1px solid #ddd; border-radius:3px; font-size:10px; box-sizing:border-box;">
        <button type="button" class="btn btn-red btn-sm" style="padding:0; width:24px; height:24px; font-size:12px;" onclick="this.parentElement.remove()">✕</button>
    `;
    document.getElementById('ccCondicionesContainer').appendChild(div);
}

function agregarCondicionPregunta(attr = '', op = 'ES_IGUAL_A', val = '') {
    let attrName = attr;
    if(attr) {
        let found = atributosBD.find(a => String(a.id) === String(attr));
        attrName = found ? found.nombre : attr;
    }
    let div = document.createElement('div');
    div.className = 'formula-row cc-preg-row';
    div.style.cssText = 'display:grid; grid-template-columns:1.4fr 0.8fr 1fr auto; gap:3px; align-items:center; margin-bottom:4px;';
    div.innerHTML = `
        <input type="text" class="cc-preg-attr" list="datalistAtributos" value="${attrName}" placeholder="Variable" style="width:100%; height:24px; padding:3px 5px; border:1px solid #ddd; border-radius:3px; font-size:10px; box-sizing:border-box;">
        <select class="cc-preg-op" style="width:100%; height:24px; padding:3px 5px; border:1px solid #ddd; border-radius:3px; font-size:10px; box-sizing:border-box;">
            <option value="CONTIENE" ${op==='CONTIENE'?'selected':''}>Contiene</option>
            <option value="ES_IGUAL_A" ${op==='ES_IGUAL_A'?'selected':''}>Es igual</option>
            <option value="NO_CONTIENE" ${op==='NO_CONTIENE'?'selected':''}>No contiene</option>
            <option value="EMPIEZA_CON" ${op==='EMPIEZA_CON'?'selected':''}>Empieza con</option>
            <option value="TERMINA_CON" ${op==='TERMINA_CON'?'selected':''}>Termina con</option>
            <option value="MAYOR_QUE" ${op==='MAYOR_QUE'?'selected':''}>Mayor que</option>
            <option value="MENOR_QUE" ${op==='MENOR_QUE'?'selected':''}>Menor que</option>
            <option value="ES_DIFERENTE_A" ${op==='ES_DIFERENTE_A'?'selected':''}>Es diferente a</option>
        </select>
        <input type="text" class="cc-preg-val" value="${val}" placeholder="Valor" style="width:100%; height:24px; padding:3px 5px; border:1px solid #ddd; border-radius:3px; font-size:10px; box-sizing:border-box;">
        <button type="button" class="btn btn-red btn-sm" style="padding:2px 6px; font-size:10px;" onclick="this.parentElement.remove()">✕</button>
    `;
    document.getElementById('ccPreguntaContainer').appendChild(div);
}

function guardarCelda() {
    let t = document.getElementById('tipoConfig').value, conf = { tipo: t };
    
    function getAttrIdByName(name) {
        if(!name) return null;
        let lista = getAtributosActivos();
        let attr = lista.find(a => a.nombre === name);
        if (attr) return attr.id;
        attr = atributosBD.find(a => a.nombre === name);
        return attr ? attr.id : name;
    }
    
    if(t === 'DIRECTO') conf.attr = getAttrIdByName(document.getElementById('attrDirecto').value);
    if(t === 'ASIGNAR') conf.valor = document.getElementById('valorAsignado').value;
    if(t === 'CONDICION') {
        conf.attr = getAttrIdByName(document.getElementById('attrCondicion').value); 
        conf.op = document.getElementById('opCondicion').value;
        conf.val = document.getElementById('valCondicion').value; 
        conf.resVer = document.getElementById('resVerdadero').value; 
        conf.resFal = document.getElementById('resFalso').value;
    }
    if(t === 'FORMULA') {
        conf.formula =[]; 
        document.querySelectorAll('.formula-row').forEach(row => {
            let at = row.querySelector('.attr').value; 
            if(at) conf.formula.push({ op: row.querySelector('.op').value, attr: getAttrIdByName(at) });
        });
    }
    if(t === 'CONDICION_MULTIPLE') {
        conf.condiciones = [];
        document.querySelectorAll('#contenedorCondicionesMulti > div').forEach(row => {
            let attrInput = row.querySelector('.attr-multi');
            let opSelect = row.querySelector('.op-multi');
            let valInput = row.querySelector('.val-multi');
            let resInput = row.querySelector('.res-multi');
            if(attrInput && opSelect && valInput && resInput) {
                let attrVal = attrInput.value.trim();
                let opVal = opSelect.value;
                let valVal = valInput.value.trim();
                let resVal = resInput.value.trim();
                if(attrVal) {
                    conf.condiciones.push({ attr: attrVal, op: opVal, val: valVal, res: resVal });
                }
            }
        });
    }
    if(t === 'CRUCE') {
        conf.cr_enum = getAttrIdByName(document.getElementById('crEnum').value); 
        conf.cr_cuest = document.getElementById('crCuestDest').value;
        conf.cr_orig = getAttrIdByName(document.getElementById('crOrig').value); 
        conf.cr_dest = getAttrIdByName(document.getElementById('crDest').value); 
        conf.cr_devolver = [];
        document.querySelectorAll('#cruceDevolverContainer .attr-cruce-dev').forEach(input => {
            let val = input.value.trim();
            if(val) {
                conf.cr_devolver.push(getAttrIdByName(val));
            }
        });
    }
    if(t === 'CRUCE_BD') {
        conf.cr_cuest = document.getElementById('crbdCuestDest').value;
        conf.cr_orig = getAttrIdByName(document.getElementById('crbdOrig').value); 
        conf.cr_dest = getAttrIdByName(document.getElementById('crbdDest').value); 
        conf.cr_devolver = [];
        document.querySelectorAll('#cruceBDDevolverContainer .attr-crbd-dev').forEach(input => {
            let val = input.value.trim();
            if(val) {
                conf.cr_devolver.push(getAttrIdByName(val));
            }
        });
    }
    if(t === 'CRUCE_CONDICIONAL') {
        conf.pregunta = {
            cuestionario_id: document.getElementById('ccCuest').value || null,
            condiciones: []
        };
        document.querySelectorAll('#ccPreguntaContainer .cc-preg-row').forEach(row => {
            let attr = row.querySelector('.cc-preg-attr').value.trim();
            let op = row.querySelector('.cc-preg-op').value;
            let val = row.querySelector('.cc-preg-val').value;
            if(attr) conf.pregunta.condiciones.push({ attr: getAttrIdByName(attr), op, val });
        });
        conf.cr_enum = getAttrIdByName(document.getElementById('ccEnum').value);
        conf.cr_cuest = document.getElementById('ccCuestDest').value;
        conf.cr_orig = getAttrIdByName(document.getElementById('ccOrig').value);
        conf.cr_dest = getAttrIdByName(document.getElementById('ccDest').value);
        conf.cr_devolver = [];
        document.querySelectorAll('#ccDevolverContainer .attr-cc-dev').forEach(input => {
            let val = input.value.trim();
            if(val) conf.cr_devolver.push(getAttrIdByName(val));
        });
        conf.condiciones = [];
        document.querySelectorAll('#ccCondicionesContainer .cc-cond-row').forEach(row => {
            let attr = row.querySelector('.cc-cond-attr').value.trim();
            let op = row.querySelector('.cc-cond-op').value;
            let val = row.querySelector('.cc-cond-val').value;
            if(attr) conf.condiciones.push({ attr: getAttrIdByName(attr), op, val });
        });
    }
    if(t === 'CONTADOR') {
        conf.agrupar = [];
        conf.sumar = [];
        conf.contador_filtros = [];
        document.querySelectorAll('#contadorAgruparContainer .formula-row').forEach(row => {
            let input = row.querySelector('.attr-agrupar');
            if(input) {
                let val = input.value.trim();
                if(val) {
                    conf.agrupar.push(val);
                }
            }
        });
        document.querySelectorAll('#contadorSumarContainer .attr-sumar').forEach(input => {
            let val = input.value.trim();
            if(val) {
                conf.sumar.push(val);
            }
        });
        document.querySelectorAll('#contadorFiltrosContainer .filtro-contador-row').forEach(row => {
            let v = row.querySelector('.filtro-var').value.trim();
            let x = row.querySelector('.filtro-val').value.trim();
            if(v && x) conf.contador_filtros.push({var: v, val: x});
        });
    }
    celdas[`${celdaActiva.b}_${celdaActiva.c}`] = conf;
    document.getElementById('modalConfig').style.display = 'none'; 
    renderTabla();
}

function guardarReporte() {
    let nombre = document.getElementById('nombreReporte').value;
    if(!nombre || columnas.length === 0 || bloques.length === 0) { showToast("Ponle nombre al reporte y agrega columnas/cuestionarios.", "error"); return; }
    
    // Mostrar spinner y deshabilitar botón
    let btnGuardar = document.querySelector('button[onclick="guardarReporte()"]');
    if(btnGuardar) {
        btnGuardar.disabled = true;
        btnGuardar.innerHTML = '<span style="display:inline-block;animation:spin 1s linear infinite;">⏳</span> Guardando...';
    }
    document.getElementById('loadingOverlay').style.display = 'flex';
    
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 240000);
    
    fetch('guardar_reporte.php', {
        method: 'POST', 
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ 
            reporte_id: reporteIdActual, 
            nombre_reporte: nombre, 
            columnas: columnas, 
            bloques: bloques, 
            celdas: celdas 
        }),
        signal: controller.signal
    }).then(res => {
        clearTimeout(timeoutId);
        if (!res.ok) {
            return res.text().then(text => {
                throw new Error('HTTP ' + res.status + ': ' + text);
            });
        }
        return res.text().then(text => {
            try {
                return JSON.parse(text);
            } catch(e) {
                throw new Error('JSON inválido: ' + text.substring(0, 200));
            }
        });
    }).then(res => {
        document.getElementById('loadingOverlay').style.display = 'none';
        if(btnGuardar) {
            btnGuardar.disabled = false;
            btnGuardar.innerHTML = '💾 Guardar';
        }
        if(res.status === 'success') {
            showToast(res.message || "Guardado correctamente");
            if(!reporteIdActual) window.location.href = "?id=" + res.id;
        }
        else showToast("Error: " + res.message, "error");
    }).catch(e => {
        clearTimeout(timeoutId);
        document.getElementById('loadingOverlay').style.display = 'none';
        if(btnGuardar) {
            btnGuardar.disabled = false;
            btnGuardar.innerHTML = '💾 Guardar';
        }
        showToast("Error: " + e.message, "error");
        console.error('Error completo:', e);
    });
}

(function initCellLocator() {
    var locRow = document.getElementById('locRow');
    var locCol = document.getElementById('locCol');
    if(!locRow || !locCol) return;

    function highlight(rowIdx, colIdx) {
        document.querySelectorAll('.celda-config.highlighted').forEach(el => el.classList.remove('highlighted'));
        document.querySelectorAll('.col-header.highlighted, .row-header.highlighted').forEach(el => el.classList.remove('highlighted'));
        if(rowIdx === null || colIdx === null) return;
        var cell = document.querySelector('.celda-config[data-row-idx="' + rowIdx + '"][data-col-idx="' + colIdx + '"]');
        if(cell) cell.classList.add('highlighted');
        var colH = document.querySelector('.col-header[data-col-idx="' + colIdx + '"]');
        if(colH) colH.classList.add('highlighted');
        var rowH = document.querySelector('tr[data-bloque-idx="' + rowIdx + '"] .row-header');
        if(rowH) rowH.classList.add('highlighted');
    }

    document.getElementById('matriz').addEventListener('mouseover', function(e) {
        var cell = e.target.closest('.celda-config');
        if(!cell) return;
        locRow.textContent = cell.dataset.rowName || '—';
        locCol.textContent = cell.dataset.colName || '—';
        highlight(parseInt(cell.dataset.rowIdx), parseInt(cell.dataset.colIdx));
    });
    document.getElementById('matriz').addEventListener('mouseleave', function() {
        locRow.textContent = '—';
        locCol.textContent = '—';
        highlight(null, null);
    });
})();
</script>

<div class="toast-container" id="toastContainer"></div>

<script>
function showToast(message, type = 'success') {
    const container = document.getElementById('toastContainer');
    const toast = document.createElement('div');
    toast.className = 'toast ' + type;
    toast.innerHTML = '<span class="toast-icon">' + (type === 'success' ? '✅' : '❌') + '</span><span>' + message + '</span>';
    container.appendChild(toast);
    setTimeout(() => { toast.style.opacity = '0'; setTimeout(() => toast.remove(), 300); }, 3000);
}
</script>
</body>
</html>