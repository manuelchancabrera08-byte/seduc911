<?php
/*──────────────────────────────────────────────────────────
  Tarjeta por Nivel y Subnivel - Sistema Estadístico 911
  Adaptado a la vista consolidada vista_ubicaciones_optimizada
  con el diseño de filtros del tarjeta_nivel.php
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

/* 2. Parámetros GET -----------------------------------------------------------*/
$ciclo   = $_GET['ciclo']   ?? '2025-2026';
$mun     = $_GET['mun']     ?? 'TODOS';
$control = $_GET['control'] ?? 'TODOS';
$ambito  = $_GET['ambito']  ?? 'TODOS';
$loc     = $_GET['loc']     ?? 'TODOS';
$cct     = $_GET['cct']     ?? '';
$nivel_f = $_GET['nivel']   ?? 'TODOS';
$subnivel_f = $_GET['subnivel'] ?? 'TODOS';

if(function_exists('opcache_reset')) {
    opcache_reset();
}
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

/* 3. Condiciones para los filtros -------------------------------------------*/
$munCond = ($mun === 'TODOS') ? '' : " AND MUNICIPIO='" . $cn->real_escape_string($mun) . "'";
$controlCond = ($control === 'TODOS') ? '' : " AND CONTROL='" . $cn->real_escape_string($control) . "'";
$ambitoCond = '';
if($ambito !== 'TODOS') {
    $ambitoCond = " AND AMBITO='" . $cn->real_escape_string($ambito) . "'";
}
$locCond = ($loc === 'TODOS' || $loc === '') ? '' : " AND LOCALIDAD='" . $cn->real_escape_string($loc) . "'";
$cctCond = ($cct === '') ? '' : " AND CV_CCT LIKE '%" . $cn->real_escape_string($cct) . "%'";
$nivelCond = ($nivel_f === 'TODOS' || $nivel_f === '') ? '' : " AND NIVEL='" . $cn->real_escape_string($nivel_f) . "'";
$subnivelCond = ($subnivel_f === 'TODOS' || $subnivel_f === '') ? '' : " AND SUBNIVEL='" . $cn->real_escape_string($subnivel_f) . "'";

/* 4. Helper seguro (0 si falla) ----------------------------------------------*/
$Q = function ($sql) use ($cn) {
    $r = $cn->query($sql);
    if ($r === false) { error_log("Error SQL en Q: " . $cn->error . " | SQL: " . $sql); return 0; }
    $f = $r->fetch_assoc();
    if ($r instanceof mysqli_result) $r->free();
    return $f ? ($f['v'] ?? 0) : 0;
};

/* 5. Listas para los <select> -----------------------------------------------*/
$municipios = [];
$res_mun = $cn->query("SELECT DISTINCT MUNICIPIO FROM vista_ubicaciones_optimizada WHERE CICLO='" . $cn->real_escape_string($ciclo) . "' AND MUNICIPIO IS NOT NULL AND MUNICIPIO != '' ORDER BY MUNICIPIO");
if($res_mun) { while($row = $res_mun->fetch_row()) $municipios[] = $row[0]; if($res_mun instanceof mysqli_result) $res_mun->free(); }

$opciones_control = [];
$res_control = $cn->query("SELECT DISTINCT CONTROL FROM vista_ubicaciones_optimizada WHERE CICLO='" . $cn->real_escape_string($ciclo) . "' AND CONTROL IS NOT NULL AND CONTROL != '' ORDER BY CONTROL");
if($res_control) { while($row = $res_control->fetch_row()) $opciones_control[] = $row[0]; if($res_control instanceof mysqli_result) $res_control->free(); }

$opciones_ambito = [];
$res_ambito = $cn->query("SELECT DISTINCT AMBITO FROM vista_ubicaciones_optimizada WHERE AMBITO IS NOT NULL AND AMBITO != '' ORDER BY AMBITO");
if($res_ambito) { while($row = $res_ambito->fetch_row()) $opciones_ambito[] = $row[0]; if($res_ambito instanceof mysqli_result) $res_ambito->free(); }

$opciones_nivel = [];
$res_nivel = $cn->query("SELECT DISTINCT TRIM(NIVEL) AS NIVEL FROM vista_ubicaciones_optimizada WHERE CICLO='" . $cn->real_escape_string($ciclo) . "' AND NIVEL IS NOT NULL AND NIVEL != '' ORDER BY NIVEL");
if($res_nivel) { while($row = $res_nivel->fetch_row()) $opciones_nivel[] = $row[0]; if($res_nivel instanceof mysqli_result) $res_nivel->free(); }

