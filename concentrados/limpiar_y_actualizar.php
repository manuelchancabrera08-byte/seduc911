<?php
/**
 * limpiar_y_actualizar.php
 *
 * 1. Elimina las tablas/vistas obsoletas del concentrado general
 * 2. Crea alias con los nombres correctos
 * 3. Verifica que VALENTIN aparezca con CCT
 *
 * INSTRUCCIONES:
 * 1. Subir este archivo a /f911/concentrados/ en Hostinger
 * 2. Abrir en el navegador
 * 3. Verificar resultado
 * 4. ELIMINAR este archivo
 */

set_time_limit(600);
ini_set('memory_limit', '512M');
header('Content-Type: text/html; charset=utf-8');

echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><title>Limpiar concentrado</title>";
echo "<style>
body{font-family:monospace;padding:20px;background:#1e1e1e;color:#d4d4d4;line-height:1.5}
h1{color:#4ec9b0}h2{color:#569cd6;margin-top:30px;border-bottom:1px solid #444;padding-bottom:5px}
.ok{color:#4ec9b0}.err{color:#f48771}.warn{color:#dcdcaa}.info{color:#9cdcfe}
pre{background:#252526;padding:10px;border-radius:4px;overflow-x:auto;white-space:pre-wrap}
</style></head><body>";
echo "<h1>🧹 Limpiador de tablas obsoletas del Concentrado General</h1>";

include __DIR__ . "/../includes/conexion.php";

if(!isset($db) || $db->connect_error) {
    die("<p class='err'>❌ Error de conexión: " . ($db->connect_error ?? 'desconocido') . "</p></body></html>");
}

echo "<h2>📊 Estado actual</h2>";

$vieja_tabla = "temp_rep_6_concentrado_general";
$vieja_vista = "vista_rep_6_concentrado_general";
$nueva_tabla = "temp_reporte_6";
$nueva_vista = "vista_reporte_6";

function check_exists($db, $name) {
    $r = $db->query("SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$name'");
    $row = $r->fetch_assoc();
    return $row['c'] > 0;
}

function count_rows($db, $name) {
    $r = $db->query("SELECT COUNT(*) AS c FROM `$name`");
    if($r) {
        $row = $r->fetch_assoc();
        return $row['c'];
    }
    return 0;
}

echo "<table border='1' style='border-collapse:collapse;margin:10px 0'>";
echo "<tr><th>Objeto</th><th>Tipo</th><th>Existe</th><th>Filas</th><th>Acción</th></tr>";

$existe_vieja_tabla = check_exists($db, $vieja_tabla);
$filas_vieja_tabla = $existe_vieja_tabla ? count_rows($db, $vieja_tabla) : 0;
$existe_vieja_vista = check_exists($db, $vieja_vista);
$filas_vieja_vista = $existe_vieja_vista ? count_rows($db, $vieja_vista) : 0;
$existe_nueva_tabla = check_exists($db, $nueva_tabla);
$filas_nueva_tabla = $existe_nueva_tabla ? count_rows($db, $nueva_tabla) : 0;
$existe_nueva_vista = check_exists($db, $nueva_vista);
$filas_nueva_vista = $existe_nueva_vista ? count_rows($db, $nueva_vista) : 0;

echo "<tr><td>$vieja_tabla</td><td>TABLE</td><td class='warn'>" . ($existe_vieja_tabla ? "SÍ (OBSOLETA)" : "NO") . "</td><td>$filas_vieja_tabla</td><td>ELIMINAR</td></tr>";
echo "<tr><td>$vieja_vista</td><td>VIEW</td><td class='warn'>" . ($existe_vieja_vista ? "SÍ (OBSOLETA)" : "NO") . "</td><td>$filas_vieja_vista</td><td>ELIMINAR</td></tr>";
echo "<tr><td>$nueva_tabla</td><td>TABLE</td><td class='ok'>" . ($existe_nueva_tabla ? "SÍ (CORRECTA)" : "NO") . "</td><td>$filas_nueva_tabla</td><td>CONSERVAR</td></tr>";
echo "<tr><td>$nueva_vista</td><td>VIEW</td><td class='ok'>" . ($existe_nueva_vista ? "SÍ (CORRECTA)" : "NO") . "</td><td>$filas_nueva_vista</td><td>CONSERVAR</td></tr>";
echo "</table>";

if(!$existe_nueva_tabla) {
    die("<p class='err'>❌ La tabla nueva ($nueva_tabla) no existe. Primero regenera el concentrado desde el configurador.</p></body></html>");
}

echo "<h2>🔍 Verificación: VALENTIN en la tabla nueva</h2>";
$res = $db->query("SELECT ID_Registro, CV_CCT, NOMBRE, MUNICIPIO, LOCALIDAD FROM $nueva_tabla WHERE NOMBRE = 'VALENTIN GOMEZ FARIAS' AND MUNICIPIO = 'CALKINÍ' AND LOCALIDAD = 'ISLA ARENA'");
$count_v = 0;
while($r = $res->fetch_assoc()) {
    $count_v++;
    $cct = $r['CV_CCT'] ?? 'NULL';
    $class = ($cct === 'NULL' || $cct === '') ? 'err' : 'ok';
    echo "<p>  ID={$r['ID_Registro']} | CCT=<span class='$class'>$cct</span></p>";
}
if($count_v === 0) {
    echo "<p class='err'>VALENTIN no aparece en $nueva_tabla - hay otro problema</p>";
}

echo "<h2>🗑️ Eliminando objetos obsoletos</h2>";

if($existe_vieja_vista) {
    if($db->query("DROP VIEW $vieja_vista")) {
        echo "<p class='ok'>✅ Vista $vieja_vista eliminada</p>";
    } else {
        echo "<p class='err'>❌ Error eliminando vista: " . $db->error . "</p>";
    }
}

if($existe_vieja_tabla) {
    if($db->query("DROP TABLE $vieja_tabla")) {
        echo "<p class='ok'>✅ Tabla $vieja_tabla eliminada</p>";
    } else {
        echo "<p class='err'>❌ Error eliminando tabla: " . $db->error . "</p>";
    }
}

echo "<h2>✅ Verificación final</h2>";

$res = $db->query("SELECT VALENTIN_CCT FROM (SELECT 1) t LIMIT 0");

echo "<p>VALENTIN en $nueva_tabla:</p>";
$res = $db->query("SELECT ID_Registro, CV_CCT, NOMBRE FROM $nueva_tabla WHERE NOMBRE = 'VALENTIN GOMEZ FARIAS' AND MUNICIPIO = 'CALKINÍ' AND LOCALIDAD = 'ISLA ARENA'");
$count_v2 = 0;
while($r = $res->fetch_assoc()) {
    $count_v2++;
    $cct = $r['CV_CCT'] ?? 'NULL';
    $class = ($cct === 'NULL' || $cct === '') ? 'err' : 'ok';
    echo "<p>  ID={$r['ID_Registro']} | CCT=<span class='$class'>$cct</span></p>";
}

echo "<p>CCTs NULL en $nueva_tabla: ";
$res = $db->query("SELECT COUNT(*) AS c FROM $nueva_tabla WHERE CV_CCT IS NULL OR CV_CCT = ''");
$row = $res->fetch_assoc();
echo "<span class='info'>" . $row['c'] . "</span> (debe ser 0)</p>";

echo "<h2>📝 Siguiente paso</h2>";
echo "<p>1. Edita el archivo <code>f911/reportes/ubicaciones.php</code> y reemplaza todas las menciones de:</p>";
echo "<ul>";
echo "<li><code>vista_rep_6_concentrado_general</code> por <code>vista_reporte_6</code></li>";
echo "<li><code>temp_rep_6_concentrado_general</code> por <code>temp_reporte_6</code></li>";
echo "</ul>";
echo "<p>2. Borra la cache del archivo de ubicaciones ejecutando:</p>";
echo "<pre>rm /tmp/ubi_escuelas_raw_4.json.gz</pre>";
echo "<p>3. Recarga el mapa con Ctrl+Shift+R y verifica que VALENTIN y SOR JUANA aparezcan correctamente</p>";
echo "<p>4. <strong>ELIMINA</strong> este archivo (<code>limpiar_y_actualizar.php</code>) del servidor por seguridad</p>";

echo "</body></html>";
?>
