# Pruebas del módulo de usuarios y acceso

> Los resultados de 2026-11-18 más abajo son un registro histórico de una ejecución anterior en SQLite y no describen el entorno actual. La suite vigente para pruebas Feature es PostgreSQL local mediante `phpunit.pgsql.xml`.

## Cobertura añadida

- Cookie CSRF disponible; login correcto/incorrecto e inactividad; `/api/me`; cierre de sesión; recuperación con respuesta que no revela si existe una cuenta; token de reset inválido.
- Alta de usuario sin devolver contraseña; prohibición de asignación de roles a no administradores y autoasignación; protección del último administrador en desactivación y cambio de roles; rol Administrador protegido; límites de paginación.
- Catálogo: nombres de roles y permisos consistentes; permisos administrativos solo para Administrador en la matriz base.

El registro inicial de este documento se hizo con PHPUnit SQLite. Las pruebas Feature actuales usan `RefreshDatabase` y deben ejecutarse con la configuración PHPUnit PostgreSQL local descrita al final. Ninguna configuración de prueba debe apuntar a Supabase.

## Ejecución segura

Desde `backend`:

```powershell
vendor\bin\phpunit tests\Unit
vendor\bin\phpunit
```

Para pruebas PostgreSQL no uses estos comandos genéricos sin configuración dedicada; sigue el comando del apartado actual.

No se ejecutarán migraciones manuales ni seeders sobre Supabase como parte de las pruebas. `RefreshDatabase` solo se autoriza en la base local definida por `phpunit.pgsql.xml`.

## Registro de resultados

| Fecha y entorno | Comando | Resultado esperado | Resultado observado | Evidencia sanitizada | Estado |
| --- | --- | --- | --- | --- | --- |
| 2026-11-18, PHP 8.4.27 | `vendor\bin\phpunit tests\Unit` | Unit sin conexión a DB | OK: 7 pruebas, 26 assertions | Salida PHPUnit sin datos sensibles | Pasó |
| 2026-11-18, PHPUnit con `sqlite/:memory:` forzado | `vendor\bin\phpunit tests\Feature` | Suite Feature aislada | 16 errores antes de assertions: `could not find driver` al inicializar SQLite | `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `DB_URL` vacío, `SESSION_DRIVER=array` | Bloqueada: falta `pdo_sqlite` |
| 2026-11-18, Node 26.13.1 | `npm run build` en `frontend` | Compilación TypeScript y bundle Vite | Build completado | Salida de Vite | Pasó |
| 2026-11-18, Node 26.13.1 | `npm run lint` en `frontend` | Sin errores Oxlint | Sin errores ni advertencias | Salida Oxlint | Pasó |

Registra salidas reales. No adjuntes `.env`, contraseñas, cookies, tokens de reset ni datos personales de menores o usuarios.

## Resultado actual C1 (2026-11-20)

La suite completa se ejecutó con PHP 8.4.27 y `backend/phpunit.pgsql.xml`, que fuerza loopback y la base `navidad_solidaria_test`.

| Validación | Resultado esperado | Resultado observado | Estado |
| --- | --- | --- | --- |
| PHPUnit C1 dirigido | Flujos de campañas/ubicaciones/inscripciones, historial de apoderados, duplicidad y permisos pasan | 9 pruebas, 99 aserciones; OK | PASS |
| PHPUnit completo | Todas las pruebas pasan con PostgreSQL local | 58 pruebas, 440 aserciones; OK | PASS |
| Laravel Pint (`--test`) | PHP conforme al estilo | Passed | PASS |
| PHP syntax (archivos PHP de `app`, `routes`, `database` y `tests`) | Sin errores de sintaxis | 110 archivos, 0 fallos | PASS |
| Composer validate (`--no-check-publish`) | `composer.json` válido | `./composer.json is valid` | PASS |
| ESLint/Oxlint | Sin errores | 0 errores; 6 advertencias de hooks en cargas asíncronas de `CampaignPages.tsx` | PASS con advertencias |
| Build React (`npm.cmd run build`) | TypeScript y Vite completan | 94 módulos, build completado | PASS |

Comando PHPUnit ejecutado desde `backend`:

```powershell
& '%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe' vendor\phpunit\phpunit\phpunit --configuration phpunit.pgsql.xml --testdox
```

Las pruebas no validan que React se comporte en un navegador real. Tampoco validan despliegue, Data API, RLS ni grants de Supabase; no se conectó a Supabase.

## E3.6 · XLSX y rendición

La suite de reportes verifica las fronteras 0, 1, 9.999, 10.000, 10.001 y 13.500 con lectura ZIP y XML independiente. La regresión emplea PostgreSQL desechable verificado. El informe contiene resultados, ejemplos y métricas. [Pruebas E3.6](reportes-excel-rendicion-e3-6.md#verificación-y-cumplimiento)
