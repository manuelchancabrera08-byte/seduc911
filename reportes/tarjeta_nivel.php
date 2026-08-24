<?php
/*──────────────────────────────────────────────────────────
  Página: Tarjeta por Nivel - Sistema Estadístico 911
  Adaptado del archivo original de tarjetas a nuestra vista
  consolidada vista_ubicaciones_optimizada.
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
$zona    = $_GET['zona']    ?? 'TODOS';
$turno   = $_GET['turno']   ?? 'TODOS';
$loc     = $_GET['loc']     ?? 'TODOS';
$tipo    = $_GET['tipo']    ?? 'TODOS';

/* 3. Condiciones para los filtros -------------------------------------------*/
$munCond = ($mun === 'TODOS') ? '' : " AND MUNICIPIO='" . $cn->real_escape_string($mun) . "'";
$controlCond = ($control === 'TODOS') ? '' : " AND CONTROL='" . $cn->real_escape_string($control) . "'";
$ambitoCond = ($ambito === 'TODOS') ? '' : " AND AMBITO='" . $cn->real_escape_string($ambito) . "'";
$zonaCond = ($zona === 'TODOS') ? '' : " AND ZONA='" . $cn->real_escape_string($zona) . "'";
$turnoCond = ($turno === 'TODOS') ? '' : " AND TURNO='" . $cn->real_escape_string($turno) . "'";
$locCond = ($loc === 'TODOS' || $loc === '') ? '' : " AND LOCALIDAD='" . $cn->real_escape_string($loc) . "'";
$tipoCond = ($tipo === 'TODOS') ? '' : " AND TIPO='" . $cn->real_escape_string($tipo) . "'";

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
$ciclos_disponibles = ['2025-2026', '2024-2025', '2023-2024'];

/* 6. Listas para los selects (obtenidas de la vista consolidada) -----------*/
$municipios_select = [];
$res_mun = $cn->query("SELECT DISTINCT MUNICIPIO FROM vista_ubicaciones_optimizada WHERE CICLO='" . $cn->real_escape_string($ciclo) . "' AND MUNICIPIO IS NOT NULL AND MUNICIPIO != '' ORDER BY MUNICIPIO");
if ($res_mun) { while ($r = $res_mun->fetch_row()) $municipios_select[] = $r[0]; if ($res_mun instanceof mysqli_result) $res_mun->free(); }

$opciones_control = [];
$res_ctrl = $cn->query("SELECT DISTINCT CONTROL FROM vista_ubicaciones_optimizada WHERE CICLO='" . $cn->real_escape_string($ciclo) . "' AND CONTROL IS NOT NULL AND CONTROL != '' ORDER BY CONTROL");
if ($res_ctrl) { while ($r = $res_ctrl->fetch_row()) $opciones_control[] = $r[0]; if ($res_ctrl instanceof mysqli_result) $res_ctrl->free(); }

$opciones_ambito = [];
$res_amb = $cn->query("SELECT DISTINCT AMBITO FROM vista_ubicaciones_optimizada WHERE AMBITO IS NOT NULL AND AMBITO != '' ORDER BY AMBITO");
if ($res_amb) { while ($r = $res_amb->fetch_row()) $opciones_ambito[] = $r[0]; if ($res_amb instanceof mysqli_result) $res_amb->free(); }

$opciones_zona = [];
$res_zona = $cn->query("SELECT DISTINCT ZONA FROM vista_ubicaciones_optimizada WHERE CICLO='" . $cn->real_escape_string($ciclo) . "' AND ZONA IS NOT NULL AND ZONA != '' ORDER BY ZONA");
if ($res_zona) { while ($r = $res_zona->fetch_row()) $opciones_zona[] = $r[0]; if ($res_zona instanceof mysqli_result) $res_zona->free(); }

$opciones_turno = [];
$res_turno = $cn->query("SELECT DISTINCT TURNO FROM vista_ubicaciones_optimizada WHERE CICLO='" . $cn->real_escape_string($ciclo) . "' AND TURNO IS NOT NULL AND TURNO != '' ORDER BY TURNO");
if ($res_turno) { while ($r = $res_turno->fetch_row()) $opciones_turno[] = $r[0]; if ($res_turno instanceof mysqli_result) $res_turno->free(); }

