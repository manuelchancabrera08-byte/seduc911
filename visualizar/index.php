<?php
$es_iframe = isset($_GET['iframe']);
if(!$es_iframe) {
    include(__DIR__ . "/../includes/auth.php");
} else {
    include(__DIR__ . "/../includes/conexion.php");
    session_start();
    $es_admin = $_SESSION['es_admin'] ?? 0;
    $estado_id = $_SESSION['estado_id'] ?? null;
    $nombre_estado = $_SESSION['nombre_estado'] ?? '';
    $base_url = '/ESTADISTICA_911/';
}
$locked_estado = !$es_admin && $estado_id ? true : false;
$default_estado = $estado_id ?? '';
?>
<!DOCTYPE html>
<html>
<head>
<title>Visualizar Datos - Sistema Estadístico 911</title>
<link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/estilos.css">
<style>
* { box-sizing: border-box; }
body { background: #f5f5f5; margin: 0; <?php if($es_iframe): ?>padding:10px;<?php endif; ?> }
.page-wrap { padding: 20px; max-width: 1800px; margin: 0 auto; }

.filters { background: white; padding: 15px 20px; border-radius: 8px; margin-bottom: 15px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); display: flex; gap: 15px; justify-content: center; align-items: flex-end; flex-wrap: wrap; }
.filters .field { display: flex; flex-direction: column; gap: 5px; }
.filters .field:nth-child(1) { min-width: 150px; }
.filters .field:nth-child(2) { min-width: 130px; }
.filters .field:nth-child(3) { min-width: 110px; }
.filters .field:nth-child(4) { min-width: 250px; }
.filters label { font-size: 11px; color: #611232; font-weight: 600; text-transform: uppercase; }
.filters select { height: 36px; padding: 0 10px; border: 1px solid #ddd; border-radius: 5px; font-size: 13px; }
.filters select:disabled { background: #f5f5f5; color: #999; }

.title { font-size: 16px; font-weight: 600; color: #333; }
.status { font-size: 12px; color: #666; margin-top: 4px; }

.btn-excel { background: #107c41; color: white; padding: 8px 14px; border-radius: 4px; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; font-size: 12px; }

.table-container { background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
.table-header { padding: 12px 15px; background: linear-gradient(135deg, #611232, #8f1f2c); color: white; display: flex; justify-content: space-between; align-items: center; }
.table-header .title { font-size: 14px; font-weight: 600; color: #ddd; }
.table-header .status { color: rgba(255,255,255,0.8); font-size: 11px; }

.table-scroll { overflow: auto; max-height: <?php echo $es_iframe ? 'calc(100vh - 180px)' : 'calc(100vh - 250px)'; ?>; }
table { width: 100%; border-collapse: collapse; font-size: 11px; }
th, td { padding: 8px 10px; text-align: left; border-bottom: 1px solid #eee; white-space: nowrap; }
table#dataTable th { background: #611232 !important; color: white; position: sticky; top: 0; }
tbody tr:hover { background: #fafafa; }
.spinner {
    display: inline-block;
    width: 20px;
    height: 20px;
    border: 3px solid rgba(97,18,50,0.2);
    border-radius: 50%;
    border-top-color: #611232;
    animation: spin 0.8s linear infinite;
    vertical-align: middle;
}
@keyframes spin { to { transform: rotate(360deg); } }
.loading-row td { text-align: center; padding: 40px !important; }
</style>
</head>
<body>

<div class="page-wrap">
    <div class="filters">
        <div class="field">
            <label>Estado</label>
            <?php if($locked_estado): ?>
            <select id="selectEstado" disabled>
                <option value="<?php echo $default_estado; ?>"><?php echo htmlspecialchars($nombre_estado); ?></option>
            </select>
            <input type="hidden" id="lockedEstado" value="<?php echo $default_estado; ?>">
            <?php else: ?>
            <select id="selectEstado" onchange="onEstadoChange()">
                <option value="">Seleccione</option>
            </select>
            <?php endif; ?>
        </div>
        <div class="field">
            <label>Cuestionario</label>
            <select id="selectCuestionario" onchange="onCuestionarioChange()" disabled>
                <option value="">Seleccione Estado</option>
            </select>
        </div>
        <div class="field">
            <label>Ciclo</label>
            <select id="selectCiclo" onchange="onCicloChange()" disabled>
                <option value="">Seleccione Cuestionario</option>
            </select>
        </div>
        <div class="field">
            <label>Periodo</label>
            <select id="selectPeriodo" onchange="onPeriodoChange()" disabled>
                <option value="">Seleccione Ciclo</option>
            </select>
        </div>
    </div>

    <div id="searchBar" style="display:none; margin-bottom:10px; padding:10px 15px; background:white; border-radius:6px; box-shadow:0 1px 3px rgba(0,0,0,0.1);">
        <div style="display:flex; gap:10px; align-items:center;">
            <input type="text" id="searchInput" placeholder="Buscar por CCT o Nombre CT..." style="flex:1; padding:8px 12px; border:1px solid #ddd; border-radius:5px; font-size:13px;" onkeyup="if(event.key==='Enter') buscarEnTabla()">
            <button onclick="buscarEnTabla()" style="padding:8px 16px; background:#611232; color:white; border:none; border-radius:5px; font-size:13px; cursor:pointer;">Buscar</button>
            <button onclick="limpiarBusqueda()" style="padding:8px 16px; background:#999; color:white; border:none; border-radius:5px; font-size:13px; cursor:pointer;">Limpiar</button>
            <span id="searchResults" style="color:#666; font-size:12px;"></span>
        </div>
    </div>

    <div id="tableContainer" style="display:none;">
        <div class="table-container">
            <div class="table-header">
                <div>
                    <div class="title" id="tableTitle">Datos del Sistema</div>
                    <div class="status" id="statusText">Cargando tabla</div>
                </div>
                <a href="" id="excelLink" class="btn-excel" target="_blank">Exportar Excel</a>
            </div>
            <div id="paginationBar" style="display:none; padding:8px 15px; background:#f8f9fa; border-bottom:1px solid #eee;">
                <span id="paginationInfo" style="color:#666; font-size:13px;"></span>
                <div id="paginationButtons" style="display:flex; gap:5px; align-items:center; justify-content:center; margin-top:5px;"></div>
            </div>
            <div class="table-scroll" id="tableScroll">
                <table id="dataTable">
                    <thead id="tableHead"></thead>
                    <tbody id="tableBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
let headers = [];
let currentData = [];
let currentFilters = {c:0, e:0, p:0, ci:0};
let currentTotal = 0;
let currentPagina = 1;
let currentTotalPaginas = 1;
let typingInterval = null;
let searchActive = false;
let searchQuery = '';

function startTypingAnimation() {
    const el = document.getElementById('statusText');
    if(!el) return;
    let dots = 0;
    if(typingInterval) clearInterval(typingInterval);
    typingInterval = setInterval(() => {
        const ce = document.getElementById('statusText');
        if(!ce) { clearInterval(typingInterval); return; }
        dots = (dots + 1) % 4;
        ce.textContent = 'Cargando datos' + '.'.repeat(dots);
    }, 300);
}
function stopTypingAnimation() { if(typingInterval) { clearInterval(typingInterval); typingInterval = null; } }
function updateStatus(text) { const el = document.getElementById('statusText'); if(el) el.textContent = text; }
function escHtml(str) { if(str === null || str === undefined) return ''; const div = document.createElement('div'); div.textContent = String(str); return div.innerHTML; }

async function loadOptions() {
    try {
        const estadoSelect = document.getElementById('selectEstado');
        const isLocked = estadoSelect && estadoSelect.disabled;
        
        if(isLocked) {
            const lockedEstadoId = document.getElementById('lockedEstado').value;
            updateStatus('Cargando datos...');
            await onEstadoChangeLocked(lockedEstadoId);
            return;
        }
        
        const resp = await fetch('get_options.php');
        const data = await resp.json();
        estadoSelect.innerHTML = '<option value="">Seleccione</option>';
        data.estados.forEach(e => { estadoSelect.innerHTML += `<option value="${e.id}">${e.nombre}</option>`; });
        updateStatus('Seleccione una entidad para comenzar');
    } catch(e) { console.error(e); }
}

async function onEstadoChangeLocked(estadoId) {
    const cicloSelect = document.getElementById('selectCiclo');
    const periodoSelect = document.getElementById('selectPeriodo');
    const cuestionarioSelect = document.getElementById('selectCuestionario');
    periodoSelect.innerHTML = '<option value="">Seleccione Ciclo</option>'; periodoSelect.disabled = true;
    cicloSelect.innerHTML = '<option value="">Seleccione Cuestionario</option>'; cicloSelect.disabled = true;
    if(!estadoId) { cuestionarioSelect.innerHTML = '<option value="">Seleccione Estado</option>'; cuestionarioSelect.disabled = true; return; }
    const resp = await fetch(`get_options.php?estado=${estadoId}`);
    const data = await resp.json();
    cuestionarioSelect.innerHTML = '<option value="">Seleccione</option>';
    if(data.cuestionarios && data.cuestionarios.length > 0) {
        data.cuestionarios.forEach(c => { cuestionarioSelect.innerHTML += `<option value="${c.id}">${c.nombre}</option>`; });
        cuestionarioSelect.disabled = false;
        updateStatus('Seleccione cuestionario');
    } else {
        updateStatus('No hay cuestionarios');
    }
}

async function onEstadoChange() {
    const estadoId = document.getElementById('selectEstado').value;
    const cicloSelect = document.getElementById('selectCiclo');
    const periodoSelect = document.getElementById('selectPeriodo');
    const cuestionarioSelect = document.getElementById('selectCuestionario');
    periodoSelect.innerHTML = '<option value="">Seleccione Ciclo</option>'; periodoSelect.disabled = true;
    cicloSelect.innerHTML = '<option value="">Seleccione Cuestionario</option>'; cicloSelect.disabled = true;
    if(!estadoId) { cuestionarioSelect.innerHTML = '<option value="">Seleccione Estado</option>'; cuestionarioSelect.disabled = true; return; }
    const resp = await fetch(`get_options.php?estado=${estadoId}`);
    const data = await resp.json();
    cuestionarioSelect.innerHTML = '<option value="">Seleccione</option>';
    data.cuestionarios.forEach(c => { cuestionarioSelect.innerHTML += `<option value="${c.id}">${c.nombre}</option>`; });
    cuestionarioSelect.disabled = false;
}

async function onCuestionarioChange() {
    const estadoId = document.getElementById('selectEstado').value;
    const cuestionarioId = document.getElementById('selectCuestionario').value;
    const cicloSelect = document.getElementById('selectCiclo');
    const periodoSelect = document.getElementById('selectPeriodo');
    periodoSelect.innerHTML = '<option value="">Seleccione Ciclo</option>'; periodoSelect.disabled = true;
    if(!cuestionarioId) { cicloSelect.innerHTML = '<option value="">Seleccione Cuestionario</option>'; cicloSelect.disabled = true; return; }
    const resp = await fetch(`get_options.php?estado=${estadoId}&cuestionario=${cuestionarioId}`);
    const data = await resp.json();
    cicloSelect.innerHTML = '<option value="">Seleccione</option>';
    data.ciclos.forEach(c => { cicloSelect.innerHTML += `<option value="${c.id}">${c.nombre}</option>`; });
    cicloSelect.disabled = false;
}

async function onCicloChange() {
    const estadoId = document.getElementById('selectEstado').value;
    const cuestionarioId = document.getElementById('selectCuestionario').value;
    const cicloId = document.getElementById('selectCiclo').value;
    const periodoSelect = document.getElementById('selectPeriodo');
    if(!cicloId) { periodoSelect.innerHTML = '<option value="">Seleccione Ciclo</option>'; periodoSelect.disabled = true; return; }
    const resp = await fetch(`get_options.php?estado=${estadoId}&cuestionario=${cuestionarioId}&ciclo=${cicloId}`);
    const data = await resp.json();
    periodoSelect.innerHTML = '<option value="">Seleccione</option>';
    data.periodos.forEach(p => { periodoSelect.innerHTML += `<option value="${p.id}">${p.nombre}</option>`; });
    periodoSelect.disabled = false;
}

async function onPeriodoChange() {
    const estadoId = document.getElementById('selectEstado').value;
    const cuestionarioId = document.getElementById('selectCuestionario').value;
    const cicloId = document.getElementById('selectCiclo').value;
    const periodoId = document.getElementById('selectPeriodo').value;
    if(!periodoId) return;
    
    const cuestionarioSelect = document.getElementById('selectCuestionario');
    const cuestionarioNombre = cuestionarioSelect.options[cuestionarioSelect.selectedIndex].text;
    document.getElementById('tableTitle').textContent = cuestionarioNombre;
    
    document.getElementById('tableContainer').style.display = 'block';
    document.getElementById('excelLink').href = `exportar_excel.php?c=${cuestionarioId}&e=${estadoId}&p=${periodoId}&ci=${cicloId}`;
    document.getElementById('searchBar').style.display = 'none';
    document.getElementById('tableHead').innerHTML = '';
    document.getElementById('tableBody').innerHTML = '<tr><td colspan="100" class="loading"></td></tr>';
    startTypingAnimation();
    headers = [];
    currentData = [];
    searchActive = false;
    searchQuery = '';
    document.getElementById('searchInput').value = '';
    loadAllData(cuestionarioId, estadoId, periodoId, cicloId, 1, '');
}

async function loadAllData(c, e, p, ci, pagina = 1, query = '') {
    document.getElementById('tableContainer').style.display = 'block';
    if(pagina === 1 && !query && headers.length === 0) {
        document.getElementById('tableHead').innerHTML = '';
    }
    document.getElementById('tableBody').innerHTML = '<tr class="loading-row"><td colspan="99"><span class="spinner"></span> Cargando datos...</td></tr>';
    document.getElementById('paginationBar').style.display = 'none';
    startTypingAnimation();
    try {
        const url = query ? `load_data.php?c=${c}&e=${e}&p=${p}&ci=${ci}&pagina=${pagina}&q=${encodeURIComponent(query)}` : `load_data.php?c=${c}&e=${e}&p=${p}&ci=${ci}&pagina=${pagina}&_=${Date.now()}`;
        const resp = await fetch(url);
        const data = await resp.json();
        stopTypingAnimation();
        
        if(data.error) {
            let errorMsg = data.error;
            if(data.debug) {
                console.error('Debug info:', data.debug);
                errorMsg += ' (ver consola para detalles)';
            }
            updateStatus(errorMsg);
            document.getElementById('tableBody').innerHTML = `<tr><td colspan="99" style="text-align:center;padding:30px;color:#c00;">${data.error}</td></tr>`;
            return;
        }
        
        if(data.h && data.h.length > 0 && headers.length === 0) {
            headers = data.h;
            let html = '<tr><th>#</th><th>CCT</th>';
            headers.forEach(h => { html += `<th>${escHtml(h)}</th>`; });
            document.getElementById('tableHead').innerHTML = html + '</tr>';
        }
        
        const total = data.t || 0;
        const totalPaginas = data.tp || 1;
        const paginaActual = data.p || 1;
        
        if(data.d && data.d.length > 0) {
            currentData = data.d;
            currentFilters = {c, e, p, ci};
            currentTotal = total;
            currentPagina = paginaActual;
            currentTotalPaginas = totalPaginas;
            renderRowsFast(currentData);
            document.getElementById('searchBar').style.display = 'block';
            const isSearch = data.q || searchActive;
            if(isSearch) {
                updateStatus(`Encontrados ${total.toLocaleString()} registro(s) para "${data.q || searchQuery}"`);
                document.getElementById('searchResults').textContent = total + ' encontrado(s)';
                renderPagination(paginaActual, totalPaginas, total, c, e, p, ci);
            } else {
                updateStatus(`Mostrando ${((paginaActual - 1) * 100) + 1} - ${Math.min(paginaActual * 100, total)} de ${total.toLocaleString()} registros`);
                renderPagination(paginaActual, totalPaginas, total, c, e, p, ci);
            }
        } else {
            document.getElementById('tableBody').innerHTML = '<tr><td colspan="99" style="text-align:center;padding:30px;">Sin datos</td></tr>';
            const msg = data.q ? `Sin resultados para "${data.q}"` : 'Sin datos';
            updateStatus(msg);
            if(data.q) document.getElementById('searchResults').textContent = 'Sin resultados';
        }
    } catch(ex) { stopTypingAnimation(); console.error(ex); updateStatus('Error al cargar'); }
}

function renderPagination(paginaActual, totalPaginas, total, c, e, p, ci) {
    const bar = document.getElementById('paginationBar');
    const info = document.getElementById('paginationInfo');
    const btns = document.getElementById('paginationButtons');
    
    bar.style.display = 'block';
    info.textContent = `${total.toLocaleString()} registros | pág. ${paginaActual} de ${totalPaginas}`;
    
    let html = '';
    
    if(paginaActual > 1) {
        html += `<a href="javascript:loadAllData(${c},${e},${p},${ci},1)" style="padding:5px 10px;font-size:12px;color:#611232;text-decoration:none;border:1px solid #e5e7eb;border-radius:4px;" title="Primera">«</a>`;
        html += `<a href="javascript:loadAllData(${c},${e},${p},${ci},${paginaActual - 1})" style="padding:5px 10px;font-size:12px;color:#611232;text-decoration:none;border:1px solid #e5e7eb;border-radius:4px;" title="Anterior">‹</a>`;
    }
    
    const rango = 2;
    let paginas_rango = [];
    const inicio = Math.max(1, paginaActual - rango);
    const fin = Math.min(totalPaginas, paginaActual + rango);
    
    if (inicio > 1) {
        paginas_rango.push(1);
        if (inicio > 2) paginas_rango.push('...');
    }
    for (let i = inicio; i <= fin; i++) paginas_rango.push(i);
    if (fin < totalPaginas) {
        if (fin < totalPaginas - 1) paginas_rango.push('...');
        paginas_rango.push(totalPaginas);
    }
    
    paginas_rango.forEach(num => {
        if (num === '...') {
            html += `<span style="color:#999;padding:0 5px;">...</span>`;
        } else if (num == paginaActual) {
            html += `<span style="background:#611232;color:white;padding:5px 12px;border-radius:4px;font-size:12px;font-weight:600;">${num}</span>`;
        } else {
            html += `<a href="javascript:loadAllData(${c},${e},${p},${ci},${num})" style="padding:5px 10px;font-size:12px;color:#611232;text-decoration:none;border:1px solid #e5e7eb;border-radius:4px;">${num}</a>`;
        }
    });
    
    if(paginaActual < totalPaginas) {
        html += `<a href="javascript:loadAllData(${c},${e},${p},${ci},${paginaActual + 1})" style="padding:5px 10px;font-size:12px;color:#611232;text-decoration:none;border:1px solid #e5e7eb;border-radius:4px;" title="Siguiente">›</a>`;
        html += `<a href="javascript:loadAllData(${c},${e},${p},${ci},${totalPaginas})" style="padding:5px 10px;font-size:12px;color:#611232;text-decoration:none;border:1px solid #e5e7eb;border-radius:4px;" title="Última">»</a>`;
    }
    
    btns.innerHTML = html;
}

function safeJsonParse(str, fallback) {
    if(typeof str !== 'string') return str || fallback;
    try {
        return JSON.parse(str);
    } catch(e) {
        console.warn('JSON parse error:', e.message, 'Input:', str.substring(0, 100));
        return fallback;
    }
}

function renderRowsFast(data) {
    const tbody = document.getElementById('tableBody');
    if(data.length === 0) { tbody.innerHTML = '<tr><td colspan="99" style="text-align:center;padding:30px;">Sin datos</td></tr>'; return; }
    const rows = [];
    for(let i = 0; i < data.length; i++) {
        const row = data[i];
        const rowData = row[2] ? JSON.parse(row[2]) : {};
        let cells = `<td style="color:#666;font-size:11px;">${row[0]}</td><td style="font-weight:600;">${row[1] || '-'}</td>`;
        for(let j = 0; j < headers.length; j++) {
            const h = headers[j];
            const val = rowData[h];
            cells += `<td>${val ? String(val).replace(/</g,'&lt;').replace(/>/g,'&gt;') : '-'}</td>`;
        }
        rows.push('<tr>' + cells + '</tr>');
    }
    tbody.innerHTML = rows.join('');
}

function buscarEnTabla() {
    const query = document.getElementById('searchInput').value.trim();
    if(!query) return;
    searchQuery = query;
    searchActive = true;
    document.getElementById('tableBody').innerHTML = '<tr class="loading-row"><td colspan="99"><span class="spinner"></span> Buscando...</td></tr>';
    document.getElementById('paginationBar').style.display = 'none';
    document.getElementById('searchResults').textContent = '';
    loadAllData(currentFilters.c, currentFilters.e, currentFilters.p, currentFilters.ci, 1, query);
}

function limpiarBusqueda() {
    document.getElementById('searchInput').value = '';
    document.getElementById('searchResults').textContent = '';
    searchActive = false;
    searchQuery = '';
    loadAllData(currentFilters.c, currentFilters.e, currentFilters.p, currentFilters.ci, currentPagina, '');
}

function initFromURL() {
    const params = new URLSearchParams(window.location.search);
    const e = params.get('e'), p = params.get('p'), ci = params.get('ci'), c = params.get('c');
    if(e && c && ci && p) {
        setTimeout(async () => {
            document.getElementById('selectEstado').value = e;
            await onEstadoChange();
            await new Promise(r => setTimeout(r, 300));
            document.getElementById('selectCuestionario').value = c;
            await onCuestionarioChange();
            await new Promise(r => setTimeout(r, 300));
            document.getElementById('selectCiclo').value = ci;
            await onCicloChange();
            await new Promise(r => setTimeout(r, 300));
            document.getElementById('selectPeriodo').value = p;
            onPeriodoChange();
        }, 500);
    }
}

loadOptions().then(initFromURL);
</script>

</body>
</html>