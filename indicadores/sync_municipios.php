<?php
/**
 * Sincronización de municipios
 * Extrae municipios únicos desde valores y los relaciona con entidades
 * 
 * USO: Subir al servidor y acceder desde el navegador como admin
 * IMPORTANTE: Ejecutar solo UNA VEZ, luego eliminar
 */

include(__DIR__ . "/../includes/auth.php");

if (!tienePermiso('indicadores')) {
    header("Location: " . $base_url . "main.php?m=inicio");
    exit;
}

if (!$es_admin) {
    die("Acceso solo para administradores");
}

echo "<!DOCTYPE html>";
echo "<html><head>";
echo "<meta charset='UTF-8'>";
echo "<title>Sincronizar Municipios</title>";
echo "<style>";
echo "body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f6f9; color: #333; padding: 40px; }";
echo ".container { max-width: 800px; margin: 0 auto; background: white; padding: 30px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }";
echo "h1 { color: #611232; font-size: 1.5rem; }";
echo ".success { color: #28a745; }";
echo ".error { color: #dc3545; }";
echo ".warning { color: #ffc107; }";
echo ".info { color: #1976d2; }";
echo ".stat { display: inline-block; background: #f8f9fa; padding: 15px 25px; border-radius: 8px; margin: 10px 10px 10px 0; text-align: center; }";
echo ".stat-value { font-size: 2rem; font-weight: 700; color: #611232; }";
echo ".stat-label { font-size: 0.8rem; color: #666; }";
echo ".log { background: #f8f9fa; padding: 15px; border-radius: 6px; margin: 15px 0; font-size: 0.85rem; line-height: 1.6; max-height: 300px; overflow-y: auto; }";
echo ".log-entry { margin: 5px 0; }";
echo ".btn { display: inline-block; padding: 12px 24px; background: #611232; color: white; text-decoration: none; border-radius: 6px; margin-top: 20px; }";
echo ".btn:hover { background: #4a0f26; }";
echo ".btn-back { background: #6c757d; margin-left: 10px; }";
echo "</style></head><body>";
echo "<div class='container'>";
echo "<h1>🔄 Sincronización de Municipios</h1>";

$start_time = microtime(true);
$stats = [
    'municipios_encontrados' => 0,
    'municipios_insertados' => 0,
    'municipios_existentes' => 0,
    'entidades_actualizadas' => 0,
    'entidades_sin_municipio' => 0,
    'entidades_sin_cnom_mun' => 0,
    'errores' => []
];

echo "<div class='log'>";

echo "<h3>Pasos ejecutados:</h3>";

$db = $db;

function log_msg($msg, $type = 'info') {
    $prefix = ['info' => 'ℹ️', 'success' => '✅', 'warning' => '⚠️', 'error' => '❌'];
    echo "<div class='log-entry'>" . ($prefix[$type] ?? '•') . " $msg</div>";
}

log_msg("Iniciando sincronización...");
echo str_repeat("-", 50) . "<br>";

log_msg("1. Buscando atributo C_NOM_MUN...");
$attr_result = $db->query("SELECT id FROM atributos WHERE nombre = 'C_NOM_MUN' LIMIT 1");
if ($attr_result && $attr_result->num_rows > 0) {
    $attr_row = $attr_result->fetch_assoc();
    $c_nom_mun_attr_id = $attr_row['id'];
    log_msg("Atributo C_NOM_MUN encontrado con ID: $c_nom_mun_attr_id", 'success');
} else {
    $stats['errores'][] = "No existe el atributo C_NOM_MUN en la tabla atributos";
    log_msg("No se encontró el atributo C_NOM_MUN. Importa datos que contengan este campo.", 'error');
    $c_nom_mun_attr_id = null;
}

