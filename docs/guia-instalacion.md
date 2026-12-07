# Guía de instalación en Windows

## Requisitos y versiones

Usa un equipo Windows de 64 bits con espacio para dependencias, base local y respaldos. Para ejecutar todo en un mismo equipo, la referencia orientativa es 8 GB de RAM y 10 GB libres. No se midió un mínimo de hardware. La validación usó PHP 8.4.27, Composer 2.11.2, Node.js 26.13.1, npm 11.20.0 y PostgreSQL 17. Consulta los archivos de bloqueo incluidos para las versiones exactas de las bibliotecas.

Instala PHP CLI, Composer, Node.js con npm y PostgreSQL 17 cuando corresponda a un servidor local. Agrega sus binarios a PATH. Verifica php -v, php -m, composer --version, node --version, npm.cmd --version y psql --version. Habilita PDO y pdo_pgsql, mbstring, OpenSSL, ctype, curl, DOM, fileinfo, filter, hash, session, tokenizer y XML. Habilita Sodium para administración institucional. Ejecuta composer check-platform-reqs después de instalar dependencias y corrige extensiones faltantes según el resultado.

## Preparar una copia nueva

1. Extrae el paquete local. En backend ejecuta composer install y en frontend ejecuta npm ci. No copies vendor ni node_modules desde otro equipo.
2. Copia las plantillas .env.example a archivos .env locales donde corresponda. Genera APP_KEY con php artisan key:generate únicamente en una instalación nueva. Provisiona las demás claves y credenciales para este entorno y custódialas fuera del repositorio.
3. En desarrollo local usa un clúster y una base exclusivos, con rol propio y conexión limitada a loopback. Configura DB_CONNECTION, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME y las credenciales en Laravel. Verifica el destino efectivo y el directorio del servidor antes de escribir.
4. Ajusta APP_URL, FRONTEND_URL, CORS_ALLOWED_ORIGINS, SANCTUM_STATEFUL_DOMAINS y la política de cookies conforme al entorno. En VITE_API_BASE_URL configura solo la URL pública de Laravel.
5. Con autorización para una base nueva vacía, aplica las migraciones existentes mediante php artisan migrate y prepara los roles con php artisan db:seed --class=RolePermissionSeeder. Evita repetir el seeder sobre un entorno con permisos personalizados.
6. Ejecuta npm run build en frontend. Para desarrollo abre dos terminales y usa php artisan serve --host=127.0.0.1 en backend y npm run dev -- --host 127.0.0.1 en frontend.

## Cuatro entornos

| Entorno | Preparación y uso |
| --- | --- |
| Demostración | Solo datos sintéticos. Los scripts de scripts/demo usan PostgreSQL 17 en loopback y credenciales DPAPI del equipo. Para una instalación nueva revisa Initialize.ps1 y prepara un entorno nuevo según la guía D5. Start.ps1 inicia en 5175, Account.ps1 lista cuentas y Stop.ps1 detiene. Una inicialización base nueva no reproduce automáticamente las cuentas adicionales ni el historial D5.5 del equipo de origen. |
| Desarrollo | Usa terminales separadas, rol de base local exclusivo y correo local controlado. El correo log puede contener enlaces sensibles. El controlador array evita entrega real durante ensayos. |
| Pruebas automatizadas | Usa un clúster desechable con puerto, base, rol y directorio acreditados. Revisa guardas de PHPUnit y Chrome antes de ejecutarlas. Validate.ps1 restaura una copia desechable en el equipo con la demostración aprovisionada. |
| Producción institucional | Requiere infraestructura, autorización y controles descritos en el manual de seguridad. Sirve los artefactos de React y ejecuta Laravel en su servidor de aplicación, ambos por HTTPS. Supabase puede proporcionar PostgreSQL remoto al servidor Laravel. Los computadores cliente usan el navegador y no requieren PostgreSQL ni credenciales de base. |

## Primera cuenta administrativa

En una instalación institucional inicial revisa los requisitos de destino, política de confianza, diario y expediente individual firmado. Ejecuta de forma interactiva el comando app:admin:create-first con el expediente válido solo dentro del procedimiento aprobado. Las acciones de recuperación requieren su propio expediente y autorización. Consulta la [implementación institucional](implementacion-recuperacion-d4-7-2.md).

## Diagnóstico

| Síntoma | Qué revisar |
| --- | --- |
| PostgreSQL inaccesible | Servicio, loopback, puerto, base, rol, pdo_pgsql e identidad del directorio. Detén antes de migrar si el destino efectivo difiere. |
| Sesión o CSRF | URL exacta, origen permitido, dominio stateful y cookies. Verifica la ruta /sanctum/csrf-cookie. |
| Acceso 403 | Rol efectivo, permisos, activación y vigencia. |
| Arranque de demostración bloqueado | Marcador de mantenimiento, puertos y registros locales del clúster. Conserva el marcador mientras exista una actualización pendiente. |
| Error de dependencias | Versiones declaradas y archivo de bloqueo. Verifica extensiones y el ejecutable que usa cada terminal. |

Consulta la [guía D5](demostracion-local-d5.md) y el [manual de seguridad](manual-seguridad-mantenimiento.md).

## Ensayo de E1

Aplica las migraciones E1 únicamente al clúster desechable autorizado. Usa variables de proceso y una ruta de caché aislada. Comprueba la configuración efectiva de Laravel y la identidad del servidor mediante la base activa, el host y el puerto antes de migrar o ejecutar las pruebas. Mantén la demostración persistente en su versión aprobada hasta completar una transición autorizada. Habilita Sodium en la invocación de pruebas de administración institucional si la extensión instalada todavía no aparece en el listado de PHP.

## Demostración persistente E1.3.1

Usa http://127.0.0.1:5175/login para las pruebas manuales persistentes. Start.ps1 y Stop.ps1 reutilizan el clúster local y su directorio de datos. Los registros existentes se conservan entre arranques. La demostración de 5189 es un entorno desechable independiente. [Actualización E2.1](actualizacion-persistente-e2-1.md)

## Demostración local E1.1

Antes de E2.1, la demostración de este equipo usaba el esquema E1.1. Los scripts Start.ps1, Account.ps1 y Stop.ps1 permiten iniciar, consultar las cuentas y detener los servicios. La validación funcional se ejecuta en copias desechables. [Informe de actualización](actualizacion-demostracion-e1-1.md).
