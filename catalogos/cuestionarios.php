<?php
include(__DIR__ . "/../includes/auth.php");

$formatos_911 = [
    'Catalogo De Centros De Trabajo',
    'Conapo Por Municipios',
    'Conapo Por Edades',
    'Educacion Especial Centro De Atencion Multiple',
    'Cebas',
    'Formacion Para El Trabajo',
    'Educacion Especial Unidad De Servicios De Apoyo A La Educacion Regular',
    'Educacion Inicial',
    'Educacion Inicial Indigena',
    'Educacion Inicial No Escolarizada',
    'Inicial Comunitaria',
    'Centros Comunitarios De Atencion A La Primera Infancia',
    'Educacion Preescolar',
    'Educacion Preescolar Indigena',
    'Preescolar Comunitaria',
    'Educacion Primaria',
    'Educacion Primaria Indigena',
    'Primaria Comunitaria',
    'Educacion Secundaria',
    'Secundaria Comunitaria',
    'Estadistica De Educacion Media Superior Bachillerato General',
    'Estadistica De Educacion Media Superior Por Carrera',
    'Estadistica De Educacion Media Superior Por Plantel',
    'Estadistica De Educacion Superior Por Carrera',
    'Estadistica De Educacion Superior Por Posgrado',
    'Estadistica De Educacion Superior Por Institucion',
    'Estadistica De Educacion Superior Por Escuela',
    'Universidad Para El Bienestar Benito Juarez Por Carreras',
    'Universidad Para El Bienestar Benito Juarez Por Escuelas',
    'Universidad Para El Bienestar Benito Juarez Por Institucion',
    'Anexo De Recursos Visuales Computaciones Y Audiovisuales',
    'Atencion A Los Objetivos De Desarrollo Sostenible'
];

$msg = '';
$msg_type = '';

if(isset($_POST['guardar'])) {
    $nombre = trim($_POST['nombre']);
    $nombre_fmt = str_replace('-', ' ', $nombre);
    $nombre_fmt = str_replace('_', ' ', $nombre_fmt);
    $nombre_fmt = ucwords(strtolower($nombre_fmt));
    $nombre_fmt = $db->real_escape_string($nombre_fmt);
    
    $where_check = $es_admin ? "" : " AND (estado_id = " . $estado_id . " OR estado_id IS NULL)";
    $existe = $db->query("SELECT id FROM cuestionarios WHERE nombre = '$nombre_fmt'" . $where_check)->num_rows > 0;
    
    if($existe) {
        $msg = 'Este cuestionario ya existe';
        $msg_type = 'warning';
    } else {
        $estado_id_val = $es_admin ? "NULL" : $estado_id;
        $db->query("INSERT INTO cuestionarios (nombre, estado_id) VALUES ('$nombre_fmt', $estado_id_val)");
        header("Location: cuestionarios.php");
        exit;
    }
}

if(isset($_GET['eliminar'])) {
    $id = (int)$_GET['eliminar'];
    $check = $db->query("SELECT id FROM cargas WHERE cuestionario_id = $id LIMIT 1");
    if($check && $check->num_rows > 0) {
        header("Location: cuestionarios.php?error=1");
        exit;
    }
    $where = $es_admin ? "" : " AND estado_id = " . $estado_id;
    $db->query("DELETE FROM cuestionarios WHERE id = $id" . $where);
    header("Location: cuestionarios.php");
    exit;
}

$error = isset($_GET['error']) && $_GET['error'] == 1;
$where = $es_admin ? "" : " WHERE estado_id = " . $estado_id . " OR estado_id IS NULL";
$cuestionarios = $db->query("SELECT * FROM cuestionarios" . $where . " ORDER BY id");
?>
<!DOCTYPE html>
<html>
<head>
<title>Cuestionarios - Sistema Estadístico 911</title>
<link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/estilos.css">
</head>
<body>