if ($c_nom_mun_attr_id) {
    echo str_repeat("-", 50) . "<br>";
    
    log_msg("2. Extrayendo municipios únicos desde valores...");
    
    $municipios_query = "
        SELECT DISTINCT 
            e.estado_id,
            v.valor AS nombre_municipio
        FROM valores v
        INNER JOIN entidades e ON v.entidad_id = e.id
        WHERE v.atributo_id = $c_nom_mun_attr_id
        AND v.valor IS NOT NULL 
        AND v.valor != ''
        ORDER BY e.estado_id, v.valor
    ";
    
    $municipios_result = $db->query($municipios_query);
    $municipios_data = [];
    if ($municipios_result) {
        while ($row = $municipios_result->fetch_assoc()) {
            $municipios_data[] = $row;
        }
        $stats['municipios_encontrados'] = count($municipios_data);
        log_msg("Municipios únicos encontrados: " . $stats['municipios_encontrados'], 'info');
    } else {
        log_msg("Error al consultar municipios: " . $db->error, 'error');
    }
    
    if (!empty($municipios_data)) {
        echo str_repeat("-", 50) . "<br>";
        
        log_msg("3. Insertando municipios en tabla 'municipios'...");
        
        $stmt_insert = $db->prepare("INSERT IGNORE INTO municipios (estado_id, nombre) VALUES (?, ?)");
        
        $insertados = 0;
        $existentes = 0;
        
        foreach ($municipios_data as $mun) {
            $stmt_insert->bind_param("is", $mun['estado_id'], $mun['nombre_municipio']);
            if ($stmt_insert->execute()) {
                if ($stmt_insert->affected_rows > 0) {
                    $insertados++;
                } else {
                    $existentes++;
                }
            }
        }
        
        $stmt_insert->close();
        
        $stats['municipios_insertados'] = $insertados;
        $stats['municipios_existentes'] = $existentes;
        
        log_msg("Municipios insertados: $insertados", 'success');
        log_msg("Municipios ya existentes: $existentes", 'info');
        
        echo str_repeat("-", 50) . "<br>";
        
        log_msg("4. Creando mapa de municipios por estado...");
        
        $municipios_map = [];
        $map_result = $db->query("SELECT id, estado_id, nombre FROM municipios");
        if ($map_result) {
            while ($row = $map_result->fetch_assoc()) {
                $key = $row['estado_id'] . '|' . $row['nombre'];
                $municipios_map[$key] = $row['id'];
            }
        }
        log_msg("Mapeados: " . count($municipios_map) . " municipios", 'info');
        
        echo str_repeat("-", 50) . "<br>";
        
        log_msg("5. Actualizando entidades con municipio_id...");
        
        $update_count = 0;
        $sin_municipio = 0;
        $sin_cnom_mun = 0;
        
        $entidades_result = $db->query("
            SELECT e.id, e.estado_id, v.valor 
            FROM entidades e 
            LEFT JOIN valores v ON e.id = v.entidad_id AND v.atributo_id = $c_nom_mun_attr_id
        ");
        
        $stmt_update = $db->prepare("UPDATE entidades SET municipio_id = ? WHERE id = ?");
        
        if ($entidades_result) {
            while ($row = $entidades_result->fetch_assoc()) {
                if (empty($row['valor']) || $row['valor'] === null) {
                    $sin_cnom_mun++;
                    continue;
                }
                
                $key = $row['estado_id'] . '|' . $row['valor'];
                if (isset($municipios_map[$key])) {
                    $mun_id = $municipios_map[$key];
                    $stmt_update->bind_param("ii", $mun_id, $row['id']);
                    $stmt_update->execute();
                    if ($stmt_update->affected_rows > 0) {
                        $update_count++;
                    }
                } else {
                    $sin_municipio++;
                }
            }
        }
        
        $stmt_update->close();
        
        $stats['entidades_actualizadas'] = $update_count;
        $stats['entidades_sin_municipio'] = $sin_municipio;
        $stats['entidades_sin_cnom_mun'] = $sin_cnom_mun;
        
        log_msg("Entidades actualizadas: $update_count", 'success');
        log_msg("Entidades sin valor C_NOM_MUN: $sin_cnom_mun", 'warning');
        log_msg("Entidades con municipio no encontrado en mapa: $sin_municipio", 'warning');
        
        echo str_repeat("-", 50) . "<br>";
        
        log_msg("6. Verificando consulta de prueba...");
        
        $test_query = "
            SELECT 
                es.nombre AS estado,
                m.nombre AS municipio,
                COUNT(e.id) AS total_entidades
            FROM municipios m
            INNER JOIN estados es ON m.estado_id = es.id
            LEFT JOIN entidades e ON e.municipio_id = m.id
            GROUP BY m.id, es.nombre, m.nombre
            ORDER BY es.nombre, m.nombre
            LIMIT 20
        ";
        
        $test_result = $db->query($test_query);
        if ($test_result) {
            $count = $test_result->num_rows;
            log_msg("Consulta de prueba exitosa. Mostrando $count de " . ($stats['municipios_encontrados']) . " municipios:", 'success');
            
            echo "<table style='width:100%; border-collapse: collapse; margin-top: 10px; font-size: 0.85rem;'>";
            echo "<tr style='background:#611232; color:white;'>";
            echo "<th style='padding:8px;'>Estado</th>";
            echo "<th style='padding:8px;'>Municipio</th>";
            echo "<th style='padding:8px; text-align:right;'>Entidades</th>";
            echo "</tr>";
            
            $row_num = 0;
            while ($test_row = $test_result->fetch_assoc()) {
                $bg = $row_num % 2 == 0 ? '#f8f9fa' : 'white';
                echo "<tr style='background:$bg;'>";
                echo "<td style='padding:6px;'>" . htmlspecialchars($test_row['estado']) . "</td>";
                echo "<td style='padding:6px;'>" . htmlspecialchars($test_row['municipio']) . "</td>";
                echo "<td style='padding:6px; text-align:right; font-weight:600;'>" . $test_row['total_entidades'] . "</td>";
                echo "</tr>";
                $row_num++;
            }
            echo "</table>";
            
            if ($stats['municipios_encontrados'] > 20) {
                echo "<p style='margin-top:10px; color:#666;'>... y " . ($stats['municipios_encontrados'] - 20) . " municipios más</p>";
            }
        } else {
            log_msg("Error en consulta de prueba: " . $db->error, 'error');
        }
    }
}

$end_time = microtime(true);
$duration = round($end_time - $start_time, 2);

echo "</div>";

echo "<h2 style='margin-top:30px;'>📊 Resumen</h2>";
echo "<div>";
echo "<div class='stat'>";
echo "<div class='stat-value'>" . $stats['municipios_encontrados'] . "</div>";
echo "<div class='stat-label'>Municipios encontrados</div>";
echo "</div>";
echo "<div class='stat'>";
echo "<div class='stat-value'>" . $stats['municipios_insertados'] . "</div>";
echo "<div class='stat-label'>Insertados</div>";
echo "</div>";
echo "<div class='stat'>";
echo "<div class='stat-value'>" . $stats['entidades_actualizadas'] . "</div>";
echo "<div class='stat-label'>Entidades actualizadas</div>";
echo "</div>";
echo "<div class='stat'>";
echo "<div class='stat-value'>" . ($stats['entidades_sin_cnom_mun'] + $stats['entidades_sin_municipio']) . "</div>";
echo "<div class='stat-label'>Sin municipio</div>";
echo "</div>";
echo "</div>";

if (!empty($stats['errores'])) {
    echo "<h3 style='color:#dc3545; margin-top:20px;'>Errores encontrados:</h3>";
    foreach ($stats['errores'] as $err) {
        echo "<p style='color:#dc3545;'>• $err</p>";
    }
}

echo "<p style='margin-top:20px; color:#666;'>Tiempo de ejecución: {$duration}s</p>";

echo "<div style='margin-top:30px; padding:15px; background:#e8f5e9; border-radius:8px;'>";
echo "<strong>✅ Migración completada</strong><br>";
echo "<small>Recuerda eliminar este archivo (migracion_municipios.php y sync_municipios.php) después de ejecutar.</small>";
echo "</div>";

echo "<a href='index.php' class='btn'>Ir al Dashboard</a>";
echo "<a href='../main.php?m=indicadores' class='btn btn-back'>Volver al módulo</a>";

echo "</div>";
echo "</body></html>";
$db->close();