$opciones_subnivel = [];
if($nivel_f !== 'TODOS' && $nivel_f !== '') {
    $res_subnivel = $cn->query("SELECT DISTINCT TRIM(SUBNIVEL) AS SUBNIVEL FROM vista_ubicaciones_optimizada WHERE CICLO='" . $cn->real_escape_string($ciclo) . "' AND NIVEL='" . $cn->real_escape_string($nivel_f) . "' AND SUBNIVEL IS NOT NULL AND SUBNIVEL != '' ORDER BY SUBNIVEL");
    if($res_subnivel) { while($row = $res_subnivel->fetch_row()) $opciones_subnivel[] = $row[0]; if($res_subnivel instanceof mysqli_result) $res_subnivel->free(); }
} else {
    $res_subnivel = $cn->query("SELECT DISTINCT TRIM(SUBNIVEL) AS SUBNIVEL FROM vista_ubicaciones_optimizada WHERE CICLO='" . $cn->real_escape_string($ciclo) . "' AND SUBNIVEL IS NOT NULL AND SUBNIVEL != '' ORDER BY SUBNIVEL");
    if($res_subnivel) { while($row = $res_subnivel->fetch_row()) $opciones_subnivel[] = $row[0]; if($res_subnivel instanceof mysqli_result) $res_subnivel->free(); }
}

/* 6. Localidades únicas para autocompletar -----------------------------*/
$localidades_unicas = [];
$res_loc = $cn->query("SELECT DISTINCT LOCALIDAD FROM vista_ubicaciones_optimizada WHERE CICLO='" . $cn->real_escape_string($ciclo) . "' AND LOCALIDAD IS NOT NULL AND LOCALIDAD != '' ORDER BY LOCALIDAD");
if($res_loc) { while($row = $res_loc->fetch_row()) $localidades_unicas[] = $row[0]; if($res_loc instanceof mysqli_result) $res_loc->free(); }
$js_localidades = json_encode(array_values(array_unique($localidades_unicas)));

/* 7. Orden personalizado de TIPOS con sus NIVELES (igual que resumenestadistico.php) ---*/
$orden_tipos_niveles = [
    'INICIAL'    => ['INICIAL'],
    'APOYO A LA EDUCACIÓN' => ['INICIAL', 'PREESCOLAR', 'PRIMARIA', 'SECUNDARIA'],
    'BÁSICA'     => ['PREESCOLAR', 'PRIMARIA', 'SECUNDARIA'],
    'ESPECIAL'   => ['INICIAL', 'PREESCOLAR', 'PRIMARIA', 'SECUNDARIA', 'FORMACIÓN PARA EL TRABAJO'],
    'PARA ADULTOS' => ['PRIMARIA', 'SECUNDARIA', 'ESPECIALIDAD'],
    'MEDIA SUPERIOR' => ['MEDIA SUPERIOR'],
    'CAPACITACIÓN' => ['FORMACIÓN PARA EL TRABAJO'],
    'SUPERIOR'   => ['LICENCIATURA', 'TÉCNICO', 'POSGRADO']
];

/* 8. Calcular totales por TIPO → NIVEL → SUBNIVEL (sumatoria jerárquica correcta) ---*/
$where_base = "CICLO='" . $cn->real_escape_string($ciclo) . "'" . $munCond . $controlCond . $ambitoCond . $locCond . $cctCond;

// Variables globales para totales
$tot_al = 0; $tot_doc = 0; $tot_grp = 0; $tot_esc = 0;
$datos = []; // datos[$tipo][$nivel] = { subniveles, alumnos, docentes, grupos, escuelas }