/* 7. Localidades únicas para el autocomplete ------------------------------*/
$localidades_unicas = [];
$res_loc = $cn->query("SELECT DISTINCT LOCALIDAD FROM vista_ubicaciones_optimizada WHERE CICLO='" . $cn->real_escape_string($ciclo) . "' AND LOCALIDAD IS NOT NULL AND LOCALIDAD != '' ORDER BY LOCALIDAD");
if ($res_loc) { while ($r = $res_loc->fetch_row()) $localidades_unicas[] = $r[0]; if ($res_loc instanceof mysqli_result) $res_loc->free(); }
$js_localidades = json_encode(array_values(array_unique($localidades_unicas)));

/* Opciones de TIPO */
$tipos_disponibles = ['INICIAL', 'BASICA', 'OTROS SERVICIOS', 'CAPACITACION', 'MEDIA SUPERIOR', 'SUPERIOR', 'APOYO A LA EDUCACION'];
$tipos_db = [];
$res_t = $cn->query("SELECT DISTINCT TIPO FROM vista_ubicaciones_optimizada WHERE CICLO='" . $cn->real_escape_string($ciclo) . "' AND TIPO IS NOT NULL AND TIPO != '' ORDER BY TIPO");
if ($res_t) { while ($r = $res_t->fetch_row()) $tipos_db[] = $r[0]; if ($res_t instanceof mysqli_result) $res_t->free(); }

/* 8. Tipos y Niveles educativos (orden personalizado segun el sistema) ---------*/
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

/* 9. Calcular totales por TIPO + NIVEL --------------------------------*/
$totales = [];
$where_base = "CICLO='" . $cn->real_escape_string($ciclo) . "'" . $munCond . $controlCond . $ambitoCond . $zonaCond . $turnoCond . $locCond . $tipoCond;

// Guardar $tipo original antes de los foreach que lo sobrescriben
$tipo_filtro = $tipo;

foreach ($orden_tipos_niveles as $tipo_key => $niveles_tipo) {
    $tipo = $tipo_key;
    $totales[$tipo] = [
        'alumnos' => 0, 'docentes' => 0, 'grupos' => 0, 'escuelas' => 0,
        'niveles' => []
    ];

    // Total del TIPO (suma de todos los niveles)
    $tipo_escaped = $cn->real_escape_string($tipo);
    $where_tipo = $where_base . " AND TIPO='" . $tipo_escaped . "'";
    $totales[$tipo]['alumnos'] = $Q("SELECT IFNULL(SUM(CAST(MATRICULA AS DECIMAL(10,2))),0) AS v FROM vista_ubicaciones_optimizada WHERE $where_tipo");
    $totales[$tipo]['docentes'] = $Q("SELECT IFNULL(SUM(CAST(DOCENTES AS DECIMAL(10,2))),0) AS v FROM vista_ubicaciones_optimizada WHERE $where_tipo");
    $totales[$tipo]['grupos'] = $Q("SELECT IFNULL(SUM(CAST(GRUPOS AS DECIMAL(10,2))),0) AS v FROM vista_ubicaciones_optimizada WHERE $where_tipo");
    $totales[$tipo]['escuelas'] = $Q("SELECT IFNULL(SUM(CAST(ESCUELAS_INI AS DECIMAL(10,2))),0) AS v FROM vista_ubicaciones_optimizada WHERE $where_tipo AND CAST(ESCUELAS_INI AS DECIMAL(10,2)) > 0");

    // Si el TIPO no tiene niveles definidos, traer todos los niveles distintos
    if (empty($niveles_tipo)) {
        $niveles_dist = [];
        $res_niv = $cn->query("SELECT DISTINCT NIVEL FROM vista_ubicaciones_optimizada WHERE $where_tipo AND NIVEL IS NOT NULL AND NIVEL != '' ORDER BY NIVEL");
        if ($res_niv) {
            while ($rn = $res_niv->fetch_row()) $niveles_dist[] = $rn[0];
            if ($res_niv instanceof mysqli_result) $res_niv->free();
        }
        $niveles_tipo = $niveles_dist;
    }

    // Totales por NIVEL
    foreach ($niveles_tipo as $nivel) {
        $nivel_escaped = $cn->real_escape_string($nivel);
        $where = $where_base . " AND TIPO='" . $tipo_escaped . "' AND NIVEL='" . $nivel_escaped . "'";

        $al = $Q("SELECT IFNULL(SUM(CAST(MATRICULA AS DECIMAL(10,2))),0) AS v FROM vista_ubicaciones_optimizada WHERE $where");
        $doc = $Q("SELECT IFNULL(SUM(CAST(DOCENTES AS DECIMAL(10,2))),0) AS v FROM vista_ubicaciones_optimizada WHERE $where");
        $grp = $Q("SELECT IFNULL(SUM(CAST(GRUPOS AS DECIMAL(10,2))),0) AS v FROM vista_ubicaciones_optimizada WHERE $where");
        $esc = $Q("SELECT IFNULL(SUM(CAST(ESCUELAS_INI AS DECIMAL(10,2))),0) AS v FROM vista_ubicaciones_optimizada WHERE $where AND CAST(ESCUELAS_INI AS DECIMAL(10,2)) > 0");

        if (($al + $doc + $grp + $esc) > 0) {
            $totales[$tipo]['niveles'][$nivel] = [
                'alumnos' => $al,
                'docentes' => $doc,
                'grupos' => $grp,
                'escuelas' => $esc
            ];
        }
    }
}

