<?php
include(__DIR__ . "/../includes/auth.php");

if(!$es_admin) {
    echo '<div class="card"><h2>Acceso denegado</h2><p>Solo el administrador global puede gestionar estados.</p></div>';
    return;
}

$action = $_GET['action'] ?? 'list';
$edit_id = $_GET['id'] ?? null;

if($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = $_POST['nombre'];
    
    if($action === 'edit' && $edit_id) {
        $db->query("UPDATE estados SET nombre='$nombre' WHERE id=$edit_id");
    } else {
        $db->query("INSERT INTO estados (nombre) VALUES ('$nombre')");
    }
    
    header("Location: " . $base_url . "catalogos/estados.php");
    exit;
}

if($action === 'delete' && $edit_id) {
    $db->query("DELETE FROM estados WHERE id=$edit_id");
    header("Location: " . $base_url . "catalogos/estados.php");
    exit;
}

$estados = $db->query("SELECT * FROM estados ORDER BY id");

if($action === 'edit' && $edit_id) {
    $estado_edit = $db->query("SELECT * FROM estados WHERE id=$edit_id")->fetch_assoc();
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Estados</title>
<style>
body { 
    font-family: Arial, sans-serif; 
    font-size: 13px; 
    background: #f4f6f9; 
    margin: 0; 
    padding: 20px; 
}
h1 { color: #611232; }
.card { 
    background: white; 
    border-radius: 8px; 
    box-shadow: 0 2px 6px rgba(0,0,0,0.1); 
    padding: 15px; 
    margin-bottom: 15px; 
}
table { width: 100%; border-collapse: collapse; }
th, td { padding: 8px; text-align: left; border-bottom: 1px solid #eee; }
th { background: #f5f5f5; font-weight: bold; font-size: 11px; text-transform: uppercase; }
.form-group { margin-bottom: 12px; }
.form-group label { display: block; font-size: 11px; font-weight: bold; color: #555; margin-bottom: 4px; text-transform: uppercase; }
.form-group input { 
    width: 100%; 
    padding: 8px; 
    border: 1px solid #ddd; 
    border-radius: 4px; 
    font-size: 13px;
    box-sizing: border-box;
}
.btn { padding: 8px 16px; border-radius: 4px; text-decoration: none; font-weight: 600; border: none; cursor: pointer; font-size: 13px; }
.btn-primary { background: #611232; color: white; }
.btn-success { background: #28a745; color: white; }
.btn-secondary { background: #666; color: white; }
.btn-danger { background: #dc3545; color: white; }
.btn-edit { background: #007bff; color: white; text-decoration: none; }
a { color: #007bff; text-decoration: none; }
a:hover { text-decoration: underline; }
</style>
</head>
<body>

<h1>Estados de la Republica</h1>

<?php if($action === 'edit' || $action === 'create'): ?>
<div class="card">
    <h2 style="color:#611232; margin-top:0;"><?php echo $action === 'edit' ? 'Editar' : 'Nuevo'; ?> Estado</h2>
    
    <form method="POST" action="estados.php">
        <?php if($action === 'edit' && $edit_id): ?>
        <input type="hidden" name="edit_id" value="<?php echo $edit_id; ?>">
        <?php endif; ?>
        
        <div class="form-group">
            <label>Nombre</label>
            <input type="text" name="nombre" required value="<?php echo $estado_edit['nombre'] ?? ''; ?>" placeholder="Ej. Aguascalientes">
        </div>
        
        <p>
            <button type="submit" class="btn btn-success">Guardar</button>
            <a href="estados.php" class="btn btn-secondary">Cancelar</a>
        </p>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <p style="margin-bottom:15px;">
        <a href="estados.php?action=create" class="btn btn-primary">+ Nuevo Estado</a>
    </p>
    
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Nombre</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php while($e = $estados->fetch_assoc()): ?>
            <tr>
                <td><?php echo $e['id']; ?></td>
                <td><strong><?php echo htmlspecialchars($e['nombre']); ?></strong></td>
                <td>
                    <a href="estados.php?action=edit&id=<?php echo $e['id']; ?>">Editar</a>
                    | <a href="estados.php?action=delete&id=<?php echo $e['id']; ?>" onclick="return confirm('¿Eliminar?')">X</a>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>

</body>
</html>