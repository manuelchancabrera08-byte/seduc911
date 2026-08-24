<?php
include(__DIR__ . "/../includes/auth.php");
?>
<!DOCTYPE html>
<html>
<head>
<title>Catálogos - Sistema Estadístico 911</title>
<link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/estilos.css">
</head>
<body>

<?php include(__DIR__ . "/../includes/header.php"); ?>

<div class="hero">
    <div class="hero-inner">
        <h1>Catálogos del Sistema</h1>
        <p>Administrar cuestionarios, periodos y ciclos escolares</p>
    </div>
</div>

<div class="page-content">

<div class="stats" style="grid-template-columns: repeat(3, 1fr);">
    <?php
    $cuenta_cue = $db->query("SELECT COUNT(*) as c FROM cuestionarios")->fetch_assoc()['c'];
    $cuenta_per = $db->query("SELECT COUNT(*) as c FROM periodos")->fetch_assoc()['c'];
    $cuenta_cic = $db->query("SELECT COUNT(*) as c FROM ciclos")->fetch_assoc()['c'];
    ?>
    <div class="stat">
        <h3>Cuestionarios</h3>
        <p><?php echo $cuenta_cue; ?></p>
    </div>
    <div class="stat">
        <h3>Periodos</h3>
        <p><?php echo $cuenta_per; ?></p>
    </div>
    <div class="stat">
        <h3>Ciclos</h3>
        <p><?php echo $cuenta_cic; ?></p>
    </div>
</div>

<div class="dashboard-grid" style="grid-template-columns: repeat(3, 1fr);">

<div class="card" style="text-align:center;">
    <div style="font-size:48px; margin-bottom:15px;">📋</div>
    <h3 style="color:#611232;">Cuestionarios</h3>
    <p class="pendiente">Tipos de formatos disponibles</p>
    <a href="cuestionarios.php" class="btn" style="margin-top:15px; width:100%;">Administrar</a>
</div>

<div class="card" style="text-align:center;">
    <div style="font-size:48px; margin-bottom:15px;">📅</div>
    <h3 style="color:#611232;">Periodos</h3>
    <p class="pendiente">Etapas de captura</p>
    <a href="periodos.php" class="btn" style="margin-top:15px; width:100%;">Administrar</a>
</div>

<div class="card" style="text-align:center;">
    <div style="font-size:48px; margin-bottom:15px;">🎓</div>
    <h3 style="color:#611232;">Ciclos Escolares</h3>
    <p class="pendiente">Ciclos disponibles</p>
    <a href="ciclos.php" class="btn" style="margin-top:15px; width:100%;">Administrar</a>
</div>

</div>

</div>

</body>
</html>
