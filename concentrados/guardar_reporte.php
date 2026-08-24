<?php
header('Content-Type: application/json; charset=utf-8');
set_time_limit(300);
ini_set('memory_limit', '512M');

include __DIR__ . "/../includes/conexion.php";
include __DIR__ . "/../includes/auth.php";

// Clase para limpiar caché de reportes
class ReporteCache {
    private static $cache_dir;
    
    public static function init() {
        self::$cache_dir = sys_get_temp_dir();
    }
    
    public static function clear($reporte_id) {
        self::init();
        $table_name = "temp_reporte_" . $reporte_id;
        
        // Eliminar archivos de CountCache relacionados
        if (is_dir(self::$cache_dir)) {
            $files = glob(self::$cache_dir . '/count_cache_*');
            foreach ($files as $file) {
                if (is_file($file)) {
                    $content = @file_get_contents($file);
                    if ($content !== false) {
                        $data = @json_decode($content, true);
                        if ($data !== null && isset($data['datos']) && is_string($data['datos'])) {
                            // Buscar si contiene el nombre de la tabla
                            if (strpos($data['datos'], $table_name) !== false) {
                                @unlink($file);
                            }
                        }
                    }
                }
            }
            
            // Eliminar archivos de DataCache relacionados
            $files = glob(self::$cache_dir . '/data_cache_*');
            foreach ($files as $file) {
                if (is_file($file)) {
                    $content = @file_get_contents($file);
                    if ($content !== false) {
                        $data = @gzdecode($content);
                        if ($data !== false) {
                            $json = @json_decode($data, true);
                            if ($json !== null && isset($json['datos']) && is_string($json['datos'])) {
                                if (strpos($json['datos'], $table_name) !== false) {
                                    @unlink($file);
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

$json_crudo = file_get_contents('php://input');
if (empty(trim($json_crudo))) {
    echo json_encode(['status' => 'error', 'message' => 'El servidor no recibió ningún dato.']);
    exit;
}

$data = json_decode($json_crudo, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    echo json_encode(['status' => 'error', 'message' => 'Error JSON: ' . json_last_error_msg()]);
    exit;
}

$version = $db->query("SELECT VERSION()")->fetch_row()[0];
$is_mysql8 = version_compare($version, '8.0', '>=');

$result = $db->query("SHOW COLUMNS FROM reporte_celdas LIKE 'agrupar_attr_ids'");
if($result->num_rows === 0) {
    $db->query("ALTER TABLE reporte_celdas ADD COLUMN agrupar_attr_ids TEXT NULL");
}
$result = $db->query("SHOW COLUMNS FROM reporte_celdas LIKE 'sumar_attr_ids'");
if($result->num_rows === 0) {
    $db->query("ALTER TABLE reporte_celdas ADD COLUMN sumar_attr_ids TEXT NULL");
}
$result = $db->query("SHOW COLUMNS FROM reporte_celdas LIKE 'condiciones_multi'");
if($result->num_rows === 0) {
    $db->query("ALTER TABLE reporte_celdas ADD COLUMN condiciones_multi TEXT NULL");
}
$result = $db->query("SHOW COLUMNS FROM reporte_celdas LIKE 'resultado_default_multi'");
if($result->num_rows === 0) {
    $db->query("ALTER TABLE reporte_celdas ADD COLUMN resultado_default_multi TEXT NULL");
}
$result = $db->query("SHOW COLUMNS FROM reporte_celdas LIKE 'cruce_devolver_attr_ids'");
if($result->num_rows === 0) {
    $db->query("ALTER TABLE reporte_celdas ADD COLUMN cruce_devolver_attr_ids TEXT NULL");
}
$result = $db->query("SHOW COLUMNS FROM reporte_celdas LIKE 'valor_fijo'");
if($result->num_rows === 0) {
    $db->query("ALTER TABLE reporte_celdas ADD COLUMN valor_fijo TEXT NULL");
}
$result = $db->query("SHOW COLUMNS FROM reporte_celdas LIKE 'contador_filtros'");
if($result->num_rows === 0) {
    $db->query("ALTER TABLE reporte_celdas ADD COLUMN contador_filtros TEXT NULL");
}

try {
    $db->begin_transaction();

    // Caso especial: solo regenerar la tabla/vista sin modificar configuraciones
    if (!empty($data['solo_regenerar']) && !empty($data['reporte_id'])) {
        $reporte_id = $data['reporte_id'];
        
        // Obtener los datos existentes del reporte
        $stmtRep = $db->prepare("SELECT nombre FROM reportes WHERE id = ?");
        $stmtRep->bind_param("i", $reporte_id);
        $stmtRep->execute();
        $stmtRep->bind_result($nombre_reporte);
        $stmtRep->fetch();
        $stmtRep->close();
        
        // Cargar columnas y bloques igual que en la lógica normal
        $stmtCols = $db->prepare("SELECT id, nombre_columna FROM reporte_columnas WHERE reporte_id = ? ORDER BY orden ASC");
        $stmtCols->bind_param("i", $reporte_id);
        $stmtCols->execute();
        $cols = $stmtCols->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtCols->close();
        
        $columnas = array_column($cols, 'nombre_columna');
        $col_map = [];
        foreach($cols as $index => $c) { $col_map[$c['id']] = $index; }
        
        $stmtBloques = $db->prepare("SELECT id, cuestionario_id, alias_bloque FROM reporte_bloques WHERE reporte_id = ? ORDER BY orden ASC");
        $stmtBloques->bind_param("i", $reporte_id);
        $stmtBloques->execute();
        $bloqs = $stmtBloques->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtBloques->close();
        
        $bloq_map = [];
        foreach($bloqs as $index => $b) { $bloq_map[$b['id']] = $index; }
        
        $stmtCeldas = $db->prepare("SELECT * FROM reporte_celdas WHERE columna_id IN (SELECT id FROM reporte_columnas WHERE reporte_id = ?)");
        $stmtCeldas->bind_param("i", $reporte_id);
        $stmtCeldas->execute();
        $celdasResult = $stmtCeldas->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtCeldas->close();
        
        $celdas = [];
        foreach($celdasResult as $c) {
            if (!isset($bloq_map[$c['bloque_id']]) || !isset($col_map[$c['columna_id']])) continue;
            $key = $bloq_map[$c['bloque_id']] . "_" . $col_map[$c['columna_id']];
            $conf = ['tipo' => $c['tipo_configuracion']];
            
            if ($c['tipo_configuracion'] === 'DIRECTO') { 
                $conf['attr'] = $c['atributo_principal_id']; 
            } 
            elseif ($c['tipo_configuracion'] === 'CONDICION') {
                $conf['attr'] = $c['atributo_principal_id']; 
                $conf['op'] = $c['condicion_operador'];
                $conf['val'] = $c['condicion_valor']; 
                $conf['resVer'] = $c['resultado_verdadero']; 
                $conf['resFal'] = $c['resultado_falso'];
            } 
            elseif ($c['tipo_configuracion'] === 'CRUCE') {
                $conf['cr_enum'] = $c['cruce_enumerar_attr_id']; 
                $conf['cr_cuest'] = $c['cruce_cuestionario_dest_id'];
                $conf['cr_orig'] = $c['cruce_origen_attr_id']; 
                $conf['cr_dest'] = $c['cruce_dest_attr_id']; 
                $cruceDevolver = $c['cruce_devolver_attr_ids'] ?? $c['cruce_devolver_attr_id'] ?? null;
                if($cruceDevolver !== null) {
                    if(is_string($cruceDevolver)) {
                        $conf['cr_devolver'] = json_decode($cruceDevolver, true);
                    } else {
                        $conf['cr_devolver'] = $cruceDevolver;
                    }
                } else {
                    $conf['cr_devolver'] = [];
                }
            } 
            elseif ($c['tipo_configuracion'] === 'CRUCE_BD') {
                $conf['cr_cuest'] = $c['cruce_cuestionario_dest_id'];
                $conf['cr_orig'] = $c['cruce_origen_attr_id']; 
                $conf['cr_dest'] = $c['cruce_dest_attr_id']; 
                $cruceDevolver = $c['cruce_devolver_attr_ids'] ?? $c['cruce_devolver_attr_id'] ?? null;
                if($cruceDevolver !== null) {
                    if(is_string($cruceDevolver)) {
                        $conf['cr_devolver'] = json_decode($cruceDevolver, true);
                    } else {
                        $conf['cr_devolver'] = $cruceDevolver;
                    }
                } else {
                    $conf['cr_devolver'] = [];
                }
            } 
            elseif ($c['tipo_configuracion'] === 'FORMULA') {
                $conf['formula'] = [];
                $stmtForm = $db->prepare("SELECT atributo_id, operador FROM reporte_celda_formulas WHERE celda_id = ? ORDER BY orden ASC");
                $stmtForm->bind_param("i", $c['id']);
                $stmtForm->execute();
                $formulas = $stmtForm->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmtForm->close();
                foreach($formulas as $f) { 
                    $conf['formula'][] = ['op' => $f['operador'], 'attr' => $f['atributo_id']]; 
                }
            }
            elseif ($c['tipo_configuracion'] === 'CONTADOR') {
                $conf['agrupar'] = json_decode($c['agrupar_attr_ids'] ?? '[]', true);
                $conf['sumar'] = json_decode($c['sumar_attr_ids'] ?? '[]', true);
                $conf['contador_filtros'] = json_decode($c['contador_filtros'] ?? '[]', true);
            }
            elseif ($c['tipo_configuracion'] === 'CONDICION_MULTIPLE') {
                $conf['condiciones'] = json_decode($c['condiciones_multi'] ?? '[]', true);
                $conf['resDefault'] = $c['resultado_default_multi'] ?? '';
            }
            elseif ($c['tipo_configuracion'] === 'CRUCE_CONDICIONAL') {
                $conf['cr_enum'] = $c['cruce_enumerar_attr_id'];
                $conf['cr_cuest'] = $c['cruce_cuestionario_dest_id'];
                $conf['cr_orig'] = $c['cruce_origen_attr_id'];
                $conf['cr_dest'] = $c['cruce_dest_attr_id'];
                $cruceDevolver = $c['cruce_devolver_attr_ids'] ?? $c['cruce_devolver_attr_id'] ?? null;
                if($cruceDevolver !== null) {
                    if(is_string($cruceDevolver)) $conf['cr_devolver'] = json_decode($cruceDevolver, true) ?: [];
                    else $conf['cr_devolver'] = $cruceDevolver;
                } else $conf['cr_devolver'] = [];

                $cm = json_decode($c['condiciones_multi'] ?? '{}', true);
                if(is_array($cm)) {
                    if(isset($cm['pregunta'])) $conf['pregunta'] = $cm['pregunta'];
                    if(isset($cm['condiciones'])) $conf['condiciones'] = $cm['condiciones'];
                }
                $conf['resDefault'] = $c['resultado_default_multi'] ?? '';
            }
            elseif ($c['tipo_configuracion'] === 'ASIGNAR') {
                $conf['valor'] = $c['valor_fijo'] ?? '';
            }
            $celdas[$key] = $conf;
        }
        
        $data = [
            'reporte_id' => $reporte_id,
            'nombre_reporte' => $nombre_reporte,
            'columnas' => $columnas,
            'bloques' => [],
            'celdas' => (object)$celdas
        ];
        
        foreach($bloqs as $b) {
            $data['bloques'][] = ['cuestionario_id' => $b['cuestionario_id'], 'alias' => $b['alias_bloque'], 'orden' => $b['orden']];
        }
    }

    if (!empty($data['reporte_id'])) {
        $reporte_id = $data['reporte_id'];
        
        $stmt = $db->prepare("UPDATE reportes SET nombre = ? WHERE id = ?");
        $stmt->bind_param("si", $data['nombre_reporte'], $reporte_id);
        $stmt->execute();
        $stmt->close();
        
        $db->query("DELETE FROM reporte_columnas WHERE reporte_id = $reporte_id");
        $db->query("DELETE FROM reporte_bloques WHERE reporte_id = $reporte_id");
    } else {
        $estado_id_val = !is_null($estado_id) ? (int)$estado_id : null;
        $usuario_id_val = (int)$usuario_id;
        
        if($estado_id_val === null) {
            $stmt = $db->prepare("INSERT INTO reportes (nombre, estado_id, usuario_id) VALUES (?, NULL, ?)");
            $stmt->bind_param("si", $data['nombre_reporte'], $usuario_id_val);
        } else {
            $stmt = $db->prepare("INSERT INTO reportes (nombre, estado_id, usuario_id) VALUES (?, ?, ?)");
            $stmt->bind_param("sii", $data['nombre_reporte'], $estado_id_val, $usuario_id_val);
        }
        $stmt->execute();
        $reporte_id = $stmt->insert_id;
        $stmt->close();
    }

    $mapaColumnas =[];
    $stmtCol = $db->prepare("INSERT INTO reporte_columnas (reporte_id, nombre_columna, orden) VALUES (?, ?, ?)");
    foreach ($data['columnas'] as $i => $nom) {
        $stmtCol->bind_param("isi", $reporte_id, $nom, $i);
        $stmtCol->execute();
        $mapaColumnas[$i] = $db->insert_id;
    }
    $stmtCol->close();

    $mapaBloques =[];
    $stmtBloq = $db->prepare("INSERT INTO reporte_bloques (reporte_id, cuestionario_id, alias_bloque, orden) VALUES (?, ?, ?, ?)");
    foreach ($data['bloques'] as $i => $b) {
        $alias = trim($b['alias']) === '' ? null : trim($b['alias']);
        $stmtBloq->bind_param("iisi", $reporte_id, $b['cuestionario_id'], $alias, $i);
        $stmtBloq->execute();
        $mapaBloques[$i] = $db->insert_id;
    }
    $stmtBloq->close();

$stmtCelda = $db->prepare("INSERT INTO reporte_celdas
        (columna_id, bloque_id, tipo_configuracion, atributo_principal_id,
         condicion_operador, condicion_valor, resultado_verdadero, resultado_falso,
         cruce_enumerar_attr_id, cruce_cuestionario_dest_id, cruce_origen_attr_id, cruce_dest_attr_id, cruce_devolver_attr_ids,
         agrupar_attr_ids, sumar_attr_ids, condiciones_multi, resultado_default_multi, valor_fijo, contador_filtros)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    $stmtForm = $db->prepare("INSERT INTO reporte_celda_formulas (celda_id, atributo_id, operador, orden) VALUES (?, ?, ?, ?)");

    foreach ($data['celdas'] as $llave => $conf) {
        if ($conf['tipo'] === 'VACIA') continue;
        
        list($i_b, $i_c) = explode('_', $llave);
        $id_col = $mapaColumnas[$i_c];
        $id_bloq = $mapaBloques[$i_b];
        
        $attr  = (!empty($conf['attr']) && $conf['attr'] !== '') ? $conf['attr'] : null;
        $c_op  = !empty($conf['op']) ? $conf['op'] : null;
        $c_val = isset($conf['val']) ? $conf['val'] : null;
        $r_ver = isset($conf['resVer']) ? $conf['resVer'] : null;
        $r_fal = isset($conf['resFal']) ? $conf['resFal'] : null;
        
        $cr_enum  = !empty($conf['cr_enum']) ? $conf['cr_enum'] : null;
        $cr_cuest = !empty($conf['cr_cuest']) ? $conf['cr_cuest'] : null;
        $cr_orig  = !empty($conf['cr_orig']) ? $conf['cr_orig'] : null;
        $cr_dest  = !empty($conf['cr_dest']) ? $conf['cr_dest'] : null;
        $cr_devolver = !empty($conf['cr_devolver']) && is_array($conf['cr_devolver']) ? json_encode($conf['cr_devolver']) : null;
        
        $agrupar_ids = !empty($conf['agrupar']) ? json_encode($conf['agrupar']) : null;
        $sumar_ids = !empty($conf['sumar']) ? json_encode($conf['sumar']) : null;

        if($conf['tipo'] === 'CRUCE_CONDICIONAL') {
            $cm_payload = [];
            if(!empty($conf['pregunta'])) $cm_payload['pregunta'] = $conf['pregunta'];
            if(!empty($conf['condiciones'])) $cm_payload['condiciones'] = $conf['condiciones'];
            $condiciones_multi = !empty($cm_payload) ? json_encode($cm_payload) : null;
        } else {
            $condiciones_multi = !empty($conf['condiciones']) ? json_encode($conf['condiciones']) : null;
        }

        $resultado_default_multi = isset($conf['resDefault']) ? $conf['resDefault'] : null;
        $valor_fijo = isset($conf['valor']) ? $conf['valor'] : null;
        $contador_filtros = !empty($conf['contador_filtros']) ? json_encode($conf['contador_filtros']) : null;

        $stmtCelda->bind_param("iisisssssssssssssss",
            $id_col, $id_bloq, $conf['tipo'], $attr, $c_op, $c_val, $r_ver, $r_fal,
            $cr_enum, $cr_cuest, $cr_orig, $cr_dest, $cr_devolver, $agrupar_ids, $sumar_ids,
            $condiciones_multi, $resultado_default_multi, $valor_fijo, $contador_filtros
        );
        $stmtCelda->execute();
        $celda_id = $db->insert_id;

        if ($conf['tipo'] === 'FORMULA' && !empty($conf['formula'])) {
            foreach ($conf['formula'] as $orden => $f) {
                if(!empty($f['attr'])){
                    $stmtForm->bind_param("issi", $celda_id, $f['attr'], $f['op'], $orden);
                    $stmtForm->execute();
                }
            }
        }
    }
    $stmtCelda->close();
    $stmtForm->close();

    $db->commit();

    $sql_unions =[];
    foreach ($data['bloques'] as $i_b => $b) {
        $b_cuest_id = intval($b['cuestionario_id']);
        $b_alias = addslashes(trim($b['alias']) ?: "Cuestionario $b_cuest_id");

        $req_attrs =[];
        $select_final =["base.id AS `ID_Registro`", "base.ciclo", "base.periodo"];
        $joins =[]; 
        $rn_selects = [];
        $needs_periodo_join = false;
        $needs_ciclo_group = false;
        $needs_periodo_group = false;

        foreach ($data['columnas'] as $i_c => $nombreColumna) {
            $c_nombre = "`" . str_replace('`', '``', $nombreColumna) . "`";
            $llave = $i_b . "_" . $i_c;
            $conf = $data['celdas'][$llave] ?? null;

            if (!$conf || $conf['tipo'] === 'VACIA') {
                $select_final[] = "NULL AS $c_nombre"; continue;
            }

            $tipo = $conf['tipo'];
            if ($tipo === 'DIRECTO') {
                $attr = intval($conf['attr']); 
                if($attr > 0) {
                    $req_attrs[] = $attr;
                    $select_final[] = "base.a_$attr AS $c_nombre";
                } else {
                    $select_final[] = "NULL AS $c_nombre";
                }
            }
            elseif ($tipo === 'CONDICION') {
                $attr = intval($conf['attr']);
                if($attr > 0) {
                    $req_attrs[] = $attr;
                    $op = $conf['op']; $val = addslashes(strtolower($conf['val']));
                    $r_ver = addslashes($conf['resVer']); $r_fal = addslashes($conf['resFal']);

                    $cond_sql = "1=0";
                    $val_len = mb_strlen($val);
                    switch($op) {
                        case 'ES_IGUAL_A': $cond_sql = "LOWER(base.a_$attr) = '$val'"; break;
                        case 'CONTIENE':   $cond_sql = "LOWER(base.a_$attr) LIKE '%$val%'"; break;
                        case 'NO_CONTIENE':$cond_sql = "LOWER(base.a_$attr) NOT LIKE '%$val%'"; break;
                        case 'EMPIEZA_CON':$cond_sql = "LOWER(LEFT(base.a_$attr, $val_len)) = '$val'"; break;
                        case 'TERMINA_CON': $cond_sql = "LOWER(RIGHT(base.a_$attr, $val_len)) = '$val'"; break;
                        case 'ES_DIFERENTE_A':$cond_sql = "LOWER(base.a_$attr) <> '$val'"; break;
                        case 'MAYOR_QUE': $cond_sql = "CAST(base.a_$attr AS DECIMAL(10,2)) > '$val'"; break;
                        case 'MENOR_QUE': $cond_sql = "CAST(base.a_$attr AS DECIMAL(10,2)) < '$val'"; break;
                    }
                    $select_final[] = "CASE WHEN $cond_sql THEN '$r_ver' ELSE '$r_fal' END AS $c_nombre";
                } else {
                    $select_final[] = "NULL AS $c_nombre";
                }
            }
            elseif ($tipo === 'ASIGNAR') {
                $valor_fijo = addslashes($conf['valor'] ?? '');
                $select_final[] = "'$valor_fijo' AS $c_nombre";
            }
            elseif ($tipo === 'CONDICION_MULTIPLE') {
                $condiciones = $conf['condiciones'] ?? [];
                $res_default = addslashes($conf['resDefault'] ?? '');
                
                if (empty($condiciones)) {
                    $select_final[] = "'$res_default' AS $c_nombre";
                } else {
                    $case_parts = [];
                    $used_attrs = [];
                    
                    foreach ($condiciones as $cond) {
                        if (empty($cond['attr'])) continue;
                        
                        $attr_name = $cond['attr'];
                        $attr_id = 0;
                        
                        if (is_numeric($attr_name)) {
                            $attr_id = intval($attr_name);
                        } elseif (is_string($attr_name)) {
                            $attr_result = $db->query("SELECT id FROM atributos WHERE nombre = '" . $db->real_escape_string($attr_name) . "' LIMIT 1");
                            if ($attr_row = $attr_result->fetch_assoc()) {
                                $attr_id = intval($attr_row['id']);
                            }
                        }
                        
                        if ($attr_id <= 0) continue;
                        
                        $used_attrs[] = $attr_id;
                        $op = $cond['op'] ?? 'CONTIENE';
                        $val = addslashes(strtolower($cond['val'] ?? ''));
                        $res = addslashes($cond['res'] ?? '');
                        
                        $cond_sql = "1=0";
                        $val_len = mb_strlen($val);
                        switch($op) {
                            case 'ES_IGUAL_A': $cond_sql = "LOWER(base.a_$attr_id) = '$val'"; break;
                            case 'CONTIENE':   $cond_sql = "LOWER(base.a_$attr_id) LIKE '%$val%'"; break;
                            case 'NO_CONTIENE':$cond_sql = "LOWER(base.a_$attr_id) NOT LIKE '%$val%'"; break;
                            case 'EMPIEZA_CON':$cond_sql = "LOWER(LEFT(base.a_$attr_id, $val_len)) = '$val'"; break;
                            case 'TERMINA_CON':$cond_sql = "LOWER(RIGHT(base.a_$attr_id, $val_len)) = '$val'"; break;
                            case 'ES_DIFERENTE_A':$cond_sql = "LOWER(base.a_$attr_id) <> '$val'"; break;
                            case 'MAYOR_QUE':
                                if ($is_mysql8) {
                                    $cond_sql = "CAST(REGEXP_REPLACE(base.a_$attr_id, '[^0-9.-]', '') AS DECIMAL(15,2)) > $val";
                                } else {
                                    $cond_sql = "CAST(REPLACE(REPLACE(REPLACE(base.a_$attr_id, '-', ''), '+', ''), ' ', '') AS DECIMAL(15,2)) > $val";
                                }
                                break;
                            case 'MENOR_QUE':
                                if ($is_mysql8) {
                                    $cond_sql = "CAST(REGEXP_REPLACE(base.a_$attr_id, '[^0-9.-]', '') AS DECIMAL(15,2)) < $val";
                                } else {
                                    $cond_sql = "CAST(REPLACE(REPLACE(REPLACE(base.a_$attr_id, '-', ''), '+', ''), ' ', '') AS DECIMAL(15,2)) < $val";
                                }
                                break;
                        }
                        
                        if ($res !== '') {
                            $case_parts[] = "WHEN $cond_sql THEN '$res'";
                        }
                    }
                    
                    foreach ($used_attrs as $ua) {
                        $req_attrs[] = $ua;
                    }
                    
                    if (empty($case_parts)) {
                        $select_final[] = "'$res_default' AS $c_nombre";
                    } else {
                        $case_sql = "CASE " . implode(" ", $case_parts) . " ELSE '$res_default' END";
                        $select_final[] = "$case_sql AS $c_nombre";
                    }
                }
            }
            elseif ($tipo === 'FORMULA') {
                if(empty($conf['formula'])) { $select_final[] = "0 AS $c_nombre"; } else {
                    $math_parts = [];
                    foreach($conf['formula'] as $f) {
                        $attr = intval($f['attr']); 
                        if($attr > 0) {
                            $req_attrs[] = $attr; $signo = $f['op'];
                            if ($is_mysql8) {
                                $clean = "IFNULL(CAST(REGEXP_REPLACE(base.a_$attr, '[^0-9.-]', '') AS DECIMAL(15,2)), 0)";
                            } else {
                                $clean = "IFNULL(CAST(REPLACE(REPLACE(REPLACE(base.a_$attr, '-', ''), '+', ''), ' ', '') AS DECIMAL(15,2)), 0)";
                            }
                            $math_parts[] = "$signo $clean";
                        }
                    }
                    if(!empty($math_parts)) {
                        $math_exp = ltrim(implode(" ", $math_parts), "+ ");
                        $select_final[] = "ROUND($math_exp, 0) AS $c_nombre";
                    } else {
                        $select_final[] = "0 AS $c_nombre";
                    }
                }
            }
            elseif ($tipo === 'CRUCE') {
                if (!$is_mysql8) {
                    $select_final[] = "NULL AS $c_nombre";
                    continue;
                }
                
                $enum_attr = intval($conf['cr_enum'] ?? 0); 
                $dest_cuest = intval($conf['cr_cuest'] ?? 0);
                $orig_attr = intval($conf['cr_orig'] ?? 0); 
                $dest_attr = intval($conf['cr_dest'] ?? 0); 
                
                $devolver_attrs = [];
                $cr_devolver = $conf['cr_devolver'] ?? [];
                if (is_string($cr_devolver)) {
                    $cr_devolver = json_decode($cr_devolver, true) ?? [];
                }
                if (is_array($cr_devolver)) {
                    foreach ($cr_devolver as $dev) {
                        $dev_int = intval($dev);
                        if ($dev_int > 0) {
                            $devolver_attrs[] = $dev_int;
                        }
                    }
                }

                if ($enum_attr == 0 || $dest_cuest == 0 || $orig_attr == 0 || $dest_attr == 0 || empty($devolver_attrs)) {
                    $select_final[] = "NULL AS $c_nombre";
                    continue;
                }

                $req_attrs[] = $enum_attr; 
                $req_attrs[] = $orig_attr;

                $rn_alias = "rn_cruce_{$i_b}_{$i_c}";
                $rn_selects[] = "ROW_NUMBER() OVER(PARTITION BY TRIM(LOWER(sub.a_$enum_attr)) ORDER BY sub.id ASC) AS $rn_alias";

                $cruce_attrs = implode(",", array_merge([$dest_attr], $devolver_attrs));
                $join_alias = "d_{$i_b}_{$i_c}";
                
                $sum_cases = [];
                foreach ($devolver_attrs as $idx => $dev_attr_id) {
                    $sum_cases[] = "SUM(CASE WHEN v.atributo_id = $dev_attr_id THEN CAST(REGEXP_REPLACE(v.valor, '[^0-9.-]', '') AS DECIMAL(15,2)) ELSE 0 END)";
                }
                $sum_case_sql = implode(" + ", $sum_cases);
                
                $joins[] = "LEFT JOIN (
                    SELECT join_key, return_val FROM (
                        SELECT TRIM(LOWER(MAX(CASE WHEN v.atributo_id = $dest_attr THEN v.valor END))) AS join_key,
                               CAST(ROUND($sum_case_sql) AS SIGNED) AS return_val,
                               ROW_NUMBER() OVER(PARTITION BY TRIM(LOWER(MAX(CASE WHEN v.atributo_id = $dest_attr THEN v.valor END))) ORDER BY e.id DESC) as rn
                        FROM entidades e LEFT JOIN valores v ON e.id = v.entidad_id AND v.atributo_id IN ($cruce_attrs) WHERE e.cuestionario_id = $dest_cuest GROUP BY e.id
                    ) t_inner WHERE rn = 1 AND join_key != ''
                ) $join_alias ON TRIM(LOWER(base.a_$orig_attr)) = $join_alias.join_key";

                $select_final[] = "CASE WHEN base.$rn_alias = 1 THEN $join_alias.return_val ELSE '' END AS $c_nombre";
            }
            elseif ($tipo === 'CRUCE_CONDICIONAL') {
                if (!$is_mysql8) {
                    $select_final[] = "NULL AS $c_nombre";
                    continue;
                }

                $enum_attr = intval($conf['cr_enum'] ?? 0);
                $dest_cuest = intval($conf['cr_cuest'] ?? 0);
                $orig_attr = intval($conf['cr_orig'] ?? 0);
                $dest_attr = intval($conf['cr_dest'] ?? 0);

                $devolver_attrs = [];
                $cr_devolver = $conf['cr_devolver'] ?? [];
                if (is_string($cr_devolver)) $cr_devolver = json_decode($cr_devolver, true) ?? [];
                if (is_array($cr_devolver)) {
                    foreach ($cr_devolver as $dev) {
                        $dev_int = intval($dev);
                        if ($dev_int > 0) $devolver_attrs[] = $dev_int;
                    }
                }

                $pregunta = $conf['pregunta'] ?? null;
                $pregunta_cuest = $pregunta ? intval($pregunta['cuestionario_id'] ?? 0) : 0;
                $pregunta_attr = $pregunta ? intval($pregunta['atributo_id'] ?? 0) : 0;
                $pregunta_op = $pregunta['operador'] ?? 'EXISTE';
                $pregunta_val = $pregunta['valor'] ?? '';

                if ($enum_attr == 0 || $dest_cuest == 0 || $orig_attr == 0 || $dest_attr == 0 || empty($devolver_attrs)) {
                    $select_final[] = "NULL AS $c_nombre";
                    continue;
                }

                $req_attrs[] = $enum_attr;
                $req_attrs[] = $orig_attr;

                $preg_conds = $pregunta['condiciones'] ?? [];
                foreach ($preg_conds as $pc) {
                    $pattr = intval($pc['attr'] ?? 0);
                    if ($pattr > 0) $req_attrs[] = $pattr;
                }

                $rn_alias = "rn_cc_{$i_b}_{$i_c}";
                $rn_selects[] = "ROW_NUMBER() OVER(PARTITION BY TRIM(LOWER(sub.a_$enum_attr)) ORDER BY sub.id ASC) AS $rn_alias";

                $cruce_attrs = implode(",", array_merge([$dest_attr], $devolver_attrs));
                $join_alias = "cc_{$i_b}_{$i_c}";

                $sum_cases = [];
                foreach ($devolver_attrs as $idx => $dev_attr_id) {
                    $sum_cases[] = "SUM(CASE WHEN v.atributo_id = $dev_attr_id THEN CAST(REGEXP_REPLACE(v.valor, '[^0-9.-]', '') AS DECIMAL(15,2)) ELSE 0 END)";
                }
                $sum_case_sql = implode(" + ", $sum_cases);

                $joins[] = "LEFT JOIN (
                    SELECT join_key, return_val FROM (
                        SELECT TRIM(LOWER(MAX(CASE WHEN v.atributo_id = $dest_attr THEN v.valor END))) AS join_key,
                               CAST(ROUND($sum_case_sql) AS SIGNED) AS return_val,
                               ROW_NUMBER() OVER(PARTITION BY TRIM(LOWER(MAX(CASE WHEN v.atributo_id = $dest_attr THEN v.valor END))) ORDER BY e.id DESC) as rn
                        FROM entidades e LEFT JOIN valores v ON e.id = v.entidad_id AND v.atributo_id IN ($cruce_attrs) WHERE e.cuestionario_id = $dest_cuest GROUP BY e.id
                    ) t_inner WHERE rn = 1 AND join_key != ''
                ) $join_alias ON TRIM(LOWER(base.a_$orig_attr)) = $join_alias.join_key";

                $pre_check_expr = "FALSE";
                $preg_condiciones = $pregunta['condiciones'] ?? [];
                if ($pregunta_cuest > 0 && !empty($preg_condiciones) && is_array($preg_condiciones)) {
                    $or_clauses = [];
                    foreach ($preg_condiciones as $pc) {
                        $pattr = intval($pc['attr'] ?? 0);
                        $pop = $pc['op'] ?? 'ES_IGUAL_A';
                        $pval = $db->real_escape_string($pc['val'] ?? '');
                        if ($pattr == 0) continue;

                        $pcmp = '';
                        switch ($pop) {
                            case 'CONTIENE': $pcmp = "LOWER(pv.valor) LIKE LOWER('%$pval%')"; break;
                            case 'ES_IGUAL_A': $pcmp = "TRIM(LOWER(pv.valor)) = TRIM(LOWER('$pval'))"; break;
                            case 'NO_CONTIENE': $pcmp = "LOWER(pv.valor) NOT LIKE LOWER('%$pval%')"; break;
                            case 'EMPIEZA_CON': $pcmp = "LOWER(pv.valor) LIKE LOWER('$pval%')"; break;
                            case 'TERMINA_CON': $pcmp = "LOWER(pv.valor) LIKE LOWER('%$pval')"; break;
                            case 'MAYOR_QUE': $pcmp = "CAST(pv.valor AS DECIMAL(15,2)) > CAST('$pval' AS DECIMAL(15,2))"; break;
                            case 'MENOR_QUE': $pcmp = "CAST(pv.valor AS DECIMAL(15,2)) < CAST('$pval' AS DECIMAL(15,2))"; break;
                            case 'ES_DIFERENTE_A': $pcmp = "TRIM(LOWER(pv.valor)) <> TRIM(LOWER('$pval'))"; break;
                        }
                        if ($pcmp) $or_clauses[] = "EXISTS (SELECT 1 FROM valores pv WHERE pv.entidad_id = pe.id AND pv.atributo_id = $pattr AND $pcmp)";
                    }
                    if (!empty($or_clauses)) {
                        $pre_check_expr = "EXISTS (SELECT 1 FROM entidades pe WHERE pe.cuestionario_id = $pregunta_cuest AND EXISTS (SELECT 1 FROM valores pvc WHERE pvc.entidad_id = pe.id AND pvc.atributo_id = $enum_attr AND TRIM(LOWER(pvc.valor)) = TRIM(LOWER(base.a_$enum_attr))) AND (" . implode(" OR ", $or_clauses) . "))";
                    }
                }

                $multi = $conf['condiciones'] ?? [];
                $multi_expr = "$join_alias.return_val";
                if (!empty($multi) && is_array($multi)) {
                    $cases = [];
                    foreach ($multi as $m) {
                        $mattr = intval($m['attr'] ?? 0);
                        $mop = $m['op'] ?? 'ES_IGUAL_A';
                        $mval = $db->real_escape_string($m['val'] ?? '');
                        if ($mattr == 0) continue;
                        $req_attrs[] = $mattr;

                        $cmp = '';
                        switch ($mop) {
                            case 'ES_IGUAL_A': $cmp = "TRIM(LOWER(base.a_$mattr)) = TRIM(LOWER('$mval'))"; break;
                            case 'ES_DIFERENTE_A': $cmp = "TRIM(LOWER(base.a_$mattr)) <> TRIM(LOWER('$mval'))"; break;
                            case 'CONTIENE': $cmp = "LOWER(base.a_$mattr) LIKE LOWER('%$mval%')"; break;
                            case 'NO_CONTIENE': $cmp = "LOWER(base.a_$mattr) NOT LIKE LOWER('%$mval%')"; break;
                            case 'EMPIEZA_CON': $cmp = "LOWER(base.a_$mattr) LIKE LOWER('$mval%')"; break;
                            case 'TERMINA_CON': $cmp = "LOWER(base.a_$mattr) LIKE LOWER('%$mval')"; break;
                            case 'MAYOR_QUE': $cmp = "CAST(base.a_$mattr AS DECIMAL(15,2)) > CAST('$mval' AS DECIMAL(15,2))"; break;
                            case 'MENOR_QUE': $cmp = "CAST(base.a_$mattr AS DECIMAL(15,2)) < CAST('$mval' AS DECIMAL(15,2))"; break;
                        }
                        if ($cmp) $cases[] = "WHEN $cmp THEN $join_alias.return_val";
                    }
                    if (!empty($cases)) {
                        $multi_expr = "CASE " . implode(" ", $cases) . " ELSE 0 END";
                    }
                }

                $select_final[] = "CASE WHEN base.$rn_alias = 1 THEN (CASE WHEN $pre_check_expr THEN 0 ELSE $multi_expr END) ELSE '' END AS $c_nombre";
            }
            elseif ($tipo === 'CRUCE_BD') {
                if (!$is_mysql8) {
                    $select_final[] = "NULL AS $c_nombre";
                    continue;
                }
                
                $dest_cuest = intval($conf['cr_cuest'] ?? 0);
                $orig_attr = intval($conf['cr_orig'] ?? 0); 
                $dest_attr = intval($conf['cr_dest'] ?? 0); 
                
                $devolver_attrs = [];
                $cr_devolver = $conf['cr_devolver'] ?? [];
                if (is_string($cr_devolver)) {
                    $cr_devolver = json_decode($cr_devolver, true) ?? [];
                }
                if (is_array($cr_devolver)) {
                    foreach ($cr_devolver as $dev) {
                        $dev_int = intval($dev);
                        if ($dev_int > 0) {
                            $devolver_attrs[] = $dev_int;
                        }
                    }
                }

                if ($dest_cuest == 0 || $orig_attr == 0 || $dest_attr == 0 || empty($devolver_attrs)) {
                    $select_final[] = "NULL AS $c_nombre";
                    continue;
                }

                $req_attrs[] = $orig_attr;

                $cruce_attrs = implode(",", array_merge([$dest_attr], $devolver_attrs));
                $join_alias = "d_{$i_b}_{$i_c}";
                
                $devolver_sql_parts = [];
                $devolver_sql_parts[] = "TRIM(LOWER(MAX(CASE WHEN v.atributo_id = $dest_attr THEN v.valor END))) AS join_key";
                foreach ($devolver_attrs as $idx => $dev_attr_id) {
                    $devolver_sql_parts[] = "MAX(CASE WHEN v.atributo_id = $dev_attr_id THEN v.valor END) AS dev_$idx";
                }
                $devolver_sql = implode(", ", $devolver_sql_parts);
                
                $joins[] = "LEFT JOIN (
                    SELECT $devolver_sql
                    FROM entidades e LEFT JOIN valores v ON e.id = v.entidad_id AND v.atributo_id IN ($cruce_attrs)
                    WHERE e.cuestionario_id = $dest_cuest
                    GROUP BY e.id
                    HAVING join_key != ''
                ) $join_alias ON TRIM(LOWER(base.a_$orig_attr)) = $join_alias.join_key";

                $calc_expr = [];
                foreach ($devolver_attrs as $idx => $dev_attr_id) {
                    $calc_expr[] = "CASE WHEN $join_alias.dev_$idx REGEXP '^-?[0-9]+(\\.[0-9]+)?$' THEN CAST($join_alias.dev_$idx AS DECIMAL(15,4)) ELSE $join_alias.dev_$idx END";
                }
                $final_expr = implode(", ", $calc_expr);
                $select_final[] = "CONCAT_WS('', $final_expr) AS $c_nombre";
            }
            elseif ($tipo === 'CONTADOR') {
                if (!$is_mysql8) {
                    $select_final[] = "0 AS $c_nombre";
                    continue;
                }
                
                $agrupar_raw = !empty($conf['agrupar']) ? $conf['agrupar'] : [];
                $sumar_raw = !empty($conf['sumar']) ? $conf['sumar'] : [];
                
                if (empty($sumar_raw)) {
                    $select_final[] = "0 AS $c_nombre";
                    continue;
                }
                
                $agrupar_attrs = [];
                $sumar_attrs = [];
                
                foreach ($agrupar_raw as $ag) {
                    if (is_numeric($ag)) {
                        $intval = intval($ag);
                        if ($intval > 0) {
                            $agrupar_attrs[] = $intval;
                        }
                    } elseif (is_string($ag) && trim($ag) !== '') {
                        $attr_nombre = $db->real_escape_string(trim($ag));
                        $attr_result = $db->query("SELECT id FROM atributos WHERE nombre = '$attr_nombre' LIMIT 1");
                        if ($attr_row = $attr_result->fetch_assoc()) {
                            $agrupar_attrs[] = $attr_row['id'];
                        }
                    }
                }
                
                foreach ($sumar_raw as $sm) {
                    if (is_numeric($sm)) {
                        $intval = intval($sm);
                        if ($intval > 0) {
                            $sumar_attrs[] = $intval;
                        }
                    } elseif (is_string($sm) && trim($sm) !== '') {
                        $attr_nombre = $db->real_escape_string(trim($sm));
                        $attr_result = $db->query("SELECT id FROM atributos WHERE nombre = '$attr_nombre' LIMIT 1");
                        if ($attr_row = $attr_result->fetch_assoc()) {
                            $sumar_attrs[] = $attr_row['id'];
                        }
                    }
                }
                
                if (empty($sumar_attrs)) {
                    $select_final[] = "0 AS $c_nombre";
                    continue;
                }

                $filtros_raw = !empty($conf['contador_filtros']) && is_array($conf['contador_filtros']) ? $conf['contador_filtros'] : [];
                $subnivel_filter_sql = "";
                $subnivel_join_sql = "";
                if (!empty($filtros_raw)) {
                    $filtros_norm = [];
                    foreach ($filtros_raw as $f) {
                        if (is_array($f) && isset($f['var'], $f['val'])) {
                            $v = trim((string)$f['var']);
                            $x = trim((string)$f['val']);
                            if ($v !== '' && $x !== '') $filtros_norm[] = ['var' => $v, 'val' => $x];
                        } elseif (is_string($f) && trim($f) !== '') {
                            $filtros_norm[] = ['var' => 'SUBNIVEL', 'val' => trim($f)];
                        }
                    }
                    if (!empty($filtros_norm)) {
                        $alias_idx = 0;
                        $join_parts = [];
                        $where_parts = [];
                        foreach ($filtros_norm as $f) {
                            $var_nombre = $db->real_escape_string($f['var']);
                            $var_val = $db->real_escape_string($f['val']);
                            $res_a = $db->query("SELECT id FROM atributos WHERE nombre = '$var_nombre' LIMIT 1");
                            if ($row_a = $res_a->fetch_assoc()) {
                                $aid = intval($row_a['id']);
                                $alias = "v_fil_$alias_idx";
                                $alias_idx++;
                                $join_parts[] = "LEFT JOIN valores $alias ON e.id = $alias.entidad_id AND $alias.atributo_id = $aid";
                                $where_parts[] = "$alias.valor = '" . $var_val . "'";
                            }
                        }
                        $subnivel_join_sql = implode(" ", $join_parts);
                        $subnivel_filter_sql = "AND " . implode(" AND ", $where_parts);
                    }
                }

                $sumar_list = implode(",", $sumar_attrs);
                
                $sum_attr_cases = [];
                $sum_attr_join = "LEFT JOIN valores v_s ON e.id = v_s.entidad_id AND v_s.atributo_id IN ($sumar_list)";
                foreach ($sumar_attrs as $sa) {
                    $sum_attr_cases[] = "SUM(IF(v_s.atributo_id = $sa, CAST(REGEXP_REPLACE(v_s.valor, '[^0-9.]', '') AS DECIMAL(15,2)), 0))";
                }
                $sum_case_sql = implode(" + ", $sum_attr_cases);
                
                $grp_attr_aliases = [];
                $grp_attr_cases = [];
                $grp_attr_joins = [];
                $grp_select_aliases = [];
                $idx = 0;
                foreach ($agrupar_attrs as $aa) {
                    $alias = "v_g_$idx";
                    $grp_attr_aliases[] = $alias;
                    $grp_attr_cases[] = "MAX(CASE WHEN $alias.atributo_id = $aa THEN $alias.valor END) AS grp_$aa";
                    $grp_attr_joins[] = "LEFT JOIN valores $alias ON e.id = $alias.entidad_id AND $alias.atributo_id = $aa";
                    $grp_select_aliases[] = "grp_$aa";
                    $idx++;
                }
                $grp_attr_join = implode(" ", $grp_attr_joins);
                $grp_case_sql = implode(", ", $grp_attr_cases);
                $grp_select_sql = implode(", ", $grp_select_aliases);
                
                $contador_sql = "
                    SELECT MIN(e_sum.id) as primero_id
                    FROM (
                        SELECT e.id, cli.nombre as ciclo, peri.nombre as periodo,
                               $grp_case_sql,
                               ($sum_case_sql) as individual_sum
                        FROM entidades e
                        INNER JOIN cargas c ON e.carga_id = c.id
                        INNER JOIN ciclos cli ON c.ciclo_id = cli.id
                        INNER JOIN periodos peri ON c.periodo_id = peri.id
                        $grp_attr_join
                        $sum_attr_join
                        $subnivel_join_sql
                        WHERE e.cuestionario_id = $b_cuest_id
                        $subnivel_filter_sql
                        GROUP BY e.id, cli.nombre, peri.nombre
                        HAVING individual_sum > 0
                    ) AS e_sum
                    GROUP BY ciclo, periodo, $grp_select_sql
                ";
                
                $contador_alias = "contador_t_{$i_b}_{$i_c}";
                $joins[] = "LEFT JOIN ($contador_sql) $contador_alias ON base.id = $contador_alias.primero_id";
                
                $select_final[] = "IF($contador_alias.primero_id IS NOT NULL, 1, 0) AS $c_nombre";
            }
        }

        $req_attrs = array_filter(array_unique($req_attrs));
        $pivot_selects =[];
        foreach($req_attrs as $attr) { $pivot_selects[] = "MAX(CASE WHEN v.atributo_id = $attr THEN v.valor END) AS a_$attr"; }

        $base_select = "SELECT e.id, cli.nombre as ciclo";
        $needs_periodo = $needs_periodo_join || $needs_periodo_group;
        if($needs_periodo) {
            $base_select .= ", peri.nombre as periodo";
        } else {
            $base_select .= ", '' as periodo";
        }
        if(!empty($pivot_selects)) $base_select .= ", " . implode(", ", $pivot_selects);
        $base_select .= ", $i_b as orden_bloque";
        
        // Agregar orden_bloque al SELECT externo (select_final)
        $select_final[] = "base.orden_bloque";

        $valores_filter = "";
        if (!empty($req_attrs)) {
            $attrs_list = implode(",", $req_attrs);
            $valores_filter = "AND v.atributo_id IN ($attrs_list)";
        }

        $periodo_join = $needs_periodo ? "INNER JOIN periodos peri ON c.periodo_id = peri.id" : "";
        
        $group_by_parts = ["e.id", "cli.nombre"];
        if ($needs_periodo) {
            $group_by_parts[] = "peri.nombre";
        }
        $group_by_str = implode(", ", $group_by_parts);

        $base_sql = "$base_select FROM entidades e LEFT JOIN valores v ON e.id = v.entidad_id $valores_filter INNER JOIN cargas c ON e.carga_id = c.id INNER JOIN ciclos cli ON c.ciclo_id = cli.id $periodo_join WHERE e.cuestionario_id = $b_cuest_id GROUP BY $group_by_str";

        if(!empty($rn_selects)) { 
            $base_sql = "SELECT sub.*, " . implode(", ", $rn_selects) . " FROM ($base_sql) sub"; 
        }
        
        $block_sql = "SELECT \n  " . implode(",\n  ", $select_final) . "\nFROM (\n$base_sql\n) base \n" . implode("\n", $joins);
        $sql_unions[] = $block_sql;
    }

    if (!empty($sql_unions)) {
        if ($is_mysql8) {
            $db->query("CREATE INDEX IF NOT EXISTS idx_ent_carga ON entidades(carga_id)");
            $db->query("CREATE INDEX IF NOT EXISTS idx_ent_cuest ON entidades(cuestionario_id)");
            $db->query("CREATE INDEX IF NOT EXISTS idx_carga_ciclo ON cargas(ciclo_id)");
            $db->query("CREATE INDEX IF NOT EXISTS idx_val_entidad ON valores(entidad_id)");
        }
        
        $final_view_sql = implode("\nUNION ALL\n", $sql_unions);
        
        // Agregar ORDER BY para respetar el orden de los bloques
        $final_view_sql = "SELECT * FROM ($final_view_sql) AS combined ORDER BY orden_bloque, ID_Registro";
        
        $table_name = "temp_reporte_" . $reporte_id;
        $view_name = "vista_reporte_" . $reporte_id;
        
        // Crear tabla materializada
        $db->query("DROP TABLE IF EXISTS `$table_name`");
        $create_result = $db->query("CREATE TABLE `$table_name` AS $final_view_sql");
        if (!$create_result) {
            throw new Exception("Error al crear tabla: " . $db->error . "\n\nSQL: " . substr($final_view_sql, 0, 500));
        }
        
        // Crear índice para pagination rápido
        $db->query("CREATE INDEX idx_id_registro ON `$table_name`(ID_Registro)");
        
        // Mantener la vista también para compatibilidad
        $db->query("DROP VIEW IF EXISTS `$view_name`");
        if ($is_mysql8) {
            $db->query("CREATE OR REPLACE VIEW `$view_name` AS $final_view_sql");
        } else {
            $db->query("CREATE VIEW `$view_name` AS $final_view_sql");
        }
        
        // Limpiar caché del reporte para que se vean datos frescos
        ReporteCache::clear($reporte_id);

        // Si es el Concentrado General (reporte 6), también limpiar el cache
        // del módulo de Ubicaciones y regenerar la tabla optimizada
        // ya que este consume la vista del reporte
        if ((int)$reporte_id === 6) {
            $cache_ubicaciones = sys_get_temp_dir() . '/ubi_escuelas_raw_4.json.gz';
            if (file_exists($cache_ubicaciones)) {
                @unlink($cache_ubicaciones);
                error_log("guardar_reporte: Cache de ubicaciones borrado tras regenerar reporte 6: $cache_ubicaciones");
            }
            // También limpiar caches del DataCache del reporte de ubicaciones
            $cache_pattern = sys_get_temp_dir() . '/data_cache_*.json.gz';
            foreach (glob($cache_pattern) as $f) {
                $content = @file_get_contents($f);
                if ($content !== false) {
                    $data = @gzdecode($content);
                    if ($data !== false) {
                        $json = @json_decode($data, true);
                        if ($json !== null && isset($json['datos']) && is_string($json['datos']) && strpos($json['datos'], 'ubi_escuelas_raw') !== false) {
                            @unlink($f);
                        }
                    }
                }
            }

            // Regenerar la tabla optimizada vista_ubicaciones_optimizada
            // que consume el módulo de Ubicaciones.
            //
            // IMPORTANTE: este script SOLO actualiza las columnas del concentrado
            // (MATRICULA, DOCENTES, GRUPOS, ESCUELAS, etc.). NO toca las columnas
            // que vienen del SIC loader (LATITUD, LONGITUD, AMBITO).
            // Para preservar coordenadas, hacemos backup + restore de esas columnas.
            $tabla_ubi_opt = 'vista_ubicaciones_optimizada';
            error_log("guardar_reporte: Regenerando tabla $tabla_ubi_opt (solo columnas del concentrado)...");

            // ============================================================
            // RESPALDAR LATITUD, LONGITUD, AMBITO antes del DROP para restaurarlas
            // después. Estas columnas las carga el SIC loader, no el concentrado.
            // ============================================================
            $db->query("DROP TEMPORARY TABLE IF EXISTS _ubi_opt_backup");
            $db->query("CREATE TEMPORARY TABLE _ubi_opt_backup (
                CV_CCT VARCHAR(20) PRIMARY KEY,
                LATITUD DECIMAL(12,8),
                LONGITUD DECIMAL(12,8),
                AMBITO  VARCHAR(50)
            ) ENGINE=Memory DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $db->query("INSERT IGNORE INTO _ubi_opt_backup (CV_CCT, LATITUD, LONGITUD, AMBITO)
                SELECT CV_CCT, LATITUD, LONGITUD, AMBITO
                FROM $tabla_ubi_opt
                WHERE LATITUD IS NOT NULL OR LONGITUD IS NOT NULL OR AMBITO IS NOT NULL");
            $filas_backup = $db->affected_rows;
            error_log("guardar_reporte: Backup SIC: $filas_backup filas con LAT/LONG/AMBITO");

            $db->query("DROP TABLE IF EXISTS $tabla_ubi_opt");

            $sql_create_opt = "CREATE TABLE $tabla_ubi_opt (
                ID INT AUTO_INCREMENT PRIMARY KEY,
                CICLO VARCHAR(20),
                CV_CCT VARCHAR(20),
                NOMBRE TEXT,
                MUNICIPIO VARCHAR(200),
                LOCALIDAD VARCHAR(200),
                CONTROL VARCHAR(100),
                SUBCONTROL VARCHAR(200),
                TURNO VARCHAR(50),
                ZONA VARCHAR(50),
                NIVEL VARCHAR(100),
                SUBNIVEL VARCHAR(200),
                TIPO VARCHAR(200) DEFAULT NULL,
                MODALIDAD VARCHAR(200) DEFAULT NULL,
                CARRERA VARCHAR(255) DEFAULT NULL,
                MATRICULA INT DEFAULT 0,
                MATRICULA_HOMBRES INT DEFAULT 0,
                MATRICULA_MUJERES INT DEFAULT 0,
                DOCENTES INT DEFAULT 0,
                GRUPOS INT DEFAULT 0,
                ESCUELAS_INI INT DEFAULT 0,
                LATITUD DECIMAL(12,8),
                LONGITUD DECIMAL(12,8),
                INDEX idx_cct (CV_CCT),
                INDEX idx_municipio (MUNICIPIO),
                INDEX idx_nivel (NIVEL),
                INDEX idx_subnivel (SUBNIVEL),
                INDEX idx_tipo (TIPO),
                INDEX idx_modalidad (MODALIDAD),
                INDEX idx_ciclo (CICLO)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            if(!$db->query($sql_create_opt)) {
                error_log("guardar_reporte: Error creando tabla $tabla_ubi_opt: " . $db->error);
            } else {
                // INSERT solo con datos del concentrado (NO incluye LAT/LONG/AMBITO).
                // Esas columnas quedan NULL y las restaura el UPDATE posterior desde el backup.
                $sql_insert_opt = "
                INSERT INTO $tabla_ubi_opt
                    (CICLO, CV_CCT, NOMBRE, MUNICIPIO, LOCALIDAD, CONTROL, SUBCONTROL, TURNO, ZONA, NIVEL, SUBNIVEL, TIPO, MODALIDAD, CARRERA, MATRICULA, MATRICULA_HOMBRES, MATRICULA_MUJERES, DOCENTES, GRUPOS, ESCUELAS_INI)
                SELECT
                    c.ciclo,
                    c.CV_CCT,
                    MAX(c.NOMBRE) AS NOMBRE,
                    MAX(c.MUNICIPIO) AS MUNICIPIO,
                    MAX(c.LOCALIDAD) AS LOCALIDAD,
                    MAX(c.CONTROL) AS CONTROL,
                    MAX(c.SUBCONTROL) AS SUBCONTROL,
                    MAX(c.TURNO) AS TURNO,
                    MAX(c.ZONA) AS ZONA,
                    c.NIVEL,
                    c.SUBNIVEL,
                    MAX(c.TIPO) AS TIPO,
                    MAX(c.MODALIDAD) AS MODALIDAD,
                    c.CARRERA,
                    SUM(CAST(IFNULL(c.`MATRICULA TOTAL`, 0) AS UNSIGNED)) AS MATRICULA,
                    SUM(CAST(IFNULL(c.`MATRICULA TOTAL HOMBRES`, 0) AS UNSIGNED)) AS MATRICULA_HOMBRES,
                    SUM(CAST(IFNULL(c.`MATRICULA TOTAL MUJERES`, 0) AS UNSIGNED)) AS MATRICULA_MUJERES,
                    SUM(CAST(IFNULL(c.`DOCENTES TOTAL`, 0) AS UNSIGNED)) AS DOCENTES,
                    SUM(CAST(IFNULL(c.`GRUPOS TOTAL`, 0) AS UNSIGNED)) AS GRUPOS,
                    SUM(CAST(IFNULL(c.`ESCUELAS INICIO`, 0) AS UNSIGNED)) AS ESCUELAS_INI
                FROM vista_reporte_6 c
                WHERE c.CV_CCT IS NOT NULL AND c.CV_CCT != ''
                GROUP BY c.ciclo, c.CV_CCT, c.NIVEL, c.SUBNIVEL, c.CARRERA, c.TURNO, c.TIPO, c.MODALIDAD
                ";
                if($db->query($sql_insert_opt)) {
                    $filas = $db->affected_rows;
                    error_log("guardar_reporte: Tabla $tabla_ubi_opt regenerada con $filas filas (datos del concentrado)");

                    // ============================================================
                    // RESTAURAR columnas SIC (LATITUD, LONGITUD, AMBITO) desde el backup
                    // para no perder los datos del módulo de Ubicaciones.
                    // Esta es la parte crítica del fix: el concentrado NO debe
                    // sobreescribir estas columnas, solo actualiza las del concentrado.
                    // ============================================================
                    $db->query("UPDATE $tabla_ubi_opt v
                        INNER JOIN _ubi_opt_backup b ON v.CV_CCT = b.CV_CCT
                        SET v.LATITUD = b.LATITUD,
                            v.LONGITUD = b.LONGITUD,
                            v.AMBITO  = b.AMBITO");
                    $filas_restauradas = $db->affected_rows;
                    error_log("guardar_reporte: Restauradas $filas_restauradas filas con datos SIC preservados");

                    // Para CCTs que están en el backup (SIC) pero NO en el concentrado nuevo
                    // (ej: escuelas dadas de baja), insertarlos como filas inactivas
                    // para que el mapa los muestre con coordenadas pero sin datos del concentrado.
                    $db->query("INSERT INTO $tabla_ubi_opt
                        (CICLO, CV_CCT, LATITUD, LONGITUD, AMBITO, MATRICULA, DOCENTES, GRUPOS, ESCUELAS_INI)
                        SELECT '(sin ciclo)', b.CV_CCT, b.LATITUD, b.LONGITUD, b.AMBITO, 0, 0, 0, 0
                        FROM _ubi_opt_backup b
                        LEFT JOIN $tabla_ubi_opt v ON v.CV_CCT = b.CV_CCT
                        WHERE v.CV_CCT IS NULL");
                    $filas_sin_conc = $db->affected_rows;
                    if($filas_sin_conc > 0) {
                        error_log("guardar_reporte: Agregadas $filas_sin_conc CCTs que no están en el concentrado pero sí en SIC");
                    }

                    $db->query("DROP TEMPORARY TABLE _ubi_opt_backup");

                    $check_coords = $db->query("SELECT COUNT(CASE WHEN LATITUD IS NOT NULL AND LATITUD != 0 THEN 1 END) AS con_coords FROM $tabla_ubi_opt");
                    if($check_coords) {
                        $crow = $check_coords->fetch_assoc();
                        error_log("guardar_reporte: Tabla $tabla_ubi_opt tiene " . $crow['con_coords'] . " registros con coordenadas");
                    }
                } else {
                    error_log("guardar_reporte: Error insertando datos en $tabla_ubi_opt: " . $db->error);
                }
            }
        }
    }

    echo json_encode(['status' => 'success', 'id' => $reporte_id]);

} catch (Exception $e) {
    if (isset($db) && $db->errno) {
        $db->rollback();
    }
    $errMsg = $e->getMessage();
    error_log("guardar_reporte error: " . $errMsg);
    echo json_encode(['status' => 'error', 'message' => $errMsg]);
}
?>