-- =====================================================================
-- Sistema de Compra y Venta de Carros  |  Minería de Datos (C3)
-- Script de creación de la base de datos (MySQL 8.0.16+ / MariaDB 10.2+)
-- Uso: importar en phpMyAdmin (WAMP) o ejecutar:
--      mysql -u root < database/schema.sql
-- =====================================================================

DROP DATABASE IF EXISTS compraventa_carros;
CREATE DATABASE compraventa_carros
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE compraventa_carros;

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. USUARIOS (compradores, vendedores o ambos)
-- ---------------------------------------------------------------------
CREATE TABLE usuarios (
  id_usuario      INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  nombre          VARCHAR(60)   NOT NULL,
  apellido        VARCHAR(60)   NOT NULL,
  cedula          CHAR(10)      NOT NULL,
  email           VARCHAR(120)  NOT NULL,
  telefono        CHAR(10)      NOT NULL,
  ciudad          VARCHAR(60)   NOT NULL,
  rol             ENUM('comprador','vendedor','ambos') NOT NULL DEFAULT 'ambos',
  activo          TINYINT(1)    NOT NULL DEFAULT 1,
  fecha_registro  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_usuario),
  CONSTRAINT uq_usuarios_cedula UNIQUE (cedula),
  CONSTRAINT uq_usuarios_email  UNIQUE (email),
  CONSTRAINT ck_usuarios_cedula   CHECK (cedula   REGEXP '^[0-9]{10}$'),
  CONSTRAINT ck_usuarios_telefono CHECK (telefono REGEXP '^09[0-9]{8}$'),
  CONSTRAINT ck_usuarios_email    CHECK (email LIKE '%_@_%._%'),
  CONSTRAINT ck_usuarios_activo   CHECK (activo IN (0,1))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. MARCAS
-- ---------------------------------------------------------------------
CREATE TABLE marcas (
  id_marca  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre    VARCHAR(40)  NOT NULL,
  pais_origen VARCHAR(40) NOT NULL,
  PRIMARY KEY (id_marca),
  CONSTRAINT uq_marcas_nombre UNIQUE (nombre)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. MODELOS (cada modelo pertenece a una marca)
-- ---------------------------------------------------------------------
CREATE TABLE modelos (
  id_modelo INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_marca  INT UNSIGNED NOT NULL,
  nombre    VARCHAR(50)  NOT NULL,
  tipo      ENUM('sedan','hatchback','suv','pickup','van') NOT NULL,
  PRIMARY KEY (id_modelo),
  CONSTRAINT uq_modelos_marca_nombre UNIQUE (id_marca, nombre),
  CONSTRAINT fk_modelos_marca FOREIGN KEY (id_marca)
    REFERENCES marcas (id_marca)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. VEHICULOS (inventario publicado por un vendedor)
-- ---------------------------------------------------------------------
CREATE TABLE vehiculos (
  id_vehiculo   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  id_vendedor   INT UNSIGNED  NOT NULL,
  id_modelo     INT UNSIGNED  NOT NULL,
  placa         VARCHAR(8)    NOT NULL,
  anio          SMALLINT UNSIGNED NOT NULL,
  precio        DECIMAL(10,2) NOT NULL,
  kilometraje   INT UNSIGNED  NOT NULL DEFAULT 0,
  color         VARCHAR(30)   NOT NULL,
  transmision   ENUM('manual','automatica') NOT NULL,
  combustible   ENUM('gasolina','diesel','hibrido','electrico') NOT NULL,
  estado        ENUM('disponible','reservado','vendido') NOT NULL DEFAULT 'disponible',
  ciudad        VARCHAR(60)   NOT NULL,
  descripcion   VARCHAR(1000) NULL,
  fecha_publicacion DATETIME  NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_vehiculo),
  CONSTRAINT uq_vehiculos_placa UNIQUE (placa),
  CONSTRAINT ck_vehiculos_placa  CHECK (placa REGEXP '^[A-Z]{3}-[0-9]{3,4}$'),
  CONSTRAINT ck_vehiculos_anio   CHECK (anio BETWEEN 1980 AND 2027),
  CONSTRAINT ck_vehiculos_precio CHECK (precio > 0 AND precio <= 9999999.99),
  CONSTRAINT ck_vehiculos_km     CHECK (kilometraje <= 2000000),
  CONSTRAINT fk_vehiculos_vendedor FOREIGN KEY (id_vendedor)
    REFERENCES usuarios (id_usuario),
  CONSTRAINT fk_vehiculos_modelo FOREIGN KEY (id_modelo)
    REFERENCES modelos (id_modelo),
  INDEX idx_vehiculos_estado (estado),
  INDEX idx_vehiculos_precio (precio),
  INDEX idx_vehiculos_modelo (id_modelo)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. FOTOS_VEHICULO (1..N fotos por vehículo)
-- ---------------------------------------------------------------------
CREATE TABLE fotos_vehiculo (
  id_foto      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_vehiculo  INT UNSIGNED NOT NULL,
  url          VARCHAR(255) NOT NULL,
  es_principal TINYINT(1)   NOT NULL DEFAULT 0,
  PRIMARY KEY (id_foto),
  CONSTRAINT ck_fotos_principal CHECK (es_principal IN (0,1)),
  CONSTRAINT fk_fotos_vehiculo FOREIGN KEY (id_vehiculo)
    REFERENCES vehiculos (id_vehiculo) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. TRANSACCIONES (compra-venta de un vehículo)
--    El vendedor se obtiene desde vehiculos.id_vendedor (sin duplicar el dato).
--    Regla "comprador <> vendedor" validada en la aplicación y auditada en audit.sql.
-- ---------------------------------------------------------------------
CREATE TABLE transacciones (
  id_transaccion    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  id_vehiculo       INT UNSIGNED  NOT NULL,
  id_comprador      INT UNSIGNED  NOT NULL,
  precio_final      DECIMAL(10,2) NOT NULL,
  metodo_pago       ENUM('efectivo','transferencia','credito','cheque') NOT NULL,
  estado            ENUM('pendiente','completada','cancelada') NOT NULL DEFAULT 'pendiente',
  fecha_transaccion DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_transaccion),
  CONSTRAINT ck_trans_precio CHECK (precio_final > 0),
  CONSTRAINT fk_trans_vehiculo FOREIGN KEY (id_vehiculo)
    REFERENCES vehiculos (id_vehiculo),
  CONSTRAINT fk_trans_comprador FOREIGN KEY (id_comprador)
    REFERENCES usuarios (id_usuario),
  INDEX idx_trans_vehiculo (id_vehiculo),
  INDEX idx_trans_comprador (id_comprador),
  INDEX idx_trans_fecha (fecha_transaccion)
) ENGINE=InnoDB;
