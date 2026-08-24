<?php
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');

while(ob_get_level()) ob_end_clean();

try {
    include(__DIR__ . "/../includes/auth.php");
    include(__DIR__ . "/../includes/cache_helper.php");

    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

    if($id == 0) {
        echo json_encode(['success' => false, 'message' => 'ID inválido']);
        exit;
    }

    $start = microtime(true);

    $t1 = microtime(true);
    $db->query("DELETE FROM vista_horizontal WHERE carga_id = $id");
    $t2 = microtime(true);

    $db->query("DELETE v FROM valores v JOIN entidades e ON v.entidad_id = e.id WHERE e.carga_id = $id");
    $t3 = microtime(true);

    $db->query("DELETE FROM entidades WHERE carga_id = $id");
    $t4 = microtime(true);

    $db->query("DELETE FROM cargas WHERE id = $id");
    $t5 = microtime(true);

    invalidateOptionsCache();

    $total = round(microtime(true) - $start, 2);

    echo json_encode([
        'success' => true, 
        'message' => 'Carga eliminada',
        'time' => $total,
        'steps' => [
            'vista_horizontal' => round($t2 - $t1, 2),
            'valores' => round($t3 - $t2, 2),
            'entidades' => round($t4 - $t3, 2),
            'cargas' => round($t5 - $t4, 2)
        ]
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>
