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
