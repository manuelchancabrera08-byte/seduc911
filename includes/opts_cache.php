<?php
if(defined('OPTIONS_CACHE_LOADED')) return;
define('OPTIONS_CACHE_LOADED', true);

include __DIR__ . "/conexion.php";

$cache_file = sys_get_temp_dir() . '/opts_cache_911.json';
$cache_ttl = 300;

if(file_exists($cache_file) && (time() - filemtime($cache_file) < $cache_ttl)) {
    $cached = json_decode(file_get_contents($cache_file), true);
    if($cached) {
        $ciclos = $cached['ciclos'] ?? [];
        $periodos = $cached['periodos'] ?? [];
        $estados = $cached['estados'] ?? [];
        $cuestionarios = $cached['cuestionarios'] ?? [];
        return;
    }
}

$ciclos = [];
$res = $db->query("SELECT id, nombre, posicion FROM ciclos ORDER BY posicion ASC");
if($res) while($r = $res->fetch_assoc()) $ciclos[] = $r;

$periodos = [];
$res = $db->query("SELECT id, nombre FROM periodos ORDER BY id");
if($res) while($r = $res->fetch_assoc()) $periodos[] = $r;

$estados = [];
$res = $db->query("SELECT id, nombre FROM estados ORDER BY id");
if($res) while($r = $res->fetch_assoc()) $estados[] = $r;

$cuestionarios = [];
$res = $db->query("SELECT DISTINCT nombre, MIN(id) as id FROM cuestionarios GROUP BY nombre ORDER BY nombre");
if($res) while($r = $res->fetch_assoc()) $cuestionarios[] = $r;

$cache_data = [
    'ciclos' => $ciclos,
    'periodos' => $periodos,
    'estados' => $estados,
    'cuestionarios' => $cuestionarios,
    'generated' => time()
];

@file_put_contents($cache_file, json_encode($cache_data, JSON_UNESCAPED_UNICODE));
?>