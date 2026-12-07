# D4.7.2 — Recuperación administrativa segura mediante CLI

**Actualización D4.7.4.** Ambos comandos de escritura requieren un diario independiente y el campo de confianza `ledger_id`. Consulta el procedimiento actualizado antes de aprovisionar el entorno. [Consumo independiente y conciliación](correcciones-seguridad-d4-7-4.md)

**Actualización D4.7.3.** Los recuentos de este informe corresponden al ensayo de su etapa. El inventario local vigente es de 41 tablas y 28 migraciones, con 25 pendientes desde la base sintética de tres entradas. La validación integral documenta dos bloqueos para producción. [Resultados D4.7.3](validacion-integral-d4-7-3.md)

**Fecha** · 24 de noviembre de 2026  
**Estado** · Implementación local validada con claves efímeras y cuentas sintéticas

## Arquitectura y controles

La aprobación del propietario se verifica con **Ed25519** mediante PHP Sodium y libsodium. En Windows se comprobó PHP 8.4.27 con libsodium 1.0.22. El módulo venía incluido y se habilitó para las pruebas con `php -d extension=sodium`. Sin Sodium, ambos comandos rechazan la operación. Las claves privadas de prueba se generaron en memoria. La clave privada institucional debe permanecer fuera de Laravel, Supabase, el servidor de aplicación y el repositorio.

El verificador vincula la firma con el expediente, la clave firmante, la instalación, el entorno y la operación. El UUID de la instalación debe coincidir en el expediente, el archivo de confianza y el registro persistente de la base. La confirmación interactiva es un paso adicional. Ambos comandos carecen de opciones para reemplazar la clave pública u omitir los controles con `--force`.

| Comando | Requisitos y resultado |
| --- | --- |
| `php artisan app:admin:create-first RUTA_EXPEDIENTE` | Requiere registro `initial` aprovisionado por el custodio, roles sembrados y ausencia de usuarios y eventos de auditoría. Solicita nombre, correo y contraseña oculta. Verifica la identidad firmada, crea la cuenta nominativa con el rol fijo Administrador, registra la aprobación limitada en el tiempo y cambia el registro a `established`. |
| `php artisan app:admin:recover RUTA_EXPEDIENTE` | Requiere registro `established`, cero administradores elegibles y un titular existente con el rol Administrador. Comprueba su identidad y facultades contra el expediente, solicita una contraseña nueva y conserva las asignaciones existentes. Revoca la aprobación anterior si seguía sin revocar y registra la decisión institucional nueva con vencimiento. |

Ambos comandos serializan las mutaciones con el bloqueo del rol Administrador y el registro de instalación. La recuperación bloquea además al usuario. La firma, vigencia y revocación se vuelven a comprobar durante la transacción. La creación o habilitación, el consumo único, la decisión individual y el evento de auditoría se confirman juntos. La atribución del firmante se guarda en la autorización institucional enlazada desde la aprobación. El actor interno del evento queda vacío porque el propietario firma fuera de la aplicación. La identidad del operador debe quedar en el registro del sistema de ejecución restringida.

La recuperación rota la contraseña y el token de recuerdo y elimina las sesiones y tokens de restablecimiento del titular. Exige que dichos almacenes estén en la conexión transaccional de Laravel. Una generación persistente invalida la sesión aunque una petición en curso vuelva a escribir su fila después de eliminarla. El nuevo acceso requiere autenticación con la contraseña nueva. El inicio de sesión y el restablecimiento adquieren el bloqueo del usuario al validar las credenciales, de modo que una actualización concurrente no restaure credenciales previas. La cuenta recuperada conserva la exigencia de aprobación y pierde acceso al llegar exactamente al vencimiento.

## Formato del expediente v1

El archivo es un objeto JSON con `payload` y `signature`, ambos en Base64 estándar con relleno. La firma Ed25519 separada cubre exactamente los bytes UTF-8 decodificados de `payload`. El payload es JSON compacto, con Unicode y barras sin escapar, tipos JSON estrictos y los siguientes campos en este orden:

