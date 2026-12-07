# Diccionario de datos — `compraventa_carros` (MySQL, InnoDB, utf8mb4)

Leyenda: **PK** llave primaria · **FK** llave foránea · **UK** única · **NN** NOT NULL · **CK** CHECK

## usuarios
| Atributo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| id_usuario | INT UNSIGNED | PK, AI | Identificador |
| nombre | VARCHAR(60) | NN | Nombres |
| apellido | VARCHAR(60) | NN | Apellidos |
| cedula | CHAR(10) | NN, UK, CK `^[0-9]{10}$` | Cédula de identidad |
| email | VARCHAR(120) | NN, UK, CK formato `x@y.z` | Correo |
| telefono | CHAR(10) | NN, CK `^09[0-9]{8}$` | Celular ecuatoriano |
| ciudad | VARCHAR(60) | NN | Ciudad de residencia |
| rol | ENUM('comprador','vendedor','ambos') | NN, default `ambos` | Rol en el sistema |
| activo | TINYINT(1) | NN, default 1, CK IN (0,1) | Usuario habilitado |
| fecha_registro | DATETIME | NN, default `CURRENT_TIMESTAMP` | Alta |

## marcas
| Atributo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| id_marca | INT UNSIGNED | PK, AI | Identificador |
| nombre | VARCHAR(40) | NN, UK | Marca (Toyota, Kia…) |
| pais_origen | VARCHAR(40) | NN | País de origen |

## modelos
| Atributo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| id_modelo | INT UNSIGNED | PK, AI | Identificador |
| id_marca | INT UNSIGNED | NN, FK → marcas | Marca a la que pertenece |
| nombre | VARCHAR(50) | NN, UK(id_marca, nombre) | Modelo (Corolla, Rio…) |
| tipo | ENUM('sedan','hatchback','suv','pickup','van') | NN | Carrocería |

## vehiculos
| Atributo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| id_vehiculo | INT UNSIGNED | PK, AI | Identificador |
| id_vendedor | INT UNSIGNED | NN, FK → usuarios | Quien publica |
| id_modelo | INT UNSIGNED | NN, FK → modelos | Marca/modelo |
| placa | VARCHAR(8) | NN, UK, CK `^[A-Z]{3}-[0-9]{3,4}$` | Placa |
| anio | SMALLINT UNSIGNED | NN, CK 1980–2027 | Año de fabricación |
| precio | DECIMAL(10,2) | NN, CK > 0 y ≤ 9 999 999.99 | Precio publicado (USD) |
| kilometraje | INT UNSIGNED | NN, default 0, CK ≤ 2 000 000 | Km recorridos |
| color | VARCHAR(30) | NN | Color |
| transmision | ENUM('manual','automatica') | NN | |
| combustible | ENUM('gasolina','diesel','hibrido','electrico') | NN | |
| estado | ENUM('disponible','reservado','vendido') | NN, default `disponible` | Estado del inventario |
| ciudad | VARCHAR(60) | NN | Ubicación |
| descripcion | VARCHAR(1000) | NULL | Texto libre |
| fecha_publicacion | DATETIME | NN, default `CURRENT_TIMESTAMP` | |

Índices: `idx_vehiculos_estado`, `idx_vehiculos_precio`, `idx_vehiculos_modelo`.

## fotos_vehiculo
| Atributo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| id_foto | INT UNSIGNED | PK, AI | Identificador |
| id_vehiculo | INT UNSIGNED | NN, FK → vehiculos (ON DELETE CASCADE) | Vehículo |
| url | VARCHAR(255) | NN | Enlace a la imagen |
| es_principal | TINYINT(1) | NN, default 0, CK IN (0,1) | Foto de portada |

## transacciones
| Atributo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| id_transaccion | INT UNSIGNED | PK, AI | Identificador |
| id_vehiculo | INT UNSIGNED | NN, FK → vehiculos | Vehículo negociado |
| id_comprador | INT UNSIGNED | NN, FK → usuarios | Comprador |
| precio_final | DECIMAL(10,2) | NN, CK > 0 | Precio acordado |
| metodo_pago | ENUM('efectivo','transferencia','credito','cheque') | NN | |
| estado | ENUM('pendiente','completada','cancelada') | NN, default `pendiente` | |
| fecha_transaccion | DATETIME | NN, default `CURRENT_TIMESTAMP` | |

El vendedor no se repite aquí: se obtiene de `vehiculos.id_vendedor` (3FN).
Reglas validadas en la aplicación y auditadas en `database/audit.sql`: comprador ≠ vendedor, una sola transacción vigente por vehículo, estado del vehículo sincronizado con la transacción (pendiente→reservado, completada→vendido, cancelada→disponible).

## Normalización
- 1FN: valores atómicos; fotos en tabla aparte (sin listas en una columna).
- 2FN: todas las tablas tienen PK simple; sin dependencias parciales.
- 3FN: marca separada de modelo, modelo separado de vehículo; el vendedor de una transacción no se duplica.