foreach($orden_tipos_niveles as $tipo => $niveles_tipo) {
    $tipo_escaped = $cn->real_escape_string($tipo);
    $where_tipo = $where_base . " AND TIPO='" . $tipo_escaped . "'";

    $al_tipo = 0; $doc_tipo = 0; $grp_tipo = 0; $esc_tipo = 0;
    $datos[$tipo] = ['niveles' => [], 'alumnos' => 0, 'docentes' => 0, 'grupos' => 0, 'escuelas' => 0];

    foreach($niveles_tipo as $nivel) {
        // Filtro adicional de nivel_detalle
        if($nivel_f !== 'TODOS' && $nivel_f !== '' && $nivel_f !== $nivel) continue;
        if($nivel_f !== 'TODOS' && $nivel_f !== '' && $nivel_f === $nivel) {
            // Filtra por este nivel
        }

        $nivel_escaped = $cn->real_escape_string($nivel);
        $where = $where_tipo . " AND NIVEL='" . $nivel_escaped . "'";

        // Obtener subniveles de este TIPO+NIVEL
        $subniveles_condicion = '';
        if($subnivel_f !== 'TODOS' && $subnivel_f !== '') {
            $subniveles_condicion = " AND SUBNIVEL='" . $cn->real_escape_string($subnivel_f) . "'";
        }
        $sql_subniveles = "SELECT DISTINCT TRIM(SUBNIVEL) AS SUBNIVEL FROM vista_ubicaciones_optimizada WHERE $where AND SUBNIVEL IS NOT NULL AND SUBNIVEL != ''" . $subniveles_condicion . " ORDER BY SUBNIVEL";

        $al_nivel = 0; $doc_nivel = 0; $grp_nivel = 0; $esc_nivel = 0;
        $subniveles_datos = [];

        $res_sub = $cn->query($sql_subniveles);
        if($res_sub) {
            while($r = $res_sub->fetch_assoc()) {
                $subnivel_escaped = $cn->real_escape_string($r['SUBNIVEL']);
                $where_sub = $where . " AND SUBNIVEL='" . $subnivel_escaped . "'";

                $al_sub = $Q("SELECT IFNULL(SUM(CAST(MATRICULA AS DECIMAL(10,2))),0) AS v FROM vista_ubicaciones_optimizada WHERE $where_sub");
                $doc_sub = $Q("SELECT IFNULL(SUM(CAST(DOCENTES AS DECIMAL(10,2))),0) AS v FROM vista_ubicaciones_optimizada WHERE $where_sub");
                $grp_sub = $Q("SELECT IFNULL(SUM(CAST(GRUPOS AS DECIMAL(10,2))),0) AS v FROM vista_ubicaciones_optimizada WHERE $where_sub");
                $esc_sub = $Q("SELECT COUNT(DISTINCT CV_CCT) AS v FROM vista_ubicaciones_optimizada WHERE $where_sub AND CAST(ESCUELAS_INI AS DECIMAL(10,2)) > 0");

                $subniveles_datos[] = [
                    'nombre' => $r['SUBNIVEL'],
                    'alumnos' => $al_sub,
                    'docentes' => $doc_sub,
                    'grupos' => $grp_sub,
                    'escuelas' => $esc_sub
                ];

                // Acumular al NIVEL (partición: SUBNIVEL → NIVEL)
                $al_nivel += $al_sub;
                $doc_nivel += $doc_sub;
                $grp_nivel += $grp_sub;
                $esc_nivel += $esc_sub;
            }
            if($res_sub instanceof mysqli_result) $res_sub->free();
        }

        $datos[$tipo]['niveles'][$nivel] = [
            'subniveles' => $subniveles_datos,
            'alumnos' => $al_nivel,
            'docentes' => $doc_nivel,
            'grupos' => $grp_nivel,
            'escuelas' => $esc_nivel
        ];

        // Acumular al TIPO (partición: NIVEL → TIPO)
        $al_tipo += $al_nivel;
        $doc_tipo += $doc_nivel;
        $grp_tipo += $grp_nivel;
        $esc_tipo += $esc_nivel;
    }

    $datos[$tipo]['alumnos'] = $al_tipo;
    $datos[$tipo]['docentes'] = $doc_tipo;
    $datos[$tipo]['grupos'] = $grp_tipo;
    $datos[$tipo]['escuelas'] = $esc_tipo;

    // Acumular al TOTAL GENERAL (partición: TIPO → TOTAL)
    $tot_al += $al_tipo;
    $tot_doc += $doc_tipo;
    $tot_grp += $grp_tipo;
    $tot_esc += $esc_tipo;
}

