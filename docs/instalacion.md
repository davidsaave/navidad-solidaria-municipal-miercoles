# Instalación y configuración

Guía para Windows y un computador nuevo. No se requiere un servidor MySQL local; PostgreSQL lo proporciona Supabase.

## Requisitos

- PHP 8.3 o superior; extensiones Laravel requeridas, incluyendo `pdo_pgsql` para PostgreSQL.
- Composer.
- Node.js compatible con Vite 8 y npm.
- Git.
- Proyecto Supabase PostgreSQL y credenciales de conexión entregadas por su administrador.

Para ejecutar la suite PostgreSQL local se requiere PostgreSQL 17, PHP con `pdo_pgsql` y usar exclusivamente `backend/phpunit.pgsql.xml`. La configuración PHPUnit SQLite histórica no es la configuración que valida las restricciones específicas de PostgreSQL.

## Dependencias

Desde PowerShell en la raíz del proyecto:

```powershell
Set-Location .\backend
composer install

Set-Location ..\frontend
npm ci
```

Composer instala las versiones registradas en `composer.lock`, incluida Sanctum y Spatie Permission. `composer run setup` instala las dependencias y compila el frontend, pero no genera ni reemplaza `APP_KEY` ni ejecuta migraciones. Revisa los pasos de entorno antes de usarlo.

## Entorno local del backend

1. Copia `backend/.env.example` como `backend/.env` en el computador nuevo.
2. Genera una `APP_KEY` local solo si esa copia nueva no tiene una. Desde `backend`, el comando es `php artisan key:generate`. No reemplaces la clave de un entorno existente ni la compartas. Este comando no se ejecutó en esta implementación.
3. Configura el acceso de servidor a PostgreSQL en Supabase: `DB_CONNECTION=pgsql`, host, puerto, base, usuario y contraseña; conserva TLS con `DB_SSLMODE=require` cuando corresponda.
4. Configura `APP_URL`, `FRONTEND_URL`, `CORS_ALLOWED_ORIGINS` y `SANCTUM_STATEFUL_DOMAINS` con URLs/hosts del mismo sitio. Para desarrollo los valores de plantilla usan localhost y Vite; para producción sustituye por dominios exactos.
5. Mantén `SESSION_DOMAIN` vacío en desarrollo para cookie host-only. En despliegue con subdominios, configúralo para el dominio padre autorizado.
6. Usa `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`; en producción HTTPS `SESSION_SECURE_COOKIE=true`.
7. No pongas contraseñas de base de datos, claves privadas ni credenciales en variables `VITE_*`. El frontend solo recibe la URL pública base de Laravel.

Los valores necesarios están listados en `backend/.env.example` y `frontend/.env.example`. Esos archivos son plantillas sin credenciales reales; los `.env` locales están ignorados por Git.

## Correo de restablecimiento

La configuración local actual usa `MAIL_MAILER=log`. Laravel escribirá el mensaje de restablecimiento en el log local; el correo **no se envía realmente** con esa configuración. El enlace puede contener un token sensible: no compartas `laravel.log` ni capturas que lo muestren. Configura y valida un proveedor de correo seguro antes de producción.

## Iniciar servidores locales

En terminales separadas:

```powershell
Set-Location .\backend
php artisan serve
```

```powershell
Set-Location .\frontend
npm run dev
```

El frontend usa `VITE_API_BASE_URL` para llegar al backend. La ruta `/up` comprueba que Laravel responde, no la conexión PostgreSQL.

## Esquema y datos iniciales

Esta implementación creó una migración para `users.is_active`, una para auditoría y la migración de roles/permisos publicada por Spatie. También preparó `RolePermissionSeeder`. **No se ejecutó ninguna migración ni seeder.**

Antes de aplicar cambios, verifica el esquema existente de Supabase, revisa las migraciones y obtén autorización para operar sobre la base. No ejecutes migraciones/seeder contra Supabase por esta guía.

El seeder es idempotente para la matriz base y restablece esa matriz al volver a ejecutarse; revisa los cambios administrativos de permisos antes de volver a sembrar.

Cuando el esquema y los roles base estén autorizados y aplicados, el primer administrador requiere un destino acreditado como inicial, PHP Sodium y un expediente individual firmado. El comando confirma la operación y solicita credenciales de forma interactiva. Consulta el procedimiento y las condiciones de custodia. [Aprovisionamiento y recuperación institucional](implementacion-recuperacion-d4-7-2.md)

## Pruebas locales PostgreSQL

La configuración `backend/phpunit.pgsql.xml` es independiente de `.env` y fuerza `APP_ENV=testing`, `DB_CONNECTION=pgsql`, host `127.0.0.1`, puerto `5432`, base y usuario `navidad_solidaria_test`, `DB_URL` vacío y SSL desactivado para loopback. Usa esa configuración explícita desde PowerShell en `backend`:

```powershell
& '%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe' vendor\phpunit\phpunit\phpunit --configuration phpunit.pgsql.xml --testdox
```

No reemplaces el PHP global ni uses Artisan `migrate` contra un entorno configurado por `.env`. La suite utiliza `RefreshDatabase` únicamente con la conexión forzada a la base local `navidad_solidaria_test`. No uses `phpunit.xml` para declarar compatibilidad PostgreSQL y no conectes pruebas locales a Supabase.
# Configuración adicional de datos personales

En cada entorno backend, define `PERSONAL_DATA_HMAC_KEY` y `DELIVERY_AUTHORIZATION_HMAC_KEY` con valores aleatorios distintos de al menos 32 bytes, almacenados solo en el gestor de secretos del entorno. No uses valores de PHPUnit ni los incluyas en `.env.example`, repositorio, logs o frontend. Mantén estas claves estables: la rotación de la clave de HMAC requiere un procedimiento planificado de reindexación. Los RUT cifrados dependen además de la `APP_KEY` existente; no la reemplaces para esta configuración.

Las pruebas PHPUnit establecen valores exclusivos para su proceso y fuerzan SQLite en memoria con `DB_URL` vacío. No ejecutes migraciones de desarrollo contra Supabase como sustituto de estas pruebas.
