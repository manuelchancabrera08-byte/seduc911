<?php
include(__DIR__ . "/../includes/auth.php");

if(!tienePermiso('indicadores', 'historial')) {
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

.table-container { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; }
thead { background: #f8f9fa; }
th { padding: 12px 16px; text-align: left; font-size: 0.72rem; font-weight: 600; color: #666; text-transform: uppercase; border-bottom: 2px solid #e0e0e0; }
td { padding: 12px 16px; font-size: 0.8rem; border-bottom: 1px solid #f0f0f0; }
tbody tr:hover { background: #fafafa; }
tbody tr:last-child td { border-bottom: none; }

.badge { display: inline-block; padding: 4px 10px; border-radius: 20px; font-size: 0.65rem; font-weight: 600; }
.badge-success { background: #e8f5e9; color: #2e7d32; }
.badge-warning { background: #fff3e0; color: #e65100; }
.badge-info { background: #e3f2fd; color: #1565c0; }

.btn { padding: 10px 20px; border: none; border-radius: 6px; font-size: 0.8rem; font-weight: 500; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; transition: all 0.2s; }
.btn-primary { background: #611232; color: white; }
.btn-primary:hover { background: #4a0f26; }
.btn-secondary { background: #6c757d; color: white; }
.btn-secondary:hover { background: #5a6268; }
.btn-sm { padding: 6px 12px; font-size: 0.72rem; }

@media (max-width: 768px) { 
    .sub-nav { overflow-x: auto; }
}
</style>
</head>
<body>

<?php include __DIR__ . '/_subnav.php'; ?>

<div class="page-content">

<div class="card">
    <h2><i class="fa-solid fa-clock-rotate-left"></i> Historial de Cálculos</h2>
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Indicador</th>
                    <th>Estado</th>
                    <th>Ciclo</th>
                    <th>Periodo</th>
                    <th>Resultado</th>
                    <th>Fecha</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Abandono Escolar</td>
                    <td><span class="badge badge-success">Campeche</span></td>
                    <td>2024-2025</td>
                    <td>Sep-Oct</td>
                    <td><strong>2.3%</strong></td>
                    <td>15/05/2026</td>
                    <td>
                        <button class="btn btn-sm btn-secondary"><i class="fa-solid fa-eye"></i></button>
                        <button class="btn btn-sm btn-primary"><i class="fa-solid fa-calculator"></i></button>
                    </td>
                </tr>
                <tr>
                    <td>Eficiencia Terminal</td>
                    <td><span class="badge badge-info">Quintana Roo</span></td>
                    <td>2024-2025</td>
                    <td>Sep-Oct</td>
                    <td><strong>91.8%</strong></td>
                    <td>15/05/2026</td>
                    <td>
                        <button class="btn btn-sm btn-secondary"><i class="fa-solid fa-eye"></i></button>
                        <button class="btn btn-sm btn-primary"><i class="fa-solid fa-calculator"></i></button>
                    </td>
                </tr>
                <tr>
                    <td>Cobertura</td>
                    <td><span class="badge badge-warning">Yucatán</span></td>
                    <td>2024-2025</td>
                    <td>Nov-Dic</td>
                    <td><strong>95.1%</strong></td>
                    <td>14/05/2026</td>
                    <td>
                        <button class="btn btn-sm btn-secondary"><i class="fa-solid fa-eye"></i></button>
                        <button class="btn btn-sm btn-primary"><i class="fa-solid fa-calculator"></i></button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

</div>

</body>
</html>