/* 9. Función para crear enlace al detalle -----------------------------*/
function crear_enlace_detalle($valor, $ciclo_p, $mun_p, $control_p, $ambito_p, $loc_p, $cct_p, $nivel_p, $subnivel_p, $tipo_dato_p, $tipo_padre_p = '') {
    if (!is_numeric($valor) || $valor == 0) {
        return '<span class="num-na">—</span>';
    }
    $params = [
        'ciclo' => $ciclo_p,
        'mun' => $mun_p,
        'control' => $control_p,
        'ambito' => $ambito_p,
        'cct' => $cct_p,
        'nivel_detalle' => $nivel_p,
        'subnivel_detalle' => $subnivel_p,
        'tipo_dato' => $tipo_dato_p,
        'tipo_padre' => $tipo_padre_p
    ];
    if ($loc_p !== 'TODOS' && $loc_p !== '') { $params['loc'] = $loc_p; }
    $url_params = http_build_query($params);
    return '<a href="detalle_subnivel.php?' . $url_params . '" target="_blank" class="num-link">' . number_format($valor) . '</a>';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tarjeta por Nivel y Subnivel - <?= htmlspecialchars($ciclo) ?><?= ($mun !== 'TODOS') ? ' - ' . htmlspecialchars($mun) : '' ?><?= ($control !== 'TODOS') ? ' - Control: ' . htmlspecialchars($control) : '' ?><?= ($ambito !== 'TODOS') ? ' - Ámbito: ' . htmlspecialchars($ambito) : '' ?><?= ($loc !== 'TODOS' && $loc !== '') ? ' - Localidad: ' . htmlspecialchars($loc) : '' ?><?= ($nivel_f !== 'TODOS' && $nivel_f !== '') ? ' - Nivel: ' . htmlspecialchars($nivel_f) : '' ?><?= ($subnivel_f !== 'TODOS' && $subnivel_f !== '') ? ' - Subnivel: ' . htmlspecialchars($subnivel_f) : '' ?></title>

    <link rel="icon" type="image/png" href="<?= $base_url ?>favicon.png">
    <link rel="shortcut icon" href="<?= $base_url ?>favicon.png">
    <link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/smoothness/jquery-ui.css">
    <script src="https://code.jquery.com/jquery-3.7.0.js"></script>
    <script src="https://code.jquery.com/ui/1.13.2/jquery-ui.js"></script>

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
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">

<style>
:root{--negro:#000;--blanco:#fff;--gris:#f4f4f4;--guinda:#611232;--guinda-hover:#4a0f26}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:"Open Sans",Arial,sans-serif;background:var(--blanco);color:var(--negro);line-height:1.5;padding:0}
header{background:var(--guinda);color:var(--blanco);display:flex;align-items:center;padding:16px 28px;border-top:none;border-bottom:none;box-shadow:none}
header img{height:45px !important;width:auto !important;max-width:60px !important;max-height:45px !important;margin-right:20px;filter:drop-shadow(0 2px 4px rgba(0,0,0,0.2));image-rendering:auto;object-fit:contain;display:block}
header h1{font-size:1.3rem;font-weight:700;line-height:1.2}
.container{width:95%;max-width:1300px;margin:32px auto}
select,input[type="text"]{padding:6px 12px;border:1px solid var(--negro);border-radius:4px;background:var(--blanco);font-size:14px;margin-left:6px}

.filtros-container{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px 16px;margin-bottom:24px;align-items:end;padding:18px;background:#fafafa;border-radius:8px;border:1px solid #e0e0e0}
.filtros-container label{margin:0!important;display:flex;flex-direction:column;gap:4px;font-weight:600;color:#333;font-size:0.82rem}
.filtros-container select,.filtros-container input[type="text"]{padding:8px 10px;border:1px solid #ccc;border-radius:5px;background:#fff;font-size:0.85rem;min-width:0;width:100%;margin:0;transition:border-color 0.2s, box-shadow 0.2s}
.filtros-container select:focus,.filtros-container input[type="text"]:focus{outline:none;border-color:var(--guinda);box-shadow:0 0 0 2px rgba(97,18,50,0.15)}
.filtros-container button{font-size:0.85rem;background-color:#6c757d;color:#fff;border:1px solid #6c757d;border-radius:5px;cursor:pointer;padding:8px 14px;margin:0;font-weight:600;transition:background-color 0.2s}
.filtros-container button:hover{background-color:#5a6268}
.btn-aplicar{background-color:var(--guinda)!important;border-color:var(--guinda)!important;color:#fff}
.btn-aplicar:hover{background-color:var(--guinda-hover)!important;border-color:var(--guinda-hover)!important}

.botones-exportar-top{display:flex;flex-wrap:wrap;justify-content:center;gap:8px;margin:0 auto 20px auto;max-width:760px;padding:0 0 8px 0}
.botones-exportar-top .dt-button{background-image:none!important;border:none;border-radius:6px!important;padding:9px 16px!important;cursor:pointer;font-size:0.85rem;font-weight:600;color:#fff!important;box-shadow:0 1px 3px rgba(0,0,0,0.15);transition:all 0.2s;display:inline-flex;align-items:center;gap:6px}
.botones-exportar-top .dt-button:hover{opacity:0.9;transform:translateY(-1px);box-shadow:0 3px 6px rgba(0,0,0,0.2)}
.botones-exportar-top .dt-button i{margin-right:0}
.botones-exportar-top .buttons-copy{background-color:#6c757d!important}
.botones-exportar-top .buttons-excel{background-color:#28a745!important}
.botones-exportar-top .buttons-image{background-color:#007bff!important}
.botones-exportar-top .buttons-pdf{background-color:#dc3545!important}
.botones-exportar-top .buttons-print{background-color:#17a2b8!important}

.table-wrap{overflow-x:auto;margin-top:24px}
caption{caption-side:top;font-size:1.3rem;font-weight:700;margin-bottom:12px;text-align:left;color:var(--guinda)}
table{width:100%;border-collapse:collapse;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,0.1);border-radius:8px;overflow:hidden;font-size:0.85rem}
th,td{padding:8px 10px;border:1px solid var(--negro);text-align:center}
th{background:var(--guinda);color:var(--blanco);font-weight:600;text-transform:uppercase;font-size:0.75rem;letter-spacing:0.3px}
tr:nth-child(even) td{background:var(--gris)}
.fila-tipo td{background:#d8dbe0!important;font-weight:700;color:#222;text-transform:uppercase;font-size:0.85rem;letter-spacing:0.3px}
.fila-tipo:hover td{background:#c8cbd0!important}
.fila-nivel td{background:#d6e3f0!important;font-weight:700;color:var(--guinda);font-size:0.95rem}
.fila-nivel:hover td{background:#c5d8eb!important}
.fila-subnivel td:first-child{padding-left:48px;color:#555;font-size:0.78rem}
.fila-subnivel td{background:#f8f8f8;font-size:0.78rem}
.fila-total td{background:linear-gradient(135deg, #611232 0%, #8f1f2c 100%);color:#fff;font-weight:700;font-size:0.9rem;padding-top:8px;padding-bottom:8px;border-top:2px solid #4a0e26;border-bottom:2px solid #4a0e26}
tr:hover td{background:#e8f4ff}

.num-link{color:#222;text-decoration:none;font-weight:600;display:block;padding:0;margin:0;transition:color 0.15s}
.num-link:hover{color:var(--guinda-hover);text-decoration:underline}
.num-na{color:#bbb;font-weight:400}
.fila-subnivel td:first-child{padding-left:24px;color:#555;font-size:0.8rem}
.fila-subnivel td{background:#f8f8f8;font-size:0.8rem}

.ui-autocomplete{max-height:200px;overflow-y:auto;overflow-x:hidden;padding-right:20px;border:1px solid #ccc;background-color:#fff;z-index:10000!important;border-radius:4px}
.ui-menu-item .ui-menu-item-wrapper{padding:8px 12px!important}
.ui-menu-item .ui-menu-item-wrapper.ui-state-active{background:var(--guinda)!important;color:#fff!important;border:none!important;border-radius:0}
</style>
</head>
<body>

<header>
  <img id="logoHeader" src="<?= $base_url ?>assets/img/logo.svg" alt="Logo 911" onerror="this.onerror=null; this.style.display='none';">
  <h1>Tarjeta por Nivel y Subnivel - <?= htmlspecialchars($ciclo) ?><?= ($mun !== 'TODOS') ? ' - ' . htmlspecialchars($mun) : '' ?><?= ($control !== 'TODOS') ? ' - Control: ' . htmlspecialchars($control) : '' ?><?= ($ambito !== 'TODOS') ? ' - Ámbito: ' . htmlspecialchars($ambito) : '' ?><?= ($loc !== 'TODOS' && $loc !== '') ? ' - Localidad: ' . htmlspecialchars($loc) : '' ?><?= ($nivel_f !== 'TODOS' && $nivel_f !== '') ? ' - Nivel: ' . htmlspecialchars($nivel_f) : '' ?><?= ($subnivel_f !== 'TODOS' && $subnivel_f !== '') ? ' - Subnivel: ' . htmlspecialchars($subnivel_f) : '' ?></h1>
</header>

<div class="container">
  <form method="get" action="" id="filtrosForm">
    <div class="filtros-container">
      <label><strong>Ciclo:</strong>
        <select name="ciclo" onchange="this.form.submit()">
          <option value="2025-2026" <?= $ciclo === '2025-2026' ? 'selected' : '' ?>>2025-2026</option>
          <option value="2024-2025" <?= $ciclo === '2024-2025' ? 'selected' : '' ?>>2024-2025</option>
          <option value="2023-2024" <?= $ciclo === '2023-2024' ? 'selected' : '' ?>>2023-2024</option>
        </select>
      </label>
      <label><strong>Municipio:</strong>
        <select name="mun" onchange="this.form.submit()">
          <option value="TODOS" <?= $mun === 'TODOS' ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($municipios as $m_item): ?>
            <option value="<?= htmlspecialchars($m_item) ?>" <?= $mun === $m_item ? 'selected' : '' ?>><?= htmlspecialchars($m_item) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><strong>Control:</strong>
        <select name="control" onchange="this.form.submit()">
          <option value="TODOS" <?= $control === 'TODOS' ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($opciones_control as $c_opt): ?>
            <option value="<?= htmlspecialchars($c_opt) ?>" <?= $control === $c_opt ? 'selected' : '' ?>><?= htmlspecialchars($c_opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><strong>Ámbito:</strong>
        <select name="ambito" onchange="this.form.submit()">
          <option value="TODOS" <?= $ambito === 'TODOS' ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($opciones_ambito as $a_opt): ?>
            <option value="<?= htmlspecialchars($a_opt) ?>" <?= $ambito === $a_opt ? 'selected' : '' ?>><?= htmlspecialchars($a_opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><strong>Nivel:</strong>
        <select name="nivel" onchange="this.form.submit()">
          <option value="TODOS" <?= $nivel_f === 'TODOS' ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($opciones_nivel as $n_opt): ?>
            <option value="<?= htmlspecialchars($n_opt) ?>" <?= $nivel_f === $n_opt ? 'selected' : '' ?>><?= htmlspecialchars($n_opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><strong>Subnivel:</strong>
        <select name="subnivel" onchange="this.form.submit()">
          <option value="TODOS" <?= $subnivel_f === 'TODOS' ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($opciones_subnivel as $s_opt): ?>
            <option value="<?= htmlspecialchars($s_opt) ?>" <?= $subnivel_f === $s_opt ? 'selected' : '' ?>><?= htmlspecialchars($s_opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label for="filtroLocalidad"><strong>Localidad:</strong>
        <input type="text" id="filtroLocalidad" name="loc_text_input" placeholder="Escribe una localidad..." value="<?= ($loc !== 'TODOS' && $loc !== '') ? htmlspecialchars($loc) : '' ?>">
        <input type="hidden" name="loc" id="locParamHidden" value="<?= htmlspecialchars($loc) ?>">
      </label>
      <label><strong>CCT:</strong>
        <input type="text" name="cct" placeholder="Clave CCT (parcial)" value="<?= htmlspecialchars($cct) ?>">
      </label>
      <button type="button" id="limpiarFiltroLocalidad" title="Limpiar todos los filtros">Limpiar</button>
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
    <table id="tarjetaNivelSubnivelTable">
      <caption>
        Tarjeta por Nivel y Subnivel<?= ($mun !== 'TODOS') ? ' - ' . htmlspecialchars($mun) : '' ?>
        <?= ($control !== 'TODOS') ? ' - Control: ' . htmlspecialchars($control) : '' ?>
        <?= ($ambito !== 'TODOS') ? ' - Ámbito: ' . htmlspecialchars($ambito) : '' ?>
        <?= ($loc !== 'TODOS' && $loc !== '') ? ' - Localidad: ' . htmlspecialchars($loc) : '' ?>
        <?= ($nivel_f !== 'TODOS' && $nivel_f !== '') ? ' - Nivel: ' . htmlspecialchars($nivel_f) : '' ?>
        <?= ($subnivel_f !== 'TODOS' && $subnivel_f !== '') ? ' - Subnivel: ' . htmlspecialchars($subnivel_f) : '' ?>
      </caption>
      <thead>
        <tr>
          <th>NIVEL EDUCATIVO / SUBNIVEL</th>
          <th>ALUMNOS</th>
          <th>DOCENTES</th>
          <th>GRUPOS</th>
          <th>ESCUELAS</th>
        </tr>
      </thead>
      <tbody>
        <?php
        // Renderizar TIPO → NIVEL → SUBNIVEL (sumatoria jerárquica correcta)
        foreach($orden_tipos_niveles as $tipo => $niveles_tipo):
          $tipo_data = $datos[$tipo];
          $al_tipo = $tipo_data['alumnos'];
          $doc_tipo = $tipo_data['docentes'];
          $grp_tipo = $tipo_data['grupos'];
          $esc_tipo = $tipo_data['escuelas'];
          // Si TIPO no tiene datos, saltar
          if($al_tipo == 0 && $doc_tipo == 0 && $grp_tipo == 0 && $esc_tipo == 0 && empty($tipo_data['niveles'])) continue;
        ?>
        <!-- Fila de TIPO (cabecera) -->
        <tr class="fila-tipo">
          <td><strong><?= htmlspecialchars($tipo) ?></strong></td>
          <td><strong><?= number_format($al_tipo) ?></strong></td>
          <td><strong><?= number_format($doc_tipo) ?></strong></td>
          <td><strong><?= number_format($grp_tipo) ?></strong></td>
          <td><strong><?= number_format($esc_tipo) ?></strong></td>
        </tr>
        <?php foreach($niveles_tipo as $nivel):
          // Filtro por nivel_detalle si el usuario seleccionó uno
          if($nivel_f !== 'TODOS' && $nivel_f !== '' && $nivel_f !== $nivel) continue;
          // Si el nivel no tiene datos, saltar
          if(!isset($tipo_data['niveles'][$nivel])) continue;
          $nivel_data = $tipo_data['niveles'][$nivel];
          $al_nivel = $nivel_data['alumnos'];
          $doc_nivel = $nivel_data['docentes'];
          $grp_nivel = $nivel_data['grupos'];
          $esc_nivel = $nivel_data['escuelas'];
          // Si el nivel no tiene datos, saltar
          if($al_nivel == 0 && $doc_nivel == 0 && $grp_nivel == 0 && $esc_nivel == 0 && empty($nivel_data['subniveles'])) continue;
        ?>
        <!-- Fila de NIVEL (subdatos) -->
        <tr class="fila-nivel">
          <td style="padding-left:24px;"><strong><?= htmlspecialchars($nivel) ?></strong></td>
          <td><?= crear_enlace_detalle($al_nivel, $ciclo, $mun, $control, $ambito, $loc, $cct, $nivel, 'TODOS', 'alumnos', $tipo) ?></td>
          <td><?= crear_enlace_detalle($doc_nivel, $ciclo, $mun, $control, $ambito, $loc, $cct, $nivel, 'TODOS', 'docentes', $tipo) ?></td>
          <td><?= crear_enlace_detalle($grp_nivel, $ciclo, $mun, $control, $ambito, $loc, $cct, $nivel, 'TODOS', 'grupos', $tipo) ?></td>
          <td><?= crear_enlace_detalle($esc_nivel, $ciclo, $mun, $control, $ambito, $loc, $cct, $nivel, 'TODOS', 'escuelas', $tipo) ?></td>
        </tr>
        <?php
          // Mostrar subniveles si NO se filtró por uno específico
          if($subnivel_f === 'TODOS' || $subnivel_f === ''):
            foreach($nivel_data['subniveles'] as $subn):
              $al_sub = $subn['alumnos'];
              $doc_sub = $subn['docentes'];
              $grp_sub = $subn['grupos'];
              $esc_sub = $subn['escuelas'];
        ?>
        <tr class="fila-subnivel">
          <td style="padding-left:48px;"><?= htmlspecialchars($subn['nombre']) ?></td>
          <td><?= crear_enlace_detalle($al_sub, $ciclo, $mun, $control, $ambito, $loc, $cct, $nivel, $subn['nombre'], 'alumnos', $tipo) ?></td>
          <td><?= crear_enlace_detalle($doc_sub, $ciclo, $mun, $control, $ambito, $loc, $cct, $nivel, $subn['nombre'], 'docentes', $tipo) ?></td>
          <td><?= crear_enlace_detalle($grp_sub, $ciclo, $mun, $control, $ambito, $loc, $cct, $nivel, $subn['nombre'], 'grupos', $tipo) ?></td>
          <td><?= crear_enlace_detalle($esc_sub, $ciclo, $mun, $control, $ambito, $loc, $cct, $nivel, $subn['nombre'], 'escuelas', $tipo) ?></td>
        </tr>
        <?php
            endforeach;
          endif;
        endforeach; // fin niveles
        endforeach; // fin tipos
        ?>
        <tr class="fila-total">
          <td><strong>TOTAL GENERAL</strong></td>
          <td><strong><?= number_format($tot_al) ?></strong></td>
          <td><strong><?= number_format($tot_doc) ?></strong></td>
          <td><strong><?= number_format($tot_grp) ?></strong></td>
          <td><strong><?= number_format($tot_esc) ?></strong></td>
        </tr>
      </tbody>
    </table>
  </div>
</div>

<?php $cn->close(); ?>

<script>
$(document).ready(function() {
    var pageTitle = $('title').text();
    var phpLoc = "<?= htmlspecialchars($loc) ?>";

    var buttonSet = [
        {
            extend: 'copyHtml5', text: '<i class="far fa-copy"></i> Copiar', className: 'dt-button buttons-copy',
            exportOptions: { format: { body: function (data, r, c, node) { var $node = $(node); if (c === 0) { return $node.text().trim(); } var $link = $node.find('a'); if ($link.length) return $link.text().trim(); var $span = $node.find('span.cifra-no-link'); if ($span.length) return $span.text().trim(); return $node.text().trim(); } } }
        },
        { extend: 'excelHtml5', text: '<i class="far fa-file-excel"></i> Excel', title: pageTitle, className: 'dt-button buttons-excel' },
        {
            text: '<i class="far fa-image"></i> Imagen', className: 'dt-button buttons-image',
            action: function (e, dt, node) {
                var tableEl = document.getElementById('tarjetaNivelSubnivelTable');
                html2canvas(tableEl, { scale: 1.5, useCORS: true, logging: false }).then(function(canvas) {
                    var link = document.createElement('a');
                    link.download = pageTitle.replace(/[^a-z0-9]/gi, '_').toLowerCase() + '.png';
                    link.href = canvas.toDataURL('image/png');
                    document.body.appendChild(link); link.click(); document.body.removeChild(link);
                });
            }
        },
        {
            extend: 'pdfHtml5', text: '<i class="far fa-file-pdf"></i> PDF', title: pageTitle, orientation: 'landscape', pageSize: 'A4', download: 'open', className: 'dt-button buttons-pdf',
            exportOptions: { format: { body: function (data, r, c, node) { var $node = $(node); if (c === 0) { return $node.text().trim(); } var $link = $node.find('a'); if ($link.length) return $link.text().trim(); var $span = $node.find('span.cifra-no-link'); if ($span.length) return $span.text().trim(); return $node.text().trim(); } } }
        },
        { extend: 'print', text: '<i class="fas fa-print"></i> Imprimir', className: 'dt-button buttons-print' }
    ];

    var table = $('#tarjetaNivelSubnivelTable').DataTable({
        paging: false, searching: false, ordering: false, info: false, lengthChange: false,
        dom: 't', buttons: buttonSet
    });

    $('#btnCopiarTop').on('click', function() { table.button(0).trigger(); });
    $('#btnExcelTop').on('click', function() { table.button(1).trigger(); });
    $('#btnImagenTop').on('click', function() { table.button(2).trigger(); });
    $('#btnPDFTop').on('click', function() { table.button(3).trigger(); });
    $('#btnImprimirTop').on('click', function() { table.button(4).trigger(); });

    var localidadesDisponibles = <?= $js_localidades ?>;
    if (!Array.isArray(localidadesDisponibles)) { localidadesDisponibles = []; }
    var localidadValidaSeleccionada = (phpLoc !== 'TODOS' && phpLoc !== '') ? phpLoc : "";

    $("#filtroLocalidad").autocomplete({
        source: function(request, response) {
            var term = $.ui.autocomplete.escapeRegex(request.term.trim());
            if (term === "") { response([]); return; }
            var startsWithMatcher = new RegExp("^" + term, "i");
            var startsWith = $.grep(localidadesDisponibles, function(value) { return startsWithMatcher.test(value); });
            var containsMatcher = new RegExp(term, "i");
            var contains = $.grep(localidadesDisponibles, function (value) { return $.inArray(value, startsWith) < 0 && containsMatcher.test(value); });
            response(startsWith.concat(contains));
        },
        minLength: 1,
        select: function(event, ui) {
            var localidadSeleccionada = ui.item.value;
            $("#filtroLocalidad").val(localidadSeleccionada);
            $("#locParamHidden").val(localidadSeleccionada);
            localidadValidaSeleccionada = localidadSeleccionada;
            $("#filtrosForm").submit();
            return false;
        },
        change: function(event, ui) {
            if (!ui.item) {
                var currentValue = $(this).val().trim();
                var esValido = $.inArray(currentValue, localidadesDisponibles) > -1;
                if (!esValido) {
                    if (localidadValidaSeleccionada) {
                        $(this).val(localidadValidaSeleccionada);
                        $("#locParamHidden").val(localidadValidaSeleccionada);
                    } else {
                        $(this).val('');
                        $("#locParamHidden").val('TODOS');
                    }
                } else {
                    localidadValidaSeleccionada = currentValue;
                    $("#locParamHidden").val(currentValue);
                }
            }
        }
    });

    $("#filtroLocalidad").on('keypress', function(e) {
        if (e.which == 13) {
            e.preventDefault();
            $(this).autocomplete("close");
            var valorInput = $(this).val().trim();
            var esValido = $.inArray(valorInput, localidadesDisponibles) > -1;
            if (esValido) {
                $("#locParamHidden").val(valorInput);
                localidadValidaSeleccionada = valorInput;
                $("#filtrosForm").submit();
            }
            return false;
        }
    });

    $("#limpiarFiltroLocalidad").on('click', function() {
        $("#filtroLocalidad").val('');
        $("#locParamHidden").val('TODOS');
        localidadValidaSeleccionada = "";
        $("#filtrosForm").submit();
        $("#filtroLocalidad").autocomplete("close");
    });
});
</script>
</body>
</html>
