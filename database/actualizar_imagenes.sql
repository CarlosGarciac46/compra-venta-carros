-- Reemplaza las fotos aleatorias (picsum.photos: paisajes, calles, etc.) por la imagen de un
-- carro del mismo tipo y color de cada vehículo (generada por public/auto.php).
-- Solo toca las fotos de picsum: las URL que se hayan cargado a mano desde el formulario se conservan.
-- Importar en phpMyAdmin sobre la base compraventa_carros ya cargada (no hace falta volver a importar el seed).
USE compraventa_carros;

UPDATE fotos_vehiculo f
JOIN vehiculos v  ON v.id_vehiculo = f.id_vehiculo
JOIN modelos   mo ON mo.id_modelo  = v.id_modelo
SET f.url = CONCAT('auto.php?t=', mo.tipo,
                   '&c=', REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(v.color), 'á','a'), 'é','e'), 'í','i'), 'ó','o'), 'ú','u'),
                   '&v=', IF(f.es_principal = 1, 1, 2 + MOD(f.id_foto, 2)))
WHERE f.url LIKE '%picsum.photos%';

SELECT COUNT(*) AS fotos_pendientes_de_paisaje FROM fotos_vehiculo WHERE url LIKE '%picsum.photos%';
