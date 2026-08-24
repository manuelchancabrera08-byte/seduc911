<?php
include(__DIR__ . "/includes/conexion.php");

$carga_id = isset($argv[1]) ? (int)$argv[1] : 0;

if($carga_id == 0) {
    echo "Uso: php regenerar_vista.php [carga_id]\n";
    exit;
}

echo "Regenerando cache para carga_id=$carga_id...\n";

$db->query("DELETE FROM vista_horizontal WHERE carga_id = $carga_id");

$cuest_q = $db->query("SELECT cuestionario_id FROM cargas WHERE id = $carga_id LIMIT 1");
$cuest_id = ($cuest_q && $cuest_q->num_rows > 0) ? (int)$cuest_q->fetch_assoc()['cuestionario_id'] : 0;
$cv_cct_nombre = ((int)$cuest_id === 50) ? 'CV_CCT_SIC' : 'CV_CCT';

$cv_cct_attr_id = 0;
$q = $db->query("
    SELECT a.id FROM atributos a
    JOIN valores v ON v.atributo_id = a.id
    JOIN entidades e ON v.entidad_id = e.id
    WHERE e.carga_id = $carga_id
      AND REPLACE(a.nombre, CHAR(239, 187, 191), '') = '$cv_cct_nombre'
    LIMIT 1
");
if($q && $q->num_rows > 0) $cv_cct_attr_id = $q->fetch_assoc()['id'];

echo "CV_CCT atributo_id: $cv_cct_attr_id\n";

set_time_limit(600);
ini_set('memory_limit', '1024M');

$sql = "
INSERT INTO vista_horizontal (carga_id, entidad_id, num_registro, cv_cct, datos)
SELECT
    e.carga_id,
    e.id AS entidad_id,
    ROW_NUMBER() OVER (ORDER BY e.id) AS num_registro,
    COALESCE(MAX(CASE WHEN v.atributo_id = $cv_cct_attr_id THEN v.valor END), '') AS cv_cct,
    CONCAT(
        '{',
        GROUP_CONCAT(
            DISTINCT CONCAT('\"', REPLACE(REPLACE(a.nombre, '\\\\', '\\\\\\\\'), '\"', '\\\\\"'), '\":\"', REPLACE(REPLACE(v.valor, '\\\\', '\\\\\\\\'), '\"', '\\\\\"'), '\"')
            ORDER BY a.id
            SEPARATOR ','
        ),
        '}'
    ) AS datos
FROM entidades e
LEFT JOIN valores v ON v.entidad_id = e.id
LEFT JOIN atributos a ON v.atributo_id = a.id
    AND REPLACE(a.nombre, CHAR(239, 187, 191), '') <> '$cv_cct_nombre'
WHERE e.carga_id = $carga_id
GROUP BY e.id, e.carga_id
ORDER BY e.id
";

echo "Ejecutando INSERT...\n";
if($db->query($sql)) {
    $cnt = $db->query("SELECT COUNT(*) c FROM vista_horizontal WHERE carga_id = $carga_id")->fetch_assoc();
    echo "\n✅ Done! Filas insertadas: " . $cnt['c'] . "\n";
} else {
    echo "\n❌ Error: " . $db->error . "\n";
}
?>
