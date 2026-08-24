<?php
include(__DIR__ . "/../includes/auth.php");
include(__DIR__ . "/../includes/cache_helper.php");

function limpiar_columna($col) {
    $col = preg_replace('/^\xEF\xBB\xBF/', '', $col);
    $col = trim($col);
    $col = str_replace(["\r", "\n", "\t"], '', $col);
    return strtoupper($col);
}

function atributo_excluido($nombre) {
    $limpia = limpiar_columna($nombre);
    return $limpia === '' || $limpia === 'CV_CCT';
}

$msg = "";
$msg_type = "";
$result = null;
$locked_estado = !$es_admin && $estado_id ? true : false;
$default_estado_nombre = $locked_estado ? $nombre_estado : '';

if($_SERVER["REQUEST_METHOD"] == "POST") {
    header('Content-Type: application/json');
    
    $estado_nom = trim($_POST['estado']);
    $cuestionario_id = (int)$_POST['cuestionario_id'];
    $periodo_id = (int)$_POST['periodo_id'];
    $ciclo_id = (int)$_POST['ciclo_id'];
    
    if(empty($estado_nom) || $cuestionario_id == 0 || $periodo_id == 0 || $ciclo_id == 0) {
        echo json_encode(['success' => false, 'message' => 'Todos los campos son obligatorios']);
        exit;
    }
    
    if(!isset($_FILES['archivo']) || $_FILES['archivo']['error'] != 0) {
        echo json_encode(['success' => false, 'message' => 'Error al subir el archivo']);
        exit;
    }
    
    ini_set('max_execution_time', 1800);
    set_time_limit(1800);
    
    $db->begin_transaction();
    try {
        $db->query("INSERT IGNORE INTO estados (nombre) VALUES ('$estado_nom')");
        $estado_id = $db->query("SELECT id FROM estados WHERE nombre = '$estado_nom'")->fetch_assoc()['id'];
        
        $db->query("INSERT INTO cargas (ciclo_id, cuestionario_id, periodo_id, estado_id, archivo, registros, estado, fecha_inicio, fecha_fin) 
                    VALUES ($ciclo_id, $cuestionario_id, $periodo_id, $estado_id, '{$_FILES['archivo']['name']}', 0, 'procesando', NOW(), NULL)");
        $carga_id = $db->insert_id;
        
        $zip = new ZipArchive();
        if($zip->open($_FILES['archivo']['tmp_name']) === TRUE) {
            $contenido = $zip->getFromIndex(0);
            $zip->close();
        } else {
            $contenido = file_get_contents($_FILES['archivo']['tmp_name']);
        }

        if(function_exists('mb_convert_encoding')) {
            $es_utf8 = mb_check_encoding($contenido, 'UTF-8');
            if(!$es_utf8) {
                $convertido = @mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
                if($convertido === false) {
                    $convertido = @mb_convert_encoding($contenido, 'UTF-8', 'ISO-8859-1');
                }
                if($convertido !== false) {
                    $contenido = $convertido;
                }
            }
        }

        $lineas = explode("\n", str_replace("\r", "", $contenido));
        $encabezados = explode("|", array_shift($lineas));

        $encabezados = array_map('limpiar_columna', $encabezados);

        // Si el cuestionario es Sic (id=50), agregar sufijo _SIC a TODAS las columnas
        // (incluido CV_CCT, para que no choque con cuestionarios que también tienen CV_CCT)
        if((int)$cuestionario_id === 50) {
            $encabezados = array_map(function($col) {
                if($col === '') return $col;
                return $col . '_SIC';
            }, $encabezados);
        }

        $attr_orden = [];
        $idx = 0;
        foreach($encabezados as $col) {
            $attr_orden[$idx] = $col;
            $idx++;
        }
        
        $attr_unicos = array_unique($attr_orden);
        foreach($attr_unicos as $col) {
            $limpia = limpiar_columna($col);
            if($limpia === '' || $limpia === 'CV_CCT') continue;
            $stmt = $db->prepare("INSERT IGNORE INTO atributos (nombre) VALUES (?)");
            $stmt->bind_param("s", $col);
            $stmt->execute();
        }
        
        $attr_ids = [];
        $res_attrs = $db->query("SELECT id, nombre FROM atributos WHERE nombre IN ('" . implode("','", array_map([$db, 'real_escape_string'], $attr_orden)) . "')");
        while($row = $res_attrs->fetch_assoc()) {
            $attr_ids[$row['nombre']] = $row['id'];
        }
        
        $lineas = array_filter($lineas, 'trim');
        $total_lineas = count($lineas);

        $db->query("SET unique_checks = 0");
        $db->query("SET foreign_key_checks = 0");

        $entity_batch = [];
        $lineas_validas = [];
        foreach($lineas as $linea) {
            $linea = trim($linea);
            if($linea == "") continue;

            $campos_preview = explode("|", $linea);
            $tiene_datos = false;
            foreach($campos_preview as $val) {
                if(trim($val) !== "") { $tiene_datos = true; break; }
            }
            if(!$tiene_datos) continue;

            $lineas_validas[] = $linea;
        }
        $total_lineas = count($lineas_validas);

        for($i = 0; $i < $total_lineas; $i++) {
            $entity_batch[] = "($estado_id, $cuestionario_id, $periodo_id, $ciclo_id, $carga_id, NOW())";
            if(count($entity_batch) >= 5000) {
                $db->query("INSERT INTO entidades (estado_id, cuestionario_id, periodo_id, ciclo_id, carga_id, fecha_carga) VALUES " . implode(",", $entity_batch));
                $entity_batch = [];
            }
        }
        if(!empty($entity_batch)) {
            $db->query("INSERT INTO entidades (estado_id, cuestionario_id, periodo_id, ciclo_id, carga_id, fecha_carga) VALUES " . implode(",", $entity_batch));
        }

        $primer_entidad = $db->insert_id;

        $valores_batch = [];
        $entidad_idx = 0;
        foreach($lineas_validas as $linea) {
            $entidad_id = $primer_entidad + $entidad_idx;
            $campos = explode("|", $linea);

            foreach($campos as $col_idx => $val) {
                if(!isset($attr_orden[$col_idx])) continue;
                $attr_nombre = $attr_orden[$col_idx];
                if(!isset($attr_ids[$attr_nombre])) continue;

                $val = trim($val);
                if($val === "") continue;

                $val = $db->real_escape_string($val);
                $attr_id = $attr_ids[$attr_nombre];

                $valores_batch[] = "($entidad_id, $attr_id, '$val')";

                if(count($valores_batch) >= 25000) {
                    $db->query("INSERT INTO valores (entidad_id, atributo_id, valor) VALUES " . implode(",", $valores_batch));
                    $valores_batch = [];
                }
            }
            $entidad_idx++;
        }
        
        if(!empty($valores_batch)) {
            $db->query("INSERT INTO valores (entidad_id, atributo_id, valor) VALUES " . implode(",", $valores_batch));
        }
        
        $db->query("SET unique_checks = 1");
        $db->query("SET foreign_key_checks = 1");
        
        $db->commit();
        
        $vistaError = null;
        try {
            generarVistaHorizontal($db, $carga_id);
        } catch(Exception $e) {
            $vistaError = $e->getMessage();
            error_log("Error generarVistaHorizontal [carga_id=$carga_id]: " . $vistaError);
        }
        
        $estado_vista = $vistaError ? 'error_vista' : 'completado';
        $error_detalle = $vistaError ? $db->real_escape_string($vistaError) : '';
        $db->query("UPDATE cargas SET registros = $total_lineas, estado = '$estado_vista', error_detalle = '$error_detalle', fecha_fin = NOW() WHERE id = $carga_id");

        invalidateOptionsCache();

        if((int)$cuestionario_id === 50) {
            try {
                actualizarMapaParaCargaSIC($db, $carga_id);
            } catch(Exception $e) {
                error_log("Error actualizarMapaParaCargaSIC [carga_id=$carga_id]: " . $e->getMessage());
            }
        }
        
        if($vistaError) {
            echo json_encode([
                'success' => true, 
                'message' => "Carga completada con errores en vista",
                'registros' => $total_lineas,
                'carga_id' => $carga_id,
                'c' => $cuestionario_id,
                'e' => $estado_id,
                'p' => $periodo_id,
                'ci' => $ciclo_id,
                'warning' => 'Vista horizontal no generada. Use regenerar_vista.php'
            ]);
        } else {
            echo json_encode([
                'success' => true, 
                'message' => "Carga exitosa",
                'registros' => $total_lineas,
                'carga_id' => $carga_id,
                'c' => $cuestionario_id,
                'e' => $estado_id,
                'p' => $periodo_id,
                'ci' => $ciclo_id
            ]);
        }
        
    } catch(Exception $e) {
        $db->rollback();
        $db->query("SET unique_checks = 1");
        $db->query("SET foreign_key_checks = 1");
        echo json_encode(['success' => false, 'message' => "Error: " . $e->getMessage()]);
    }
    exit;
}

function generarVistaHorizontal($db, $carga_id) {
    $db->query("SET SESSION group_concat_max_len = 1048576");
    $db->query("DELETE FROM vista_horizontal WHERE carga_id = $carga_id");
    
    $cv_cct_id = 0;
    $carga_q = $db->query("SELECT cuestionario_id FROM cargas WHERE id = $carga_id LIMIT 1");
    $cuest_id = ($carga_q && $carga_q->num_rows > 0) ? (int)$carga_q->fetch_assoc()['cuestionario_id'] : 0;
    $cv_cct_nombre = ((int)$cuest_id === 50) ? 'CV_CCT_SIC' : 'CV_CCT';
    $q = $db->query("
        SELECT a.id FROM atributos a
        JOIN valores v ON v.atributo_id = a.id
        JOIN entidades e ON v.entidad_id = e.id
        WHERE e.carga_id = $carga_id
          AND REPLACE(a.nombre, CHAR(239, 187, 191), '') = '$cv_cct_nombre'
        LIMIT 1
    ");
    if($q && $q->num_rows > 0) $cv_cct_id = $q->fetch_assoc()['id'];
    
    $atributos = [];
    $res_attrs = $db->query("
        SELECT DISTINCT a.id, a.nombre
        FROM atributos a
        JOIN valores v ON v.atributo_id = a.id
        JOIN entidades e ON v.entidad_id = e.id
        WHERE e.carga_id = $carga_id
          AND REPLACE(a.nombre, CHAR(239, 187, 191), '') != 'CV_CCT'
        ORDER BY a.id
    ");
    while($r = $res_attrs->fetch_assoc()) {
        $atributos[$r['id']] = $r['nombre'];
    }
    
    $chunk_size = 1000;
    $last_entidad_id = 0;
    $num_registro = 0;
    
    while(true) {
        $entidades_q = $db->query("
            SELECT id FROM entidades 
            WHERE carga_id = $carga_id AND id > $last_entidad_id 
            ORDER BY id 
            LIMIT $chunk_size
        ");
        
        if($entidades_q->num_rows == 0) break;
        
        $entidad_ids = [];
        while($e = $entidades_q->fetch_assoc()) {
            $entidad_ids[] = $e['id'];
        }
        
        if(empty($entidad_ids)) break;
        $last_entidad_id = end($entidad_ids);
        
        $ids_list = implode(',', $entidad_ids);
        
        $valores_q = $db->query("
            SELECT entidad_id, atributo_id, valor 
            FROM valores 
            WHERE entidad_id IN ($ids_list)
            ORDER BY entidad_id, atributo_id
        ");
        
        $valores_por_entidad = [];
        $cv_cct_por_entidad = [];
        while($v = $valores_q->fetch_assoc()) {
            $eid = $v['entidad_id'];
            if($cv_cct_id > 0 && $v['atributo_id'] == $cv_cct_id) {
                $cv_cct_por_entidad[$eid] = $v['valor'];
            } elseif(isset($atributos[$v['atributo_id']])) {
                if(!isset($valores_por_entidad[$eid])) $valores_por_entidad[$eid] = [];
                $valores_por_entidad[$eid][$atributos[$v['atributo_id']]] = $v['valor'];
            }
        }
        
        $batch = [];
        foreach($entidad_ids as $entidad_id) {
            $num_registro++;
            $cv_cct = isset($cv_cct_por_entidad[$entidad_id]) ? $db->real_escape_string($cv_cct_por_entidad[$entidad_id]) : '';
            $datos = isset($valores_por_entidad[$entidad_id]) ? $valores_por_entidad[$entidad_id] : [];
            
            $json_parts = [];
            foreach($datos as $key => $val) {
                $safe_val = str_replace(['\\', '"'], ['\\\\', '\\"'], $val);
                $json_parts[] = "\"$key\":\"$safe_val\"";
            }
            $json_str = '{' . implode(',', $json_parts) . '}';
            $json_str = $db->real_escape_string($json_str);
            
            $batch[] = "($carga_id, $entidad_id, $num_registro, '$cv_cct', '$json_str')";
        }
        
        if(!empty($batch)) {
            $db->query("INSERT INTO vista_horizontal (carga_id, entidad_id, num_registro, cv_cct, datos) VALUES " . implode(',', $batch));
        }
    }
    
    if($db->error) {
        error_log("Error generarVistaHorizontal: " . $db->error);
    }
}

function actualizarMapaParaCargaSIC($db, $carga_id) {
    $carga_q = $db->query("SELECT estado_id FROM cargas WHERE id = $carga_id LIMIT 1");
    if(!$carga_q || $carga_q->num_rows == 0) return;
    $estado_id = (int)$carga_q->fetch_assoc()['estado_id'];

    $sql = "
    INSERT INTO vista_ubicaciones_optimizada (CICLO, CV_CCT, NOMBRE, MUNICIPIO, LOCALIDAD, CONTROL, SUBCONTROL, TURNO, ZONA, AMBITO, NIVEL, SUBNIVEL, TIPO, MODALIDAD, CARRERA, MATRICULA, DOCENTES, GRUPOS, ESCUELAS_INI, LATITUD, LONGITUD)
    SELECT
        c.ciclo,
        c.CV_CCT,
        MAX(sic.nombre),
        MAX(sic.municipio),
        MAX(sic.localidad),
        MAX(c.CONTROL),
        MAX(sic.subcontrol),
        MAX(c.TURNO),
        MAX(c.ZONA),
        MAX(sic.ambito),
        c.NIVEL,
        c.SUBNIVEL,
        c.TIPO,
        c.MODALIDAD,
        c.CARRERA,
        CAST(IFNULL(SUM(c.`MATRICULA TOTAL`), 0) AS UNSIGNED),
        CAST(IFNULL(SUM(c.`DOCENTES TOTAL`), 0) AS UNSIGNED) + CAST(IFNULL(SUM(c.`DIRECTIVO CON GRUPO TOTAL`), 0) AS UNSIGNED) + CAST(IFNULL(SUM(c.`DOCENTES ESPECIALES TOTAL`), 0) AS UNSIGNED),
        CAST(IFNULL(SUM(c.`GRUPOS TOTAL`), 0) AS UNSIGNED),
        CAST(IFNULL(SUM(c.`ESCUELAS INICIO`), 0) AS UNSIGNED),
        MAX(CAST(sic.lat AS DECIMAL(12,8))),
        MAX(CAST(sic.lng AS DECIMAL(12,8)))
    FROM vista_reporte_6 c
    INNER JOIN (
        SELECT e_cct.valor AS cct,
               MAX(e_lat.valor) AS lat,
               MAX(e_lng.valor) AS lng,
               MAX(e_amb.valor) AS ambito,
               MAX(e_est.valor) AS estatus,
               MAX(e_tip.valor) AS tipo,
               MAX(e_nombre.valor) AS nombre,
               MAX(e_mun.valor) AS municipio,
               MAX(e_loc.valor) AS localidad,
               MAX(e_sub.valor) AS subcontrol
        FROM entidades e
        INNER JOIN cargas ca ON e.carga_id = ca.id
        INNER JOIN valores e_cct ON e_cct.entidad_id = e.id AND e_cct.atributo_id = 43178
        LEFT JOIN valores e_lat ON e_lat.entidad_id = e.id AND e_lat.atributo_id = 42934
        LEFT JOIN valores e_lng ON e_lng.entidad_id = e.id AND e_lng.atributo_id = 42935
        LEFT JOIN valores e_amb ON e_amb.entidad_id = e.id AND e_amb.atributo_id = 42927
        LEFT JOIN valores e_est ON e_est.entidad_id = e.id AND e_est.atributo_id = 42904
        LEFT JOIN valores e_tip ON e_tip.entidad_id = e.id AND e_tip.atributo_id = 42900
        LEFT JOIN valores e_nombre ON e_nombre.entidad_id = e.id AND e_nombre.atributo_id = 42898
        LEFT JOIN valores e_mun ON e_mun.entidad_id = e.id AND e_mun.atributo_id = 42923
        LEFT JOIN valores e_loc ON e_loc.entidad_id = e.id AND e_loc.atributo_id = 42925
        LEFT JOIN valores e_sub ON e_sub.entidad_id = e.id AND e_sub.atributo_id = 42939
        WHERE ca.id = $carga_id AND e.cuestionario_id = 50
        GROUP BY e_cct.valor
    ) sic ON sic.cct COLLATE utf8mb4_uca1400_ai_ci = c.CV_CCT COLLATE utf8mb4_uca1400_ai_ci
    WHERE c.CV_CCT IS NOT NULL AND c.CV_CCT != ''
      AND sic.estatus = 'ACTIVO'
      AND sic.tipo IN ('ESCUELA','APOYO A LA EDUCACION','CENTRO DE MAESTROS')
    GROUP BY c.ciclo, c.CV_CCT, c.NIVEL, c.SUBNIVEL, c.TIPO, c.MODALIDAD, c.CARRERA, c.TURNO
    ON DUPLICATE KEY UPDATE
        NOMBRE = VALUES(NOMBRE),
        MUNICIPIO = VALUES(MUNICIPIO),
        LOCALIDAD = VALUES(LOCALIDAD),
        CONTROL = VALUES(CONTROL),
        SUBCONTROL = VALUES(SUBCONTROL),
        TURNO = VALUES(TURNO),
        ZONA = VALUES(ZONA),
        AMBITO = VALUES(AMBITO),
        CARRERA = VALUES(CARRERA),
        MATRICULA = VALUES(MATRICULA),
        DOCENTES = VALUES(DOCENTES),
        GRUPOS = VALUES(GRUPOS),
        ESCUELAS_INI = VALUES(ESCUELAS_INI),
        LATITUD = VALUES(LATITUD),
        LONGITUD = VALUES(LONGITUD)";

    $db->query($sql);
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Cargar Base - Sistema Estadístico 911</title>
<link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/estilos.css">
<style>
.form-group select,
.form-group input {
    padding: 12px;
    border: 1px solid #ccc;
    border-radius: 6px;
    font-size: 14px;
    width: 100%;
}

.table-header {
    padding: 15px 20px;
    background: linear-gradient(135deg, #611232, #8f1f2c);
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.table-header .title { font-size: 16px; font-weight: 600; }
.table-header .status { font-size: 13px; opacity: 0.9; }

.table-scroll {
    overflow: auto;
    max-height: 400px;
}

.table-scroll table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
}

.table-scroll th, .table-scroll td {
    padding: 6px 10px;
    border: 1px solid #e0e0e0;
    white-space: nowrap;
}

.table-scroll th {
    background: #611232 !important;
    color: white !important;
    font-weight: 500;
    position: sticky;
    top: 0;
    z-index: 10;
}

.table-scroll tbody tr:nth-child(even) { background: #fafafa; }
.table-scroll tbody tr:hover { background: #f0f0f0; }

.modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.5);
    backdrop-filter: blur(4px);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 9999;
    opacity: 0;
    visibility: hidden;
    transition: all 0.3s;
}
.modal-overlay.active {
    opacity: 1;
    visibility: visible;
}
.modal-box {
    background: white;
    border-radius: 12px;
    padding: 40px 50px;
    text-align: center;
    box-shadow: 0 20px 60px rgba(0,0,0,0.3);
    max-width: 400px;
    width: 90%;
    transform: scale(0.9);
    transition: transform 0.3s;
}
.modal-overlay.active .modal-box {
    transform: scale(1);
}
.spinner {
    width: 50px;
    height: 50px;
    border: 3px solid #eee;
    border-top-color: #611232;
    border-radius: 50%;
    animation: spin 1s linear infinite;
    margin: 0 auto 20px;
}
@keyframes spin {
    to { transform: rotate(360deg); }
}
.check-icon {
    width: 60px;
    height: 60px;
    background: #2e7d32;
    border-radius: 50%;
    display: flex;
    justify-content: center;
    align-items: center;
    margin: 0 auto 20px;
}
.check-icon svg {
    width: 30px;
    height: 30px;
    fill: white;
}
.error-icon {
    width: 60px;
    height: 60px;
    background: #c62828;
    border-radius: 50%;
    display: flex;
    justify-content: center;
    align-items: center;
    margin: 0 auto 20px;
}
.error-icon svg {
    width: 30px;
    height: 30px;
    fill: white;
}
.modal-title {
    font-size: 20px;
    font-weight: 600;
    color: #333;
    margin-bottom: 8px;
}
.modal-subtitle {
    font-size: 14px;
    color: #666;
    margin-bottom: 25px;
}
.modal-buttons {
    display: flex;
    gap: 10px;
    justify-content: center;
}
.btn-modal {
    padding: 10px 25px;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    border: none;
    transition: all 0.2s;
}
.btn-primary {
    background: #611232;
    color: white;
}
.btn-primary:hover {
    background: #4b0d26;
}
.btn-secondary {
    background: #eee;
    color: #333;
}
.btn-secondary:hover {
    background: #ddd;
}

.toast-success {
    position: fixed;
    bottom: 20px;
    right: 20px;
    background: #2e7d32;
    color: white;
    padding: 15px 25px;
    border-radius: 8px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.3);
    z-index: 20000;
    animation: slideInRight 0.5s ease-out;
    font-size: 14px;
    display: flex;
    align-items: center;
    gap: 10px;
}

.toast-success svg {
    width: 24px;
    height: 24px;
    flex-shrink: 0;
}

@keyframes slideInRight {
    from { transform: translateX(400px); opacity: 0; }
    to { transform: translateX(0); opacity: 1; }
}

@keyframes slideOutRight {
    from { transform: translateX(0); opacity: 1; }
    to { transform: translateX(400px); opacity: 0; }
}
</style>
</head>
<body>

<?php include(__DIR__ . "/../includes/header.php"); ?>

<div class="modal-overlay" id="modalCarga">
    <div class="modal-box">
        <div id="modalContent">
            <div class="spinner"></div>
            <div class="modal-title">Procesando...</div>
            <div class="modal-subtitle">Cargando archivo con LOAD DATA INFILE</div>
        </div>
    </div>
</div>

<div style="padding:15px 20px;">

    <form id="formCarga" enctype="multipart/form-data" style="display:flex; align-items:flex-end; gap:10px; width:90%; margin:0 auto;">
        
        <div class="form-group" style="margin-bottom:0; flex:1; min-width:120px;">
            <label style="font-size:12px;">Estado</label>
            <?php if($locked_estado): ?>
            <input type="hidden" name="estado" value="<?php echo htmlspecialchars($default_estado_nombre); ?>">
            <select disabled style="font-size:12px; padding:6px; border:1px solid #ccc; border-radius:4px; outline:none; background:#f5f5f5;">
                <option selected><?php echo htmlspecialchars($default_estado_nombre); ?></option>
            </select>
            <?php else: ?>
            <select name="estado" required style="font-size:12px; padding:6px; border:1px solid #ccc; border-radius:4px; outline:none;">
                <option value="">Seleccione...</option>
                <?php
                $estados_mexico = [
                    "AGUASCALIENTES","BAJA CALIFORNIA","BAJA CALIFORNIA SUR","CAMPECHE","COAHUILA DE ZARAGOZA",
                    "COLIMA","CHIAPAS","CHIHUAHUA","CIUDAD DE MEXICO","DURANGO",
                    "GUANAJUATO","GUERRERO","HIDALGO","JALISCO","MEXICO",
                    "MICHOACAN DE OCAMPO","MORELOS","NAYARIT","NUEVO LEON","OAXACA",
                    "PUEBLA","QUERETARO","QUINTANA ROO","SAN LUIS POTOSI","SINALOA",
                    "SONORA","TABASCO","TAMAULIPAS","TLAXCALA","VERACRUZ DE IGNACIO DE LA LLAVE",
                    "YUCATAN","ZACATECAS"
                ];
                foreach($estados_mexico as $estado): ?>
                <option value="<?php echo $estado; ?>"><?php echo $estado; ?></option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
        </div>

        <div class="form-group" style="margin-bottom:0; flex:1; min-width:120px;">
            <label style="font-size:12px;">Cuestionario</label>
            <select name="cuestionario_id" required style="font-size:12px; padding:6px; border:1px solid #ccc; border-radius:4px; outline:none;">
                <option value="">Seleccione...</option>
                <?php 
                $res = $db->query("SELECT DISTINCT nombre, MIN(id) as id FROM cuestionarios GROUP BY nombre ORDER BY nombre");
                while($r = $res->fetch_assoc()) {
                    echo "<option value='{$r['id']}'>{$r['nombre']}</option>";
                }
                ?>
            </select>
        </div>

        <div class="form-group" style="margin-bottom:0; flex:1; min-width:100px;">
            <label style="font-size:12px;">Ciclo</label>
            <select name="ciclo_id" required style="font-size:12px; padding:6px; border:1px solid #ccc; border-radius:4px; outline:none;">
                <option value="">Seleccione...</option>
                <?php 
                $res = $db->query("SELECT * FROM ciclos ORDER BY posicion DESC");
                while($r = $res->fetch_assoc()) {
                    echo "<option value='{$r['id']}'>{$r['nombre']}</option>";
                }
                ?>
            </select>
        </div>

        <div class="form-group" style="margin-bottom:0; flex:1; min-width:100px;">
            <label style="font-size:12px;">Periodo</label>
            <select name="periodo_id" required style="font-size:12px; padding:6px; border:1px solid #ccc; border-radius:4px; outline:none;">
                <option value="">Seleccione...</option>
                <?php 
                $res = $db->query("SELECT * FROM periodos ORDER BY id");
                while($r = $res->fetch_assoc()) {
                    echo "<option value='{$r['id']}'>{$r['nombre']}</option>";
                }
                ?>
            </select>
        </div>

        <div class="form-group" style="margin-bottom:0; flex:1; min-width:140px;">
            <label style="font-size:12px;">Archivo ZIP o TXT</label>
            <input type="file" name="archivo" accept=".zip,.txt" required style="font-size:12px; padding:4px; border:1px solid #ccc; border-radius:4px; outline:none;">
        </div>

        <button type="submit" class="btn" id="btnSubmit" style="margin-left:10px; white-space:nowrap; font-size:12px; padding:6px 14px;">
            Cargar archivo
        </button>

    </form>
</div>

<div id="previewSection" style="display:none; margin-top:15px; width:90%; margin:15px auto 0; background:white; border-radius:8px; overflow:hidden; box-shadow:0 2px 8px rgba(0,0,0,0.1);">
    <div class="table-header">
        <div>
            <div class="title">Vista Previa</div>
            <div class="status" id="previewStatus">Cargando preview...</div>
        </div>
        <button onclick="resetForm()" style="background:rgba(255,255,255,0.2);color:white;border:1px solid rgba(255,255,255,0.3);padding:8px 16px;border-radius:4px;font-size:12px;cursor:pointer;">
            Cargar otro archivo
        </button>
    </div>
    <div class="table-scroll" style="max-height:400px; overflow:auto;">
        <table id="previewTable">
            <thead id="previewHead"></thead>
            <tbody id="previewBody"></tbody>
        </table>
    </div>
</div>

</div>

<script>
const modal = document.getElementById('modalCarga');
const modalContent = document.getElementById('modalContent');
const form = document.getElementById('formCarga');
const btnSubmit = document.getElementById('btnSubmit');

function escHtml(str) {
    if(str === null || str === undefined) return '';
    const div = document.createElement('div');
    div.textContent = String(str);
    return div.innerHTML;
}

function resetForm() {
    form.reset();
    document.getElementById('previewSection').style.display = 'none';
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function showLoading() {
    modalContent.innerHTML = `
        <div class="spinner"></div>
        <div class="modal-title">Procesando...</div>
        <div class="modal-subtitle">Cargando datos con LOAD DATA INFILE</div>
    `;
    modal.classList.add('active');
}

function showSuccess(data) {
    const previewSection = document.getElementById('previewSection');
    const previewHead = document.getElementById('previewHead');
    const previewBody = document.getElementById('previewBody');
    
    previewSection.style.display = 'block';
    previewHead.innerHTML = '';
    previewBody.innerHTML = '<tr><td colspan="100" class="loading">Generando vista previa...</td></tr>';
    
    loadPreview(data.carga_id).then(() => {
        modal.classList.remove('active');
        
        const toast = document.createElement('div');
        toast.className = 'toast-success';
        toast.style.cssText = 'position:fixed;bottom:20px;right:20px;background:#2e7d32;color:white;padding:15px 25px;border-radius:8px;box-shadow:0 4px 12px rgba(0,0,0,0.3);z-index:999999;font-size:14px;display:flex;align-items:center;gap:10px;';
        toast.innerHTML = `
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:24px;height:24px;flex-shrink:0;">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                <polyline points="22 4 12 14.01 9 11.01"/>
            </svg>
            <span><strong>¡Carga exitosa!</strong> ${data.registros.toLocaleString()} registros</span>
        `;
        document.body.appendChild(toast);
        setTimeout(() => {
            toast.style.animation = 'slideOutRight 0.5s ease-out';
            setTimeout(() => toast.remove(), 500);
        }, 5000);
    });
}

function subirOtra() {
    closeModal();
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

async function loadPreview(cargaId) {
    const previewSection = document.getElementById('previewSection');
    const previewHead = document.getElementById('previewHead');
    const previewBody = document.getElementById('previewBody');
    const previewStatus = document.getElementById('previewStatus');
    
    previewSection.style.display = 'block';
    previewHead.innerHTML = '';
    previewBody.innerHTML = '<tr><td colspan="100" class="loading">Cargando vista previa...</td></tr>';
    window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' });
    
    try {
        const resp = await fetch(`../visualizar/load_data.php?carga=${cargaId}&offset=0&limit=20`);
        const text = await resp.text();
        const raw = JSON.parse(text);
        
        let result = { error: null, headers: [], data: [], total: 0 };
        
        if(raw.error) {
            result.error = raw.error;
        } else {
            result.headers = raw.h || [];
            result.data = raw.d || [];
            result.total = raw.t || 0;
        }
        
        if(result.error) {
            previewStatus.textContent = 'Error: ' + result.error;
            return;
        }
        
        if(result.data.length === 0) {
            previewStatus.textContent = 'No hay datos para mostrar';
            return;
        }
        
        previewStatus.textContent = `Mostrando ${result.data.length} de ${result.total.toLocaleString()} registros`;
        
        let htmlHead = '<tr><th>#</th><th>CV_CCT</th>';
        result.headers.forEach(h => {
            htmlHead += `<th>${escHtml(h)}</th>`;
        });
        htmlHead += '</tr>';
        previewHead.innerHTML = htmlHead;
        
        let htmlBody = '';
        result.data.forEach((row, idx) => {
            htmlBody += '<tr>';
            htmlBody += `<td style="font-weight:600;background:#f5f5f5">${idx + 1}</td>`;
            htmlBody += `<td style="background:#f5f5f5">${escHtml(row[1] || '')}</td>`;
            let rowData;
            if(typeof row[2] === 'string') {
                try { rowData = JSON.parse(row[2]); }
                catch(e) { console.warn('JSON parse error:', e.message); rowData = {}; }
            } else { rowData = row[2] || {}; }
            result.headers.forEach((h, hIdx) => {
                htmlBody += `<td title="${escHtml(rowData && rowData[h] || '')}">${escHtml((rowData && rowData[h]) || '')}</td>`;
            });
            htmlBody += '</tr>';
        });
        previewBody.innerHTML = htmlBody;
        
        return true;
        
    } catch(e) {
        previewStatus.textContent = 'Error al cargar vista previa: ' + e.message;
        return false;
    }
}

function showError(message) {
    modalContent.innerHTML = `
        <div class="error-icon">
            <svg viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>
        </div>
        <div class="modal-title">Error</div>
        <div class="modal-subtitle">${message}</div>
        <div class="modal-buttons">
            <button class="btn-modal btn-secondary" onclick="closeModal()">Cerrar</button>
        </div>
    `;
}

function closeModal() {
    modal.classList.remove('active');
    form.reset();
}

function verDatos() {
    const data = window.cargaData;
    if(data) {
        window.location.href = '<?php echo $base_url; ?>visualizar/index.php?c=' + data.c + '&e=' + data.e + '&p=' + data.p + '&ci=' + data.ci;
    } else {
        closeModal();
    }
}

function verHistorial() {
    window.location.href = '<?php echo $base_url; ?>historial/index.php';
}

form.addEventListener('submit', function(e) {
    e.preventDefault();
    
    showLoading();
    btnSubmit.disabled = true;
    
    const formData = new FormData(form);
    
    fetch(window.location.pathname, {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        btnSubmit.disabled = false;
        window.cargaData = data;
        
        if(data.success) {
            showSuccess(data);
        } else {
            showError(data.message);
        }
    })
    .catch(err => {
        btnSubmit.disabled = false;
        showError('Error de conexión');
    });
});

modal.addEventListener('click', function(e) {
    if(e.target === modal) {
        closeModal();
    }
});
</script>

</body>
</html>