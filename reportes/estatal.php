<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include(__DIR__ . "/../includes/auth.php");

$db_host = "srv689.hstgr.io";
$db_user = "u406857932_manuel";
$db_pass = "Seduc26!";
$db_name = "u406857932_f911";

$cn = new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($cn->connect_error) die("Error de conexión: " . $cn->connect_error);
$cn->set_charset("utf8mb4");

$tabla_principal = 'vista_ubicaciones_optimizada';

$cols_reales = [];
$res_cols = $cn->query("SHOW COLUMNS FROM $tabla_principal");
if($res_cols) {
    while($r = $res_cols->fetch_assoc()) $cols_reales[] = $r['Field'];
}
$cols_lower = array_map('strtolower', $cols_reales);

function buscar_columna($posibles, $cols_lower, $cols_real) {
    foreach($posibles as $p) {
        $idx = array_search(strtolower($p), $cols_lower);
        if($idx !== false) return $cols_real[$idx];
    }
    return null;
}

$col_cct = buscar_columna(['CV_CCT', 'cct'], $cols_lower, $cols_reales);
$col_nombre = buscar_columna(['NOMBRE', 'nombre'], $cols_lower, $cols_reales);
$col_control = buscar_columna(['CONTROL', 'control'], $cols_lower, $cols_reales);
$col_subcontrol = buscar_columna(['SUBCONTROL', 'subcontrol'], $cols_lower, $cols_reales);
$col_mun = buscar_columna(['MUNICIPIO', 'municipio'], $cols_lower, $cols_reales);
$col_loc = buscar_columna(['LOCALIDAD', 'localidad'], $cols_lower, $cols_reales);
$col_nivel = buscar_columna(['NIVEL', 'nivel'], $cols_lower, $cols_reales);
$col_subnivel = buscar_columna(['SUBNIVEL', 'subnivel'], $cols_lower, $cols_reales);
$col_tipo = buscar_columna(['TIPO', 'tipo'], $cols_lower, $cols_reales);
$col_modalidad = buscar_columna(['MODALIDAD', 'modalidad'], $cols_lower, $cols_reales);
$col_turno = buscar_columna(['TURNO', 'turno'], $cols_lower, $cols_reales);
$col_zona = buscar_columna(['ZONA', 'zona'], $cols_lower, $cols_reales);
$col_ambito = buscar_columna(['AMBITO', 'ambito'], $cols_lower, $cols_reales);
$col_ciclo = buscar_columna(['CICLO', 'ciclo'], $cols_lower, $cols_reales);
$col_alumnos = buscar_columna(['MATRICULA', 'matricula'], $cols_lower, $cols_reales);
$col_docentes = buscar_columna(['DOCENTES', 'docentes'], $cols_lower, $cols_reales);
$col_grupos = buscar_columna(['GRUPOS', 'grupos'], $cols_lower, $cols_reales);
$col_escuelas = buscar_columna(['ESCUELAS_INI', 'escuelas_ini'], $cols_lower, $cols_reales);

$default_ciclo = '2025-2026';
$ciclos_disponibles = [];
if($col_ciclo) {
    $res = $cn->query("SELECT DISTINCT `$col_ciclo` FROM $tabla_principal WHERE `$col_ciclo` IS NOT NULL AND `$col_ciclo` != '' ORDER BY `$col_ciclo` DESC");
    if($res) {
        while($row = $res->fetch_row()) $ciclos_disponibles[] = $row[0];
    }
    if(!empty($ciclos_disponibles)) $default_ciclo = $ciclos_disponibles[0];
}

$ciclo_seleccionado     = $_GET['ciclo'] ?? $default_ciclo;
$mun_seleccionado       = $_GET['mun'] ?? 'TODOS';
$control_seleccionado   = $_GET['control'] ?? 'TODOS';
$subcontrol_seleccionado = $_GET['subcontrol'] ?? 'TODOS';
$turno_seleccionado     = $_GET['turno'] ?? 'TODOS';
$ambito_seleccionado    = $_GET['ambito'] ?? 'TODOS';
$zona_seleccionada      = $_GET['zona'] ?? 'TODOS';
$loc_seleccionada       = $_GET['loc'] ?? 'TODOS';
$cct_seleccionado       = strtoupper(trim($_GET['cct'] ?? ''));
$nombre_escuela_sel     = trim($_GET['nombre_escuela'] ?? '');
$nivel_detalle_sel      = $_GET['nivel_detalle'] ?? 'TODOS';
$subnivel_detalle_sel   = $_GET['subnivel_detalle'] ?? 'TODOS';
$tipo_seleccionado      = $_GET['tipo'] ?? 'TODOS';
$modalidad_seleccionada = $_GET['modalidad'] ?? 'TODOS';

$ciclo = $ciclo_seleccionado;
$mun_escaped = $cn->real_escape_string($mun_seleccionado);
$control_escaped = $cn->real_escape_string($control_seleccionado);
$subcontrol_escaped = $cn->real_escape_string($subcontrol_seleccionado);
$turno_escaped = $cn->real_escape_string($turno_seleccionado);
$ambito_sic_escaped = $cn->real_escape_string($ambito_seleccionado);
$zona_nivel_escaped = $cn->real_escape_string($zona_seleccionada);
$loc_escaped = $cn->real_escape_string($loc_seleccionada);
$cct_escaped_like = $cn->real_escape_string($cct_seleccionado);
$nombre_escuela_escaped_like = $cn->real_escape_string($nombre_escuela_sel);
$tipo_escaped = $cn->real_escape_string($tipo_seleccionado);
$modalidad_escaped = $cn->real_escape_string($modalidad_seleccionada);
$nivel_escaped = $cn->real_escape_string($nivel_detalle_sel);
$subnivel_escaped = $cn->real_escape_string($subnivel_detalle_sel);

$munCond = ($mun_seleccionado === 'TODOS') ? '' : " AND `$col_mun`='$mun_escaped'";
$controlCond = ($control_seleccionado === 'TODOS') ? '' : " AND `$col_control`='$control_escaped'";
$subcontrolCond = ($subcontrol_seleccionado === 'TODOS' || !$col_subcontrol) ? '' : " AND `$col_subcontrol`='$subcontrol_escaped'";
$turnoCond = ($turno_seleccionado === 'TODOS' || !$col_turno) ? '' : " AND `$col_turno`='$turno_escaped'";
$ambitoSicCond = ($ambito_seleccionado === 'TODOS') ? '' : " AND `$col_ambito`='$ambito_sic_escaped'";
$zonaCond = ($zona_seleccionada === 'TODOS' || !$col_zona) ? '' : " AND `$col_zona`='$zona_nivel_escaped'";
$locCond = ($loc_seleccionada === 'TODOS' || $loc_seleccionada === '') ? '' : " AND `$col_loc`='$loc_escaped'";
$cctCond = ($cct_seleccionado === '') ? '' : " AND `$col_cct` LIKE '%$cct_escaped_like%'";
$nombreEscuelaCond = ($nombre_escuela_sel === '') ? '' : " AND `$col_nombre` LIKE '%$nombre_escuela_escaped_like%'";
$tipoCond = ($tipo_seleccionado === 'TODOS' || !$col_tipo) ? '' : " AND `$col_tipo`='$tipo_escaped'";
$modalidadCond = ($modalidad_seleccionada === 'TODOS' || !$col_modalidad) ? '' : " AND `$col_modalidad`='$modalidad_escaped'";
$nivelCond = ($nivel_detalle_sel === 'TODOS' || !$col_nivel) ? '' : " AND `$col_nivel`='$nivel_escaped'";
$subnivelCond = ($subnivel_detalle_sel === 'TODOS' || !$col_subnivel) ? '' : " AND `$col_subnivel`='$subnivel_escaped'";

