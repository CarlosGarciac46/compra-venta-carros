# Bitácora de uso de IA generativa

> Plantilla para el anexo del informe. **Revisen y ajusten con su experiencia real**: el docente puede preguntar por esto en la demostración.

| # | Herramienta | Qué se pidió | Qué se obtuvo | Cómo se verificó / qué se modificó |
|---|---|---|---|---|
| 1 | Claude | Diseñar el modelo relacional (MySQL) para compra y venta de carros a partir de la descripción del sistema | Esquema de 6 tablas (usuarios, marcas, modelos, vehiculos, fotos_vehiculo, transacciones) con restricciones | Se revisó la normalización (3FN) y se generó el DER |
| 2 | Claude | Script `schema.sql` con PK, FK, UNIQUE, NOT NULL y CHECK | DDL completo con restricciones de integridad | Se importó en phpMyAdmin (WAMP) y se probaron inserciones inválidas |
| 3 | Claude | Aplicación web CRUD en PHP + PDO conectada a MySQL, con validaciones en frontend y backend | Módulos de vehículos, usuarios, transacciones y catálogo | Se probó crear, editar y eliminar desde la interfaz y se verificó en phpMyAdmin |
| 4 | Claude | Script generador de datos (≥ 1000 registros) y consultas de auditoría | `generar_seed.py`, `seed.sql`, `audit.sql` | Se ejecutó `audit.sql` y se confirmó 0 duplicados, 0 nulos y 0 valores fuera de rango |

**Reflexión:** la IA aceleró el código repetitivo; el equipo definió el dominio, revisó las reglas de negocio y comprobó el funcionamiento.
