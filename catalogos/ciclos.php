<?php
include(__DIR__ . "/../includes/auth.php");

$msg = '';

if(isset($_POST['guardar'])) {
    $nombre = trim($_POST['nombre']);
    $posicion = trim($_POST['posicion']);
    
    if(!preg_match('/^\d{4}-\d{4}$/', $nombre)) {
        $msg = 'El nombre debe tener formato AAAA-AAAA (ej: 2025-2026)';
    } elseif(!preg_match('/^\d{4}$/', $posicion)) {
        $msg = 'La posición debe ser un año de 4 dígitos (ej: 2025)';
    } else {
        $posicion_int = (int)$posicion;
        $check_pos = $db->query("SELECT id FROM ciclos WHERE posicion = $posicion_int LIMIT 1");
        if($check_pos && $check_pos->num_rows > 0) {
            $msg = 'Ya existe un ciclo con la posición ' . $posicion;
        } else {
            $nombre_esc = $db->real_escape_string($nombre);
            $estado_id_val = $es_admin ? "NULL" : $estado_id;
            $db->query("INSERT INTO ciclos (nombre, posicion, estado_id) VALUES ('$nombre_esc', $posicion_int, $estado_id_val)");
            header("Location: ciclos.php");
            exit;
        }
    }
}

if(isset($_GET['eliminar'])) {
    $id = (int)$_GET['eliminar'];
    $check = $db->query("SELECT id FROM cargas WHERE ciclo_id = $id LIMIT 1");
    if($check && $check->num_rows > 0) {
        header("Location: ciclos.php?error=1");
        exit;
    }
    $where = $es_admin ? "" : " AND estado_id = " . $estado_id;
    $db->query("DELETE FROM ciclos WHERE id = $id" . $where);
    header("Location: ciclos.php");
    exit;
}

$error = isset($_GET['error']) && $_GET['error'] == 1;
$where = $es_admin ? "" : " WHERE estado_id = " . $estado_id;
$ciclos = $db->query("SELECT * FROM ciclos" . $where . " ORDER BY posicion ASC");
?>
<!DOCTYPE html>
<html>
<head>
<title>Ciclos Escolares - Sistema Estadístico 911</title>
<link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/estilos.css">
</head>
<body>

<?php include(__DIR__ . "/../includes/header.php"); ?>

<div class="hero">
    <div class="hero-inner">
        <h1>Ciclos Escolares</h1>
        <p>Administrar ciclos escolares disponibles</p>
    </div>
</div>

<div class="page-content">

<div class="dashboard-grid" style="grid-template-columns: 1fr 2fr;">

<div class="card">
    <h3 style="color:#611232; margin-bottom:20px;">Nuevo ciclo</h3>
    <?php if($msg): ?>
    <div style="background:#ffebee; color:#c62828; padding:10px; border-radius:4px; margin-bottom:15px; border:1px solid #ef9a9a;">
        <?php echo $msg; ?>
    </div>
    <?php endif; ?>
    <form method="POST">
        <div class="form-group" style="margin-bottom:15px;">
            <label>Nombre (ej: 2025-2026)</label>
            <input type="text" name="nombre" pattern="\d{4}-\d{4}" title="Formato: 2025-2026" placeholder="2025-2026" required>
        </div>
        <div class="form-group" style="margin-bottom:20px;">
            <label>Posición (año de inicio)</label>
            <input type="text" name="posicion" pattern="\d{4}" title="4 dígitos (ej: 2025)" placeholder="2025" maxlength="4" required>
        </div>
        <button type="submit" name="guardar" class="btn" style="width:100%;">Guardar</button>
    </form>
</div>

<div class="card">
    <h3 style="color:#611232; margin-bottom:20px;">Lista de ciclos</h3>
    <?php if($ciclos->num_rows > 0): ?>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Nombre</th>
                <th>Posición</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php while($c = $ciclos->fetch_assoc()): ?>
            <tr>
                <td><?php echo $c['id']; ?></td>
                <td><strong><?php echo htmlspecialchars($c['nombre']); ?></strong></td>
                <td><?php echo $c['posicion']; ?></td>
                <td>
                    <a href="?eliminar=<?php echo $c['id']; ?>" class="btn btn-sm" style="background:#c62828; padding:5px 10px;" onclick="return confirm('¿Eliminar?')">×</a>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
    <?php else: ?>
    <p class="pendiente">No hay ciclos registrados.</p>
    <?php endif; ?>
</div>

</div>

</div>

<?php if($error): ?>
<div id="errorModal" style="display:block; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000; justify-content:center; align-items:center;">
    <div style="background:white; padding:25px; border-radius:8px; max-width:400px; text-align:center; box-shadow:0 4px 20px rgba(0,0,0,0.3);">
        <h3 style="color:#c62828; margin:0 0 15px 0;">No se puede eliminar</h3>
        <p style="margin:0 0 20px 0; color:#555;">Este ciclo no se puede eliminar porque existe una carga asociada.</p>
        <button onclick="document.getElementById('errorModal').style.display='none'" style="background:#611232; color:white; border:none; padding:10px 20px; border-radius:4px; cursor:pointer;">Aceptar</button>
    </div>
</div>
<script>setTimeout(function(){ document.getElementById('errorModal').style.display='none'; }, 3000);</script>
<?php endif; ?>

</body>
</html>