| Campo | Contenido |
| --- | --- |
| `version` | Entero `1`. |
| `authorization_id` | UUID en minúsculas, único por decisión. |
| `key_id` | Identificador de la clave del propietario o delegado. |
| `installation_id`, `environment` | UUID en minúsculas y entorno exacto del destino. |
| `operation` | `bootstrap` o `recover`. |
| `account_id` | `null` para el arranque o ID entero positivo para recuperar. |
| `identity_sha256` | SHA-256 en hex minúscula del JSON compacto `[id,nombre,correo,roles,permisosDirectos]`, con Unicode y barras sin escapar. Roles ordenados por byte en UTF-8. Los permisos directos se expresan como `guard:nombre` y también se ordenan por byte. En el arranque son `[null,nombre,correo,["Administrador"],[]]`. El nombre y el correo deben coincidir con los almacenados o los introducidos para creación. |
| `identity_reference` | Referencia opaca a la verificación hecha por un revisor independiente. |
| `reason` | `initial_setup` para el arranque, o `continuity_loss` o `credential_incident` para recuperación. |
| `issued_at`, `authorization_expires_at`, `approval_expires_at` | Instantes UTC con segundos y sufijo `Z` (`YYYY-MM-DDTHH:mm:ssZ`). El expediente admite una ventana de hasta 24 horas desde la emisión. El vencimiento de la aprobación debe ser igual o posterior al del expediente. |

El UUID de autorización se guarda con una clave primaria para impedir su consumo repetido. El registro conserva la huella del payload, referencias mínimas y marcas de tiempo. Los documentos y secretos de autenticación quedan fuera de la bitácora. La referencia de identidad acredita que el propietario la incluyó en su decisión firmada. La verificación humana corresponde al revisor independiente.

## Aprovisionamiento y procedimiento

1. El custodio verifica el destino y el historial administrativo. Registra una fila con `singleton=true`, un UUID propio del destino, su entorno y estado `initial` solamente si acredita que es una instalación nueva. Para una instalación histórica usa `established` tras revisar su origen. Una base sin fila queda cerrada a ambos comandos. La migración deja la tabla vacía. El custodio también debe verificar que una copia o restauración preserve la clasificación y no pueda reutilizar el UUID de otro entorno.
2. Mediante un canal independiente, el custodio coteja la huella de la clave pública institucional y aprovisiona un archivo regular `institutional-trust.json` en `C:/ProgramData/NavidadSolidaria/` en Windows o `/etc/navidad-solidaria/` en otros sistemas. Su JSON contiene `installation_id`, `environment`, `keys` como mapa de ID a clave pública de 32 bytes en Base64, `revoked_authorizations` como lista de UUID y `valid_until` en UTC. La cuenta de ejecución tiene lectura. La escritura del archivo y sus directorios corresponde exclusivamente al custodio. No se aprovisionó confianza real en esta etapa.
3. Un revisor independiente verifica la identidad del titular, sus funciones y el canal para entregarle las credenciales. El propietario o delegado firma el expediente fuera del servidor. El operador recibe autorización temporal para el comando concreto con un entorno controlado. Ese acceso debe impedirle cambiar código, entorno, archivo de confianza o base, y debe conservar la identidad del operador vinculada al UUID del expediente.
4. El operador ejecuta el comando correspondiente con la ruta del expediente, confirma la operación y se establece la contraseña mediante el prompt oculto. Un verificador comprueba el ingreso nuevo, el rechazo de sesiones anteriores, el vencimiento y el asiento de auditoría. Revoca el acceso operativo temporal al finalizar.

### Rotación, revocación y límites

Aprovisionar la siguiente clave con un ID nuevo y retirar la anterior al cerrar su ventana autorizada. Si una clave se compromete, retirar su ID inmediatamente y revisar las decisiones ya consumidas. Para revocar un expediente que aún no se haya usado, incorporar su UUID a `revoked_authorizations` y reemplazar el archivo de confianza de forma atómica. El verificador comprueba la vigencia del archivo y vuelve a leerlo durante la transacción. El custodio debe usar una vigencia corta y verificar la distribución y la huella del archivo actualizado antes de permitir ejecutar el comando.

