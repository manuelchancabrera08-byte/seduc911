<?php
/*──────────────────────────────────────────────────────────
  Tarjeta por Municipio y Tipo - Sistema Estadístico 911
  Adaptada a la vista consolidada vista_ubicaciones_optimizada,
  con los mismos desplegables y patrón de filtros que resumenestadistico.php.
  Tabla cruzada Municipio x Categoría de Tipo con 4 métricas por celda.
──────────────────────────────────────────────────────────*/

/* 1. Conexión ----------------------------------------------------------------*/
$cn = new mysqli(
    'srv689.hstgr.io',
    'u406857932_manuel',
    'Seduc26!',
    'u406857932_f911'
);
if ($cn->connect_error) {
    die("Error de conexión: " . $cn->connect_error);
}
$cn->set_charset('utf8mb4');

$tabla_principal = 'vista_ubicaciones_optimizada';

/* 2. Detectar nombres reales de columnas (mismo patrón que resumenestadistico.php) */
$cols_reales = [];
$res_cols = $cn->query("SHOW COLUMNS FROM $tabla_principal");
if ($res_cols) { while ($r = $res_cols->fetch_assoc()) $cols_reales[] = $r['Field']; if ($res_cols instanceof mysqli_result) $res_cols->free(); }
$cols_lower = array_map('strtolower', $cols_reales);

function buscar_columna_ambito($posibles, $cols_lower, $cols_real) {
    foreach ($posibles as $p) {
        $idx = array_search(strtolower($p), $cols_lower);
        if ($idx !== false) return $cols_real[$idx];
    }
    return null;
}

$col_ciclo      = buscar_columna_ambito(['CICLO', 'ciclo'], $cols_lower, $cols_reales);
$col_mun        = buscar_columna_ambito(['MUNICIPIO', 'municipio', 'C_NOM_MUN'], $cols_lower, $cols_reales);
$col_control    = buscar_columna_ambito(['CONTROL', 'control'], $cols_lower, $cols_reales);
$col_subcontrol = buscar_columna_ambito(['SUBCONTROL', 'subcontrol'], $cols_lower, $cols_reales);
$col_zona       = buscar_columna_ambito(['ZONA', 'zona'], $cols_lower, $cols_reales);
$col_turno      = buscar_columna_ambito(['TURNO', 'turno'], $cols_lower, $cols_reales);
$col_ambito     = buscar_columna_ambito(['AMBITO', 'ambito'], $cols_lower, $cols_reales);
$col_loc        = buscar_columna_ambito(['LOCALIDAD', 'localidad'], $cols_lower, $cols_reales);
$col_tipo       = buscar_columna_ambito(['TIPO', 'tipo'], $cols_lower, $cols_reales);
$col_nivel      = buscar_columna_ambito(['NIVEL', 'nivel'], $cols_lower, $cols_reales);
$col_subnivel   = buscar_columna_ambito(['SUBNIVEL', 'subnivel'], $cols_lower, $cols_reales);
$col_modalidad  = buscar_columna_ambito(['MODALIDAD', 'modalidad'], $cols_lower, $cols_reales);
$col_alumnos    = buscar_columna_ambito(['MATRICULA', 'matricula'], $cols_lower, $cols_reales);
$col_docentes   = buscar_columna_ambito(['DOCENTES', 'docentes'], $cols_lower, $cols_reales);
$col_grupos     = buscar_columna_ambito(['GRUPOS', 'grupos'], $cols_lower, $cols_reales);
$col_escuelas   = buscar_columna_ambito(['ESCUELAS_INI', 'escuelas_ini'], $cols_lower, $cols_reales);

/* 3. Parámetros GET -----------------------------------------------------------*/
$ciclo   = $_GET['ciclo']   ?? '2025-2026';
$mun     = $_GET['mun']     ?? 'TODOS';
$control = $_GET['control'] ?? 'TODOS';
$subcontrol = $_GET['subcontrol'] ?? 'TODOS';
$zona    = $_GET['zona']    ?? 'TODOS';
$turno   = $_GET['turno']   ?? 'TODOS';
$loc     = $_GET['loc']     ?? 'TODOS';
$tipo    = $_GET['tipo']    ?? 'TODOS';
$modalidad = $_GET['modalidad'] ?? 'TODOS';
$nivel_detalle   = $_GET['nivel_detalle']   ?? 'TODOS';
$subnivel_detalle = $_GET['subnivel_detalle'] ?? 'TODOS';
$ambito_f = $_GET['ambito'] ?? 'TODOS';

if(function_exists('opcache_reset')) {
    opcache_reset();
}
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

/* 4. Helper seguro (0 si falla) ----------------------------------------------*/
$Q = function ($sql) use ($cn) {
    $r = $cn->query($sql);
    if ($r === false) {
        error_log("Error SQL: " . $cn->error . " | SQL: " . $sql);
        return 0;
    }
    $f = $r->fetch_assoc();
    if ($r instanceof mysqli_result) $r->free();
    return $f ? ($f['v'] ?? 0) : 0;
};

/* 5. Ciclos disponibles -----------------------------------------------------*/
$ciclos_disponibles = [];
$res_ciclos = $cn->query("SELECT DISTINCT `$col_ciclo` FROM $tabla_principal WHERE `$col_ciclo` IS NOT NULL AND `$col_ciclo` != '' ORDER BY `$col_ciclo` DESC");
if ($res_ciclos) { while ($r = $res_ciclos->fetch_row()) $ciclos_disponibles[] = $r[0]; if ($res_ciclos instanceof mysqli_result) $res_ciclos->free(); }
if (empty($ciclos_disponibles)) $ciclos_disponibles = ['2025-2026', '2024-2025', '2023-2024'];

