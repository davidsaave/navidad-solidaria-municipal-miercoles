# Verificación de la instalación desde el ZIP

## Código y entorno

El ZIP de código E3.8.1 se construyó con una lista explícita de rutas de Documents. Contiene 306 archivos y se verificó su contenido contra los archivos originales y el CRC. Se extrajo en una carpeta de ensayo separada. Incluye las configuraciones de ejemplo, 35 migraciones existentes, seeders, pruebas, scripts y los marcadores de los directorios de caché y almacenamiento de Laravel. Los primeros intentos permitieron detectar que faltaban esos marcadores y se reconstruyó el ZIP con las copias originales.

| Comprobación ejecutada | Resultado observado |
| --- | --- |
| Composer install con red deshabilitada | La plataforma aceptó el lockfile. La caché accesible carecía de paquetes y la instalación limpia se detuvo. |
| npm ci en modo offline | Falló con ENOTCACHED para yargs-parser 18.1.3. |
| Dependencias de recuperación locales | Se copiaron node_modules y vendor de Documents a la extracción, manteniéndolos fuera del ZIP. Los 111 paquetes instalados de Composer coincidieron con el lockfile. React, TypeScript, Vite, Bootstrap y qr-scanner coincidieron con el lockfile npm. |
| Compilación del frontend extraído | TypeScript y Vite finalizaron. Vite transformó 2.253 módulos y emitió un aviso por un fragmento minificado superior a 500 kB. |
| Requisitos de plataforma y sintaxis PHP | Composer check-platform-reqs --lock finalizó y php -l aprobó las carpetas de PHP examinadas. |
| Suite unitaria desde la extracción | 9 pruebas y 30 aserciones aprobadas, con configuración aislada en memoria. |
| Arranque de la aplicación en consola | Artisan listó 94 rutas API con configuración aislada. |
| PostgreSQL local desechable | pg_isready no recibió respuesta en 127.0.0.1:55432. El arranque HTTP, la ejecución de migraciones y seeders y la suite con PostgreSQL quedaron pendientes. |

PHP 8.4.27, Node 26.13.1 y npm 11.20.0. Las dependencias instaladas se comprobaron localmente y se mantuvieron fuera de los ZIP. La instalación desde caché y la comprobación con dependencias locales preexistentes son ensayos distintos.
