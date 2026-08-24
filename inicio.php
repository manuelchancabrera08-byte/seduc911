<?php
include(__DIR__ . "/includes/auth.php");

$sql_estados = "SELECT COUNT(*) as total FROM estados";
$total_estados = $db->query($sql_estados)->fetch_assoc()['total'];

$sql_cargas = "SELECT COUNT(*) as total FROM cargas WHERE estado='completado'";
$total_cargas = $db->query($sql_cargas)->fetch_assoc()['total'];

$sql_entidades = "SELECT COUNT(*) as total FROM entidades";
$total_entidades = $db->query($sql_entidades)->fetch_assoc()['total'];

$sql_concentrados = "SELECT COUNT(*) as total FROM concentrados";
$total_concentrados = $db->query($sql_concentrados)->fetch_assoc()['total'];

$sql_recientes = "SELECT c.*, e.nombre as estado, cu.nombre as cuestionario, ci.nombre as ciclo, p.nombre as periodo
                  FROM cargas c
                  JOIN estados e ON c.estado_id = e.id
                  JOIN cuestionarios cu ON c.cuestionario_id = cu.id
                  JOIN ciclos ci ON c.ciclo_id = ci.id
                  JOIN periodos p ON c.periodo_id = p.id
                  ORDER BY c.fecha_inicio DESC LIMIT 5";
$recientes = $db->query($sql_recientes);
?>
<!DOCTYPE html>
<html>
<head>
<title>Inicio - Sistema Estadístico 911</title>
<link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/estilos.css">
</head>
<body>

<?php include(__DIR__ . "/includes/header.php"); ?>

<div class="hero">
    <div class="hero-inner">
        <h1>Panel del Sistema Estadístico 911</h1>
        <p>Bienvenido al sistema institucional de procesamiento estadístico</p>
    </div>
</div>

<div class="page-content">

<div class="stats">
    <div class="stat">
        <h3>Estados cargados</h3>
        <p><?php echo $total_estados; ?></p>
    </div>
    <div class="stat">
        <h3>Cargas realizadas</h3>
        <p><?php echo $total_cargas; ?></p>
    </div>
    <div class="stat">
        <h3>Escuelas registradas</h3>
        <p><?php echo number_format($total_entidades); ?></p>
    </div>
    <div class="stat">
        <h3>Reportes configurados</h3>
        <p><?php echo $total_concentrados; ?></p>
    </div>
</div>

<div class="dashboard-grid">

<div class="card">
    <h3 style="color:#611232; margin-bottom:20px;">Acceso rápido</h3>
    
    <div class="form-grid">
        <a href="<?php echo $base_url; ?>cargar/index.php" class="btn" style="text-align:center; padding:15px; font-size:16px;">
            Cargar nueva base
        </a>
        
        <a href="<?php echo $base_url; ?>visualizar/index.php" class="btn" style="text-align:center; padding:15px; font-size:16px; background:#444;">
            Visualizar datos
        </a>
        
        <a href="<?php echo $base_url; ?>concentrados/index.php" class="btn" style="text-align:center; padding:15px; font-size:16px; background:#2e7d32;">
            Concentrados
        </a>
        
        <a href="<?php echo $base_url; ?>historial/index.php" class="btn" style="text-align:center; padding:15px; font-size:16px; background:#444;">
            Ver historial
        </a>
        
        <a href="<?php echo $base_url; ?>catalogos/index.php" class="btn" style="text-align:center; padding:15px; font-size:16px; background:#444;">
            Catálogos
        </a>
    </div>
</div>

<div class="card">
    <h3 style="color:#611232; margin-bottom:20px;">Cargas recientes</h3>
    
    <?php if($recientes->num_rows > 0): ?>
    <table>
        <thead>
            <tr>
                <th>Estado</th>
                <th>Cuestionario</th>
                <th>Ciclo</th>
            </tr>
        </thead>
        <tbody>
            <?php while($r = $recientes->fetch_assoc()): ?>
            <tr>
                <td><?php echo htmlspecialchars($r['estado']); ?></td>
                <td><?php echo htmlspecialchars($r['cuestionario']); ?></td>
                <td><?php echo htmlspecialchars($r['ciclo']); ?></td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
    <?php else: ?>
    <p class="pendiente">No hay cargas recientes.</p>
    <?php endif; ?>
</div>

</div>

</div>

</body>
</html>
