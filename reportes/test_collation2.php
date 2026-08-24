<?php
include __DIR__ . "/../includes/conexion.php";

echo "<pre>";
set_time_limit(600);
ini_set('memory_limit', '512M');

// Verificar collation por defecto del schema
$r = $db->query("SHOW VARIABLES LIKE 'character_set_database'")->fetch_assoc();
echo "character_set_database: {$r['Value']}\n";
$r = $db->query("SHOW VARIABLES LIKE 'collation_database'")->fetch_assoc();
echo "collation_database: {$r['Value']}\n\n";

// Crear tabla InnoDB con collation default
$db->query("DROP TABLE IF EXISTS _test1");
$db->query("CREATE TABLE _test1 (CV_CCT VARCHAR(20) PRIMARY KEY, VAL DECIMAL(10,2)) ENGINE=InnoDB");
$r = $db->query("SHOW CREATE TABLE _test1")->fetch_assoc();
echo "InnoDB (sin collation): " . preg_match('/COLLATE=(\S+)/', $r['Create Table'], $m) ? $m[1] : 'sin collation' . "\n";

// Crear tabla MEMORY con collation default
$db->query("DROP TEMPORARY TABLE IF EXISTS _test2");
$db->query("CREATE TEMPORARY TABLE _test2 (CV_CCT VARCHAR(20) PRIMARY KEY, VAL DECIMAL(10,2)) ENGINE=Memory");
$r = $db->query("SHOW CREATE TABLE _test2")->fetch_assoc();
echo "MEMORY: " . preg_match('/COLLATE=(\S+)/', $r['Create Table'], $m) ? $m[1] : 'sin collation' . "\n\n";

// Insertar datos
$db->query("INSERT INTO _test1 VALUES ('AAA', 1.0), ('BBB', 2.0)");
$db->query("INSERT INTO _test2 VALUES ('AAA', 100.0)");

// Intentar UPDATE con JOIN
$db->query("UPDATE _test1 t1 INNER JOIN _test2 t2 ON t1.CV_CCT = t2.CV_CCT SET t1.VAL = t2.VAL");
echo "UPDATE InnoDB JOIN MEMORY: affected_rows={$db->affected_rows}, error='" . ($db->error ?? 'ninguno') . "'\n";

$r = $db->query("SELECT * FROM _test1");
while ($row = $r->fetch_assoc()) {
    echo "  {$row['CV_CCT']}: {$row['VAL']}\n";
}

$db->query("DROP TABLE IF EXISTS _test1");
$db->query("DROP TEMPORARY TABLE IF EXISTS _test2");
