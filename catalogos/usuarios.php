<?php
include(__DIR__ . "/../includes/auth.php");

$stmt_tipo = $db->prepare("SELECT tipo_admin_estado FROM usuarios WHERE id = ?");
$stmt_tipo->bind_param("i", $usuario_id);
$stmt_tipo->execute();
$result_tipo = $stmt_tipo->get_result();
$row_tipo = $result_tipo->fetch_assoc();
$tipo_admin_estado_actual = $row_tipo['tipo_admin_estado'] ?? 0;
$stmt_tipo->close();

$es_admin_global = ($es_admin == 1 && is_null($estado_id));
$es_admin_estado = ($es_admin == 0 && $tipo_admin_estado_actual == 1);
$es_usuario_general = ($es_admin == 0 && $tipo_admin_estado_actual == 0 && !is_null($estado_id));

if($es_usuario_general) {
    echo '<div class="card"><h2>Acceso denegado</h2><p>No tienes permisos para gestionar usuarios.</p></div>';
    return;
}

$action = $_POST['action'] ?? $_GET['action'] ?? 'list';
$edit_id = $_POST['edit_id'] ?? $_GET['id'] ?? null;
$editando_si_mismo = ($action === 'edit' && $edit_id == $usuario_id);

if($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario_post = $_POST['usuario'] ?? '';
    $nombre_post = $_POST['nombre'] ?? '';
    $estado_id_post = !empty($_POST['estado_id']) ? (int)$_POST['estado_id'] : null;
    $tipo_usuario = $_POST['tipo_usuario'] ?? 'general';
    
    if($tipo_usuario === 'global') {
        $es_admin_post = 1;
        $tipo_admin_estado_post = 0;
        $estado_id_post = null;
    } elseif($tipo_usuario === 'estado') {
        $es_admin_post = 0;
        $tipo_admin_estado_post = 1;
    } else {
        $es_admin_post = 0;
        $tipo_admin_estado_post = 0;
    }
    
    $permisos_post = [
        'inicio' => true,
        'bases_datos' => isset($_POST['perm_bases_datos']) && is_array($_POST['perm_bases_datos']) ? $_POST['perm_bases_datos'] : [],
        'concentrados' => isset($_POST['perm_concentrados']) && is_array($_POST['perm_concentrados']) ? $_POST['perm_concentrados'] : [],
        'indicadores' => isset($_POST['perm_indicadores']) && is_array($_POST['perm_indicadores']) ? $_POST['perm_indicadores'] : [],
        'reportes' => isset($_POST['perm_reportes']) && is_array($_POST['perm_reportes']) ? $_POST['perm_reportes'] : [],
        'catalogos' => isset($_POST['perm_catalogos']) && is_array($_POST['perm_catalogos']) ? $_POST['perm_catalogos'] : []
    ];
    $permisos_json = json_encode($permisos_post);
    
    if($action === 'edit' && $edit_id) {
        if($tipo_usuario === 'estado' && $estado_id_post) {
            $stmt_check = $db->prepare("SELECT id FROM usuarios WHERE estado_id = ? AND tipo_admin_estado = 1 AND id != ?");
            $stmt_check->bind_param("ii", $estado_id_post, $edit_id);
            $stmt_check->execute();
            $check = $stmt_check->get_result()->fetch_assoc();
            $stmt_check->close();
            if($check) {
                header("Location: " . $base_url . "catalogos/usuarios.php?error=ya_existe_admin");
                exit;
            }
        }
        
        if(!empty($_POST['password'])) {
            $password = md5($_POST['password']);
            $stmt = $db->prepare("UPDATE usuarios SET usuario=?, nombre=?, estado_id=?, es_admin=?, tipo_admin_estado=?, permisos=?, password=? WHERE id=?");
            $stmt->bind_param("ssiiisi", $usuario_post, $nombre_post, $estado_id_post, $es_admin_post, $tipo_admin_estado_post, $permisos_json, $password, $edit_id);
        } else {
            $stmt = $db->prepare("UPDATE usuarios SET usuario=?, nombre=?, estado_id=?, es_admin=?, tipo_admin_estado=?, permisos=? WHERE id=?");
            $stmt->bind_param("ssiiisi", $usuario_post, $nombre_post, $estado_id_post, $es_admin_post, $tipo_admin_estado_post, $permisos_json, $edit_id);
        }
        
        if($stmt->execute()) {
            $stmt->close();
            header("Location: " . $base_url . "catalogos/usuarios.php");
            exit;
        } else {
            $stmt->close();
            header("Location: " . $base_url . "catalogos/usuarios.php?error=db&msg=" . urlencode($db->error));
            exit;
        }
    } else {
        if($tipo_usuario === 'estado' && $estado_id_post) {
            $stmt_check = $db->prepare("SELECT id FROM usuarios WHERE estado_id = ? AND tipo_admin_estado = 1");
            $stmt_check->bind_param("i", $estado_id_post);
            $stmt_check->execute();
            $check = $stmt_check->get_result()->fetch_assoc();
            $stmt_check->close();
            if($check) {
                header("Location: " . $base_url . "catalogos/usuarios.php?error=ya_existe_admin");
                exit;
            }
        }
        
        if(empty($_POST['password'])) {
            header("Location: " . $base_url . "catalogos/usuarios.php?error=password_required");
            exit;
        }
        
        $password = md5($_POST['password']);
        $stmt = $db->prepare("INSERT INTO usuarios (usuario, password, nombre, estado_id, es_admin, tipo_admin_estado, permisos) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssiiis", $usuario_post, $password, $nombre_post, $estado_id_post, $es_admin_post, $tipo_admin_estado_post, $permisos_json);
        
        if($stmt->execute()) {
            $stmt->close();
            header("Location: " . $base_url . "catalogos/usuarios.php");
            exit;
        } else {
            $stmt->close();
            header("Location: " . $base_url . "catalogos/usuarios.php?error=db&msg=" . urlencode($db->error));
            exit;
        }
    }
}

