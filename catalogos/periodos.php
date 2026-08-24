<?php
include(__DIR__ . "/../includes/auth.php");

if(isset($_POST['guardar'])) {
    $nombre = $db->real_escape_string($_POST['nombre']);
    $estado_id_val = $es_admin ? "NULL" : $estado_id;
    $db->query("INSERT INTO periodos (nombre, estado_id) VALUES ('$nombre', $estado_id_val)");
    header("Location: periodos.php");
    exit;
}

if(isset($_GET['eliminar'])) {
    $id = (int)$_GET['eliminar'];
    $check = $db->query("SELECT id FROM cargas WHERE periodo_id = $id LIMIT 1");
    if($check && $check->num_rows > 0) {
        header("Location: periodos.php?error=1");
        exit;
    }
    $where = $es_admin ? "" : " AND estado_id = " . $estado_id;
    $db->query("DELETE FROM periodos WHERE id = $id" . $where);
    header("Location: periodos.php");
    exit;
}

$error = isset($_GET['error']) && $_GET['error'] == 1;
$where = $es_admin ? "" : " WHERE estado_id = " . $estado_id;
$periodos = $db->query("SELECT * FROM periodos" . $where . " ORDER BY id");
?>
<!DOCTYPE html>
<html>
<head>
<title>Periodos - Sistema Estadístico 911</title>
<link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/estilos.css">
</head>
<body>

<?php include(__DIR__ . "/../includes/header.php"); ?>

<div class="hero">
    <div class="hero-inner">
        <h1>Periodos</h1>
        <p>Administrar etapas de captura (Inicio, Enero, Cierre)</p>
    </div>
</div>

<div class="page-content">

<div class="dashboard-grid" style="grid-template-columns: 1fr 2fr;">

<div class="card">
    <h3 style="color:#611232; margin-bottom:20px;">Nuevo periodo</h3>
    <form method="POST">
        <div class="form-group" style="margin-bottom:20px;">
            <label>Nombre</label>
            <input type="text" name="nombre" placeholder="Ej: Inicio de Ciclo" required>
        </div>
        <button type="submit" name="guardar" class="btn" style="width:100%;">Guardar</button>
    </form>
</div>

<div class="card">
    <h3 style="color:#611232; margin-bottom:20px;">Lista de periodos</h3>
    <?php if($periodos->num_rows > 0): ?>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Nombre</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php while($p = $periodos->fetch_assoc()): ?>
            <tr>
                <td><?php echo $p['id']; ?></td>
                <td><strong><?php echo htmlspecialchars($p['nombre']); ?></strong></td>
                <td>
                    <a href="?eliminar=<?php echo $p['id']; ?>" class="btn btn-sm" style="background:#c62828; padding:5px 10px;" onclick="return confirm('¿Eliminar?')">×</a>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
    <?php else: ?>
    <p class="pendiente">No hay periodos registrados.</p>
    <?php endif; ?>
</div>

</div>

</div>

<?php if($error): ?>
<div id="errorModal" style="display:block; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000; justify-content:center; align-items:center;">
    <div style="background:white; padding:25px; border-radius:8px; max-width:400px; text-align:center; box-shadow:0 4px 20px rgba(0,0,0,0.3);">
        <h3 style="color:#c62828; margin:0 0 15px 0;">No se puede eliminar</h3>
        <p style="margin:0 0 20px 0; color:#555;">Este periodo no se puede eliminar porque existe una carga asociada.</p>
        <button onclick="document.getElementById('errorModal').style.display='none'" style="background:#611232; color:white; border:none; padding:10px 20px; border-radius:4px; cursor:pointer;">Aceptar</button>
    </div>
</div>
<script>setTimeout(function(){ document.getElementById('errorModal').style.display='none'; }, 3000);</script>
<?php endif; ?>

</body>
</html>