La revocación fuera de línea surte efecto en el destino cuando llega la actualización de confianza. Un destino aislado podría aceptar un expediente durante la vigencia de una copia anterior. La revocación de la clave o del expediente tampoco cancela automáticamente una aprobación ya consumida. Esa baja sigue el flujo administrativo o de incidente. Si el operador pudiera escribir el archivo de confianza, ejecutar PHP arbitrario o acceder de forma directa a la base con el rol de aplicación, el límite de confianza se perdería. Estos controles de custodia y el acceso restringido quedan pendientes de acreditar en producción. La generación de sesión protege peticiones posteriores y sesiones reescritas. Una petición que ya superó la autorización antes del incidente puede requerir aislamiento operativo.

## Archivos e inventario

- `backend/app/Services/InstitutionalAuthorization.php` y `InstitutionalAdministration.php` implementan la validación y la transacción.
- `backend/app/Console/Commands/CreateFirstAdmin.php`, `RecoverAdministrator.php` e `InstitutionalAdminCommand.php` implementan los comandos y su interacción. `backend/bootstrap/app.php` registra las entradas.
- `backend/app/Models/User.php`, `backend/app/Http/Controllers/Api/AuthController.php` y `backend/app/Http/Middleware/EnsureActiveUser.php` aplican la generación de sesión y serializan la validación de credenciales.
- `backend/database/migrations/2026_11_24_000001_add_institutional_administration.php` crea `administration_installation` e `institutional_admin_authorizations`, añade la generación de sesión y permite atribuir cada aprobación a un único aprobador interno o institucional.
- `backend/tests/Feature/InstitutionalAdministrationTest.php` verifica firma, CLI, integridad, expiración y sesiones.
- `docs/instalacion.md` enlaza el nuevo procedimiento. Este informe registra el diseño y los resultados.

Inventario local verificado antes y después de la única migración nueva **39 → 41 tablas** y **27 → 28 migraciones**. Una reversión con registros de aprovisionamiento o autorizaciones consumidas requiere una estrategia que preserve evidencia y estado. El método de reversión rechaza ese caso.

## Verificación local

| Verificación | Resultado |
| --- | --- |
| PHPUnit 12.5.44, firma y administración institucional | **9 pruebas, 80 aserciones**. Incluye firma válida, contenido alterado, clave ajena o desconocida, ausencia de opción para sustituir la clave, expedientes vencidos, revocados, reutilizados, de otro entorno, instalación u operación, CLI de arranque y recuperación, cambios de identidad o rol, existencia de otro administrador, auditoría y reversión ante un fallo forzado de auditoría. |
| PHPUnit, renovación y continuidad D4.7.1 | **6 pruebas, 72 aserciones**. |
| PHPUnit, regresión seleccionada D4.6 | **96 pruebas, 1 311 aserciones**, incluida autenticación, administración de usuarios y activación individual. Las tres suites finales pasaron sin fallos, errores ni pruebas riesgosas. |
| Sesiones y zonas SQL | Se verificó la denegación de cookies antiguas reinsertadas, incluso sin el marcador de hash de contraseña de Sanctum, y el acceso con autenticación nueva. Los ensayos de vencimientos y de sesiones se ejecutaron con zonas de Katmandú y Ciudad de México. |
| Concurrencia real de arranque y recuperación | Dos procesos por operación, con expedientes distintos. `pg_stat_activity` confirmó dos conexiones esperando el bloqueo. En cada operación hubo un éxito, un rechazo, una aprobación, un consumo y un evento. El lanzador quedó en la copia temporal. |
| Pint | Verificación aprobada en los archivos PHP de la etapa. El frontend quedó fuera de las pruebas de build y lint porque esta etapa modificó el backend y la documentación. |

La comprobación reforzada de sesiones falló inicialmente porque el arnés interpretaba el contenido como serialización PHP y buscaba una clave plana. Tras usar el JSON y la estructura anidada de Laravel, se verificó el rechazo por la generación de sesión. Al cerrar se comprobaron cero usuarios sintéticos y se detuvo el clúster.

Se verificó la conexión efectiva con PostgreSQL 17.12, `127.0.0.1:56446`, base `navidad_d46_automated`, identificador de clúster `7711428122330037012` y escucha en loopback. La migración se ejecutó solo en ese clúster, con una copia de pruebas sin `.env`. Las pruebas emplearon únicamente cuentas y claves sintéticas. Los cambios restantes de operación y custodia requieren autorización antes de avanzar.
