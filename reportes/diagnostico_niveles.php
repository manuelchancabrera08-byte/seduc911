<?php
/**
 * diagnostico_niveles.php
 * Lista los TIPOS, NIVELES, SUBNIVELES reales en vista_ubicaciones_optimizada
 * para comparar con los hardcoded de tarjeta_nivel.php y tarjeta_nivel_subnivel.php
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: text/plain; charset=utf-8');

require_once __DIR__ . '/../includes/conexion.php';

if(!isset($db) || $db->connect_error) {
    die("ERROR de conexión: " . ($db->connect_error ?? 'desconocido'));
}

echo "=== DIAGNÓSTICO DE TIPOS, NIVELES, SUBNIVELES ===\n\n";

echo "═══════════════════════════════════════════════════════════════\n";
echo " 1. TODOS LOS TIPOS DISTINTOS\n";
echo "═══════════════════════════════════════════════════════════════\n";
$res = $db->query("SELECT TIPO, COUNT(*) as registros, COUNT(DISTINCT NIVEL) as niveles, COUNT(DISTINCT SUBNIVEL) as subniveles FROM vista_ubicaciones_optimizada WHERE TIPO IS NOT NULL AND TIPO != '' GROUP BY TIPO ORDER BY registros DESC");
if($res) {
    while($r = $res->fetch_assoc()) {
        echo "  TIPO='" . str_pad($r['TIPO'], 30) . "' | registros=" . str_pad($r['registros'], 7) . " | niveles=" . str_pad($r['niveles'], 3) . " | subniveles=" . $r['subniveles'] . "\n";
    }
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo " 2. COMBINACIONES TIPO → NIVEL (ordenado por TIPO, NIVEL)\n";
echo "═══════════════════════════════════════════════════════════════\n";
$res = $db->query("SELECT TIPO, NIVEL, COUNT(*) as registros, COUNT(DISTINCT SUBNIVEL) as subniveles FROM vista_ubicaciones_optimizada WHERE TIPO IS NOT NULL AND TIPO != '' AND NIVEL IS NOT NULL AND NIVEL != '' GROUP BY TIPO, NIVEL ORDER BY TIPO, NIVEL");
if($res) {
    $current_tipo = null;
    while($r = $res->fetch_assoc()) {
        if($current_tipo !== $r['TIPO']) {
            echo "\n  ▸ TIPO: " . $r['TIPO'] . "\n";
            $current_tipo = $r['TIPO'];
        }
        echo "      NIVEL='" . str_pad($r['NIVEL'], 30) . "' | registros=" . str_pad($r['registros'], 7) . " | subniveles=" . $r['subniveles'] . "\n";
    }
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo " 3. COMBINACIONES TIPO → NIVEL → SUBNIVEL (conteo de registros)\n";
echo "═══════════════════════════════════════════════════════════════\n";
$res = $db->query("SELECT TIPO, NIVEL, SUBNIVEL, COUNT(*) as registros FROM vista_ubicaciones_optimizada WHERE TIPO IS NOT NULL AND TIPO != '' AND NIVEL IS NOT NULL AND NIVEL != '' AND SUBNIVEL IS NOT NULL AND SUBNIVEL != '' GROUP BY TIPO, NIVEL, SUBNIVEL ORDER BY TIPO, NIVEL, registros DESC");
if($res) {
    $current_tipo = null;
    $current_nivel = null;
    while($r = $res->fetch_assoc()) {
        if($current_tipo !== $r['TIPO']) {
            echo "\n  ▸ TIPO: " . $r['TIPO'] . "\n";
            $current_tipo = $r['TIPO'];
            $current_nivel = null;
        }
        if($current_nivel !== $r['NIVEL']) {
            echo "      ▸ NIVEL: " . $r['NIVEL'] . "\n";
            $current_nivel = $r['NIVEL'];
        }
        echo "          SUBNIVEL='" . str_pad($r['SUBNIVEL'], 35) . "' | registros=" . $r['registros'] . "\n";
    }
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo " 4. COMPARACIÓN CON HARDCODED DE tarjeta_nivel.php\n";
echo "═══════════════════════════════════════════════════════════════\n";
$hardcoded_tarjeta_nivel = [
    'INICIAL'    => ['INICIAL'],
    'APOYO A LA EDUCACION' => ['INICIAL', 'PREESCOLAR', 'PRIMARIA', 'SECUNDARIA'],
    'BASICA'     => ['PREESCOLAR', 'PRIMARIA', 'SECUNDARIA'],
    'ESPECIAL'   => ['INICIAL', 'PREESCOLAR', 'PRIMARIA', 'SECUNDARIA', 'FORMACIÓN PARA EL TRABAJO'],
    'PARA ADULTOS' => ['PRIMARIA', 'SECUNDARIA', 'ESPECIALIDAD'],
    'MEDIA SUPERIOR' => ['MEDIA SUPERIOR'],
    'CAPACITACION' => ['FORMACIÓN PARA EL TRABAJO'],
    'SUPERIOR'   => ['LICENCIATURA', 'TÉCNICO', 'POSGRADO']
];

echo "  Tipos y niveles definidos en tarjeta_nivel.php:\n";
foreach($hardcoded_tarjeta_nivel as $tipo => $niveles) {
    echo "    $tipo:\n";
    foreach($niveles as $n) {
        echo "      - $n\n";
    }
}

echo "\n  Comparación: TIPOS que están en la BD pero NO en tarjeta_nivel:\n";
$res = $db->query("SELECT DISTINCT TIPO FROM vista_ubicaciones_optimizada WHERE TIPO IS NOT NULL AND TIPO != ''");
$tipos_bd = [];
if($res) {
    while($r = $res->fetch_row()) $tipos_bd[] = $r[0];
}
$tipos_hardcoded = array_keys($hardcoded_tarjeta_nivel);
$dif_tipos = array_diff($tipos_bd, $tipos_hardcoded);
if(empty($dif_tipos)) {
    echo "    (ninguno - todos los TIPOS de la BD están en tarjeta_nivel)\n";
} else {
    foreach($dif_tipos as $t) {
        echo "    ⚠ TIPO='$t' está en BD pero NO en tarjeta_nivel\n";
    }
}

echo "\n  Comparación: TIPOS que están en tarjeta_nivel pero NO en la BD:\n";
$dif_tipos2 = array_diff($tipos_hardcoded, $tipos_bd);
if(empty($dif_tipos2)) {
    echo "    (ninguno)\n";
} else {
    foreach($dif_tipos2 as $t) {
        echo "    ⚠ TIPO='$t' está en tarjeta_nivel pero NO existe en BD\n";
    }
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo " 5. COMPARACIÓN CON HARDCODED DE tarjeta_nivel_subnivel.php\n";
echo "═══════════════════════════════════════════════════════════════\n";
$hardcoded_orden_niveles = ['INICIAL', 'PREESCOLAR', 'PRIMARIA', 'SECUNDARIA', 'MEDIA SUPERIOR', 'POSGRADO', 'LICENCIATURA', 'TÉCNICO', 'ESPECIALIDAD', 'FORMACIÓN PARA EL TRABAJO'];
echo "  Niveles definidos en tarjeta_nivel_subnivel.php (orden):\n";
foreach($hardcoded_orden_niveles as $i => $n) {
    echo "    " . ($i+1) . ". $n\n";
}

echo "\n  Niveles distintos en la BD:\n";
$res = $db->query("SELECT DISTINCT NIVEL FROM vista_ubicaciones_optimizada WHERE NIVEL IS NOT NULL AND NIVEL != '' ORDER BY NIVEL");
$niveles_bd = [];
if($res) {
    while($r = $res->fetch_row()) {
        $niveles_bd[] = $r[0];
        echo "    - " . $r[0] . "\n";
    }
}

echo "\n  Comparación: NIVELES en BD pero NO en tarjeta_nivel_subnivel:\n";
$dif_niv = array_diff($niveles_bd, $hardcoded_orden_niveles);
if(empty($dif_niv)) {
    echo "    (ninguno)\n";
} else {
    foreach($dif_niv as $n) {
        echo "    ⚠ NIVEL='$n' está en BD pero NO en tarjeta_nivel_subnivel\n";
    }
}

echo "\n  Comparación: NIVELES en tarjeta_nivel_subnivel pero NO en BD:\n";
$dif_niv2 = array_diff($hardcoded_orden_niveles, $niveles_bd);
if(empty($dif_niv2)) {
    echo "    (ninguno)\n";
} else {
    foreach($dif_niv2 as $n) {
        echo "    ⚠ NIVEL='$n' está en tarjeta_nivel_subnivel pero NO existe en BD\n";
    }
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo " 6. TODOS LOS SUBNIVELES DISTINTOS (sin agrupar)\n";
echo "═══════════════════════════════════════════════════════════════\n";
$res = $db->query("SELECT DISTINCT TRIM(SUBNIVEL) AS SUBNIVEL FROM vista_ubicaciones_optimizada WHERE SUBNIVEL IS NOT NULL AND SUBNIVEL != '' ORDER BY SUBNIVEL");
if($res) {
    while($r = $res->fetch_row()) {
        echo "  - " . $r[0] . "\n";
    }
}

echo "\n=== FIN DEL DIAGNÓSTICO ===\n";