$ciclo_short = $ciclo;
if (preg_match('/^(\d{4})[-\/](\d{4})$/', $ciclo, $m)) {
    $ciclo_short = substr($m[1], 2, 2) . substr($m[2], 2, 2);
}

/* 6. Listas para los selects (cargadas desde la BD) -----------------------*/
function cargar_opciones_ambito($cn, $tabla, $columna, $where_extra = '') {
    $opciones = [];
    if (!$columna) return $opciones;
    $col = $columna;
    $sql = "SELECT DISTINCT `$col` FROM $tabla WHERE `$col` IS NOT NULL AND `$col` != '' $where_extra ORDER BY `$col`";
    $r = $cn->query($sql);
    if ($r) { while ($row = $r->fetch_row()) $opciones[] = $row[0]; if ($r instanceof mysqli_result) $r->free(); }
    return $opciones;
}

$ciclo_esc = $cn->real_escape_string($ciclo);
$where_ciclo = ($col_ciclo) ? "AND `$col_ciclo`='$ciclo_esc'" : '';

$municipios_select  = cargar_opciones_ambito($cn, $tabla_principal, $col_mun, $where_ciclo);
$opciones_control   = cargar_opciones_ambito($cn, $tabla_principal, $col_control, $where_ciclo);
$opciones_subcontrol= $col_subcontrol ? cargar_opciones_ambito($cn, $tabla_principal, $col_subcontrol, $where_ciclo) : [];
$opciones_zona      = cargar_opciones_ambito($cn, $tabla_principal, $col_zona, $where_ciclo);
$opciones_turno     = $col_turno ? cargar_opciones_ambito($cn, $tabla_principal, $col_turno, $where_ciclo) : [];
$opciones_ambito    = $col_ambito ? cargar_opciones_ambito($cn, $tabla_principal, $col_ambito, '') : [];
$opciones_tipo      = $col_tipo ? cargar_opciones_ambito($cn, $tabla_principal, $col_tipo, $where_ciclo) : [];
$opciones_modalidad = $col_modalidad ? cargar_opciones_ambito($cn, $tabla_principal, $col_modalidad, $where_ciclo) : [];
$opciones_nivel     = $col_nivel ? cargar_opciones_ambito($cn, $tabla_principal, $col_nivel, $where_ciclo) : [];
$opciones_subnivel  = $col_subnivel ? cargar_opciones_ambito($cn, $tabla_principal, $col_subnivel, $where_ciclo) : [];

/* 7. Localidades únicas para el selector -------------------------------*/
$opciones_localidad = $col_loc ? cargar_opciones_ambito($cn, $tabla_principal, $col_loc, $where_ciclo) : [];

/* 8. Municipios para las filas de la tabla (orden alfabético) */
$municipios_filas = $municipios_select;
sort($municipios_filas, SORT_NATURAL | SORT_FLAG_CASE);

/* 9. Tipos del sistema como columnas individuales (cada TIPO con 4 métricas) */
$tipos_cabecera = [
    ['key' => 'INICIAL',                  'label' => 'INICIAL'],
    ['key' => 'BÁSICA',                   'label' => 'BÁSICA'],
    ['key' => 'APOYO A LA EDUCACIÓN',     'label' => 'APOYO A LA EDUCACIÓN'],
    ['key' => 'ESPECIAL',                 'label' => 'ESPECIAL'],
    ['key' => 'PARA ADULTOS',             'label' => 'PARA ADULTOS'],
    ['key' => 'MEDIA SUPERIOR',           'label' => 'MEDIA SUPERIOR'],
    ['key' => 'SUPERIOR',                 'label' => 'SUPERIOR'],
    ['key' => 'CAPACITACIÓN',             'label' => 'CAPACITACIÓN']
];

/* 10. Métricas y columnas a calcular ---------------------------------------*/
$metricas = [
    'alumnos'   => ['col' => $col_alumnos,  'label_corto' => 'ALUMN.', 'label' => 'Alumnos'],
    'docentes'  => ['col' => $col_docentes, 'label_corto' => 'DOCEN.', 'label' => 'Docentes*'],
    'grupos'    => ['col' => $col_grupos,   'label_corto' => 'GRUP.',  'label' => 'Grupos'],
    'escuelas'  => ['col' => $col_escuelas, 'label_corto' => 'ESCUEL.', 'label' => 'Escuelas']
];

/* 10. Condiciones WHERE (se aplican a las consultas de datos) --------------*/
function ambito_where($cn, $val, $col) {
    if ($val === 'TODOS' || $val === '' || !$col) return '';
    return " AND `$col`='" . $cn->real_escape_string($val) . "'";
}

$where_base = "`$col_ciclo`='" . $cn->real_escape_string($ciclo) . "'"
    . ambito_where($cn, $mun, $col_mun)
    . ambito_where($cn, $control, $col_control)
    . ambito_where($cn, $subcontrol, $col_subcontrol)
    . ambito_where($cn, $zona, $col_zona)
    . ambito_where($cn, $turno, $col_turno)
    . ambito_where($cn, $loc, $col_loc)
    . ambito_where($cn, $tipo, $col_tipo)
    . ambito_where($cn, $modalidad, $col_modalidad)
    . ambito_where($cn, $nivel_detalle, $col_nivel)
    . ambito_where($cn, $subnivel_detalle, $col_subnivel)
    . ambito_where($cn, $ambito_f, $col_ambito);

