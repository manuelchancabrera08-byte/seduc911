<?php
// Tarjetas Informativas - Sistema Estadístico 911
$tarjetas_informativas = [
    [
        'titulo' => 'Detalle por Nivel',
        'url'    => 'tarjeta_nivel.php',
        'desc'   => 'Tarjeta con el desglose de alumnos, docentes, grupos y escuelas por nivel educativo, con filtros por municipio, control, ámbito, zona, turno y localidad.',
        'icono'  => 'fa-graduation-cap',
        'icon_bg'=> 'bg-orange',
        'badge'  => 'Tabla por nivel',
        'badge_icono' => 'fa-layer-group'
    ],
    [
        'titulo' => 'Detalle por Subnivel',
        'url'    => 'tarjeta_nivel_subnivel.php',
        'desc'   => 'Tarjeta con el desglose de alumnos, docentes, grupos y escuelas por nivel y subnivel educativo, con los mismos filtros que el reporte (Municipio, Control, Ámbito, Localidad, CCT).',
        'icono'  => 'fa-list-ul',
        'icon_bg'=> 'bg-purple',
        'badge'  => 'Tabla con subniveles',
        'badge_icono' => 'fa-table-list'
    ],
    [
        'titulo' => 'Detalle por Sexo',
        'url'    => 'tarjeta_nivel_sexo.php',
        'desc'   => 'Desglose de alumnos por sexo y nivel educativo. Filtros por Municipio, Control, Ámbito, Zona, Turno y Localidad.',
        'icono'  => 'fa-venus-mars',
        'icon_bg'=> 'bg-green',
        'badge'  => 'Hombres y Mujeres',
        'badge_icono' => 'fa-mars-and-venus'
    ],
    [
        'titulo' => 'Detalle por Ámbito',
        'url'    => 'tarjeta_ambito.php',
        'desc'   => 'Desglose de información estadística clasificada por ámbito (urbano y rural), con opciones de filtrado adicionales.',
        'icono'  => 'fa-map',
        'icon_bg'=> 'bg-blue',
        'badge'  => 'Urbano / Rural',
        'badge_icono' => 'fa-location-dot'
    ],
    [
        'titulo' => 'Detalle por Control',
        'url'    => 'tarjeta_control.php',
        'desc'   => 'Visualiza los datos estadísticos divididos por tipo de control administrativo (público o privado), con filtros aplicables.',
        'icono'  => 'fa-landmark',
        'icon_bg'=> 'bg-green',
        'badge'  => 'Público / Privado',
        'badge_icono' => 'fa-building-columns'
    ],
    [
        'titulo' => 'Detalle por Municipio',
        'url'    => 'tarjeta_municipio.php',
        'desc'   => 'Tarjeta con el desglose de alumnos, docentes, grupos y escuelas organizados por municipio del estado.',
        'icono'  => 'fa-city',
        'icon_bg'=> 'bg-orange',
        'badge'  => 'Tabla municipal',
        'badge_icono' => 'fa-map-pin'
    ],
    [
        'titulo' => 'Municipio y Tipo',
        'url'    => 'tarjeta_municipio_tipo.php',
        'desc'   => 'Cruce de información por municipio y categoría de tipo educativo (Básica, Otros servicios, Media Superior, Superior y Formación para el Trabajo), con métricas de alumnos, docentes, grupos y escuelas.',
        'icono'  => 'fa-layer-group',
        'icon_bg'=> 'bg-purple',
        'badge'  => 'Cruce de datos',
        'badge_icono' => 'fa-table'
    ]
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tarjetas Informativas - Sistema Estadístico 911</title>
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
        body { min-height: 100vh; padding: 32px 24px 60px; }

        .container { max-width: 1400px; margin: 0 auto; }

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
        .tarjeta.tarjeta-mapa .tarjeta-title .badge-mini { background: #dbeafe; color: #1e40af; }
        .tarjeta.tarjeta-estatal .tarjeta-title .badge-mini { background: #d1fae5; color: #065f46; }
        .tarjeta.tarjeta-resumen .tarjeta-title .badge-mini { background: #dbeafe; color: #1e40af; }

        .tarjeta-body {
            padding: 0 26px 22px;
            flex: 1;
        }

        .tarjeta-body p {
            color: var(--text-muted);
            font-size: 0.92rem;
            line-height: 1.6;
        }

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
        .tarjeta.tarjeta-mapa .tarjeta-btn {
            background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
            box-shadow: 0 2px 8px rgba(30, 64, 175, 0.25);
        }
        .tarjeta.tarjeta-estatal .tarjeta-btn {
            background: linear-gradient(135deg, #065f46 0%, #10b981 100%);
            box-shadow: 0 2px 8px rgba(6, 95, 70, 0.25);
        }
        .tarjeta.tarjeta-resumen .tarjeta-btn {
            background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
            box-shadow: 0 2px 8px rgba(30, 64, 175, 0.25);
        }
        .tarjeta-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(97, 18, 50, 0.35);
            color: white;
            text-decoration: none;
        }
        .tarjeta.tarjeta-mapa .tarjeta-btn:hover { box-shadow: 0 6px 16px rgba(30, 64, 175, 0.35); }
        .tarjeta.tarjeta-estatal .tarjeta-btn:hover { box-shadow: 0 6px 16px rgba(6, 95, 70, 0.35); }
        .tarjeta.tarjeta-resumen .tarjeta-btn:hover { box-shadow: 0 6px 16px rgba(30, 64, 175, 0.35); }
        .tarjeta-btn i { transition: transform 0.2s; }
        .tarjeta:hover .tarjeta-btn i { transform: translateX(3px); }

        @media (max-width: 768px) {
            body { padding: 20px 14px 40px; }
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

<div class="container">
    <div class="intro-section">
        <h2>Tarjetas Informativas</h2>
        <p>Explore los datos estadísticos educativos a través de las siguientes tarjetas interactivas. Cada tarjeta ofrece una vista específica de la información, permitiendo análisis detallados por nivel, municipio, control y más.</p>
    </div>

    <section class="tarjetas-grid">
        <?php if (!empty($tarjetas_informativas)): ?>
            <?php foreach ($tarjetas_informativas as $tarjeta): ?>
                <?php
                    $iconBg = $tarjeta['icon_bg'] ?? '';
                    $tarjetaClass = 'tarjeta';
                    if (!empty($tarjeta['variante']) && in_array($tarjeta['variante'], ['tarjeta-mapa', 'tarjeta-estatal', 'tarjeta-resumen'], true)) {
                        $tarjetaClass .= ' ' . $tarjeta['variante'];
                    }
                ?>
                <a href="<?= htmlspecialchars($tarjeta['url']) ?>" class="<?= $tarjetaClass ?>">
                    <div class="tarjeta-header">
                        <div class="tarjeta-icon <?= htmlspecialchars($iconBg) ?>">
                            <i class="fa-solid <?= htmlspecialchars($tarjeta['icono'] ?? 'fa-chart-bar') ?>"></i>
                        </div>
                        <div class="tarjeta-title">
                            <h3><?= htmlspecialchars($tarjeta['titulo']) ?></h3>
                            <?php if (!empty($tarjeta['badge'])): ?>
                                <span class="badge-mini">
                                    <i class="fa-solid <?= htmlspecialchars($tarjeta['badge_icono'] ?? 'fa-tag') ?>"></i>
                                    <?= htmlspecialchars($tarjeta['badge']) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="tarjeta-body">
                        <p><?= htmlspecialchars($tarjeta['desc']) ?></p>
                    </div>
                    <div class="tarjeta-footer">
                        <div class="tarjeta-btn">
                            Acceder a Tarjeta
                            <i class="fa-solid fa-arrow-right"></i>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        <?php else: ?>
            <p style="text-align:center; padding:40px; color:#999; grid-column: 1 / -1;">No hay tarjetas informativas disponibles en este momento.</p>
        <?php endif; ?>
    </section>
</div>

</body>
</html>
