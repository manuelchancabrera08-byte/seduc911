<?php
include __DIR__ . "/../includes/conexion.php";

echo "<h2>PRUEBA: Simular guardado con fix de LAT/LONG/AMBITO</h2><pre>";
set_time_limit(600);
ini_set('memory_limit', '512M');

echo "=== ANTES ===\n";
$total = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada")->fetch_assoc()['c'];
$coords = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE LATITUD IS NOT NULL AND LATITUD != 0")->fetch_assoc()['c'];
$ambito = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE AMBITO IS NOT NULL AND AMBITO != ''")->fetch_assoc()['c'];
echo "Total: $total | Con coords: $coords | Con ámbito: $ambito\n\n";

// ============================================================
// PASO 1: Backup LAT/LONG/AMBITO
// ============================================================
echo "PASO 1: Creando tabla temporal de backup...\n";
$db->query("DROP TEMPORARY TABLE IF EXISTS _test_backup");
$ok = $db->query("CREATE TEMPORARY TABLE _test_backup (
    CV_CCT VARCHAR(20) PRIMARY KEY,
    LATITUD DECIMAL(12,8),
    LONGITUD DECIMAL(12,8),
    AMBITO  VARCHAR(50)
) ENGINE=Memory");
if (!$ok) { die("Error CREATE TEMP: " . $db->error . "\n"); }

$db->query("INSERT IGNORE INTO _test_backup (CV_CCT, LATITUD, LONGITUD, AMBITO)
    SELECT CV_CCT, LATITUD, LONGITUD, AMBITO
    FROM vista_ubicaciones_optimizada
    WHERE LATITUD IS NOT NULL OR LONGITUD IS NOT NULL OR (AMBITO IS NOT NULL AND AMBITO <> '')");
$filas_backup = $db->affected_rows;
echo "Backup: $filas_backup filas copiadas\n";

$check = $db->query("SELECT COUNT(*) AS c, SUM(CASE WHEN LATITUD IS NOT NULL THEN 1 ELSE 0 END) AS con_lat FROM _test_backup");
$r = $check->fetch_assoc();
echo "Verificación backup: {$r['c']} filas, {$r['con_lat']} con LATITUD\n\n";

// ============================================================
// PASO 2: DROP + CREATE + INSERT (igual que guardar_reporte)
// ============================================================
echo "PASO 2: DROP + CREATE + INSERT...\n";
$db->query("DROP TABLE IF EXISTS vista_ubicaciones_optimizada");

$db->query("CREATE TABLE vista_ubicaciones_optimizada (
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
    INDEX idx_cct (CV_CCT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$db->query("INSERT INTO vista_ubicaciones_optimizada
    (CICLO, CV_CCT, NOMBRE, MUNICIPIO, LOCALIDAD, CONTROL, SUBCONTROL, TURNO, ZONA, AMBITO, NIVEL, SUBNIVEL, TIPO, MODALIDAD, CARRERA, MATRICULA, MATRICULA_HOMBRES, MATRICULA_MUJERES, DOCENTES, GRUPOS, ESCUELAS_INI, LATITUD, LONGITUD)
SELECT
    c.ciclo, c.CV_CCT,
    MAX(c.NOMBRE), MAX(c.MUNICIPIO), MAX(c.LOCALIDAD), MAX(c.CONTROL), MAX(c.SUBCONTROL),
    MAX(c.TURNO), MAX(c.ZONA), MAX(sic.ambito),
    c.NIVEL, c.SUBNIVEL, MAX(c.TIPO), MAX(c.MODALIDAD), c.CARRERA,
    SUM(CAST(IFNULL(c.`MATRICULA TOTAL`, 0) AS UNSIGNED)),
    SUM(CAST(IFNULL(c.`MATRICULA TOTAL HOMBRES`, 0) AS UNSIGNED)),
    SUM(CAST(IFNULL(c.`MATRICULA TOTAL MUJERES`, 0) AS UNSIGNED)),
    SUM(CAST(IFNULL(c.`DOCENTES TOTAL`, 0) AS UNSIGNED)),
    SUM(CAST(IFNULL(c.`GRUPOS TOTAL`, 0) AS UNSIGNED)),
    SUM(CAST(IFNULL(c.`ESCUELAS INICIO`, 0) AS UNSIGNED)),
    MAX(CAST(sic.lat AS DECIMAL(12,8))),
    MAX(CAST(sic.lng AS DECIMAL(12,8)))
FROM vista_reporte_6 c
LEFT JOIN (
    SELECT e_cct.valor AS cct,
           MAX(e_lat.valor) AS lat,
           MAX(e_lng.valor) AS lng,
           MAX(e_amb.valor) AS ambito
    FROM entidades e
    INNER JOIN cargas ca ON e.carga_id = ca.id
    INNER JOIN valores e_cct ON e_cct.entidad_id = e.id AND e_cct.atributo_id = 1
    LEFT JOIN valores e_lat ON e_lat.entidad_id = e.id AND e_lat.atributo_id = 42934
    LEFT JOIN valores e_lng ON e_lng.entidad_id = e.id AND e_lng.atributo_id = 42935
    LEFT JOIN valores e_amb ON e_amb.entidad_id = e.id AND e_amb.atributo_id = 42927
    WHERE ca.estado_id = 4 AND e.cuestionario_id = 50
    GROUP BY e_cct.valor
) sic ON sic.cct COLLATE utf8mb4_uca1400_ai_ci = c.CV_CCT COLLATE utf8mb4_uca1400_ai_ci
WHERE c.CV_CCT IS NOT NULL AND c.CV_CCT != ''
GROUP BY c.ciclo, c.CV_CCT, c.NIVEL, c.SUBNIVEL, c.CARRERA, c.TURNO, c.TIPO, c.MODALIDAD");
$filas = $db->affected_rows;
echo "INSERT: $filas filas\n";

// Verificar después del INSERT
$coords_despues_insert = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE LATITUD IS NOT NULL AND LATITUD != 0")->fetch_assoc()['c'];
echo "Tras INSERT (sin restaurar): $coords_despues_insert con coords\n\n";

// ============================================================
// PASO 3: RESTAURAR desde backup
// ============================================================
echo "PASO 3: Restaurando LAT/LONG/AMBITO desde backup...\n";
$db->query("UPDATE vista_ubicaciones_optimizada v
    INNER JOIN _test_backup b ON v.CV_CCT = b.CV_CCT
    SET v.LATITUD = b.LATITUD, v.LONGITUD = b.LONGITUD, v.AMBITO = b.AMBITO");
$restauradas = $db->affected_rows;
echo "Restauradas: $restauradas filas\n\n";

echo "=== DESPUÉS ===\n";
$total = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada")->fetch_assoc()['c'];
$coords = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE LATITUD IS NOT NULL AND LATITUD != 0")->fetch_assoc()['c'];
$ambito = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE AMBITO IS NOT NULL AND AMBITO != ''")->fetch_assoc()['c'];
echo "Total: $total | Con coords: $coords | Con ámbito: $ambito\n";

$db->query("DROP TEMPORARY TABLE _test_backup");
echo "</pre>";
