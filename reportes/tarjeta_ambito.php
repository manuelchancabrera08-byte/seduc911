<?php
/*──────────────────────────────────────────────────────────
  Tarjeta por Ámbito (Urbano / Rural) - Sistema Estadístico 911
  Adaptada a la vista consolidada vista_ubicaciones_optimizada,
  con los mismos desplegables y patrón de filtros que resumenestadistico.php.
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

/* 8. Categorías de tipos para las filas de la tabla (siempre los 8 TIPOs del sistema) */
$tipos_del_sistema = ['INICIAL', 'BÁSICA', 'APOYO A LA EDUCACIÓN', 'ESPECIAL', 'PARA ADULTOS', 'MEDIA SUPERIOR', 'CAPACITACIÓN', 'SUPERIOR'];
$categorias_tipos = [];
foreach ($tipos_del_sistema as $t) {
    $categorias_tipos[$t] = [$t];
}

/* 9. Métricas y columnas a calcular ----------------------------------------*/
$metricas = [
    'alumnos'   => ['col' => $col_alumnos,  'label' => 'Matrícula', 'titulo' => 'Alumnos'],
    'docentes'  => ['col' => $col_docentes, 'label' => 'Docentes*', 'titulo' => 'Docentes'],
    'grupos'    => ['col' => $col_grupos,   'label' => 'Grupos',    'titulo' => 'Grupos'],
    'escuelas'  => ['col' => $col_escuelas, 'label' => 'Escuelas',  'titulo' => 'Escuelas']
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

/* 11. Cálculo de totales por TIPO y ámbito -------------------------------*/
$data = [];
foreach ($categorias_tipos as $cat => $tipos_cat) {
    $tipos_in = "'" . implode("','", array_map([$cn, 'real_escape_string'], $tipos_cat)) . "'";
    $where_cat = $where_base . " AND `$col_tipo` IN ($tipos_in)";

    $cond_urbano = ($col_ambito) ? " AND `$col_ambito`='URBANO'" : '';
    $cond_rural  = ($col_ambito) ? " AND `$col_ambito`='RURAL'"  : '';

    foreach ($metricas as $m_key => $m_info) {
        $col = $m_info['col'];
        if (!$col) {
            $data[$cat]['URBANO'][$m_key] = 0;
            $data[$cat]['RURAL'][$m_key]  = 0;
            continue;
        }
        $col_dec = "CAST(`$col` AS DECIMAL(10,2))";
        $filtro_escuelas = (strtoupper($col) === 'ESCUELAS_INI') ? " AND CAST(`$col` AS DECIMAL(10,2)) > 0" : "";

        $data[$cat]['URBANO'][$m_key] = $Q("SELECT IFNULL(SUM($col_dec),0) AS v FROM $tabla_principal WHERE $where_cat $cond_urbano $filtro_escuelas");
        $data[$cat]['RURAL'][$m_key]  = $Q("SELECT IFNULL(SUM($col_dec),0) AS v FROM $tabla_principal WHERE $where_cat $cond_rural $filtro_escuelas");
    }
}

/* 12. TOTAL GENERAL --------------------------------------------------------*/
foreach ($metricas as $m_key => $_) {
    $data['TOTAL GENERAL']['URBANO'][$m_key] = 0;
    $data['TOTAL GENERAL']['RURAL'][$m_key]  = 0;
    foreach ($categorias_tipos as $cat => $_tipos) {
        $data['TOTAL GENERAL']['URBANO'][$m_key] += $data[$cat]['URBANO'][$m_key];
        $data['TOTAL GENERAL']['RURAL'][$m_key]  += $data[$cat]['RURAL'][$m_key];
    }
}

/* 13. Helper de formato -----------------------------------------------------*/
function fmt_pct_ambito($pct) {
    if ($pct <= 0) return '0%';
    if ($pct >= 100) return '100.0%';
    return number_format($pct, 1) . '%';
}

/* 14. Helper para redactar la cadena de filtros activos -------------------*/
function filtros_texto_ambito($ciclo, $tipo, $nivel, $subnivel, $mun, $control, $subcontrol, $zona, $turno, $modalidad, $loc, $ambito) {
    $parts = [];
    $parts[] = 'Ciclo: ' . $ciclo;
    if ($tipo !== 'TODOS')            $parts[] = 'Tipo: ' . $tipo;
    if ($nivel !== 'TODOS' && $nivel !== '')        $parts[] = 'Nivel: ' . $nivel;
    if ($subnivel !== 'TODOS' && $subnivel !== '')  $parts[] = 'Subnivel: ' . $subnivel;
    if ($mun !== 'TODOS')             $parts[] = 'Municipio: ' . $mun;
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
function crear_enlace_detalle_ambito($valor, $params) {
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
    $url_params = http_build_query($params);
    return '<a href="detalle_subnivel.php?' . $url_params . '" target="_blank" class="num-link">' . number_format($valor) . '</a>';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Tarjeta por Ámbito - <?= htmlspecialchars(filtros_texto_ambito($ciclo, $tipo, $nivel_detalle, $subnivel_detalle, $mun, $control, $subcontrol, $zona, $turno, $modalidad, $loc, $ambito_f)) ?></title>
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

.table-wrap{overflow:visible;margin:24px auto 24px;width:80%}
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
  <h1>Tarjeta por Ámbito - <?= htmlspecialchars(filtros_texto_ambito($ciclo, $tipo, $nivel_detalle, $subnivel_detalle, $mun, $control, $subcontrol, $zona, $turno, $modalidad, $loc, $ambito_f)) ?></h1>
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

  <?php foreach ($metricas as $m_key => $m_info): ?>
  <div class="table-wrap">
    <table id="tabla-<?= htmlspecialchars($m_key) ?>" data-metrica="<?= htmlspecialchars($m_info['titulo']) ?>">
      <caption>
        <span class="caption-titulo"><?= htmlspecialchars($m_info['titulo']) ?> por Ámbito</span><span class="caption-filtros"> – <?= htmlspecialchars(filtros_texto_ambito($ciclo, $tipo, $nivel_detalle, $subnivel_detalle, $mun, $control, $subcontrol, $zona, $turno, $modalidad, $loc, $ambito_f)) ?></span>
      </caption>
      <thead>
        <tr>
          <th rowspan="2" style="vertical-align: middle; width: 28%;">TIPO</th>
          <th colspan="2">URBANO</th>
          <th colspan="2">RURAL</th>
          <th colspan="2">TOTAL</th>
        </tr>
        <tr>
          <th><?= htmlspecialchars($m_info['label']) ?></th>
          <th>%</th>
          <th><?= htmlspecialchars($m_info['label']) ?></th>
          <th>%</th>
          <th><?= htmlspecialchars($m_info['label']) ?></th>
          <th>%</th>
        </tr>
      </thead>
      <tbody>
        <?php
        $tot_urb = 0; $tot_rur = 0;
        foreach ($categorias_tipos as $cat => $tipos_cat):
            $urb = (float)($data[$cat]['URBANO'][$m_key] ?? 0);
            $rur = (float)($data[$cat]['RURAL'][$m_key]  ?? 0);
            $tot = $urb + $rur;
            $tot_urb += $urb; $tot_rur += $rur;
            $pct_urb = $tot > 0 ? ($urb / $tot) * 100 : 0;
            $pct_rur = $tot > 0 ? ($rur / $tot) * 100 : 0;
            $tipo_principal = $tipos_cat[0];

            $params_urbano = [
                'ciclo' => $ciclo, 'mun' => $mun, 'control' => $control, 'subcontrol' => $subcontrol,
                'zona' => $zona, 'turno' => $turno, 'modalidad' => $modalidad,
                'nivel_detalle' => $nivel_detalle, 'subnivel_detalle' => $subnivel_detalle,
                'loc' => $loc, 'ambito' => 'URBANO', 'tipo_dato' => $m_key, 'tipo_padre' => $tipo_principal
            ];
            $params_rural = array_merge($params_urbano, ['ambito' => 'RURAL']);
            $params_total = array_merge($params_urbano, ['ambito' => 'TODOS']);
        ?>
        <tr>
          <td class="celda-nivel"><?= htmlspecialchars($cat) ?></td>
          <td><?= crear_enlace_detalle_ambito($urb, $params_urbano) ?></td>
          <td><?= fmt_pct_ambito($pct_urb) ?></td>
          <td><?= crear_enlace_detalle_ambito($rur, $params_rural) ?></td>
          <td><?= fmt_pct_ambito($pct_rur) ?></td>
          <td><strong><?= crear_enlace_detalle_ambito($tot, $params_total) ?></strong></td>
          <td><strong><?= $tot > 0 ? '100.0%' : '0%' ?></strong></td>
        </tr>
        <?php endforeach; ?>
        <?php
        $tot_gral = $tot_urb + $tot_rur;
        $pct_tot_urb = $tot_gral > 0 ? ($tot_urb / $tot_gral) * 100 : 0;
        $pct_tot_rur = $tot_gral > 0 ? ($tot_rur / $tot_gral) * 100 : 0;
        ?>
        <tr class="fila-total">
          <td style="text-align: left;">TOTAL GENERAL</td>
          <td><?= number_format($tot_urb) ?></td>
          <td><?= fmt_pct_ambito($pct_tot_urb) ?></td>
          <td><?= number_format($tot_rur) ?></td>
          <td><?= fmt_pct_ambito($pct_tot_rur) ?></td>
          <td><?= number_format($tot_gral) ?></td>
          <td><?= $tot_gral > 0 ? '100.0%' : '0%' ?></td>
        </tr>
      </tbody>
    </table>
  </div>
  <?php endforeach; ?>

  <div class="notas">
    *Directores con grupo, docentes frente a grupo y docentes especiales.
  </div>
</div>

<?php $cn->close(); ?>

<script>
$(document).ready(function() {
    var pageTitle = $('title').text();

    // Inicializar las 4 tablas en modo "solo tabla" (sin botones automáticos, sin paginación, sin búsqueda)
    var tableIds = ['tabla-alumnos', 'tabla-docentes', 'tabla-grupos', 'tabla-escuelas'];
    var tables = {};

    tableIds.forEach(function(id) {
        var t = $('#' + id).DataTable({
            paging: false, searching: false, ordering: false, info: false, lengthChange: false,
            dom: 't', buttons: []
        });
        tables[id] = t;
    });

    // Detectar la tabla "activa" (la que está visible en el viewport) para que los botones operen sobre ella
    var activeTableId = 'tabla-alumnos';
    function updateActiveTable() {
        var viewportTop = $(window).scrollTop();
        var bestId = activeTableId;
        var bestDist = Infinity;
        tableIds.forEach(function(id) {
            var top = $('#' + id).offset();
            if (top) {
                var dist = Math.abs(top.top - viewportTop - 100);
                if (top.top > viewportTop - 50 && dist < bestDist) {
                    bestDist = dist;
                    bestId = id;
                }
            }
        });
        activeTableId = bestId;
    }
    $(window).on('scroll resize', updateActiveTable);

    // Vincular los botones manuales a acciones que operan sobre la tabla activa
    var metricasTitulos = {
        'tabla-alumnos': 'Alumnos',
        'tabla-docentes': 'Docentes',
        'tabla-grupos': 'Grupos',
        'tabla-escuelas': 'Escuelas'
    };
    function currentTitle() {
        return pageTitle + ' – ' + (metricasTitulos[activeTableId] || '');
    }

    // Helper para "limpiar" el HTML de los enlaces (devolver solo el texto)
    function plainTextNode(node) {
        var H = $(node).html();
        if (H === undefined) return '';
        var T = $('<div>').html(H);
        T.find('a').each(function() { $(this).replaceWith($(this).text()); });
        return T.text().replace(/\s\s+/g, ' ').trim();
    }

    $('#btnCopiarTop').on('click', function() {
        var tableEl = document.getElementById(activeTableId);
        var range = document.createRange(); var sel = window.getSelection();
        sel.removeAllRanges(); range.selectNodeContents(tableEl); sel.addRange(range);
        document.execCommand('copy'); sel.removeAllRanges();
        alert('Datos copiados al portapapeles');
    });

    $('#btnExcelTop').on('click', function() {
        var tableEl = document.getElementById(activeTableId);
        var tituloMetrica = metricasTitulos[activeTableId] || '';
        var tablaHtml = tableEl.outerHTML;
        var html = '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"><style>'
            + 'table { border-collapse: collapse; width: 100%; }'
            + 'th { background-color: #611232; color: #ffffff; border: 1px solid #000000; font-weight: bold; padding: 6px; }'
            + 'td { border: 1px solid #000000; text-align: center; padding: 6px; }'
            + 'td:first-child { text-align: left; }'
            + 'caption { font-size: 14px; font-weight: bold; text-align: left; color: #611232; margin-bottom: 8px; }'
            + '.fila-total td { background-color: #d6e3f0; color: #611232; font-weight: bold; }'
            + '</style></head><body><h2>' + currentTitle() + '</h2>' + tablaHtml + '</body></html>';
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([html], { type: 'application/vnd.ms-excel' }));
        a.download = 'Tarjeta_Ambito_' + tituloMetrica + '_<?= $ciclo_short ?>.xls';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
    });

    $('#btnImagenTop').on('click', function() {
        var tableEl = document.getElementById(activeTableId);
        var captionEl = tableEl.querySelector('caption');
        var tituloExtra = document.createElement('h2');
        tituloExtra.innerText = currentTitle();
        tituloExtra.style.textAlign = 'center';
        tituloExtra.style.marginBottom = '12px';
        tituloExtra.style.color = '#611232';
        tableEl.insertBefore(tituloExtra, captionEl);
        html2canvas(tableEl, { scale: 2, useCORS: true, backgroundColor: '#ffffff', logging: false }).then(function(canvas) {
            tableEl.removeChild(tituloExtra);
            var link = document.createElement('a');
            link.download = 'Tarjeta_Ambito_' + (metricasTitulos[activeTableId] || '') + '_<?= $ciclo_short ?>.png';
            link.href = canvas.toDataURL('image/png');
            document.body.appendChild(link); link.click(); document.body.removeChild(link);
        });
    });

    $('#btnPDFTop').on('click', function() {
        var tableEl = document.getElementById(activeTableId);
        var tituloExtra = document.createElement('h2');
        tituloExtra.innerText = currentTitle();
        tituloExtra.style.textAlign = 'center';
        tituloExtra.style.marginBottom = '12px';
        tituloExtra.style.color = '#611232';
        tableEl.insertBefore(tituloExtra, tableEl.querySelector('caption'));
        var opt = {
            margin: 0.4,
            filename: 'Tarjeta_Ambito_' + (metricasTitulos[activeTableId] || '') + '_<?= $ciclo_short ?>.pdf',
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
});
</script>
</body>
</html>