$condiciones = "`$col_ciclo`='$ciclo'" . $munCond . $controlCond . $subcontrolCond . $turnoCond . $ambitoSicCond . $zonaCond . $locCond . $cctCond . $nombreEscuelaCond . $tipoCond . $modalidadCond . $nivelCond . $subnivelCond;

$municipios_select = [];
$res_mun = $cn->query("SELECT DISTINCT `$col_mun` FROM $tabla_principal WHERE `$col_mun` IS NOT NULL AND `$col_mun` != '' ORDER BY `$col_mun`");
if($res_mun) while($r = $res_mun->fetch_row()) $municipios_select[] = $r[0];

$opciones_control = [];
$res_ctrl = $cn->query("SELECT DISTINCT `$col_control` FROM $tabla_principal WHERE `$col_control` IS NOT NULL AND `$col_control` != '' ORDER BY `$col_control`");
if($res_ctrl) while($r = $res_ctrl->fetch_row()) $opciones_control[] = $r[0];

$opciones_subcontrol = [];
if($col_subcontrol) {
    $res_sc = $cn->query("SELECT DISTINCT `$col_subcontrol` FROM $tabla_principal WHERE `$col_subcontrol` IS NOT NULL AND `$col_subcontrol` != '' ORDER BY `$col_subcontrol`");
    if($res_sc) while($r = $res_sc->fetch_row()) $opciones_subcontrol[] = $r[0];
}

$opciones_turno = [];
if($col_turno) {
    $res_t = $cn->query("SELECT DISTINCT `$col_turno` FROM $tabla_principal WHERE `$col_turno` IS NOT NULL AND `$col_turno` != '' ORDER BY `$col_turno`");
    if($res_t) while($r = $res_t->fetch_row()) $opciones_turno[] = $r[0];
}

$opciones_ambito = [];
if($col_ambito) {
    $res_amb = $cn->query("SELECT DISTINCT `$col_ambito` FROM $tabla_principal WHERE `$col_ambito` IS NOT NULL AND `$col_ambito` != '' ORDER BY `$col_ambito`");
    if($res_amb) while($r = $res_amb->fetch_row()) $opciones_ambito[] = $r[0];
}

$opciones_zona = [];
if($col_zona) {
    $res_z = $cn->query("SELECT DISTINCT `$col_zona` FROM $tabla_principal WHERE `$col_zona` IS NOT NULL AND `$col_zona` != '' ORDER BY `$col_zona`");
    if($res_z) while($r = $res_z->fetch_row()) $opciones_zona[] = $r[0];
}

$localidades_unicas = [];
$res_loc = $cn->query("SELECT DISTINCT `$col_loc` FROM $tabla_principal WHERE `$col_loc` IS NOT NULL AND `$col_loc` != '' ORDER BY `$col_loc`");
if($res_loc) while($r = $res_loc->fetch_row()) $localidades_unicas[] = $r[0];
$js_localidades = json_encode($localidades_unicas);

$niveles_para_filtro = [];
if($col_nivel) {
    $res_niv = $cn->query("SELECT DISTINCT `$col_nivel` FROM $tabla_principal WHERE `$col_nivel` IS NOT NULL AND `$col_nivel` != '' ORDER BY `$col_nivel`");
    if($res_niv) while($r = $res_niv->fetch_row()) $niveles_para_filtro[] = $r[0];
}

$tipos_para_filtro = [];
if($col_tipo) {
    $res_tip = $cn->query("SELECT DISTINCT `$col_tipo` FROM $tabla_principal WHERE `$col_tipo` IS NOT NULL AND `$col_tipo` != '' ORDER BY `$col_tipo`");
    if($res_tip) while($r = $res_tip->fetch_row()) $tipos_para_filtro[] = $r[0];
}

$modalidades_para_filtro = [];
if($col_modalidad) {
    $res_mod = $cn->query("SELECT DISTINCT `$col_modalidad` FROM $tabla_principal WHERE `$col_modalidad` IS NOT NULL AND `$col_modalidad` != '' ORDER BY `$col_modalidad`");
    if($res_mod) while($r = $res_mod->fetch_row()) $modalidades_para_filtro[] = $r[0];
}

$subniveles_para_filtro = [];
if($col_subnivel) {
    $res_sn = $cn->query("SELECT DISTINCT `$col_subnivel` FROM $tabla_principal WHERE `$col_subnivel` IS NOT NULL AND `$col_subnivel` != '' ORDER BY `$col_subnivel`");
    if($res_sn) while($r = $res_sn->fetch_row()) $subniveles_para_filtro[] = $r[0];
}

$cascada_mun_loc = [];
if($col_mun && $col_loc) {
    $res_c = $cn->query("SELECT DISTINCT `$col_mun`, `$col_loc` FROM $tabla_principal WHERE `$col_mun` IS NOT NULL AND `$col_mun` != '' AND `$col_loc` IS NOT NULL AND `$col_loc` != ''");
    if($res_c) {
        while($r = $res_c->fetch_row()) {
            $m = $r[0]; $l = $r[1];
            if(!isset($cascada_mun_loc[$m])) $cascada_mun_loc[$m] = [];
            $cascada_mun_loc[$m][$l] = true;
        }
    }
    foreach($cascada_mun_loc as $m => $arr) {
        $cascada_mun_loc[$m] = array_values(array_keys($arr));
        sort($cascada_mun_loc[$m]);
    }
}

$cascada_ctrl_sub = [];
if($col_control && $col_subcontrol) {
    $res_c = $cn->query("SELECT DISTINCT `$col_control`, `$col_subcontrol` FROM $tabla_principal WHERE `$col_control` IS NOT NULL AND `$col_control` != '' AND `$col_subcontrol` IS NOT NULL AND `$col_subcontrol` != ''");
    if($res_c) {
        while($r = $res_c->fetch_row()) {
            $c = $r[0]; $sc = $r[1];
            if(!isset($cascada_ctrl_sub[$c])) $cascada_ctrl_sub[$c] = [];
            $cascada_ctrl_sub[$c][$sc] = true;
        }
    }
    foreach($cascada_ctrl_sub as $c => $arr) {
        $cascada_ctrl_sub[$c] = array_values(array_keys($arr));
        sort($cascada_ctrl_sub[$c]);
    }
}

