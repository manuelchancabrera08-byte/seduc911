<?php
include(__DIR__ . "/../includes/auth.php");
include(__DIR__ . "/../includes/cache_helper.php");

$locked_estado = !$es_admin && $estado_id ? true : false;
$default_estado = $estado_id ?? '';
$default_estado_nombre = $nombre_estado ?? '';

if(isset($_GET['eliminar'])) {
    $id = (int)$_GET['eliminar'];
    
    $db->query("DELETE FROM vista_horizontal WHERE carga_id = $id");
    $db->query("DELETE v FROM valores v JOIN entidades e ON v.entidad_id = e.id WHERE e.carga_id = $id");
    $db->query("DELETE FROM entidades WHERE carga_id = $id");
    $db->query("DELETE FROM cargas WHERE id = $id");
    
    invalidateOptionsCache();
    
    header("Location: index.php");
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Historial - Sistema Estadístico 911</title>
<link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/estilos.css">
<style>
.page-wrap { padding: 20px; max-width: 1400px; margin: 0 auto; }

.filters {
    background: white;
    padding: 20px 25px;
    border-radius: 8px;
    margin-bottom: 20px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    display: flex;
    gap: 30px;
    align-items: flex-end;
}
.filters .field {
    display: flex;
    flex-direction: column;
    gap: 5px;
    min-width: 200px;
}
.filters label {
    font-size: 11px;
    color: #611232;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.filters select, .filters button {
    height: 36px;
    padding: 0 12px;
    border: 1px solid #ddd;
    border-radius: 5px;
    font-size: 13px;
    background: white;
    cursor: pointer;
}
.filters select:focus {
    border-color: #611232;
    outline: none;
}

.stats {
    display: flex;
    gap: 20px;
    margin-bottom: 20px;
    flex-wrap: wrap;
}
.stat-mini {
    background: white;
    border-radius: 8px;
    padding: 15px 25px;
    text-align: center;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    min-width: 150px;
}
.stat-mini h4 {
    margin: 0 0 5px 0;
    font-size: 11px;
    color: #666;
    font-weight: 500;
    text-transform: uppercase;
}
.stat-mini p {
    margin: 0;
    font-size: 28px;
    font-weight: 700;
    color: #611232;
}

.card {
    background: white;
    border-radius: 8px;
    padding: 20px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}
.card h3 {
    color: #611232;
    margin: 0 0 15px 0;
    font-size: 16px;
}

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
th, td {
    padding: 10px 12px;
    border-bottom: 1px solid #eee;
    text-align: left;
}
th {
    color: #666;
    font-weight: 500;
    font-size: 11px;
    text-transform: uppercase;
}
tbody tr:hover { background: #fafafa; }
.ok { color: #2e7d32; font-weight: 500; }

.actions {
    display: flex;
    gap: 8px;
}
.btn-action {
    width: 32px;
    height: 32px;
    border: none;
    border-radius: 5px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
}
.btn-action svg { width: 16px; height: 16px; fill: white; }
.btn-action:disabled { opacity: 0.5; cursor: not-allowed; }
.btn-delete { background: #c62828; }
.btn-delete:hover { background: #b71c1c; }
.btn-view { background: #2e7d32; }
.btn-view:hover { background: #1b5e20; }

.modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.5);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 9999;
    opacity: 0;
    visibility: hidden;
    transition: all 0.2s;
}
.modal-overlay.active { opacity: 1; visibility: visible; }
.modal-box {
    background: white;
    border-radius: 10px;
    padding: 30px 40px;
    text-align: center;
    box-shadow: 0 10px 40px rgba(0,0,0,0.2);
    min-width: 320px;
}
.modal-box h3 { margin: 0 0 10px 0; color: #333; font-size: 18px; }
.modal-box p { margin: 0 0 20px 0; color: #666; }
.modal-buttons { display: flex; gap: 10px; justify-content: center; }
.modal-btn {
    padding: 10px 25px;
    border-radius: 5px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    border: none;
}
.modal-btn.cancel { background: #eee; color: #333; }
.modal-btn.confirm { background: #c62828; color: white; }
.modal-btn:hover { opacity: 0.9; }

.loading-spinner {
    width: 40px;
    height: 40px;
    border: 4px solid #f3f3f3;
    border-top: 4px solid #611232;
    border-radius: 50%;
    animation: spin 1s linear infinite;
    margin: 0 auto 15px;
}
@keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }

.toast {
    position: fixed;
    top: 20px;
    right: 20px;
    padding: 15px 25px;
    border-radius: 8px;
    color: white;
    font-weight: 500;
    z-index: 10000;
    opacity: 0;
    transform: translateY(-20px);
    transition: all 0.3s;
}
.toast.show { opacity: 1; transform: translateY(0); }
.toast.success { background: #28a745; }
.toast.error { background: #c62828; }
.toast.info { background: #611232; }
</style>
</head>
<body>

<?php include(__DIR__ . "/../includes/header.php"); ?>

<div class="modal-overlay" id="deleteModal">
    <div class="modal-box">
        <h3 id="deleteModalTitle">¿Eliminar carga?</h3>
        <p id="deleteModalText">Esta acción no se puede deshacer.</p>
        <div class="loading-spinner" id="deleteSpinner" style="display:none;"></div>
        <div class="modal-buttons" id="deleteModalButtons">
            <button class="modal-btn cancel" onclick="closeDeleteModal()">Cancelar</button>
            <button class="modal-btn confirm" id="confirmDeleteBtn" onclick="executeDelete()">Eliminar</button>
        </div>
    </div>
</div>

<div class="toast" id="toast"></div>

<div class="page-wrap">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:20px; margin-bottom:20px;">
        <div class="filters" style="margin-bottom:0;">
            <div style="display:flex; gap:20px; align-items:flex-end;">
                <div class="field">
                    <label>Ciclo</label>
                    <select id="selectCiclo" onchange="onCicloChange()">
                        <option value="">Todos los ciclos</option>
                    </select>
                </div>
                <div class="field">
                    <label>Estado</label>
                    <?php if($locked_estado): ?>
                    <select id="selectEstado" disabled>
                        <option value="<?php echo $default_estado; ?>"><?php echo htmlspecialchars($default_estado_nombre); ?></option>
                    </select>
                    <input type="hidden" id="lockedEstado" value="<?php echo $default_estado; ?>">
                    <?php else: ?>
                    <select id="selectEstado" onchange="onEstadoChange()" disabled>
                        <option value="">Todos los estados</option>
                    </select>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="stats" id="statsContainer" style="margin-bottom:0;">
            <div class="stat-mini">
                <h4>Total de cargas</h4>
                <p id="totalCargas">-</p>
            </div>
            <div class="stat-mini">
                <h4>Total de registros</h4>
                <p id="totalRegistros">-</p>
            </div>
        </div>
    </div>

    <div class="card">
        <h3>Cargas registradas</h3>
        <div id="cargasTable">
            <table>
                <thead>
                    <tr>
                        <th>Estado</th>
                        <th>Cuestionario</th>
                        <th>Ciclo</th>
                        <th>Periodo</th>
                        <th>Registros</th>
                        <th>Fecha</th>
                        <th style="text-align:center;">Acciones</th>
                    </tr>
                </thead>
                <tbody id="cargasBody">
                    <tr><td colspan="7" style="text-align:center;padding:30px;color:#666;">Cargando...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
let selectedCiclo = '';
let selectedEstado = '';
let deleteId = null;

function showToast(message, type = 'info') {
    const toast = document.getElementById('toast');
    toast.textContent = message;
    toast.className = 'toast ' + type;
    toast.classList.add('show');
    setTimeout(() => toast.classList.remove('show'), 3000);
}

async function loadOptions() {
    try {
        const estadoSelect = document.getElementById('selectEstado');
        const isLocked = estadoSelect && estadoSelect.disabled && document.getElementById('lockedEstado');
        
        if(isLocked) {
            const lockedEstadoId = document.getElementById('lockedEstado').value;
            selectedEstado = lockedEstadoId;
            loadCargas();
            return;
        }
        
        const resp = await fetch('../visualizar/get_options.php');
        const data = await resp.json();
        
        const cicloSelect = document.getElementById('selectCiclo');
        cicloSelect.innerHTML = '<option value="">Todos los ciclos</option>';
        data.ciclos.forEach(c => {
            cicloSelect.innerHTML += `<option value="${c.id}">${c.nombre}</option>`;
        });
        
        loadCargas();
    } catch(e) {
        console.error(e);
    }
}

async function onCicloChange() {
    selectedCiclo = document.getElementById('selectCiclo').value;
    const estadoSelect = document.getElementById('selectEstado');
    
    if(!selectedCiclo) {
        estadoSelect.innerHTML = '<option value="">Todos los estados</option>';
        estadoSelect.disabled = true;
        selectedEstado = '';
        loadCargas();
        return;
    }
    
    try {
        const resp = await fetch(`../visualizar/get_options.php?ciclo=${selectedCiclo}`);
        const data = await resp.json();
        
        estadoSelect.innerHTML = '<option value="">Todos los estados</option>';
        data.estados.forEach(e => {
            estadoSelect.innerHTML += `<option value="${e.id}">${e.nombre}</option>`;
        });
        estadoSelect.disabled = false;
        
        loadCargas();
    } catch(e) {
        console.error(e);
    }
}

async function onEstadoChange() {
    selectedEstado = document.getElementById('selectEstado').value;
    loadCargas();
}

async function loadCargas() {
    const tbody = document.getElementById('cargasBody');
    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:30px;color:#666;">Cargando...</td></tr>';
    
    try {
        let url = 'get_cargas.php';
        let params = [];
        if(selectedCiclo) params.push('ciclo=' + selectedCiclo);
        if(selectedEstado) params.push('estado=' + selectedEstado);
        if(params.length) url += '?' + params.join('&');
        
        const resp = await fetch(url);
        const data = await resp.json();
        
        document.getElementById('totalCargas').textContent = data.total_cargas;
        document.getElementById('totalRegistros').textContent = data.total_registros.toLocaleString();
        
        if(data.cargas.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:30px;color:#666;">No hay cargas registradas</td></tr>';
            return;
        }
        
        tbody.innerHTML = '';
        data.cargas.forEach(c => {
            const fecha = new Date(c.fecha_inicio).toLocaleDateString('es-MX');
            tbody.innerHTML += `
                <tr>
                    <td><strong>${escHtml(c.estado)}</strong></td>
                    <td>${escHtml(c.cuestionario)}</td>
                    <td>${escHtml(c.ciclo)}</td>
                    <td>${escHtml(c.periodo)}</td>
                    <td><span class="ok">${c.registros.toLocaleString()}</span></td>
                    <td>${fecha}</td>
                    <td style="text-align:center;">
                        <div class="actions">
                            <button class="btn-action btn-view" title="Ver datos" onclick="window.top.location.href='<?php echo $base_url; ?>main.php?m=bases_datos&s=visualizar&c=${c.cuestionario_id}&e=${c.estado_id}&p=${c.periodo_id}&ci=${c.ciclo_id}'">
                                <svg viewBox="0 0 24 24"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg>
                            </button>
                            <button class="btn-action btn-delete" title="Eliminar" onclick="confirmDelete(${c.id})">
                                <svg viewBox="0 0 24 24"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        });
    } catch(e) {
        console.error(e);
        tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:30px;color:#c62828;">Error al cargar datos</td></tr>';
    }
}

function confirmDelete(id) {
    deleteId = id;
    document.getElementById('deleteModalTitle').textContent = '¿Eliminar carga?';
    document.getElementById('deleteModalText').textContent = 'Esta acción no se puede deshacer.';
    document.getElementById('deleteSpinner').style.display = 'none';
    document.getElementById('deleteModalButtons').style.display = 'flex';
    document.getElementById('confirmDeleteBtn').disabled = false;
    document.getElementById('deleteModal').classList.add('active');
}

async function executeDelete() {
    if(!deleteId) return;
    
    const btn = document.getElementById('confirmDeleteBtn');
    const spinner = document.getElementById('deleteSpinner');
    const buttons = document.getElementById('deleteModalButtons');
    const modalText = document.getElementById('deleteModalText');
    const modalTitle = document.getElementById('deleteModalTitle');
    
    btn.disabled = true;
    spinner.style.display = 'block';
    buttons.style.display = 'none';
    modalTitle.textContent = 'Eliminando...';
    modalText.textContent = 'Por favor espere';
    
    try {
        const resp = await fetch('eliminar_ajax.php?id=' + deleteId);
        const data = await resp.json();
        
        if(data.success) {
            showToast('Carga eliminada correctamente', 'success');
            closeDeleteModal();
            loadCargas();
        } else {
            throw new Error(data.message);
        }
    } catch(e) {
        console.error(e);
        showToast('Error: ' + e.message, 'error');
        btn.disabled = false;
        spinner.style.display = 'none';
        buttons.style.display = 'flex';
        modalTitle.textContent = '¿Eliminar carga?';
        modalText.textContent = 'Esta acción no se puede deshacer.';
    }
}

function closeDeleteModal() {
    document.getElementById('deleteModal').classList.remove('active');
    deleteId = null;
}

function escHtml(str) {
    if(str === null || str === undefined) return '';
    const div = document.createElement('div');
    div.textContent = String(str);
    return div.innerHTML;
}

loadOptions();
</script>

</body>
</html>