/* 10. Calcular TOTAL GENERAL -------------------------------------------*/
$tot_al = 0; $tot_doc = 0; $tot_grp = 0; $tot_esc = 0;
foreach ($totales as $tipo_key => $data) {
    $tipo = $tipo_key;
    $tot_al += $data['alumnos'];
    $tot_doc += $data['docentes'];
    $tot_grp += $data['grupos'];
    $tot_esc += $data['escuelas'];
}

/* 11. Función para crear enlace al detalle --------------------------------*/
function crear_enlace_detalle($valor, $ciclo_p, $mun_p, $control_p, $ambito_p, $zona_p, $turno_p, $loc_p, $nivel_p, $tipo_dato_p, $tipo_padre_p = '') {
    if (!is_numeric($valor) || $valor == 0) {
        return '<span class="num-na">—</span>';
    }
    $params = [
        'ciclo' => $ciclo_p,
        'mun' => $mun_p,
        'control' => $control_p,
        'ambito' => $ambito_p,
        'zona' => $zona_p,
        'turno' => $turno_p,
        'nivel_detalle' => $nivel_p,
        'subnivel_detalle' => 'TODOS',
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
    <title>Tarjeta por Nivel - <?= htmlspecialchars($ciclo) ?><?= ($mun !== 'TODOS') ? ' - ' . htmlspecialchars($mun) : '' ?><?= ($control !== 'TODOS') ? ' - Control: ' . htmlspecialchars($control) : '' ?><?= ($ambito !== 'TODOS') ? ' - Ámbito: ' . htmlspecialchars($ambito) : '' ?><?= ($loc !== 'TODOS' && $loc !== '') ? ' - Localidad: ' . htmlspecialchars($loc) : '' ?></title>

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
header img{height:55px;margin-right:24px;filter:drop-shadow(0 2px 4px rgba(0,0,0,0.2))}
header h1{font-size:1.3rem;font-weight:700;line-height:1.2}
.container{width:95%;max-width:1300px;margin:32px auto}
select,input[type="text"]{padding:6px 12px;border:1px solid var(--negro);border-radius:4px;background:var(--blanco);font-size:14px;margin-left:6px;min-width:140px}
.filtros-container{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px 16px;margin-bottom:24px;align-items:end;padding:18px;background:#fafafa;border-radius:8px;border:1px solid #e0e0e0}
.filtros-container label{margin:0!important;display:flex;flex-direction:column;gap:4px;font-weight:600;color:#333;font-size:0.82rem}
.filtros-container select,.filtros-container input[type="text"]{padding:8px 10px;border:1px solid #ccc;border-radius:5px;background:#fff;font-size:0.85rem;min-width:0;width:100%;margin:0;transition:border-color 0.2s, box-shadow 0.2s}
.filtros-container select:focus,.filtros-container input[type="text"]:focus{outline:none;border-color:var(--guinda);box-shadow:0 0 0 2px rgba(97,18,50,0.15)}
.filtros-container button{font-size:0.85rem;background-color:#6c757d;color:#fff;border:1px solid #6c757d;border-radius:5px;cursor:pointer;padding:8px 14px;margin:0;font-weight:600;transition:background-color 0.2s}
.filtros-container button:hover{background-color:#5a6268}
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

.table-wrap{overflow-x:auto;margin-top:24px}
caption{caption-side:top;font-size:1.3rem;font-weight:700;margin-bottom:12px;text-align:left;color:var(--guinda)}
table{width:100%;border-collapse:collapse;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,0.1);border-radius:8px;overflow:hidden}
th,td{padding:12px 10px;border:1px solid var(--negro);text-align:center}
th{background:var(--guinda);color:var(--blanco);font-weight:600;text-transform:uppercase;font-size:0.85rem;letter-spacing:0.3px}
tr:nth-child(even) td{background:var(--gris)}
.fila-total td{background:#d6e3f0!important;font-weight:700;color:var(--guinda);font-size:1rem}
.fila-total:hover td{background:#c5d8eb!important}
tr:hover td{background:#e8f4ff}
.tr-tipo td{background:#d8dbe0!important;font-weight:700;color:#222;text-transform:uppercase;font-size:0.85rem;letter-spacing:0.3px}
.tr-tipo:hover td{background:#c8cbd0!important}
.tr-nivel td{background:#fff;color:#222;font-weight:400;font-size:0.85rem}
.tr-nivel:hover td{background:#f5f5f5!important}

.num-link{color:#222;text-decoration:none;font-weight:600;display:block;padding:0;margin:0;transition:color 0.15s}
.num-link:hover{color:var(--guinda-hover);text-decoration:underline}
.num-na{color:#bbb;font-weight:400}

footer{margin-top:48px;text-align:center;font-size:.85rem;color:var(--negro);padding:12px 0;border-top:2px solid var(--guinda);background:#f8f9fa;border-radius:0 0 8px 8px}

.ui-autocomplete{max-height:200px;overflow-y:auto;overflow-x:hidden;padding-right:20px;border:1px solid #ccc;background-color:#fff;z-index:10000!important;border-radius:4px}
.ui-menu-item .ui-menu-item-wrapper{padding:8px 12px!important}
.ui-menu-item .ui-menu-item-wrapper.ui-state-active{background:var(--guinda)!important;color:#fff!important;border:none!important;border-radius:0}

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
</style>
</head>
<body>

<?php
// Restaurar $tipo al valor original del filtro (antes de los foreach que lo sobrescribieron)
$tipo = $tipo_filtro;
?>

<header>
  <img src="<?= $base_url ?>assets/img/logo.svg" alt="Logo 911" onerror="this.style.display='none';">
  <h1>Tarjeta por Nivel - <?= htmlspecialchars($ciclo) ?><?= ($mun !== 'TODOS') ? ' - ' . htmlspecialchars($mun) : '' ?><?= ($control !== 'TODOS') ? ' - Control: ' . htmlspecialchars($control) : '' ?><?= ($ambito !== 'TODOS') ? ' - Ámbito: ' . htmlspecialchars($ambito) : '' ?><?= ($loc !== 'TODOS' && $loc !== '') ? ' - Localidad: ' . htmlspecialchars($loc) : '' ?></h1>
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
      <label><strong>Municipio:</strong>
        <select name="mun" onchange="this.form.submit()">
          <option value="TODOS" <?= ($mun === 'TODOS') ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($municipios_select as $m_item): ?>
            <option value="<?= htmlspecialchars($m_item) ?>" <?= ($mun === $m_item) ? 'selected' : '' ?>><?= htmlspecialchars($m_item) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><strong>Tipo:</strong>
        <select name="tipo" onchange="this.form.submit()">
          <option value="TODOS" <?= ($tipo === 'TODOS') ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($tipos_disponibles as $t_opt): ?>
            <?php $sel = in_array($t_opt, $tipos_db) || $tipo === $t_opt; ?>
            <option value="<?= htmlspecialchars($t_opt) ?>" <?= ($tipo === $t_opt) ? 'selected' : '' ?>><?= htmlspecialchars($t_opt) ?></option>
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
      <label><strong>Ámbito:</strong>
        <select name="ambito" onchange="this.form.submit()">
          <option value="TODOS" <?= ($ambito === 'TODOS') ? 'selected' : '' ?>>TODOS</option>
          <?php foreach ($opciones_ambito as $a_opt): ?>
            <option value="<?= htmlspecialchars($a_opt) ?>" <?= ($ambito === $a_opt) ? 'selected' : '' ?>><?= htmlspecialchars($a_opt) ?></option>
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
      <label for="filtroLocalidad"><strong>Localidad:</strong>
        <input type="text" id="filtroLocalidad" name="loc_text_input" placeholder="Escribe una localidad..." value="<?= ($loc !== 'TODOS' && $loc !== '') ? htmlspecialchars($loc) : '' ?>">
        <input type="hidden" name="loc" id="locParamHidden" value="<?= htmlspecialchars($loc) ?>">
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
    <table id="tarjetaNivelTable">
      <caption>
        Tarjeta por Nivel y Tipo<?= ($tipo !== 'TODOS') ? ' - Tipo: ' . htmlspecialchars($tipo) : '' ?>
        <?= ($mun !== 'TODOS') ? ' - ' . htmlspecialchars($mun) : '' ?>
        <?= ($control !== 'TODOS') ? ' - Control: ' . htmlspecialchars($control) : '' ?>
        <?= ($ambito !== 'TODOS') ? ' - Ámbito: ' . htmlspecialchars($ambito) : '' ?>
        <?= ($loc !== 'TODOS' && $loc !== '') ? ' - Localidad: ' . htmlspecialchars($loc) : '' ?>
      </caption>
      <thead>
        <tr>
          <th>NIVEL EDUCATIVO</th>
          <th>ALUMNOS</th>
          <th>DOCENTES*</th>
          <th>GRUPOS</th>
          <th>ESCUELAS</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($totales as $tipo_key_html => $data_tipo):
          $tipo = $tipo_key_html;
          // Si el TIPO no tiene datos, saltar
          $total_al_tipo = $data_tipo['alumnos'];
          $total_doc_tipo = $data_tipo['docentes'];
          $total_grp_tipo = $data_tipo['grupos'];
          $total_esc_tipo = $data_tipo['escuelas'];
          if (($total_al_tipo + $total_doc_tipo + $total_grp_tipo + $total_esc_tipo) == 0 && empty($data_tipo['niveles'])) continue;
        ?>
        <!-- Fila de TIPO (cabecera de grupo) -->
        <tr class="tr-tipo">
          <td><strong><?= htmlspecialchars($tipo) ?></strong></td>
          <td><strong><?= number_format($total_al_tipo) ?></strong></td>
          <td><strong><?= number_format($total_doc_tipo) ?></strong></td>
          <td><strong><?= number_format($total_grp_tipo) ?></strong></td>
          <td><strong><?= number_format($total_esc_tipo) ?></strong></td>
        </tr>
        <?php foreach ($data_tipo['niveles'] as $nivel => $data_nivel):
          $al = $data_nivel['alumnos'];
          $doc = $data_nivel['docentes'];
          $grp = $data_nivel['grupos'];
          $esc = $data_nivel['escuelas'];
        ?>
        <!-- Fila de NIVEL (datos) -->
        <tr class="tr-nivel">
          <td style="padding-left: 24px;"><?= htmlspecialchars($nivel) ?></td>
          <td><?= crear_enlace_detalle($al, $ciclo, $mun, $control, $ambito, $zona, $turno, $loc, $nivel, 'alumnos', $tipo) ?></td>
          <td><?= crear_enlace_detalle($doc, $ciclo, $mun, $control, $ambito, $zona, $turno, $loc, $nivel, 'docentes', $tipo) ?></td>
          <td><?= crear_enlace_detalle($grp, $ciclo, $mun, $control, $ambito, $zona, $turno, $loc, $nivel, 'grupos', $tipo) ?></td>
          <td><?= crear_enlace_detalle($esc, $ciclo, $mun, $control, $ambito, $zona, $turno, $loc, $nivel, 'escuelas', $tipo) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php endforeach; ?>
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
            exportOptions: { format: { body: function (data, r, c, node) { var H = $(node).html(); var T = $('<div>').html(H); T.find('a').each(function() { $(this).replaceWith($(this).text()); }); return T.text().replace(/\s\s+/g, ' ').trim(); } } }
        },
        { extend: 'excelHtml5', text: '<i class="far fa-file-excel"></i> Excel', title: pageTitle, className: 'dt-button buttons-excel' },
        {
            text: '<i class="far fa-image"></i> Imagen', className: 'dt-button buttons-image',
            action: function (e, dt, node) {
                var tableEl = document.getElementById('tarjetaNivelTable');
                var btnCont = $('.dt-buttons'); var origDisp = btnCont.css('display'); btnCont.hide();
                html2canvas(tableEl, { scale: 2, useCORS: true, logging: false }).then(function(canvas) {
                    btnCont.css('display', origDisp);
                    var link = document.createElement('a');
                    link.download = pageTitle.replace(/[^a-z0-9]/gi, '_').toLowerCase() + '.png';
                    link.href = canvas.toDataURL('image/png');
                    document.body.appendChild(link); link.click(); document.body.removeChild(link);
                });
            }
        },
        {
            extend: 'pdfHtml5', text: '<i class="far fa-file-pdf"></i> PDF', title: pageTitle, orientation: 'landscape', pageSize: 'A4', download: 'open', className: 'dt-button buttons-pdf',
            exportOptions: { format: { body: function (data, r, c, node) { var H = $(node).html(); var T = $('<div>').html(H); T.find('a').each(function() { $(this).replaceWith($(this).text()); }); return T.text().replace(/\s\s+/g, ' ').trim(); } } },
            customize: function (doc) {
                doc.defaultStyle.fontSize = 10;
                if (doc.content[0].text) { doc.content[0].alignment = 'center'; doc.content[0].fontSize = 16; }
                var objL = {}; objL['hLineWidth'] = function() { return .5; }; objL['vLineWidth'] = function() { return .5; }; objL['hLineColor'] = function() { return '#aaa'; }; objL['vLineColor'] = function() { return '#aaa'; };
                doc.content[1].layout = objL;
                if (doc.content[1].table && doc.content[1].table.body) {
                    var Hdr = doc.content[1].table.body[0];
                    for (var i = 0; i < Hdr.length; i++) { Hdr[i].fillColor = '#611232'; Hdr[i].color = 'white'; Hdr[i].bold = true; Hdr[i].alignment = 'center'; }
                }
            }
        },
        {
            extend: 'print', text: '<i class="fas fa-print"></i> Imprimir', className: 'dt-button buttons-print',
            exportOptions: { format: { body: function (data, r, c, node) { var H = $(node).html(); var T = $('<div>').html(H); T.find('a').each(function() { $(this).replaceWith($(this).text()); }); return T.text().replace(/\s\s+/g, ' ').trim(); } } },
            customize: function (win) {
                $(win.document.body).css('font-size', '10pt');
                $(win.document.body).prepend('<h1 style="text-align:center; font-size:16pt; margin-bottom:20px;">' + pageTitle + '</h1>');
            }
        }
    ];

    var table = $('#tarjetaNivelTable').DataTable({
        paging: false, searching: false, ordering: false, info: false, lengthChange: false,
        dom: 't', buttons: buttonSet
    });

    // Vincular los botones manuales a las acciones de DataTables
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
            var startsWith = $.grep(localidadesDisponibles, function(value) {
                return startsWithMatcher.test(value);
            });
            var containsMatcher = new RegExp(term, "i");
            var contains = $.grep(localidadesDisponibles, function (value) {
                return $.inArray(value, startsWith) < 0 && containsMatcher.test(value);
            });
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