$cascada_tipo_nivel = [];
$cascada_tipo_nivel_sub = [];
if($col_tipo && $col_nivel) {
    $res_c = $cn->query("SELECT DISTINCT `$col_tipo`, `$col_nivel`, `$col_subnivel` FROM $tabla_principal WHERE `$col_tipo` IS NOT NULL AND `$col_tipo` != '' AND `$col_nivel` IS NOT NULL AND `$col_nivel` != ''");
    if($res_c) {
        while($r = $res_c->fetch_row()) {
            $t = $r[0]; $n = $r[1]; $sn = $r[2] ?? '';
            if(!isset($cascada_tipo_nivel[$t])) $cascada_tipo_nivel[$t] = [];
            $cascada_tipo_nivel[$t][$n] = true;
            if(!isset($cascada_tipo_nivel_sub[$t])) $cascada_tipo_nivel_sub[$t] = [];
            if(!isset($cascada_tipo_nivel_sub[$t][$n])) $cascada_tipo_nivel_sub[$t][$n] = [];
            if($sn !== '' && $sn !== null) $cascada_tipo_nivel_sub[$t][$n][$sn] = true;
        }
    }
    foreach($cascada_tipo_nivel as $t => $arr) {
        $cascada_tipo_nivel[$t] = array_values(array_keys($arr));
        sort($cascada_tipo_nivel[$t]);
    }
    foreach($cascada_tipo_nivel_sub as $t => $niveles) {
        foreach($niveles as $n => $arr) {
            $cascada_tipo_nivel_sub[$t][$n] = array_values(array_keys($arr));
            sort($cascada_tipo_nivel_sub[$t][$n]);
        }
    }
}

$cascada_nivel_sub = [];
if($col_nivel && $col_subnivel) {
    $res_c = $cn->query("SELECT DISTINCT `$col_nivel`, `$col_subnivel` FROM $tabla_principal WHERE `$col_nivel` IS NOT NULL AND `$col_nivel` != '' AND `$col_subnivel` IS NOT NULL AND `$col_subnivel` != ''");
    if($res_c) {
        while($r = $res_c->fetch_row()) {
            $n = $r[0]; $sn = $r[1];
            if(!isset($cascada_nivel_sub[$n])) $cascada_nivel_sub[$n] = [];
            $cascada_nivel_sub[$n][$sn] = true;
        }
    }
    foreach($cascada_nivel_sub as $n => $arr) {
        $cascada_nivel_sub[$n] = array_values(array_keys($arr));
        sort($cascada_nivel_sub[$n]);
    }
}

$js_cascada_mun_loc = json_encode($cascada_mun_loc);
$js_cascada_ctrl_sub = json_encode($cascada_ctrl_sub);
$js_cascada_tipo_nivel = json_encode($cascada_tipo_nivel);
$js_cascada_tipo_nivel_sub = json_encode($cascada_tipo_nivel_sub);
$js_cascada_nivel_sub = json_encode($cascada_nivel_sub);

// =================================================================
// NORMALIZACIÓN Y CATEGORIZACIÓN
// =================================================================
function normalizar($s) {
    $s = trim((string)$s);
    if($s === '') return '';
    $s = mb_strtoupper($s, 'UTF-8');
    $buscar = ['Á','É','Í','Ó','Ú','Ü','Ñ'];
    $reempl = ['A','E','I','O','U','U','N'];
    $s = str_replace($buscar, $reempl, $s);
    $s = preg_replace('/\s+/', ' ', $s);
    return $s;
}

