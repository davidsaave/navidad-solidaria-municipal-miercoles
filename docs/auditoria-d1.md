# Auditoría D1

**Fecha:** 23 de noviembre de 2026. **Alcance:** pruebas locales con rollback, Chrome C1–C5 y verificaciones estáticas y de compilación.

## Identidad y protección de los datos

- Antes de las pruebas con base de datos y del inicio de servidores, comprobé la configuración efectiva de Laravel con los valores forzados de `backend/phpunit.pgsql.xml`. PostgreSQL confirmó en una consulta de solo lectura el servidor `127.0.0.1:5432`, la base y el rol `navidad_solidaria_test` y la versión 17.12. Verifiqué que la conexión no tuviera URL ni destinos separados de lectura o escritura. El arnés de Chrome repite la comprobación antes de preparar y limpiar cada escenario.
- Revisé la inicialización, los traits y las rutas de escritura y limpieza de las suites. Las cinco suites Feature seleccionadas usan `DatabaseTransactions` con fixtures ficticios y revierten la transacción de cada prueba, incluidos los cambios del seeder de permisos. Los escenarios Chrome usan marcas aleatorias, correos `@example.test` y limpieza acotada a los identificadores de cada ejecución. Los perfiles, archivos de prueba y salidas de compilación se dirigieron a ubicaciones temporales.
- Comparé huellas SHA-256 de todas las filas de las 38 tablas del esquema `public`, en transacciones de solo lectura y sin reproducir contenido. Las huellas coincidieron con la línea base después de cada suite Feature ejecutada. PostgreSQL puede avanzar secuencias de identificadores durante las inserciones aunque las filas se reviertan o se eliminen. La comparación cubre las filas.
- La ejecución no incluyó conexiones a Supabase, migraciones, cambios de código, instalaciones, commits ni publicaciones. `backend/.env` quedó intacto. El único archivo entregado al proyecto es `docs/auditoria-d1.md`.

## PHPUnit

| Suite | Pruebas | Aserciones | Resultado |
| --- | ---: | ---: | --- |
| Unit | 9 | 30 | Pasó |
| `CampaignManagementTest` | 16 | 365 | Pasó |
| `InventoryApiTest` | 6 | 137 | Pasó |
| `PurchaseApiTest` | 8 | 165 | Pasó |
| `DeliveryWorkflowIntegrationTest` | 16 | 291 | Pasó |
| `ReportingTest` | 11 | 134 | Pasó |
| `Feature/ExampleTest` (ruta raíz, sin escrituras) | 1 | 1 | Pasó |
| **Total** | **67** | **1123** | **Pasó** |

PHP 8.4.27 y PHPUnit 12.5.44. Ejecuté `vendor/phpunit/phpunit/phpunit -c phpunit.pgsql.xml --do-not-cache-result` con `--testsuite Unit` o con la ruta exacta de cada archivo Feature.

- **Omitidas por `RefreshDatabase`:** `AuthTest`, `InventoryServiceTest`, `PersonalDataAndAuditIntegrationTest` y `UserAdministrationTest`. El trait puede ejecutar `migrate:fresh` durante la preparación.
- **Omitida por escrituras confirmadas:** `PostgresConcurrencyTest` prepara datos y sincroniza permisos fuera del rollback de las pruebas Feature. Sus procesos independientes confirman transacciones y la limpieza de fixtures no revierte los cambios del seeder sobre la matriz preexistente.

## Chrome C1–C5

**C1 omitida.** La preparación exige que `activity_logs` esté vacía. La comprobación inicial encontró una entrada preexistente. Ejecutar el escenario requeriría otro entorno preparado o modificar esa precondición.

El primer intento de C2 se bloqueó tras abrir DevTools dentro del sandbox. Detuve los procesos de ese intento y apliqué la rutina de limpieza de C2 con su marca y sus cuatro correos de prueba, previa comprobación de la identidad local. Las huellas de las 38 tablas volvieron a coincidir con la línea base. Reinicié la ejecución de navegador fuera del sandbox con autorización y Chrome 157.0.8103.79 sin interfaz.

| Suite | Resultado | Cobertura observada |
| --- | --- | --- |
| C1 | Omitida | Precondición de base vacía incumplida. |
| C2 | Pasó, salida 0 | Catálogo, fotos autenticadas, inventario, movimientos, bajas, cuatro roles y diseño móvil. |
| C3 | Pasó, salida 0 | Proveedores, costos brutos, compras, recepciones parciales y sus efectos en inventario, permisos y diseño adaptable. |
| C4 | Pasó, salida 0 | Asignación, reservas, entrega a apoderados, comprobante privado, anulación por dos usuarios y autorizaciones de terceros. El vencimiento emitido y el persistido coincidieron. |
| C5 | Pasó, salida 0 | Cambio de campaña, gráficos, ocho reportes, filtros, paginación, errores, exportaciones CSV/XLSX y acceso por rol. |

Las cuatro ejecuciones completadas informaron que retiraron sus datos ficticios. La comparación posterior a cada suite confirmó que las filas de las 38 tablas coincidían con la línea base.

## Lint y build

| Verificación | Resultado observado |
| --- | --- |
| Frontend `npm.cmd run lint` | Pasó. Oxlint salió con código 0 y sin diagnósticos. |
| Frontend TypeScript `tsc -b` y Vite `build` | Pasó. Vite 8.3.8 procesó 106 módulos. Avisó que el directorio temporal externo no se vaciaría. |
| Backend `php -l` | Pasó en los 127 archivos de `app`, `routes`, `database` y `tests`. |
| Backend `php vendor/bin/pint --test` | Falló por `no_unused_imports` en `backend/tests/Feature/PersonalDataAndAuditIntegrationTest.php`. |
