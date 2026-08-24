<?php
if(function_exists('opcache_reset')) {
    opcache_reset();
}

if(!defined('IN_PUBLIC_MENU')) {
    define('IN_PUBLIC_MENU', true);
}

include __DIR__ . "/../includes/conexion.php";

class MenuDataCache {
    private static $cache_dir;
    private static $ttl = 600;
    public static function init() { self::$cache_dir = sys_get_temp_dir(); }
    public static function get($key) {
        $cache_file = self::$cache_dir . '/menu_cache_' . md5($key) . '.json';
        if(!file_exists($cache_file)) return false;
        $mtime = filemtime($cache_file);
        if((time() - $mtime) > self::$ttl) return false;
        $content = file_get_contents($cache_file);
        if($content === false) return false;
        return json_decode($content, true);
    }
    public static function set($key, $data) {
        $cache_file = self::$cache_dir . '/menu_cache_' . md5($key) . '.json';
        $json = json_encode($data);
        $temp_file = $cache_file . '.tmp';
        $written = file_put_contents($temp_file, $json, LOCK_EX);
        if($written === false) return false;
        if(!rename($temp_file, $cache_file)) { @unlink($temp_file); return false; }
        return true;
    }
    public static function clear($key) {
        $cache_file = self::$cache_dir . '/menu_cache_' . md5($key) . '.json';
        @unlink($cache_file);
    }
}

MenuDataCache::init();

$reporte_id = 6;
$tabla_sistema = "temp_reporte_{$reporte_id}";
$tabla_vista = "vista_rep_{$reporte_id}_concentrado_general";
$tabla_temp = "temp_rep_{$reporte_id}_concentrado_general";

$tabla_origen = null;
$check = $db->query("SHOW TABLES LIKE '$tabla_sistema'");
if($check && $check->num_rows > 0) {
    $tabla_origen = $tabla_sistema;
} else {
    $check = $db->query("SHOW TABLES LIKE '$tabla_temp'");
    if($check && $check->num_rows > 0) {
        $tabla_origen = $tabla_temp;
    } else {
        $check = $db->query("SHOW TABLES LIKE '$tabla_vista'");
        if($check && $check->num_rows > 0) {
            $tabla_origen = $tabla_vista;
        }
    }
}

$total_registros = 0;
$nombre_reporte = "Concentrado General";
$ultima_actualizacion = null;

if($tabla_origen) {
    $cache_key = 'concentrado_meta_' . $tabla_origen;
    $cached = MenuDataCache::get($cache_key);
    if($cached !== false) {
        $total_registros = $cached['total'];
        $ultima_actualizacion = $cached['updated'];
    } else {
        $dbname = $db->real_escape_string($db->query("SELECT DATABASE()")->fetch_row()[0]);
        $tn = $db->real_escape_string($tabla_origen);
        $cnt = $db->query("SELECT COUNT(*) AS c FROM `$tabla_origen`");
        if($cnt) $total_registros = (int)$cnt->fetch_assoc()['c'];
        $tinfo = $db->query("SELECT CREATE_TIME, UPDATE_TIME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '$dbname' AND TABLE_NAME = '$tn'");
        $tbl_update = null;
        if($tinfo) {
            $trow = $tinfo->fetch_assoc();
            $tbl_update = $trow['UPDATE_TIME'] ?? $trow['CREATE_TIME'] ?? null;
        }

        // Obtener la fecha mas reciente de todas las fuentes para mayor precision
        $candidatas = [];
        if($tbl_update) $candidatas[] = $tbl_update;
        $r_sic = $db->query("SELECT MAX(fecha_fin) AS f FROM cargas WHERE cuestionario_id = 50 AND estado = 'completado' AND fecha_fin IS NOT NULL");
        if($r_sic && $r = $r_sic->fetch_assoc() && !empty($r['f'])) $candidatas[] = $r['f'];
        $r_rep = $db->query("SELECT MAX(updated_at) AS f FROM reportes WHERE id = " . (int)$reporte_id);
        if($r_rep && $r = $r_rep->fetch_assoc() && !empty($r['f'])) $candidatas[] = $r['f'];

        if(!empty($candidatas)) {
            usort($candidatas, function($a, $b) { return strtotime($b) - strtotime($a); });
            $ultima_actualizacion = $candidatas[0];
        }

        MenuDataCache::set($cache_key, ['total' => $total_registros, 'updated' => $ultima_actualizacion]);
    }
}

