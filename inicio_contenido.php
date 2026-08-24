<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include(__DIR__ . "/includes/auth.php");

$filtro_estado = ($es_admin || empty($estado_id)) ? "" : "AND c.estado_id = $estado_id";

$res = $db->query("SELECT COUNT(DISTINCT estado_id) as total FROM cargas");
$total_estados = $res ? $res->fetch_assoc()['total'] : 0;

$res = $db->query("SELECT COUNT(*) as total FROM cargas WHERE estado='completado'");
$total_cargas = $res ? $res->fetch_assoc()['total'] : 0;

$res = $db->query("SELECT COUNT(DISTINCT e.id) as total FROM entidades e JOIN cargas c ON e.carga_id = c.id WHERE c.estado = 'completado'");
$total_entidades = $res ? $res->fetch_assoc()['total'] : 0;

$res = $db->query("SELECT COUNT(*) as total FROM reportes");
$total_concentrados = $res ? $res->fetch_assoc()['total'] : 0;

$newsItems = [];
$resNews = $db->query("SELECT * FROM noticias WHERE activo = 1 ORDER BY posicion ASC, id ASC LIMIT 4");
if ($resNews) {
    while ($n = $resNews->fetch_assoc()) {
        $newsItems[] = [
            'title' => $n['titulo'],
            'excerpt' => $n['texto_resumen'],
            'link' => $n['enlace'],
            'imagen' => $n['imagen']
        ];
    }
}

$tutoriales = [
    [
        'titulo' => 'Cargar base de datos',
        'descripcion' => 'Aprende a cargar bases de datos en formato ZIP o TXT separadas por pipe (|).',
        'icono' => 'fa-upload',
        'pasos' => [
            ['texto' => 'Ve al menu Bases de Datos > Cargar', 'icono' => 'fa-bars'],
            ['texto' => 'Selecciona estado, cuestionario, ciclo y periodo', 'icono' => 'fa-filter'],
            ['texto' => 'Haz clic en Examinar y elige el archivo', 'icono' => 'fa-folder-open'],
            ['texto' => 'Presiona Subir para iniciar la carga', 'icono' => 'fa-upload'],
            ['texto' => 'Espera el mensaje de confirmacion', 'icono' => 'fa-check-circle']
        ],
        'consejo' => 'El archivo debe tener valores separados por pipe (|).'
    ],
    [
        'titulo' => 'Crear concentrado',
        'descripcion' => 'Los concentrados combinan datos de diferentes cuestionarios en una vista personalizada.',
        'icono' => 'fa-chart-pie',
        'pasos' => [
            ['texto' => 'Ve a Concentrados > Constructor', 'icono' => 'fa-bars'],
            ['texto' => 'Clic en Nuevo Concentrado (boton +)', 'icono' => 'fa-plus'],
            ['texto' => 'Ingresa nombre y guarda', 'icono' => 'fa-save'],
            ['texto' => 'Agrega columnas y bloques', 'icono' => 'fa-columns'],
            ['texto' => 'Configura cada celda y guarda', 'icono' => 'fa-cog']
        ],
        'consejo' => 'Usa nombres descriptivos para identificar facilmente tus concentrados.'
    ],
    [
        'titulo' => 'Configurar celdas',
        'descripcion' => 'Aprende a configurar cada celda con diferentes tipos: Directo, Condicion, Formula, Cruce, Contador.',
        'icono' => 'fa-sliders',
        'pasos' => [
            ['texto' => 'En el constructor, clic en una celda vacia', 'icono' => 'fa-hand-pointer'],
            ['texto' => 'Selecciona el tipo de celda', 'icono' => 'fa-list'],
            ['texto' => 'Elige la tabla y columna de origen', 'icono' => 'fa-table'],
            ['texto' => 'Configura la formula o condicion', 'icono' => 'fa-calculator'],
            ['texto' => 'Guarda la celda', 'icono' => 'fa-check']
        ],
        'consejo' => 'Usa Vista previa para ver como queda antes de guardar.'
    ],
    [
        'titulo' => 'Filtrar datos',
        'descripcion' => 'Aprende a filtrar informacion por municipio, escuela o periodo.',
        'icono' => 'fa-filter',
        'pasos' => [
            ['texto' => 'Ve a Bases de Datos > Visualizador', 'icono' => 'fa-bars'],
            ['texto' => 'Selecciona cuestionario, estado y periodo', 'icono' => 'fa-filter'],
            ['texto' => 'Usa los filtros de municipio y escuela', 'icono' => 'fa-search'],
            ['texto' => 'Clic en Buscar para aplicar', 'icono' => 'fa-magnifying-glass'],
            ['texto' => 'Navega entre paginas de resultados', 'icono' => 'fa-angles-right']
        ],
        'consejo' => 'Los filtros se acumulan. Usa Limpiar para reiniciar.'
    ],
    [
        'titulo' => 'Exportar a Excel',
        'descripcion' => 'Descarga los datos del concentrado en archivo Excel.',
        'icono' => 'fa-file-excel',
        'pasos' => [
            ['texto' => 'Ve a Concentrados > Generar', 'icono' => 'fa-bars'],
            ['texto' => 'Selecciona el concentrado de la lista', 'icono' => 'fa-list'],
            ['texto' => 'Aplica los filtros deseados', 'icono' => 'fa-filter'],
            ['texto' => 'Clic en boton verde Exportar a Excel', 'icono' => 'fa-file-excel'],
            ['texto' => 'Guarda el archivo .xls', 'icono' => 'fa-download']
        ],
        'consejo' => 'Todo lo que ves en la tabla se exportara.'
    ],
    [
        'titulo' => 'Ver historial de cargas',
        'descripcion' => 'Consulta todas las cargas realizadas con su estado y fecha.',
        'icono' => 'fa-history',
        'pasos' => [
            ['texto' => 'Ve a Bases de Datos > Historial', 'icono' => 'fa-bars'],
            ['texto' => 'Veras la lista de todas las cargas', 'icono' => 'fa-list'],
            ['texto' => 'Filtra por estado si lo necesitas', 'icono' => 'fa-filter'],
            ['texto' => 'Clic en Ver para detalles', 'icono' => 'fa-eye'],
            ['texto' => 'Revisa estadisticas y errores', 'icono' => 'fa-chart-bar']
        ],
        'consejo' => 'Si una carga fallo, revisa el mensaje de error.'
    ]
];
?>

