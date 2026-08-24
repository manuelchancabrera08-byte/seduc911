<?php
/**
 * fix_mapa.php
 * Script para regenerar/actualizar la tabla vista_ubicaciones_optimizada
 * Uso: /f911/reportes/fix_mapa.php
 *
 * Comportamiento:
 * - Si la tabla NO existe: la crea con DROP+CREATE+INSERT
 * - Si existe: hace UPDATE/INSERT incremental de los CCTs del SIC
 */

set_time_limit(300);
ini_set('memory_limit', '512M');

include(__DIR__ . "/../includes/auth.php");

if($es_admin != 1) {
    die("Acceso restringido");
}

include __DIR__ . "/../includes/conexion.php";
$cn = $db;

$tabla = 'vista_ubicaciones_optimizada';

header('Content-Type: text/html; charset=utf-8');
echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><title>Actualizar Mapa</title>";
echo "<style>body{font-family:monospace;background:#1e1e1e;color:#d4d4d4;padding:20px;line-height:1.5} .ok{color:#4ec9b0} .err{color:#f48771} pre{background:#252526;padding:10px;border-radius:4px;overflow-x:auto}</style>";
echo "</head><body>";
echo "<h1>Actualizar vista_ubicaciones_optimizada</h1>";

$tabla_existe = $cn->query("SHOW TABLES LIKE '$tabla'")->num_rows > 0;

if(!$tabla_existe) {
    echo "<h2>Tabla no existe - Creando</h2>";
    $cn->query("DROP TABLE IF EXISTS $tabla");
    $cn->query("
    CREATE TABLE $tabla (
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
        NIVEL VARCHAR(100) NOT NULL DEFAULT '',
        SUBNIVEL VARCHAR(200) NOT NULL DEFAULT '',
        TIPO VARCHAR(200) NOT NULL DEFAULT '',
        MODALIDAD VARCHAR(200) NOT NULL DEFAULT '',
        CARRERA VARCHAR(500) NOT NULL DEFAULT '',
        MATRICULA INT DEFAULT 0,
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
        UNIQUE INDEX idx_unico (CV_CCT, CICLO, NIVEL, SUBNIVEL, TIPO, MODALIDAD, CARRERA)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    if($cn->error) { echo "<p class='err'>Error CREATE: " . $cn->error . "</p></body></html>"; exit; }
    echo "<p class='ok'>Tabla creada</p>";
}

echo "<h2>Paso: INSERT/UPDATE (incremental)</h2>";
$sql = "
INSERT INTO $tabla (CICLO, CV_CCT, NOMBRE, MUNICIPIO, LOCALIDAD, CONTROL, SUBCONTROL, TURNO, ZONA, AMBITO, NIVEL, SUBNIVEL, TIPO, MODALIDAD, CARRERA, MATRICULA, DOCENTES, GRUPOS, ESCUELAS_INI, LATITUD, LONGITUD)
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
LEFT JOIN (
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
    WHERE ca.estado_id = 4 AND e.cuestionario_id = 50
    GROUP BY e_cct.valor
) sic ON sic.cct COLLATE utf8mb4_uca1400_ai_ci = c.CV_CCT COLLATE utf8mb4_uca1400_ai_ci
WHERE c.CV_CCT IS NOT NULL AND c.CV_CCT != ''
  AND sic.estatus = 'ACTIVO'
  AND sic.tipo IN ('ESCUELA', 'APOYO A LA EDUCACION', 'CENTRO DE MAESTROS')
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
    MATRICULA = VALUES(MATRICULA),
    DOCENTES = VALUES(DOCENTES),
    GRUPOS = VALUES(GRUPOS),
    ESCUELAS_INI = VALUES(ESCUELAS_INI),
    LATITUD = VALUES(LATITUD),
    LONGITUD = VALUES(LONGITUD)";

if($cn->query($sql)) {
    $affected = $cn->affected_rows;
    echo "<p class='ok'>INSERT/UPDATE OK: $affected filas afectadas</p>";
} else {
    echo "<p class='err'>Error: " . $cn->error . "</p></body></html>"; exit;
}

echo "<h2>Verificación</h2>";
$res = $cn->query("SELECT COUNT(*) AS c FROM $tabla WHERE LATITUD IS NOT NULL AND LATITUD != 0");
$row = $res->fetch_assoc();
echo "<p class='ok'>Total filas con coordenadas: " . $row['c'] . "</p>";

$res = $cn->query("SELECT COUNT(*) AS c FROM $tabla");
$row = $res->fetch_assoc();
echo "<p class='ok'>Total filas en mapa: " . $row['c'] . "</p>";

echo "<h2>Listo</h2>";
echo "<p>Ahora ve a: <a href='ubicaciones.php' style='color:#4ec9b0'>ubicaciones.php</a></p>";

echo "</body></html>";
?>
