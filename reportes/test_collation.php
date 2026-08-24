<?php
include __DIR__ . "/../includes/conexion.php";

echo "<pre>";
set_time_limit(600);
ini_set('memory_limit', '512M');

// Backup
$db->query("DROP TEMPORARY TABLE IF EXISTS _test_backup");
$db->query("CREATE TEMPORARY TABLE _test_backup (
    CV_CCT VARCHAR(20) PRIMARY KEY,
    LATITUD DECIMAL(12,8),
    LONGITUD DECIMAL(12,8),
    AMBITO  VARCHAR(50)
) ENGINE=Memory CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

// Llenar de muestra
$db->query("INSERT INTO _test_backup VALUES ('04DPR0001S', 19.77, -90.41, 'RURAL')");
echo "Insertado en _test_backup: " . $db->affected_rows . "\n";

// DROP + CREATE + INSERT
$db->query("DROP TABLE IF EXISTS vista_ubicaciones_optimizada");
$db->query("CREATE TABLE vista_ubicaciones_optimizada (
    ID INT AUTO_INCREMENT PRIMARY KEY,
    CV_CCT VARCHAR(20),
    LATITUD DECIMAL(12,8),
    LONGITUD DECIMAL(12,8),
    AMBITO VARCHAR(50)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$db->query("INSERT INTO vista_ubicaciones_optimizada (CV_CCT, LATITUD, LONGITUD, AMBITO) VALUES ('04DPR0001S', NULL, NULL, NULL)");
echo "Insertado en nueva tabla: " . $db->affected_rows . "\n";

// Intentar el UPDATE
$db->query("UPDATE vista_ubicaciones_optimizada v
    INNER JOIN _test_backup b ON v.CV_CCT = b.CV_CCT
    SET v.LATITUD = b.LATITUD, v.LONGITUD = b.LONGITUD, v.AMBITO = b.AMBITO");
echo "UPDATE affected_rows: " . $db->affected_rows . "\n";
echo "UPDATE error: " . ($db->error ?? 'ninguno') . "\n";

// Verificar collation
$r = $db->query("SHOW CREATE TABLE vista_ubicaciones_optimizada")->fetch_assoc();
echo "\nDefinición de la tabla nueva:\n" . $r['Create Table'] . "\n";

$r = $db->query("SHOW CREATE TABLE _test_backup")->fetch_assoc();
echo "\nDefinición de _test_backup:\n" . $r['Create Table'] . "\n";
