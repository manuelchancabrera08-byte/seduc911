<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if(function_exists('opcache_reset')) {
    opcache_reset();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

include(__DIR__ . "/../includes/auth.php");

$es_admin_global = ($es_admin == 1 && is_null($estado_id));

$db_host = "srv689.hstgr.io";
$db_user = "u406857932_manuel";
$db_pass = "Seduc26!";
$db_name = "u406857932_f911";

$cn = new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($cn->connect_error) die("Error de conexión: " . $cn->connect_error);
$cn->set_charset("utf8mb4");

$tabla_principal = 'vista_ubicaciones_optimizada';

function autoRegenerarMapaSiNecesario($db) {
    $check = $db->query("SHOW TABLES LIKE 'vista_ubicaciones_optimizada'");
    if(!$check || $check->num_rows == 0) {
        $necesita = true;
    } else {
        $necesita = false;
        $count_q = $db->query("SELECT COUNT(*) AS total, COUNT(CASE WHEN LATITUD IS NOT NULL AND LATITUD != 0 THEN 1 END) AS con_coords FROM vista_ubicaciones_optimizada");
        if($count_q && $crow = $count_q->fetch_assoc()) {
            if((int)$crow['total'] === 0 || (int)$crow['con_coords'] === 0) {
                error_log("resumenestadistico: Tabla vacía o sin coordenadas (total=" . $crow['total'] . ", con_coords=" . $crow['con_coords'] . "). Forzando regeneracion.");
                $necesita = true;
            }
        } else {
            $necesita = true;
        }
        if(!$necesita) {
            $tbl_info = $db->query("SELECT CREATE_TIME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vista_ubicaciones_optimizada'");
            if($tbl_info && $r = $tbl_info->fetch_assoc()) {
                $tabla_creada = strtotime($r['CREATE_TIME']);
                $carga_reciente = $db->query("SELECT MAX(fecha_fin) AS f FROM cargas WHERE cuestionario_id = 50 AND estado = 'completado'");
                if($carga_reciente && $cr = $carga_reciente->fetch_assoc()) {
                    // Margen de 60s: si la vista se acaba de regenerar (en guardar_reporte.php)
                    // no la regeneramos de nuevo. Si está realmente vieja (>60s) sí regenera.
                    if(!empty($cr['f']) && strtotime($cr['f']) > ($tabla_creada + 60)) {
                        $necesita = true;
                    }
                }
            }
        }
    }

    if(!$necesita) { return; }

    error_log("resumenestadistico: Regenerando vista_ubicaciones_optimizada automáticamente...");

    $t_drop = microtime(true);
    $db->query("DROP TABLE IF EXISTS vista_ubicaciones_optimizada");


    $sql_create = "CREATE TABLE vista_ubicaciones_optimizada (
        ID INT AUTO_INCREMENT PRIMARY KEY,
        CICLO VARCHAR(20),
        CV_CCT VARCHAR(20),
        NOMBRE TEXT,
        MUNICIPIO VARCHAR(200),
        LOCALIDAD VARCHAR(200),
        CONTROL VARCHAR(100),
        SUBCONTROL VARCHAR(200),
        TURNO VARCHAR(50),
        ZONA VARCHAR(50),
        AMBITO VARCHAR(50),
        NIVEL VARCHAR(100),
        SUBNIVEL VARCHAR(200),
        TIPO VARCHAR(200) DEFAULT NULL,
        MODALIDAD VARCHAR(200) DEFAULT NULL,
        CARRERA VARCHAR(255) DEFAULT NULL,
        MATRICULA INT DEFAULT 0,
        MATRICULA_HOMBRES INT DEFAULT 0,
        MATRICULA_MUJERES INT DEFAULT 0,
        DOCENTES INT DEFAULT 0,
        GRUPOS INT DEFAULT 0,
        ESCUELAS_INI INT DEFAULT 0,
        LATITUD DECIMAL(12,8),
        LONGITUD DECIMAL(12,8),
        INDEX idx_cct (CV_CCT),
        INDEX idx_municipio (MUNICIPIO),
        INDEX idx_nivel (NIVEL),
        INDEX idx_subnivel (SUBNIVEL),
        INDEX idx_tipo (TIPO),
        INDEX idx_modalidad (MODALIDAD),
        INDEX idx_ciclo (CICLO),
        INDEX idx_tipo_nivel_subnivel (TIPO, NIVEL, SUBNIVEL)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $t_create = microtime(true);
    if(!$db->query($sql_create)) {
        error_log("resumenestadistico: Error creando tabla: " . $db->error);
        return;
    }


    $check_vista = $db->query("SHOW TABLES LIKE 'vista_reporte_6'");
    if(!$check_vista || $check_vista->num_rows == 0) {
        error_log("resumenestadistico: vista_reporte_6 no existe, saltando INSERT");
        return;
    }

    $sql_insert = "
    INSERT INTO vista_ubicaciones_optimizada
        (CICLO, CV_CCT, NOMBRE, MUNICIPIO, LOCALIDAD, CONTROL, SUBCONTROL, TURNO, ZONA, AMBITO, NIVEL, SUBNIVEL, TIPO, MODALIDAD, CARRERA, MATRICULA, MATRICULA_HOMBRES, MATRICULA_MUJERES, DOCENTES, GRUPOS, ESCUELAS_INI, LATITUD, LONGITUD)
    SELECT
        c.ciclo,
        c.CV_CCT,
        MAX(c.NOMBRE) AS NOMBRE,
        MAX(c.MUNICIPIO) AS MUNICIPIO,
        MAX(c.LOCALIDAD) AS LOCALIDAD,
        MAX(c.CONTROL) AS CONTROL,
        MAX(c.SUBCONTROL) AS SUBCONTROL,
        MAX(c.TURNO) AS TURNO,
        MAX(c.ZONA) AS ZONA,
        MAX(sic.ambito) AS AMBITO,
        c.NIVEL,
        c.SUBNIVEL,
        MAX(c.TIPO) AS TIPO,
        MAX(c.MODALIDAD) AS MODALIDAD,
        c.CARRERA,
        SUM(CAST(IFNULL(c.`MATRICULA TOTAL`, 0) AS UNSIGNED)) AS MATRICULA,
        SUM(CAST(IFNULL(c.`MATRICULA TOTAL HOMBRES`, 0) AS UNSIGNED)) AS MATRICULA_HOMBRES,
        SUM(CAST(IFNULL(c.`MATRICULA TOTAL MUJERES`, 0) AS UNSIGNED)) AS MATRICULA_MUJERES,
        SUM(CAST(IFNULL(c.`DOCENTES TOTAL`, 0) AS UNSIGNED)) AS DOCENTES,
        SUM(CAST(IFNULL(c.`GRUPOS TOTAL`, 0) AS UNSIGNED)) AS GRUPOS,
        SUM(CAST(IFNULL(c.`ESCUELAS INICIO`, 0) AS UNSIGNED)) AS ESCUELAS_INI,
        MAX(CAST(sic.lat AS DECIMAL(12,8))) AS LATITUD,
        MAX(CAST(sic.lng AS DECIMAL(12,8))) AS LONGITUD
    FROM vista_reporte_6 c
    LEFT JOIN (
        SELECT cct, MAX(lat) AS lat, MAX(lng) AS lng, MAX(ambito) AS ambito
        FROM (
            SELECT
                MAX(CASE WHEN v.atributo_id = 43178 THEN v.valor END) AS cct,
                MAX(CASE WHEN v.atributo_id = 42934 THEN v.valor END) AS lat,
                MAX(CASE WHEN v.atributo_id = 42935 THEN v.valor END) AS lng,
                MAX(CASE WHEN v.atributo_id = 42927 THEN v.valor END) AS ambito
            FROM entidades e
            INNER JOIN cargas ca ON e.carga_id = ca.id
            INNER JOIN valores v ON v.entidad_id = e.id
            WHERE e.cuestionario_id = 50
              AND v.atributo_id IN (43178, 42934, 42935, 42927)
            GROUP BY e.id
        ) t
        WHERE cct IS NOT NULL
        GROUP BY cct
    ) sic ON sic.cct COLLATE utf8mb4_uca1400_ai_ci = c.CV_CCT COLLATE utf8mb4_uca1400_ai_ci
    WHERE c.CV_CCT IS NOT NULL AND c.CV_CCT != ''
    GROUP BY c.ciclo, c.CV_CCT, c.NIVEL, c.SUBNIVEL, c.CARRERA, c.TURNO, c.TIPO, c.MODALIDAD
    ";

    // Optimización: pausar la actualización de índices durante el INSERT masivo.
    // Al final se reconstruyen todos los índices de una sola vez.
    // Esto NO cambia los datos ni los índices finales, solo acelera el proceso.
    $t_dk = microtime(true);
    $db->query("ALTER TABLE vista_ubicaciones_optimizada DISABLE KEYS");


    $t_insert = microtime(true);
    if($db->query($sql_insert)) {
        $filas = $db->affected_rows;


        $t_ek = microtime(true);
        $db->query("ALTER TABLE vista_ubicaciones_optimizada ENABLE KEYS");


        error_log("resumenestadistico: Tabla regenerada con $filas filas");
    } else {
        // Si falla el INSERT, reactivar los índices para no dejar la tabla inconsistente
        $db->query("ALTER TABLE vista_ubicaciones_optimizada ENABLE KEYS");
        error_log("resumenestadistico: Error insertando: " . $db->error);
    }
}

// Detectar nombres reales de columnas (pueden estar en MAYÚSCULAS o minúsculas)
$cols_reales = [];
$res_cols = $cn->query("SHOW COLUMNS FROM $tabla_principal");
if($res_cols) {
    while($r = $res_cols->fetch_assoc()) {
        $cols_reales[] = $r['Field'];
    }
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
$col_mun = buscar_columna(['MUNICIPIO', 'municipio'], $cols_lower, $cols_reales);
$col_loc = buscar_columna(['LOCALIDAD', 'localidad'], $cols_lower, $cols_reales);
$col_subcontrol = buscar_columna(['SUBCONTROL', 'subcontrol'], $cols_lower, $cols_reales);
$col_turno = buscar_columna(['TURNO', 'turno'], $cols_lower, $cols_reales);
$col_zona = buscar_columna(['ZONA', 'zona'], $cols_lower, $cols_reales);
$col_nivel = buscar_columna(['NIVEL', 'nivel'], $cols_lower, $cols_reales);
$col_subnivel = buscar_columna(['SUBNIVEL', 'subnivel'], $cols_lower, $cols_reales);
$col_tipo = buscar_columna(['TIPO', 'tipo'], $cols_lower, $cols_reales);
$col_modalidad = buscar_columna(['MODALIDAD', 'modalidad'], $cols_lower, $cols_reales);
$col_carrera = buscar_columna(['CARRERA', 'carrera'], $cols_lower, $cols_reales);
$col_alumnos = buscar_columna(['MATRICULA', 'matricula'], $cols_lower, $cols_reales);
$col_docentes = buscar_columna(['DOCENTES', 'docentes'], $cols_lower, $cols_reales);
$col_grupos = buscar_columna(['GRUPOS', 'grupos'], $cols_lower, $cols_reales);
$col_escuelas = buscar_columna(['ESCUELAS_INI', 'escuelas_ini'], $cols_lower, $cols_reales);
$col_ambito = buscar_columna(['AMBITO', 'ambito'], $cols_lower, $cols_reales);
$col_lat = buscar_columna(['LATITUD', 'lat'], $cols_lower, $cols_reales);
$col_lng = buscar_columna(['LONGITUD', 'lng'], $cols_lower, $cols_reales);
$col_ciclo = buscar_columna(['CICLO', 'ciclo'], $cols_lower, $cols_reales);

$default_ciclo = '2025-2026';
$ciclos_disponibles = [];
if($col_ciclo) {
    $res = $cn->query("SELECT DISTINCT `$col_ciclo` FROM $tabla_principal WHERE `$col_ciclo` IS NOT NULL AND `$col_ciclo` != '' ORDER BY `$col_ciclo` DESC");
    if($res) {
        while($row = $res->fetch_row()) {
            $ciclos_disponibles[] = $row[0];
        }
    }
    if(!empty($ciclos_disponibles)) {
        $default_ciclo = $ciclos_disponibles[0];
    }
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
$mun = $mun_seleccionado;
$control = $control_seleccionado;
$ambito_sic = $ambito_seleccionado;
$zona_nivel = $zona_seleccionada;
$loc = $loc_seleccionada;

$mun_escaped = $cn->real_escape_string($mun);
$control_escaped = $cn->real_escape_string($control);
$subcontrol_escaped = $cn->real_escape_string($subcontrol_seleccionado);
$turno_escaped = $cn->real_escape_string($turno_seleccionado);
$ambito_sic_escaped = $cn->real_escape_string($ambito_sic);
$zona_nivel_escaped = $cn->real_escape_string($zona_nivel);
$loc_escaped = $cn->real_escape_string($loc);
$cct_escaped_like = $cn->real_escape_string($cct_seleccionado);
$nombre_escuela_escaped_like = $cn->real_escape_string($nombre_escuela_sel);

$ccts_para_ambito_lista = [];
if($ambito_sic !== 'TODOS') {
    $res_cct_amb = $cn->query("SELECT DISTINCT `$col_cct` FROM $tabla_principal WHERE `$col_ambito` = '$ambito_sic_escaped' AND `$col_cct` IS NOT NULL AND `$col_cct` != ''");
    if($res_cct_amb) {
        while($r = $res_cct_amb->fetch_assoc()) {
            $ccts_para_ambito_lista[] = "'" . $cn->real_escape_string($r['CV_CCT']) . "'";
        }
    }
}

$munCond = ($mun === 'TODOS') ? '' : " AND `$col_mun`='$mun_escaped'";
$controlCond = ($control === 'TODOS') ? '' : " AND `$col_control`='$control_escaped'";
$ambitoSicCond = '';
if($ambito_sic !== 'TODOS') {
    if(!empty($ccts_para_ambito_lista)) {
        $ambitoSicCond = " AND `$col_cct` IN (" . implode(',', $ccts_para_ambito_lista) . ")";
    } else {
        $ambitoSicCond = " AND 1=0";
    }
}
$locCond = ($loc === 'TODOS' || $loc === '') ? '' : " AND `$col_loc`='$loc_escaped'";
$cctCond = ($cct_seleccionado === '') ? '' : " AND `$col_cct` LIKE '%$cct_escaped_like%'";
$nombreEscuelaCond = ($nombre_escuela_sel === '') ? '' : " AND `$col_nombre` LIKE '%$nombre_escuela_escaped_like%'";
$subcontrolCond = ($subcontrol_seleccionado === 'TODOS' || !$col_subcontrol) ? '' : " AND `$col_subcontrol`='$subcontrol_escaped'";
$turnoCond = ($turno_seleccionado === 'TODOS' || !$col_turno) ? '' : " AND `$col_turno`='$turno_escaped'";
$zonaCond = ($zona_seleccionada === 'TODOS' || !$col_zona) ? '' : " AND `$col_zona`='$zona_nivel_escaped'";
$tipo_escaped = $cn->real_escape_string($tipo_seleccionado);
$modalidad_escaped = $cn->real_escape_string($modalidad_seleccionada);
$nivel_escaped = $cn->real_escape_string($nivel_detalle_sel);
$subnivel_escaped = $cn->real_escape_string($subnivel_detalle_sel);
$tipoCond = ($tipo_seleccionado === 'TODOS' || !$col_tipo) ? '' : " AND `$col_tipo`='$tipo_escaped'";
$modalidadCond = ($modalidad_seleccionada === 'TODOS' || !$col_modalidad) ? '' : " AND `$col_modalidad`='$modalidad_escaped'";
$nivelCond = ($nivel_detalle_sel === 'TODOS' || !$col_nivel) ? '' : " AND `$col_nivel`='$nivel_escaped'";
$subnivelCond = ($subnivel_detalle_sel === 'TODOS' || !$col_subnivel) ? '' : " AND `$col_subnivel`='$subnivel_escaped'";

// Condiciones SIN nivel_detalle/subnivel_detalle para la tabla resumen
// (para que las filas de TIPO y NIVEL muestren el total real, no solo del subnivel filtrado)
$condiciones_tabla = "`$col_ciclo`='$ciclo'" . $munCond . $controlCond . $ambitoSicCond . $locCond . $cctCond . $nombreEscuelaCond . $subcontrolCond . $turnoCond . $zonaCond . $tipoCond . $modalidadCond;

// Condiciones COMPLETAS (con nivel_detalle/subnivel_detalle) para el mapa y otras secciones
$condiciones = $condiciones_tabla . $nivelCond . $subnivelCond;

$municipios_select = [];
$res_mun = $cn->query("SELECT DISTINCT `$col_mun` FROM $tabla_principal WHERE `$col_mun` IS NOT NULL AND `$col_mun` != '' ORDER BY `$col_mun`");
if($res_mun) {
    while($r = $res_mun->fetch_row()) $municipios_select[] = $r[0];
}

$opciones_control = [];
$res_ctrl = $cn->query("SELECT DISTINCT `$col_control` FROM $tabla_principal WHERE `$col_control` IS NOT NULL AND `$col_control` != '' ORDER BY `$col_control`");
if($res_ctrl) {
    while($r = $res_ctrl->fetch_row()) $opciones_control[] = $r[0];
}

$opciones_subcontrol = [];
if($col_subcontrol) {
    $res_sc = $cn->query("SELECT DISTINCT `$col_subcontrol` FROM $tabla_principal WHERE `$col_subcontrol` IS NOT NULL AND `$col_subcontrol` != '' ORDER BY `$col_subcontrol`");
    if($res_sc) {
        while($r = $res_sc->fetch_row()) $opciones_subcontrol[] = $r[0];
    }
}

$opciones_turno = [];
if($col_turno) {
    $res_t = $cn->query("SELECT DISTINCT `$col_turno` FROM $tabla_principal WHERE `$col_turno` IS NOT NULL AND `$col_turno` != '' ORDER BY `$col_turno`");
    if($res_t) {
        while($r = $res_t->fetch_row()) $opciones_turno[] = $r[0];
    }
}

$opciones_ambito = [];
if($col_ambito) {
    $res_amb = $cn->query("SELECT DISTINCT `$col_ambito` FROM $tabla_principal WHERE `$col_ambito` IS NOT NULL AND `$col_ambito` != '' ORDER BY `$col_ambito`");
    if($res_amb) {
        while($r = $res_amb->fetch_row()) $opciones_ambito[] = $r[0];
    }
}

$opciones_zona = [];
if($col_zona) {
    $res_z = $cn->query("SELECT DISTINCT `$col_zona` FROM $tabla_principal WHERE `$col_zona` IS NOT NULL AND `$col_zona` != '' ORDER BY `$col_zona`");
    if($res_z) {
        while($r = $res_z->fetch_row()) $opciones_zona[] = $r[0];
    }
}

$localidades_unicas = [];
$res_loc = $cn->query("SELECT DISTINCT `$col_loc` FROM $tabla_principal WHERE `$col_loc` IS NOT NULL AND `$col_loc` != '' ORDER BY `$col_loc`");
if($res_loc) {
    while($r = $res_loc->fetch_row()) $localidades_unicas[] = $r[0];
}
$js_localidades = json_encode($localidades_unicas);

$niveles_para_filtro = [];
if($col_nivel) {
    $res_niv = $cn->query("SELECT DISTINCT `$col_nivel` FROM $tabla_principal WHERE `$col_nivel` IS NOT NULL AND `$col_nivel` != '' ORDER BY `$col_nivel`");
    if($res_niv) {
        while($r = $res_niv->fetch_row()) $niveles_para_filtro[] = $r[0];
    }
}

$tipos_para_filtro = [];
if($col_tipo) {
    $res_tip = $cn->query("SELECT DISTINCT `$col_tipo` FROM $tabla_principal WHERE `$col_tipo` IS NOT NULL AND `$col_tipo` != '' ORDER BY `$col_tipo`");
    if($res_tip) {
        while($r = $res_tip->fetch_row()) $tipos_para_filtro[] = $r[0];
    }
}

$modalidades_para_filtro = [];
if($col_modalidad) {
    $res_mod = $cn->query("SELECT DISTINCT `$col_modalidad` FROM $tabla_principal WHERE `$col_modalidad` IS NOT NULL AND `$col_modalidad` != '' ORDER BY `$col_modalidad`");
    if($res_mod) {
        while($r = $res_mod->fetch_row()) $modalidades_para_filtro[] = $r[0];
    }
}

$subniveles_para_filtro = [];
if($col_subnivel) {
    $res_sn = $cn->query("SELECT DISTINCT `$col_subnivel` FROM $tabla_principal WHERE `$col_subnivel` IS NOT NULL AND `$col_subnivel` != '' ORDER BY `$col_subnivel`");
    if($res_sn) {
        while($r = $res_sn->fetch_row()) $subniveles_para_filtro[] = $r[0];
    }
}

$pivotSourceData = [];
$sql = "SELECT
    `$col_cct` AS CV_CCT,
    `$col_nombre` AS NOMBRECT,
    `$col_control` AS CONTROL,
    " . ($col_subcontrol ? "`$col_subcontrol`" : "'N/D'") . " AS SUBCONTROL,
    `$col_mun` AS C_NOM_MUN,
    `$col_loc` AS C_NOM_LOC,
    " . ($col_turno ? "`$col_turno`" : "'N/D'") . " AS TURNO,
    " . ($col_zona ? "`$col_zona`" : "'N/D'") . " AS ZONA,
    " . ($col_nivel ? "`$col_nivel`" : "'N/D'") . " AS NIVEL,
    " . ($col_subnivel ? "`$col_subnivel`" : "'N/D'") . " AS SUBNIVEL,
    " . ($col_tipo ? "`$col_tipo`" : "NULL") . " AS TIPO,
    " . ($col_modalidad ? "`$col_modalidad`" : "NULL") . " AS MODALIDAD,
    " . ($col_carrera ? "`$col_carrera`" : "NULL") . " AS CARRERA,
    `$col_alumnos` AS ALUMNOS,
    `$col_docentes` AS DOCENTES,
    `$col_grupos` AS GRUPOS,
    `$col_escuelas` AS ESCUELAS,
    " . ($col_ambito ? "`$col_ambito`" : "'N/D'") . " AS AMBITO,
    `$col_lat` AS LATITUD,
    `$col_lng` AS LONGITUD
 FROM $tabla_principal
 WHERE $condiciones";
$res = $cn->query($sql);
if($res) {
    while($row = $res->fetch_assoc()) {
        $pivotSourceData[] = [
            'Nivel' => $row['NIVEL'] ?? 'N/D',
            'SubNivel' => $row['SUBNIVEL'] ?? 'N/D',
            'Tipo' => $row['TIPO'] ?? null,
            'Modalidad' => $row['MODALIDAD'] ?? null,
            'Carrera' => $row['CARRERA'] ?? null,
            'CV_CCT' => trim($row['CV_CCT'] ?? ''),
            'NOMBRECT' => $row['NOMBRECT'] ?? 'N/D',
            'Control' => $row['CONTROL'] ?? 'N/D',
            'Subcontrol' => $row['SUBCONTROL'] ?? 'N/D',
            'Municipio' => $row['C_NOM_MUN'] ?? 'N/D',
            'Localidad' => $row['C_NOM_LOC'] ?? 'N/D',
            'Turno' => $row['TURNO'] ?? 'N/D',
            'Ambito' => $row['AMBITO'] ?? 'N/D',
            'ZonaEscolar' => $row['ZONA'] ?? 'N/D',
            'Alumnos' => (float)($row['ALUMNOS'] ?? 0),
            'Docentes' => (float)($row['DOCENTES'] ?? 0),
            'Grupos' => (float)($row['GRUPOS'] ?? 0),
            'Escuelas' => (float)($row['ESCUELAS'] ?? 0)
        ];
    }
}

// OPTIMIZACIÓN: una sola query para obtener TODOS los datos de las 5 cascadas
// en lugar de 5 queries separadas (ahorra 4 round-trips a Hostinger)
$cascada_mun_loc = [];
$cascada_ctrl_sub = [];
$cascada_tipo_nivel = [];
$cascada_tipo_nivel_sub = [];
$cascada_nivel_sub = [];

$res_casc = $cn->query("
    SELECT 1 AS src, `$col_mun` AS a, `$col_loc` AS b, NULL AS c
      FROM $tabla_principal
     WHERE `$col_mun` IS NOT NULL AND `$col_mun` != '' AND `$col_loc` IS NOT NULL AND `$col_loc` != ''
    UNION
    SELECT 2, `$col_control`, `$col_subcontrol`, NULL
      FROM $tabla_principal
     WHERE `$col_control` IS NOT NULL AND `$col_control` != '' AND `$col_subcontrol` IS NOT NULL AND `$col_subcontrol` != ''
    UNION
    SELECT 3, `$col_tipo`, `$col_nivel`, NULL
      FROM $tabla_principal
     WHERE `$col_tipo` IS NOT NULL AND `$col_tipo` != '' AND `$col_nivel` IS NOT NULL AND `$col_nivel` != ''
    UNION
    SELECT 4, `$col_tipo`, `$col_nivel`, `$col_subnivel`
      FROM $tabla_principal
     WHERE `$col_tipo` IS NOT NULL AND `$col_tipo` != '' AND `$col_nivel` IS NOT NULL AND `$col_nivel` != '' AND `$col_subnivel` IS NOT NULL AND `$col_subnivel` != ''
    UNION
    SELECT 5, `$col_nivel`, `$col_subnivel`, NULL
      FROM $tabla_principal
     WHERE `$col_nivel` IS NOT NULL AND `$col_nivel` != '' AND `$col_subnivel` IS NOT NULL AND `$col_subnivel` != ''
");

if($res_casc) {
    while($r = $res_casc->fetch_row()) {
        $src = (int)$r[0];
        $a = $r[1]; $b = $r[2]; $c = $r[3];
        if($src === 1) {
            if(!isset($cascada_mun_loc[$a])) $cascada_mun_loc[$a] = [];
            $cascada_mun_loc[$a][$b] = true;
        } elseif($src === 2) {
            if(!isset($cascada_ctrl_sub[$a])) $cascada_ctrl_sub[$a] = [];
            $cascada_ctrl_sub[$a][$b] = true;
        } elseif($src === 3) {
            if(!isset($cascada_tipo_nivel[$a])) $cascada_tipo_nivel[$a] = [];
            $cascada_tipo_nivel[$a][$b] = true;
        } elseif($src === 4) {
            if(!isset($cascada_tipo_nivel_sub[$a])) $cascada_tipo_nivel_sub[$a] = [];
            if(!isset($cascada_tipo_nivel_sub[$a][$b])) $cascada_tipo_nivel_sub[$a][$b] = [];
            if($c !== '' && $c !== null) $cascada_tipo_nivel_sub[$a][$b][$c] = true;
        } elseif($src === 5) {
            if(!isset($cascada_nivel_sub[$a])) $cascada_nivel_sub[$a] = [];
            $cascada_nivel_sub[$a][$b] = true;
        }
    }
    if($res_casc instanceof mysqli_result) $res_casc->free();
}

// Convertir assoc arrays a sorted index arrays (igual que antes)
foreach($cascada_mun_loc as $m => $arr) {
    $cascada_mun_loc[$m] = array_values(array_keys($arr));
    sort($cascada_mun_loc[$m]);
}
foreach($cascada_ctrl_sub as $c => $arr) {
    $cascada_ctrl_sub[$c] = array_values(array_keys($arr));
    sort($cascada_ctrl_sub[$c]);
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
foreach($cascada_nivel_sub as $n => $arr) {
    $cascada_nivel_sub[$n] = array_values(array_keys($arr));
    sort($cascada_nivel_sub[$n]);
}

$js_cascada_mun_loc = json_encode($cascada_mun_loc);
$js_cascada_ctrl_sub = json_encode($cascada_ctrl_sub);
$js_cascada_tipo_nivel = json_encode($cascada_tipo_nivel);
$js_cascada_tipo_nivel_sub = json_encode($cascada_tipo_nivel_sub);
$js_cascada_nivel_sub = json_encode($cascada_nivel_sub);

$data_for_map = [];
if($nivel_detalle_sel === 'TODOS' && $subnivel_detalle_sel === 'TODOS') {
    $data_for_map = $pivotSourceData;
} else {
    foreach($pivotSourceData as $r) {
        $nivelMatch = ($nivel_detalle_sel === 'TODOS' || $r['Nivel'] === $nivel_detalle_sel);
        $subnivelMatch = ($subnivel_detalle_sel === 'TODOS' || $r['SubNivel'] === $subnivel_detalle_sel);
        if($nivelMatch && $subnivelMatch) $data_for_map[] = $r;
    }
}

// OPTIMIZACIÓN: construir mapa de coordenadas en UNA sola query en lugar de N+1
$coord_map = [];
$res_all_coords = $cn->query("SELECT `$col_cct` AS CV_CCT, MAX(`$col_lat`) AS LATITUD, MAX(`$col_lng`) AS LONGITUD FROM $tabla_principal WHERE `$col_lat` IS NOT NULL AND `$col_lat` != 0 AND `$col_lng` IS NOT NULL AND `$col_lng` != 0 AND `$col_cct` IS NOT NULL AND `$col_cct` != '' GROUP BY `$col_cct`");
if($res_all_coords) {
    while($cr = $res_all_coords->fetch_assoc()) {
        $coord_map[$cr['CV_CCT']] = ['lat' => (float)$cr['LATITUD'], 'lng' => (float)$cr['LONGITUD']];
    }
    if($res_all_coords instanceof mysqli_result) $res_all_coords->free();
}

$map_markers_data = [];
foreach($data_for_map as $r) {
    $cct = $r['CV_CCT'];
    if(empty($cct)) continue;

    if(!isset($map_markers_data[$cct])) {
        if(!isset($coord_map[$cct])) continue;
        $lat = $coord_map[$cct]['lat'];
        $lng = $coord_map[$cct]['lng'];

        $map_markers_data[$cct] = [
            'cct' => $cct,
            'nombre' => $r['NOMBRECT'],
            'municipio' => $r['Municipio'],
            'localidad' => $r['Localidad'],
            'control' => $r['Control'],
            'subcontrol' => $r['Subcontrol'],
            'lat' => $lat,
            'lng' => $lng,
            'nivel_principal' => $r['Nivel'],
            'zona_escolar' => $r['ZonaEscolar'],
            'sum_alumnos' => 0,
            'sum_docentes' => 0,
            'sum_grupos' => 0,
            'sum_escuelas' => 0,
            'detalles' => [],
            'detalles_keys' => []
        ];
    }
    $map_markers_data[$cct]['sum_alumnos'] += $r['Alumnos'];
    $map_markers_data[$cct]['sum_docentes'] += $r['Docentes'];
    $map_markers_data[$cct]['sum_grupos'] += $r['Grupos'];
    $map_markers_data[$cct]['sum_escuelas'] += $r['Escuelas'];
    $det_key = ($r['Nivel']??'').'||'.($r['SubNivel']??'').'||'.($r['Carrera']??'').'||'.($r['Turno']??'');
    if(!in_array($det_key, $map_markers_data[$cct]['detalles_keys'], true)) {
        $map_markers_data[$cct]['detalles_keys'][] = $det_key;
        $map_markers_data[$cct]['detalles'][] = [
            'nivel' => $r['Nivel'],
            'subnivel' => $r['SubNivel'],
            'carrera' => $r['Carrera'],
            'turno' => $r['Turno'],
            'alumnos' => $r['Alumnos'],
            'docentes' => $r['Docentes'],
            'grupos' => $r['Grupos']
        ];
    }
}
$map_markers_data = array_values($map_markers_data);

// =================================================================
// Tabla de Estadísticas (copiada del estatal.php)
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

$col_alumnos = 'MATRICULA';
$col_docentes = 'DOCENTES';
$col_grupos = 'GRUPOS';
$col_escuelas = 'ESCUELAS_INI';

// Si el usuario filtra por subnivel o nivel, agregar esos filtros
// (si no, usar condisiones_tabla que NO los tiene)
$condiciones_para_tabla = $condiciones_tabla;
if($subnivel_detalle_sel !== 'TODOS' && $col_subnivel) {
    $condiciones_para_tabla .= $subnivelCond;
}
if($nivel_detalle_sel !== 'TODOS' && $col_nivel) {
    $condiciones_para_tabla .= $nivelCond;
}

// Para el dashboard, también usar la condicion con subnivel/nivel si está filtrado
$condiciones_dashboard = $condiciones_para_tabla;

$sql_reporte = "SELECT
    TIPO,
    NIVEL,
    SUBNIVEL,
    SUM(ALUMNOS) AS ALUMNOS,
    SUM(DOCENTES) AS DOCENTES,
    SUM(GRUPOS) AS GRUPOS,
    SUM(ESCUELAS) AS ESCUELAS
FROM (
    SELECT
        IFNULL(`$col_tipo`, 'N/D') AS TIPO,
        IFNULL(`$col_nivel`, 'N/D') AS NIVEL,
        IFNULL(`$col_subnivel`, 'N/D') AS SUBNIVEL,
        `$col_cct` AS CCT,
        SUM(CAST(`$col_alumnos` AS DECIMAL(10,2))) AS ALUMNOS,
        SUM(CAST(`$col_docentes` AS DECIMAL(10,2))) AS DOCENTES,
        SUM(CAST(`$col_grupos` AS DECIMAL(10,2))) AS GRUPOS,
        SUM(CAST(`$col_escuelas` AS DECIMAL(10,2))) AS ESCUELAS
    FROM $tabla_principal
    WHERE $condiciones_para_tabla
    GROUP BY `$col_tipo`, `$col_nivel`, `$col_subnivel`, `$col_cct`
) AS consolidado
GROUP BY TIPO, NIVEL, SUBNIVEL
ORDER BY TIPO, NIVEL, SUBNIVEL";
$res_reporte = $cn->query($sql_reporte);

$res_reporte = $cn->query($sql_reporte);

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

        $tipo_key = $tipo_raw;
        $nivel_key = $nivel_raw;

        $tipo_label = capitalizar($tipo_raw);
        $nivel_label = capitalizar($nivel_raw);
        $subnivel_label = capitalizar($subnivel_raw);

        if(!isset($estructura[$tipo_key])) {
            $estructura[$tipo_key] = [
                'label' => $tipo_label,
                'sum' => ['alumnos'=>0, 'docentes'=>0, 'grupos'=>0, 'escuelas'=>0],
                'niveles' => []
            ];
        }

        if(!isset($estructura[$tipo_key]['niveles'][$nivel_key])) {
            $estructura[$tipo_key]['niveles'][$nivel_key] = [
                'label' => $nivel_label,
                'sum' => ['alumnos'=>0, 'docentes'=>0, 'grupos'=>0, 'escuelas'=>0],
                'subniveles' => []
            ];
        }

        $n = &$estructura[$tipo_key]['niveles'][$nivel_key];
        $n['sum']['alumnos'] += $al;
        $n['sum']['docentes'] += $doc;
        $n['sum']['grupos'] += $gpo;
        $n['sum']['escuelas'] += $esc;
        unset($n);

        $t = &$estructura[$tipo_key];
        $t['sum']['alumnos'] += $al;
        $t['sum']['docentes'] += $doc;
        $t['sum']['grupos'] += $gpo;
        $t['sum']['escuelas'] += $esc;
        unset($t);

        $total_general['alumnos'] += $al;
        $total_general['docentes'] += $doc;
        $total_general['grupos'] += $gpo;
        $total_general['escuelas'] += $esc;

        $estructura[$tipo_key]['niveles'][$nivel_key]['subniveles'][] = [
            'key' => $subnivel_raw,
            'nombre' => $subnivel_label,
            'alumnos' => $al,
            'docentes' => $doc,
            'grupos' => $gpo,
            'escuelas' => $esc
        ];
    }
}

// =====================================================
// DATOS DEL DASHBOARD
// =====================================================
$dashboard_top_municipios = [];
$dashboard_distribucion_tipo = [];

$sql_dash_mun = "SELECT MUNICIPIO,
    SUM(ALUMNOS) AS ALUMNOS,
    SUM(DOCENTES) AS DOCENTES,
    SUM(GRUPOS) AS GRUPOS,
    SUM(ESCUELAS) AS ESCUELAS
FROM (
    SELECT IFNULL(`$col_mun`, 'N/D') AS MUNICIPIO,
        `$col_cct` AS CCT,
        SUM(CAST(`$col_alumnos` AS DECIMAL(10,2))) AS ALUMNOS,
        SUM(CAST(`$col_docentes` AS DECIMAL(10,2))) AS DOCENTES,
        SUM(CAST(`$col_grupos` AS DECIMAL(10,2))) AS GRUPOS,
        SUM(CAST(`$col_escuelas` AS DECIMAL(10,2))) AS ESCUELAS
    FROM $tabla_principal
    WHERE $condiciones_dashboard AND IFNULL(`$col_mun`, '') != ''
    GROUP BY `$col_mun`, `$col_cct`
) AS consolidado
GROUP BY MUNICIPIO
ORDER BY ALUMNOS DESC
LIMIT 5";
$res_dash_mun = $cn->query($sql_dash_mun);
if($res_dash_mun) {
    while($r = $res_dash_mun->fetch_assoc()) {
        $dashboard_top_municipios[] = [
            'municipio' => $r['MUNICIPIO'],
            'alumnos' => (float)$r['ALUMNOS'],
            'docentes' => (float)$r['DOCENTES'],
            'grupos' => (float)$r['GRUPOS'],
            'escuelas' => (float)$r['ESCUELAS']
        ];
    }
}

$sql_dash_tipo = "SELECT TIPO,
    SUM(ALUMNOS) AS ALUMNOS
FROM (
    SELECT IFNULL(`$col_tipo`, 'N/D') AS TIPO,
        `$col_cct` AS CCT,
        SUM(CAST(`$col_alumnos` AS DECIMAL(10,2))) AS ALUMNOS
    FROM $tabla_principal
    WHERE $condiciones_dashboard AND IFNULL(`$col_tipo`, '') != ''
    GROUP BY `$col_tipo`, `$col_cct`
) AS consolidado
GROUP BY TIPO
ORDER BY ALUMNOS DESC";
$res_dash_tipo = $cn->query($sql_dash_tipo);
if($res_dash_tipo) {
    while($r = $res_dash_tipo->fetch_assoc()) {
        $dashboard_distribucion_tipo[] = [
            'tipo' => $r['TIPO'],
            'alumnos' => (float)$r['ALUMNOS']
        ];
    }
}

function crearEnlace_res($valor, $tipo_dato, $nivel = '', $subnivel = '', $tipo_padre = '') {
    if ($valor <= 0) return '<span class="num-na">—</span>';
    // Si se hace click en una fila especifica, sobrescribir SOLO lo que el usuario clickeó
    // y MANTENER los filtros del menu principal que NO estan relacionados con el click
    $nivel_detalle_final = $GLOBALS['nivel_detalle_sel'];
    $subnivel_detalle_final = $GLOBALS['subnivel_detalle_sel'];
    if($nivel !== '' && $nivel !== 'TODOS') {
        // Click en fila de NIVEL: usar ese nivel (pero mantener subnivel_detalle del menu)
        $nivel_detalle_final = $nivel;
    }
    if($subnivel !== '' && $subnivel !== 'TODOS') {
        // Click en fila de SUBNIVEL: usar ese subnivel (y su nivel)
        $nivel_detalle_final = $nivel;
        $subnivel_detalle_final = $subnivel;
    }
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
        'nivel_detalle' => $nivel_detalle_final,
        'subnivel_detalle' => $subnivel_detalle_final,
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
<title>Resumen Estadístico - Sistema Estadístico 911</title>
<link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/smoothness/jquery-ui.css">
<script src="https://code.jquery.com/jquery-3.7.0.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.js"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" />
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" />
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" />
<script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<style>
.marker-cluster-small { background-color: rgba(181, 226, 140, 0.6); }
.marker-cluster-small div { background-color: rgba(110, 204, 57, 0.6); }
.marker-cluster-medium { background-color: rgba(241, 211, 87, 0.6); }
.marker-cluster-medium div { background-color: rgba(240, 194, 12, 0.6); }
.marker-cluster-large { background-color: rgba(253, 156, 115, 0.6); }
.marker-cluster-large div { background-color: rgba(241, 128, 23, 0.6); }
.marker-cluster { font-size: 14px; color: white; font-weight: bold; }
.leaflet-marker-icon { font-size: 12px; }

.leaflet-control-layers {
    background: #fff;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.2);
    border: none !important;
    padding: 0 !important;
    overflow: hidden;
}
.leaflet-control-layers-expanded {
    padding: 8px 12px !important;
    min-width: 140px;
}
.leaflet-control-layers-list {
    font-family: "Open Sans", Arial, sans-serif;
    font-size: 13px;
    font-weight: 600;
    color: #333;
}
.leaflet-control-layers-list label {
    display: flex !important;
    align-items: center;
    gap: 6px;
    padding: 4px 0;
    cursor: pointer;
    transition: color 0.2s;
}
.leaflet-control-layers-list label:hover {
    color: var(--azul);
}
.leaflet-control-layers-separator {
    border-top: 1px solid #eee;
    margin: 4px 0;
}
.leaflet-popup-content-wrapper,
.leaflet-popup-scrolled { overflow-x: hidden !important; }
.leaflet-popup-content{margin:0 !important;padding:0 !important;width:auto !important}
.leaflet-popup-content-wrapper{padding:0 !important;border-radius:8px !important}
@media (max-width: 768px) {
    .leaflet-popup-content-wrapper{padding:0 !important;border-radius:8px !important;max-width:100% !important}
    .leaflet-popup-content{margin:0 !important;padding:0 !important;width:100% !important;max-width:100% !important}
}
@media (max-width: 768px) {
    .popup-content{width:calc(100vw - 24px) !important;min-width:0 !important;max-width:100% !important;padding:6px 8px !important;box-sizing:border-box !important}
    .popup-content .popup-info-row{column-gap:8px !important;row-gap:2px !important}
    .popup-content .popup-info-row .gmaps-btn .gmaps-btn-img{width:28px;height:28px}
    .popup-content .popup-title{font-size:10px}
    .popup-content .cct-badge-new{font-size:11px;padding:3px 7px}
    .popup-content .total-card{font-size:11px}
    .popup-content .total-card .num{font-size:16px}
    .popup-content .total-card .lbl{font-size:8px}
    .popup-content .totals{width:100% !important;display:grid !important;grid-template-columns:repeat(4, 1fr) !important;gap:2px !important}
    .popup-content table.detalles{width:100% !important;font-size:9px;margin:0 !important;display:table !important;table-layout:fixed !important}
    .popup-content table.detalles th{font-size:8px;padding:3px 3px}
    .popup-content table.detalles td{padding:4px 3px}
    .popup-content table.detalles th:nth-child(1){width:20% !important}
    .popup-content table.detalles th:nth-child(2){width:26% !important}
    .popup-content table.detalles th:nth-child(3){width:18% !important}
    .popup-content table.detalles th:nth-child(4),
    .popup-content table.detalles th:nth-child(5),
    .popup-content table.detalles th:nth-child(6){width:12% !important;text-align:right}
    .popup-content table.detalles.con-carrera th:nth-child(1){width:18% !important}
    .popup-content table.detalles.con-carrera th:nth-child(2){width:24% !important}
    .popup-content table.detalles.con-carrera th:nth-child(3){width:18% !important}
    .popup-content table.detalles.con-carrera th:nth-child(4){width:10% !important}
    .popup-content table.detalles.con-carrera th:nth-child(5),
    .popup-content table.detalles.con-carrera th:nth-child(6),
    .popup-content table.detalles.con-carrera th:nth-child(7){width:10% !important;text-align:right}
}
.popup-mobile{padding:4px 5px !important;font-size:10px}
.popup-mobile .popup-header{padding:0 0 4px 0;margin:0 0 5px 0;gap:5px}
.popup-mobile .cct-badge-new{font-size:9px;padding:2px 5px;border-radius:3px}
.popup-mobile .popup-title{font-size:10.5px;line-height:1.15}
.popup-mobile-info{background:#f8f9fa;border:1px solid #e0e0e0;border-radius:3px;padding:3px 6px;margin-bottom:5px}
.popup-mobile-info .pmi-row{display:flex;justify-content:space-between;align-items:baseline;gap:6px;font-size:9.5px;line-height:1.35;padding:0}
.popup-mobile-info .pmi-row .lbl{color:#666;font-weight:600;flex-shrink:0}
.popup-mobile-info .pmi-row .val{color:#222;text-align:right;word-break:break-word}
.popup-mobile-totals{display:grid;grid-template-columns:repeat(4, 1fr);gap:2px;margin-bottom:5px}
.popup-mobile-totals .pmt-cell{background:#f8f9fa;border:1px solid #e0e0e0;border-radius:2px;padding:3px 1px;text-align:center}
.popup-mobile-totals .pmt-cell .num{font-size:11px;font-weight:700;color:#611232;line-height:1.05}
.popup-mobile-totals .pmt-cell .lbl{font-size:7px;color:#777;text-transform:uppercase;margin-top:1px;letter-spacing:0.1px}
.popup-mobile-detail{background:#fff;border:1px solid #e0e0e0;border-radius:3px;padding:3px 6px;margin-bottom:3px}
.popup-mobile-detail .pmd-head{font-size:9.5px;font-weight:700;color:#611232;text-transform:uppercase;letter-spacing:0.1px;margin-bottom:1px;line-height:1.2}
.popup-mobile-detail .pmd-sub{font-size:8.5px;color:#555;line-height:1.3}
.popup-mobile-detail .pmd-nums{display:flex;gap:8px;margin-top:2px;padding-top:2px;border-top:1px solid #f0f0f0;font-size:8.5px}
.popup-mobile-detail .pmd-nums b{color:#611232;font-family:monospace;font-size:9px}
.popup-mobile-footer{display:flex;align-items:center;gap:8px;margin-top:5px;padding-top:4px;border-top:1px solid #f0f0f0}
.popup-mobile-footer .gmaps-btn{margin-left:0 !important;width:28px;height:28px;display:inline-flex;align-items:center;justify-content:center;background:transparent;padding:0}
.popup-mobile-footer .gmaps-btn .gmaps-btn-img{width:24px;height:24px;display:block}
.popup-mobile-footer .coord{margin:0;flex:1;font-size:8.5px;text-align:right}
.popup-mobile-footer .coord{margin:0;flex:1;font-size:10px;text-align:right}
.leaflet-popup-content-wrapper, .leaflet-popup-content{-webkit-tap-highlight-color:transparent;touch-action:manipulation}
@media (max-width: 768px), (pointer: coarse) and (max-width: 1199px) {
    #map .se911-mobile-school-popup .leaflet-popup-content-wrapper,
    #map .se911-mobile-school-popup .leaflet-popup-content {
        touch-action: pan-y !important;
        -webkit-overflow-scrolling: touch !important;
        overscroll-behavior: contain !important;
    }
    #map .se911-mobile-school-popup .leaflet-popup-content {
        overscroll-behavior: contain !important;
    }
}
@media (max-width: 768px), (pointer: coarse) and (max-width: 1199px) {
    #map .se911-mobile-school-popup { max-width: calc(100vw - 24px) !important; width: calc(100vw - 24px) !important; min-width: 0 !important; }
    #map .se911-mobile-school-popup .leaflet-popup-content-wrapper {
        width: calc(100vw - 24px) !important;
        max-width: calc(100vw - 24px) !important;
        min-width: 0 !important;
        max-height: 65dvh !important;
        overflow: hidden !important;
        box-sizing: border-box !important;
        border-radius: 14px !important;
    }
    #map .se911-mobile-school-popup .leaflet-popup-content {
        width: calc(100vw - 24px) !important;
        max-width: calc(100vw - 24px) !important;
        min-width: 0 !important;
        max-height: 65dvh !important;
        overflow-y: auto !important;
        overflow-x: hidden !important;
        margin: 0 !important;
        padding: 0 !important;
        box-sizing: border-box !important;
        -webkit-overflow-scrolling: touch;
    }
    #map .se911-mobile-school-popup .leaflet-popup-tip-container { display: none !important; }
    #map .se911-mobile-school-popup .popup-content,
    #map .se911-mobile-school-popup .popup-content * { box-sizing: border-box !important; }
    #map .se911-mobile-school-popup .popup-content {
        width: calc(100vw - 24px) !important;
        max-width: calc(100vw - 24px) !important;
        min-width: 0 !important;
        padding: 6px 8px !important;
    }
    #map .se911-mobile-school-popup .popup-mobile,
    #map .se911-mobile-school-popup .popup-mobile * { box-sizing: border-box !important; }
    #map .se911-mobile-school-popup .popup-mobile {
        width: 100% !important;
        max-width: 100% !important;
        overflow-x: hidden !important;
    }
    #map .leaflet-popup-pane { z-index: 1200 !important; }
    #map .leaflet-control-container { z-index: 900; }
}
.popup-mobile-close {
    border: 0;
    background: transparent;
    color: #6b0d32;
    font-size: 22px;
    font-weight: 700;
    line-height: 1;
    cursor: pointer;
    padding: 0 6px;
    margin-left: auto;
    flex-shrink: 0;
}
.popup-mobile-close:hover { color: #000; }

.btn-exp{border:none;border-radius:6px;padding:8px 14px;font-size:10px;font-weight:600;cursor:pointer;color:#fff;display:inline-flex;align-items:center;gap:6px;transition:opacity 0.15s, transform 0.1s;box-shadow:0 1px 3px rgba(0,0,0,0.12);}
.btn-exp:hover{opacity:0.9;transform:translateY(-1px);}
.btn-exp:active{transform:translateY(0);}
.btn-copy{background:#6c757d;}
.btn-excel{background:#28a745;}
.btn-img{background:#007bff;}
.btn-pdf{background:#dc3545;}
.btn-print{background:#17a2b8;}
.export-toolbar{display:flex;gap:6px;flex-wrap:wrap;align-items:center;}
.notas-pie{width:100%;max-width:760px;margin:10px auto;padding:10px 14px;background:#fff8e1;border-left:3px solid #ff9800;border-radius:4px;font-size:0.75rem;color:#5d4037;line-height:1.6;}
.footer-bar{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;margin-top:10px;flex-wrap:wrap;}
.footer-bar .notas-pie{flex:1;min-width:280px;margin-top:0;}
</style>
<style>
:root{--negro:#000;--blanco:#fff;--gris-claro:#f4f4f4;--guinda:#611232;--guinda-hover:#8f1f2c;}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:"Open Sans",Arial,sans-serif;background:var(--blanco);color:var(--negro);line-height:1.5;padding:20px}
.container{width:98%;max-width:1600px;margin:0 auto}

.summary-cards{display:grid;grid-template-columns:repeat(4, 1fr);gap:10px;margin-bottom:14px;}
.summary-card{background:#fff;border-radius:8px;padding:14px 16px;border:1px solid #e0e0e0;box-shadow:0 1px 3px rgba(0,0,0,0.04);display:flex;align-items:center;gap:12px;}
.summary-card .ico{width:38px;height:38px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;}
.summary-card .ico.alumnos{background:#fff0f3;color:#611232;}
.summary-card .ico.docentes{background:#e8f5e9;color:#2e7d32;}
.summary-card .ico.grupos{background:#e3f2fd;color:#1565c0;}
.summary-card .ico.escuelas{background:#fff3e0;color:#ef6c00;}
.summary-card .lbl{font-size:0.7rem;color:#666;text-transform:uppercase;letter-spacing:0.4px;font-weight:600;}
.summary-card .val{font-size:1.4rem;font-weight:700;color:#333;line-height:1.1;margin-top:2px;}
select,input[type="text"]{padding:6px 10px;border:1px solid var(--negro);border-radius:4px;background:var(--blanco);font-size:14px;margin-left:5px}
.filtros-container{display:grid;grid-template-columns:repeat(6, 1fr);gap:10px 14px;margin-bottom:20px;align-items:end;padding:16px;background-color:#f8f9fa;border-radius:8px;border:1px solid #e0e0e0;box-shadow:0 1px 3px rgba(0,0,0,0.05)}
.filtros-container .field{display:flex;flex-direction:column;gap:2px}
.filtros-container .field label{font-weight:600;font-size:0.8em;color:#555;white-space:nowrap}
.filtros-container .field select, .filtros-container .field input{padding:6px 10px;border:1px solid #ced4da;border-radius:4px;background:var(--blanco);font-size:10px;width:100%;transition:border-color 0.2s;box-sizing:border-box;margin:0}
.filtros-container .field select:focus, .filtros-container .field input:focus{outline:none;border-color:var(--guinda);box-shadow:0 0 0 2px rgba(97,18,50,0.15)}
.filtros-container .btn-filtros{display:flex;gap:8px;align-items:center;justify-content:center;grid-column:3 / span 2;align-self:end;padding-top:0;padding-bottom:0}
.filtros-container button{font-size:10px;font-weight:600;color:white;border:none;border-radius:4px;cursor:pointer;padding:7px 14px;transition:background-color 0.2s;height:32px}
.filtros-container button#btnAplicar{background-color:var(--guinda)}
.filtros-container button#btnAplicar:hover{background-color:var(--guinda-hover)}
.filtros-container button#btnLimpiar{background-color:#6c757d}
.filtros-container button#btnLimpiar:hover{background-color:#5a6268}
#map{height:500px;width:100%;border:1px solid #e0e0e0;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.08)}
.map-wrapper{position:relative;width:100%}
.map-wrapper:fullscreen{background:#fff;padding:0;margin:0;width:100vw;height:100vh}
.map-wrapper:fullscreen #map{height:100vh !important;width:100vw !important;border-radius:0;border:none}
.map-fullscreen-btn{position:absolute;bottom:14px;right:14px;z-index:1000;width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;background:#fff;border:1px solid #ccc;border-radius:4px;cursor:pointer;color:#333;box-shadow:0 1px 4px rgba(0,0,0,0.2);transition:background 0.15s,color 0.15s}
.map-fullscreen-btn:hover{background:#f5f5f5;color:#611232}
.map-fullscreen-btn .icon-exit{display:none}
.map-fullscreen-btn.is-fullscreen .icon-enter{display:none}
.map-fullscreen-btn.is-fullscreen .icon-exit{display:inline-block}
.rotate-popup{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(0,0,0,0.55);opacity:0;pointer-events:none;transition:opacity 0.3s;font-family:"Open Sans",Arial,sans-serif;backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px)}
.rotate-popup.show{opacity:1;pointer-events:auto}
.rotate-popup-inner{background:linear-gradient(135deg,#611232 0%,#8f1f2c 100%);color:#fff;padding:28px 26px;border-radius:14px;box-shadow:0 12px 40px rgba(0,0,0,0.5);max-width:360px;width:100%;text-align:center;transform:scale(0.7);transition:transform 0.35s cubic-bezier(0.34,1.56,0.64,1)}
.rotate-popup.show .rotate-popup-inner{transform:scale(1)}
.rotate-icon-wrap{display:flex;justify-content:center;align-items:center;width:96px;height:96px;margin:0 auto 18px auto;background:rgba(255,255,255,0.15);border-radius:50%;border:2px solid rgba(255,255,255,0.3)}
.rotate-icon-wrap svg{color:#fff;animation:rotate-phone-anim 1.8s ease-in-out infinite;transform-origin:center}
.rotate-popup-title{font-size:20px;font-weight:700;margin-bottom:10px;letter-spacing:0.3px}
.rotate-popup-text{font-size:14.5px;line-height:1.5;color:rgba(255,255,255,0.95)}
.rotate-popup-text b{color:#ffd54f;font-weight:700;font-size:15.5px}
@keyframes rotate-phone-anim{
    0%{transform:rotate(0deg)}
    25%{transform:rotate(90deg)}
    65%{transform:rotate(90deg)}
    85%{transform:rotate(0deg)}
    100%{transform:rotate(0deg)}
}
h2{font-size:1.15rem;color:#333;margin:0 0 12px 0;font-weight:600}

.popup-content{font-family:"Open Sans",Arial,sans-serif;font-size:10px;line-height:1.3;color:#333;width:600px !important;min-width:600px !important;max-width:600px !important;padding:8px 12px;overflow-y:auto;overflow-x:hidden;box-sizing:border-box}
.popup-content .popup-header{display:flex;align-items:center;gap:8px;padding:0 0 5px 0;margin:0 0 5px 0;border-bottom:1.5px solid #611232;line-height:1.2}
.popup-content .popup-title{flex:1;min-width:0;font-size:14px;font-weight:700;color:#611232;text-transform:uppercase;letter-spacing:0.3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;cursor:help}
.popup-content .cct-badge-new{background:#611232;color:white;padding:4px 9px;border-radius:4px;font-family:monospace;font-size:10px;font-weight:700;letter-spacing:0.5px;white-space:nowrap;flex-shrink:0}
.popup-content .popup-info-row{display:grid;grid-template-columns:1fr 1.3fr auto;column-gap:16px;row-gap:2px;align-items:center;margin-bottom:7px;overflow:hidden}
.popup-content .popup-info-row .info-line{font-size:10px;color:#444;margin:0;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;min-width:0}
.popup-content .popup-info-row .info-line .lbl{color:#666;font-weight:600;margin-right:2px}
.popup-content .popup-info-row .gmaps-btn{grid-row:1 / span 2;grid-column:3;display:inline-flex;align-items:center;justify-content:center;background:transparent;padding:0;text-decoration:none;width:auto;height:auto;flex-shrink:0}
.popup-content .popup-info-row .gmaps-btn .gmaps-btn-img{width:30px;height:30px;display:block;pointer-events:none}
.popup-content .popup-info-row .gmaps-btn:hover{background:transparent;text-decoration:none}
.popup-content .popup-info-row .gmaps-btn:visited{color:inherit}
.popup-content .totals{display:grid;grid-template-columns:repeat(4, 1fr);gap:6px;margin-bottom:7px}
.popup-content .total-card{background:#f8f9fa;border:1px solid #e0e0e0;border-radius:4px;padding:6px 4px;text-align:center}
.popup-content .total-card .num{font-size:20px;font-weight:700;color:#611232;line-height:1.1}
.popup-content .total-card .lbl{font-size:10px;color:#777;text-transform:uppercase;margin-top:1px;letter-spacing:0.3px}
.popup-content table.detalles{width:100% !important;font-size:10px;border-collapse:collapse;margin:0 0 4px 0;table-layout:fixed !important;word-wrap:break-word;word-break:break-word;overflow:hidden;box-sizing:border-box}
.popup-content .coord{width:100%;box-sizing:border-box}
.popup-content table.detalles th{background:#f0f0f0;padding:4px 5px;text-align:left;font-weight:600;border-bottom:1px solid #ddd;font-size:9px;color:#555;overflow:hidden;white-space:normal;line-height:1.2}
.popup-content table.detalles th:nth-child(1){width:18%}
.popup-content table.detalles th:nth-child(2){width:24%}
.popup-content table.detalles th:nth-child(3){width:18%}
.popup-content table.detalles th:nth-child(4),
.popup-content table.detalles th:nth-child(5),
.popup-content table.detalles th:nth-child(6){width:13.33%;text-align:right}
.popup-content table.detalles td{padding:4px 5px;border-bottom:1px solid #f0f0f0;overflow:hidden;white-space:normal;word-wrap:break-word;word-break:break-word;line-height:1.3;vertical-align:top}
.popup-content table.detalles td:nth-child(4),
.popup-content table.detalles td:nth-child(5),
.popup-content table.detalles td:nth-child(6){text-align:right;font-family:monospace}
.popup-content table.detalles tr:last-child td{border-bottom:none}
.popup-content table.detalles.con-carrera th:nth-child(1){width:18%}
.popup-content table.detalles.con-carrera th:nth-child(2){width:26%}
.popup-content table.detalles.con-carrera th:nth-child(3){width:18%}
.popup-content table.detalles.con-carrera th:nth-child(4){width:8%}
.popup-content table.detalles.con-carrera th:nth-child(5),
.popup-content table.detalles.con-carrera th:nth-child(6),
.popup-content table.detalles.con-carrera th:nth-child(7){width:10%;text-align:right}
.popup-content .coord{font-family:monospace;font-size:10px;color:#999;margin-top:4px;text-align:center;letter-spacing:0.5px}

.custom-marker{transition:transform 0.18s ease-out;transform-origin:bottom center;filter:drop-shadow(0 2px 3px rgba(0,0,0,0.25))}
.custom-marker:hover{transform:scale(1.18) translateY(-3px);z-index:1000;filter:drop-shadow(0 4px 6px rgba(0,0,0,0.3))}

.cluster-marker{filter:drop-shadow(0 3px 5px rgba(0,0,0,0.3))}
.cluster-marker:hover{filter:drop-shadow(0 5px 8px rgba(0,0,0,0.4))}

.cct-tooltip{background:#fff;border:1px solid #611232;border-radius:6px;box-shadow:0 4px 12px rgba(0,0,0,0.3);padding:4px 8px}
.cct-tooltip:before{border-top-color:#611232}
.cluster-tooltip{background:#fff;border:1px solid #2196F3;padding:6px 8px;width:480px !important;max-width:500px !important;overflow:visible !important}
.cluster-tooltip:before{border-top-color:#2196F3}
.cluster-tooltip .leaflet-tooltip-content{margin:0 !important;padding:0 !important;width:auto !important}
.cluster-tooltip-content{font-family:Open Sans,Arial,sans-serif;font-size:11px;line-height:1.4;color:#333;overflow:visible;word-wrap:break-word;width:100%}
.cluster-tooltip-title{font-weight:700;color:#1976D2;margin-bottom:6px;padding-bottom:4px;border-bottom:1px solid #e0e0e0;font-size:10px}
.cluster-tooltip-list{margin-bottom:4px;overflow:visible}
.cluster-tooltip-item{padding:5px 0;border-bottom:1px solid #f0f0f0;font-size:11px;line-height:1.3;word-wrap:break-word;word-break:break-word;white-space:normal;overflow-wrap:break-word}
.cluster-tooltip-item:last-child{border-bottom:none}
.cluster-tooltip-item b{display:inline-block;margin-bottom:2px;color:#1976D2;font-size:11px}
.cluster-tooltip-hint{font-size:10px;color:#888;font-style:italic;padding-top:4px;border-top:1px solid #e0e0e0;margin-top:4px;text-align:center}

.reporte-card{background:#fff;border:1px solid var(--gris-border);border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,0.04);}
.reporte-card-header{padding:14px 18px;border-bottom:1px solid var(--gris-border);display:flex;justify-content:space-between;align-items:center;background:#fff;}
.reporte-card-header h2{font-size:1.05rem;font-weight:600;color:var(--texto);}
.reporte-card-header .badge{background:var(--guinda-light);color:var(--guinda);padding:4px 10px;border-radius:12px;font-size:0.72rem;font-weight:600;}

/* Layout 2/3 + 1/3 (tabla + dashboard) */
.tabla-dashboard-layout{display:grid;grid-template-columns:60% 40%;gap:14px;align-items:start;margin-top:16px;}
.tabla-dashboard-layout .reporte-card{margin-top:0;}
.dashboard-col{display:flex;flex-direction:column;gap:14px;position:sticky;top:10px;}
.dashboard-card{background:#fff;border:1px solid var(--gris-border);border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,0.04);padding:14px;}
.dashboard-card h3{font-size:0.85rem;font-weight:700;color:var(--guinda);margin:0 0 10px 0;display:flex;align-items:center;gap:6px;}
.dashboard-card h3 i{font-size:1rem;}
.dashboard-totals{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:6px;}
.dashboard-total-card{background:linear-gradient(135deg, #fce4ec 0%, #fff5f7 100%);border:1px solid #f8bbd0;border-radius:6px;padding:8px 10px;text-align:center;cursor:pointer;transition:transform 0.15s, box-shadow 0.15s;}
.dashboard-total-card:hover{transform:translateY(-2px);box-shadow:0 4px 8px rgba(97,18,50,0.15);}
.dashboard-total-card .ico{font-size:0.9rem;color:var(--guinda);margin-bottom:3px;}
.dashboard-total-card .val{font-size:1.05rem;font-weight:700;color:#333;line-height:1.1;}
.dashboard-total-card .lbl{font-size:0.62rem;color:#666;text-transform:uppercase;font-weight:600;margin-top:2px;}
.dashboard-chart-container{position:relative;height:200px;margin-top:4px;}
.dashboard-chart-container-sm{height:160px;}
.dashboard-list{list-style:none;padding:0;margin:0;}
.dashboard-list li{padding:7px 0;border-bottom:1px solid #f0f0f0;cursor:pointer;transition:background 0.15s;}
.dashboard-list li:last-child{border-bottom:none;}
.dashboard-list li:hover{background:#fafafa;}
.dashboard-list .mun-name{font-size:0.78rem;font-weight:600;color:#333;display:block;margin-bottom:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.dashboard-list .mun-bar{height:5px;background:#f0f0f0;border-radius:3px;overflow:hidden;margin-bottom:3px;}
.dashboard-list .mun-bar-fill{height:100%;background:linear-gradient(90deg, #611232, #8f1f2c);border-radius:3px;}
.dashboard-list .mun-stats{font-size:0.65rem;color:#666;display:flex;justify-content:space-between;}
.dashboard-list .mun-stats b{color:var(--guinda);}
.dashboard-empty{padding:20px 10px;text-align:center;color:#999;font-size:0.8rem;font-style:italic;}
@media (max-width: 1200px){.tabla-dashboard-layout{grid-template-columns:1fr;}.dashboard-col{position:static;}}

table.reporte{width:100%;max-width:760px;margin:0 auto;border-collapse:collapse;font-size:10px;}
table.reporte thead th{background:var(--guinda);color:#fff;padding:8px 8px;text-align:left;font-weight:600;text-transform:uppercase;font-size:0.68rem;letter-spacing:0.3px;border:none;position:sticky;top:0;z-index:10;white-space:nowrap;}
table.reporte thead th.num{text-align:center;width:9%;}
table.reporte thead th:first-child{width:40%;}
table.reporte tbody td{padding:5px 8px;border-bottom:1px solid #f0f0f0;vertical-align:middle;}
table.reporte tbody tr:last-child td{border-bottom:none;}

.tr-tipo td{background:#d8dbe0;font-weight:700;color:#222;text-transform:uppercase;font-size:0.72rem;letter-spacing:0.3px;padding-top:4px;padding-bottom:4px;}
.tr-tipo td:first-child{padding-left:12px;border-left:3px solid #999;}
.tr-tipo td.num{text-align:center;color:#222;font-weight:700;font-size:12.5px;}
.tr-nivel td{background:#faf0f2;font-weight:600;color:var(--guinda);font-size:0.85rem;padding-top:6px;padding-bottom:6px;}
.tr-nivel td:first-child{border-left:4px solid var(--guinda);}
.tr-nivel td.num{text-align:center;color:#222;font-weight:700;font-size:12.5px;}
.tr-nivel-docente td{background:#e8f5e9;}
.tr-sub td:first-child{padding-left:24px;color:#555;font-size:0.78rem;border-left:1px solid #eee;}
.tr-sub td.num{text-align:center;color:#222;font-weight:400;}
.tr-total td{background:linear-gradient(135deg, #611232 0%, #8f1f2c 100%);color:#fff;font-weight:700;font-size:0.9rem;padding-top:8px;padding-bottom:8px;border-top:2px solid #4a0e26;border-bottom:2px solid #4a0e26;border-left:4px solid #4a0e26;letter-spacing:0.4px;text-shadow:0 1px 1px rgba(0,0,0,0.15);}
.tr-total td.num{text-align:center;}

.num-link{color:#222;text-decoration:none;font-weight:400;font-size:13.5px;font-variant-numeric:tabular-nums;letter-spacing:0.2px;border-bottom:1px dashed transparent;transition:border-color 0.15s, color 0.15s;}
.num-link:hover{color:var(--guinda-hover);border-bottom-color:var(--guinda-hover);}
.num-na{color:#bbb;font-weight:400;}
tr.tr-tipo .num-link{color:#222;font-weight:700;font-size:13.5px;}
tr.tr-nivel .num-link{color:#222;font-weight:700;font-size:14px;}
tr.tr-total .num-link{color:#fff;font-weight:700;font-size:16px;text-decoration:none;border-bottom:1px dashed rgba(255,255,255,0.5);}
tr.tr-total .num-link:hover{color:#ffd54f;border-bottom-color:#ffd54f;}
</style>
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
        <button type="submit" id="btnAplicar">Aplicar Filtros</button>
        <button type="button" id="btnLimpiar">Limpiar</button>
      </div>
    </div>
  </form>

  <section>
    <div class="map-wrapper">
      <div id="map"></div>
      <button type="button" id="mapFullscreenBtn" class="map-fullscreen-btn" title="Pantalla completa" aria-label="Pantalla completa">
        <svg class="icon-enter" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>
        <svg class="icon-exit" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5"/></svg>
      </button>
    </div>
    <h2 style="display:flex;align-items:center;flex-wrap:nowrap;gap:6px 12px;font-size:14px;font-weight:600;margin:28px 0 24px 0;padding:8px 0;overflow:hidden;">
      <span>Mapa de Escuelas (<?=count($map_markers_data)?> ubicaciones)</span>
      <span class="map-legend" id="mapLegend" style="display:flex;align-items:center;gap:2px 6px;flex-wrap:nowrap;font-size:10px;font-weight:500;color:#333;line-height:1;flex:1;justify-content:space-between;overflow-x:visible;">
        <span style="display:inline-flex;align-items:center;gap:2px;"><svg width="18" height="26" viewBox="0 0 28 40" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="lg-ini" x1="0%" y1="0%" x2="0%" y2="100%"><stop offset="0%" stop-color="#ff4d8f"/><stop offset="50%" stop-color="#E91E63"/><stop offset="100%" stop-color="#ad1457"/></linearGradient></defs><ellipse cx="14" cy="38" rx="5" ry="0.9" fill="#000" opacity="0.18"/><path d="M14 1C6.6 1 1 6.6 1 14c0 11 13 24 13 24s13-13 13-24C27 6.6 21.4 1 14 1z" fill="url(#lg-ini)" stroke="#fff" stroke-width="1.2"/><path d="M14 2.5C9 2.5 4 7 3 13.5c0 .4 0 .8.1 1.2C5 9 9 5 14 5c.4 0 .7 0 1.1.1C14 5 9 5 6.5 9.5c-.7 1.5-1.5 4-1.5 6 0 .8 0 1.5.1 2.2C5.5 13.5 9 9 14 9c.3 0 .5 0 .8.1-1.5-1.5-2.2-3.7-2.2-6 0-.8 0-1.5.1-2.2.6.4 1.1.7 1.5 1.1.4-.3.4-.6 0-.9C14 2.5 14 2.5 14 2.5z" fill="#fff" opacity="0.22"/><image href="ICONOS/INICIAL.png" x="3" y="3" width="22" height="22"/></svg><span>Inicial</span></span>
        <span style="display:inline-flex;align-items:center;gap:6px;"><svg width="18" height="26" viewBox="0 0 28 40" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="lg-pre" x1="0%" y1="0%" x2="0%" y2="100%"><stop offset="0%" stop-color="#ffb74d"/><stop offset="50%" stop-color="#FF9800"/><stop offset="100%" stop-color="#e65100"/></linearGradient></defs><ellipse cx="14" cy="38" rx="5" ry="0.9" fill="#000" opacity="0.18"/><path d="M14 1C6.6 1 1 6.6 1 14c0 11 13 24 13 24s13-13 13-24C27 6.6 21.4 1 14 1z" fill="url(#lg-pre)" stroke="#fff" stroke-width="1.2"/><path d="M14 2.5C9 2.5 4 7 3 13.5c0 .4 0 .8.1 1.2C5 9 9 5 14 5c.4 0 .7 0 1.1.1C14 5 9 5 6.5 9.5c-.7 1.5-1.5 4-1.5 6 0 .8 0 1.5.1 2.2C5.5 13.5 9 9 14 9c.3 0 .5 0 .8.1-1.5-1.5-2.2-3.7-2.2-6 0-.8 0-1.5.1-2.2.6.4 1.1.7 1.5 1.1.4-.3.4-.6 0-.9C14 2.5 14 2.5 14 2.5z" fill="#fff" opacity="0.22"/><image href="ICONOS/PREESCOLAR.png" x="3" y="3" width="22" height="22"/></svg><span>Preescolar</span></span>
        <span style="display:inline-flex;align-items:center;gap:6px;"><svg width="18" height="26" viewBox="0 0 28 40" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="lg-pri" x1="0%" y1="0%" x2="0%" y2="100%"><stop offset="0%" stop-color="#81c784"/><stop offset="50%" stop-color="#4CAF50"/><stop offset="100%" stop-color="#1b5e20"/></linearGradient></defs><ellipse cx="14" cy="38" rx="5" ry="0.9" fill="#000" opacity="0.18"/><path d="M14 1C6.6 1 1 6.6 1 14c0 11 13 24 13 24s13-13 13-24C27 6.6 21.4 1 14 1z" fill="url(#lg-pri)" stroke="#fff" stroke-width="1.2"/><path d="M14 2.5C9 2.5 4 7 3 13.5c0 .4 0 .8.1 1.2C5 9 9 5 14 5c.4 0 .7 0 1.1.1C14 5 9 5 6.5 9.5c-.7 1.5-1.5 4-1.5 6 0 .8 0 1.5.1 2.2C5.5 13.5 9 9 14 9c.3 0 .5 0 .8.1-1.5-1.5-2.2-3.7-2.2-6 0-.8 0-1.5.1-2.2.6.4 1.1.7 1.5 1.1.4-.3.4-.6 0-.9C14 2.5 14 2.5 14 2.5z" fill="#fff" opacity="0.22"/><image href="ICONOS/PRIMARIA.png" x="3" y="3" width="22" height="22"/></svg><span>Primaria</span></span>
        <span style="display:inline-flex;align-items:center;gap:6px;"><svg width="18" height="26" viewBox="0 0 28 40" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="lg-sec" x1="0%" y1="0%" x2="0%" y2="100%"><stop offset="0%" stop-color="#4fc3f7"/><stop offset="50%" stop-color="#03A9F4"/><stop offset="100%" stop-color="#01579b"/></linearGradient></defs><ellipse cx="14" cy="38" rx="5" ry="0.9" fill="#000" opacity="0.18"/><path d="M14 1C6.6 1 1 6.6 1 14c0 11 13 24 13 24s13-13 13-24C27 6.6 21.4 1 14 1z" fill="url(#lg-sec)" stroke="#fff" stroke-width="1.2"/><path d="M14 2.5C9 2.5 4 7 3 13.5c0 .4 0 .8.1 1.2C5 9 9 5 14 5c.4 0 .7 0 1.1.1C14 5 9 5 6.5 9.5c-.7 1.5-1.5 4-1.5 6 0 .8 0 1.5.1 2.2C5.5 13.5 9 9 14 9c.3 0 .5 0 .8.1-1.5-1.5-2.2-3.7-2.2-6 0-.8 0-1.5.1-2.2.6.4 1.1.7 1.5 1.1.4-.3.4-.6 0-.9C14 2.5 14 2.5 14 2.5z" fill="#fff" opacity="0.22"/><image href="ICONOS/SECUNDARIA.png" x="3" y="3" width="22" height="22"/></svg><span>Secundaria</span></span>
        <span style="display:inline-flex;align-items:center;gap:6px;"><svg width="18" height="26" viewBox="0 0 28 40" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="lg-med" x1="0%" y1="0%" x2="0%" y2="100%"><stop offset="0%" stop-color="#ba68c8"/><stop offset="50%" stop-color="#9C27B0"/><stop offset="100%" stop-color="#4a148c"/></linearGradient></defs><ellipse cx="14" cy="38" rx="5" ry="0.9" fill="#000" opacity="0.18"/><path d="M14 1C6.6 1 1 6.6 1 14c0 11 13 24 13 24s13-13 13-24C27 6.6 21.4 1 14 1z" fill="url(#lg-med)" stroke="#fff" stroke-width="1.2"/><path d="M14 2.5C9 2.5 4 7 3 13.5c0 .4 0 .8.1 1.2C5 9 9 5 14 5c.4 0 .7 0 1.1.1C14 5 9 5 6.5 9.5c-.7 1.5-1.5 4 -1.5 6 0 .8 0 1.5.1 2.2C5.5 13.5 9 9 14 9c.3 0 .5 0 .8.1-1.5-1.5-2.2-3.7-2.2-6 0-.8 0-1.5.1-2.2.6.4 1.1.7 1.5 1.1.4-.3.4-.6 0-.9C14 2.5 14 2.5 14 2.5z" fill="#fff" opacity="0.22"/><image href="ICONOS/MEDIA%20SUPERIOR.png" x="3" y="3" width="22" height="22"/></svg><span>Media Sup.</span></span>
        <span style="display:inline-flex;align-items:center;gap:6px;"><svg width="18" height="26" viewBox="0 0 28 40" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="lg-lic" x1="0%" y1="0%" x2="0%" y2="100%"><stop offset="0%" stop-color="#ef5350"/><stop offset="50%" stop-color="#F44336"/><stop offset="100%" stop-color="#b71c1c"/></linearGradient></defs><ellipse cx="14" cy="38" rx="5" ry="0.9" fill="#000" opacity="0.18"/><path d="M14 1C6.6 1 1 6.6 1 14c0 11 13 24 13 24s13-13 13-24C27 6.6 21.4 1 14 1z" fill="url(#lg-lic)" stroke="#fff" stroke-width="1.2"/><path d="M14 2.5C9 2.5 4 7 3 13.5c0 .4 0 .8.1 1.2C5 9 9 5 14 5c.4 0 .7 0 1.1.1C14 5 9 5 6.5 9.5c-.7 1.5-1.5 4-1.5 6 0 .8 0 1.5.1 2.2C5.5 13.5 9 9 14 9c.3 0 .5 0 .8.1-1.5-1.5-2.2-3.7-2.2-6 0-.8 0-1.5.1-2.2.6.4 1.1.7 1.5 1.1.4-.3.4-.6 0-.9C14 2.5 14 2.5 14 2.5z" fill="#fff" opacity="0.22"/><image href="ICONOS/LICENCIATURA.png" x="3" y="3" width="22" height="22"/></svg><span>Lic./Téc.</span></span>
        <span style="display:inline-flex;align-items:center;gap:6px;"><svg width="18" height="26" viewBox="0 0 28 40" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="lg-pos" x1="0%" y1="0%" x2="0%" y2="100%"><stop offset="0%" stop-color="#9575cd"/><stop offset="50%" stop-color="#673AB7"/><stop offset="100%" stop-color="#311b92"/></linearGradient></defs><ellipse cx="14" cy="38" rx="5" ry="0.9" fill="#000" opacity="0.18"/><path d="M14 1C6.6 1 1 6.6 1 14c0 11 13 24 13 24s13-13 13-24C27 6.6 21.4 1 14 1z" fill="url(#lg-pos)" stroke="#fff" stroke-width="1.2"/><path d="M14 2.5C9 2.5 4 7 3 13.5c0 .4 0 .8.1 1.2C5 9 9 5 14 5c.4 0 .7 0 1.1.1C14 5 9 5 6.5 9.5c-.7 1.5-1.5 4-1.5 6 0 .8 0 1.5.1 2.2C5.5 13.5 9 9 14 9c.3 0 .5 0 .8.1-1.5-1.5-2.2-3.7-2.2-6 0-.8 0-1.5.1-2.2.6.4 1.1.7 1.5 1.1.4-.3.4-.6 0-.9C14 2.5 14 2.5 14 2.5z" fill="#fff" opacity="0.22"/><image href="ICONOS/POSGRADO.png" x="3" y="3" width="22" height="22"/></svg><span>Posgrado</span></span>
        <span style="display:inline-flex;align-items:center;gap:6px;"><svg width="18" height="26" viewBox="0 0 28 40" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="lg-esp" x1="0%" y1="0%" x2="0%" y2="100%"><stop offset="0%" stop-color="#4db6ac"/><stop offset="50%" stop-color="#009688"/><stop offset="100%" stop-color="#004d40"/></linearGradient></defs><ellipse cx="14" cy="38" rx="5" ry="0.9" fill="#000" opacity="0.18"/><path d="M14 1C6.6 1 1 6.6 1 14c0 11 13 24 13 24s13-13 13-24C27 6.6 21.4 1 14 1z" fill="url(#lg-esp)" stroke="#fff" stroke-width="1.2"/><path d="M14 2.5C9 2.5 4 7 3 13.5c0 .4 0 .8.1 1.2C5 9 9 5 14 5c.4 0 .7 0 1.1.1C14 5 9 5 6.5 9.5c-.7 1.5-1.5 4-1.5 6 0 .8 0 1.5.1 2.2C5.5 13.5 9 9 14 9c.3 0 .5 0 .8.1-1.5-1.5-2.2-3.7-2.2-6 0-.8 0-1.5.1-2.2.6.4 1.1.7 1.5 1.1.4-.3.4-.6 0-.9C14 2.5 14 2.5 14 2.5z" fill="#fff" opacity="0.22"/><image href="ICONOS/ESPECIALIDAD.png" x="3" y="3" width="22" height="22"/></svg><span>Especialidad</span></span>
        <span style="display:inline-flex;align-items:center;gap:6px;"><svg width="18" height="26" viewBox="0 0 28 40" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="lg-for" x1="0%" y1="0%" x2="0%" y2="100%"><stop offset="0%" stop-color="#a1887f"/><stop offset="50%" stop-color="#795548"/><stop offset="100%" stop-color="#3e2723"/></linearGradient></defs><ellipse cx="14" cy="38" rx="5" ry="0.9" fill="#000" opacity="0.18"/><path d="M14 1C6.6 1 1 6.6 1 14c0 11 13 24 13 24s13-13 13-24C27 6.6 21.4 1 14 1z" fill="url(#lg-for)" stroke="#fff" stroke-width="1.2"/><path d="M14 2.5C9 2.5 4 7 3 13.5c0 .4 0 .8.1 1.2C5 9 9 5 14 5c.4 0 .7 0 1.1.1C14 5 9 5 6.5 9.5c-.7 1.5-1.5 4-1.5 6 0 .8 0 1.5.1 2.2C5.5 13.5 9 9 14 9c.3 0 .5 0 .8.1-1.5-1.5-2.2-3.7-2.2-6 0-.8 0-1.5.1-2.2.6.4 1.1.7 1.5 1.1.4-.3.4-.6 0-.9C14 2.5 14 2.5 14 2.5z" fill="#fff" opacity="0.22"/><image href="ICONOS/FORMACION%20PARA%20EL%20TRABAJO.png" x="3" y="3" width="22" height="22"/></svg><span>Form. Trab.</span></span>
        <span style="display:inline-flex;align-items:center;gap:6px;"><svg width="18" height="26" viewBox="0 0 28 40" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="lg-mul" x1="0%" y1="0%" x2="0%" y2="100%"><stop offset="0%" stop-color="#ffa040"/><stop offset="50%" stop-color="#FF6F00"/><stop offset="100%" stop-color="#bf360c"/></linearGradient></defs><ellipse cx="14" cy="38" rx="5" ry="0.9" fill="#000" opacity="0.18"/><path d="M14 1C6.6 1 1 6.6 1 14c0 11 13 24 13 24s13-13 13-24C27 6.6 21.4 1 14 1z" fill="url(#lg-mul)" stroke="#fff" stroke-width="1.2"/><path d="M14 2.5C9 2.5 4 7 3 13.5c0 .4 0 .8.1 1.2C5 9 9 5 14 5c.4 0 .7 0 1.1.1C14 5 9 5 6.5 9.5c-.7 1.5-1.5 4-1.5 6 0 .8 0 1.5.1 2.2C5.5 13.5 9 9 14 9c.3 0 .5 0 .8.1-1.5-1.5-2.2-3.7-2.2-6 0-.8 0-1.5.1-2.2.6.4 1.1.7 1.5 1.1.4-.3.4-.6 0-.9C14 2.5 14 2.5 14 2.5z" fill="#fff" opacity="0.22"/><image href="ICONOS/ESCUELA.png" x="3" y="3" width="22" height="22"/></svg><span>Multinivel</span></span>
      </span>
    </h2>
  </section>

<div class="tabla-dashboard-layout">
  <!-- Columna izquierda: Tabla -->
  <div class="reporte-card">
    <div class="reporte-card-header">
        <h2>Estadística Estatal General</h2>
        <span class="badge">Ciclo <?= htmlspecialchars($ciclo) ?></span>
    </div>
    <div id="area-impresion">
    <table class="reporte">
        <thead>
            <tr>
                <th>NIVEL EDUCATIVO / SUBNIVEL</th>
                <th class="num">Alumnos</th>
                <th class="num">Docentes*</th>
                <th class="num">Grupos</th>
                <th class="num">Escuelas</th>
            </tr>
        </thead>
        <tbody>
        <?php if(empty($estructura)): ?>
            <tr><td colspan="5" style="text-align:center; padding:20px; color:#666;">No hay datos para los filtros seleccionados</td></tr>
        <?php else:
            // Orden personalizado de tipos (sin tildes para comparar)
            $orden_tipos = ['INICIAL', 'BASICA', 'ESPECIAL', 'CAPACITACION', 'MEDIA SUPERIOR', 'PARA ADULTOS', 'SUPERIOR', 'APOYO A LA EDUCACION'];
            $normalizar = function($s) {
                $s = mb_strtoupper($s, 'UTF-8');
                $buscar = ['Á','É','Í','Ó','Ú','Ü','Ñ'];
                $reempl = ['A','E','I','O','U','U','N'];
                return str_replace($buscar, $reempl, $s);
            };
            $estructura_ordenada = [];
            foreach($orden_tipos as $tk) {
                $tk_norm = $normalizar($tk);
                foreach($estructura as $k => $v) {
                    if($normalizar($k) === $tk_norm) {
                        $estructura_ordenada[$k] = $v;
                        break;
                    }
                }
            }
            // Agregar tipos no contemplados al final
            foreach($estructura as $k => $v) {
                $found = false;
                $k_norm = $normalizar($k);
                foreach($estructura_ordenada as $ek => $ev) {
                    if($normalizar($ek) === $k_norm) { $found = true; break; }
                }
                if(!$found) $estructura_ordenada[$k] = $v;
            }
            foreach($estructura_ordenada as $tipo_key => $tipo_data):
            $tipo_nombre = $tipo_data['label'];
        ?>
            <tr class="tr-tipo">
                <td><?= htmlspecialchars($tipo_nombre) ?></td>
                <td class="num"><?= crearEnlace_res($tipo_data['sum']['alumnos'], 'alumnos', '', '', $tipo_key) ?></td>
                <td class="num"><?= crearEnlace_res($tipo_data['sum']['docentes'], 'docentes', '', '', $tipo_key) ?></td>
                <td class="num"><?= crearEnlace_res($tipo_data['sum']['grupos'], 'grupos', '', '', $tipo_key) ?></td>
                <td class="num"><?= crearEnlace_res($tipo_data['sum']['escuelas'], 'escuelas', '', '', $tipo_key) ?></td>
            </tr>
            <?php foreach($tipo_data['niveles'] as $nivel_key => $nivel_data):
                $nivel_nombre = $nivel_data['label'];
            ?>
            <tr class="tr-nivel">
                <td><?= htmlspecialchars($nivel_nombre) ?></td>
                <td class="num"><?= crearEnlace_res($nivel_data['sum']['alumnos'], 'alumnos', $nivel_key, '', $tipo_key) ?></td>
                <td class="num"><?= crearEnlace_res($nivel_data['sum']['docentes'], 'docentes', $nivel_key, '', $tipo_key) ?></td>
                <td class="num"><?= crearEnlace_res($nivel_data['sum']['grupos'], 'grupos', $nivel_key, '', $tipo_key) ?></td>
                <td class="num"><?= crearEnlace_res($nivel_data['sum']['escuelas'], 'escuelas', $nivel_key, '', $tipo_key) ?></td>
            </tr>
                <?php foreach($nivel_data['subniveles'] as $sub): ?>
            <tr class="tr-sub">
                <td><?= htmlspecialchars($sub['nombre']) ?></td>
                <td class="num"><?= crearEnlace_res($sub['alumnos'], 'alumnos', $nivel_key, $sub['key'], $tipo_key) ?></td>
                <td class="num"><?= crearEnlace_res($sub['docentes'], 'docentes', $nivel_key, $sub['key'], $tipo_key) ?></td>
                <td class="num"><?= crearEnlace_res($sub['grupos'], 'grupos', $nivel_key, $sub['key'], $tipo_key) ?></td>
                <td class="num"><?= crearEnlace_res($sub['escuelas'], 'escuelas', $nivel_key, $sub['key'], $tipo_key) ?></td>
            </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
        <?php endforeach; endif; ?>
            <tr class="tr-total">
                <td><strong>TOTAL</strong></td>
                <td class="num"><strong><?= number_format($total_general['alumnos'], 0) ?></strong></td>
                <td class="num"><strong><?= number_format($total_general['docentes'], 0) ?></strong></td>
                <td class="num"><strong><?= number_format($total_general['grupos'], 0) ?></strong></td>
                <td class="num"><strong><?= number_format($total_general['escuelas'], 0) ?></strong></td>
            </tr>
        </tbody>
    </table>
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
  </div><!-- /col tabla -->

  <!-- Columna derecha: Dashboard -->
  <div class="dashboard-col">
    <!-- Dashboard 1: Totales -->
    <div class="dashboard-card">
      <h3><i class="fas fa-chart-pie"></i> Resumen</h3>
      <div class="dashboard-totals">
        <div class="dashboard-total-card" data-tipo-dato="alumnos">
          <div class="ico"><i class="fas fa-user-graduate"></i></div>
          <div class="val"><?= number_format($total_general['alumnos'], 0) ?></div>
          <div class="lbl">Alumnos</div>
        </div>
        <div class="dashboard-total-card" data-tipo-dato="docentes">
          <div class="ico"><i class="fas fa-chalkboard-teacher"></i></div>
          <div class="val"><?= number_format($total_general['docentes'], 0) ?></div>
          <div class="lbl">Docentes</div>
        </div>
        <div class="dashboard-total-card" data-tipo-dato="grupos">
          <div class="ico"><i class="fas fa-users"></i></div>
          <div class="val"><?= number_format($total_general['grupos'], 0) ?></div>
          <div class="lbl">Grupos</div>
        </div>
        <div class="dashboard-total-card" data-tipo-dato="escuelas">
          <div class="ico"><i class="fas fa-school"></i></div>
          <div class="val"><?= number_format($total_general['escuelas'], 0) ?></div>
          <div class="lbl">Escuelas</div>
        </div>
      </div>
    </div>

    <!-- Dashboard 2: Top 5 Municipios -->
    <div class="dashboard-card">
      <h3><i class="fas fa-map-marker-alt"></i> Top 5 Municipios</h3>
      <?php if(empty($dashboard_top_municipios)): ?>
        <div class="dashboard-empty">Sin datos para mostrar</div>
      <?php else:
        $max_alumnos_mun = max(array_column($dashboard_top_municipios, 'alumnos'));
        if($max_alumnos_mun <= 0) $max_alumnos_mun = 1;
      ?>
        <ul class="dashboard-list" id="dashTopMun">
          <?php foreach($dashboard_top_municipios as $mun):
            $pct = ($max_alumnos_mun > 0) ? ($mun['alumnos'] / $max_alumnos_mun) * 100 : 0;
          ?>
          <li data-mun="<?= htmlspecialchars($mun['municipio']) ?>">
            <span class="mun-name"><?= htmlspecialchars($mun['municipio']) ?></span>
            <div class="mun-bar"><div class="mun-bar-fill" style="width:<?= round($pct, 1) ?>%"></div></div>
            <div class="mun-stats">
              <span><b><?= number_format($mun['alumnos'], 0) ?></b> alumnos</span>
              <span><?= number_format($mun['docentes'], 0) ?> doc · <?= number_format($mun['escuelas'], 0) ?> esc</span>
            </div>
          </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>

    <!-- Dashboard 3: Distribución por Tipo -->
    <div class="dashboard-card">
      <h3><i class="fas fa-chart-bar"></i> Distribución por Tipo</h3>
      <?php if(empty($dashboard_distribucion_tipo)): ?>
        <div class="dashboard-empty">Sin datos para mostrar</div>
      <?php else: ?>
        <div class="dashboard-chart-container">
          <canvas id="chartTipoPie"></canvas>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div><!-- /tabla-dashboard-layout -->

</div>
<script>
const mapMarkerData = <?=json_encode($map_markers_data)?>;
const localidades = <?=$js_localidades?>;
const cascadaMunLoc = <?=$js_cascada_mun_loc?>;
const cascadaCtrlSub = <?=$js_cascada_ctrl_sub?>;
const cascadaTipoNivel = <?=$js_cascada_tipo_nivel?>;
const cascadaTipoNivelSub = <?=$js_cascada_tipo_nivel_sub?>;
const cascadaNivelSub = <?=$js_cascada_nivel_sub?>;

// Iconos personalizados por nivel educativo (usando las imágenes PNG del usuario)
const nivelIcons = {
    'INICIAL': {
        color: '#E91E63',
        img: 'INICIAL.png'
    },
    'PREESCOLAR': {
        color: '#FF9800',
        img: 'PREESCOLAR.png'
    },
    'PRIMARIA': {
        color: '#4CAF50',
        img: 'PRIMARIA.png'
    },
    'SECUNDARIA': {
        color: '#03A9F4',
        img: 'SECUNDARIA.png'
    },
    'MEDIA SUPERIOR': {
        color: '#9C27B0',
        img: 'MEDIA SUPERIOR.png'
    },
    'LICENCIATURA': {
        color: '#F44336',
        img: 'LICENCIATURA.png'
    },
    'TECNICO': {
        color: '#F44336',
        img: 'TÉCNICO.png'
    },
    'POSGRADO': {
        color: '#673AB7',
        img: 'POSGRADO.png'
    },
    'ESPECIALIDAD': {
        color: '#009688',
        img: 'ESPECIALIDAD.png'
    },
    'FORMACIÓN PARA EL TRABAJO': {
        color: '#795548',
        img: 'FORMACION PARA EL TRABAJO.png'
    },
    'PARA ADULTOS': {
        color: '#607D8B',
        img: 'INICIAL.png'  // fallback
    },
    // Para CCTs con múltiples niveles
    'ESCUELA_MULTIPLE': {
        color: '#FF6F00',  // naranja fuerte para distinguir
        img: 'ESCUELA.png'
    }
};

const defaultIcon = {
    color: '#666',
    img: 'INICIAL.png'  // fallback
};

function getIconForNivel(nivel) {
    const key = (nivel || '').toUpperCase().trim();
    if(nivelIcons[key]) return nivelIcons[key];
    if(key.includes('LICENCIATURA') || key.includes('LIC')) return nivelIcons['LICENCIATURA'];
    if(key.includes('TECNICO') || key.includes('TÉCNICO')) return nivelIcons['TECNICO'];
    if(key.includes('ESPECIAL')) return nivelIcons['ESPECIALIDAD'];
    if(key.includes('FORMACION') || key.includes('FORMACIÓN') || key.includes('TRABAJO')) return nivelIcons['FORMACIÓN PARA EL TRABAJO'];
    if(key.includes('ADULTO')) return nivelIcons['PARA ADULTOS'];
    if(key.includes('INICIAL')) return nivelIcons['INICIAL'];
    if(key.includes('PREESCOLAR')) return nivelIcons['PREESCOLAR'];
    if(key.includes('PRIMARIA')) return nivelIcons['PRIMARIA'];
    if(key.includes('SECUNDARIA')) return nivelIcons['SECUNDARIA'];
    if(key.includes('MEDIA') || key.includes('BACHILLERATO')) return nivelIcons['MEDIA SUPERIOR'];
    if(key.includes('POSGRADO')) return nivelIcons['POSGRADO'];
    return defaultIcon;
}

function getPopupOptions() {
    const isFs = !!(document.fullscreenElement || document.webkitFullscreenElement || document.mozFullScreenElement || document.msFullscreenElement);
    const w = window.innerWidth;
    const h = window.innerHeight;
    if(isFs || w < 768) {
        return {
            minWidth: w - 24,
            maxWidth: w - 24,
            width: w - 24,
            maxHeight: Math.floor(h * 0.65),
            autoPan: false,
            keepInView: false,
            closeButton: false,
            closeOnClick: false,
            autoClose: true,
            className: 'se911-mobile-school-popup'
        };
    }
    return {maxWidth: 620, minWidth: 620, maxHeight: 600, autoPan: true, autoPanPadding: [30, 30], closeButton: false};
}

function buildMobilePopup(escuela) {
    return buildPopup(escuela);
}

function isMobileView() {
    const fsEl = document.fullscreenElement || document.webkitFullscreenElement || document.mozFullScreenElement || document.msFullscreenElement;
    if(fsEl) return true;
    const isTouch = (('ontouchstart' in window) || (navigator.maxTouchPoints > 0));
    return isTouch && window.innerWidth < 1200;
}

function buildPopup(escuela) {
    const lat = escuela.lat;
    const lng = escuela.lng;
    const streetviewUrl = 'https://www.google.com/maps/@?api=1&map_action=pano&viewpoint=' + lat + ',' + lng + '&heading=0&pitch=0&fov=90';

    let html = '<div class="popup-content">';

    html += '<div class="popup-header">';
    html += '<span class="cct-badge-new">' + (escuela.cct || 'N/A') + '</span>';
    html += '<span class="popup-title" title="' + (escuela.nombre || 'N/A') + '">' + (escuela.nombre || 'N/A') + '</span>';
    html += '<button type="button" class="popup-mobile-close" aria-label="Cerrar" onclick="if(typeof map!==\'undefined\'&&map){map.closePopup();}">×</button>';
    html += '</div>';

    html += '<div class="popup-info-row">';
    html += '<div class="info-line"><span class="lbl">Municipio:</span> ' + (escuela.municipio || 'N/D') + '</div>';
    html += '<div class="info-line"><span class="lbl">Localidad:</span> ' + (escuela.localidad || 'N/D') + '</div>';
    html += '<div class="info-line"><span class="lbl">Subcontrol:</span> ' + (escuela.subcontrol || 'N/D') + '</div>';
    html += '<div class="info-line"><span class="lbl">Zona:</span> ' + (escuela.zona_escolar || 'N/D') + '</div>';
    html += '<a href="' + streetviewUrl + '" target="_blank" rel="noopener" class="gmaps-btn" title="Ver Street View">';
    html += '<img src="ICON%20STREET.png" alt="Street View" class="gmaps-btn-img">';
    html += '</a>';
    html += '</div>';

    html += '<div class="totals">';
    html += '<div class="total-card"><div class="num">' + (escuela.sum_alumnos||0).toLocaleString() + '</div><div class="lbl">Alumnos</div></div>';
    html += '<div class="total-card"><div class="num">' + (escuela.sum_docentes||0).toLocaleString() + '</div><div class="lbl">Docentes</div></div>';
    html += '<div class="total-card"><div class="num">' + (escuela.sum_grupos||0).toLocaleString() + '</div><div class="lbl">Grupos</div></div>';
    html += '<div class="total-card"><div class="num">' + (escuela.sum_escuelas||0).toLocaleString() + '</div><div class="lbl">Escuelas</div></div>';
    html += '</div>';

    if(escuela.detalles && escuela.detalles.length > 0) {
        const nivelesConCarrera = ['MEDIA SUPERIOR','LICENCIATURA','TECNICO','TÉCNICO','POSGRADO','ESPECIALIDAD','FORMACIÓN PARA EL TRABAJO','FORMACION PARA EL TRABAJO'];
        const tieneMultiplesFilas = escuela.detalles.length > 1;
        const tieneNivelConCarrera = escuela.detalles.some(d => {
            const niv = (d.nivel||'').toUpperCase();
            return nivelesConCarrera.some(nc => niv.includes(nc));
        });
        const muestraCarrera = tieneMultiplesFilas && tieneNivelConCarrera;
        html += '<table class="detalles' + (muestraCarrera ? ' con-carrera' : '') + '">';
        html += '<tr><th>Nivel</th>' + (muestraCarrera ? '<th>Carrera</th>' : '') + '<th>Subnivel</th><th>Turno</th><th style="text-align:right">Al</th><th style="text-align:right">Doc</th><th style="text-align:right">Gpos</th></tr>';
        escuela.detalles.forEach(d => {
            html += '<tr><td>' + (d.nivel||'N/D') + '</td>';
            if(muestraCarrera) {
                html += '<td>' + (d.carrera && d.carrera !== '' && d.carrera !== 'N/D' && d.carrera !== null ? d.carrera : 'N/D') + '</td>';
            }
            html += '<td>' + (d.subnivel||'N/D') + '</td><td>' + (d.turno||'N/D') + '</td>';
            html += '<td style="text-align:right">' + (d.alumnos||0).toLocaleString() + '</td>';
            html += '<td style="text-align:right">' + (d.docentes||0).toLocaleString() + '</td>';
            html += '<td style="text-align:right">' + (d.grupos||0).toLocaleString() + '</td></tr>';
        });
        html += '</table>';
    }

    html += '<div class="coord">' + lat.toFixed(6) + ', ' + lng.toFixed(6) + '</div>';
    html += '</div>';
    return html;
}

function buildClusterPopup(indices, pos) {
    let html = '<div class="popup-content">';
    html += '<h4>' + indices.length + ' CCTs en esta ubicación</h4>';
    html += '<div class="info-grid"><div class="lbl">Coordenadas:</div><div class="val">' + pos.lat.toFixed(6) + ', ' + pos.lng.toFixed(6) + '</div></div>';
    html += '<p style="font-size:11px;color:#777;margin:4px 0">Click en el mapa o en el marcador para desplegar</p>';
    html += '<table class="detalles">';
    html += '<tr><th>CCT</th><th>Nombre</th></tr>';
    indices.forEach(i => {
        const e = mapMarkerData[i];
        html += '<tr><td><b>' + e.cct + '</b></td><td>' + (e.nombre || 'N/D') + '</td></tr>';
    });
    html += '</table></div>';
    return html;
}

// Función para generar pin de mapa 3D con gradiente natural + imagen PNG del usuario
function makeMarkerIcon(iconData) {
    const color = iconData.color;
    const colorId = color.replace('#','');
    // SVG más pequeño (28x40) con gradiente vertical natural
    const pinShape = '<svg width="28" height="40" viewBox="0 0 28 40" xmlns="http://www.w3.org/2000/svg">' +
        '<defs>' +
            '<linearGradient id="grad-' + colorId + '" x1="0%" y1="0%" x2="0%" y2="100%">' +
                '<stop offset="0%" stop-color="' + lightenColor(color, 20) + '"/>' +
                '<stop offset="50%" stop-color="' + color + '"/>' +
                '<stop offset="100%" stop-color="' + darkenColor(color, 25) + '"/>' +
            '</linearGradient>' +
            '<radialGradient id="circle-' + colorId + '" cx="35%" cy="30%" r="75%">' +
                '<stop offset="0%" stop-color="#ffffff"/>' +
                '<stop offset="60%" stop-color="#fafafa"/>' +
                '<stop offset="100%" stop-color="#e8e8e8"/>' +
            '</radialGradient>' +
            '<filter id="inner-shadow-' + colorId + '" x="-20%" y="-20%" width="140%" height="140%">' +
                '<feGaussianBlur in="SourceAlpha" stdDeviation="0.3"/>' +
                '<feOffset dx="0" dy="0.3" result="offsetblur"/>' +
                '<feFlood flood-color="#000" flood-opacity="0.18"/>' +
                '<feComposite in2="offsetblur" operator="in"/>' +
            '</filter>' +
        '</defs>' +
        // Sombra elíptica en la base
        '<ellipse cx="14" cy="38" rx="5" ry="0.9" fill="#000" opacity="0.18"/>' +
        // Gota más pequeña
        '<path d="M14 1C6.6 1 1 6.6 1 14c0 11 13 24 13 24s13-13 13-24C27 6.6 21.4 1 14 1z" fill="url(#grad-' + colorId + ')" stroke="#fff" stroke-width="1"/>' +
        // Highlight superior
        '<path d="M14 2.5C9 2.5 4 7 3 13.5c0 .4 0 .8.1 1.2C5 9 9 5 14 5c.4 0 .7 0 1.1.1C14 5 9 5 6.5 9.5c-.7 1.5-1.5 4-1.5 6 0 .8 0 1.5.1 2.2C5.5 13.5 9 9 14 9c.3 0 .5 0 .8.1-1.5-1.5-2.2-3.7-2.2-6 0-.8 0-1.5.1-2.2.6.4 1.1.7 1.5 1.1.4-.3.4-.6 0-.9C14 2.5 14 2.5 14 2.5z" fill="#fff" opacity="0.22"/>' +
        // Círculo blanco con gradiente (más pequeño, radio 7.5)
        '<circle cx="14" cy="14" r="7.5" fill="url(#circle-' + colorId + ')" filter="url(#inner-shadow-' + colorId + ')"/>' +
        // Imagen PNG más grande (24x24)
        '<image href="' + iconData.img + '" x="2" y="2" width="24" height="24" style="pointer-events:none"/>' +
    '</svg>';
    return L.divIcon({
        className: 'custom-marker',
        html: pinShape,
        iconSize: [28, 40],
        iconAnchor: [14, 38],
        popupAnchor: [0, -35]
    });
}

// Helper: aclarar un color hex
function lightenColor(hex, percent) {
    const num = parseInt(hex.replace('#',''), 16);
    const r = Math.min(255, ((num >> 16) & 0xFF) + Math.round(255 * percent / 100));
    const g = Math.min(255, ((num >> 8) & 0xFF) + Math.round(255 * percent / 100));
    const b = Math.min(255, (num & 0xFF) + Math.round(255 * percent / 100));
    return '#' + ((1 << 24) + (r << 16) + (g << 8) + b).toString(16).slice(1);
}

// Helper: oscurecer un color hex
function darkenColor(hex, percent) {
    const num = parseInt(hex.replace('#',''), 16);
    const r = Math.max(0, ((num >> 16) & 0xFF) - Math.round(255 * percent / 100));
    const g = Math.max(0, ((num >> 8) & 0xFF) - Math.round(255 * percent / 100));
    const b = Math.max(0, (num & 0xFF) - Math.round(255 * percent / 100));
    return '#' + ((1 << 24) + (r << 16) + (g << 8) + b).toString(16).slice(1);
}

function makeClusterIcon(count) {
    // Contenedor más ancho para acomodar el badge sin recortes
    // El badge va DENTRO del círculo blanco de la gota, al frente
    const pinShape = '<div style="position:relative;width:40px;height:48px;pointer-events:none;">' +
        '<svg width="28" height="40" viewBox="0 0 28 40" xmlns="http://www.w3.org/2000/svg" style="position:absolute;top:4px;left:50%;transform:translateX(-50%);">' +
            '<defs>' +
                '<linearGradient id="grad-cluster" x1="0%" y1="0%" x2="0%" y2="100%">' +
                    '<stop offset="0%" stop-color="#4fb3ff"/>' +
                    '<stop offset="50%" stop-color="#2196F3"/>' +
                    '<stop offset="100%" stop-color="#1565c0"/>' +
                '</linearGradient>' +
            '</defs>' +
            '<ellipse cx="14" cy="38" rx="5" ry="0.9" fill="#000" opacity="0.18"/>' +
            '<path d="M14 1C6.6 1 1 6.6 1 14c0 11 13 24 13 24s13-13 13-24C27 6.6 21.4 1 14 1z" fill="url(#grad-cluster)" stroke="#fff" stroke-width="1"/>' +
            '<path d="M14 2.5C9 2.5 4 7 3 13.5c0 .4 0 .8.1 1.2C5 9 9 5 14 5c.4 0 .7 0 1.1.1C14 5 9 5 6.5 9.5c-.7 1.5-1.5 4-1.5 6 0 .8 0 1.5.1 2.2C5.5 13.5 9 9 14 9c.3 0 .5 0 .8.1-1.5-1.5-2.2-3.7-2.2-6 0-.8 0-1.5.1-2.2.6.4 1.1.7 1.5 1.1.4-.3.4-.6 0-.9C14 2.5 14 2.5 14 2.5z" fill="#fff" opacity="0.22"/>' +
        '</svg>' +
        // Badge grande y centrado SOBRE el círculo blanco (al frente)
        '<div style="position:absolute;top:5px;left:50%;transform:translateX(-50%);width:22px;height:22px;background:#F44336;color:white;border-radius:50%;font-size:10px;font-weight:bold;display:flex;align-items:center;justify-content:center;border:2.5px solid white;padding:0 5px;box-shadow:0 3px 5px rgba(0,0,0,0.5);line-height:1;z-index:1000;pointer-events:auto;">' + count + '</div>' +
    '</div>';
    return L.divIcon({
        className: 'cluster-marker',
        html: pinShape,
        iconSize: [40, 48],
        iconAnchor: [20, 46],
        popupAnchor: [0, -42]
    });
}

// Spiderfier manual - genera coordenadas en espiral para CCTs agrupados
const spiderfierState = {
    activeGroup: null,  // Marker cluster actualmente abierto
    legLines: []        // Líneas conectoras activas
};

function collapseSpiderfier() {
    if(!spiderfierState.activeGroup) return;
    const group = spiderfierState.activeGroup;
    const center = group.getLatLng();
    const markers = [...group.spiderMarkers];
    const lines = [...spiderfierState.legLines];
    const duration = 300;
    const startTime = performance.now();

    group.setOpacity(1);
    if(group.getElement()) group.getElement().style.removeProperty('pointer-events');

    spiderfierState.legLines = [];
    group.spiderMarkers = [];
    spiderfierState.activeGroup = null;

    function animateClose() {
        const elapsed = performance.now() - startTime;
        const t = Math.min(elapsed / duration, 1);
        // easeInBack (acelera al final)
        const c1 = 1.70158;
        const c3 = c1 + 1;
        const ease = c3 * t * t * t - c1 * t * t;

        markers.forEach((m, i) => {
            const target = m._spiderTarget || center;
            const lat = target.lat + (center.lat - target.lat) * ease;
            const lng = target.lng + (center.lng - target.lng) * ease;
            m.setLatLng([lat, lng]);
            m.setOpacity(1 - t);
        });

        lines.forEach(l => {
            l.setStyle({opacity: (1 - t) * 0.9});
        });

        if(t < 1) {
            requestAnimationFrame(animateClose);
        } else {
            markers.forEach(m => map.removeLayer(m));
            lines.forEach(l => map.removeLayer(l));
        }
    }

    // Guardar la posición final de cada marker para animar de vuelta
    markers.forEach(m => {
        m._spiderTarget = m.getLatLng();
    });

    requestAnimationFrame(animateClose);
}

// Hash simple para generar posiciones consistentes basadas en el CCT
function hashCCT(cct) {
    let h = 0;
    const s = String(cct);
    for(let i = 0; i < s.length; i++) {
        h = ((h << 5) - h) + s.charCodeAt(i);
        h |= 0;
    }
    return Math.abs(h);
}

function openSpiderfier(clusterMarker, individualMarkers) {
    collapseSpiderfier();

    const center = clusterMarker.getLatLng();
    const n = individualMarkers.length;
    const currentZoom = map.getZoom();

    let coords;
    // Patrón "pizza": cada CCT al centro de su rebanada (360°/N)
    // Radio fijo y compacto para que NO se sobremonten los markers
    const ringRadius = 45; // radio fijo en metros para 2-12 CCTs
    coords = [];
    for(let i = 0; i < n; i++) {
        // Ángulo al centro de la i-ésima rebanada (empezando arriba)
        const angle = (2 * Math.PI * i) / n - Math.PI / 2 + (Math.PI / n);
        const lat = center.lat + (ringRadius / 111000) * Math.cos(angle);
        const lng = center.lng + (ringRadius / (111000 * Math.cos(center.lat * Math.PI / 180))) * Math.sin(angle);
        coords.push({lat, lng});
    }

    clusterMarker.spiderMarkers = [];
    individualMarkers.forEach((m, i) => {
        const c = coords[i];
        const newPos = L.latLng(c.lat, c.lng);
        m.setLatLng(center); // Empezar en el centro
        // z-index alto para que los markers del spiderfier queden por encima de TODO
        m.setZIndexOffset(10000);
        m.addTo(map);
        clusterMarker.spiderMarkers.push(m);

        // Animación de escala: de 0 a 1, y de centro a su posición final
        const startTime = performance.now();
        const duration = 400; // ms
        const animDelay = i * 50; // Cascada

        m.setOpacity(0);

        function animate() {
            const elapsed = performance.now() - startTime - animDelay;
            if(elapsed < 0) {
                requestAnimationFrame(animate);
                return;
            }
            const t = Math.min(elapsed / duration, 1);
            // Easing: easeOutBack para un pequeño rebote al final
            const c1 = 1.70158;
            const c3 = c1 + 1;
            const ease = 1 + c3 * Math.pow(t - 1, 3) + c1 * Math.pow(t - 1, 2);

            // Interpolar posición
            const lat = center.lat + (c.lat - center.lat) * ease;
            const lng = center.lng + (c.lng - center.lng) * ease;
            m.setLatLng([lat, lng]);
            m.setOpacity(Math.min(t * 2, 1));

            if(t < 1) {
                requestAnimationFrame(animate);
            }
        }
        requestAnimationFrame(animate);

        // Dibujar línea conectora con sombra
        const shadowLine = L.polyline([center, newPos], {
            color: '#000',
            weight: 4,
            opacity: 0,
            interactive: false
        }).addTo(map);
        spiderfierState.legLines.push(shadowLine);

        const line = L.polyline([center, newPos], {
            color: '#611232',
            weight: 2.5,
            opacity: 0,
            interactive: false
        }).addTo(map);
        spiderfierState.legLines.push(line);

        // Animar aparición de la línea
        let lineStart = performance.now() + animDelay;
        function animateLine() {
            const elapsed = performance.now() - lineStart;
            if(elapsed < 0) {
                requestAnimationFrame(animateLine);
                return;
            }
            const t = Math.min(elapsed / (duration * 1.2), 1);
            shadowLine.setStyle({opacity: t * 0.25});
            line.setStyle({opacity: t * 0.9});
            if(t < 1) requestAnimationFrame(animateLine);
        }
        requestAnimationFrame(animateLine);
    });

    spiderfierState.activeGroup = clusterMarker;
    if(isMobileView()) {
        map.fitBounds(L.latLngBounds([center, ...coords]), {padding: [120, 120], maxZoom: 17, animate: true, duration: 0.5});
    }
}

function initMap() {
    const mapElement = document.getElementById('map');
    if(!mapElement) return;

    map = L.map('map', {scrollWheelZoom: true, preferCanvas: true, closePopupOnClick: false, tapTolerance: 30, worldCopyJump: true}).setView([19.207, -90.265], 8);
    let justOpenedPopup = false;
    let popupOpenTime = 0;
    const POPUP_GUARD_MS = (typeof isMobileView === 'function' && isMobileView()) ? 5000 : 1200;
    map.on('popupopen', function(){ justOpenedPopup = true; popupOpenTime = Date.now(); setTimeout(function(){ justOpenedPopup = false; }, POPUP_GUARD_MS); });

    map.on('popupopen', function(e) {
        if(typeof isMobileView !== 'function' || !isMobileView()) return;
        justOpenedPopup = true;
        clearTimeout(window.__se911PopupGuardTimer);
        window.__se911PopupGuardTimer = setTimeout(function(){ justOpenedPopup = false; }, POPUP_GUARD_MS);
        const popupEl = e.popup && e.popup.getElement ? e.popup.getElement() : null;
        if(!popupEl) return;
        if(typeof L !== 'undefined' && L.DomEvent) {
            L.DomEvent.disableClickPropagation(popupEl);
            L.DomEvent.disableScrollPropagation(popupEl);
            ['touchstart','touchmove','pointerdown','pointermove','wheel','click'].forEach(function(evtName){
                L.DomEvent.on(popupEl, evtName, L.DomEvent.stopPropagation);
            });
        }
        const inner = popupEl.querySelector('.leaflet-popup-content');
        if(inner) {
            inner.style.touchAction = 'pan-y';
            inner.style.overscrollBehavior = 'contain';
            inner.addEventListener('scroll', function(ev){ ev.stopPropagation(); }, {passive:true});
        }
        if(typeof e.popup._source !== 'undefined' && e.popup._source && e.popup._source.getElement) {
            const srcEl = e.popup._source.getElement();
            if(srcEl) {
                srcEl.style.setProperty('pointer-events', 'none');
                setTimeout(function(){ if(srcEl) srcEl.style.removeProperty('pointer-events'); }, 1500);
            }
        }
        if(e.popup && typeof e.popup.options === 'object') {
            e.popup.options.autoPan = false;
            e.popup.options.keepInView = false;
        }
        if(typeof e.popup._map !== 'undefined' && e.popup._map && e.popup._map.stop) {
            try { e.popup._map.stop(); } catch(_){}
        }
    });
    map.on('click', function(e) {
        if(typeof isMobileView === 'function' && isMobileView()) {
            if(justOpenedPopup || (Date.now() - popupOpenTime < POPUP_GUARD_MS)) return;
            const target = e && e.originalEvent && e.originalEvent.target;
            if(target && map._popup) {
                const popupEl = map._popup.getElement && map._popup.getElement();
                if(popupEl && popupEl.contains(target)) return;
            }
            if(map._popup) map.closePopup();
            if(spiderfierState.activeGroup) {
                collapseSpiderfier();
            }
        } else {
            if(justOpenedPopup || (Date.now() - popupOpenTime < 1200)) return;
            if(map._popup) map.closePopup();
            if(spiderfierState.activeGroup) {
                collapseSpiderfier();
            }
        }
    });

    const baseMaps = {
        "Mapa 🗺️": L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '© OpenStreetMap'
        }),
        "Satélite 🛰️": L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            maxZoom: 19,
            attribution: '© Esri'
        })
    };
    baseMaps["Mapa 🗺️"].addTo(map);
    L.control.layers(baseMaps, null, {position: 'topright', collapsed: false}).addTo(map);

    if(!mapMarkerData || mapMarkerData.length === 0) {
        mapElement.innerHTML = '<p style="text-align:center;padding-top:50px">No hay ubicaciones con coordenadas para mostrar.</p>';
        return;
    }

    const bounds = L.latLngBounds();

    // Agrupar CCTs por ubicación exacta
    const grupos = new Map();
    for(let i = 0; i < mapMarkerData.length; i++) {
        const e = mapMarkerData[i];
        if(typeof e.lat !== 'number' || typeof e.lng !== 'number') continue;
        if(e.lat === 0 || e.lng === 0) continue;
        const key = e.lat.toFixed(6) + '|' + e.lng.toFixed(6);
        if(!grupos.has(key)) grupos.set(key, []);
        grupos.get(key).push(i);
    }

    const jitter = 0.00015;
    const jitteredMap = new Map();
    grupos.forEach((indices, key) => {
        if(indices.length === 1) {
            jitteredMap.set(indices[0], {lat: mapMarkerData[indices[0]].lat, lng: mapMarkerData[indices[0]].lng});
            return;
        }
        for(let k = 0; k < indices.length; k++) {
            const angle = (2 * Math.PI * k) / indices.length;
            const idx = indices[k];
            jitteredMap.set(idx, {
                lat: mapMarkerData[idx].lat + Math.cos(angle) * jitter,
                lng: mapMarkerData[idx].lng + Math.sin(angle) * jitter
            });
        }
    });

    // Crear cluster group para vista lejana (verde/amarillo/naranja)
    const clusterGroup = L.markerClusterGroup({
        maxClusterRadius: 60,
        disableClusteringAtZoom: 16,
        chunkedLoading: true,
        spiderfyOnMaxZoom: false,
        showCoverageOnHover: false
    });

    // Crear todos los markers
    const allIndividualMarkers = [];
    const gruposMultiples = []; // Lista de grupos con múltiples CCTs

    grupos.forEach((indices, key) => {
        if(indices.length === 1) {
            // Marker individual
            const i = indices[0];
            const e = mapMarkerData[i];
            const pos = jitteredMap.get(i);
            // Si tiene más de un nivel, usar ícono ESCUELA
            const multipleNiveles = e.detalles && e.detalles.length > 1;
            const nivel = e.detalles && e.detalles.length > 0 ? e.detalles[0].nivel : e.nivel_principal;
            const iconData = multipleNiveles ? nivelIcons['ESCUELA_MULTIPLE'] : getIconForNivel(nivel);
            const marker = L.marker([pos.lat, pos.lng], {icon: makeMarkerIcon(iconData)});
            // Tooltip al pasar el cursor (CCT + nombre)
            marker.bindTooltip(
                '<div style="font-family:Open Sans,Arial,sans-serif;font-size:10px"><b>' + (e.cct || 'N/A') + '</b><br>' + (e.nombre || 'N/D') + '</div>',
                {direction: 'auto', offset: [0, -32], opacity: 0.95, className: 'cct-tooltip'}
            );
            marker.on('touchstart pointerdown click', function() {
                if(typeof isMobileView !== 'function' || !isMobileView()) return;
                justOpenedPopup = true;
                clearTimeout(window.__se911PopupGuardTimer);
                window.__se911PopupGuardTimer = setTimeout(function(){ justOpenedPopup = false; }, POPUP_GUARD_MS);
            });
            marker.bindPopup(buildPopup(e), getPopupOptions());
            allIndividualMarkers.push(marker);
            bounds.extend([pos.lat, pos.lng]);
        } else {
            // Grupo: marker azul con badge rojo
            const firstIdx = indices[0];
            const firstPos = jitteredMap.get(firstIdx);
            const clusterIcon = makeClusterIcon(indices.length);
            // z-index 50 para clusters, menos que markers individuales (100) y spiderfier (10000)
            const clusterMarker = L.marker([firstPos.lat, firstPos.lng], {icon: clusterIcon, zIndexOffset: 50});
            clusterMarker.individualData = indices.map(i => {
                const e = mapMarkerData[i];
                const pos = jitteredMap.get(i);
                const nivel = e.detalles && e.detalles.length > 0 ? e.detalles[0].nivel : e.nivel_principal;
                return {
                    pos: pos,
                    escuela: e,
                    nivel: nivel,
                    iconData: getIconForNivel(nivel)
                };
            });
            clusterMarker.spiderMarkers = [];

            if(typeof isMobileView !== 'function' || !isMobileView()) {
                let cctsHtml = '';
                indices.forEach(i => {
                    const e = mapMarkerData[i];
                    cctsHtml += '<div class="cluster-tooltip-item"><b>' + (e.cct || 'N/A') + '</b><br>' + (e.nombre || 'N/D') + '</div>';
                });
                const tooltipHtml = '<div class="cluster-tooltip-content">' +
                    '<div class="cluster-tooltip-title">📍 ' + indices.length + ' CCTs en esta ubicación</div>' +
                    '<div class="cluster-tooltip-list">' + cctsHtml + '</div>' +
                    '<div class="cluster-tooltip-hint">Click para desplegar</div>' +
                    '</div>';
                clusterMarker.bindTooltip(
                    tooltipHtml,
                    {direction: 'auto', offset: [0, -36], opacity: 0.98, className: 'cct-tooltip cluster-tooltip', maxWidth: 500, sticky: true}
                );
            }

            clusterMarker.on('click', function(ev) {
                L.DomEvent.stopPropagation(ev);
                if(spiderfierState.activeGroup === clusterMarker) {
                    collapseSpiderfier();
                } else {
                    if(typeof isMobileView === 'function' && isMobileView()) {
                        clusterMarker.closeTooltip();
                    }
                    collapseSpiderfier();
                    clusterMarker.individualData.forEach(data => {
                        const m = L.marker([data.pos.lat, data.pos.lng], {icon: makeMarkerIcon(data.iconData), zIndexOffset: 10000});
                        m.bindTooltip(
                            '<div style="font-family:Open Sans,Arial,sans-serif;font-size:10px"><b>' + (data.escuela.cct || 'N/A') + '</b><br>' + (data.escuela.nombre || 'N/D') + '</div>',
                            {direction: 'top', offset: [0, -36], opacity: 0.95, className: 'cct-tooltip'}
                        );
                        m.on('touchstart pointerdown click', function() {
                            if(typeof isMobileView !== 'function' || !isMobileView()) return;
                            justOpenedPopup = true;
                            clearTimeout(window.__se911PopupGuardTimer);
                            window.__se911PopupGuardTimer = setTimeout(function(){ justOpenedPopup = false; }, POPUP_GUARD_MS);
                        });
                        m.bindPopup(buildPopup(data.escuela), getPopupOptions());
                        m.addTo(map);
                        m.on('click', function(e) {
                            L.DomEvent.stopPropagation(e);
                        });
                        m.on('popupopen', function() {
                            clusterMarker.setOpacity(0);
                            clusterMarker.getElement() && clusterMarker.getElement().style.setProperty('pointer-events', 'none');
                        });
                        m.on('popupclose', function() {
                            clusterMarker.setOpacity(1);
                            clusterMarker.getElement() && clusterMarker.getElement().style.removeProperty('pointer-events');
                        });
                        clusterMarker.spiderMarkers.push(m);
                    });
                    openSpiderfier(clusterMarker, clusterMarker.spiderMarkers);
                }
            });

            // No bindPopup al cluster: solo tooltip + spiderfier al click
            allIndividualMarkers.push(clusterMarker);
            gruposMultiples.push(clusterMarker);
            bounds.extend([firstPos.lat, firstPos.lng]);
        }
    });

    // Añadir todos los markers al cluster group (los individuales también)
    clusterGroup.addLayers(allIndividualMarkers);
    map.addLayer(clusterGroup);

    // Cerrar spiderfier al hacer click en el mapa
    map.on('click', function(e) {
        if(typeof isMobileView === 'function' && isMobileView()) {
            if(justOpenedPopup || (Date.now() - popupOpenTime < POPUP_GUARD_MS)) return;
            const target = e && e.originalEvent && e.originalEvent.target;
            if(target && map._popup) {
                const popupEl = map._popup.getElement && map._popup.getElement();
                if(popupEl && popupEl.contains(target)) return;
            }
        } else {
            if(justOpenedPopup) return;
        }
        if(map._popup) map.closePopup();
        if(spiderfierState.activeGroup) {
            collapseSpiderfier();
        }
    });

    if(bounds.isValid()) map.fitBounds(bounds, {padding: [20, 20]});
}

$('#filtroLocalidadVisible').autocomplete({
    source: localidades,
    minLength: 1,
    select: function(event, ui) {
        $('#filtroLocalidadVisible').val(ui.item.value);
        $('#filtroLocalidad').val(ui.item.value);
    }
});

$('#filtroLocalidadVisible').on('keypress', function(e) {
    if(e.which == 13) {
        e.preventDefault();
        const v = $(this).val().trim();
        if($.inArray(v, localidades) > -1 || v === '') {
            $('#filtroLocalidad').val(v === '' ? 'TODOS' : v);
            $('#filtrosForm').submit();
        }
    }
});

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
    $('#filtroLocalidadVisible').val('');
    $('#filtroLocalidad').val('TODOS');
    rebuildCascadas();
    $('#filtrosForm').submit();
});

// === CASCADAS (filtro en cliente antes de enviar) ===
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
    // Municipio -> Localidad
    const mun = $('#filtroMunicipio').val();
    if(mun === 'TODOS' || !mun) {
        const todasLocs = [];
        Object.keys(cascadaMunLoc).forEach(function(m){ cascadaMunLoc[m].forEach(function(l){ if(todasLocs.indexOf(l)===-1) todasLocs.push(l); }); });
        todasLocs.sort();
        fillSelect($('#filtroLocalidad'), todasLocs, 'TODOS');
    } else {
        fillSelect($('#filtroLocalidad'), cascadaMunLoc[mun] || [], 'TODOS');
    }

    // Control -> Subcontrol
    const ctrl = $('#filtroControl').val();
    if(ctrl === 'TODOS' || !ctrl) {
        const todosSub = [];
        Object.keys(cascadaCtrlSub).forEach(function(c){ cascadaCtrlSub[c].forEach(function(sc){ if(todosSub.indexOf(sc)===-1) todosSub.push(sc); }); });
        todosSub.sort();
        fillSelect($('#filtroSubcontrol'), todosSub, 'TODOS');
    } else {
        fillSelect($('#filtroSubcontrol'), cascadaCtrlSub[ctrl] || [], 'TODOS');
    }

    // Tipo -> Nivel
    const tipo = $('#filtroTipo').val();
    let nivelesVisibles = [];
    if(tipo === 'TODOS' || !tipo) {
        Object.keys(cascadaTipoNivel).forEach(function(t){ cascadaTipoNivel[t].forEach(function(n){ if(nivelesVisibles.indexOf(n)===-1) nivelesVisibles.push(n); }); });
        nivelesVisibles.sort();
    } else {
        nivelesVisibles = cascadaTipoNivel[tipo] || [];
    }
    fillSelect($('#filtroNivel'), nivelesVisibles, 'Todos');

    // Subnivel:
    //   - Si Tipo seleccionado: Tipo+Nivel -> Subnivel
    //   - Si Tipo = TODOS: Nivel -> Subnivel (anidación independiente)
    const nivel = $('#filtroNivel').val();
    let subnivelesVisibles = [];
    if(tipo !== 'TODOS' && tipo) {
        // Cadena Tipo->Nivel->Subnivel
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
        // Tipo=TODOS: anidación Nivel->Subnivel
        if(nivel !== 'TODOS' && nivel && cascadaNivelSub[nivel]) {
            subnivelesVisibles = cascadaNivelSub[nivel];
        } else {
            // Todos los subniveles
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

initMap();

// =====================================================
// DASHBOARD - Chart.js + interactividad
// =====================================================
(function() {
    if(typeof Chart === 'undefined') return;

    // Colores por tipo
    const coloresTipo = {
        'INICIAL': '#E91E63',
        'BASICA': '#4CAF50',
        'BÁSICA': '#4CAF50',
        'ESPECIAL': '#009688',
        'CAPACITACION': '#795548',
        'CAPACITACIÓN': '#795548',
        'MEDIA SUPERIOR': '#9C27B0',
        'PARA ADULTOS': '#607D8B',
        'SUPERIOR': '#F44336',
        'APOYO A LA EDUCACION': '#FF6F00',
        'APOYO A LA EDUCACIÓN': '#FF6F00',
        'OTROS SERVICIOS': '#795548'
    };
    const colorDefault = '#999999';

    // Datos del dashboard (pasados desde PHP)
    const dashTopMun = <?= json_encode($dashboard_top_municipios) ?>;
    const dashTipoDist = <?= json_encode($dashboard_distribucion_tipo) ?>;

    // Inicializar gráfica de distribución por tipo
    let chartTipo = null;
    const canvasTipo = document.getElementById('chartTipoPie');
    if(canvasTipo && dashTipoDist.length > 0) {
        const labels = dashTipoDist.map(d => d.tipo);
        const data = dashTipoDist.map(d => d.alumnos);
        const colors = labels.map(l => coloresTipo[l] || colorDefault);

        chartTipo = new Chart(canvasTipo.getContext('2d'), {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: data,
                    backgroundColor: colors,
                    borderColor: '#fff',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'right',
                        labels: {
                            font: { size: 10 },
                            boxWidth: 12,
                            padding: 6
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(ctx) {
                                const total = ctx.dataset.data.reduce((a,b) => a+b, 0);
                                const pct = ((ctx.parsed / total) * 100).toFixed(1);
                                return ctx.label + ': ' + ctx.parsed.toLocaleString() + ' (' + pct + '%)';
                            }
                        }
                    }
                },
                onClick: function(evt, elements) {
                    if(elements.length > 0) {
                        const idx = elements[0].index;
                        const tipo = labels[idx];
                        const sel = document.getElementById('filtroTipo');
                        if(sel) {
                            sel.value = tipo;
                            document.getElementById('filtrosForm').submit();
                        }
                    }
                }
            }
        });
    }

    // Interactividad: click en municipio del Top 5 -> filtra
    const dashList = document.getElementById('dashTopMun');
    if(dashList) {
        dashList.querySelectorAll('li').forEach(li => {
            li.addEventListener('click', function() {
                const mun = this.getAttribute('data-mun');
                const sel = document.getElementById('filtroMunicipio');
                if(sel) {
                    sel.value = mun;
                    document.getElementById('filtrosForm').submit();
                }
            });
        });
    }

    // Interactividad: click en card de total -> ir a detalle
    document.querySelectorAll('.dashboard-total-card').forEach(card => {
        card.addEventListener('click', function() {
            const tipoDato = this.getAttribute('data-tipo-dato');
            const sel = document.getElementById('filtrosForm');
            if(sel) {
                // Agregar input hidden con tipo_dato y submit
                let input = sel.querySelector('input[name="dash_tipo_dato"]');
                if(!input) {
                    input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'dash_tipo_dato';
                    sel.appendChild(input);
                }
                input.value = tipoDato;
                sel.submit();
            }
        });
    });
})();


(function(){
    const btn = document.getElementById('mapFullscreenBtn');
    const wrapper = document.querySelector('.map-wrapper');
    if(!btn || !wrapper) return;

    function showRotateToast() {
        let toast = document.getElementById('rotateToast');
        if(!toast) {
            toast = document.createElement('div');
            toast.id = 'rotateToast';
            toast.className = 'rotate-popup';
            toast.innerHTML = '<div class="rotate-popup-inner">' +
                '<div class="rotate-icon-wrap">' +
                '<svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' +
                '<rect x="5" y="2" width="14" height="20" rx="2" ry="2"/>' +
                '<line x1="12" y1="18" x2="12.01" y2="18"/>' +
                '</svg>' +
                '</div>' +
                '<div class="rotate-popup-title">Gira tu dispositivo</div>' +
                '<div class="rotate-popup-text">Para una mejor experiencia, rota tu celular a <b>horizontal</b> y el mapa se abrirá automáticamente en pantalla completa.</div>' +
                '</div>';
            document.body.appendChild(toast);
        }
        setTimeout(() => toast.classList.add('show'), 10);
    }

    function hideRotateToast() {
        const toast = document.getElementById('rotateToast');
        if(toast) toast.classList.remove('show');
    }

    function tryLockLandscape() {
        try {
            if(screen.orientation && screen.orientation.lock) {
                screen.orientation.lock('landscape').catch(function(){});
            }
        } catch(e) {}
    }

    function unlockOrientation() {
        try {
            if(screen.orientation && screen.orientation.unlock) {
                screen.orientation.unlock();
            }
        } catch(e) {}
    }

    function isMobileDevice() {
        const isTouch = (('ontouchstart' in window) || (navigator.maxTouchPoints > 0));
        return isTouch && window.innerWidth < 1200;
    }

    function isPortrait() {
        return window.innerHeight > window.innerWidth;
    }

    let pendingFullscreen = false;

    btn.addEventListener('click', function(){
        if(!document.fullscreenElement) {
            if(isMobileDevice() && isPortrait()) {
                pendingFullscreen = true;
                showRotateToast();
                return;
            }
            const req = wrapper.requestFullscreen || wrapper.webkitRequestFullscreen || wrapper.mozRequestFullScreen || wrapper.msRequestFullscreen;
            if(req) req.call(wrapper);
            if(isMobileDevice()) tryLockLandscape();
        } else {
            pendingFullscreen = false;
            hideRotateToast();
            unlockOrientation();
            const exit = document.exitFullscreen || document.webkitExitFullscreen || document.mozCancelFullScreen || document.msExitFullscreen;
            if(exit) exit.call(document);
        }
    });

    function tryPendingFullscreen() {
        if(pendingFullscreen && !document.fullscreenElement && isMobileDevice() && !isPortrait()) {
            pendingFullscreen = false;
            hideRotateToast();
            const req = wrapper.requestFullscreen || wrapper.webkitRequestFullscreen || wrapper.mozRequestFullScreen || wrapper.msRequestFullscreen;
            if(req) req.call(wrapper);
            if(isMobileDevice()) tryLockLandscape();
        } else if(pendingFullscreen && isPortrait()) {
            showRotateToast();
        }
    }

    window.addEventListener('orientationchange', function(){
        setTimeout(tryPendingFullscreen, 400);
        if(typeof map !== 'undefined' && map) {
            setTimeout(function(){ map.invalidateSize(); }, 300);
            setTimeout(function(){ map.invalidateSize(); }, 800);
        }
    });
    window.addEventListener('resize', function(){
        setTimeout(tryPendingFullscreen, 400);
        if(typeof map !== 'undefined' && map) {
            setTimeout(function(){ map.invalidateSize(); }, 200);
        }
    });
    function onFsChange(){
        const fsEl = document.fullscreenElement || document.webkitFullscreenElement || document.mozFullScreenElement || document.msFullscreenElement;
        if(fsEl === wrapper) {
            btn.classList.add('is-fullscreen');
            btn.title = 'Salir de pantalla completa';
            if(isMobileDevice()) tryLockLandscape();
        } else {
            btn.classList.remove('is-fullscreen');
            btn.title = 'Pantalla completa';
            pendingFullscreen = false;
            hideRotateToast();
            unlockOrientation();
        }
        if(typeof map !== 'undefined' && map) {
            map.invalidateSize();
            const openPopup = map._popup;
            if(openPopup && typeof isMobileView === 'function' && !isMobileView()) {
                const content = openPopup.getContent();
                openPopup.setContent(content);
                openPopup.update();
            }
            setTimeout(function(){ map.invalidateSize(); }, 350);
        }
    }
    document.addEventListener('fullscreenchange', onFsChange);
    document.addEventListener('webkitfullscreenchange', onFsChange);
    document.addEventListener('mozfullscreenchange', onFsChange);
    document.addEventListener('MSFullscreenChange', onFsChange);
})();

function copiarTabla() {
    let tabla = document.getElementById('tablaReporte');
    let rango = document.createRange();
    rango.selectNode(tabla);
    window.getSelection().removeAllRanges();
    window.getSelection().addRange(rango);
    try {
        document.execCommand('copy');
        if(typeof showToast === 'function') showToast('Tabla copiada al portapapeles', 'success');
    } catch (err) {
        if(typeof showToast === 'function') showToast('Error al copiar la tabla', 'error');
    }
    window.getSelection().removeAllRanges();
}

function exportarExcel() {
    let tabla = document.getElementById("tablaReporte");
    let wb = XLSX.utils.table_to_book(tabla, {sheet: "Estadística"});
    XLSX.writeFile(wb, "Estadistica_Resumen_Ciclo_" + '<?=$ciclo?>' + ".xlsx");
    if(typeof showToast === 'function') showToast('Archivo Excel descargado', 'success');
}

function exportarPDF() {
    if(typeof html2pdf === 'undefined') return;
    const tabla = document.getElementById('tablaReporte');
    const clon = tabla.cloneNode(true);
    const style = document.createElement('style');
    style.textContent = 'a, a:link, a:visited{text-decoration:none !important;color:inherit !important;}';
    const wrapper = document.createElement('div');
    wrapper.style.cssText = 'padding:14px;font-family:"Open Sans",Arial,sans-serif;background:#fff;';
    wrapper.appendChild(style);
    const header = document.createElement('div');
    header.style.cssText = 'text-align:center;margin-bottom:10px;border-bottom:2px solid #611232;padding-bottom:8px;';
    header.innerHTML = '<h1 style="margin:0;font-size:16px;color:#611232;">Estadística Resumen por Nivel y Subnivel</h1><div style="font-size:11px;color:#666;margin-top:3px;">Ciclo escolar <?=$ciclo?></div>';
    wrapper.appendChild(header);
    wrapper.appendChild(clon);
    document.body.appendChild(wrapper);
    html2pdf().set({
        margin: [8, 8, 8, 8],
        filename: 'Estadistica_Resumen_' + '<?=$ciclo?>' + '.pdf',
        image: { type: 'jpeg', quality: 0.98 },
        html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff' },
        jsPDF: { unit: 'mm', format: 'letter', orientation: 'portrait' }
    }).from(wrapper).save().then(function() {
        document.body.removeChild(wrapper);
    });
}

function exportarImagen() {
    if(typeof html2canvas === 'undefined') return;
    const tabla = document.getElementById('tablaReporte');
    html2canvas(tabla, { scale: 2, useCORS: true, backgroundColor: '#ffffff' }).then(canvas => {
        let enlace = document.createElement('a');
        enlace.download = 'Estadistica_Resumen_' + '<?=$ciclo?>' + '.png';
        enlace.href = canvas.toDataURL("image/png");
        enlace.click();
    });
}

function imprimirTabla() {
    const tabla = document.getElementById('tablaReporte').outerHTML;
    const estilos = '<style>body{font-family:Arial;padding:18px;}</style>';
    const ventana = window.open('', '_blank');
    ventana.document.write('<html><head><title>Estadística</title>' + estilos + '</head><body>' + tabla + '</body></html>');
    ventana.document.close();
    ventana.focus();
    setTimeout(function() { ventana.print(); }, 500);
}
</script>
</body>
</html>
<?php if(isset($cn)) $cn->close(); ?>




