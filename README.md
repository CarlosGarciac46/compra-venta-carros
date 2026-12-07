# AutoMarket — Sistema de compra y venta de carros

Proyecto Final · Minería de Datos (C3) · ULEAM Extensión El Carmen
Integrantes: Carlos David García Cano · Cristopher Randy Romero Otoya · Carlos Alfredo Molina Mecias

Aplicación web (PHP + MySQL) para publicar vehículos, registrar usuarios, administrar el inventario y controlar las transacciones de compra-venta.

## Tecnologías
PHP 8+ (PDO) · MySQL 8.0.16+ o MariaDB 10.2+ (por los `CHECK`) · HTML/CSS/JS sin librerías · WAMP

## Estructura
```
config/      conexión a la BD (config.php)
database/    schema.sql (DDL) · seed.sql (carga masiva, 3.136 registros) · audit.sql (auditoría) · generar_seed.py
docs/        DER.png / DER.mmd · diccionario_datos.md · bitacora_ia.md
public/      aplicación (index, vehiculos, usuarios, transacciones, catalogo) + assets
src/         bootstrap.php (conexión, utilidades, layout)
```

## Cómo ejecutarlo en WAMP
1. **Clonar** dentro de la carpeta `www` de WAMP:
   ```
   cd C:\wamp64\www
   git clone https://github.com/TU_USUARIO/compraventa-carros.git
   ```
2. Poner WAMP en **verde** (Apache + MySQL) y abrir **phpMyAdmin** (`http://localhost/phpmyadmin`).
3. Pestaña **Importar** → elegir `database/schema.sql` → *Continuar* (crea la BD `compraventa_carros`).
4. Pestaña **Importar** otra vez → elegir `database/seed.sql` (carga las ~3.100 filas).
   *Si phpMyAdmin pide seleccionar la BD, entra primero a `compraventa_carros`.*
5. Abrir **http://localhost/compraventa-carros/**
6. Si tu MySQL tiene contraseña o puerto distinto: copia `config/config.local.example.php` a `config/config.local.php` y ajusta (ese archivo no se sube a Git).

Por consola (alternativa): `mysql -u root < database/schema.sql` y luego `mysql -u root < database/seed.sql`.

## Auditoría de calidad
Abrir `database/audit.sql` en la pestaña **SQL** de phpMyAdmin y ejecutar por bloques. Los controles de problemas deben devolver 0.

## Regenerar los datos
`python database/generar_seed.py` vuelve a crear `seed.sql` (semilla fija, mismo resultado). Para la nota de "interfaz + carga masiva", registren además unos cuantos usuarios/vehículos/transacciones desde la aplicación.

## Subir a GitHub
```
git init
git add .
git commit -m "Avance de proyecto: BD MySQL, CRUD y datos"
git branch -M main
git remote add origin https://github.com/TU_USUARIO/compraventa-carros.git
git push -u origin main
```
Los compañeros solo necesitan `git clone` / `git pull` y repetir los pasos 3-5.

## Reglas de negocio implementadas
- Solo usuarios activos con rol vendedor/ambos pueden publicar; solo compradores/ambos pueden comprar.
- Comprador ≠ vendedor; un vehículo solo puede tener una transacción vigente.
- El estado del vehículo se sincroniza con la transacción (pendiente→reservado, completada→vendido, cancelada→disponible).
- No se elimina un registro con dependencias (mensaje claro en lugar de error).
- Validación en el navegador (HTML5) **y** en el servidor, consultas con sentencias preparadas y token CSRF.
