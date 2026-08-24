<?php
$in_iframe = isset($_GET['iframe']) || (isset($_GET['from_main']));
if(!defined('IN_MAIN_IFRAME')) {
    define('IN_MAIN_IFRAME', $in_iframe);
}
?>
<?php if(!$in_iframe && !defined('IN_MAIN_IFRAME')): ?>
<div class="header-institucional">

<div class="header-contenido">

<div class="logo-sistema">
    Sistema Estadístico 911
</div>

<nav class="menu-sistema">

<a href="<?php echo $base_url; ?>main.php?m=inicio">
    <svg width="16" height="16" viewBox="0 0 24 24">
        <path d="M12 3l9 8h-3v9h-5v-6H11v6H6v-9H3z"/>
    </svg>
    <span>Inicio</span>
</a>

<a href="<?php echo $base_url; ?>main.php?m=bases_datos&s=cargar">
    <svg width="16" height="16" viewBox="0 0 24 24">
        <path d="M5 20h14v-2H5m14-9h-4V3H9v6H5l7 7 7-7z"/>
    </svg>
    <span>Cargar</span>
</a>

<a href="<?php echo $base_url; ?>main.php?m=bases_datos&s=visualizar">
    <svg width="16" height="16" viewBox="0 0 24 24">
        <path d="M3 3h18v2H3m2 4h14v12H5z"/>
    </svg>
    <span>Visualizar</span>
</a>

<a href="<?php echo $base_url; ?>main.php?m=concentrados">
    <svg width="16" height="16" viewBox="0 0 24 24">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6z"/>
        <path d="M14 2v6h6"/>
    </svg>
    <span>Concentrados</span>
</a>

<a href="<?php echo $base_url; ?>main.php?m=bases_datos&s=historial">
    <svg width="16" height="16" viewBox="0 0 24 24">
        <path d="M13 3a9 9 0 1 0 8.94 10h-2.02A7 7 0 1 1 13 5z"/>
        <path d="M12 7v5l3 3"/>
    </svg>
    <span>Historial</span>
</a>

<a href="<?php echo $base_url; ?>main.php?m=catalogos">
    <svg width="16" height="16" viewBox="0 0 24 24">
        <path d="M4 6h16v2H4zm0 5h16v2H4zm0 5h16v2H4z"/>
    </svg>
    <span>Catálogos</span>
</a>

</nav>

<div class="usuario-menu">
    <span><?php echo htmlspecialchars($nombre_usuario); ?></span>
    <a href="<?php echo $base_url; ?>logout.php" title="Cerrar sesión">
        <svg width="18" height="18" viewBox="0 0 24 24">
            <path d="M17 7l-1.41 1.41L18.17 11H8v2h10.17l-2.58 2.58L17 17l5-5zM4 5h8V3H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h8v-2H4V5z"/>
        </svg>
    </a>
</div>

</div>

</div>
<?php endif; ?>

<style>
body.iframe-mode { 
    margin: 0 !important; 
    padding: 0 !important;
}
body.iframe-mode .header-institucional { 
    display: none !important; 
}
body.iframe-mode .hero { 
    padding: 30px 20px !important; 
    border-radius: 0 !important;
    margin: 0 !important;
}
body.iframe-mode .page-content { 
    margin: 0 auto !important; 
    padding: 20px !important;
}

.hero{
    background:linear-gradient(180deg,#611232 0%, #8f1f2c 100%);
    color:white;
    padding:60px 20px;
    text-align:center;
}
.hero-inner h1{
    font-size:34px;
    font-weight:700;
    margin-bottom:10px;
}
.hero-inner p{
    opacity:.9;
    font-size:16px;
}
.page-content{
    max-width:1200px;
    margin:-40px auto 40px;
    padding:0 30px;
    position:relative;
    z-index:10;
}
</style>

<script>
if(window.self !== window.top) {
    document.body.classList.add('iframe-mode');
}
</script>
