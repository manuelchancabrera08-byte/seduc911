<?php
include __DIR__ . "/../includes/conexion.php";

echo "<pre>";
set_time_limit(600);
ini_set('memory_limit', '512M');

echo "=== ANTES ===\n";
$total = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada")->fetch_assoc()['c'];
$coords = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE LATITUD IS NOT NULL AND LATITUD != 0")->fetch_assoc()['c'];
$ambito = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE AMBITO IS NOT NULL AND AMBITO != ''")->fetch_assoc()['c'];
echo "Total: $total | Con coords: $coords | Con ámbito: $ambito\n\n";

// ============= SIMULAR GUARDAR_REPORTE =============
echo "=== SIMULACIÓN DE GUARDAR_REPORTE ===\n\n";

// Paso 1: Backup
echo "1. Backup SIC...\n";
$db->query("DROP TEMPORARY TABLE IF EXISTS _ubi_opt_backup");
$db->query("CREATE TEMPORARY TABLE _ubi_opt_backup (
    CV_CCT VARCHAR(20) PRIMARY KEY,
    LATITUD DECIMAL(12,8),
    LONGITUD DECIMAL(12,8),
    AMBITO  VARCHAR(50)
) ENGINE=Memory DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("INSERT IGNORE INTO _ubi_opt_backup (CV_CCT, LATITUD, LONGITUD, AMBITO)
    SELECT CV_CCT, LATITUD, LONGITUD, AMBITO
    FROM vista_ubicaciones_optimizada
    WHERE LATITUD IS NOT NULL OR LONGITUD IS NOT NULL OR AMBITO IS NOT NULL");
$backup = $db->affected_rows;
echo "   Backup: $backup filas\n\n";

// Paso 2: DROP + CREATE + INSERT (sin LAT/LONG/AMBITO)
echo "2. DROP + CREATE + INSERT (sin tocar SIC)...\n";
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
    LONGITUD DECIMAL(12,8)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->query("INSERT INTO vista_ubicaciones_optimizada
    (CICLO, CV_CCT, NOMBRE, MUNICIPIO, LOCALIDAD, CONTROL, SUBCONTROL, TURNO, ZONA, NIVEL, SUBNIVEL, TIPO, MODALIDAD, CARRERA, MATRICULA, MATRICULA_HOMBRES, MATRICULA_MUJERES, DOCENTES, GRUPOS, ESCUELAS_INI)
SELECT
    c.ciclo, c.CV_CCT,
    MAX(c.NOMBRE), MAX(c.MUNICIPIO), MAX(c.LOCALIDAD), MAX(c.CONTROL), MAX(c.SUBCONTROL),
    MAX(c.TURNO), MAX(c.ZONA),
    c.NIVEL, c.SUBNIVEL, MAX(c.TIPO), MAX(c.MODALIDAD), c.CARRERA,
    SUM(CAST(IFNULL(c.`MATRICULA TOTAL`, 0) AS UNSIGNED)),
    SUM(CAST(IFNULL(c.`MATRICULA TOTAL HOMBRES`, 0) AS UNSIGNED)),
    SUM(CAST(IFNULL(c.`MATRICULA TOTAL MUJERES`, 0) AS UNSIGNED)),
    SUM(CAST(IFNULL(c.`DOCENTES TOTAL`, 0) AS UNSIGNED)),
    SUM(CAST(IFNULL(c.`GRUPOS TOTAL`, 0) AS UNSIGNED)),
    SUM(CAST(IFNULL(c.`ESCUELAS INICIO`, 0) AS UNSIGNED))
FROM vista_reporte_6 c
WHERE c.CV_CCT IS NOT NULL AND c.CV_CCT != ''
GROUP BY c.ciclo, c.CV_CCT, c.NIVEL, c.SUBNIVEL, c.CARRERA, c.TURNO, c.TIPO, c.MODALIDAD");
$inserted = $db->affected_rows;
echo "   INSERT: $inserted filas (sin SIC)\n";

$coords_despues = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE LATITUD IS NOT NULL AND LATITUD != 0")->fetch_assoc()['c'];
echo "   Con coords tras INSERT (esperamos 0): $coords_despues\n\n";

// Paso 3: UPDATE restaurar
echo "3. Restaurar LAT/LONG/AMBITO desde backup...\n";
$ok = $db->query("UPDATE vista_ubicaciones_optimizada v
    INNER JOIN _ubi_opt_backup b ON v.CV_CCT = b.CV_CCT
    SET v.LATITUD = b.LATITUD, v.LONGITUD = b.LONGITUD, v.AMBITO = b.AMBITO");
$restored = $db->affected_rows;
echo "   Restauradas: $restored filas (error: " . ($db->error ?? 'ninguno') . ")\n\n";

echo "=== DESPUÉS ===\n";
$total = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada")->fetch_assoc()['c'];
$coords = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE LATITUD IS NOT NULL AND LATITUD != 0")->fetch_assoc()['c'];
$ambito = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE AMBITO IS NOT NULL AND AMBITO != ''")->fetch_assoc()['c'];
echo "Total: $total | Con coords: $coords | Con ámbito: $ambito\n";

$db->query("DROP TEMPORARY TABLE _ubi_opt_backup");
echo "</pre>";
