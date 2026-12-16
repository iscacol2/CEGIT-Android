CREATE DATABASE IF NOT EXISTS cegit_futurista CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cegit_futurista;

CREATE TABLE IF NOT EXISTS configuracion_sistema (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre_entidad VARCHAR(150) NOT NULL DEFAULT 'Finanzas Personales',
    subtitulo VARCHAR(150) NOT NULL DEFAULT 'Cegit Ultra Futurista',
    ubicacion VARCHAR(180) NOT NULL DEFAULT 'Panel Personal Offline',
    moneda_simbolo VARCHAR(10) NOT NULL DEFAULT '$',
    simbolo_secundario VARCHAR(15) NOT NULL DEFAULT 'Bs.',
    tasa_cambio DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
    tema_color VARCHAR(30) NOT NULL DEFAULT 'cyan',
    modo_oscuro TINYINT(1) NOT NULL DEFAULT 1,
    auto_respaldo_activo TINYINT(1) NOT NULL DEFAULT 0,
    auto_respaldo_intervalo INT NOT NULL DEFAULT 24,
    auto_respaldo_unidad ENUM('minutos', 'horas', 'dias') NOT NULL DEFAULT 'horas',
    ultimo_respaldo_en DATETIME NULL,
    ultimo_respaldo_archivo VARCHAR(255) NULL
) ENGINE=InnoDB;

INSERT INTO configuracion_sistema (
    nombre_entidad, subtitulo, ubicacion, moneda_simbolo, simbolo_secundario, tasa_cambio,
    tema_color, modo_oscuro, auto_respaldo_activo, auto_respaldo_intervalo, auto_respaldo_unidad
)
SELECT 'Finanzas Personales', 'Cegit Ultra Futurista', 'Modo Local Offline', '$', 'Bs.', 1.0000,
       'cyan', 1, 0, 24, 'horas'
WHERE NOT EXISTS (SELECT 1 FROM configuracion_sistema);

CREATE TABLE IF NOT EXISTS categorias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL
) ENGINE=InnoDB;

INSERT INTO categorias (nombre)
SELECT * FROM (SELECT 'Hogar / Personal' UNION ALL SELECT 'Trabajo / Proyectos' UNION ALL SELECT 'Ahorros / Reservas') AS tmp
WHERE NOT EXISTS (SELECT 1 FROM categorias);

CREATE TABLE IF NOT EXISTS cuentas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    tipo ENUM('ingreso', 'egreso', 'ambos') NOT NULL DEFAULT 'ambos',
    saldo_inicial DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    mostrar_en_tablero TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

INSERT INTO cuentas (nombre, tipo, saldo_inicial, mostrar_en_tablero)
SELECT * FROM (
    SELECT 'Caja / Efectivo', 'ambos', 90.00, 1
    UNION ALL SELECT 'Alimentación', 'egreso', 0.00, 1
    UNION ALL SELECT 'Servicios y Vivienda', 'egreso', 0.00, 1
    UNION ALL SELECT 'Ingresos Principales', 'ingreso', 0.00, 1
) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM cuentas);

CREATE TABLE IF NOT EXISTS personas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    identificacion VARCHAR(50) DEFAULT '',
    rol VARCHAR(60) DEFAULT 'General'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS movimientos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    categoria_id INT NOT NULL,
    cuenta_id INT NOT NULL,
    persona_id INT NULL,
    fecha DATE NOT NULL,
    tipo ENUM('ingreso', 'egreso') NOT NULL,
    monto DECIMAL(14,2) NOT NULL,
    tasa_registro DECIMAL(18,4) NULL,
    monto_bs_registro DECIMAL(18,2) NULL,
    notas TEXT,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (categoria_id) REFERENCES categorias(id),
    FOREIGN KEY (cuenta_id) REFERENCES cuentas(id),
    FOREIGN KEY (persona_id) REFERENCES personas(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario VARCHAR(60) NOT NULL UNIQUE,
    nombre_visible VARCHAR(120) NOT NULL,
    clave_hash VARCHAR(255) NOT NULL,
    rol ENUM('admin', 'lector') NOT NULL DEFAULT 'admin',
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
