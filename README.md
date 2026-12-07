# Navidad Solidaria Municipal

Sistema municipal para registrar niños de 1 a 10 años y coordinar la entrega de juguetes.

## Arquitectura

- Frontend: React 19, TypeScript y Bootstrap 5.3.
- Backend: Laravel 13, API REST JSON y Eloquent.
- Base de datos: PostgreSQL. Supabase es el destino remoto previsto. Laravel es el único componente de la aplicación que accede a la base de datos.
- Autenticación: Laravel Sanctum mediante cookies HttpOnly y sesiones stateful.
- Autorización: Spatie Laravel Permission con el guard `web`.

La SPA usa Axios con cookies y CSRF. No usa tokens de autenticación en `localStorage` ni se conecta directamente a Supabase. No hace falta instalar MySQL local.

## Carpetas

- `frontend/`: aplicación React.
- `backend/`: API y lógica Laravel.
- `docs/`: arquitectura, instalación, pruebas y seguridad del módulo.
- `AGENTS.md`: reglas permanentes para trabajar en el repositorio.

## Instalación

Sigue la [guía de instalación en Windows](docs/guia-instalacion.md) y selecciona el entorno correspondiente.


## Documentación de entrega

- [Correcciones y validación de entregas E1.3.1](docs/correcciones-e1-3-1.md)

- [Programación de entregas E1.3 y demostración desechable](docs/programacion-entregas-e1-3.md)

- [Manual de usuario](docs/manual-usuario.md) · [PDF](docs/manual-usuario.pdf)
- [Manual técnico](docs/manual-tecnico.md) · [PDF](docs/manual-tecnico.pdf)
- [Guía de instalación](docs/guia-instalacion.md) · [PDF](docs/guia-instalacion.pdf)
- [Seguridad y mantenimiento](docs/manual-seguridad-mantenimiento.md)
- [Informe y paquete local de entrega](docs/entrega-final-d6.md)
- [Rediseño visual y capturas comparativas](docs/rediseno-visual.md)
- [Creación y activación de usuarios](docs/correccion-creacion-usuarios-d6-2.md)
## Presupuesto y entornos

El desarrollo y las pruebas tienen un presupuesto permanente de **$0 CLP**. Las pruebas utilizan PostgreSQL local desechable. La demostración utiliza un clúster local persistente independiente. Supabase se mantiene en el plan Free para usos autorizados dentro de sus límites. La preparación del ensayo AWS queda suspendida. Una demostración con datos sintéticos y la autorización para producción institucional son entregas distintas. [Estrategia de costo cero](docs/estrategia-costo-cero-d4-8-2.md)

## Estado del módulo

Los módulos funcionales y los controles de activación y recuperación administrativa han pasado ensayos locales. El inventario validado es de 42 tablas y 29 migraciones en PostgreSQL local. La preparación y aplicación al destino institucional requieren autorización propia. [Validación integral](docs/validacion-integral-d4-7-3.md) · [Correcciones de seguridad](docs/correcciones-seguridad-d4-7-4.md)

El mailer local está configurado con `log`; no se ha verificado entrega real de correos. No uses esa configuración para producción.

## Demostración local

Desde la raíz del proyecto en Windows, inicia la base persistente de demostración, Laravel, React y Chrome con este comando.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\demo\Start.ps1
```

La aplicación abre en http://127.0.0.1:5175. Ejecuta `scripts/demo/Account.ps1` para consultar las cuentas sintéticas y `scripts/demo/Stop.ps1` para detener los servicios. La guía incluye la entrega segura de credenciales, el recorrido y el procedimiento separado de restablecimiento. [Demostración local D5](docs/demostracion-local-d5.md)

D5.5 está validado con 11 cuentas sintéticas. Inicia la demostración con el comando anterior y consulta las cuentas con `Account.ps1`. Los servicios quedaron detenidos al terminar la validación. [Informe D5.5](docs/actualizacion-demostracion-d5-5.md)


Consulta el [informe de cierre D5.1](docs/validacion-final-demostracion-d5-1.md) para revisar la regresión PostgreSQL, el arranque y el restablecimiento desechable.


El [informe de cierre D5.2](docs/cierre-demostracion-d5-2.md) documenta la corrección de C2, la diferencia de PHPUnit y la prueba desechable del testigo monotónico.

## Simplificación E1 en validación

El código de E1 incorpora bodega central, altas de juguetes con tres campos, distribución auditada, solicitudes y entregas por punto. Las migraciones E1 están autorizadas para bases desechables. Consulta el estado de las pruebas y de la transición histórica en [Simplificación funcional E1](docs/simplificacion-funcional-e1.md).

## Demostración persistente E1.3.1

Usa http://127.0.0.1:5175/login para las pruebas manuales persistentes. Start.ps1 y Stop.ps1 reutilizan el clúster local y su directorio de datos. Los registros existentes se conservan entre arranques. La demostración de 5189 es un entorno desechable independiente. [Actualización E2.1](docs/actualizacion-persistente-e2-1.md)

## Demostración local E1.1

Antes de E2.1, la demostración de este equipo usaba el esquema E1.1. Los scripts Start.ps1, Account.ps1 y Stop.ps1 permiten iniciar, consultar las cuentas y detener los servicios. La validación funcional se ejecuta en copias desechables. [Informe de actualización](docs/actualizacion-demostracion-e1-1.md).