<style>
@import url('https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css');
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f6f9; color: #333; }
.dashboard { display: flex; flex-direction: column; gap: 12px; padding: 12px; }
.stat-row { display: flex; gap: 10px; flex-wrap: wrap; }
.stat-box { flex: 1; min-width: 150px; background: white; border-radius: 10px; padding: 10px 14px; display: flex; align-items: center; gap: 10px; box-shadow: 0 2px 6px rgba(0,0,0,0.08); }
.stat-icon { width: 36px; height: 36px; background: #f0f0f2; border-radius: 8px; display: flex; align-items: center; justify-content: center; color: #611232; font-size: 0.85rem; }
.stat-info h3 { color: #666; font-size: 0.52rem; text-transform: uppercase; margin: 0; font-weight: 600; }
.stat-info p { color: #611232; font-size: 1.15rem; font-weight: 700; margin: 0; }
.cards-row { display: grid; grid-template-columns: 1fr 0.6fr 1fr; gap: 12px; align-items: start; }
.card { background: white; border-radius: 12px; padding: 16px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); display: flex; flex-direction: column; }
.card h2 { color: #611232; font-size: 0.78rem; margin: 0 0 12px 0; padding-bottom: 10px; border-bottom: 2px solid #f0f0f0; display: flex; align-items: center; gap: 6px; font-weight: 600; }
.card h2 i { font-size: 0.68rem; }
.news-container { display: flex; flex-direction: column; }
.news-slider { border-radius: 8px; }
.news-slide { display: none; flex-direction: column; padding: 8px; }
.news-slide.active { display: flex; }
.news-img { width: 100%; border-radius: 8px; background: #f5f5f5; margin-bottom: 8px; }
.news-content { padding: 0 4px 8px 4px; display: flex; flex-direction: column; gap: 8px; }
.news-title { font-size: 1.1rem; color: #222; font-weight: 700; line-height: 1.4; text-align: justify; }
.news-excerpt { font-size: 0.78rem; color: #555; line-height: 1.6; text-align: justify; }
.news-link { display: inline-block; padding: 8px 16px; background: #611232; color: white; border-radius: 5px; font-size: 0.72rem; font-weight: 600; text-decoration: none; text-align: center; align-self: flex-start; }
.news-link:hover { background: #4a0f26; }
.news-nav { display: flex; justify-content: center; gap: 5px; margin-top: 8px; padding: 0 8px 8px 8px; }
.news-dot { width: 7px; height: 7px; border-radius: 50%; background: #ddd; cursor: pointer; transition: all 0.2s; }
.news-dot.active { background: #611232; transform: scale(1.2); }
.news-empty { flex: 1; display: flex; flex-direction: column; justify-content: center; align-items: center; color: #999; font-size: 0.72rem; padding: 30px; text-align: center; }
.tuts { display: flex; flex-direction: column; gap: 8px; }
.tut-btn { background: linear-gradient(135deg, #611232, #8f1f2c); color: white; padding: 10px 12px; border-radius: 8px; cursor: pointer; display: flex; align-items: center; justify-content: space-between; font-size: 0.68rem; font-weight: 500; transition: all 0.2s; border: none; width: 100%; text-align: left; }
.tut-btn:hover { transform: scale(1.01); box-shadow: 0 4px 12px rgba(97,18,50,0.25); }
.tut-btn span { display: flex; align-items: center; gap: 8px; }
.tut-btn span i { opacity: 0.9; font-size: 0.75rem; }
.tut-btn > i { opacity: 0.7; font-size: 0.6rem; }
.pdf-container { width: 100%; display: flex; flex-direction: column; }
.pdf-toolbar { display: flex; justify-content: flex-end; gap: 6px; margin-bottom: 6px; }
.pdf-btn { padding: 4px 8px; border-radius: 4px; background: #611232; color: white; border: none; cursor: pointer; font-size: 0.58rem; display: flex; align-items: center; gap: 4px; text-decoration: none; }
.pdf-btn:hover { background: #4a0f26; }
.pdf-wrapper { width: 100%; overflow: hidden; position: relative; background: #fff; border-radius: 6px; }
.pdf-frame { width: 100%; height: 480px; border: none; display: block; }
.pdf-frame::-webkit-scrollbar { display: none; }
.pdf-frame { -ms-overflow-style: none; scrollbar-width: none; }
.pdf-empty { display: flex; flex-direction: column; justify-content: center; align-items: center; color: #999; font-size: 0.75rem; padding: 30px; text-align: center; }
.pdf-empty i { font-size: 2.5rem; color: #ddd; margin-bottom: 10px; }
.modal-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 9999; justify-content: center; align-items: center; }
.modal-overlay.active { display: flex; }
.modal-content { background: white; border-radius: 12px; width: 90%; max-width: 700px; max-height: 80vh; overflow: hidden; display: flex; flex-direction: column; box-shadow: 0 10px 40px rgba(0,0,0,0.2); }
.modal-header { background: linear-gradient(135deg, #611232, #8f1f2c); color: white; padding: 14px 18px; display: flex; justify-content: space-between; align-items: center; }
.modal-header h3 { margin: 0; font-size: 0.9rem; font-weight: 600; }
.modal-close { background: rgba(255,255,255,0.2); border: none; color: white; width: 28px; height: 28px; border-radius: 6px; cursor: pointer; font-size: 0.9rem; display: flex; align-items: center; justify-content: center; }
.modal-body { padding: 20px 24px; overflow-y: auto; flex: 1; }
.modal-desc { font-size: 0.82rem; color: #555; line-height: 1.6; margin-bottom: 20px; padding: 14px 16px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #611232; }
.modal-steps { counter-reset: step-counter; list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 10px; }
.modal-steps li { display: flex; align-items: center; gap: 14px; padding: 12px 16px; margin-bottom: 0; font-size: 0.8rem; color: #333; line-height: 1.5; background: #fafafa; border-radius: 8px; border: 1px solid #eee; }
.modal-step-num { flex-shrink: 0; width: 28px; height: 28px; background: #611232; color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.72rem; }
.modal-step-icon { flex-shrink: 0; width: 28px; height: 28px; background: #f0e8eb; border-radius: 6px; display: flex; align-items: center; justify-content: center; color: #611232; font-size: 0.85rem; }
.modal-step-text { flex: 1; }
.modal-tip { margin-top: 20px; padding: 12px 16px; background: #fff8e1; border-radius: 8px; border-left: 4px solid #ffc107; font-size: 0.75rem; color: #856404; line-height: 1.5; }
.modal-tip strong { font-weight: 600; }
@media (max-width: 900px) {
    .cards-row { grid-template-columns: 1fr; }
    .stat-row { flex-direction: column; }
    .stat-box { min-width: 100%; }
    .pdf-frame { height: 300px; }
    .modal-content { width: 98%; max-width: none; max-height: 90vh; border-radius: 8px; }
    .modal-body { padding: 16px; }
    .modal-steps li { padding: 10px 12px; font-size: 0.75rem; gap: 10px; }
    .modal-step-num { width: 24px; height: 24px; font-size: 0.65rem; }
    .modal-step-icon { width: 24px; height: 24px; font-size: 0.75rem; }
}
</style>

<div class="dashboard">
    <div class="stat-row">
        <div class="stat-box">
            <div class="stat-icon"><i class="fa-solid fa-map-location-dot"></i></div>
            <div class="stat-info"><h3>Estados</h3><p><?php echo $total_estados; ?></p></div>
        </div>
        <div class="stat-box">
            <div class="stat-icon"><i class="fa-solid fa-file-circle-check"></i></div>
            <div class="stat-info"><h3>Cargas</h3><p><?php echo $total_cargas; ?></p></div>
        </div>
        <div class="stat-box">
            <div class="stat-icon"><i class="fa-solid fa-school"></i></div>
            <div class="stat-info"><h3>Escuelas</h3><p><?php echo number_format($total_entidades); ?></p></div>
        </div>
    </div>

    <div class="cards-row">
        <div class="card">
            <h2><i class="fa-solid fa-bullhorn"></i> Noticias SEDUC</h2>
            <div class="news-container">
                <div class="news-slider">
                    <?php if (!empty($newsItems)): ?>
                        <?php foreach ($newsItems as $i => $item): ?>
                        <div class="news-slide <?php echo $i === 0 ? 'active' : ''; ?>">
                            <?php if (!empty($item['imagen'])): ?>
                            <img src="<?php echo htmlspecialchars($item['imagen']); ?>" class="news-img" alt="">
                            <?php endif; ?>
                            <div class="news-content">
                                <div class="news-title"><?php echo htmlspecialchars($item['title']); ?></div>
                                <?php if (!empty($item['excerpt'])): ?>
                                <div class="news-excerpt"><?php echo htmlspecialchars($item['excerpt']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($item['link'])): ?>
                                <a href="<?php echo htmlspecialchars($item['link']); ?>" target="_blank" class="news-link">Leer mas</a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="news-empty">
                            <i class="fa-solid fa-newspaper" style="font-size:2.5rem; color:#ddd;"></i>
                            <div style="margin-top:10px;">No hay noticias</div>
                            <div style="font-size:0.7rem; color:#999; margin-top:5px;">Agrega noticias desde Catologos > Noticias</div>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if (count($newsItems) > 1): ?>
                <div class="news-nav">
                    <?php foreach ($newsItems as $i => $item): ?>
                    <div class="news-dot <?php echo $i === 0 ? 'active' : ''; ?>" onclick="goToSlide(<?php echo $i; ?>)"></div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <h2><i class="fa-solid fa-graduation-cap"></i> Tutoriales</h2>
            <div class="tuts">
                <?php foreach ($tutoriales as $i => $t): ?>
                <button class="tut-btn" onclick="openModal(<?php echo $i; ?>)">
                    <span><i class="fa-solid <?php echo htmlspecialchars($t['icono']); ?>"></i> <?php echo htmlspecialchars($t['titulo']); ?></span>
                    <i class="fa-solid fa-arrow-right"></i>
                </button>
                <?php endforeach; ?>
            </div>
        </div>

        <?php
        $cal_url = '';
        $resCal = $db->query("SELECT valor FROM config WHERE clave = 'calendario_pdf'");
        if ($resCal && $resCal->num_rows > 0) {
            $cal_url = $resCal->fetch_assoc()['valor'];
        }
        ?>
        <div class="card">
            <h2><i class="fa-solid fa-calendar-alt"></i> Calendario Escolar</h2>
            <div class="pdf-container">
                <?php if ($cal_url): ?>
                <div class="pdf-toolbar">
                    <a href="/f911/<?php echo htmlspecialchars($cal_url); ?>" target="_blank" class="pdf-btn">
                        <i class="fa-solid fa-expand"></i> Pantalla completa
                    </a>
                </div>
                <div class="pdf-wrapper">
                    <object data="/f911/<?php echo htmlspecialchars($cal_url); ?>?t=<?php echo time(); ?>"
                            type="application/pdf"
                            class="pdf-frame">
                    </object>
                </div>
                <?php else: ?>
                <div class="pdf-empty">
                    <i class="fa-solid fa-calendar-xmark"></i>
                    <p>No hay calendario disponible</p>
                    <p style="font-size:0.65rem; color:#888; margin-top:5px;">Sube uno desde Catalogos > Calendario</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="modal-overlay" id="modalOverlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="modalTitle">Tutorial</h3>
            <button class="modal-close" onclick="closeModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="modal-body" id="modalBody"></div>
    </div>
</div>

<script>
const tutoriales = <?php echo json_encode($tutoriales); ?>;
const totalSlides = <?php echo count($newsItems); ?>;
let currentSlide = 0;
let slideInterval;

function openModal(index) {
    const t = tutoriales[index];
    document.getElementById('modalTitle').textContent = t.titulo;
    let stepsHtml = '<div class="modal-desc">' + t.descripcion + '</div>';
    stepsHtml += '<ol class="modal-steps">';
    t.pasos.forEach((p, i) => {
        stepsHtml += '<li>';
        stepsHtml += '<span class="modal-step-num">' + (i + 1) + '</span>';
        stepsHtml += '<span class="modal-step-icon"><i class="fa-solid ' + p.icono + '"></i></span>';
        stepsHtml += '<span class="modal-step-text">' + p.texto + '</span>';
        stepsHtml += '</li>';
    });
    stepsHtml += '</ol>';
    if (t.consejo) {
        stepsHtml += '<div class="modal-tip"><strong>Consejo:</strong> ' + t.consejo + '</div>';
    }
    document.getElementById('modalBody').innerHTML = stepsHtml;
    document.getElementById('modalOverlay').classList.add('active');
}

function closeModal() {
    document.getElementById('modalOverlay').classList.remove('active');
}

function goToSlide(index) {
    document.querySelectorAll('.news-slide').forEach(s => s.classList.remove('active'));
    document.querySelectorAll('.news-dot').forEach(d => d.classList.remove('active'));
    document.querySelectorAll('.news-slide')[index].classList.add('active');
    document.querySelectorAll('.news-dot')[index].classList.add('active');
    currentSlide = index;
    clearInterval(slideInterval);
    slideInterval = setInterval(nextSlide, 5000);
}

function nextSlide() {
    currentSlide = (currentSlide + 1) % totalSlides;
    goToSlide(currentSlide);
}

if (totalSlides > 1) {
    slideInterval = setInterval(nextSlide, 5000);
}

document.getElementById('modalOverlay').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeModal();
});
</script>