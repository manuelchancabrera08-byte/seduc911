<?php

session_start();

class OptionsCache {
    private static $cache_dir;
    private static $ttl = 300;
    private static $marker_file;
    private static $cleanup_probability = 0.01;

    public static function init() {
        self::$cache_dir = sys_get_temp_dir();
        self::$marker_file = self::$cache_dir . '/opts_cache_marker.json';
        self::maybeCleanup();
    }

    public static function get($key) {
        $cache_file = self::$cache_dir . '/' . $key . '.json.gz';
        if(!file_exists($cache_file)) return false;
        
        $mtime = filemtime($cache_file);
        if((time() - $mtime) > self::$ttl) return false;
        
        if(self::isStale($mtime)) return false;
        
        $content = file_get_contents($cache_file);
        if($content === false) return false;
        
        return gzdecode($content);
    }

    public static function set($key, $data) {
        $cache_file = self::$cache_dir . '/' . $key . '.json.gz';
        $json = json_encode($data);
        $compressed = gzencode($json, 6);
        
        $temp_file = $cache_file . '.tmp';
        $written = file_put_contents($temp_file, $compressed, LOCK_EX);
        if($written === false) return false;
        
        if(!rename($temp_file, $cache_file)) {
            @unlink($temp_file);
            return false;
        }
        
        return true;
    }

    public static function clearAll() {
        $pattern = self::$cache_dir . '/opts_cache_get_*.json.gz';
        foreach(glob($pattern) as $file) {
            @unlink($file);
        }
        self::updateMarker();
    }

    public static function updateMarker() {
        $marker = ['last_updated' => time()];
        file_put_contents(self::$marker_file, json_encode($marker), LOCK_EX);
    }

    private static function isStale($cache_mtime) {
        if (!file_exists(self::$marker_file)) {
            $result = @file_put_contents(self::$marker_file, json_encode(['last_updated' => 0]), LOCK_EX);
            if ($result === false) {
                clearstatcache(true, self::$marker_file);
                if (!file_exists(self::$marker_file)) {
                    return false;
                }
            }
            return true;
        }
        
        $marker_content = file_get_contents(self::$marker_file);
        if($marker_content === false) return false;
        
        $marker = json_decode($marker_content, true);
        if(!$marker || !isset($marker['last_updated'])) return false;
        
        return $cache_mtime < $marker['last_updated'];
    }