<?php include(__DIR__ . "/../includes/header.php"); ?>

<div class="hero">
    <div class="hero-inner">
        <h1>Cuestionarios</h1>
        <p>Administrar tipos de formatos o cuestionarios</p>
    </div>
</div>

<div class="page-content">

<div class="dashboard-grid" style="grid-template-columns: 1fr 2fr;">

<div class="card">
    <h3 style="color:#611232; margin-bottom:20px;">Nuevo cuestionario</h3>
    <?php if($msg): ?>
    <div class="alert <?php echo $msg_type; ?>" style="margin-bottom:15px;">
        <?php echo $msg; ?>
    </div>
    <?php endif; ?>
    <form method="POST" onsubmit="return formatBeforeSubmit()">
        <div class="form-group" style="margin-bottom:20px;">
            <label>Nombre</label>
            <input type="text" id="nombreInput" name="nombre" list="sugerencias" placeholder="Escriba o seleccione..." autocomplete="off" required>
            <datalist id="sugerencias">
                <?php foreach($formatos_911 as $f): ?>
                <option value="<?php echo htmlspecialchars($f); ?>">
                <?php endforeach; ?>
                <?php 
                $cuestionarios_all = $db->query("SELECT DISTINCT nombre FROM cuestionarios ORDER BY id");
                while($c = $cuestionarios_all->fetch_assoc()): 
                    $nombre = htmlspecialchars($c['nombre']);
                    $existe = false;
                    foreach($formatos_911 as $f) { if($f === $nombre) $existe = true; }
                    if(!$existe): ?>
                <option value="<?php echo $nombre; ?>">
                <?php endif; endwhile; ?>
            </datalist>
        </div>
        <button type="submit" name="guardar" class="btn" style="width:100%;">Guardar</button>
    </form>
</div>

<script>
const input = document.getElementById('nombreInput');
input.addEventListener('input', function() {
    let val = this.value;
    val = val.split('-').join(' ');
    val = val.split('_').join(' ');
    val = val.toLowerCase().replace(/\b\w/g, function(l) {
        return l.toUpperCase();
    });
    this.value = val;
});

function formatBeforeSubmit() {
    input.value = input.value.trim();
    return input.value.length > 0;
}
</script>

<div class="card">
    <h3 style="color:#611232; margin-bottom:20px;">Lista de cuestionarios</h3>
    <?php if($cuestionarios->num_rows > 0): ?>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Nombre</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php while($c = $cuestionarios->fetch_assoc()): ?>
            <tr>
                <td><?php echo $c['id']; ?></td>
                <td><strong><?php echo htmlspecialchars($c['nombre']); ?></strong></td>
                <td>
                    <a href="?eliminar=<?php echo $c['id']; ?>" class="btn btn-sm" style="background:#c62828; padding:5px 10px;" onclick="return confirm('¿Eliminar?')">×</a>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
    <?php else: ?>
    <p class="pendiente">No hay cuestionarios registrados.</p>
    <?php endif; ?>
</div>

</div>

</div>

<?php if($error): ?>
<div id="errorModal" style="display:block; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000; justify-content:center; align-items:center;">
    <div style="background:white; padding:25px; border-radius:8px; max-width:400px; text-align:center; box-shadow:0 4px 20px rgba(0,0,0,0.3);">
        <h3 style="color:#c62828; margin:0 0 15px 0;">No se puede eliminar</h3>
        <p style="margin:0 0 20px 0; color:#555;">Este cuestionario no se puede eliminar porque existe una carga asociada.</p>
        <button onclick="document.getElementById('errorModal').style.display='none'" style="background:#611132; color:white; border:none; padding:10px 20px; border-radius:4px; cursor:pointer;">Aceptar</button>
    </div>
</div>
<script>setTimeout(function(){ document.getElementById('errorModal').style.display='none'; }, 3000);</script>
<?php endif; ?>

</body>
</html>
