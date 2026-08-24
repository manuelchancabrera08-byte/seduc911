<?php
include(__DIR__ . "/../includes/auth.php");

if (empty($_SESSION['es_admin'])) {
    exit("Acceso restringido a administradores.");
}

$db = $db;
$busqueda = $_GET['q'] ?? '';
$resultados = [];

if ($busqueda !== '') {
    $busqueda_esc = $db->real_escape_string($busqueda);
    $sql = "SELECT id, nombre FROM atributos WHERE nombre LIKE '%$busqueda_esc%' ORDER BY nombre";
    $res = $db->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $resultados[] = $row;
        }
    }
}

$sugerencias = ['matricula', 'alumno', 'docente', 'maestro', 'grupo', 'aula', 'egres', 'aprob', 'reprob', 'exist', 'nuevo', 'municipio'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Diagnóstico de Atributos - Sistema 911</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f6f9; color: #333; min-height: 100vh; padding: 40px; }
.container { max-width: 900px; margin: 0 auto; background: white; padding: 30px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
h1 { color: #611232; font-size: 1.3rem; margin-bottom: 20px; }
h2 { font-size: 1rem; color: #555; margin: 20px 0 10px; }
.search-box { display: flex; gap: 10px; margin-bottom: 20px; }
.search-box input { flex: 1; padding: 10px 14px; border: 1px solid #ddd; border-radius: 6px; font-size: 0.9rem; }
.search-box input:focus { outline: none; border-color: #611232; }
.btn { padding: 10px 20px; background: #611132; color: white; border: none; border-radius: 6px; font-size: 0.85rem; cursor: pointer; }
.btn:hover { background: #4a0f26; }
.sugerencias { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 20px; }
.sugerencias a { display: inline-block; padding: 6px 14px; background: #f0f0f0; color: #333; text-decoration: none; border-radius: 20px; font-size: 0.8rem; transition: all 0.2s; }
.sugerencias a:hover { background: #611132; color: white; }
.result-count { font-size: 0.8rem; color: #888; margin-bottom: 10px; }
table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
th { background: #611132; color: white; padding: 10px 14px; text-align: left; font-weight: 600; text-transform: uppercase; font-size: 0.7rem; }
td { padding: 10px 14px; border-bottom: 1px solid #eee; }
tr:hover td { background: #fafafa; }
tr:nth-child(even) td { background: #f8f9fa; }
tr:nth-child(even):hover td { background: #f0f0f0; }
.id-col { color: #888; font-family: monospace; width: 60px; }
.no-results { padding: 40px; text-align: center; color: #888; }
.back-link { display: inline-block; margin-top: 20px; color: #611132; text-decoration: none; font-size: 0.85rem; }
.back-link:hover { text-decoration: underline; }
</style>
</head>
<body>
<div class="container">
    <h1>Diagnóstico de Atributos 911</h1>
    
    <form method="get" class="search-box">
        <input type="text" name="q" value="<?php echo htmlspecialchars($busqueda); ?>" placeholder="Buscar atributo (ej: matricula, docente, grupo...)">
        <button type="submit" class="btn">Buscar</button>
    </form>
    
    <h2>Buscar rápido:</h2>
    <div class="sugerencias">
        <?php foreach ($sugerencias as $s): ?>
        <a href="?q=<?php echo urlencode($s); ?>"><?php echo htmlspecialchars($s); ?></a>
        <?php endforeach; ?>
    </div>
    
    <?php if ($busqueda !== ''): ?>
        <p class="result-count"><?php echo count($resultados); ?> resultado(s) para "<?php echo htmlspecialchars($busqueda); ?>"</p>
        
        <?php if (empty($resultados)): ?>
        <div class="no-results">
            No se encontraron atributos con esa palabra clave.
        </div>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th class="id-col">ID</th>
                    <th>Nombre del Atributo</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($resultados as $row): ?>
                <tr>
                    <td class="id-col"><?php echo $row['id']; ?></td>
                    <td><?php echo htmlspecialchars($row['nombre']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    <?php endif; ?>
    
    <a href="reporte_municipal.php" class="back-link">← Volver al Reporte Municipal</a>
</div>
</body>
</html>