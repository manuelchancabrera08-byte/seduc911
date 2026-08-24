<?php
session_start();
include(__DIR__ . "/includes/conexion.php");

$error = "";

if($_SERVER["REQUEST_METHOD"] == "POST") {
    $usuario = trim($_POST['usuario'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if(empty($usuario) || empty($password)) {
        $error = "Usuario y contraseña son requeridos";
    } else {
        $stmt = $db->prepare("SELECT id, nombre, usuario, password, estado_id, es_admin, permisos FROM usuarios WHERE usuario = ?");
        $stmt->bind_param("s", $usuario);
        $stmt->execute();
        $resultado = $stmt->get_result();
        
        if($resultado->num_rows == 1) {
            $row = $resultado->fetch_assoc();
            if(md5($password) === $row['password']) {
                $_SESSION['usuario_id'] = $row['id'];
                $_SESSION['nombre'] = $row['nombre'];
                $_SESSION['estado_id'] = $row['estado_id'];
                $_SESSION['es_admin'] = $row['es_admin'];
                $_SESSION['permisos'] = json_decode($row['permisos'] ?? '{}', true);
                
                if($row['estado_id']) {
                    $stmt2 = $db->prepare("SELECT nombre FROM estados WHERE id = ?");
                    $stmt2->bind_param("i", $row['estado_id']);
                    $stmt2->execute();
                    $est = $stmt2->get_result()->fetch_assoc();
                    $_SESSION['nombre_estado'] = $est['nombre'] ?? 'Estado';
                    $stmt2->close();
                } else {
                    $_SESSION['nombre_estado'] = 'Admin Global';
                }
                
                $stmt->close();
                header("Location: main.php");
                exit;
            }
        }
        $stmt->close();
        $error = "Usuario o contraseña incorrectos";
    }
}

$anio = date("Y");
$mes = date("n");
$inicio = ($mes >= 8) ? $anio : $anio - 1;
$fin = $inicio + 1;
$ciclo_actual = "$inicio - $fin";
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<link rel="icon" type="image/png" href="favicon.png">
<title>Sistema Estadístico 911</title>
<style>
body {
    margin: 0;
    font-family: "Segoe UI", Arial, sans-serif;
    background: linear-gradient(135deg, #4b0d26 0%, #611232 40%, #7a163e 100%);
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    padding: 20px;
}

.header {
    color: white;
    text-align: center;
    margin-bottom: 40px;
}

.header h1 {
    margin: 0;
    font-size: 42px;
    font-weight: 700;
    letter-spacing: 1px;
}

.header .logo-login {
    width: 110px;
    height: auto;
    margin-bottom: 14px;
    filter: drop-shadow(0 2px 6px rgba(0,0,0,0.25));
}

.header p {
    margin-top: 10px;
    font-size: 18px;
    opacity: 0.95;
}

/* Botones iniciales de seleccion de modo */
.initial-buttons {
    display: flex;
    flex-direction: column;
    gap: 14px;
    width: 380px;
    margin-bottom: 30px;
}

.initial-buttons .mode-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    padding: 20px 24px;
    background: white;
    color: #611232;
    border: 2px solid #611232;
    border-radius: 10px;
    font-size: 17px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    transition: all 0.2s;
    box-shadow: 0 6px 18px rgba(0,0,0,0.18);
}

.initial-buttons .mode-btn:hover {
    background: #611232;
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 10px 24px rgba(0,0,0,0.25);
}

.initial-buttons .mode-btn .ico {
    font-size: 22px;
    line-height: 1;
}

/* Formulario de login (oculto por defecto) */
.login-form {
    display: none;
    background: white;
    padding: 45px;
    border-radius: 14px;
    box-shadow: 0 30px 60px rgba(0,0,0,0.35);
    width: 380px;
}

.login-form.visible {
    display: block;
    animation: fadeIn 0.3s ease;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(-10px); }
    to { opacity: 1; transform: translateY(0); }
}

.login-form h2 {
    text-align: center;
    color: #611232;
    margin-bottom: 30px;
    font-size: 22px;
}

.login-form .back-btn {
    background: none;
    border: none;
    color: #611232;
    font-size: 13px;
    cursor: pointer;
    padding: 0;
    margin-bottom: 12px;
    display: inline-block;
}

.login-form .back-btn:hover {
    text-decoration: underline;
}

input {
    width: 100%;
    padding: 13px;
    margin-top: 10px;
    margin-bottom: 20px;
    border: 1px solid #ddd;
    border-radius: 6px;
    font-size: 15px;
    box-sizing: border-box;
    transition: border-color 0.2s, box-shadow 0.2s;
}

input:focus {
    outline: none;
    border-color: #611232;
    box-shadow: 0 0 0 2px rgba(97, 18, 50, 0.15);
}

button {
    width: 100%;
    padding: 13px;
    background: #611232;
    color: white;
    border: none;
    border-radius: 6px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
}

button:hover {
    background: #4b0d26;
    transform: scale(1.02);
}

.error {
    color: #dc3545;
    text-align: center;
    margin-bottom: 15px;
    font-size: 14px;
}

.footer {
    margin-top: 30px;
    font-size: 13px;
    color: white;
    opacity: 0.85;
}
</style>
</head>
<body>

<div class="header">
    <h1><img src="assets/img/logo.svg" alt="Logo 911" class="logo-login"><br>Sistema Estadístico 911</h1>
    <p>Secretaría de Educación • Ciclo Escolar <?php echo $ciclo_actual; ?></p>
</div>

<div class="initial-buttons" id="initialButtons">
    <a href="https://planeacionseduc.com/f911/menu/menu.php" class="mode-btn">
        <span class="ico">🌐</span> Consulta pública
    </a>
    <button type="button" class="mode-btn" onclick="mostrarLoginInstitucional()">
        <span class="ico">🔐</span> Acceso Institucional
    </button>
</div>

<div class="login-form" id="loginForm">
    <button type="button" class="back-btn" onclick="volverBotonesIniciales()">← Volver</button>
    <h2>Acceso al sistema</h2>

    <?php if($error != ""): ?>
    <div class="error"><?php echo $error ?></div>
    <?php endif; ?>

    <form method="POST">
        <input type="text" name="usuario" placeholder="Usuario" required>
        <input type="password" name="password" placeholder="Contraseña" required>
        <button type="submit">Ingresar</button>
    </form>
</div>

<div class="footer">
    Gobierno del Estado • Sistema Institucional
</div>

<script>
function mostrarLoginInstitucional() {
    document.getElementById('initialButtons').style.display = 'none';
    document.getElementById('loginForm').classList.add('visible');
}
function volverBotonesIniciales() {
    document.getElementById('initialButtons').style.display = 'flex';
    document.getElementById('loginForm').classList.remove('visible');
}
</script>

</body>
</html>
