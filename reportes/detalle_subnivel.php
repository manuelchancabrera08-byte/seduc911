<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if(function_exists('opcache_reset')) {
    opcache_reset();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

// Detectar si se accede desde el proxy publico (resumen_publico.php o detalle_subnivel_publico.php)
// y activar el modo publico para evitar la redireccion al login
if(!defined('PUBLIC_MENU_PROXY')) {
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    // Si el referer es del menu publico o el script es invocado via proxy publico
    if(strpos($ref, 'resumen_publico.php') !== false ||
       strpos($ref, 'detalle_subnivel_publico.php') !== false ||
       strpos($ref, 'menu.php') !== false) {
        define('PUBLIC_MENU_PROXY', true);
    } else {
        // Si el query string contiene un flag publico
        if(isset($_GET['_public']) && $_GET['_public'] == '1') {
            define('PUBLIC_MENU_PROXY', true);
        }
    }
}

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
while($r = $res_cols->fetch_assoc()) $cols_reales[] = $r['Field'];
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
$col_turno = buscar_columna(['TURNO', 'turno'], $cols_lower, $cols_reales) ?? "'N/D'";
$col_ambito = buscar_columna(['AMBITO', 'ambito'], $cols_lower, $cols_reales);
$col_ciclo = buscar_columna(['CICLO', 'ciclo'], $cols_lower, $cols_reales);
$col_tipo = buscar_columna(['TIPO', 'tipo'], $cols_lower, $cols_reales);
$col_alumnos = buscar_columna(['MATRICULA', 'matricula'], $cols_lower, $cols_reales);
$col_docentes = buscar_columna(['DOCENTES', 'docentes'], $cols_lower, $cols_reales);
$col_grupos = buscar_columna(['GRUPOS', 'grupos'], $cols_lower, $cols_reales);
$col_escuelas = buscar_columna(['ESCUELAS_INI', 'escuelas_ini'], $cols_lower, $cols_reales);

$ciclo     = $cn->real_escape_string($_GET['ciclo'] ?? '');
$mun       = $cn->real_escape_string($_GET['mun'] ?? 'TODOS');
$control   = $cn->real_escape_string($_GET['control'] ?? 'TODOS');
$subcontrol= $cn->real_escape_string($_GET['subcontrol'] ?? 'TODOS');
$turno     = $cn->real_escape_string($_GET['turno'] ?? 'TODOS');
$zona      = $cn->real_escape_string($_GET['zona'] ?? 'TODOS');
$ambito    = $cn->real_escape_string($_GET['ambito'] ?? 'TODOS');
$loc       = $cn->real_escape_string($_GET['loc'] ?? 'TODOS');
$cct       = $cn->real_escape_string($_GET['cct'] ?? '');
$nombre_escuela = $cn->real_escape_string($_GET['nombre_escuela'] ?? '');
$tipo_sel  = $cn->real_escape_string($_GET['tipo'] ?? 'TODOS');
$modalidad_sel = $cn->real_escape_string($_GET['modalidad'] ?? 'TODOS');
$nivel_f   = $cn->real_escape_string($_GET['nivel_detalle'] ?? '');
$subnivel_f= $cn->real_escape_string($_GET['subnivel_detalle'] ?? '');
$cat       = $_GET['cat'] ?? '';
$nivel     = $_GET['nivel'] ?? '';
$subnivel  = $_GET['subnivel'] ?? '';
$tipo_dato = $_GET['tipo_dato'] ?? 'alumnos';
$tipo_f   = $cn->real_escape_string($_GET['tipo_padre'] ?? '');

$col_valor = $col_alumnos;
if($tipo_dato === 'docentes') $col_valor = $col_docentes;
if($tipo_dato === 'grupos') $col_valor = $col_grupos;
if($tipo_dato === 'escuelas') $col_valor = $col_escuelas;

$condiciones = "`$col_ciclo`='$ciclo'";
if($mun !== 'TODOS') $condiciones .= " AND `$col_mun`='$mun'";
if($control !== 'TODOS') $condiciones .= " AND `$col_control`='$control'";
if($subcontrol !== 'TODOS' && $col_subcontrol) $condiciones .= " AND `$col_subcontrol`='$subcontrol'";
if($turno !== 'TODOS' && $col_turno) $condiciones .= " AND `$col_turno`='$turno'";
if($zona !== 'TODOS' && $col_zona) $condiciones .= " AND `".buscar_columna(['ZONA','zona'], $cols_lower, $cols_reales)."`='$zona'";
if($ambito !== 'TODOS') $condiciones .= " AND `$col_ambito`='$ambito'";
if($loc !== 'TODOS' && $loc !== '') $condiciones .= " AND `$col_loc`='$loc'";
if($cct !== '') $condiciones .= " AND `$col_cct` LIKE '%$cct%'";
if($nombre_escuela !== '') $condiciones .= " AND `$col_nombre` LIKE '%$nombre_escuela%'";
if($tipo_sel !== 'TODOS' && $col_tipo = buscar_columna(['TIPO','tipo'], $cols_lower, $cols_reales)) {
    $condiciones .= " AND `$col_tipo`='$tipo_sel'";
}
if($modalidad_sel !== 'TODOS' && $col_mod = buscar_columna(['MODALIDAD','modalidad'], $cols_lower, $cols_reales)) {
    $condiciones .= " AND `$col_mod`='$modalidad_sel'";
}
// Primero: filtros del menu principal (nivel_detalle, subnivel_detalle) se aplican SIEMPRE
if($nivel_f !== 'TODOS' && $nivel_f !== '' && $col_nivel) {
    $condiciones .= " AND `$col_nivel`='" . $cn->real_escape_string($nivel_f) . "'";
}
if($subnivel_f !== 'TODOS' && $subnivel_f !== '' && $col_subnivel) {
    $condiciones .= " AND `$col_subnivel`='" . $cn->real_escape_string($subnivel_f) . "'";
}

// Segundo: filtros del click (nivel, subnivel, tipo_padre) - estos SOBRESCRIBEN los del menu
if($subnivel !== '' && $subnivel !== 'TODOS') {
    // Click en fila de SUBNIVEL: usa ese subnivel (y su nivel)
    $condiciones .= " AND UPPER(`$col_nivel`)='" . $cn->real_escape_string(strtoupper($nivel)) . "' AND UPPER(`$col_subnivel`)='" . $cn->real_escape_string(strtoupper($subnivel)) . "'";
    if($tipo_f !== '' && $tipo_f !== 'TODOS' && $col_tipo) $condiciones .= " AND UPPER(`$col_tipo`)='" . $cn->real_escape_string(strtoupper($tipo_f)) . "'";
} elseif($nivel !== '' && $nivel !== 'TODOS') {
    // Click en fila de NIVEL: usa ese nivel (pero MANTIENE el subnivel_detalle del menu)
    $condiciones .= " AND UPPER(`$col_nivel`)='" . $cn->real_escape_string(strtoupper($nivel)) . "'";
    if($tipo_f !== '' && $tipo_f !== 'TODOS' && $col_tipo) $condiciones .= " AND UPPER(`$col_tipo`)='" . $cn->real_escape_string(strtoupper($tipo_f)) . "'";
} elseif($tipo_f !== '' && $tipo_f !== 'TODOS' && $col_tipo) {
    // Click en fila de TIPO: usa ese tipo (pero MANTIENE nivel_detalle y subnivel_detalle del menu)
    $condiciones .= " AND UPPER(`$col_tipo`)='" . $cn->real_escape_string(strtoupper($tipo_f)) . "'";
} elseif($cat !== '' && $cat !== 'TOTAL') {
    if($cat === 'Educación Básica') $condiciones .= " AND UPPER(`$col_nivel`) IN ('INICIAL', 'PREESCOLAR', 'PRIMARIA', 'SECUNDARIA')";
    elseif($cat === 'Otros servicios') $condiciones .= " AND UPPER(`$col_nivel`) IN ('ESPECIAL', 'PARA ADULTOS', 'ADULTOS')";
    elseif($cat === 'Media Superior') $condiciones .= " AND (UPPER(`$col_nivel`) LIKE '%MEDIA%' OR UPPER(`$col_nivel`) LIKE '%BACHILLERATO%')";
    elseif($cat === 'Superior**') $condiciones .= " AND (UPPER(`$col_nivel`) IN ('TSU', 'LICENCIATURA', 'POSGRADO', 'SUPERIOR') OR UPPER(`$col_nivel`) LIKE '%TECNICO%')";
    elseif($cat === 'Formación para el Trabajo') $condiciones .= " AND (UPPER(`$col_nivel`) LIKE '%FORMACION%' OR UPPER(`$col_nivel`) LIKE '%TRABAJO%')";
}

$condiciones .= "";

$sql_detalle = "SELECT
    IFNULL(`$col_cct`, 'N/D') AS CCT,
    IFNULL(`$col_nombre`, 'N/D') AS NOMBRE,
    IFNULL(`$col_nivel`, 'N/D') AS NIVEL,
    IFNULL(`$col_subnivel`, 'N/D') AS SUBNIVEL,
    IFNULL(`$col_control`, 'N/D') AS CONTROL,
    " . ($col_subcontrol ? "IFNULL(`$col_subcontrol`, 'N/D')" : "'N/D'") . " AS SUBCONTROL,
    IFNULL($col_turno, 'N/D') AS TURNO,
    IFNULL(`$col_mun`, 'N/D') AS MUNICIPIO,
    IFNULL(`$col_loc`, 'N/D') AS LOCALIDAD,
    SUM(CAST(`$col_valor` AS DECIMAL(10,2))) AS VALOR
FROM $tabla_principal
WHERE $condiciones
GROUP BY `$col_cct`
ORDER BY `$col_mun`, `$col_nombre`";

$resultados = [];
$suma_total = 0;
$res = $cn->query($sql_detalle);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $resultados[] = $row;
        $suma_total += $row['VALOR'];
    }
}