if($action === 'delete' && $edit_id) {
    if($es_admin_estado) {
        $stmt_check = $db->prepare("SELECT tipo_admin_estado FROM usuarios WHERE id = ?");
        $stmt_check->bind_param("i", $edit_id);
        $stmt_check->execute();
        $check_tipo = $stmt_check->get_result()->fetch_assoc();
        $stmt_check->close();
        if($check_tipo && $check_tipo['tipo_admin_estado'] == 1) {
            header("Location: " . $base_url . "catalogos/usuarios.php?error=no_puede_eliminar_admin");
            exit;
        }
    }
    $stmt = $db->prepare("DELETE FROM usuarios WHERE id = ? AND id != 1");
    $stmt->bind_param("i", $edit_id);
    $stmt->execute();
    $stmt->close();
    header("Location: " . $base_url . "catalogos/usuarios.php");
    exit;
}

$estados = $db->query("SELECT * FROM estados ORDER BY nombre");
$filtro_estado = $_GET['filtro_estado'] ?? '';

$usuarios_query = "SELECT u.*, e.nombre as estado_nombre FROM usuarios u LEFT JOIN estados e ON u.estado_id = e.id";

if($es_admin_estado) {
    $usuarios_query .= " WHERE u.estado_id = " . (int)$estado_id;
} elseif($filtro_estado !== '') {
    if($filtro_estado === 'global') {
        $usuarios_query .= " WHERE u.estado_id IS NULL";
    } else {
        $usuarios_query .= " WHERE u.estado_id = " . (int)$filtro_estado;
    }
}
$usuarios_query .= " ORDER BY u.id";
$usuarios = $db->query($usuarios_query);

$show_form = isset($_GET['new']) || ($action === 'edit' && $edit_id);

$usuario_edit = null;
$permisos_edit = [];
if($action === 'edit' && $edit_id) {
    $stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ?");
    $stmt->bind_param("i", $edit_id);
    $stmt->execute();
    $usuario_edit = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $permisos_edit = json_decode($usuario_edit['permisos'] ?? '{}', true);
    if(!is_array($permisos_edit)) $permisos_edit = [];
}

$nombre_estado_actual = '';
if($es_admin_estado) {
    $stmt_e = $db->prepare("SELECT nombre FROM estados WHERE id = ?");
    $stmt_e->bind_param("i", $estado_id);
    $stmt_e->execute();
    $row_e = $stmt_e->get_result()->fetch_assoc();
    $stmt_e->close();
    $nombre_estado_actual = $row_e['nombre'] ?? '';
}