/* 11. Cálculo de totales por Municipio x TIPO x Métrica --------------------*/
$data = [];
// Totales por estado para fila TOTAL ESTATAL: [tipo][metrica]
$totales_estado = [];
foreach ($tipos_cabecera as $tc) {
    foreach (array_keys($metricas) as $m_key) {
        $totales_estado[$tc['key']][$m_key] = 0;
    }
}
// Totales por estado columna TOTAL MUNICIPIO: [metrica]
$totales_estado_total_mun = ['alumnos' => 0, 'docentes' => 0, 'grupos' => 0, 'escuelas' => 0];

foreach ($municipios_filas as $mun_nombre) {
    $mun_esc = $cn->real_escape_string($mun_nombre);
    $data[$mun_nombre] = ['_total_mun' => ['alumnos' => 0, 'docentes' => 0, 'grupos' => 0, 'escuelas' => 0]];

    foreach ($tipos_cabecera as $tc) {
        $tipo_esc = $cn->real_escape_string($tc['key']);
        $where = $where_base . " AND `$col_mun`='" . $mun_esc . "' AND `$col_tipo`='" . $tipo_esc . "'";

        foreach ($metricas as $m_key => $m_info) {
            $col = $m_info['col'];
            if (!$col) {
                $data[$mun_nombre][$tc['key']][$m_key] = 0;
                continue;
            }
            $col_dec = "CAST(`$col` AS DECIMAL(10,2))";
            $filtro_escuelas = (strtoupper($col) === 'ESCUELAS_INI') ? " AND CAST(`$col` AS DECIMAL(10,2)) > 0" : "";

            $val = (float)$Q("SELECT IFNULL(SUM($col_dec),0) AS v FROM $tabla_principal WHERE $where $filtro_escuelas");
            $data[$mun_nombre][$tc['key']][$m_key] = $val;
            $data[$mun_nombre]['_total_mun'][$m_key] += $val;
            $totales_estado[$tc['key']][$m_key] += $val;
            $totales_estado_total_mun[$m_key] += $val;
        }
    }
}

/* 13. Helper para redactar la cadena de filtros activos -------------------*/
function filtros_texto_municipio_tipo($ciclo, $nivel, $subnivel, $control, $subcontrol, $zona, $turno, $modalidad, $loc, $ambito) {
    $parts = [];
    $parts[] = 'Ciclo: ' . $ciclo;
    if ($nivel !== 'TODOS' && $nivel !== '')        $parts[] = 'Nivel: ' . $nivel;
    if ($subnivel !== 'TODOS' && $subnivel !== '')  $parts[] = 'Subnivel: ' . $subnivel;
    if ($control !== 'TODOS')         $parts[] = 'Control: ' . $control;
    if ($subcontrol !== 'TODOS')      $parts[] = 'Subcontrol: ' . $subcontrol;
    if ($zona !== 'TODOS')            $parts[] = 'Zona: ' . $zona;
    if ($turno !== 'TODOS')           $parts[] = 'Turno: ' . $turno;
    if ($modalidad !== 'TODOS')       $parts[] = 'Modalidad: ' . $modalidad;
    if ($loc !== 'TODOS' && $loc !== '') $parts[] = 'Localidad: ' . $loc;
    if ($ambito !== 'TODOS')          $parts[] = 'Ámbito: ' . $ambito;
    return implode(' | ', $parts);
}

