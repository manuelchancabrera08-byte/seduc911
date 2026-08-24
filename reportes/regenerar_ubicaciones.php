<?php
// Verificar y regenerar vista_ubicaciones_optimizada
include __DIR__ . "/../includes/conexion.php";

echo "<h2>Estado actual</h2><pre>";
$count = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada")->fetch_assoc()['c'];
$coords = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE LATITUD IS NOT NULL AND LATITUD != 0")->fetch_assoc()['c'];
echo "vista_ubicaciones_optimizada: $count filas, $coords con coordenadas\n";

// Verificar si los datos SIC existen
$sic_count = $db->query("SELECT COUNT(DISTINCT e.id) AS e, COUNT(DISTINCT v.entidad_id) AS v 
    FROM entidades e 
    INNER JOIN cargas ca ON e.carga_id = ca.id
    INNER JOIN valores v ON v.entidad_id = e.id
    WHERE e.cuestionario_id = 50
      AND v.atributo_id IN (43178, 42934, 42935, 42927)")->fetch_assoc();
echo "Entidades SIC (cuest 50) con valores en atributos 43178/42934/42935/42927: " . ($sic_count['v'] ?? 0) . "\n";

// Verificar cargas completadas
$cargas = $db->query("SELECT COUNT(*) AS c, MAX(fecha_fin) AS f FROM cargas WHERE cuestionario_id = 50 AND estado = 'completado'")->fetch_assoc();
echo "Cargas SIC completadas: " . ($cargas['c'] ?? 0) . ", última: " . ($cargas['f'] ?? 'N/A') . "\n";

// Verificar vista_reporte_6 existe
$vr6 = $db->query("SHOW TABLES LIKE 'vista_reporte_6'");
echo "vista_reporte_6 existe: " . ($vr6->num_rows > 0 ? 'SÍ' : 'NO') . "\n";
if ($vr6->num_rows > 0) {
    $vr6_count = $db->query("SELECT COUNT(*) AS c FROM vista_reporte_6")->fetch_assoc()['c'];
    echo "vista_reporte_6 filas: $vr6_count\n";
}
echo "</pre>";

echo "<h2>Regenerando vista_ubicaciones_optimizada...</h2><pre>";
error_reporting(E_ALL);
ini_set('display_errors', 1);
set_time_limit(600);
ini_set('memory_limit', '512M');

// DROP + CREATE + INSERT (igual que resumenestadistico.php)
$t0 = microtime(true);
$db->query("DROP TABLE IF EXISTS vista_ubicaciones_optimizada");
echo "DROP: " . round(microtime(true) - $t0, 2) . "s\n";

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

$t0 = microtime(true);
if (!$db->query($sql_create)) {
    die("ERROR CREATE: " . $db->error . "\n");
}
echo "CREATE: " . round(microtime(true) - $t0, 2) . "s\n";

if ($db->query("SHOW TABLES LIKE 'vista_reporte_6'")->num_rows == 0) {
    die("ERROR: vista_reporte_6 no existe. Ejecuta guardar_reporte.php primero.\n");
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

$t0 = microtime(true);
if (!$db->query($sql_insert)) {
    die("ERROR INSERT: " . $db->error . "\n");
}
$filas = $db->affected_rows;
echo "INSERT: $filas filas en " . round(microtime(true) - $t0, 2) . "s\n";

echo "</pre>";

echo "<h2>Resultado final</h2><pre>";
$count = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada")->fetch_assoc()['c'];
$coords = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE LATITUD IS NOT NULL AND LATITUD != 0")->fetch_assoc()['c'];
$ambito = $db->query("SELECT COUNT(*) AS c FROM vista_ubicaciones_optimizada WHERE AMBITO IS NOT NULL AND AMBITO != ''")->fetch_assoc()['c'];
echo "Total: $count filas | Con coordenadas: $coords | Con ámbito: $ambito\n";

$sample = $db->query("SELECT CV_CCT, NOMBRE, LATITUD, LONGITUD, AMBITO, MATRICULA FROM vista_ubicaciones_optimizada WHERE LATITUD IS NOT NULL AND LATITUD != 0 ORDER BY CV_CCT LIMIT 5");
if ($sample && $sample->num_rows > 0) {
    echo "\nMuestra con coordenadas:\n";
    echo "CV_CCT | NOMBRE | LATITUD | LONGITUD | AMBITO | MATRICULA\n";
    while ($r = $sample->fetch_assoc()) {
        echo str_pad($r['CV_CCT'], 12) . " | " .
             str_pad(mb_substr($r['NOMBRE'], 0, 25), 25) . " | " .
             str_pad($r['LATITUD'], 10) . " | " .
             str_pad($r['LONGITUD'], 10) . " | " .
             str_pad($r['AMBITO'] ?? '-', 8) . " | " .
             $r['MATRICULA'] . "\n";
    }
} else {
    echo "\n⚠️ No hay filas con coordenadas. El LEFT JOIN con SIC no encontró datos.\n";
    echo "Esto puede deberse a que el cuestionario 50 no tiene datos SIC cargados.\n";
}
echo "</pre>";

$db->close();
