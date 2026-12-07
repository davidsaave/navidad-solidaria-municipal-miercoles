# Navidad Solidaria Municipal

Sistema web para organizar una campaña municipal de entrega de juguetes a niños y niñas de 1 a 10 años: inscripción de beneficiarios, validación municipal, inventario, asignación de juguetes, entrega con firma y comprobante, y reportes.

Proyecto Integrado (TIHI43) · INACAP Sede Santiago Sur.

## Arquitectura

| Capa | Tecnología |
| --- | --- |
| Frontend (`frontend/`) | React 19, TypeScript, Vite y Bootstrap 5.3 |
| Backend (`backend/`) | Laravel 13 (PHP 8.4), API REST con respuestas JSON y Eloquent |
| Base de datos | PostgreSQL 17 (en producción, Supabase) |
| Autenticación | Laravel Sanctum con sesión por cookie HttpOnly y protección CSRF |
| Autorización | Spatie Laravel Permission: roles Administrador, Encargado y Entregador |

El frontend solo se comunica con la API de Laravel. Nunca se conecta directamente a la base de datos.

## Carpetas

| Ruta | Contenido |
| --- | --- |
| `backend/` | API Laravel: controladores, servicios, modelos, migraciones, seeders y pruebas PHPUnit |
| `frontend/` | Aplicación React |
| `deploy/` y `Dockerfile` | Imagen Apache para desplegar en un servidor o en Render |
| `docs/` | Arquitectura, manuales y guías |
| `scripts/` | Pruebas automatizadas, generación de evidencias y utilidades |

## Requisitos

- PHP 8.4 con las extensiones `pdo_pgsql`, `mbstring`, `openssl`, `gd`, `sodium`, `fileinfo` y `xml`.
- Composer 2.
- Node.js y npm. El proyecto se validó con Node.js 26.13.1 y npm 11.20.0.
- PostgreSQL 17 (servidor local o remoto) con el cliente `psql`.

Comprueba las versiones con `php -v`, `composer --version`, `node --version`, `npm --version` y `psql --version`.

## Instalación paso a paso

Los comandos están escritos para PowerShell en Windows. En Linux o macOS usa `cp` en lugar de `Copy-Item`.

### 1. Base de datos

Elige **una** de las dos opciones. No combines ambas sobre la misma base.

**Opción A: script SQL de la entrega (incluye datos de prueba).** Usa el archivo `Base_de_datos.sql` de la carpeta `01_Sistema` de la entrega:

```powershell
createdb -U postgres navidad_solidaria
psql -U postgres -d navidad_solidaria -v ON_ERROR_STOP=1 -f Base_de_datos.sql
```

El script crea las 48 tablas con sus llaves y restricciones, registra las migraciones como aplicadas y carga roles, permisos y datos ficticios (3 sectores, 3 puntos de entrega, 1 campaña abierta, 4 juguetes y 6 inscripciones).

**Opción B: migraciones de Laravel (base vacía).** Crea la base con `createdb` y, después de configurar el backend (paso 2), ejecuta:

```powershell
php artisan migrate
php artisan db:seed --class=RolePermissionSeeder
```

### 2. Backend

```powershell
cd backend
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Edita `backend/.env` con los datos de tu base y de la aplicación:

```dotenv
APP_URL=http://localhost:5173
FRONTEND_URL=http://localhost:5173
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=navidad_solidaria
DB_USERNAME=postgres
DB_PASSWORD=tu_contraseña
DB_SSLMODE=disable
```

Usa `DB_SSLMODE=require` cuando la base sea remota, como en Supabase.

Genera dos claves aleatorias distintas para `PERSONAL_DATA_HMAC_KEY` y `DELIVERY_AUTHORIZATION_HMAC_KEY`. Ejecuta este comando dos veces y copia cada resultado en su variable:

```powershell
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

No compartas ni subas a Git el archivo `.env`.

### 3. Primera cuenta de Administrador (entorno local)

```powershell
php artisan tinker
```

Dentro de `tinker`, escribe estas líneas con el correo y la contraseña que quieras usar:

```php
$u = App\Models\User::create(['name' => 'Administrador', 'email' => 'admin@ejemplo.cl', 'password' => 'Cambia.Esta.Clave1']);
$u->forceFill(['is_active' => true, 'activation_review_required' => false])->save();
$u->assignRole('Administrador');
exit
```

Las demás cuentas (Encargado y Entregador) se crean desde la pantalla **Usuarios** del Administrador.

### 4. Frontend

```powershell
cd ..\frontend
npm ci
Copy-Item .env.example .env
```

`VITE_BACKEND_URL` indica dónde escucha Laravel (por defecto, `http://127.0.0.1:8000`). Deja `VITE_API_BASE_URL` vacío: Vite reenvía `/api` y `/sanctum` al backend.

### 5. Ejecutar

Abre dos terminales:

```powershell
# Terminal 1, en backend/
php artisan serve --host=127.0.0.1 --port=8000

# Terminal 2, en frontend/
npm run dev
```

Abre http://localhost:5173 e inicia sesión con la cuenta de Administrador.

Para producción, compila el frontend con `npm run build` y sirve Laravel por HTTPS. El `Dockerfile` y la carpeta `deploy/` contienen una configuración de Apache lista para usar.

## Pruebas

| Prueba | Comando |
| --- | --- |
| Backend (PHPUnit sobre una base PostgreSQL de pruebas) | `php vendor/bin/phpunit -c phpunit.pgsql.xml` en `backend/`, después de ajustar en ese archivo la base de pruebas |
| Estilo del código PHP | `vendor/bin/pint --test` en `backend/` |
| Tipos y análisis del frontend | `npx tsc -b` y `npm run lint` en `frontend/` |
| Recorrido automático en Chrome | `scripts/test/Run-E2E.ps1` |

Los scripts de `scripts/test/` usan un clúster PostgreSQL local desechable y nunca la base de producción.

## Documentación

- [Arquitectura](docs/arquitectura.md)
- [Guía de instalación detallada](docs/guia-instalacion.md)
- [Manual de usuario](docs/manual-usuario.md)
- [Manual técnico](docs/manual-tecnico.md)
- [Pruebas](docs/pruebas.md)
- [Seguridad y mantenimiento](docs/manual-seguridad-mantenimiento.md)

## Seguridad

- Los RUT y los datos de contacto se guardan cifrados. Las búsquedas por RUT usan HMAC.
- Cada endpoint de la API valida los datos de entrada y comprueba el rol del usuario.
- Las firmas y fotografías de las entregas solo se descargan a través de Laravel, nunca con URL públicas.
- Los archivos `.env` y las claves quedan fuera del repositorio. Solo se versionan las plantillas `.env.example`.
