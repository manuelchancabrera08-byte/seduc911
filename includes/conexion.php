<?php
if(defined('DB_CONNECTED')) return;
define('DB_CONNECTED', true);

$db = new mysqli("srv689.hstgr.io", "u406857932_manuel", "Seduc26!", "u406857932_f911");
if ($db->connect_error) {
    die("Error de conexión: " . $db->connect_error);
}
$db->set_charset("utf8mb4");
?>