$res_rep = $db->query("SELECT nombre FROM reportes WHERE id = " . (int)$reporte_id);
if($res_rep && $rrow = $res_rep->fetch_assoc()) {
    $nombre_reporte = $rrow['nombre'];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema Estadístico 911 - Portal Público</title>
    <link rel="icon" type="image/png" href="../favicon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap"></noscript>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"></noscript>
    <style>
        :root {
            --primary: #611232;
            --primary-hover: #4a0f26;
            --primary-light: #fce4ec;
            --bg-body: #f5f6fa;
            --card-bg: #ffffff;
            --text-main: #1a1a2e;
            --text-muted: #6b7280;
            --border: #e5e7eb;
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.05), 0 1px 2px rgba(0,0,0,0.03);
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.08), 0 2px 4px -1px rgba(0,0,0,0.04);
            --shadow-lg: 0 10px 20px -3px rgba(0,0,0,0.10), 0 4px 6px -2px rgba(0,0,0,0.05);
            --radius: 14px;
            --radius-sm: 8px;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }
        html, body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background-color: var(--bg-body);
            color: var(--text-main);
            line-height: 1.6;
            -webkit-font-smoothing: antialiased;
        }
        body { min-height: 100vh; }

        .public-header {
            background: linear-gradient(135deg, #611232 0%, #8f1f2c 100%);
            color: white;
            padding: 24px 30px;
            box-shadow: 0 4px 20px rgba(97, 18, 50, 0.25);
            position: relative;
            overflow: hidden;
        }
        .public-header::before {
            content: '';
            position: absolute; top: 0; right: 0; bottom: 0; left: 0;
            background: radial-gradient(circle at 80% 30%, rgba(255,255,255,0.08) 0%, transparent 50%);
            pointer-events: none;
        }
        .public-header-inner {
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            position: relative; z-index: 1;
        }
        .public-header-brand { display: flex; align-items: center; gap: 16px; }
        .public-header-logo {
            width: 56px; height: 56px;
            display: flex; align-items: center; justify-content: center;
        }
        .public-header-logo svg { width: 32px; height: 32px; }
        .public-header h1 { font-size: 1.5rem; font-weight: 700; line-height: 1.2; letter-spacing: -0.02em; }
        .public-header .subtitle { font-size: 0.85rem; opacity: 0.85; font-weight: 400; margin-top: 2px; }
        .public-header .badges { display: flex; gap: 8px; flex-wrap: wrap; }
        .public-header .badge {
            background: rgba(255,255,255,0.18);
            padding: 8px 14px;
            border-radius: 20px;
            font-size: 0.78rem;
            display: inline-flex; align-items: center; gap: 6px;
            font-weight: 500;
            border: 1px solid rgba(255,255,255,0.15);
            backdrop-filter: blur(8px);
        }

        .container { max-width: 1400px; margin: 0 auto; padding: 32px 24px 60px; }

        .intro-section { text-align: center; margin-bottom: 36px; }
        .intro-section h2 { color: var(--primary); font-size: 2.2rem; font-weight: 800; letter-spacing: -0.03em; margin: 0 0 12px; }
        .intro-section p { color: var(--text-muted); font-size: 1rem; max-width: 760px; margin: 0 auto; line-height: 1.7; }

        .tarjetas-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
        }

        .tarjeta {
            background: var(--card-bg);
            border-radius: var(--radius);
            box-shadow: var(--shadow-md);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            transition: transform 0.25s ease, box-shadow 0.25s ease;
            position: relative;
            border: 1px solid rgba(229, 231, 235, 0.6);
            text-decoration: none;
            color: var(--text-main);
        }

        .tarjeta::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary) 0%, #8f1f2c 100%);
        }
        .tarjeta.tarjeta-mapa::before { background: linear-gradient(90deg, #1e40af 0%, #3b82f6 100%); }
        .tarjeta.tarjeta-estatal::before { background: linear-gradient(90deg, #065f46 0%, #10b981 100%); }
        .tarjeta.tarjeta-resumen::before { background: linear-gradient(90deg, #1e40af 0%, #3b82f6 100%); }

        .tarjeta:hover {
            transform: translateY(-6px);
            box-shadow: var(--shadow-lg);
            color: var(--text-main);
            text-decoration: none;
        }

        .tarjeta-header {
            padding: 28px 26px 18px;
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .tarjeta-icon {
            width: 64px;
            height: 64px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            flex-shrink: 0;
            background: var(--primary-light);
            color: var(--primary);
        }
        .tarjeta-icon.bg-blue { background: #dbeafe; color: #1e40af; }
        .tarjeta-icon.bg-green { background: #d1fae5; color: #065f46; }
        .tarjeta-icon.bg-orange { background: #fed7aa; color: #9a3412; }
        .tarjeta-icon.bg-purple { background: #e9d5ff; color: #6b21a8; }

        .tarjeta-title { flex: 1; min-width: 0; }
        .tarjeta-title h3 {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--text-main);
            line-height: 1.3;
            margin: 0;
        }
        .tarjeta-title .badge-mini {
            display: inline-block;
            background: var(--primary-light);
            color: var(--primary);
            font-size: 0.7rem;
            font-weight: 600;
            padding: 3px 8px;
            border-radius: 12px;
            margin-top: 6px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .tarjeta-mapa .tarjeta-title .badge-mini { background: #dbeafe; color: #1e40af; }
        .tarjeta-estatal .tarjeta-title .badge-mini { background: #d1fae5; color: #065f46; }
        .tarjeta-resumen .tarjeta-title .badge-mini { background: #dbeafe; color: #1e40af; }

        .tarjeta-body {
            padding: 0 26px 22px;
            flex: 1;
        }

        .tarjeta-body p {
            color: var(--text-muted);
            font-size: 0.92rem;
            line-height: 1.6;
            margin-bottom: 14px;
        }

        .tarjeta-features {
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .tarjeta-features li {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 6px 0;
            font-size: 0.85rem;
            color: var(--text-main);
        }

        .tarjeta-features li i {
            color: var(--primary);
            font-size: 0.75rem;
            width: 18px;
            text-align: center;
        }
        .tarjeta-mapa .tarjeta-features li i { color: #1e40af; }
        .tarjeta-estatal .tarjeta-features li i { color: #065f46; }
        .tarjeta-resumen .tarjeta-features li i { color: #1e40af; }

        .tarjeta-footer {
            padding: 18px 26px 22px;
        }

        .tarjeta-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            padding: 14px 20px;
            background: linear-gradient(135deg, var(--primary) 0%, #8f1f2c 100%);
            color: white;
            text-decoration: none;
            font-size: 0.95rem;
            font-weight: 600;
            border-radius: 10px;
            transition: all 0.2s ease;
            box-shadow: 0 2px 8px rgba(97, 18, 50, 0.25);
            border: none;
            cursor: pointer;
        }
        .tarjeta-mapa .tarjeta-btn {
            background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
            box-shadow: 0 2px 8px rgba(30, 64, 175, 0.25);
        }
        .tarjeta-estatal .tarjeta-btn {
            background: linear-gradient(135deg, #065f46 0%, #10b981 100%);
            box-shadow: 0 2px 8px rgba(6, 95, 70, 0.25);
        }
        .tarjeta-resumen .tarjeta-btn {
            background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
            box-shadow: 0 2px 8px rgba(30, 64, 175, 0.25);
        }
        .tarjeta-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(97, 18, 50, 0.35);
            color: white;
            text-decoration: none;
        }
        .tarjeta-mapa .tarjeta-btn:hover { box-shadow: 0 6px 16px rgba(30, 64, 175, 0.35); }
        .tarjeta-estatal .tarjeta-btn:hover { box-shadow: 0 6px 16px rgba(6, 95, 70, 0.35); }
        .tarjeta-resumen .tarjeta-btn:hover { box-shadow: 0 6px 16px rgba(30, 64, 175, 0.35); }
        .tarjeta-btn i { transition: transform 0.2s; }
        .tarjeta:hover .tarjeta-btn i { transform: translateX(3px); }

        .public-footer {
            text-align: center;
            padding: 24px 20px;
            color: var(--text-muted);
            font-size: 0.85rem;
            border-top: 1px solid var(--border);
            margin-top: 40px;
        }
        .public-footer strong { color: var(--primary); }

        @media (max-width: 768px) {
            .public-header { padding: 18px 16px; }
            .public-header h1 { font-size: 1.15rem; }
            .public-header .subtitle { font-size: 0.78rem; }
            .public-header-logo { width: 44px; height: 44px; }
            .public-header-logo svg { width: 24px; height: 24px; }
            .container { padding: 20px 14px 40px; }
            .intro-section h2 { font-size: 1.6rem; }
            .intro-section p { font-size: 0.92rem; }
            .tarjetas-grid { grid-template-columns: 1fr; gap: 18px; }
            .tarjeta-header { padding: 22px 20px 14px; }
            .tarjeta-body { padding: 0 20px 18px; }
            .tarjeta-footer { padding: 14px 20px 18px; }
        }
    </style>
</head>
<body>

<header class="public-header">
    <div class="public-header-inner">
        <div class="public-header-brand">
            <div class="public-header-logo">
                <img src="../assets/img/logo.svg" alt="Logo 911" style="width:100%;height:100%;object-fit:contain;">
            </div>
            <div>
                <h1>Sistema Estadístico 911</h1>
                <div class="subtitle">Portal público de consulta estadística educativa</div>
            </div>
        </div>
        <div class="badges">
            <span class="badge"><i class="fa-solid fa-globe"></i> Acceso público</span>
            <?php if($ultima_actualizacion): ?>
                <span class="badge"><i class="fa-regular fa-clock"></i> Actualizado: <?= htmlspecialchars($ultima_actualizacion) ?></span>
            <?php endif; ?>
        </div>
    </div>
</header>

<main class="container">

    <section class="intro-section">
        <h2>Tarjetas Informativas</h2>
        <p>Explore los datos estadísticos educativos a través de las siguientes tarjetas interactivas. Cada tarjeta ofrece una vista específica de la información, permitiendo análisis detallados por nivel, municipio, control y más</p>
    </section>

    <section class="tarjetas-grid">

        <a href="../reportes/tarjeta_nivel.php" class="tarjeta">
            <div class="tarjeta-header">
                <div class="tarjeta-icon bg-orange">
                    <i class="fa-solid fa-graduation-cap"></i>
                </div>
                <div class="tarjeta-title">
                    <h3>Detalle por Nivel</h3>
                    <span class="badge-mini"><i class="fa-solid fa-layer-group"></i> Tabla por nivel</span>
                </div>
            </div>
            <div class="tarjeta-body">
                <p>Tarjeta con el desglose de alumnos, docentes, grupos y escuelas por nivel educativo, con filtros por municipio, control, ámbito, zona, turno y localidad.</p>
            </div>
            <div class="tarjeta-footer">
                <div class="tarjeta-btn">
                    Acceder a Tarjeta
                    <i class="fa-solid fa-arrow-right"></i>
                </div>
            </div>
        </a>

        <a href="../reportes/tarjeta_nivel_subnivel.php" class="tarjeta">
            <div class="tarjeta-header">
                <div class="tarjeta-icon bg-purple">
                    <i class="fa-solid fa-list-ul"></i>
                </div>
                <div class="tarjeta-title">
                    <h3>Detalle por Subnivel</h3>
                    <span class="badge-mini"><i class="fa-solid fa-table-list"></i> Tabla con subniveles</span>
                </div>
            </div>
            <div class="tarjeta-body">
                <p>Tarjeta con el desglose de alumnos, docentes, grupos y escuelas por nivel y subnivel educativo, con los mismos filtros que el reporte (Municipio, Control, Ámbito, Localidad, CCT).</p>
            </div>
            <div class="tarjeta-footer">
                <div class="tarjeta-btn">
                    Acceder a Tarjeta
                    <i class="fa-solid fa-arrow-right"></i>
                </div>
            </div>
        </a>

        <a href="../reportes/tarjeta_nivel_sexo.php" class="tarjeta">
            <div class="tarjeta-header">
                <div class="tarjeta-icon bg-green">
                    <i class="fa-solid fa-venus-mars"></i>
                </div>
                <div class="tarjeta-title">
                    <h3>Detalle por Sexo</h3>
                    <span class="badge-mini"><i class="fa-solid fa-mars-and-venus"></i> Hombres y Mujeres</span>
                </div>
            </div>
            <div class="tarjeta-body">
                <p>Desglose de alumnos por sexo y nivel educativo. Filtros por Municipio, Control, Ámbito, Zona, Turno y Localidad.</p>
            </div>
            <div class="tarjeta-footer">
                <div class="tarjeta-btn">
                    Acceder a Tarjeta
                    <i class="fa-solid fa-arrow-right"></i>
                </div>
            </div>
        </a>

        <a href="ver_concentrado_publico.php?id=<?= (int)$reporte_id ?>" class="tarjeta">
            <div class="tarjeta-header">
                <div class="tarjeta-icon">
                    <i class="fa-solid fa-table-list"></i>
                </div>
                <div class="tarjeta-title">
                    <h3>Concentrado General</h3>
                    <span class="badge-mini"><i class="fa-solid fa-database"></i> Tabla general</span>
                </div>
            </div>
            <div class="tarjeta-body">
                <p>Vista tabular del concentrado general con toda la información estadística del sistema educativo estatal. Incluye búsqueda, filtros por columna, paginación y exportación a Excel.</p>
            </div>
            <div class="tarjeta-footer">
                <div class="tarjeta-btn">
                    Acceder a Tarjeta
                    <i class="fa-solid fa-arrow-right"></i>
                </div>
            </div>
        </a>

        <a href="resumen_publico.php" class="tarjeta tarjeta-resumen">
            <div class="tarjeta-header">
                <div class="tarjeta-icon bg-blue">
                    <i class="fa-solid fa-chart-line"></i>
                </div>
                <div class="tarjeta-title">
                    <h3>Resumen Estadístico</h3>
                    <span class="badge-mini"><i class="fa-solid fa-map-location-dot"></i> Mapa + Estadísticas</span>
                </div>
            </div>
            <div class="tarjeta-body">
                <p>Visualización integral con mapa interactivo de escuelas y resumen estatal con estadísticas agregadas por nivel, subnivel y tipo educativo. Vista mapa/satélite y exportación a Excel, PDF e imagen.</p>
            </div>
            <div class="tarjeta-footer">
                <div class="tarjeta-btn">
                    Acceder a Tarjeta
                    <i class="fa-solid fa-arrow-right"></i>
                </div>
            </div>
        </a>
<!-- INICIO NUEVAS TARJETAS -->
        
        <a href="../reportes/tarjeta_ambito.php" class="tarjeta">
            <div class="tarjeta-header">
                <div class="tarjeta-icon bg-blue">
                    <i class="fa-solid fa-map"></i>
                </div>
                <div class="tarjeta-title">
                    <h3>Detalle por Ámbito</h3>
                    <span class="badge-mini"><i class="fa-solid fa-location-dot"></i> Urbano / Rural</span>
                </div>
            </div>
            <div class="tarjeta-body">
                <p>Desglose de información estadística clasificada por ámbito (urbano y rural), con opciones de filtrado adicionales.</p>
            </div>
            <div class="tarjeta-footer">
                <div class="tarjeta-btn">
                    Acceder a Tarjeta
                    <i class="fa-solid fa-arrow-right"></i>
                </div>
            </div>
        </a>

        <a href="../reportes/tarjeta_control.php" class="tarjeta">
            <div class="tarjeta-header">
                <div class="tarjeta-icon bg-green">
                    <i class="fa-solid fa-landmark"></i>
                </div>
                <div class="tarjeta-title">
                    <h3>Detalle por Control</h3>
                    <span class="badge-mini"><i class="fa-solid fa-building-columns"></i> Público / Privado</span>
                </div>
            </div>
            <div class="tarjeta-body">
                <p>Visualiza los datos estadísticos divididos por tipo de control administrativo (público o privado), con filtros aplicables.</p>
            </div>
            <div class="tarjeta-footer">
                <div class="tarjeta-btn">
                    Acceder a Tarjeta
                    <i class="fa-solid fa-arrow-right"></i>
                </div>
            </div>
        </a>

        <a href="../reportes/tarjeta_municipio.php" class="tarjeta">
            <div class="tarjeta-header">
                <div class="tarjeta-icon bg-orange">
                    <i class="fa-solid fa-city"></i>
                </div>
                <div class="tarjeta-title">
                    <h3>Detalle por Municipio</h3>
                    <span class="badge-mini"><i class="fa-solid fa-map-pin"></i> Tabla municipal</span>
                </div>
            </div>
            <div class="tarjeta-body">
                <p>Tarjeta con el desglose de alumnos, docentes, grupos y escuelas organizados por municipio del estado.</p>
            </div>
            <div class="tarjeta-footer">
                <div class="tarjeta-btn">
                    Acceder a Tarjeta
                    <i class="fa-solid fa-arrow-right"></i>
                </div>
            </div>
        </a>

        <a href="../reportes/tarjeta_municipio_tipo.php" class="tarjeta">
            <div class="tarjeta-header">
                <div class="tarjeta-icon bg-purple">
                    <i class="fa-solid fa-layer-group"></i>
                </div>
                <div class="tarjeta-title">
                    <h3>Municipio y Tipo</h3>
                    <span class="badge-mini"><i class="fa-solid fa-table"></i> Cruce de datos</span>
                </div>
            </div>
            <div class="tarjeta-body">
                <p>Análisis detallado cruzando la información de cada municipio con los distintos niveles educativos disponibles.</p>
            </div>
            <div class="tarjeta-footer">
                <div class="tarjeta-btn">
                    Acceder a Tarjeta
                    <i class="fa-solid fa-arrow-right"></i>
                </div>
            </div>
        </a>
        
        <!-- FIN NUEVAS TARJETAS -->
    </section>

</main>

<footer class="public-footer">
    <p>
        <strong>Sistema Estadístico 911</strong> &middot; Portal público de consulta estadística educativa
    </p>
    <p style="margin-top: 6px; font-size: 0.78rem; opacity: 0.7;">
        Los datos se actualizan automáticamente al regenerar el concentrado general del sistema.
    </p>
</footer>

</body>
</html>
