<?php
echo "TEST DE DIAGNOSTICO\n";
echo "===================\n";
echo "PHP Version: " . PHP_VERSION . "\n";
echo "OPcache: " . (function_exists('opcache_reset') ? "si" : "no") . "\n";

$db_host = "srv689.hstgr.io";
$db_user = "u406857932_manuel";
$db_pass = "Seduc26!";
$db_name = "u406857932_f911";

$cn = new mysqli($db_host, $db_user, $db_pass, $db_name);
if($cn->connect_error) {
    echo "ERROR DB: " . $cn->connect_error . "\n";
    exit;
}
echo "DB Conectada OK\n";

$check = $cn->query("SHOW TABLES LIKE 'vista_ubicaciones_optimizada'");
if($check && $check->num_rows > 0) {
    $count = $cn->query("SELECT COUNT(*) AS total, COUNT(CASE WHEN LATITUD IS NOT NULL AND LATITUD != 0 THEN 1 END) AS con_coords FROM vista_ubicaciones_optimizada");
    $row = $count->fetch_assoc();
    echo "Tabla OK: total=" . $row['total'] . " con_coords=" . $row['con_coords'] . "\n";
} else {
    echo "Tabla NO EXISTE\n";
}

$cn->close();