    private static function maybeCleanup() {
        if(mt_rand(1, 100) > (self::$cleanup_probability * 100)) return;
        
        $cutoff = time() - self::$ttl;
        $pattern = self::$cache_dir . '/opts_cache_get_*.json.gz';
        
        foreach(glob($pattern) as $file) {
            if(filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }
}

OptionsCache::init();

include(__DIR__ . "/../includes/conexion.php");

header('Content-Type: application/json');

$es_admin = isset($_SESSION['es_admin']) && $_SESSION['es_admin'] == 1;
$usuario_estado_id = $_SESSION['estado_id'] ?? null;

$params_key = md5(serialize($_GET)) . '_' . ($es_admin ? 'admin' : 'user_' . $usuario_estado_id);
$cache_key = 'opts_cache_get_' . $params_key;
$cached = OptionsCache::get($cache_key);

if($cached !== false) {
    echo $cached;
    exit;
}

$response = [];

if($es_admin) {
    $estados_q = $db->query("SELECT DISTINCT e.id, e.nombre 
                              FROM estados e 
                              JOIN cargas c ON e.id = c.estado_id 
                              JOIN entidades ent ON c.id = ent.carga_id 
                              GROUP BY e.id, e.nombre 
                              HAVING COUNT(DISTINCT ent.id) > 0 
                              ORDER BY e.nombre");
    $response['estados'] = [];
    while($r = $estados_q->fetch_assoc()) {
        $response['estados'][] = ['id' => $r['id'], 'nombre' => $r['nombre']];
    }
} else {
    $estado_filtro = $usuario_estado_id;
    $estados_q = $db->query("SELECT DISTINCT e.id, e.nombre 
                              FROM estados e 
                              WHERE e.id = $estado_filtro");
    $response['estados'] = [];
    while($r = $estados_q->fetch_assoc()) {
        $response['estados'][] = ['id' => $r['id'], 'nombre' => $r['nombre']];
    }
}

if(isset($_GET['estado'])) {
    $estado = (int)$_GET['estado'];
    $cuest_q = $db->query("SELECT DISTINCT cu.id, cu.nombre 
                            FROM cuestionarios cu 
                            JOIN cargas c ON cu.id = c.cuestionario_id 
                            JOIN entidades ent ON c.id = ent.carga_id 
                            WHERE c.estado_id = $estado 
                            GROUP BY cu.id, cu.nombre 
                            HAVING COUNT(DISTINCT ent.id) > 0 
                            ORDER BY cu.nombre");
    $response['cuestionarios'] = [];
    while($r = $cuest_q->fetch_assoc()) {
        $response['cuestionarios'][] = ['id' => $r['id'], 'nombre' => $r['nombre']];
    }
}

if(isset($_GET['estado']) && isset($_GET['cuestionario'])) {
    $estado = (int)$_GET['estado'];
    $cuestionario = (int)$_GET['cuestionario'];
    $ciclos_q = $db->query("SELECT DISTINCT ci.id, ci.nombre 
                             FROM ciclos ci 
                             JOIN cargas c ON ci.id = c.ciclo_id 
                             JOIN entidades ent ON c.id = ent.carga_id 
                             WHERE c.estado_id = $estado AND c.cuestionario_id = $cuestionario 
                             GROUP BY ci.id, ci.nombre 
                             HAVING COUNT(DISTINCT ent.id) > 0 
                             ORDER BY ci.posicion DESC");
    $response['ciclos'] = [];
    while($r = $ciclos_q->fetch_assoc()) {
        $response['ciclos'][] = ['id' => $r['id'], 'nombre' => $r['nombre']];
    }
}

if(isset($_GET['estado']) && isset($_GET['cuestionario']) && isset($_GET['ciclo'])) {
    $estado = (int)$_GET['estado'];
    $cuestionario = (int)$_GET['cuestionario'];
    $ciclo = (int)$_GET['ciclo'];
    $periodos_q = $db->query("SELECT DISTINCT p.id, p.nombre 
                               FROM periodos p 
                               JOIN cargas c ON p.id = c.periodo_id 
                               JOIN entidades ent ON c.id = ent.carga_id 
                               WHERE c.estado_id = $estado AND c.cuestionario_id = $cuestionario AND c.ciclo_id = $ciclo 
                               GROUP BY p.id, p.nombre 
                               HAVING COUNT(DISTINCT ent.id) > 0 
                               ORDER BY p.id");
    $response['periodos'] = [];
    while($r = $periodos_q->fetch_assoc()) {
        $response['periodos'][] = ['id' => $r['id'], 'nombre' => $r['nombre']];
    }
}

if(isset($_GET['ciclo'])) {
    $ciclo = (int)$_GET['ciclo'];
    $estados_q = $db->query("SELECT DISTINCT e.id, e.nombre 
                              FROM estados e 
                              JOIN cargas c ON e.id = c.estado_id 
                              JOIN entidades ent ON c.id = ent.carga_id 
                              WHERE c.ciclo_id = $ciclo 
                              GROUP BY e.id, e.nombre 
                              HAVING COUNT(DISTINCT ent.id) > 0 
                              ORDER BY e.nombre");
    $response['estados'] = [];
    while($r = $estados_q->fetch_assoc()) {
        $response['estados'][] = ['id' => $r['id'], 'nombre' => $r['nombre']];
    }
}

if($es_admin && !isset($_GET['estado']) && !isset($_GET['ciclo'])) {
    $ciclos_q = $db->query("SELECT DISTINCT ci.id, ci.nombre 
                              FROM ciclos ci 
                              JOIN cargas c ON ci.id = c.ciclo_id 
                              JOIN entidades ent ON c.id = ent.carga_id 
                              GROUP BY ci.id, ci.nombre 
                              HAVING COUNT(DISTINCT ent.id) > 0 
                              ORDER BY ci.posicion DESC");
    $response['ciclos'] = [];
    while($r = $ciclos_q->fetch_assoc()) {
        $response['ciclos'][] = ['id' => $r['id'], 'nombre' => $r['nombre']];
    }
}

OptionsCache::set($cache_key, $response);
echo json_encode($response);
?>