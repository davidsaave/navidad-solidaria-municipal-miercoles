# Entrega técnica final D6

Navidad Solidaria Municipal reúne el registro de beneficiarios, postulación, campañas, compras, inventario, asignación, entrega, comprobantes, auditoría y reportes. La SPA React se comunica por REST con Laravel y PostgreSQL. El administrador tiene panel general y los funcionarios con permisos de postulación ven un portal limitado. Las solicitudes de rechazo se resuelven dentro del panel administrativo y no ajustan el inventario.

## Entregables

- [Manual de usuario](manual-usuario.md) y [PDF](manual-usuario.pdf).
- [Manual técnico](manual-tecnico.md) y [PDF](manual-tecnico.pdf).
- [Guía de instalación](guia-instalacion.md) y [PDF](guia-instalacion.pdf).
- [Manual de seguridad y mantenimiento](manual-seguridad-mantenimiento.md).
- [Diagrama de arquitectura](diagramas/arquitectura-d6.svg) y [diagrama entidad-relación](diagramas/entidad-relacion-d6.svg).
- Código fuente, README, AGENTS, manifiestos de dependencias, ejemplos de entorno, migraciones, pruebas y scripts.

## Validación

En D6 se verificaron 42 tablas y 29 migraciones mediante el catálogo PostgreSQL local, el historial aplicado y los archivos de migración. El catálogo REST deriva de route:list de Laravel. El cotejo final usa las pruebas observadas en D5.4 y D5.5 y no vuelve a ejecutar suites que escriben datos.

| Referencia | Resultado observado |
| --- | --- |
| PHPUnit en PostgreSQL 17 | 131 pruebas y 1.819 aserciones. |
| Chrome | C1–C5 y portales D5.3/D5.4 aprobados. Ocho combinaciones de permisos cubiertas en D5.4. |
| Demostración | 11 cuentas listadas, dos arranques y detenciones comprobados en D5.5. |
| Análisis y compilación | Pint, Oxlint, TypeScript y build de React aprobados. |

Los resultados se documentan en [D5.4](solicitudes-rechazo-d5-4.md) y [D5.5](actualizacion-demostracion-d5-5.md).

## Paquete local y apertura

Paquete local <carpeta-del-proyecto>/entrega-d6/Navidad-Solidaria-Municipal-D6.zip. Junto al ZIP quedan el inventario y el comprobante SHA-256. El ZIP también incluye el inventario de contenido. Los artefactos de desarrollo, credenciales, archivos privados operativos y respaldos se excluyen del ZIP.

Para abrir la demostración existente, desde la raíz del proyecto en PowerShell ejecuta powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\demo\Start.ps1 y abre http://127.0.0.1:5175. Usa Account.ps1 para listar las cuentas y Stop.ps1 al terminar. Revisa la [guía D5](demostracion-local-d5.md).

## Límites y requisitos abiertos

La entrega se validó para demostración local con datos sintéticos. La provisión institucional requiere autorización, controles de privilegios y exposición en Supabase, TLS, HTTPS, custodia independiente, respaldos institucionales y prueba de recuperación real. El servicio de correo de producción y el testigo en infraestructura institucional siguen pendientes. Consulta el [manual de seguridad](manual-seguridad-mantenimiento.md).

Costo adicional de **$0 CLP**. El paquete permanece local.
