# Next Arc Games

Juegos multijugador para WordPress: **La Funa de los 28** (72 preguntas) y **Sin Filtro** (40 preguntas, 4 rondas).

## Contenido (raíz del repo = `public_html`)
- `wp-content/themes/janssen-base` – tema padre (sin cambios)
- `wp-content/themes/next-arc-games` – tema hijo (interfaz, audio en `assets/audio/{general,lobby,victory}`)
- `wp-content/plugins/next-arc-games-core` – motor de salas, REST y juegos

No incluye WordPress core, `wp-config.php`, `uploads` ni la base de datos: viven en el servidor y nunca se sobrescriben.

## Requisitos
PHP 8.1+, MySQL 8 / MariaDB, HTTPS. Excluir la portada y `/wp-json/next-arc-games/v1/*` de cualquier caché de página o CDN.

## Despliegue
1. WordPress instalado en Hostinger. Importar la base de datos (respaldo privado) y ejecutar search-replace de `http://localhost:10038` al dominio https.
2. Hostinger hPanel → Avanzado → Git: conectar este repo, rama `main`, directorio `public_html`.
3. Activar tema *Next Arc Games* y plugin *Next Arc Games Core*.