$permisos_admin_actual = [];
if($es_admin_estado && !is_null($estado_id)) {
    $stmt_p = $db->prepare("SELECT permisos FROM usuarios WHERE id = ?");
    $stmt_p->bind_param("i", $usuario_id);
    $stmt_p->execute();
    $row_p = $stmt_p->get_result()->fetch_assoc();
    $stmt_p->close();
    $permisos_admin_actual = json_decode($row_p['permisos'] ?? '{}', true);
    if(!is_array($permisos_admin_actual)) $permisos_admin_actual = [];
}

function permisoDisponible($modulo, $subpermiso, $permisos_admin_actual, $es_admin_global, $es_admin_estado) {
    if($es_admin_global) return true;
    if(!$es_admin_estado) return true;
    if(!isset($permisos_admin_actual[$modulo])) return false;
    if(is_array($permisos_admin_actual[$modulo])) {
        return in_array($subpermiso, $permisos_admin_actual[$modulo]);
    }
    return $permisos_admin_actual[$modulo] === true;
}

function attrPermiso($modulo, $subpermiso, $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo) {
    $checked = isset($permisos_edit[$modulo]) && is_array($permisos_edit[$modulo]) && in_array($subpermiso, $permisos_edit[$modulo]);
    $disabled = '';
    $clase_label = '';
    
    if($editando_si_mismo) {
        $disabled = 'disabled';
        $clase_label = $checked ? 'perm-checked perm-disabled' : 'perm-disabled';
    } elseif($es_admin_estado && !$es_admin_global) {
        if(!permisoDisponible($modulo, $subpermiso, $permisos_admin_actual, $es_admin_global, $es_admin_estado)) {
            $disabled = 'disabled';
            $clase_label = 'perm-disabled';
        } elseif($checked) {
            $clase_label = 'perm-checked';
        }
    } elseif($checked) {
        $clase_label = 'perm-checked';
    }
    
    $out = '';
    if($checked) $out .= 'checked ';
    if($disabled) $out .= $disabled . ' ';
    $out .= 'data-clase="' . $clase_label . '"';
    return $out;
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Usuarios</title>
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
a { color: #007bff; text-decoration: none; }
a:hover { text-decoration: underline; }
.form-grid { display: grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap: 15px; margin-bottom: 15px; }
.form-group { margin-bottom: 12px; }
.form-group label { display: block; font-size: 11px; font-weight: bold; color: #555; margin-bottom: 4px; text-transform: uppercase; }
.form-group input[type="text"],
.form-group input[type="password"],
.form-group select { 
    width: 100%; 
    padding: 8px; 
    border: 1px solid #ddd; 
    border-radius: 4px; 
    font-size: 13px;
    box-sizing: border-box;
}
.password-field { position: relative; }
.password-field input { padding-right: 35px; }
.password-toggle { 
    position: absolute; 
    right: 8px; 
    top: 50%;
    transform: translateY(-50%);
    background: none;
    border: none;
    cursor: pointer;
    font-size: 16px;
    padding: 4px;
}
.perm-section {
    border: 1px solid #e0e0e0;
    border-radius: 6px;
    padding: 12px;
    margin-bottom: 12px;
}
.perm-section h4 { font-size: 12px; color: #611232; margin: 0 0 8px 0; text-transform: uppercase; }
.perm-row { display: flex; flex-wrap: wrap; gap: 15px; }
.perm-row label { display: flex; align-items: center; gap: 5px; cursor: pointer; }
.btn { padding: 8px 16px; border-radius: 4px; text-decoration: none; font-weight: 600; border: none; cursor: pointer; font-size: 13px; }
.btn-primary { background: #611132; color: white; }
.btn-success { background: #28a745; color: white; }
.btn-secondary { background: #666; color: white; }
.filters { margin-bottom: 15px; }
.filters select { padding: 6px 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 12px; }
.alert { padding: 12px 15px; background: #f8d7da; color: #721c24; border-radius: 4px; margin-bottom: 15px; }
.tag { display: inline-block; padding: 2px 8px; border-radius: 3px; font-size: 10px; font-weight: bold; text-transform: uppercase; }
.tag-global { background: #611132; color: white; }
.tag-estado { background: #17a2b8; color: white; }
.tag-general { background: #6c757d; color: white; }
.btn-delete-small { background: #dc3545; color: white; padding: 4px 10px; border-radius: 4px; font-size: 12px; text-decoration: none; font-weight: 600; }

.perm-row label input:disabled {
    cursor: not-allowed;
}
.perm-row label.perm-disabled {
    opacity: 0.45;
    cursor: not-allowed;
    color: #888;
}
.perm-row label.perm-checked {
    color: #611232;
    font-weight: 700;
}

.modal-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); backdrop-filter: blur(4px); z-index: 1000; justify-content: center; align-items: center; }
.delete-modal { background: white; border-radius: 16px; padding: 32px; max-width: 420px; width: 90%; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25); text-align: center; animation: modalFadeIn 0.2s ease-out; position: relative; }
@keyframes modalFadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
.modal-icon { width: 64px; height: 64px; background: #fef2f2; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 20px; }
.modal-icon svg { width: 32px; height: 32px; color: #dc3545; }
.delete-modal h3 { margin: 0 0 12px 0; color: #1f2937; font-size: 20px; font-weight: 600; }
.delete-modal p { margin: 0 0 20px 0; color: #6b7280; font-size: 15px; line-height: 1.5; }
.delete-modal p strong { color: #1f2937; }
.warning-box { background: #fef3c7; border: 1px solid #f59e0b; border-radius: 8px; padding: 12px 16px; margin-bottom: 24px; }
.warning-box p { margin: 0; color: #92400e; font-size: 13px; font-weight: 500; }
.modal-actions { display: flex; gap: 12px; justify-content: center; }
.btn-cancel { padding: 12px 24px; background: #e5e7eb; color: #374151; border: none; border-radius: 8px; font-size: 14px; font-weight: 500; cursor: pointer; transition: background 0.2s; }
.btn-cancel:hover { background: #d1d5db; }
.btn-delete { padding: 12px 24px; background: #dc3545; color: white; border: none; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; transition: all 0.2s; text-decoration: none; display: inline-block; }
.btn-delete:hover { background: #c82333; }
@media (max-width: 480px) {
    .modal-actions { flex-direction: column; }
    .btn-cancel, .btn-delete { width: 100%; }
}
</style>
</head>
<body>

<h1>Gestion de Usuarios</h1>

<?php if(isset($_GET['error']) && $_GET['error'] === 'ya_existe_admin'): ?>
<div class="alert">Ya existe un administrador para ese estado. Solo puede haber uno.</div>
<?php endif; ?>

<?php if(isset($_GET['error']) && $_GET['error'] === 'no_puede_eliminar_admin'): ?>
<div class="alert">No puedes eliminar a un administrador de estado.</div>
<?php endif; ?>

<?php if(isset($_GET['error']) && $_GET['error'] === 'password_required'): ?>
<div class="alert">La contraseña es requerida para nuevos usuarios.</div>
<?php endif; ?>

<?php if(isset($_GET['error']) && $_GET['error'] === 'db'): ?>
<div class="alert">Error de BD: <?php echo htmlspecialchars($_GET['msg'] ?? ''); ?></div>
<?php endif; ?>

<?php if($show_form): ?>
<div class="card">
    <h2 style="color:#611132; margin-top:0;"><?php echo $action === 'edit' ? 'Editar' : 'Nuevo'; ?> Usuario</h2>
    
    <form method="POST" action="usuarios.php">
        <?php if($action === 'edit' && $edit_id): ?>
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="edit_id" value="<?php echo (int)$edit_id; ?>">
        <?php endif; ?>
        <div class="form-grid">
            <div class="form-group">
                <label>Usuario</label>
                <input type="text" name="usuario" value="<?php echo htmlspecialchars($usuario_edit['usuario'] ?? ''); ?>" required>
            </div>
            <div class="form-group">
                <label>Nombre completo</label>
                <input type="text" name="nombre" value="<?php echo htmlspecialchars($usuario_edit['nombre'] ?? ''); ?>" required>
            </div>
            <div class="form-group">
                <label>Password <?php if($action !== 'edit'): ?>(required)<?php endif; ?></label>
                <div class="password-field">
                    <input type="password" name="password" id="password" <?php echo $action !== 'edit' ? 'required' : ''; ?>>
                    <button type="button" class="password-toggle" onclick="togglePassword()">👁</button>
                </div>
                <?php if($action === 'edit'): ?><small> (dejar en blanco para no cambiar)</small><?php endif; ?>
            </div>
            <div class="form-group">
                <label>Tipo de Usuario</label>
                <?php if($es_admin_global): ?>
                <select name="tipo_usuario" id="tipo_usuario" onchange="actualizarEstado()">
                    <option value="global" <?php echo (($usuario_edit['es_admin'] ?? 0) == 1 && ($usuario_edit['tipo_admin_estado'] ?? 0) == 0) ? 'selected' : ''; ?>>Admin Global</option>
                    <option value="estado" <?php echo (($usuario_edit['tipo_admin_estado'] ?? 0) == 1) ? 'selected' : ''; ?>>Admin de Estado</option>
                    <option value="general" <?php echo (($usuario_edit['es_admin'] ?? 0) == 0 && ($usuario_edit['tipo_admin_estado'] ?? 0) == 0) ? 'selected' : ''; ?>>Usuario General</option>
                </select>
                <?php elseif($es_admin_estado): ?>
                <select disabled>
                    <option>Usuario General</option>
                </select>
                <input type="hidden" name="tipo_usuario" value="general">
                <?php endif; ?>
            </div>
        </div>
        
        <?php if($es_admin_global): ?>
        <div class="form-grid">
            <div class="form-group">
                <label>Estado</label>
                <select name="estado_id" id="estado_select">
                    <option value="">-- Sin estado (Global) --</option>
                    <?php 
                    $estados_form = $db->query("SELECT * FROM estados ORDER BY nombre");
                    while($e = $estados_form->fetch_assoc()): 
                        $selected = ($usuario_edit['estado_id'] ?? '') == $e['id'] ? 'selected' : '';
                    ?>
                        <option value="<?php echo (int)$e['id']; ?>" <?php echo $selected; ?>><?php echo htmlspecialchars($e['nombre']); ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
        </div>
        <?php elseif($es_admin_estado): ?>
        <div class="form-grid">
            <div class="form-group">
                <label>Estado</label>
                <input type="hidden" name="estado_id" value="<?php echo (int)$estado_id; ?>">
                <select disabled>
                    <option><?php echo htmlspecialchars($nombre_estado_actual); ?></option>
                </select>
            </div>
        </div>
        <?php endif; ?>
        
        <div class="perm-section">
            <h4>Permisos por Modulo</h4>
            <div class="perm-section">
                <h4>Bases de Datos</h4>
                <div class="perm-row">
                    <label class="<?php 
                        $at = attrPermiso('bases_datos', 'cargar', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_bases_datos[]" value="cargar" <?php echo attrPermiso('bases_datos', 'cargar', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Cargar</label>
                    <label class="<?php 
                        $at = attrPermiso('bases_datos', 'visualizar', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_bases_datos[]" value="visualizar" <?php echo attrPermiso('bases_datos', 'visualizar', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Visualizador</label>
                    <label class="<?php 
                        $at = attrPermiso('bases_datos', 'historial', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_bases_datos[]" value="historial" <?php echo attrPermiso('bases_datos', 'historial', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Historial</label>
                </div>
            </div>
            
            <div class="perm-section">
                <h4>Concentrados</h4>
                <div class="perm-row">
                    <label class="<?php 
                        $at = attrPermiso('concentrados', 'constructor', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_concentrados[]" value="constructor" <?php echo attrPermiso('concentrados', 'constructor', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Constructor</label>
                    <label class="<?php 
                        $at = attrPermiso('concentrados', 'visualizador', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_concentrados[]" value="visualizador" <?php echo attrPermiso('concentrados', 'visualizador', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Visualizador</label>
                    <label class="<?php 
                        $at = attrPermiso('concentrados', 'generar', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_concentrados[]" value="generar" <?php echo attrPermiso('concentrados', 'generar', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Generar</label>
                </div>
            </div>
            
            <div class="perm-section">
                <h4>Indicadores</h4>
                <div class="perm-row">
                    <label class="<?php 
                        $at = attrPermiso('indicadores', 'dashboard', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_indicadores[]" value="dashboard" <?php echo attrPermiso('indicadores', 'dashboard', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Dashboard</label>
                    <label class="<?php 
                        $at = attrPermiso('indicadores', 'explorador', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_indicadores[]" value="explorador" <?php echo attrPermiso('indicadores', 'explorador', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Explorador</label>
                    <label class="<?php 
                        $at = attrPermiso('indicadores', 'indicadores_sep', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_indicadores[]" value="indicadores_sep" <?php echo attrPermiso('indicadores', 'indicadores_sep', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Indicadores SEP</label>
                    <label class="<?php 
                        $at = attrPermiso('indicadores', 'constructor_sep', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_indicadores[]" value="constructor_sep" <?php echo attrPermiso('indicadores', 'constructor_sep', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Constructor SEP</label>
                    <label class="<?php 
                        $at = attrPermiso('indicadores', 'reporte_municipal', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_indicadores[]" value="reporte_municipal" <?php echo attrPermiso('indicadores', 'reporte_municipal', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Reporte Municipal</label>
                    <label class="<?php 
                        $at = attrPermiso('indicadores', 'constructor', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_indicadores[]" value="constructor" <?php echo attrPermiso('indicadores', 'constructor', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Constructor (legacy)</label>
                    <label class="<?php 
                        $at = attrPermiso('indicadores', 'historial', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_indicadores[]" value="historial" <?php echo attrPermiso('indicadores', 'historial', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Historial</label>
                </div>
            </div>
            
            <div class="perm-section">
                <h4>Reportes</h4>
                <div class="perm-row">
                    <label class="<?php
                        $at = attrPermiso('reportes', 'resumen', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_reportes[]" value="resumen" <?php echo attrPermiso('reportes', 'resumen', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Resumen Estadístico</label>
                    <label class="<?php
                        $at = attrPermiso('reportes', 'tarjetas', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_reportes[]" value="tarjetas" <?php echo attrPermiso('reportes', 'tarjetas', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Tarjetas Informativas</label>
                </div>
            </div>
            </div>
            
            <div class="perm-section">
                <h4>Catalogos</h4>
                <div class="perm-row">
                    <label class="<?php 
                        $at = attrPermiso('catalogos', 'ciclos', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_catalogos[]" value="ciclos" <?php echo attrPermiso('catalogos', 'ciclos', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Ciclos</label>
                    <label class="<?php 
                        $at = attrPermiso('catalogos', 'periodos', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_catalogos[]" value="periodos" <?php echo attrPermiso('catalogos', 'periodos', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Periodos</label>
                    <label class="<?php 
                        $at = attrPermiso('catalogos', 'cuestionarios', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_catalogos[]" value="cuestionarios" <?php echo attrPermiso('catalogos', 'cuestionarios', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Cuestionarios</label>
                    <label class="<?php 
                        $at = attrPermiso('catalogos', 'estados', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_catalogos[]" value="estados" <?php echo attrPermiso('catalogos', 'estados', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Estados</label>
                    <label class="<?php 
                        $at = attrPermiso('catalogos', 'usuarios', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_catalogos[]" value="usuarios" <?php echo attrPermiso('catalogos', 'usuarios', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Usuarios</label>
                    <label class="<?php 
                        $at = attrPermiso('catalogos', 'noticias', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_catalogos[]" value="noticias" <?php echo attrPermiso('catalogos', 'noticias', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Noticias</label>
                    <label class="<?php 
                        $at = attrPermiso('catalogos', 'calendario', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo);
                        $clase_lbl = '';
                        if(strpos($at, 'perm-checked') !== false) $clase_lbl .= 'perm-checked ';
                        if(strpos($at, 'perm-disabled') !== false) $clase_lbl .= 'perm-disabled';
                        echo trim($clase_lbl);
                    ?>"><input type="checkbox" name="perm_catalogos[]" value="calendario" <?php echo attrPermiso('catalogos', 'calendario', $permisos_edit, $permisos_admin_actual, $es_admin_global, $es_admin_estado, $editando_si_mismo); ?>> Calendario</label>
                </div>
            </div>
        </div>
        
        <p>
            <button type="submit" class="btn btn-success"><?php echo $action === 'edit' ? 'Actualizar' : 'Guardar'; ?></button>
            <a href="usuarios.php" class="btn btn-secondary">Cancelar</a>
        </p>
    </form>
</div>
<?php endif; ?>

<div class="filters">
    <?php if(!$show_form): ?>
    <?php if($es_admin_global): ?>
    <a href="usuarios.php?new=1" class="btn btn-primary">+ Nuevo Usuario</a>
    <?php elseif($es_admin_estado): ?>
    <a href="usuarios.php?new=1" class="btn btn-primary">+ Nuevo Usuario General</a>
    <?php endif; ?>
    <?php if($es_admin_global): ?>
    <label>Filtrar:</label>
    <select onchange="location.href='usuarios.php?filtro_estado=' + this.value">
        <option value="">Todos</option>
        <option value="global" <?php echo $filtro_estado === 'global' ? 'selected' : ''; ?>>Admin Global</option>
        <?php 
        $estados_filtro = $db->query("SELECT * FROM estados ORDER BY nombre");
        while($e = $estados_filtro->fetch_assoc()): ?>
            <option value="<?php echo (int)$e['id']; ?>" <?php echo $filtro_estado == $e['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($e['nombre']); ?></option>
        <?php endwhile; ?>
    </select>
    <?php endif; ?>
    <?php endif; ?>
</div>

<div class="card">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Usuario</th>
                <th>Nombre</th>
                <th>Tipo</th>
                <th>Estado</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php while($u = $usuarios->fetch_assoc()): 
                $tipo_label = '';
                $tipo_class = '';
                if($u['es_admin'] == 1 && $u['tipo_admin_estado'] == 0) {
                    $tipo_label = 'Admin Global';
                    $tipo_class = 'tag-global';
                } elseif($u['tipo_admin_estado'] == 1) {
                    $tipo_label = 'Admin Estado';
                    $tipo_class = 'tag-estado';
                } else {
                    $tipo_label = 'Usuario General';
                    $tipo_class = 'tag-general';
                }
            ?>
            <tr>
                <td><?php echo (int)$u['id']; ?></td>
                <td><strong><?php echo htmlspecialchars($u['usuario']); ?></strong></td>
                <td><?php echo htmlspecialchars($u['nombre']); ?></td>
                <td><span class="tag <?php echo $tipo_class; ?>"><?php echo $tipo_label; ?></span></td>
                <td><?php echo htmlspecialchars($u['estado_nombre'] ?: ''); if(empty($u['estado_nombre'])) echo '<em>Global</em>'; ?></td>
                <td>
                    <a href="usuarios.php?action=edit&id=<?php echo (int)$u['id']; ?>">Editar</a>
                    <?php if($u['id'] != 1 && !($es_admin_estado && $u['tipo_admin_estado'] == 1) && $u['id'] != $usuario_id): ?>
                    | <a href="javascript:void(0)" onclick="openDeleteModal(<?php echo (int)$u['id']; ?>, '<?php echo htmlspecialchars($u['usuario'], ENT_QUOTES); ?>')" class="btn-delete-small">X</a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>

<div id="deleteModal" class="modal-overlay">
    <div class="delete-modal">
        <div class="modal-icon">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
            </svg>
        </div>
        <h3>Eliminar usuario</h3>
        <p>¿Estás seguro de que deseas eliminar al usuario <strong id="deleteUserName"></strong>?</p>
        <div class="warning-box">
            <p>Esta acción no se puede deshacer.</p>
        </div>
        <div class="modal-actions">
            <button class="btn-cancel" onclick="closeDeleteModal()">Cancelar</button>
            <a id="deleteConfirmBtn" href="" class="btn-delete">Eliminar usuario</a>
        </div>
    </div>
</div>

<script>
function togglePassword() {
    var pwd = document.getElementById('password');
    if (pwd.type === 'password') {
        pwd.type = 'text';
    } else {
        pwd.type = 'password';
    }
}

function actualizarEstado() {
    var tipo = document.getElementById('tipo_usuario');
    var estadoSelect = document.getElementById('estado_select');
    if(tipo && estadoSelect && tipo.value === 'global') {
        estadoSelect.value = '';
    }
}

function openDeleteModal(userId, userName) {
    document.getElementById('deleteUserName').textContent = userName;
    document.getElementById('deleteConfirmBtn').href = 'usuarios.php?action=delete&id=' + userId;
    document.getElementById('deleteModal').style.display = 'flex';
}

function closeDeleteModal() {
    document.getElementById('deleteModal').style.display = 'none';
}
</script>

</body>
</html>
