<?php
$db_config = [
    'host'     => '127.0.0.1',
    'user'     => 'root',
    'password' => '',
    'database' => 'estadistica_911',
    'port'     => 3307
];

$db = new mysqli($db_config['host'], $db_config['user'], $db_config['password'], $db_config['database'], $db_config['port']);
if ($db->connect_error) {
    die("Error de conexión: " . $db->connect_error);
}
$db->set_charset("utf8mb4");

echo "Conectado a MySQL. Verificando estructura...\n\n";

$tables = [
    'usuarios' => "CREATE TABLE IF NOT EXISTS usuarios (
        id INT AUTO_INCREMENT PRIMARY KEY,
        usuario VARCHAR(50) NOT NULL UNIQUE,
        password VARCHAR(32) NOT NULL,
        nombre VARCHAR(100) NOT NULL,
        estado_id INT DEFAULT NULL,
        es_admin TINYINT(1) DEFAULT 0,
        tipo_admin_estado TINYINT(1) DEFAULT 0,
        permisos TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (estado_id) REFERENCES estados(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    
    'ciclos' => "CREATE TABLE IF NOT EXISTS ciclos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(50) NOT NULL,
        posicion INT NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    
    'estados' => "CREATE TABLE IF NOT EXISTS estados (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(100) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    
    'cuestionarios' => "CREATE TABLE IF NOT EXISTS cuestionarios (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(100) NOT NULL,
        estado_id INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (estado_id) REFERENCES estados(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    
    'periodos' => "CREATE TABLE IF NOT EXISTS periodos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(100) NOT NULL,
        estado_id INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (estado_id) REFERENCES estados(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    
    'atributos' => "CREATE TABLE IF NOT EXISTS atributos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(100) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    
    'entidades' => "CREATE TABLE IF NOT EXISTS entidades (
        id INT AUTO_INCREMENT PRIMARY KEY,
        estado_id INT NOT NULL,
        cuestionario_id INT NOT NULL,
        periodo_id INT NOT NULL,
        ciclo_id INT NOT NULL,
        carga_id BIGINT DEFAULT NULL,
        fecha_carga TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (estado_id) REFERENCES estados(id),
        FOREIGN KEY (cuestionario_id) REFERENCES cuestionarios(id),
        FOREIGN KEY (periodo_id) REFERENCES periodos(id),
        FOREIGN KEY (ciclo_id) REFERENCES ciclos(id),
        INDEX idx_carga (carga_id),
        INDEX idx_filtros (estado_id, cuestionario_id, periodo_id, ciclo_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    
    'valores' => "CREATE TABLE IF NOT EXISTS valores (
        entidad_id INT NOT NULL,
        atributo_id INT NOT NULL,
        valor TEXT,
        PRIMARY KEY (entidad_id, atributo_id),
        FOREIGN KEY (entidad_id) REFERENCES entidades(id) ON DELETE CASCADE,
        FOREIGN KEY (atributo_id) REFERENCES atributos(id) ON DELETE CASCADE,
        INDEX idx_entidad (entidad_id),
        INDEX idx_atributo (atributo_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    
    'cargas' => "CREATE TABLE IF NOT EXISTS cargas (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        ciclo_id INT NOT NULL,
        cuestionario_id INT NOT NULL,
        periodo_id INT NOT NULL,
        estado_id INT NOT NULL,
        archivo VARCHAR(255),
        registros INT DEFAULT 0,
        usuario VARCHAR(50),
        estado VARCHAR(20) DEFAULT 'completado',
        fecha_inicio TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        fecha_fin TIMESTAMP NULL,
        FOREIGN KEY (ciclo_id) REFERENCES ciclos(id),
        FOREIGN KEY (cuestionario_id) REFERENCES cuestionarios(id),
        FOREIGN KEY (periodo_id) REFERENCES periodos(id),
        FOREIGN KEY (estado_id) REFERENCES estados(id),
        INDEX idx_ciclo (ciclo_id),
        INDEX idx_estado (estado_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    
    'vista_horizontal' => "CREATE TABLE IF NOT EXISTS vista_horizontal (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        carga_id BIGINT NOT NULL,
        entidad_id INT NOT NULL,
        num_registro INT DEFAULT 1,
        cv_cct VARCHAR(50) DEFAULT '',
        datos JSON,
        INDEX idx_carga (carga_id),
        INDEX idx_cct (cv_cct)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    
    'reportes' => "CREATE TABLE IF NOT EXISTS reportes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(100) NOT NULL,
        estado_id INT DEFAULT NULL,
        usuario_id INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (estado_id) REFERENCES estados(id) ON DELETE SET NULL,
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    
    'reporte_columnas' => "CREATE TABLE IF NOT EXISTS reporte_columnas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        reporte_id INT NOT NULL,
        nombre_columna VARCHAR(100) NOT NULL,
        orden INT DEFAULT 0,
        FOREIGN KEY (reporte_id) REFERENCES reportes(id) ON DELETE CASCADE,
        INDEX idx_reporte (reporte_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    
    'reporte_bloques' => "CREATE TABLE IF NOT EXISTS reporte_bloques (
        id INT AUTO_INCREMENT PRIMARY KEY,
        reporte_id INT NOT NULL,
        cuestionario_id INT NOT NULL,
        alias_bloque VARCHAR(100) DEFAULT NULL,
        orden INT DEFAULT 0,
        FOREIGN KEY (reporte_id) REFERENCES reportes(id) ON DELETE CASCADE,
        FOREIGN KEY (cuestionario_id) REFERENCES cuestionarios(id),
        INDEX idx_reporte (reporte_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    
    'reporte_celdas' => "CREATE TABLE IF NOT EXISTS reporte_celdas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        columna_id INT NOT NULL,
        bloque_id INT NOT NULL,
        tipo_configuracion VARCHAR(20) DEFAULT 'VACIA',
        atributo_principal_id INT DEFAULT NULL,
        condicion_operador VARCHAR(30) DEFAULT NULL,
        condicion_valor VARCHAR(255) DEFAULT NULL,
        resultado_verdadero VARCHAR(255) DEFAULT NULL,
        resultado_falso VARCHAR(255) DEFAULT NULL,
        cruce_enumerar_attr_id INT DEFAULT NULL,
        cruce_cuestionario_dest_id INT DEFAULT NULL,
        cruce_origen_attr_id INT DEFAULT NULL,
        cruce_dest_attr_id INT DEFAULT NULL,
        cruce_devolver_attr_id INT DEFAULT NULL,
        FOREIGN KEY (columna_id) REFERENCES reporte_columnas(id) ON DELETE CASCADE,
        FOREIGN KEY (bloque_id) REFERENCES reporte_bloques(id) ON DELETE CASCADE,
        FOREIGN KEY (atributo_principal_id) REFERENCES atributos(id),
        INDEX idx_columna (columna_id),
        INDEX idx_bloque (bloque_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    
    'reporte_celda_formulas' => "CREATE TABLE IF NOT EXISTS reporte_celda_formulas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        celda_id INT NOT NULL,
        atributo_id INT NOT NULL,
        operador VARCHAR(10) DEFAULT '+',
        orden INT DEFAULT 0,
        FOREIGN KEY (celda_id) REFERENCES reporte_celdas(id) ON DELETE CASCADE,
        FOREIGN KEY (atributo_id) REFERENCES atributos(id),
        INDEX idx_celda (celda_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
];

foreach ($tables as $name => $sql) {
    if ($db->query($sql)) {
        echo "✓ Tabla '$name' creada/verificada\n";
    } else {
        echo "✗ Error en '$name': " . $db->error . "\n";
    }
}

echo "\nInsertando datos iniciales...\n";

$db->query("INSERT IGNORE INTO ciclos (nombre, posicion) VALUES 
    ('2018-2019', 2018), ('2019-2020', 2019), ('2020-2021', 2020),
    ('2021-2022', 2021), ('2022-2023', 2022), ('2023-2024', 2023),
    ('2024-2025', 2024), ('2025-2026', 2025), ('2026-2027', 2026)");

$db->query("INSERT IGNORE INTO periodos (nombre) VALUES 
    ('Inicio de Ciclo'), ('15 de Enero'), ('Cierre de Ciclo')");

$db->query("INSERT IGNORE INTO cuestionarios (nombre) VALUES 
    ('911.1 - Inicio de Ciclo'), ('911.2 - 15 de Enero'), ('911.3 - Cierre de Ciclo')");

$password = md5('admin123');
$db->query("INSERT IGNORE INTO usuarios (usuario, password, nombre, es_admin, permisos) VALUES 
    ('admin', '$password', 'Administrador', 1, '{}')");

echo "✓ Datos iniciales insertados\n";

echo "\nVerificando tablas...\n";
$result = $db->query("SHOW TABLES");
while ($row = $result->fetch_array()) {
    echo "  - " . $row[0] . "\n";
}

echo "\n✓ Configuración completada!\n";
echo "Usuario: admin\nContraseña: admin123\n";
?>