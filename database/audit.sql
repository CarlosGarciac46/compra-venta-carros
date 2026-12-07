-- =====================================================================
-- AUDITORÍA DE CALIDAD DE DATOS  |  ejecutar en phpMyAdmin > pestaña SQL
-- Cada consulta indica el resultado esperado (los "problemas" deben dar 0).
-- =====================================================================
USE compraventa_carros;

-- 1) CONTEO DE REGISTROS POR TABLA (total debe ser >= 1000)
SELECT 'marcas' AS tabla, COUNT(*) AS registros FROM marcas
UNION ALL SELECT 'modelos', COUNT(*) FROM modelos
UNION ALL SELECT 'usuarios', COUNT(*) FROM usuarios
UNION ALL SELECT 'vehiculos', COUNT(*) FROM vehiculos
UNION ALL SELECT 'fotos_vehiculo', COUNT(*) FROM fotos_vehiculo
UNION ALL SELECT 'transacciones', COUNT(*) FROM transacciones
UNION ALL SELECT 'TOTAL', (SELECT COUNT(*) FROM marcas) + (SELECT COUNT(*) FROM modelos) + (SELECT COUNT(*) FROM usuarios)
                        + (SELECT COUNT(*) FROM vehiculos) + (SELECT COUNT(*) FROM fotos_vehiculo) + (SELECT COUNT(*) FROM transacciones);

-- 2) VALORES NULOS en columnas críticas (esperado: 0 en todas)
SELECT 'usuarios.email/cedula/telefono nulos' AS verificacion, COUNT(*) AS problemas
  FROM usuarios WHERE email IS NULL OR cedula IS NULL OR telefono IS NULL
UNION ALL SELECT 'vehiculos.precio/anio/placa nulos', COUNT(*)
  FROM vehiculos WHERE precio IS NULL OR anio IS NULL OR placa IS NULL
UNION ALL SELECT 'transacciones.precio_final nulo', COUNT(*) FROM transacciones WHERE precio_final IS NULL
UNION ALL SELECT 'vehiculos sin descripción (informativo, es opcional)', COUNT(*) FROM vehiculos WHERE descripcion IS NULL;

-- 3) DUPLICADOS (esperado: 0 filas en cada una)
SELECT 'cedula duplicada' AS verificacion, cedula AS valor, COUNT(*) AS veces FROM usuarios GROUP BY cedula HAVING COUNT(*) > 1
UNION ALL SELECT 'email duplicado', email, COUNT(*) FROM usuarios GROUP BY email HAVING COUNT(*) > 1
UNION ALL SELECT 'placa duplicada', placa, COUNT(*) FROM vehiculos GROUP BY placa HAVING COUNT(*) > 1;

-- 4) RANGOS VÁLIDOS (esperado: 0 problemas)
SELECT 'año fuera de 1980-2027' AS verificacion, COUNT(*) AS problemas FROM vehiculos WHERE anio NOT BETWEEN 1980 AND 2027
UNION ALL SELECT 'precio <= 0', COUNT(*) FROM vehiculos WHERE precio <= 0
UNION ALL SELECT 'kilometraje > 2.000.000', COUNT(*) FROM vehiculos WHERE kilometraje > 2000000
UNION ALL SELECT 'precio_final <= 0', COUNT(*) FROM transacciones WHERE precio_final <= 0
UNION ALL SELECT 'teléfono con formato inválido', COUNT(*) FROM usuarios WHERE telefono NOT REGEXP '^09[0-9]{8}$'
UNION ALL SELECT 'cédula con formato inválido', COUNT(*) FROM usuarios WHERE cedula NOT REGEXP '^[0-9]{10}$'
UNION ALL SELECT 'placa con formato inválido', COUNT(*) FROM vehiculos WHERE placa NOT REGEXP '^[A-Z]{3}-[0-9]{3,4}$';

-- 5) INTEGRIDAD REFERENCIAL Y REGLAS DE NEGOCIO (esperado: 0 problemas)
SELECT 'vehículos con vendedor inexistente' AS verificacion, COUNT(*) AS problemas
  FROM vehiculos v LEFT JOIN usuarios u ON u.id_usuario = v.id_vendedor WHERE u.id_usuario IS NULL
UNION ALL SELECT 'transacciones con comprador = vendedor', COUNT(*)
  FROM transacciones t JOIN vehiculos v ON v.id_vehiculo = t.id_vehiculo WHERE t.id_comprador = v.id_vendedor
UNION ALL SELECT 'vehículos "vendido" sin transacción completada', COUNT(*)
  FROM vehiculos v WHERE v.estado = 'vendido'
   AND NOT EXISTS (SELECT 1 FROM transacciones t WHERE t.id_vehiculo = v.id_vehiculo AND t.estado = 'completada')
UNION ALL SELECT 'vehículos con más de una transacción vigente', COUNT(*)
  FROM (SELECT id_vehiculo FROM transacciones WHERE estado <> 'cancelada' GROUP BY id_vehiculo HAVING COUNT(*) > 1) x
UNION ALL SELECT 'vehículos sin ninguna foto', COUNT(*)
  FROM vehiculos v WHERE NOT EXISTS (SELECT 1 FROM fotos_vehiculo f WHERE f.id_vehiculo = v.id_vehiculo)
UNION ALL SELECT 'transacción anterior a la publicación del vehículo', COUNT(*)
  FROM transacciones t JOIN vehiculos v ON v.id_vehiculo = t.id_vehiculo WHERE t.fecha_transaccion < v.fecha_publicacion;

-- 6) ESTADÍSTICA DESCRIPTIVA INICIAL (insumo para CRISP-DM: comprensión de los datos)
SELECT COUNT(*) AS n, MIN(precio) AS precio_min, ROUND(AVG(precio),2) AS precio_prom, MAX(precio) AS precio_max,
       ROUND(STDDEV(precio),2) AS precio_desv, MIN(anio) AS anio_min, MAX(anio) AS anio_max,
       ROUND(AVG(kilometraje)) AS km_prom
FROM vehiculos;

SELECT ma.nombre AS marca, COUNT(*) AS vehiculos, ROUND(AVG(v.precio),2) AS precio_promedio
FROM vehiculos v JOIN modelos mo ON mo.id_modelo = v.id_modelo JOIN marcas ma ON ma.id_marca = mo.id_marca
GROUP BY ma.nombre ORDER BY vehiculos DESC;

SELECT estado, COUNT(*) AS vehiculos, ROUND(100 * COUNT(*) / (SELECT COUNT(*) FROM vehiculos), 1) AS porcentaje
FROM vehiculos GROUP BY estado;

-- 7) VOLUMEN TOTAL (para la revisión práctica con el docente)
SELECT (SELECT COUNT(*) FROM marcas) + (SELECT COUNT(*) FROM modelos) + (SELECT COUNT(*) FROM usuarios)
     + (SELECT COUNT(*) FROM vehiculos) + (SELECT COUNT(*) FROM fotos_vehiculo) + (SELECT COUNT(*) FROM transacciones)
       AS total_registros_en_la_base;
