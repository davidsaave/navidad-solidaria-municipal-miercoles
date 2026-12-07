# E1.1 — Actualización de la demostración local

La demostración local responde en http://127.0.0.1:5175/login. Ejecuta scripts/demo/Start.ps1 para iniciarla y abrir Chrome. Usa scripts/demo/Stop.ps1 para detener los servicios. En la lista de scripts/demo/Account.ps1 figuran las tres cuentas de prueba. El argumento -Account N -Field Password copia la credencial al portapapeles tras confirmación y la retira después de 30 segundos si el valor sigue allí.

## Estado, respaldo y migraciones

El destino se verificó por conexión efectiva de Laravel y por identidad de PostgreSQL. La base era navidad_solidaria_demo en 127.0.0.1:56455, con 42 tablas y 29 migraciones. El SHA-256 del ZIP E1 coincidió con su verificador. El código de las dos migraciones coincidió con el inventario del paquete.

El respaldo previo E11-pre-ffc85e72510241d49fab1458c65df0d6 permanece bajo LocalAppData/NavidadSolidaria-D5. Incluye el volcado completo, evidencias privadas, archivos de credenciales protegidos con DPAPI y copia del diario institucional. Se verificaron los hashes del manifiesto. Una restauración desechable reprodujo las huellas de las 19 tablas comparadas y las evidencias privadas. Las dos migraciones se ensayaron allí antes de aplicarse a la demostración. El runtime anterior de Laravel quedó preservado junto al respaldo. El diario operativo y sus controles mantuvieron su ubicación y sus archivos se cotejaron tras el cambio.

- 2026_11_29_000001_allow_central_inventory_and_uncategorized_toys permite categoría opcional y protege el saldo central por juguete.
- 2026_11_29_000002_assign_deliverers_to_delivery_points agrega la asignación territorial con clave foránea validada.

La demostración quedó con 42 tablas y 31 migraciones. Se verificaron 30 saldos con 110 unidades físicas, 30 reservadas y 80 disponibles, además de 70 asignaciones de juguetes, 41 entregas históricas, una evidencia fotográfica y 102 inscripciones. La huella de los usuarios, incluida la información de autenticación, coincidió antes y después de migrar. El nuevo campo territorial quedó vacío para las cuentas históricas. La bodega central quedó vacía y el stock histórico permaneció en sus puntos.

## Cuentas y transición

| ID | Nombre | Rol | Estado | Rol recomendado y motivo |
| --- | --- | --- | --- | --- |
| 3 | Cuenta D5 3 | Coordinador | Activa, inicio habilitado | Encargado si registra beneficiarios. Los permisos históricos amplios no acreditan una función administrativa. |
| 4 | Cuenta D5 4 | Coordinador | Activa, inicio habilitado | Encargado si registra beneficiarios. Los permisos históricos amplios no acreditan una función administrativa. |
| 11 | nicolas | Coordinador | Activa, inicio habilitado | Encargado si registra beneficiarios. Su función específica requiere confirmación antes de cambiar accesos. |

Las tres cuentas tenían los mismos permisos efectivos comprobados: audit.view, campaign_registrations.create, campaign_registrations.view, campaigns.manage, campaigns.view, children.create, children.directory.view, children.update, children.view, deliveries.evidence.download, deliveries.receipts.view, deliveries.register, delivery_points.manage, delivery_points.view, inventory.manage, purchases.manage, reports.view, sectors.manage, sectors.view y users.view. La concesión histórica purchases.manage permanece registrada y las rutas de compras están retiradas. Por decisión del propietario las tres cuentas conservan Coordinador.

Las cuentas Entregador 7 y 8 permanecen activas con el punto sin asignar. Pueden iniciar sesión y el flujo territorial queda bloqueado hasta una asignación individual autorizada.

| Opción de Account.ps1 | ID | Rol | Correo sintético | Punto |
| --- | --- | --- | --- | --- |
| 1 | 1 | Administrador | d5-1@example.test | — |
| 2 | 5 | Encargado | d5-5@example.test | — |
| 3 | 15 | Entregador | entregador-e11@example.test | 1 |

Se reutilizaron las dos primeras cuentas sin cambiar sus credenciales ni permisos. La tercera se creó, aprobó individualmente y activó por los servicios normales de Laravel. Su catálogo de acceso se guarda mediante DPAPI.

## Validación final

- PHPUnit completo aprobó 137 pruebas y 1.666 aserciones, igual que E1. Incluye concurrencia y escenarios de alta y activación, campañas, solicitudes, inventario, entregas, privacidad de evidencias, aislamiento territorial y reversión.
- D6.1 tenía 131 pruebas y 1.819 aserciones. La diferencia es de seis pruebas más y 153 aserciones menos. Los escenarios de creación y edición comercial y de autorizaciones fueron sustituidos por comprobaciones de bloqueo HTTP y conservación histórica. Se mantuvo cobertura de controles de seguridad y se añadió cobertura del alcance por punto.
- Se ejecutaron 31 comprobaciones HTTP contra una restauración desechable de la demostración actualizada. Chrome real verificó Administrador en escritorio, Encargado en tablet y Entregador en móvil.
- Pint, Oxlint, TypeScript y la compilación de React finalizaron correctamente.
- Se ejecutaron Start.ps1, Stop.ps1 y un segundo arranque. Se verificó el módulo E1 servido por Vite, se obtuvo HTTP 200 en /login y se comprobó que Chrome abrió con un perfil específico de E1.1. Las escrituras de validación funcional se hicieron en copias desechables.

Archivos modificados: scripts/demo/Start.ps1, scripts/demo/Stop.ps1, scripts/demo/Account.ps1, scripts/demo/Validate.mjs, scripts/demo/Fixture.php, README.md, docs/guia-instalacion.md y este informe. El paquete E1.1 se entrega por separado. La demostración usa PostgreSQL local y backend/.env permaneció intacto.
