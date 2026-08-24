<?php
if(defined('AUTH_INCLUDED')) return;
define('AUTH_INCLUDED', true);

include(__DIR__ . "/conexion.php");

if(!isset($_SESSION)) {
    session_start();
}

$parts = explode("/", dirname($_SERVER['SCRIPT_NAME']));
$base_url = "/" . ($parts[1] ?? "") . "/";

$es_public_menu_proxy = defined('PUBLIC_MENU_PROXY');

if(!$es_public_menu_proxy && !isset($_SESSION['usuario_id'])){
    header("Location: " . $base_url . "login.php");
    exit;
}

if($es_public_menu_proxy && !isset($_SESSION['public_menu_admin_id'])) {
    $stmt_admin = $db->prepare("SELECT id, nombre FROM usuarios WHERE es_admin = 1 AND estado_id IS NULL ORDER BY id ASC LIMIT 1");
    $stmt_admin->execute();
    $result_admin = $stmt_admin->get_result();
    if($row_admin = $result_admin->fetch_assoc()) {
        $_SESSION['public_menu_admin_id'] = $row_admin['id'];
        $_SESSION['public_menu_admin_nombre'] = $row_admin['nombre'];
    } else {
        $_SESSION['public_menu_admin_id'] = 0;
        $_SESSION['public_menu_admin_nombre'] = 'Público';
    }
    $stmt_admin->close();
}

$usuario_id = $es_public_menu_proxy ? ($_SESSION['public_menu_admin_id'] ?? 0) : ($_SESSION['usuario_id'] ?? 0);
$nombre_usuario = $es_public_menu_proxy ? ($_SESSION['public_menu_admin_nombre'] ?? 'Público') : ($_SESSION['nombre'] ?? 'Público');
$nombre_estado = 'Estatal';

$stmt_user = $db->prepare("SELECT estado_id, es_admin, permisos FROM usuarios WHERE id = ?");
$stmt_user->bind_param("i", $usuario_id);
$stmt_user->execute();
$result_user = $stmt_user->get_result();
if($row_user = $result_user->fetch_assoc()) {
    $estado_id = $row_user['estado_id'];
    $es_admin = $row_user['es_admin'];
    $permisos = json_decode($row_user['permisos'] ?? '{}', true);
} else {
    $estado_id = null;
    $es_admin = 0;
    $permisos = [];
}
$stmt_user->close();

$es_admin_global = ($es_admin == 1 && is_null($estado_id));

function tienePermiso($modulo, $submenu = null) {
    global $es_admin, $es_admin_global, $permisos;

    if($es_admin_global) return true;

    if(!isset($permisos[$modulo])) return false;

    if($submenu === null) {
        if(is_array($permisos[$modulo])) {
            return count($permisos[$modulo]) > 0;
        }
        return $permisos[$modulo] === true;
    }

    if(is_array($permisos[$modulo])) {
        return in_array($submenu, $permisos[$modulo]);
    }

    return $permisos[$modulo] === true;
}
?>
