<?php
/**
 * regenerar_concentrado.php
 *
 * Regenera el concentrado general (reporte 6) llamando al endpoint
 * guardar_reporte.php con la opción solo_regenerar=true.
 *
 * CÓMO USAR:
 * 1. Subir este archivo a la carpeta f911/concentrados/ en Hostinger
 * 2. Abrir en el navegador: https://tudominio.com/f911/concentrados/regenerar_concentrado.php
 * 3. Verás el resultado en pantalla
 * 4. Después de la regeneración exitosa, ELIMINAR este archivo
 *
 * NOTA: Este script requiere autenticación (auth.php). Si tu sesión no está activa,
 *       la regeneración fallará. En ese caso, accede primero al sistema y luego ejecuta.
 */

set_time_limit(600);
ini_set('memory_limit', '512M');
header('Content-Type: text/html; charset=utf-8');

echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><title>Regenerar Concentrado General</title>";
echo "<style>
body{font-family:monospace;padding:20px;background:#1e1e1e;color:#d4d4d4;line-height:1.5}
h1{color:#4ec9b0}h2{color:#569cd6;margin-top:30px;border-bottom:1px solid #444;padding-bottom:5px}
.ok{color:#4ec9b0}.err{color:#f48771}.warn{color:#dcdcaa}.info{color:#9cdcfe}
pre{background:#252526;padding:10px;border-radius:4px;overflow-x:auto;white-space:pre-wrap}
table{border-collapse:collapse;margin:10px 0}
td,th{border:1px solid #555;padding:6px 12px;text-align:left}
th{background:#2d2d2d}
</style></head><body>";
echo "<h1>🔄 Regenerador del Concentrado General (Reporte 6)</h1>";

include __DIR__ . "/../includes/conexion.php";
include __DIR__ . "/../includes/auth.php";

if(!isset($db) || $db->connect_error) {
    die("<p class='err'>❌ Error de conexión: " . ($db->connect_error ?? 'desconocido') . "</p></body></html>");
}

$REPORTE_ID = 6;

// ============================================================
// PASO 1: Verificar estado actual
// ============================================================
echo "<h2>📊 Estado actual antes de regenerar</h2>";

$res = $db->query("SELECT COUNT(*) AS c, MIN(CREATE_TIME) AS creada FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'temp_rep_6_concentrado_general'");
$row = $res->fetch_assoc();
$tabla_vieja_creada = $row['creada'] ?? 'NO EXISTE';
$tabla_vieja_count = $row['c'] > 0 ? $db->query("SELECT COUNT(*) AS c FROM temp_rep_6_concentrado_general")->fetch_assoc()['c'] : 0;
echo "<p>Tabla <code>temp_rep_6_concentrado_general</code>: " . ($row['c'] > 0 ? "EXISTE" : "NO EXISTE") . " | Creada: <span class='info'>$tabla_vieja_creada</span> | Filas: $tabla_vieja_count</p>";

$res = $db->query("SELECT COUNT(*) AS c FROM vista_rep_6_concentrado_general");
$row = $res->fetch_assoc();
$vista_count = $row['c'] ?? 0;
echo "<p>Vista <code>vista_rep_6_concentrado_general</code>: " . ($vista_count > 0 ? "EXISTE" : "NO EXISTE") . " | Filas: $vista_count</p>";

$res = $db->query("SELECT COUNT(*) AS c FROM vista_rep_6_concentrado_general WHERE CV_CCT IS NULL OR CV_CCT = ''");
$row = $res->fetch_assoc();
$viejos_null = $row['c'];
echo "<p>Filas con CV_CCT NULL/vacío en la vista actual: <span class='warn'>$viejos_null</span></p>";

echo "<h3>Valentin GOMEZ FARIAS - estado actual</h3>";
$res = $db->query("SELECT ID_Registro, CV_CCT, NOMBRE, MUNICIPIO, LOCALIDAD FROM vista_rep_6_concentrado_general WHERE NOMBRE = 'VALENTIN GOMEZ FARIAS' AND MUNICIPIO = 'CALKINÍ' AND LOCALIDAD = 'ISLA ARENA'");
$count_v = 0;
while($r = $res->fetch_assoc()) {
    $count_v++;
    $cct = $r['CV_CCT'] ?? 'NULL';
    $class = ($cct === 'NULL' || $cct === '') ? 'err' : 'ok';
    echo "<p>  ID={$r['ID_Registro']} | CCT=<span class='$class'>$cct</span> | {$r['NOMBRE']} | {$r['MUNICIPIO']} | {$r['LOCALIDAD']}</p>";
}
echo "<p>Total Valentin en Isla Arena: $count_v</p>";

echo "<h3>SOR JUANA INES DE LA CRUZ - estado actual</h3>";
$res = $db->query("SELECT ID_Registro, CV_CCT FROM vista_rep_6_concentrado_general WHERE NOMBRE = 'SOR JUANA INES DE LA CRUZ' AND MUNICIPIO = 'CALKINÍ' AND LOCALIDAD = 'ISLA ARENA'");
$count_s = 0;
while($r = $res->fetch_assoc()) {
    $count_s++;
    echo "<p>  ID={$r['ID_Registro']} | CCT={$r['CV_CCT']}</p>";
}
echo "<p>Total SOR JUANA en Isla Arena: $count_s (debe ser 1)</p>";

// ============================================================
// PASO 2: Llamar al endpoint guardar_reporte.php
// ============================================================
echo "<h2>🔧 Ejecutando regeneración...</h2>";

$url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http")
     . "://" . $_SERVER['HTTP_HOST']
     . dirname($_SERVER['SCRIPT_NAME']) . "/guardar_reporte.php";

// Construir el payload como lo haría el frontend
$payload = json_encode([
    'solo_regenerar' => true,
    'reporte_id' => $REPORTE_ID
]);

echo "<p>Llamando a: <code>$url</code></p>";
echo "<p>Payload: <code>$payload</code></p>";

// Inicializar cURL
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Content-Length: ' . strlen($payload)
    ],
    CURLOPT_COOKIE => isset($_SERVER['HTTP_COOKIE']) ? $_SERVER['HTTP_COOKIE'] : '',
    CURLOPT_TIMEOUT => 600,
    CURLOPT_FOLLOWLOCATION => true
]);

echo "<h3>Ejecutando cURL...</h3>";
$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_error = curl_error($ch);
curl_close($ch);

echo "<p>HTTP code: $http_code</p>";
if($curl_error) {
    echo "<p class='err'>cURL error: $curl_error</p>";
}
echo "<p>Respuesta del servidor:</p>";
echo "<pre>" . htmlspecialchars(substr($response, 0, 2000)) . "</pre>";

$result = json_decode($response, true);
if($result && isset($result['status'])) {
    if($result['status'] === 'success') {
        echo "<p class='ok'>✅ ¡Regeneración exitosa!</p>";
    } else {
        echo "<p class='err'>❌ Error en la regeneración: " . htmlspecialchars($result['message'] ?? 'desconocido') . "</p>";
    }
} else {
    echo "<p class='warn'>⚠️ No se pudo parsear la respuesta. La regeneración pudo haber fallado o el endpoint no devolvió JSON.</p>";
}

// ============================================================
// PASO 3: Verificar estado después
// ============================================================
echo "<h2>✅ Verificación POST-regeneración</h2>";

clearstatcache();
$res = $db->query("SELECT COUNT(*) AS c, MIN(CREATE_TIME) AS creada FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'temp_rep_6_concentrado_general'");
$row = $res->fetch_assoc();
$tabla_nueva_creada = $row['creada'] ?? 'NO EXISTE';
$tabla_nueva_count = $row['c'] > 0 ? $db->query("SELECT COUNT(*) AS c FROM temp_rep_6_concentrado_general")->fetch_assoc()['c'] : 0;

echo "<p>Tabla <code>temp_rep_6_concentrado_general</code>:</p>";
echo "<ul>";
echo "<li>Antes: creada=$tabla_vieja_creada</li>";
echo "<li>Después: creada=<span class='info'>$tabla_nueva_creada</span> " . ($tabla_nueva_creada !== $tabla_vieja_creada ? "<span class='ok'>(cambió)</span>" : "<span class='err'>(NO cambió)</span>") . "</li>";
echo "<li>Filas: $tabla_nueva_count (antes: $tabla_vieja_count)</li>";
echo "</ul>";

$res = $db->query("SELECT COUNT(*) AS c FROM vista_rep_6_concentrado_general");
$row = $res->fetch_assoc();
$vista_nueva_count = $row['c'];
echo "<p>Vista: $vista_nueva_count filas (antes: $vista_count)</p>";

$res = $db->query("SELECT COUNT(*) AS c FROM vista_rep_6_concentrado_general WHERE CV_CCT IS NULL OR CV_CCT = ''");
$row = $res->fetch_assoc();
$nuevos_null = $row['c'];
echo "<p>Filas con CV_CCT NULL/vacío: <span class='info'>$nuevos_null</span> (antes: $viejos_null) " . ($nuevos_null < $viejos_null ? "<span class='ok'>(mejoró)</span>" : ($nuevos_null === $viejos_null ? "<span class='warn'>(igual)</span>" : "<span class='err'>(empeoró)</span>")) . "</p>";

echo "<h3>Valentin GOMEZ FARIAS - estado nuevo</h3>";
$res = $db->query("SELECT ID_Registro, CV_CCT, NOMBRE, MUNICIPIO, LOCALIDAD FROM vista_rep_6_concentrado_general WHERE NOMBRE = 'VALENTIN GOMEZ FARIAS' AND MUNICIPIO = 'CALKINÍ' AND LOCALIDAD = 'ISLA ARENA'");
$count_v_new = 0;
while($r = $res->fetch_assoc()) {
    $count_v_new++;
    $cct = $r['CV_CCT'] ?? 'NULL';
    $class = ($cct === 'NULL' || $cct === '') ? 'err' : 'ok';
    echo "<p>  ID={$r['ID_Registro']} | CCT=<span class='$class'>$cct</span></p>";
}
echo "<p>Total: $count_v_new (antes: $count_v)</p>";

echo "<h3>SOR JUANA INES DE LA CRUZ - estado nuevo</h3>";
$res = $db->query("SELECT ID_Registro, CV_CCT FROM vista_rep_6_concentrado_general WHERE NOMBRE = 'SOR JUANA INES DE LA CRUZ' AND MUNICIPIO = 'CALKINÍ' AND LOCALIDAD = 'ISLA ARENA'");
$count_s_new = 0;
while($r = $res->fetch_assoc()) {
    $count_s_new++;
    echo "<p>  ID={$r['ID_Registro']} | CCT={$r['CV_CCT']}</p>";
}
echo "<p>Total: $count_s_new (antes: $count_s) " . ($count_s_new === 1 ? "<span class='ok'>(CORRECTO)</span>" : "<span class='err'>(DUPLICADO)</span>") . "</p>";

echo "<h2>📝 Siguiente paso</h2>";
echo "<p>Si los datos son correctos:</p>";
echo "<ol>";
echo "<li>Borra la cache del sistema de ubicaciones ejecutando:<br><code>rm " . sys_get_temp_dir() . "/ubi_escuelas_raw_4.json.gz</code></li>";
echo "<li>Ve a <code>https://tudominio.com/f911/reportes/ubicaciones.php</code> y recarga con Ctrl+Shift+R</li>";
echo "<li>Verifica que VALENTIN y SOR JUANA aparezcan correctamente</li>";
echo "<li><strong>ELIMINA este archivo</strong> (<code>regenerar_concentrado.php</code>) del servidor por seguridad</li>";
echo "</ol>";

echo "</body></html>";
?>