function capitalizar($s) {
    $s = trim((string)$s);
    if($s === '') return '';
    return mb_convert_case(mb_strtolower($s, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
}

// CONSULTA
$sql_reporte = "SELECT
    IFNULL(`$col_tipo`, 'N/D') AS TIPO,
    IFNULL(`$col_nivel`, 'N/D') AS NIVEL,
    IFNULL(`$col_subnivel`, 'N/D') AS SUBNIVEL,
    SUM(CAST(`$col_alumnos` AS DECIMAL(10,2))) AS ALUMNOS,
    SUM(CAST(`$col_docentes` AS DECIMAL(10,2))) AS DOCENTES,
    SUM(CAST(`$col_grupos` AS DECIMAL(10,2))) AS GRUPOS,
    SUM(CAST(`$col_escuelas` AS DECIMAL(10,2))) AS ESCUELAS
FROM $tabla_principal
WHERE $condiciones
GROUP BY `$col_tipo`, `$col_nivel`, `$col_subnivel`
ORDER BY `$col_tipo`, `$col_nivel`, `$col_subnivel`";

$res_reporte = $cn->query($sql_reporte);

// Estructura: tipo -> nivel -> [sum, subniveles]
$estructura = [];

$total_general = ['alumnos'=>0, 'docentes'=>0, 'grupos'=>0, 'escuelas'=>0];

if($res_reporte) {
    while($row = $res_reporte->fetch_assoc()) {
        $tipo_raw = $row['TIPO'];
        $nivel_raw = $row['NIVEL'];
        $subnivel_raw = $row['SUBNIVEL'];

        $al = (float)$row['ALUMNOS'];
        $doc = (float)$row['DOCENTES'];
        $gpo = (float)$row['GRUPOS'];
        $esc = (float)$row['ESCUELAS'];

        // Claves: usamos valor tal cual para no agrupar variantes
        $tipo_key = $tipo_raw;
        $nivel_key = $nivel_raw;

        $tipo_label = capitalizar($tipo_raw);
        $nivel_label = capitalizar($nivel_raw);
        $subnivel_label = capitalizar($subnivel_raw);

        // Inicializar tipo
        if(!isset($estructura[$tipo_key])) {
            $estructura[$tipo_key] = [
                'label' => $tipo_label,
                'sum' => ['alumnos'=>0, 'docentes'=>0, 'grupos'=>0, 'escuelas'=>0],
                'niveles' => []
            ];
        }

        // Inicializar nivel dentro del tipo
        if(!isset($estructura[$tipo_key]['niveles'][$nivel_key])) {
            $estructura[$tipo_key]['niveles'][$nivel_key] = [
                'label' => $nivel_label,
                'sum' => ['alumnos'=>0, 'docentes'=>0, 'grupos'=>0, 'escuelas'=>0],
                'subniveles' => []
            ];
        }

        // Sumar al nivel
        $n = &$estructura[$tipo_key]['niveles'][$nivel_key];
        $n['sum']['alumnos'] += $al;
        $n['sum']['docentes'] += $doc;
        $n['sum']['grupos'] += $gpo;
        $n['sum']['escuelas'] += $esc;
        unset($n);

        // Sumar al tipo
        $t = &$estructura[$tipo_key];
        $t['sum']['alumnos'] += $al;
        $t['sum']['docentes'] += $doc;
        $t['sum']['grupos'] += $gpo;
        $t['sum']['escuelas'] += $esc;
        unset($t);

        // Sumar al total general
        $total_general['alumnos'] += $al;
        $total_general['docentes'] += $doc;
        $total_general['grupos'] += $gpo;
        $total_general['escuelas'] += $esc;

        // Agregar subnivel
        $estructura[$tipo_key]['niveles'][$nivel_key]['subniveles'][] = [
            'nombre' => $subnivel_label,
            'alumnos' => $al,
            'docentes' => $doc,
            'grupos' => $gpo,
            'escuelas' => $esc
        ];
    }
}

function crearEnlace($valor, $tipo_dato, $nivel = '', $subnivel = '', $tipo_padre = '') {
    if ($valor <= 0) return '<span class="num-na">—</span>';
    $params = http_build_query([
        'ciclo' => $GLOBALS['ciclo_seleccionado'],
        'mun' => $GLOBALS['mun_seleccionado'],
        'control' => $GLOBALS['control_seleccionado'],
        'subcontrol' => $GLOBALS['subcontrol_seleccionado'],
        'turno' => $GLOBALS['turno_seleccionado'],
        'ambito' => $GLOBALS['ambito_seleccionado'],
        'zona' => $GLOBALS['zona_seleccionada'],
        'loc' => $GLOBALS['loc_seleccionada'],
        'cct' => $GLOBALS['cct_seleccionado'],
        'nombre_escuela' => $GLOBALS['nombre_escuela_sel'],
        'tipo' => $GLOBALS['tipo_seleccionado'],
        'modalidad' => $GLOBALS['modalidad_seleccionada'],
        'nivel_detalle' => $GLOBALS['nivel_detalle_sel'],
        'subnivel_detalle' => $GLOBALS['subnivel_detalle_sel'],
        'tipo_padre' => $tipo_padre,
        'nivel' => $nivel,
        'subnivel' => $subnivel,
        'tipo_dato' => $tipo_dato
    ]);
    return "<a class='num-link' href='detalle_subnivel.php?$params' target='_blank'>" . number_format($valor, 0) . "</a>";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Reporte Estatal - Sistema Estadístico 911</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" />
<script src="https://code.jquery.com/jquery-3.7.0.js"></script>
<script src="https://cdn.sheetjs.com/xlsx-latest/package/dist/xlsx.full.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<style>
:root{
    --guinda:#611232;
    --guinda-hover:#8f1f2c;
    --guinda-light:#faf0f2;
    --gris-bg:#f4f6f9;
    --gris-border:#e0e0e0;
    --texto:#333;
    --texto-suave:#666;
}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:"Open Sans","Segoe UI",Arial,sans-serif;background:var(--gris-bg);color:var(--texto);line-height:1.5;font-size:13px;padding:14px;}
.container{width:98%;max-width:1500px;margin:0 auto}

.page-header{
    background:linear-gradient(135deg,var(--guinda) 0%,var(--guinda-hover) 100%);
    color:#fff;
    border-radius:10px;
    padding:18px 22px;
    margin-bottom:16px;
    box-shadow:0 2px 8px rgba(97,18,50,0.15);
    display:flex;
    align-items:center;
    gap:14px;
}
.page-header .icon-circle{
    width:46px;height:46px;border-radius:50%;
    background:rgba(255,255,255,0.18);
    display:flex;align-items:center;justify-content:center;
    flex-shrink:0;
}
.page-header .icon-circle svg{width:24px;height:24px;color:#fff;}
.page-header h1{font-size:1.25rem;font-weight:600;line-height:1.3;}
.page-header .subtitle{font-size:0.8rem;opacity:0.85;margin-top:2px;}

/* Tarjetas de resumen */
.summary-cards{
    display:grid;
    grid-template-columns:repeat(4, 1fr);
    gap:10px;
    margin-bottom:14px;
}
.summary-card{
    background:#fff;
    border-radius:8px;
    padding:14px 16px;
    border:1px solid var(--gris-border);
    box-shadow:0 1px 3px rgba(0,0,0,0.04);
    display:flex;align-items:center;gap:12px;
}
.summary-card .ico{
    width:38px;height:38px;border-radius:8px;
    display:flex;align-items:center;justify-content:center;
    font-size:18px;flex-shrink:0;
}
.summary-card .ico.alumnos{background:#fff0f3;color:var(--guinda);}
.summary-card .ico.docentes{background:#e8f5e9;color:#2e7d32;}
.summary-card .ico.grupos{background:#e3f2fd;color:#1565c0;}
.summary-card .ico.escuelas{background:#fff3e0;color:#ef6c00;}
.summary-card .lbl{font-size:0.7rem;color:var(--texto-suave);text-transform:uppercase;letter-spacing:0.4px;font-weight:600;}
.summary-card .val{font-size:1.4rem;font-weight:700;color:var(--texto);line-height:1.1;margin-top:2px;}

/* Filtros */
.card{background:#fff;border:1px solid var(--gris-border);border-radius:8px;padding:16px;box-shadow:0 1px 3px rgba(0,0,0,0.04);margin-bottom:14px;}
select,input[type="text"]{padding:6px 10px;border:1px solid #ced4da;border-radius:4px;background:#fff;font-size:13px;outline:none;}
.filtros-container{display:grid;grid-template-columns:repeat(6, 1fr);gap:10px 14px;align-items:end;}
.filtros-container .field{display:flex;flex-direction:column;gap:4px;}
.filtros-container .field label{font-weight:600;font-size:0.75em;color:#555;white-space:nowrap;}
.filtros-container .field select, .filtros-container .field input{padding:6px 10px;border:1px solid #ced4da;border-radius:4px;background:#fff;font-size:13px;width:100%;transition:border-color 0.2s;box-sizing:border-box;margin:0;}
.filtros-container .field select:focus, .filtros-container .field input:focus{outline:none;border-color:var(--guinda);box-shadow:0 0 0 2px rgba(97,18,50,0.15);}
.filtros-container .btn-filtros{display:flex;gap:8px;align-items:center;justify-content:center;grid-column:3 / span 2;align-self:end;}
.filtros-container button{font-size:13px;font-weight:600;color:#fff;border:none;border-radius:4px;cursor:pointer;padding:7px 14px;transition:background-color 0.2s;height:32px;}
.filtros-container button#btnAplicar{background-color:var(--guinda);}
.filtros-container button#btnAplicar:hover{background-color:var(--guinda-hover);}
.filtros-container button#btnLimpiar{background-color:#6c757d;}
.filtros-container button#btnLimpiar:hover{background-color:#5a6268;}

/* Toolbar exportar */
.export-toolbar{display:flex;gap:6px;flex-wrap:wrap;align-items:center;}
.btn-exp{border:none;border-radius:6px;padding:8px 14px;font-size:12px;font-weight:600;cursor:pointer;color:#fff;display:inline-flex;align-items:center;gap:6px;transition:opacity 0.15s, transform 0.1s;box-shadow:0 1px 3px rgba(0,0,0,0.12);}
.btn-exp:hover{opacity:0.9;transform:translateY(-1px);}
.btn-exp:active{transform:translateY(0);}
.btn-copy{background:#6c757d;}
.btn-excel{background:#28a745;}
.btn-img{background:#007bff;}
.btn-pdf{background:#dc3545;}
.btn-print{background:#17a2b8;}

.footer-bar{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;margin-top:10px;flex-wrap:wrap;}
.footer-bar .notas-pie{flex:1;min-width:280px;margin-top:0;}

/* Tabla reporte */
.reporte-card{background:#fff;border:1px solid var(--gris-border);border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,0.04);}
.reporte-card-header{padding:14px 18px;border-bottom:1px solid var(--gris-border);display:flex;justify-content:space-between;align-items:center;position:sticky;top:0;background:#fff;z-index:3;}
.reporte-card-header h2{font-size:1.05rem;font-weight:600;color:var(--texto);}
.reporte-card-header .badge{background:var(--guinda-light);color:var(--guinda);padding:4px 10px;border-radius:12px;font-size:0.72rem;font-weight:600;}

table.reporte{width:100%;border-collapse:collapse;font-size:12.5px;}
table.reporte thead th{background:var(--guinda);color:#fff;padding:10px 12px;text-align:left;font-weight:600;text-transform:uppercase;font-size:0.7rem;letter-spacing:0.4px;border:none;position:sticky;top:55px;z-index:2;}
table.reporte thead th.num{text-align:center;width:11%;}
table.reporte tbody td{padding:9px 12px;border-bottom:1px solid #f0f0f0;vertical-align:middle;}
table.reporte tbody tr:last-child td{border-bottom:none;}

.tr-tipo td{background:#d8dbe0;font-weight:700;color:#222;text-transform:uppercase;font-size:0.78rem;letter-spacing:0.4px;padding-top:8px;padding-bottom:8px;}
.tr-tipo td:first-child{padding-left:18px;border-left:3px solid #999;}
.tr-tipo td.num{text-align:center;color:#222;font-weight:700;font-size:13.5px;}

.tr-nivel td{background:#faf0f2;font-weight:600;color:var(--guinda);font-size:0.95rem;padding-top:11px;padding-bottom:11px;}
.tr-nivel td:first-child{border-left:5px solid var(--guinda);}
.tr-nivel td.num{text-align:center;color:#222;font-weight:700;font-size:14px;}

.tr-sub td:first-child{padding-left:32px;color:#555;font-size:0.82rem;border-left:1px solid #eee;}
.tr-sub td.num{text-align:center;color:#222;font-weight:400;}

.tr-total td{background:linear-gradient(135deg, #611232 0%, #8f1f2c 100%);color:#fff;font-weight:700;font-size:1rem;padding-top:14px;padding-bottom:14px;border-top:3px solid #4a0e26;border-bottom:3px solid #4a0e26;border-left:5px solid #4a0e26;letter-spacing:0.5px;text-shadow:0 1px 1px rgba(0,0,0,0.15);}
.tr-total td.num{text-align:center;color:#fff;font-weight:700;font-size:16px;}

table.reporte td.num{font-variant-numeric:tabular-nums;}

.num-link{color:#222;text-decoration:none;font-weight:400;font-size:13.5px;font-variant-numeric:tabular-nums;letter-spacing:0.2px;border-bottom:1px dashed transparent;transition:border-color 0.15s, color 0.15s;}
.num-link:hover{color:var(--guinda-hover);border-bottom-color:var(--guinda-hover);}
.num-na{color:#bbb;font-weight:400;}

/* Números de TIPO: negro bold. NIVEL: negro bold. TOTAL: blanco bold */
tr.tr-tipo .num-link{color:#222;font-weight:700;font-size:13.5px;}
tr.tr-tipo .num-link:hover{color:var(--guinda-hover);border-bottom-color:var(--guinda-hover);}

tr.tr-nivel .num-link{color:#222;font-weight:700;font-size:14px;}
tr.tr-nivel .num-link:hover{color:var(--guinda-hover);border-bottom-color:var(--guinda-hover);}

tr.tr-total .num-link{color:#fff;font-weight:700;font-size:16px;text-decoration:none;border-bottom:1px dashed rgba(255,255,255,0.5);}
tr.tr-total .num-link:hover{color:#ffd54f;border-bottom-color:#ffd54f;}

/* Toast / notificación del sistema */
.se911-toast{position:fixed;top:24px;right:24px;z-index:99999;min-width:280px;max-width:420px;padding:14px 20px;border-radius:8px;color:#fff;font-size:14px;font-weight:500;display:flex;align-items:center;gap:10px;box-shadow:0 6px 20px rgba(0,0,0,0.25);font-family:"Open Sans","Segoe UI",Arial,sans-serif;opacity:0;transform:translateX(120%);transition:opacity 0.25s ease, transform 0.3s cubic-bezier(0.34,1.56,0.64,1);pointer-events:none;}
.se911-toast i{font-size:18px;flex-shrink:0;}
.se911-toast-show{opacity:1;transform:translateX(0);}
.se911-toast-success{background:linear-gradient(135deg,#611232 0%,#8f1f2c 100%);}
.se911-toast-error{background:linear-gradient(135deg,#b71c1c 0%,#d32f2f 100%);}
.se911-toast-info{background:linear-gradient(135deg,#1565c0 0%,#1976d2 100%);}

@media print {
    body * { visibility: hidden; }
    #area-impresion, #area-impresion * { visibility: visible; }
    #area-impresion { position: absolute; left: 0; top: 0; width: 100%; }
    .print-only-header { display: block !important; margin-bottom: 12px; text-align: center; border-bottom: 2px solid #611232; padding-bottom: 8px; }
}

.notas-pie{margin-top:10px;padding:10px 14px;background:#fff8e1;border-left:3px solid #ff9800;border-radius:4px;font-size:0.75rem;color:#5d4037;line-height:1.6;}
</style>
</head>
<body>
<div class="container">

  <div class="page-header">
    <div class="icon-circle">
      <svg viewBox="0 0 24 24" fill="currentColor"><path d="M3 13h2v-2H3v2zm0 4h2v-2H3v2zm0-8h2V7H3v2zm4 4h14v-2H7v2zm0 4h14v-2H7v2zM7 7v2h14V7H7z"/></svg>
    </div>
    <div>
      <h1>Estadística Estatal por Nivel y Subnivel</h1>
      <div class="subtitle">Ciclo escolar <?= htmlspecialchars($ciclo_seleccionado) ?> · Resumen agregado de la entidad</div>
    </div>
  </div>

  <div class="summary-cards">
    <div class="summary-card">
      <div class="ico alumnos"><i class="fas fa-user-graduate"></i></div>
      <div><div class="lbl">Alumnos</div><div class="val"><?= number_format($total_general['alumnos'], 0) ?></div></div>
    </div>
    <div class="summary-card">
      <div class="ico docentes"><i class="fas fa-chalkboard-teacher"></i></div>
      <div><div class="lbl">Docentes</div><div class="val"><?= number_format($total_general['docentes'], 0) ?></div></div>
    </div>
    <div class="summary-card">
      <div class="ico grupos"><i class="fas fa-users"></i></div>
      <div><div class="lbl">Grupos</div><div class="val"><?= number_format($total_general['grupos'], 0) ?></div></div>
    </div>
    <div class="summary-card">
      <div class="ico escuelas"><i class="fas fa-school"></i></div>
      <div><div class="lbl">Escuelas</div><div class="val"><?= number_format($total_general['escuelas'], 0) ?></div></div>
    </div>
  </div>

  <div class="card">
  <form method="get" action="" id="filtrosForm">
    <div class="filtros-container">
      <div class="field">
        <label for="filtroCiclo">Ciclo:</label>
        <select name="ciclo" id="filtroCiclo">
          <?php foreach($ciclos_disponibles as $c): ?>
            <option value="<?=htmlspecialchars($c)?>" <?=$ciclo_seleccionado===$c?'selected':''?>><?=htmlspecialchars($c)?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="filtroTipo">Tipo:</label>
        <select name="tipo" id="filtroTipo">
          <option value="TODOS" <?=$tipo_seleccionado==='TODOS'?'selected':''?>>TODOS</option>
          <?php foreach($tipos_para_filtro as $tp): ?>
            <option value="<?=htmlspecialchars($tp)?>" <?=$tipo_seleccionado===$tp?'selected':''?>><?=htmlspecialchars($tp)?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="filtroMunicipio">Municipio:</label>
        <select name="mun" id="filtroMunicipio">
          <option value="TODOS" <?=$mun_seleccionado==='TODOS'?'selected':''?>>TODOS</option>
          <?php foreach($municipios_select as $m): ?>
            <option value="<?=htmlspecialchars($m)?>" <?=$mun_seleccionado===$m?'selected':''?>><?=htmlspecialchars($m)?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="filtroControl">Control:</label>
        <select name="control" id="filtroControl">
          <option value="TODOS" <?=$control_seleccionado==='TODOS'?'selected':''?>>TODOS</option>
          <?php foreach($opciones_control as $c): ?>
            <option value="<?=htmlspecialchars($c)?>" <?=$control_seleccionado===$c?'selected':''?>><?=htmlspecialchars($c)?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="filtroZona">Zona:</label>
        <select name="zona" id="filtroZona">
          <option value="TODOS" <?=$zona_seleccionada==='TODOS'?'selected':''?>>TODAS</option>
          <?php foreach($opciones_zona as $z): ?>
            <option value="<?=htmlspecialchars($z)?>" <?=$zona_seleccionada===$z?'selected':''?>><?=htmlspecialchars($z)?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="filtroTurno">Turno:</label>
        <select name="turno" id="filtroTurno">
          <option value="TODOS" <?=$turno_seleccionado==='TODOS'?'selected':''?>>TODOS</option>
          <?php foreach($opciones_turno as $t): ?>
            <option value="<?=htmlspecialchars($t)?>" <?=$turno_seleccionado===$t?'selected':''?>><?=htmlspecialchars($t)?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="filtroNombre">Nombre:</label>
        <input type="text" name="nombre_escuela" id="filtroNombre" value="<?=htmlspecialchars($nombre_escuela_sel)?>">
      </div>
      <div class="field">
        <label for="filtroNivel">Nivel:</label>
        <select name="nivel_detalle" id="filtroNivel">
          <option value="TODOS" <?=$nivel_detalle_sel==='TODOS'?'selected':''?>>Todos</option>
          <?php foreach($niveles_para_filtro as $n): ?>
            <option value="<?=htmlspecialchars($n)?>" <?=$nivel_detalle_sel===$n?'selected':''?>><?=htmlspecialchars($n)?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="filtroLocalidad">Localidad:</label>
        <select name="loc" id="filtroLocalidad">
          <option value="TODOS" <?=$loc_seleccionada==='TODOS'?'selected':''?>>TODOS</option>
          <?php foreach($localidades_unicas as $loc_val): ?>
            <option value="<?=htmlspecialchars($loc_val)?>" <?=$loc_seleccionada===$loc_val?'selected':''?>><?=htmlspecialchars($loc_val)?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="filtroSubcontrol">Subcontrol:</label>
        <select name="subcontrol" id="filtroSubcontrol">
          <option value="TODOS" <?=$subcontrol_seleccionado==='TODOS'?'selected':''?>>TODOS</option>
          <?php foreach($opciones_subcontrol as $sc): ?>
            <option value="<?=htmlspecialchars($sc)?>" <?=$subcontrol_seleccionado===$sc?'selected':''?>><?=htmlspecialchars($sc)?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="filtroAmbito">Ámbito:</label>
        <select name="ambito" id="filtroAmbito">
          <option value="TODOS" <?=$ambito_seleccionado==='TODOS'?'selected':''?>>TODOS</option>
          <?php foreach($opciones_ambito as $a): ?>
            <option value="<?=htmlspecialchars($a)?>" <?=$ambito_seleccionado===$a?'selected':''?>><?=htmlspecialchars($a)?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="filtroModalidad">Modalidad:</label>
        <select name="modalidad" id="filtroModalidad">
          <option value="TODOS" <?=$modalidad_seleccionada==='TODOS'?'selected':''?>>TODOS</option>
          <?php foreach($modalidades_para_filtro as $md): ?>
            <option value="<?=htmlspecialchars($md)?>" <?=$modalidad_seleccionada===$md?'selected':''?>><?=htmlspecialchars($md)?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="filtroCCT">CCT:</label>
        <input type="text" name="cct" id="filtroCCT" value="<?=htmlspecialchars($cct_seleccionado)?>">
      </div>
      <div class="field">
        <label for="filtroSubnivel">SubNivel:</label>
        <select name="subnivel_detalle" id="filtroSubnivel">
          <option value="TODOS" <?=$subnivel_detalle_sel==='TODOS'?'selected':''?>>TODOS</option>
          <?php foreach($subniveles_para_filtro as $sn): ?>
            <option value="<?=htmlspecialchars($sn)?>" <?=$subnivel_detalle_sel===$sn?'selected':''?>><?=htmlspecialchars($sn)?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="btn-filtros">
        <button type="submit" id="btnAplicar"><i class="fas fa-filter"></i> Aplicar Filtros</button>
        <button type="button" id="btnLimpiar">Limpiar</button>
      </div>
    </div>
  </form>
  </div>

  <div class="reporte-card">
    <div class="reporte-card-header">
      <h2>Estadística Estatal General</h2>
      <span class="badge">Ciclo <?= htmlspecialchars($ciclo_seleccionado) ?></span>
    </div>
    <div id="area-impresion">
      <div class="print-only-header" style="display:none;">
        <h1 style="margin:0;font-size:16px;color:#611232;">Estadística Estatal por Nivel y Subnivel</h1>
        <div style="font-size:11px;color:#666;margin-top:2px;">Ciclo <?= htmlspecialchars($ciclo_seleccionado) ?></div>
      </div>
      <table class="reporte" id="tablaReporte">
        <thead>
          <tr>
            <th>Nivel educativo / Subnivel</th>
            <th class="num">Alumnos</th>
            <th class="num">Docentes*</th>
            <th class="num">Grupos</th>
            <th class="num">Escuelas</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach($estructura as $tipo_key => $tipo_data):
              $tipo_nombre = $tipo_data['label'];
        ?>
          <tr class="tr-tipo">
            <td><?= htmlspecialchars($tipo_nombre) ?></td>
            <td class="num"><?= crearEnlace($tipo_data['sum']['alumnos'], 'alumnos', '', '', $tipo_nombre) ?></td>
            <td class="num"><?= crearEnlace($tipo_data['sum']['docentes'], 'docentes', '', '', $tipo_nombre) ?></td>
            <td class="num"><?= crearEnlace($tipo_data['sum']['grupos'], 'grupos', '', '', $tipo_nombre) ?></td>
            <td class="num"><?= crearEnlace($tipo_data['sum']['escuelas'], 'escuelas', '', '', $tipo_nombre) ?></td>
          </tr>
          <?php foreach($tipo_data['niveles'] as $nivel_key => $nivel_data):
                $nivel_nombre = $nivel_data['label'];
          ?>
          <tr class="tr-nivel">
            <td><?= htmlspecialchars($nivel_nombre) ?></td>
            <td class="num"><?= crearEnlace($nivel_data['sum']['alumnos'], 'alumnos', $nivel_nombre, '', $tipo_nombre) ?></td>
            <td class="num"><?= crearEnlace($nivel_data['sum']['docentes'], 'docentes', $nivel_nombre, '', $tipo_nombre) ?></td>
            <td class="num"><?= crearEnlace($nivel_data['sum']['grupos'], 'grupos', $nivel_nombre, '', $tipo_nombre) ?></td>
            <td class="num"><?= crearEnlace($nivel_data['sum']['escuelas'], 'escuelas', $nivel_nombre, '', $tipo_nombre) ?></td>
          </tr>
          <?php foreach($nivel_data['subniveles'] as $sub): ?>
          <tr class="tr-sub">
            <td><?= htmlspecialchars($sub['nombre']) ?></td>
            <td class="num"><?= crearEnlace($sub['alumnos'], 'alumnos', $nivel_nombre, $sub['nombre'], $tipo_nombre) ?></td>
            <td class="num"><?= crearEnlace($sub['docentes'], 'docentes', $nivel_nombre, $sub['nombre'], $tipo_nombre) ?></td>
            <td class="num"><?= crearEnlace($sub['grupos'], 'grupos', $nivel_nombre, $sub['nombre'], $tipo_nombre) ?></td>
            <td class="num"><?= crearEnlace($sub['escuelas'], 'escuelas', $nivel_nombre, $sub['nombre'], $tipo_nombre) ?></td>
          </tr>
          <?php endforeach; ?>
          <?php endforeach; ?>
        <?php endforeach; ?>
          <tr class="tr-total">
            <td>TOTAL GENERAL</td>
            <td class="num"><?= crearEnlace($total_general['alumnos'], 'alumnos') ?></td>
            <td class="num"><?= crearEnlace($total_general['docentes'], 'docentes') ?></td>
            <td class="num"><?= crearEnlace($total_general['grupos'], 'grupos') ?></td>
            <td class="num"><?= crearEnlace($total_general['escuelas'], 'escuelas') ?></td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <div class="footer-bar">
    <div class="notas-pie">
      *Docentes calculados con la misma configuración del Concentrado General (columna DOCENTES TOTAL).<br>
      **La suma de docentes y escuelas en Superior y Formación para el Trabajo puede no coincidir con sus totales, pues existen docentes y escuelas que abarcan más de una modalidad.
    </div>
    <div class="export-toolbar">
      <button class="btn-exp btn-copy" onclick="copiarTabla()"><i class="fas fa-copy"></i> Copiar</button>
      <button class="btn-exp btn-excel" onclick="exportarExcel()"><i class="fas fa-file-excel"></i> Excel</button>
      <button class="btn-exp btn-img" onclick="exportarImagen()"><i class="fas fa-image"></i> Imagen</button>
      <button class="btn-exp btn-pdf" onclick="exportarPDF()"><i class="fas fa-file-pdf"></i> PDF</button>
      <button class="btn-exp btn-print" onclick="imprimirTabla()"><i class="fas fa-print"></i> Imprimir</button>
    </div>
  </div>

</div>

<script>
const cascadaMunLoc = <?=$js_cascada_mun_loc?>;
const cascadaCtrlSub = <?=$js_cascada_ctrl_sub?>;
const cascadaTipoNivel = <?=$js_cascada_tipo_nivel?>;
const cascadaTipoNivelSub = <?=$js_cascada_tipo_nivel_sub?>;
const cascadaNivelSub = <?=$js_cascada_nivel_sub?>;

function fillSelect(sel, items, allLabel) {
    const current = sel.val();
    sel.empty();
    sel.append($('<option>', {value: 'TODOS', text: allLabel || 'TODOS'}));
    (items || []).forEach(function(v){
        sel.append($('<option>', {value: v, text: v}));
    });
    if(current && (current === 'TODOS' || (items || []).indexOf(current) !== -1)) {
        sel.val(current);
    } else {
        sel.val('TODOS');
    }
}

function rebuildCascadas() {
    const mun = $('#filtroMunicipio').val();
    if(mun === 'TODOS' || !mun) {
        const todasLocs = [];
        Object.keys(cascadaMunLoc).forEach(function(m){ cascadaMunLoc[m].forEach(function(l){ if(todasLocs.indexOf(l)===-1) todasLocs.push(l); }); });
        todasLocs.sort();
        fillSelect($('#filtroLocalidad'), todasLocs, 'TODOS');
    } else {
        fillSelect($('#filtroLocalidad'), cascadaMunLoc[mun] || [], 'TODOS');
    }

    const ctrl = $('#filtroControl').val();
    if(ctrl === 'TODOS' || !ctrl) {
        const todosSub = [];
        Object.keys(cascadaCtrlSub).forEach(function(c){ cascadaCtrlSub[c].forEach(function(sc){ if(todosSub.indexOf(sc)===-1) todosSub.push(sc); }); });
        todosSub.sort();
        fillSelect($('#filtroSubcontrol'), todosSub, 'TODOS');
    } else {
        fillSelect($('#filtroSubcontrol'), cascadaCtrlSub[ctrl] || [], 'TODOS');
    }

    const tipo = $('#filtroTipo').val();
    let nivelesVisibles = [];
    if(tipo === 'TODOS' || !tipo) {
        Object.keys(cascadaTipoNivel).forEach(function(t){ cascadaTipoNivel[t].forEach(function(n){ if(nivelesVisibles.indexOf(n)===-1) nivelesVisibles.push(n); }); });
        nivelesVisibles.sort();
    } else {
        nivelesVisibles = cascadaTipoNivel[tipo] || [];
    }
    fillSelect($('#filtroNivel'), nivelesVisibles, 'Todos');

    const nivel = $('#filtroNivel').val();
    let subnivelesVisibles = [];
    if(tipo !== 'TODOS' && tipo) {
        if(nivel !== 'TODOS' && nivel && cascadaTipoNivelSub[tipo] && cascadaTipoNivelSub[tipo][nivel]) {
            subnivelesVisibles = cascadaTipoNivelSub[tipo][nivel];
        } else if(cascadaTipoNivelSub[tipo]) {
            const allSn = new Set();
            Object.keys(cascadaTipoNivelSub[tipo]).forEach(function(n){
                (cascadaTipoNivelSub[tipo][n] || []).forEach(function(sn){ allSn.add(sn); });
            });
            subnivelesVisibles = Array.from(allSn).sort();
        }
    } else {
        if(nivel !== 'TODOS' && nivel && cascadaNivelSub[nivel]) {
            subnivelesVisibles = cascadaNivelSub[nivel];
        } else {
            const allSn = new Set();
            Object.keys(cascadaNivelSub).forEach(function(n){
                (cascadaNivelSub[n] || []).forEach(function(sn){ allSn.add(sn); });
            });
            subnivelesVisibles = Array.from(allSn).sort();
        }
    }
    fillSelect($('#filtroSubnivel'), subnivelesVisibles, 'TODOS');
}

$('#filtroMunicipio').on('change', rebuildCascadas);
$('#filtroControl').on('change', rebuildCascadas);
$('#filtroTipo').on('change', rebuildCascadas);
$('#filtroNivel').on('change', rebuildCascadas);
rebuildCascadas();

$('#btnLimpiar').on('click', function() {
    $('#filtroMunicipio').val('TODOS');
    $('#filtroControl').val('TODOS');
    $('#filtroSubcontrol').val('TODOS');
    $('#filtroTurno').val('TODOS');
    $('#filtroAmbito').val('TODOS');
    $('#filtroZona').val('TODOS');
    $('#filtroCCT').val('');
    $('#filtroNombre').val('');
    $('#filtroNivel').val('TODOS');
    $('#filtroSubnivel').val('TODOS');
    $('#filtroTipo').val('TODOS');
    $('#filtroModalidad').val('TODOS');
    $('#filtroLocalidad').val('TODOS');
    rebuildCascadas();
    $('#filtrosForm').submit();
});

function exportarExcel() {
    let tabla = document.getElementById("tablaReporte");
    let wb = XLSX.utils.table_to_book(tabla, {sheet: "Estadística"});
    XLSX.writeFile(wb, "Estadistica_Estatal_Ciclo_<?=$ciclo_seleccionado?>.xlsx");
    showToast('Archivo Excel descargado', 'success');
}
function exportarPDF() {
    showToast('Generando PDF...', 'info');
    const tabla = document.getElementById('tablaReporte');
    // Clonar la tabla y limpiar estilos de links (evitar azul/subrayado del navegador)
    const clon = tabla.cloneNode(true);
    clon.querySelectorAll('a').forEach(function(a) {
        a.style.textDecoration = 'none';
        a.style.color = 'inherit';
        a.style.borderBottom = 'none';
    });
    // Resetear colores heredados que el navegador aplicaría a <a>
    const style = document.createElement('style');
    style.textContent = 'a, a:link, a:visited{text-decoration:none !important;color:inherit !important;}';
    const wrapper = document.createElement('div');
    wrapper.style.cssText = 'padding:14px;font-family:"Open Sans",Arial,sans-serif;background:#fff;';
    wrapper.appendChild(style);
    const header = document.createElement('div');
    header.style.cssText = 'text-align:center;margin-bottom:10px;border-bottom:2px solid #611232;padding-bottom:8px;';
    header.innerHTML = '<h1 style="margin:0;font-size:16px;color:#611232;">Estadística Estatal por Nivel y Subnivel</h1><div style="font-size:11px;color:#666;margin-top:3px;">Ciclo escolar <?=$ciclo_seleccionado?></div>';
    wrapper.appendChild(header);
    wrapper.appendChild(clon);
    const footer = document.createElement('div');
    footer.style.cssText = 'margin-top:8px;font-size:9px;color:#666;border-top:1px solid #ddd;padding-top:6px;';
    footer.innerHTML = '*Docentes calculados con la misma configuración del Concentrado General (columna DOCENTES TOTAL).<br>**La suma de docentes y escuelas en Superior y Formación para el Trabajo puede no coincidir con sus totales.';
    wrapper.appendChild(footer);
    document.body.appendChild(wrapper);
    const opt = {
        margin: [8, 8, 8, 8],
        filename: 'Estadistica_Estatal_<?=$ciclo_seleccionado?>.pdf',
        image: { type: 'jpeg', quality: 0.98 },
        html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff' },
        jsPDF: { unit: 'mm', format: 'letter', orientation: 'portrait' },
        pagebreak: { mode: ['avoid-all', 'css', 'legacy'] }
    };
    html2pdf().set(opt).from(wrapper).save().then(function() {
        document.body.removeChild(wrapper);
        showToast('PDF descargado correctamente', 'success');
    }).catch(function() {
        if(wrapper.parentNode) document.body.removeChild(wrapper);
        showToast('Error al generar PDF', 'error');
    });
}
function exportarImagen() {
    showToast('Generando imagen...', 'info');
    const tabla = document.getElementById('tablaReporte');
    html2canvas(tabla, { scale: 2, useCORS: true, backgroundColor: '#ffffff' }).then(canvas => {
        let enlace = document.createElement('a');
        enlace.download = 'Estadistica_Estatal_<?=$ciclo_seleccionado?>.png';
        enlace.href = canvas.toDataURL("image/png");
        enlace.click();
        showToast('Imagen descargada', 'success');
    }).catch(function() {
        showToast('Error al generar imagen', 'error');
    });
}
function imprimirTabla() {
    // Abre ventana solo con la tabla
    const tabla = document.getElementById('tablaReporte').outerHTML;
    const estilos = `
        <style>
            *{box-sizing:border-box;}
            body{font-family:"Open Sans",Arial,sans-serif;padding:18px;color:#222;margin:0;}
            a, a:link, a:visited, a:hover, a:active{text-decoration:none !important;color:inherit !important;}
            .num-link, .num-link:link, .num-link:visited, .num-link:hover, .num-link:active{text-decoration:none !important;border-bottom:none !important;color:inherit !important;}
            .print-header{text-align:center;margin-bottom:14px;border-bottom:2px solid #611232;padding-bottom:10px;}
            .print-header h1{margin:0;font-size:18px;color:#611232;}
            .print-header div{font-size:12px;color:#666;margin-top:4px;}
            table{width:100%;border-collapse:collapse;font-size:11.5px;}
            thead th{background:#611232 !important;color:#fff !important;padding:8px;text-align:left;text-transform:uppercase;font-size:10.5px;border:none;}
            thead th.num{text-align:center;}
            tbody td{padding:7px 9px;border-bottom:1px solid #f0f0f0;}
            td.num{text-align:center;font-variant-numeric:tabular-nums;}
            .tr-tipo td{background:#d8dbe0 !important;font-weight:700;color:#222 !important;text-transform:uppercase;font-size:10.5px;padding-top:7px;padding-bottom:7px;}
            .tr-tipo td:first-child{padding-left:18px;border-left:3px solid #999;}
            .tr-tipo td.num{color:#222 !important;font-weight:700;}
            .tr-nivel td{background:#faf0f2 !important;font-weight:600;color:#611232 !important;padding-top:10px;padding-bottom:10px;}
            .tr-nivel td:first-child{border-left:4px solid #611232;}
            .tr-nivel td.num{color:#222 !important;font-weight:700;}
            .tr-sub td:first-child{padding-left:30px;color:#555;}
            .tr-sub td.num{color:#222 !important;font-weight:400;}
            .tr-total td{background:#611232 !important;color:#fff !important;font-weight:700;padding-top:12px;padding-bottom:12px;}
            .tr-total td.num{color:#fff !important;font-weight:700;}
            tr.tr-total .num-link{color:#fff !important;font-weight:700;}
            .footer-note{margin-top:10px;font-size:9.5px;color:#666;border-top:1px solid #ddd;padding-top:8px;}
            @media print {
                body{padding:8px;}
                thead{display:table-header-group;}
                tr{page-break-inside:avoid;}
            }
        </style>
    `;
    const win = window.open('', '_blank', 'width=900,height=700');
    win.document.write('<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Reporte Estatal - Ciclo <?=$ciclo_seleccionado?></title>' + estilos + '</head><body>');
    win.document.write('<div class="print-header"><h1>Estadística Estatal por Nivel y Subnivel</h1><div>Ciclo escolar <?=$ciclo_seleccionado?></div></div>');
    win.document.write(tabla);
    win.document.write('<div class="footer-note">*Docentes calculados con la misma configuración del Concentrado General (columna DOCENTES TOTAL).<br>**La suma de docentes y escuelas en Superior y Formación para el Trabajo puede no coincidir con sus totales.</div>');
    win.document.write('</body></html>');
    win.document.close();
    win.focus();
    setTimeout(function(){ win.print(); }, 350);
}
function showToast(mensaje, tipo) {
    let toast = document.getElementById('se911-toast');
    if(!toast) {
        toast = document.createElement('div');
        toast.id = 'se911-toast';
        document.body.appendChild(toast);
    }
    toast.className = 'se911-toast se911-toast-' + (tipo || 'success') + ' se911-toast-show';
    toast.innerHTML = '<i class="fas ' + (tipo === 'error' ? 'fa-times-circle' : 'fa-check-circle') + '"></i> ' + mensaje;
    clearTimeout(window.__se911ToastTimer);
    window.__se911ToastTimer = setTimeout(function() {
        toast.classList.remove('se911-toast-show');
    }, 2800);
}

function copiarTabla() {
    let tabla = document.getElementById('tablaReporte');
    let rango = document.createRange();
    rango.selectNode(tabla);
    window.getSelection().removeAllRanges();
    window.getSelection().addRange(rango);
    try {
        document.execCommand('copy');
        showToast('Tabla copiada al portapapeles', 'success');
    } catch (err) {
        showToast('Error al copiar la tabla', 'error');
    }
    window.getSelection().removeAllRanges();
}
</script>
</body>
</html>
<?php if(isset($cn)) $cn->close(); ?>
