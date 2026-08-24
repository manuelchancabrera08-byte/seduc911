<?php
include(__DIR__ . "/../includes/auth.php");

if(!tienePermiso('indicadores')) {
    header("Location: " . $base_url . "main.php?m=inicio");
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Indicadores - Sistema Estadístico 911</title>
<link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/estilos.css">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f6f9; color: #333; min-height: 100vh; }

.sub-nav { background: white; border-bottom: 1px solid #e0e0e0; padding: 0 20px; display: flex; gap: 0; }
.sub-nav a { padding: 14px 20px; color: #666; text-decoration: none; font-size: 0.85rem; font-weight: 500; border-bottom: 2px solid transparent; display: flex; align-items: center; gap: 8px; transition: all 0.2s; }
.sub-nav a:hover { color: #611232; background: #fafafa; }
.sub-nav a.active { color: #611232; border-bottom-color: #611232; background: #faf0f2; }
.sub-nav a i { font-size: 0.8rem; }

.page-content { padding: 20px; max-width: 1400px; margin: 0 auto; }

.card { background: white; border-radius: 12px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 16px; }
.card h2 { font-size: 0.9rem; color: #611232; margin-bottom: 16px; padding-bottom: 10px; border-bottom: 2px solid #f0f0f0; display: flex; align-items: center; gap: 8px; font-weight: 600; }
.card h2 i { font-size: 0.8rem; }

.form-group { margin-bottom: 16px; }
.form-group label { display: block; font-size: 0.75rem; color: #666; margin-bottom: 6px; font-weight: 500; }
.form-group input, .form-group textarea, .form-group select { width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 0.85rem; font-family: inherit; }
.form-group input:focus, .form-group textarea:focus, .form-group select:focus { outline: none; border-color: #611232; }
.form-group textarea { resize: vertical; min-height: 80px; }

.btn { padding: 10px 20px; border: none; border-radius: 6px; font-size: 0.8rem; font-weight: 500; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; transition: all 0.2s; }
.btn-primary { background: #611232; color: white; }
.btn-primary:hover { background: #4a0f26; }
.btn-secondary { background: #6c757d; color: white; }
.btn-secondary:hover { background: #5a6268; }
.btn-success { background: #28a745; color: white; }
.btn-success:hover { background: #218838; }
.btn-sm { padding: 6px 12px; font-size: 0.72rem; }

.table-container { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; }
thead { background: #f8f9fa; }
th { padding: 12px 16px; text-align: left; font-size: 0.72rem; font-weight: 600; color: #666; text-transform: uppercase; border-bottom: 2px solid #e0e0e0; }
td { padding: 12px 16px; font-size: 0.8rem; border-bottom: 1px solid #f0f0f0; }
tbody tr:hover { background: #fafafa; }
tbody tr:last-child td { border-bottom: none; }

.variables-list { margin-top: 16px; }
.variable-item { display: flex; gap: 10px; margin-bottom: 10px; padding: 12px; background: #f8f9fa; border-radius: 6px; align-items: center; }
.variable-item input, .variable-item select { flex: 1; padding: 8px 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 0.8rem; }
.variable-item .remove-btn { background: #dc3545; color: white; border: none; width: 28px; height: 28px; border-radius: 4px; cursor: pointer; display: flex; align-items: center; justify-content: center; }

.two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }

@media (max-width: 1100px) { .two-col { grid-template-columns: 1fr; } }
@media (max-width: 768px) { 
    .sub-nav { overflow-x: auto; }
}
</style>
</head>
<body>

<nav class="sub-nav">
    <a href="index.php">
        <i class="fa-solid fa-chart-line"></i> Dashboard
    </a>
    <a href="explorador.php">
        <i class="fa-solid fa-magnifying-glass-chart"></i> Explorador
    </a>
    <a href="constructor.php" class="active">
        <i class="fa-solid fa-wand-magic-sparkles"></i> Constructor
    </a>
    <a href="historial.php">
        <i class="fa-solid fa-clock-rotate-left"></i> Historial
    </a>
</nav>

<div class="page-content">

<div class="card">
    <h2><i class="fa-solid fa-plus"></i> Crear Nuevo Indicador</h2>
    <div class="two-col">
        <div>
            <div class="form-group">
                <label>Nombre del Indicador</label>
                <input type="text" placeholder="Ej: Tasa de Retención Escolar">
            </div>
            <div class="form-group">
                <label>Descripción</label>
                <textarea placeholder="Describe qué mide este indicador..."></textarea>
            </div>
            <div class="form-group">
                <label>Fórmula</label>
                <input type="text" placeholder="Ej: (inscritos - desertores) / inscritos * 100">
            </div>
        </div>
        <div>
            <div class="form-group">
                <label>Variables del Indicador</label>
                <div class="variables-list">
                    <div class="variable-item">
                        <input type="text" placeholder="Nombre variable" value="inscritos">
                        <select title="Función de agregación">
                            <option value="SUM">SUM - Suma todos los valores</option>
                            <option value="COUNT">COUNT - Cuenta los registros</option>
                            <option value="AVG">AVG - Promedio de los valores</option>
                        </select>
                        <select>
                            <option>Cuestionario 1</option>
                            <option>Cuestionario 2</option>
                        </select>
                        <button class="remove-btn" onclick="this.parentElement.remove()"><i class="fa-solid fa-times"></i></button>
                    </div>
                    <div class="variable-item">
                        <input type="text" placeholder="Nombre variable" value="desertores">
                        <select title="Función de agregación">
                            <option value="SUM">SUM - Suma todos los valores</option>
                            <option value="COUNT">COUNT - Cuenta los registros</option>
                            <option value="AVG">AVG - Promedio de los valores</option>
                        </select>
                        <select>
                            <option>Cuestionario 1</option>
                            <option>Cuestionario 2</option>
                        </select>
                        <button class="remove-btn" onclick="this.parentElement.remove()"><i class="fa-solid fa-times"></i></button>
                    </div>
                </div>
                <button class="btn btn-secondary btn-sm" style="margin-top:10px;" onclick="agregarVariable()">
                    <i class="fa-solid fa-plus"></i> Agregar Variable
                </button>
            </div>
        </div>
    </div>
    <div style="margin-top: 20px; display: flex; gap: 10px;">
        <button class="btn btn-success"><i class="fa-solid fa-save"></i> Guardar Indicador</button>
        <button class="btn btn-secondary"><i class="fa-solid fa-calculator"></i> Vista Previa</button>
    </div>
</div>

<div class="card">
    <h2><i class="fa-solid fa-list"></i> Indicadores Existentes</h2>
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th>Formula</th>
                    <th>Variables</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Abandono Escolar</td>
                    <td><code>(ins - des) / ins * 100</code></td>
                    <td>2</td>
                    <td><button class="btn btn-sm btn-primary"><i class="fa-solid fa-edit"></i></button></td>
                </tr>
                <tr>
                    <td>Eficiencia Terminal</td>
                    <td><code>eg / ins * 100</code></td>
                    <td>2</td>
                    <td><button class="btn btn-sm btn-primary"><i class="fa-solid fa-edit"></i></button></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

</div>

<script>
function agregarVariable() {
    const list = document.querySelector('.variables-list');
    const item = document.createElement('div');
    item.className = 'variable-item';
    item.innerHTML = `
        <input type="text" placeholder="Nombre variable">
        <select title="Función de agregación">
            <option value="SUM">SUM - Suma todos los valores</option>
            <option value="COUNT">COUNT - Cuenta los registros</option>
            <option value="AVG">AVG - Promedio de los valores</option>
        </select>
        <select>
            <option>Cuestionario 1</option>
            <option>Cuestionario 2</option>
        </select>
        <button class="remove-btn" onclick="this.parentElement.remove()"><i class="fa-solid fa-times"></i></button>
    `;
    list.appendChild(item);
}
</script>

</body>
</html>