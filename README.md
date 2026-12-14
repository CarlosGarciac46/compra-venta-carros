# Sistema de compra y venta de carros

## Cómo ejecutarlo (requiere WAMP)
1. Descargar el proyecto (Code → Download ZIP) o clonarlo en la carpeta `www` de WAMP.
2. Dejar la carpeta con el nombre `compra-venta-carros` dentro de `www`.
3. Iniciar WAMP (icono verde) y abrir http://localhost/phpmyadmin (usuario root, sin contraseña).
4. Pestaña Importar: subir `database/schema.sql` y luego `database/seed.sql` (3.136 registros).
5. Abrir http://localhost/compra-venta-carros/

**Si ya habías importado el seed anterior** (fotos de paisajes): en phpMyAdmin importa solo `database/actualizar_imagenes.sql`; no hace falta volver a cargar la base.

Si MySQL tiene contraseña: copiar `config/config.local.example.php` como `config/config.local.php` y ajustar.

## Contenido
- `database/` schema.sql (creación), seed.sql (carga masiva), audit.sql (auditoría de calidad), actualizar_imagenes.sql (migración de fotos)
- `public/auto.php` genera la imagen (SVG) de un carro según su tipo y color
- `docs/` diagrama entidad-relación, diccionario de datos y bitácora de IA
- `public/` y `src/` código de la aplicación

## Minería de datos y dashboard (CRISP-DM: fases 3 a 6)
1. Con la base ya importada, instalar dependencias: `pip install -r mineria/requirements.txt`
2. Entrenar y publicar resultados: `python mineria/entrenar_modelos.py`
   (conexión por defecto de WAMP; para otra, definir `DB_URL`, p. ej. `mysql+pymysql://root:@127.0.0.1:3306/compraventa_carros`)
3. Abrir http://localhost/compra-venta-carros/public/dashboard.php (opción **Dashboard** del menú).
4. Tras registrar vehículos nuevos en el sistema, puntuarlos sin reentrenar: `python mineria/entrenar_modelos.py --actualizar`

Contenido: `mineria/entrenar_modelos.py` (preparación, regresión, K-Means, clasificación, escritura de tablas `ml_*`),
`mineria/resultados.json` (métricas), `mineria/modelos/` (modelos entrenados), `public/dashboard.php` y `docs/figuras/`.