$titulo_columna_valor = strtoupper($tipo_dato);
$titulo_pagina = "Detalle de $titulo_columna_valor";
if ($subnivel) $titulo_pagina .= " - Subnivel: $subnivel";
elseif ($nivel) $titulo_pagina .= " - Nivel: $nivel";
elseif ($cat && $cat !== 'TOTAL') $titulo_pagina .= " - Categoría: $cat";
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title><?= htmlspecialchars($titulo_pagina) ?></title>
<link rel="icon" type="image/png" href="<?php echo $base_url; ?>favicon.png">
<link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/v/dt/dt-1.13.8/datatables.min.css"/>
<link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.dataTables.min.css"/>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" />
<style>
:root{--negro:#000;--blanco:#fff;--gris:#f4f4f4;--gris-oscuro:#e0e0e0;--guinda:#611232;--guinda-hover:#8f1f2c;}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:"Open Sans",Arial,sans-serif;line-height:1.6;background-color:var(--blanco);color:var(--negro);font-size:13px;padding:20px;}
.container{width:98%;max-width:1600px;margin:0 auto;padding:1em;}
h1.page-title{font-size:1.3rem;color:var(--guinda);margin:0 0 12px 0;font-weight:700;padding-bottom:8px;border-bottom:2px solid var(--guinda);}
table{width:100%;border-collapse:collapse;margin-top:1.5em;font-size:0.85em;}
th,td{border:1px solid var(--gris-oscuro);padding:0.6em 0.8em;text-align:left;}
th{background-color:var(--guinda);color:var(--blanco);font-weight:bold;}
tr:nth-child(even) td{background-color:#fafafa;}
tr:hover td{background-color:#fce4ec;}
.numeric{text-align:right}
caption{font-size:1.1em;font-weight:bold;margin-bottom:0.8em;text-align:left;color:var(--guinda);}
.filtros-info{margin-bottom:1.5em;padding:1em;border:1px solid var(--guinda);background-color:#fafafa;border-radius:5px;font-size:0.9em;line-height:1.8;}
.filtros-info strong{color:var(--guinda);font-weight:600;}

.dt-buttons button{background-color:var(--guinda)!important;color:var(--blanco)!important;border:1px solid var(--guinda)!important;padding:0.6em 1em!important;font-size:0.9em!important;border-radius:5px!important;margin-right:8px!important;transition:background-color 0.3s!important;}
.dt-buttons button:hover{background-color:var(--guinda-hover)!important;}
.dt-button.buttons-excel{background-color:#1D6F42!important;border-color:#1D6F42!important;}
.dt-button.buttons-excel:hover{background-color:#155730!important;}

tfoot td{font-weight:bold;font-size:1.1em;background-color:#fafafa!important;color:#000;border-top:2px solid var(--guinda);}

</style>
</head>
<body>
<div class="container">
  <h1 class="page-title"><?= htmlspecialchars($titulo_pagina) ?></h1>

  <div class="filtros-info">
    <strong>Filtros Aplicados:</strong><br>
    Ciclo: <strong><?= htmlspecialchars($ciclo) ?></strong> |
    Municipio: <strong><?= htmlspecialchars($mun) ?></strong> |
    Control: <strong><?= htmlspecialchars($control) ?></strong> |
    Ámbito: <strong><?= htmlspecialchars($ambito) ?></strong> |
    Localidad: <strong><?= htmlspecialchars($loc) ?></strong>
    <?php if($cat): ?> | Categoría: <strong><?= htmlspecialchars($cat) ?></strong><?php endif; ?>
    <?php if($nivel): ?> | Nivel: <strong><?= htmlspecialchars($nivel) ?></strong><?php endif; ?>
    <?php if($subnivel): ?> | Subnivel: <strong><?= htmlspecialchars($subnivel) ?></strong><?php endif; ?>
    <?php if($nivel_f && $nivel_f !== 'TODOS' && $nivel_f !== $nivel): ?> | Nivel: <strong><?= htmlspecialchars($nivel_f) ?></strong><?php endif; ?>
    <?php if($subnivel_f && $subnivel_f !== 'TODOS' && $subnivel_f !== $subnivel): ?> | Subnivel: <strong><?= htmlspecialchars($subnivel_f) ?></strong><?php endif; ?>
    <?php if($tipo_f && $tipo_f !== 'TODOS'): ?> | Tipo: <strong><?= htmlspecialchars($tipo_f) ?></strong><?php endif; ?>
  </div>

  <caption>Desglose de Escuelas (<?= count($resultados) ?> encontradas)</caption>
  <table id="dataTable" class="display nowrap" style="width:100%">
    <thead>
      <tr>
        <th>CCT</th>
        <th>Nombre Escuela</th>
        <th>Nivel</th>
        <th>Subnivel</th>
        <th>Control</th>
        <th>Turno</th>
        <th>Municipio</th>
        <th>Localidad</th>
        <th class="numeric"><?= htmlspecialchars($titulo_columna_valor) ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($resultados as $fila): ?>
      <tr>
        <td><b><?= htmlspecialchars($fila['CCT']) ?></b></td>
        <td><?= htmlspecialchars($fila['NOMBRE']) ?></td>
        <td><?= htmlspecialchars($fila['NIVEL']) ?></td>
        <td><?= htmlspecialchars($fila['SUBNIVEL']) ?></td>
        <td><?= htmlspecialchars($fila['CONTROL']) ?></td>
        <td><?= htmlspecialchars($fila['TURNO']) ?></td>
        <td><?= htmlspecialchars($fila['MUNICIPIO']) ?></td>
        <td><?= htmlspecialchars($fila['LOCALIDAD']) ?></td>
        <td class="numeric"><b><?= number_format($fila['VALOR']) ?></b></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
    <?php if (count($resultados) > 0): ?>
    <tfoot>
      <tr>
        <td colspan="8" style="text-align:right;">TOTAL <?= htmlspecialchars($titulo_columna_valor) ?>:</td>
        <td class="numeric"><?= number_format($suma_total) ?></td>
      </tr>
    </tfoot>
    <?php endif; ?>
  </table>
</div>

<script src="https://code.jquery.com/jquery-3.7.0.js"></script>
<script src="https://cdn.datatables.net/v/dt/dt-1.13.8/datatables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>
<script>
$(document).ready(function() {
    $('#dataTable').DataTable({
        dom: 'Bfrtip',
        pageLength: 50,
        buttons: [
            { extend: 'copyHtml5', text: '<i class="fas fa-copy"></i> Copiar', footer: true },
            { extend: 'excelHtml5', text: '<i class="fas fa-file-excel"></i> Excel', footer: true },
            { extend: 'pdfHtml5', text: '<i class="fas fa-file-pdf"></i> PDF', footer: true, orientation: 'landscape' },
            { extend: 'print', text: '<i class="fas fa-print"></i> Imprimir', footer: true }
        ],
        language: { "url": "//cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json" },
        responsive: true,
        scrollX: true
    });
});
</script>
</body>
</html>
<?php if(isset($cn)) $cn->close(); ?>
