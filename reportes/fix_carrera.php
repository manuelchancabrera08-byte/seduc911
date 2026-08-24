<?php
$db_host = "srv689.hstgr.io";
$db_user = "u406857932_manuel";
$db_pass = "Seduc26!";
$db_name = "u406857932_f911";

$db = new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($db->connect_error) { echo "ERROR: ".$db->connect_error; exit; }
$db->set_charset("utf8mb4");

$tabla_ubi_opt = 'vista_ubicaciones_optimizada';

echo "=== Recreando $tabla_ubi_opt con CARRERA por fila ===\n";

// 1. Borrar tabla
$db->query("DROP TABLE IF EXISTS $tabla_ubi_opt");

// 2. Crear tabla nueva
$sql_create = "CREATE TABLE $tabla_ubi_opt (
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
    CARRERA VARCHAR(255) DEFAULT NULL,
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
    INDEX idx_ciclo (CICLO)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if (!$db->query($sql_create)) {
    echo "! Error creando tabla: " . $db->error . "\n";
    exit;
}
echo "  + Tabla creada\n";

// 3. Insertar datos desde vista_reporte_6 agrupando por (CV_CCT, NIVEL, SUBNIVEL, CARRERA, TURNO)
//    Cada fila del reporte 6 tiene sus propias matrículas, así que agrupamos solo las
//    dimensiones que no queremos duplicar
$sql_insert = "
INSERT INTO $tabla_ubi_opt
    (CICLO, CV_CCT, NOMBRE, MUNICIPIO, LOCALIDAD, CONTROL, SUBCONTROL, TURNO, ZONA, AMBITO, NIVEL, SUBNIVEL, CARRERA, MATRICULA, DOCENTES, GRUPOS, ESCUELAS_INI, LATITUD, LONGITUD)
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
    c.CARRERA,
    SUM(CAST(IFNULL(c.`MATRICULA TOTAL`, 0) AS UNSIGNED)) AS MATRICULA,
    SUM(CAST(IFNULL(c.`DOCENTES TOTAL`, 0) AS UNSIGNED)) AS DOCENTES,
    SUM(CAST(IFNULL(c.`GRUPOS TOTAL`, 0) AS UNSIGNED)) AS GRUPOS,
    SUM(CAST(IFNULL(c.`ESCUELAS INICIO`, 0) AS UNSIGNED)) AS ESCUELAS_INI,
    MAX(CAST(sic.lat AS DECIMAL(12,8))) AS LATITUD,
    MAX(CAST(sic.lng AS DECIMAL(12,8))) AS LONGITUD
FROM vista_reporte_6 c
LEFT JOIN (
    SELECT v_cct.valor AS cct,
           MAX(v_lat.valor) AS lat,
           MAX(v_lng.valor) AS lng,
           MAX(v_amb.valor) AS ambito
    FROM entidades e
    INNER JOIN cargas ca ON e.carga_id = ca.id
    INNER JOIN valores v_cct ON v_cct.entidad_id = e.id AND v_cct.atributo_id = 1
    LEFT JOIN valores v_lat ON v_lat.entidad_id = e.id AND v_lat.atributo_id = 41643
    LEFT JOIN valores v_lng ON v_lng.entidad_id = e.id AND v_lng.atributo_id = 41644
    LEFT JOIN valores v_amb ON v_amb.entidad_id = e.id AND v_amb.atributo_id = 41636
    WHERE ca.estado_id = 4
    GROUP BY v_cct.valor
) sic ON sic.cct COLLATE utf8mb4_uca1400_ai_ci = c.CV_CCT COLLATE utf8mb4_uca1400_ai_ci
WHERE c.CV_CCT IS NOT NULL AND c.CV_CCT != ''
  AND sic.lat IS NOT NULL AND sic.lat != '' AND sic.lat != '0'
  AND sic.lng IS NOT NULL AND sic.lng != '' AND sic.lng != '0'
GROUP BY c.ciclo, c.CV_CCT, c.NIVEL, c.SUBNIVEL, c.CARRERA, c.TURNO
";

if (!$db->query($sql_insert)) {
    echo "! Error insertando: " . $db->error . "\n";
    exit;
}
$filas = $db->affected_rows;
echo "  + $filas filas insertadas (1 fila por CCT+NIVEL+SUBNIVEL+CARRERA+TURNO)\n";

// Verificaciones
echo "\n=== Verificación 04EIT0003U (debería tener 12 filas: 11 LIC + 1 POS) ===\n";
$res = $db->query("SELECT ID, CV_CCT, NIVEL, SUBNIVEL, CARRERA, MATRICULA, DOCENTES, GRUPOS FROM $tabla_ubi_opt WHERE CV_CCT = '04EIT0003U' ORDER BY NIVEL, CARRERA");
if ($res) {
    $count = 0;
    while($row = $res->fetch_assoc()) {
        $count++;
        echo "  {$row['NIVEL']} | {$row['SUBNIVEL']} | '".($row['CARRERA']??'NULL')."' | MAT={$row['MATRICULA']} | DOC={$row['DOCENTES']} | GRUPOS={$row['GRUPOS']}\n";
    }
    echo "  Total filas para 04EIT0003U: $count\n";
}

echo "\n=== Verificación 04ETC0001B (debería tener 5 filas TECNOLÓGICO) ===\n";
$res = $db->query("SELECT CV_CCT, NIVEL, SUBNIVEL, CARRERA, MATRICULA, DOCENTES, GRUPOS FROM $tabla_ubi_opt WHERE CV_CCT = '04ETC0001B' ORDER BY CARRERA");
if ($res) while($row = $res->fetch_assoc()) {
    echo "  {$row['NIVEL']} | {$row['SUBNIVEL']} | '".($row['CARRERA']??'NULL')."' | MAT={$row['MATRICULA']} | DOC={$row['DOCENTES']} | GRUPOS={$row['GRUPOS']}\n";
}

echo "\n=== Conteo total ===\n";
$res = $db->query("SELECT COUNT(*) AS total, SUM(CASE WHEN CARRERA IS NOT NULL AND CARRERA != '' THEN 1 ELSE 0 END) AS con_carrera, COUNT(DISTINCT CARRERA) AS distintas FROM $tabla_ubi_opt");
if ($res) {
    $row = $res->fetch_assoc();
    echo "  total={$row['total']} | con_carrera={$row['con_carrera']} | distintas_carreras={$row['distintas']}\n";
}

// Borrar cache
$cache = sys_get_temp_dir() . '/ubi_escuelas_raw_4.json.gz';
if (file_exists($cache)) { unlink($cache); echo "\n=== Cache borrado ===\n"; }

echo "\nListo!\n";
?>