/* 14. Función para crear enlace al detalle (mismo patrón que tarjeta_nivel.php) */
function crear_enlace_detalle_municipio_tipo($valor, $params) {
    if (!is_numeric($valor) || $valor == 0) {
        return '<span class="num-na">—</span>';
    }
    $defaults = [
        'ciclo' => '', 'mun' => 'TODOS', 'control' => 'TODOS', 'ambito' => 'TODOS',
        'zona' => 'TODOS', 'turno' => 'TODOS', 'subcontrol' => 'TODOS', 'modalidad' => 'TODOS',
        'nivel_detalle' => 'TODOS', 'subnivel_detalle' => 'TODOS',
        'loc' => 'TODOS', 'cct' => '', 'nombre_escuela' => '',
        'tipo_dato' => 'alumnos', 'tipo_padre' => ''
    ];
    $params = array_merge($defaults, $params);
    if ($params['loc'] === '' || $params['loc'] === null) unset($params['loc']);
    if ($params['tipo_padre'] === '' || $params['tipo_padre'] === null) unset($params['tipo_padre']);
    $url_params = http_build_query($params);
    return '<a href="detalle_subnivel.php?' . $url_params . '" target="_blank" class="num-link">' . number_format($valor) . '</a>';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Tarjeta por Municipio y Tipo - <?= htmlspecialchars(filtros_texto_municipio_tipo($ciclo, $nivel_detalle, $subnivel_detalle, $control, $subcontrol, $zona, $turno, $modalidad, $loc, $ambito_f)) ?></title>
    <link rel="icon" type="image/png" href="<?= $base_url ?>favicon.png">
    <link rel="shortcut icon" href="<?= $base_url ?>favicon.png">

    <script src="https://code.jquery.com/jquery-3.7.0.js"></script>

    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.dataTables.min.css">
    <script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">

<style>
:root{--negro:#000;--blanco:#fff;--gris:#f4f4f4;--guinda:#611232;--guinda-hover:#4a0f26}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:"Open Sans",Arial,sans-serif;background:var(--blanco);color:var(--negro);line-height:1.5;padding:0}
header{background:var(--guinda);color:var(--blanco);display:flex;align-items:center;padding:16px 28px;border-top:none;border-bottom:none;box-shadow:none}
header img{height:55px;margin-right:24px;filter:drop-shadow(0 2px 4px rgba(0,0,0,0.2))}
header h1{font-size:1.3rem;font-weight:700;line-height:1.2}
.container{width:98%;max-width:1500px;margin:32px auto}
select,input[type="text"]{padding:6px 12px;border:1px solid var(--negro);border-radius:4px;background:var(--blanco);font-size:14px;margin-left:6px;min-width:140px}
.filtros-container{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px 16px;margin-bottom:24px;align-items:end;padding:18px;background:#fafafa;border-radius:8px;border:1px solid #e0e0e0}
.filtros-container label{margin:0!important;display:flex;flex-direction:column;gap:4px;font-weight:600;color:#333;font-size:0.82rem}
.filtros-container select,.filtros-container input[type="text"]{padding:8px 10px;border:1px solid #ccc;border-radius:5px;background:#fff;font-size:0.85rem;min-width:0;width:100%;margin:0;transition:border-color 0.2s, box-shadow 0.2s}
.filtros-container select:focus,.filtros-container input[type="text"]:focus{outline:none;border-color:var(--guinda);box-shadow:0 0 0 2px rgba(97,18,50,0.15)}
.filtros-container button{font-size:0.85rem;background-color:#6c757d;color:#fff;border:1px solid #6c757d;border-radius:5px;cursor:pointer;padding:8px 14px;margin:0;font-weight:600;transition:background-color 0.2s}
.filtros-container button:hover{background-color:#5a6268}
.filtros-limpiar-wrapper{grid-column:1 / -1;display:flex;justify-content:center;margin-top:4px}
.filtros-limpiar-wrapper button{min-width:240px;padding:10px 20px;font-size:0.95rem}
.btn-aplicar{background-color:var(--guinda)!important;border-color:var(--guinda)!important;color:#fff}
.btn-aplicar:hover{background-color:var(--guinda-hover)!important;border-color:var(--guinda-hover)!important}
.filtro-activo{background-color:#d4edda!important;border-color:#28a745!important;color:#155724!important}

.botones-exportar-top{display:flex;flex-wrap:wrap;justify-content:center;gap:8px;margin:0 auto 20px auto;max-width:760px;padding:0 0 8px 0}
.botones-exportar-top .dt-button{background-image:none!important;border:none;border-radius:6px!important;padding:9px 16px!important;cursor:pointer;font-size:0.85rem;font-weight:600;color:#fff!important;box-shadow:0 1px 3px rgba(0,0,0,0.15);transition:all 0.2s;display:inline-flex;align-items:center;gap:6px}
.botones-exportar-top .dt-button:hover{opacity:0.9;transform:translateY(-1px);box-shadow:0 3px 6px rgba(0,0,0,0.2)}
.botones-exportar-top .dt-button i{margin-right:0}
.botones-exportar-top .buttons-copy{background-color:#6c757d!important}
.botones-exportar-top .buttons-excel{background-color:#28a745!important}
.botones-exportar-top .buttons-image{background-color:#007bff!important}
.botones-exportar-top .buttons-pdf{background-color:#dc3545!important}
.botones-exportar-top .buttons-print{background-color:#17a2b8!important}

.table-wrap{overflow-x:auto;overflow-y:clip;margin:24px auto 24px;width:95%;max-width:100%;position:relative;-webkit-overflow-scrolling:touch}
#tabla-municipio-tipo{border-collapse:separate!important;border-spacing:0;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,0.1);min-width:1200px;width:auto;overflow:visible!important;border-radius:0}
#tabla-municipio-tipo th,#tabla-municipio-tipo td{padding:8px 6px;border-right:1px solid var(--negro);border-bottom:1px solid var(--negro);text-align:center;font-size:0.82rem;position:relative}
#tabla-municipio-tipo th{font-weight:600;text-transform:uppercase;letter-spacing:0.3px;color:#fff;border-top:1px solid var(--negro)}
#tabla-municipio-tipo th:first-child,#tabla-municipio-tipo td:first-child{border-left:1px solid var(--negro)}
#tabla-municipio-tipo th.th-municipio{background:var(--guinda);vertical-align:middle;text-align:left;width:140px;min-width:140px;max-width:140px;position:sticky;left:0;z-index:5;box-shadow:2px 0 4px rgba(0,0,0,0.25)}
#tabla-municipio-tipo th.th-tipo-guinda{background:var(--guinda)}
#tabla-municipio-tipo th.th-tipo-claro{background:#8f1f2c}
#tabla-municipio-tipo th.th-total-mun{background:#3d0817}
#tabla-municipio-tipo td.celda-nivel{text-align:left;font-weight:600;background:#f4f4f4;position:sticky;left:0;z-index:1;min-width:140px;max-width:140px;box-shadow:2px 0 4px rgba(0,0,0,0.25)}
#tabla-municipio-tipo td.td-tipo-guinda{background:#fce4ec}
#tabla-municipio-tipo td.td-tipo-claro{background:#fff0f3}
#tabla-municipio-tipo td.td-total-mun{background:#e8e8e8;font-weight:700}
#tabla-municipio-tipo tbody tr:hover td{filter:brightness(0.97)}
#tabla-municipio-tipo tbody tr:hover td.celda-nivel{filter:none;background:#e8e8e8}
#tabla-municipio-tipo tr.fila-total td{background:#d6e3f0!important;color:var(--guinda);font-weight:700;font-size:0.82rem;letter-spacing:0.2px}
#tabla-municipio-tipo tr.fila-total td.celda-nivel{background:#d6e3f0!important;color:var(--guinda);font-weight:700;font-size:0.82rem;position:sticky;left:0;z-index:4;box-shadow:2px 0 4px rgba(0,0,0,0.25);min-width:140px;max-width:140px}
#tabla-municipio-tipo tr.fila-total.sticky-fixed{position:fixed;bottom:0;z-index:100;display:table;table-layout:fixed;width:auto;box-shadow:0 -4px 12px rgba(0,0,0,0.3);background:#d6e3f0}
#tabla-municipio-tipo tr.fila-total.sticky-fixed td{background:#d6e3f0!important;color:var(--guinda);font-weight:700;font-size:0.82rem;padding:6px 8px;border-right:1px solid var(--negro);border-bottom:1px solid var(--negro);border-top:2px solid var(--guinda);white-space:nowrap}
#tabla-municipio-tipo tr.fila-total.sticky-fixed td.celda-nivel{position:sticky;left:0;background:#d6e3f0!important;color:var(--guinda);font-weight:700;min-width:140px;max-width:140px;text-align:left;box-shadow:2px 0 4px rgba(0,0,0,0.25)}
caption{caption-side:top;margin-bottom:12px;text-align:left;color:var(--guinda)}
caption .caption-titulo{font-size:1.4rem;font-weight:700}
caption .caption-filtros{font-size:1rem;font-weight:400;font-style:italic}
table{width:100%;border-collapse:collapse;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,0.1);border-radius:8px;overflow:hidden}
th,td{padding:10px 8px;border:1px solid var(--negro);text-align:center}
th{background:var(--guinda);color:var(--blanco);font-weight:600;text-transform:uppercase;font-size:0.85rem;letter-spacing:0.3px}
tr:nth-child(even) td{background:var(--gris)}
.fila-total td{background:#d6e3f0!important;font-weight:700;color:var(--guinda);font-size:1rem}
.fila-total:hover td{background:#c5d8eb!important}
tr:hover td{background:#e8f4ff}

.num-link{color:#222;text-decoration:none;font-weight:600;display:block;padding:0;margin:0;transition:color 0.15s}
.num-link:hover{color:var(--guinda-hover);text-decoration:underline}
.num-na{color:#bbb;font-weight:400}

footer{margin-top:48px;text-align:center;font-size:.85rem;color:var(--negro);padding:12px 0;border-top:2px solid var(--guinda);background:#f8f9fa;border-radius:0 0 8px 8px}

.dt-buttons{margin-bottom:15px;display:flex;flex-wrap:wrap;gap:6px}
.dt-buttons .dt-button{background-image:none!important;border:1px solid transparent;border-radius:4px!important;padding:8px 14px!important;margin-left:0!important;cursor:pointer;font-size:13px;font-weight:600;color:#fff!important;box-shadow:0 1px 2px rgba(0,0,0,0.05);transition:all 0.2s;display:inline-flex;align-items:center;gap:5px}
.dt-buttons .dt-button:hover{opacity:0.9;transform:translateY(-1px)}
.dt-buttons .dt-button i{margin-right:0}
.dt-buttons .dt-button.buttons-copy{background-color:#6c757d!important}
.dt-buttons .dt-button.buttons-excel{background-color:#28a745!important}
.dt-buttons .dt-button.buttons-image{background-color:#007bff!important}
.dt-buttons .dt-button.buttons-pdf{background-color:#dc3545!important}
.dt-buttons .dt-button.buttons-print{background-color:#17a2b8!important}

.notas{margin-top:14px;padding:10px 14px;background:#fff8e1;border-left:3px solid #ff9800;border-radius:4px;font-size:0.8rem;color:#5d4037}

.celda-nivel{text-align:left;font-weight:600}
@media print { .filtros-container, .botones-exportar-top { display: none !important; } }
</style>
</head>
<body>

<header>
  <img id="logoHeader" src="<?= $base_url ?>assets/img/logo.svg" alt="Logo 911" onerror="this.onerror=null; this.style.display='none';">
  <h1>Tarjeta por Municipio y Tipo - <?= htmlspecialchars(filtros_texto_municipio_tipo($ciclo, $nivel_detalle, $subnivel_detalle, $control, $subcontrol, $zona, $turno, $modalidad, $loc, $ambito_f)) ?></h1>
</header>

<style>.header{border-top:none!important}</style>

<div class="container">
  <form method="get" action="" id="filtrosForm">
    <div class="filtros-container">
      <label><strong>Ciclo:</strong>
        <select name="ciclo" onchange="this.form.submit()">
          <?php foreach ($ciclos_disponibles as $c): ?>
            <option value="<?= htmlspecialchars($c) ?>" <?= ($ciclo === $c) ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><strong>Tipo:</strong>
        <select name="tipo" onchange="this.form.submit()">
          <option value="TODOS" <?= ($tipo === 'TODOS') ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($opciones_tipo as $t_opt): ?>
            <option value="<?= htmlspecialchars($t_opt) ?>" <?= ($tipo === $t_opt) ? 'selected' : '' ?>><?= htmlspecialchars($t_opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><strong>Nivel:</strong>
        <select name="nivel_detalle" onchange="this.form.submit()">
          <option value="TODOS" <?= ($nivel_detalle === 'TODOS') ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($opciones_nivel as $n_opt): ?>
            <option value="<?= htmlspecialchars($n_opt) ?>" <?= ($nivel_detalle === $n_opt) ? 'selected' : '' ?>><?= htmlspecialchars($n_opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><strong>Subnivel:</strong>
        <select name="subnivel_detalle" onchange="this.form.submit()">
          <option value="TODOS" <?= ($subnivel_detalle === 'TODOS') ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($opciones_subnivel as $sn_opt): ?>
            <option value="<?= htmlspecialchars($sn_opt) ?>" <?= ($subnivel_detalle === $sn_opt) ? 'selected' : '' ?>><?= htmlspecialchars($sn_opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><strong>Municipio:</strong>
        <select name="mun" onchange="this.form.submit()">
          <option value="TODOS" <?= ($mun === 'TODOS') ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($municipios_select as $m_item): ?>
            <option value="<?= htmlspecialchars($m_item) ?>" <?= ($mun === $m_item) ? 'selected' : '' ?>><?= htmlspecialchars($m_item) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><strong>Control:</strong>
        <select name="control" onchange="this.form.submit()">
          <option value="TODOS" <?= ($control === 'TODOS') ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($opciones_control as $c_opt): ?>
            <option value="<?= htmlspecialchars($c_opt) ?>" <?= ($control === $c_opt) ? 'selected' : '' ?>><?= htmlspecialchars($c_opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><strong>Subcontrol:</strong>
        <select name="subcontrol" onchange="this.form.submit()">
          <option value="TODOS" <?= ($subcontrol === 'TODOS') ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($opciones_subcontrol as $sc_opt): ?>
            <option value="<?= htmlspecialchars($sc_opt) ?>" <?= ($subcontrol === $sc_opt) ? 'selected' : '' ?>><?= htmlspecialchars($sc_opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><strong>Ámbito:</strong>
        <select name="ambito" onchange="this.form.submit()">
          <option value="TODOS" <?= ($ambito_f === 'TODOS') ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($opciones_ambito as $a_opt): ?>
            <option value="<?= htmlspecialchars($a_opt) ?>" <?= ($ambito_f === $a_opt) ? 'selected' : '' ?>><?= htmlspecialchars($a_opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><strong>Zona:</strong>
        <select name="zona" onchange="this.form.submit()">
          <option value="TODOS" <?= ($zona === 'TODOS') ? 'selected' : '' ?>>TODAS</option>
          <?php foreach ($opciones_zona as $z_opt): ?>
            <option value="<?= htmlspecialchars($z_opt) ?>" <?= ($zona === $z_opt) ? 'selected' : '' ?>><?= htmlspecialchars($z_opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><strong>Turno:</strong>
        <select name="turno" onchange="this.form.submit()">
          <option value="TODOS" <?= ($turno === 'TODOS') ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($opciones_turno as $t_opt): ?>
            <option value="<?= htmlspecialchars($t_opt) ?>" <?= ($turno === $t_opt) ? 'selected' : '' ?>><?= htmlspecialchars($t_opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><strong>Modalidad:</strong>
        <select name="modalidad" onchange="this.form.submit()">
          <option value="TODOS" <?= ($modalidad === 'TODOS') ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($opciones_modalidad as $md_opt): ?>
            <option value="<?= htmlspecialchars($md_opt) ?>" <?= ($modalidad === $md_opt) ? 'selected' : '' ?>><?= htmlspecialchars($md_opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label for="filtroLocalidad"><strong>Localidad:</strong>
        <select name="loc" id="filtroLocalidad" onchange="this.form.submit()">
          <option value="TODOS" <?= ($loc === 'TODOS' || $loc === '') ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($opciones_localidad as $loc_opt): ?>
            <option value="<?= htmlspecialchars($loc_opt) ?>" <?= ($loc === $loc_opt) ? 'selected' : '' ?>><?= htmlspecialchars($loc_opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <div class="filtros-limpiar-wrapper">
        <button type="button" id="limpiarFiltroLocalidad" title="Limpiar todos los filtros">Limpiar</button>
      </div>
    </div>
  </form>

  <div class="botones-exportar-top">
    <button id="btnCopiarTop" class="dt-button buttons-copy"><i class="far fa-copy"></i> Copiar</button>
    <button id="btnExcelTop" class="dt-button buttons-excel"><i class="far fa-file-excel"></i> Excel</button>
    <button id="btnImagenTop" class="dt-button buttons-image"><i class="far fa-image"></i> Imagen</button>
    <button id="btnPDFTop" class="dt-button buttons-pdf"><i class="far fa-file-pdf"></i> PDF</button>
    <button id="btnImprimirTop" class="dt-button buttons-print"><i class="fas fa-print"></i> Imprimir</button>
  </div>

  <div class="table-wrap">
    <table id="tabla-municipio-tipo">
      <caption>
        <span class="caption-titulo">Cruce Municipio y Tipo</span><span class="caption-filtros"> – <?= htmlspecialchars(filtros_texto_municipio_tipo($ciclo, $nivel_detalle, $subnivel_detalle, $control, $subcontrol, $zona, $turno, $modalidad, $loc, $ambito_f)) ?></span>
      </caption>
      <thead>
        <tr>
          <th rowspan="2" class="th-municipio">MUNICIPIO</th>
          <?php foreach ($tipos_cabecera as $idx => $tc):
              $color_class = ($idx % 2 === 0) ? 'th-tipo-guinda' : 'th-tipo-claro'; ?>
            <th colspan="4" class="<?= $color_class ?>"><?= htmlspecialchars($tc['label']) ?></th>
          <?php endforeach; ?>
          <th colspan="4" class="th-total-mun">TOTAL MUNICIPIO</th>
        </tr>
        <tr>
          <?php foreach ($tipos_cabecera as $idx => $tc):
              $color_class = ($idx % 2 === 0) ? 'th-tipo-guinda' : 'th-tipo-claro'; ?>
            <?php foreach ($metricas as $m_info): ?>
              <th class="<?= $color_class ?>"><?= htmlspecialchars($m_info['label_corto']) ?></th>
            <?php endforeach; ?>
          <?php endforeach; ?>
          <?php foreach ($metricas as $m_info): ?>
            <th class="th-total-mun"><?= htmlspecialchars($m_info['label_corto']) ?></th>
          <?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($municipios_filas as $mun_nombre):
            $params_base = [
                'ciclo' => $ciclo, 'mun' => $mun_nombre, 'control' => $control, 'subcontrol' => $subcontrol,
                'zona' => $zona, 'turno' => $turno, 'modalidad' => $modalidad,
                'nivel_detalle' => $nivel_detalle, 'subnivel_detalle' => $subnivel_detalle,
                'loc' => $loc, 'ambito' => $ambito_f
            ];
        ?>
        <tr>
          <td class="celda-nivel"><?= htmlspecialchars($mun_nombre) ?></td>
          <?php foreach ($tipos_cabecera as $idx => $tc):
              $color_class = ($idx % 2 === 0) ? 'td-tipo-guinda' : 'td-tipo-claro';
              $tipo_principal = $tc['key'];
              foreach ($metricas as $m_key => $_m): ?>
              <td class="<?= $color_class ?>"><?= crear_enlace_detalle_municipio_tipo($data[$mun_nombre][$tipo_principal][$m_key] ?? 0, array_merge($params_base, ['tipo_dato' => $m_key, 'tipo_padre' => $tipo_principal])) ?></td>
          <?php endforeach; endforeach; ?>
          <td class="td-total-mun"><strong><?= crear_enlace_detalle_municipio_tipo($data[$mun_nombre]['_total_mun']['alumnos'],  array_merge($params_base, ['tipo_dato' => 'alumnos',  'tipo_padre' => ''])) ?></strong></td>
          <td class="td-total-mun"><strong><?= crear_enlace_detalle_municipio_tipo($data[$mun_nombre]['_total_mun']['docentes'], array_merge($params_base, ['tipo_dato' => 'docentes', 'tipo_padre' => ''])) ?></strong></td>
          <td class="td-total-mun"><strong><?= crear_enlace_detalle_municipio_tipo($data[$mun_nombre]['_total_mun']['grupos'],   array_merge($params_base, ['tipo_dato' => 'grupos',   'tipo_padre' => ''])) ?></strong></td>
          <td class="td-total-mun"><strong><?= crear_enlace_detalle_municipio_tipo($data[$mun_nombre]['_total_mun']['escuelas'], array_merge($params_base, ['tipo_dato' => 'escuelas', 'tipo_padre' => ''])) ?></strong></td>
        </tr>
        <?php endforeach; ?>
        <tr class="fila-total">
          <td style="text-align: left;">TOTAL ESTATAL</td>
          <?php foreach ($tipos_cabecera as $idx => $tc):
              $color_class = ($idx % 2 === 0) ? 'td-tipo-guinda' : 'td-tipo-claro';
              $tipo_principal = $tc['key'];
              foreach ($metricas as $m_key => $_m): ?>
              <td class="<?= $color_class ?>"><strong><?= number_format($totales_estado[$tipo_principal][$m_key] ?? 0) ?></strong></td>
          <?php endforeach; endforeach; ?>
          <td class="td-total-mun"><strong><?= number_format($totales_estado_total_mun['alumnos']) ?></strong></td>
          <td class="td-total-mun"><strong><?= number_format($totales_estado_total_mun['docentes']) ?></strong></td>
          <td class="td-total-mun"><strong><?= number_format($totales_estado_total_mun['grupos']) ?></strong></td>
          <td class="td-total-mun"><strong><?= number_format($totales_estado_total_mun['escuelas']) ?></strong></td>
        </tr>
      </tbody>
    </table>
  </div>

  </div>

<?php $cn->close(); ?>

<script>
$(document).ready(function() {
    var pageTitle = $('title').text();
    var tableId = 'tabla-municipio-tipo';

    // Inicializar la única tabla en modo "solo tabla" (sin botones automáticos, sin paginación, sin búsqueda)
    var table = $('#' + tableId).DataTable({
        paging: false, searching: false, ordering: false, info: false, lengthChange: false,
        dom: 't', buttons: []
    });

    function currentTitle() {
        return pageTitle;
    }

    $('#btnCopiarTop').on('click', function() {
        var tableEl = document.getElementById(tableId);
        var range = document.createRange(); var sel = window.getSelection();
        sel.removeAllRanges(); range.selectNodeContents(tableEl); sel.addRange(range);
        document.execCommand('copy'); sel.removeAllRanges();
        alert('Datos copiados al portapapeles');
    });

    $('#btnExcelTop').on('click', function() {
        var tableEl = document.getElementById(tableId);
        var tablaHtml = tableEl.outerHTML;
        var html = '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"><style>'
            + 'table { border-collapse: collapse; width: 100%; }'
            + 'th { background-color: #611232; color: #ffffff; border: 1px solid #000000; font-weight: bold; padding: 6px; text-align: center; }'
            + 'td { border: 1px solid #000000; text-align: center; padding: 6px; }'
            + 'td:first-child { text-align: left; }'
            + 'caption { font-size: 14px; font-weight: bold; text-align: left; color: #611232; margin-bottom: 8px; }'
            + '.fila-total td { background-color: #d6e3f0; color: #611232; font-weight: bold; }'
            + '</style></head><body><h2>' + currentTitle() + '</h2>' + tablaHtml + '</body></html>';
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([html], { type: 'application/vnd.ms-excel' }));
        a.download = 'Tarjeta_Municipio_<?= $ciclo_short ?>.xls';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
    });

    $('#btnImagenTop').on('click', function() {
        var tableEl = document.getElementById(tableId);
        var tituloExtra = document.createElement('h2');
        tituloExtra.innerText = currentTitle();
        tituloExtra.style.textAlign = 'center';
        tituloExtra.style.marginBottom = '12px';
        tituloExtra.style.color = '#611232';
        tableEl.insertBefore(tituloExtra, tableEl.querySelector('caption'));
        html2canvas(tableEl, { scale: 2, useCORS: true, backgroundColor: '#ffffff', logging: false }).then(function(canvas) {
            tableEl.removeChild(tituloExtra);
            var link = document.createElement('a');
            link.download = 'Tarjeta_Municipio_<?= $ciclo_short ?>.png';
            link.href = canvas.toDataURL('image/png');
            document.body.appendChild(link); link.click(); document.body.removeChild(link);
        });
    });

    $('#btnPDFTop').on('click', function() {
        var tableEl = document.getElementById(tableId);
        var tituloExtra = document.createElement('h2');
        tituloExtra.innerText = currentTitle();
        tituloExtra.style.textAlign = 'center';
        tituloExtra.style.marginBottom = '12px';
        tituloExtra.style.color = '#611232';
        tableEl.insertBefore(tituloExtra, tableEl.querySelector('caption'));
        var opt = {
            margin: 0.4,
            filename: 'Tarjeta_Municipio_<?= $ciclo_short ?>.pdf',
            image: { type: 'jpeg', quality: 0.98 },
            html2canvas: { scale: 2 },
            jsPDF: { unit: 'in', format: 'letter', orientation: 'landscape' }
        };
        if (typeof html2pdf === 'function') {
            html2pdf().set(opt).from(tableEl).save().then(function() { tableEl.removeChild(tituloExtra); });
        } else {
            tableEl.removeChild(tituloExtra);
            alert('La librería html2pdf no está cargada.');
        }
    });

    $('#btnImprimirTop').on('click', function() { window.print(); });

    // Botón "Limpiar": pone todos los desplegables en TODOS (excepto ciclo) y envía el formulario
    $("#limpiarFiltroLocalidad").on('click', function() {
        $('#filtrosForm select').each(function() {
            if (this.name !== 'ciclo') {
                this.value = 'TODOS';
            }
        });
        $('#filtrosForm').submit();
    });

    // Fila TOTAL ESTATAL fija al fondo del viewport cuando se hace scroll vertical
    (function() {
        var $row = $('#tabla-municipio-tipo tr.fila-total');
        var $wrap = $('.table-wrap');
        var $table = $('#tabla-municipio-tipo');
        if (!$row.length || !$wrap.length) return;

        function updateStickyTotal() {
            var rowEl = $row[0];
            var wrapEl = $wrap[0];
            var wrapRect = wrapEl.getBoundingClientRect();
            var rowRect = rowEl.getBoundingClientRect();

            // La fila se "fija" cuando su parte inferior está por debajo del viewport
            // y aún hay contenido de la tabla visible arriba
            var isFixed = rowRect.top > window.innerHeight;

            if (isFixed) {
                if (!$row.hasClass('sticky-fixed')) {
                    // Guardar la posición horizontal original
                    var origLeft = wrapRect.left;
                    var origRight = window.innerWidth - wrapRect.right;
                    $row.css({ left: origLeft + 'px', right: origRight + 'px' });
                    $row.addClass('sticky-fixed');
                }
            } else {
                if ($row.hasClass('sticky-fixed')) {
                    $row.removeClass('sticky-fixed');
                    $row.css({ left: '', right: '' });
                }
            }
        }

        // Sincronizar scroll horizontal de la fila fija con la tabla
        $wrap.on('scroll', function() {
            if ($row.hasClass('sticky-fixed')) {
                $row.css('transform', 'translateX(' + (-$wrap.scrollLeft()) + 'px)');
            }
        });

        $(window).on('scroll resize', updateStickyTotal);
        updateStickyTotal();
    })();
});
</script>
</body>
</html>
