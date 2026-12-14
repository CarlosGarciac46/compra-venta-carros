# Bitácora de uso de IA generativa

> Plantilla para el anexo del informe. **Revisen y ajusten con su experiencia real**: el docente puede preguntar por esto en la demostración.

| # | Herramienta | Qué se pidió | Qué se obtuvo | Cómo se verificó / qué se modificó |
|---|---|---|---|---|
| 1 | Claude | Diseñar el modelo relacional (MySQL) para compra y venta de carros a partir de la descripción del sistema | Esquema de 6 tablas (usuarios, marcas, modelos, vehiculos, fotos_vehiculo, transacciones) con restricciones | Se revisó la normalización (3FN) y se generó el DER |
| 2 | Claude | Script `schema.sql` con PK, FK, UNIQUE, NOT NULL y CHECK | DDL completo con restricciones de integridad | Se importó en phpMyAdmin (WAMP) y se probaron inserciones inválidas |
| 3 | Claude | Aplicación web CRUD en PHP + PDO conectada a MySQL, con validaciones en frontend y backend | Módulos de vehículos, usuarios, transacciones y catálogo | Se probó crear, editar y eliminar desde la interfaz y se verificó en phpMyAdmin |
| 4 | Claude | Script generador de datos (≥ 1000 registros) y consultas de auditoría | `generar_seed.py`, `seed.sql`, `audit.sql` | Se ejecutó `audit.sql` y se confirmó 0 duplicados, 0 nulos y 0 valores fuera de rango |
| 5 | Claude | Buscador que, al escribir una letra (ej. "R"), muestre de inmediato los carros cuya marca o modelo empiecen con ella | Búsqueda por inicial en `vehiculos.php`, sugerencias en JSON y actualización en vivo de la lista en `app.js` | Se probó con "R" y "Ren" en el navegador: la lista pasó de 800 a 78 y a 48 vehículos (solo Renault, Rio, Ranger, RAV4) |
| 6 | Claude | Corregir las imágenes: algunas eran paisajes (el seed usaba fotos aleatorias de picsum.photos) | `public/auto.php` (imagen de un carro según tipo y color), seed regenerado y `actualizar_imagenes.sql` para bases ya importadas | Se comprobó que las 1,593 fotos cargan y que la auditoría sigue en 0 problemas; el seed solo cambió las filas de fotos |
| 7 | Claude | Rediseño visual más dinámico (colores, animaciones) | Nuevo `style.css`, portada con contadores animados y tarjetas con efectos | Revisión visual en el navegador; respeta `prefers-reduced-motion` |
| 8 | Claude | Script de preparación y minería conectado a MySQL: limpieza, codificación, escalado, regresión, K-Means y clasificación con métricas formales | `mineria/entrenar_modelos.py`, tablas `ml_*`, figuras | Se ejecutó contra la base cargada con `schema.sql` y `seed.sql`; se revisaron métricas, se detectó el sobreajuste del Random Forest y la ausencia de señal en la clasificación, y se probó la inferencia con un vehículo nuevo |
| 9 | Claude | Dashboard integrado al sistema (PHP + Chart.js) que lea los resultados desde la base | `public/dashboard.php`, enlace en el menú, estilos | Se probó con el servidor de PHP y capturas del navegador; se corrigió el tamaño de los gráficos y el eje del gráfico de dispersión |

**Reflexión:** la IA aceleró el código repetitivo; el equipo definió el dominio, revisó las reglas de negocio y comprobó el funcionamiento.
