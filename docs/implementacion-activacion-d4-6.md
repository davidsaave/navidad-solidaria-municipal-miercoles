# D4.6 — Activación individual de cuentas

**Actualización D4.7.3.** Los recuentos de este informe corresponden al ensayo de su etapa. El inventario local vigente es de 41 tablas y 28 migraciones, con 25 pendientes desde la base sintética de tres entradas. La validación integral documenta dos bloqueos para producción. [Resultados D4.7.3](validacion-integral-d4-7-3.md)

**Estado** · Corrección de D4.6.1 validada en el clúster desechable local. La sección 7 recoge el diagnóstico y las pruebas. La aplicación remota sigue sujeta a los controles de D4.5.

## 1. Archivos modificados

| Archivo | Cambio |
| --- | --- |
| `backend/database/migrations/2026_11_19_000001_add_is_active_to_users_table.php` | Default inactivo e identificación de las cuentas que ya existían al migrar. |
| `backend/database/migrations/2026_11_23_000001_create_user_activation_approvals_table.php` | Historial de aprobaciones. Ruta de transición para instalaciones que registraron la versión anterior de la migración inicial. |
| `backend/app/Models/User.php`, `backend/app/Models/UserActivationApproval.php` | Relación con la decisión más reciente, huella de identidad y roles y comprobación de acceso. |
| `backend/app/Services/AdminUserManager.php` | Aprobación y revocación con bloqueos transaccionales, validación por cuenta y protección del último administrador. |
| `backend/app/Http/Controllers/Api/UserController.php`, `backend/routes/api.php` | Endpoints individuales y validación de datos de revisión. |
| `backend/app/Http/Resources/UserResource.php` | Expone si se requiere revisión y la elegibilidad calculada para ingresar. Conserva el campo de estado operativo `is_active`. |
| `backend/app/Http/Controllers/Api/AuthController.php`, `backend/app/Http/Middleware/EnsureActiveUser.php` | Aplican la comprobación de elegibilidad al ingreso y a las rutas protegidas. |
| `backend/app/Console/Commands/CreateFirstAdmin.php` | Al determinar si ya hay un administrador activo, considera la elegibilidad para ingresar. |
| `backend/app/Support/ActivityEventCatalog.php` | Permite registrar aprobación, revocación y el ID de aprobación asociado a la activación. |
| `backend/database/factories/UserFactory.php`, `backend/tests/Feature/IndividualActivationTest.php` | La fábrica declara explícitamente el estado activo del fixture habitual. La suite nueva verifica el flujo y los casos límite. |
| `docs/implementacion-activacion-d4-6.md` | Este informe. El lanzador, los manifiestos y la configuración de pruebas quedaron en ubicaciones temporales. |

## 2. Cambios de esquema y política implementada

- La primera migración establece `is_active=false` para las cuentas existentes y fija ese default para futuras inserciones. La columna `activation_review_required` identifica las cuentas que ya existían. El default de esta marca se cambia a `false` dentro de la misma migración, de modo que las altas posteriores sigan el flujo de cuentas nuevas.
- La migración adicional crea `user_activation_approvals`, con FK a cuenta y aprobador. Mantiene versiones de las decisiones con referencia, fecha de vencimiento y revocación. Si el destino ya registró la versión anterior y carece de la marca, identifica las cuentas existentes como históricas y las deja inactivas. No vuelve a ejecutar ni anota la migración antigua.
- El servicio exige aprobación vigente y coherente para habilitar una cuenta histórica. La huella HMAC incluye ID, nombre, correo y roles. Cambiar la identidad, modificar roles o desactivar la cuenta desde la administración revoca la decisión anterior. Una aprobación no habilita el acceso por sí sola.
- Una nueva inserción que omita el estado queda inactiva. El alta administrativa existente es una acción explícita y autorizada que crea una cuenta activa con roles seleccionados. El primer administrador se aprovisiona por el comando interactivo existente, bajo autorización separada y con una identidad y contraseña elegidas para esa operación. No se incluyó una cuenta predeterminada ni credenciales fijas de producción.

## 3. Procedimiento de aprobación individual

1. Completar la revisión desde el inventario aprobado en D4.5. Preparar el identificador del usuario, nombre, correo normalizado, roles aprobados, referencia opaca del expediente y vencimiento UTC.
2. Un administrador activo autorizado distinto del titular registra la decisión en `PUT /api/users/{id}/activation-approval`. Envía `name`, `email`, `roles`, `reference` y `expires_at`. La aplicación compara contra la cuenta bloqueada dentro de la transacción y devuelve el ID de la aprobación. La cuenta permanece inactiva.
3. Tras confirmar la aprobación, habilitar exclusivamente esa cuenta con `PATCH /api/users/{id}/status` y `is_active=true`. Para revocar usar `DELETE /api/users/{id}/activation-approval`. La revocación deja la cuenta inactiva. Las operaciones no tienen entrada por lote.
4. Conciliar identificadores de aprobación y activación con `activity_logs` y el expediente restringido. La bitácora de aplicación registra el actor, la cuenta y el ID de la aprobación. El correo, la referencia del expediente y la huella de identidad quedan fuera de los metadatos de activación y revocación.

## 4. Ensayo de actualización e integridad

Se creó un clúster PostgreSQL **17.12** exclusivo en `127.0.0.1:56446`, identificador `7711428122330037012` y rol local `navidad_d46_local`. Se verificaron dirección, puerto, base, ambos usuarios de sesión, versión, directorio e identificador de clúster antes de operar. Laravel se ejecutó desde una copia temporal sin `.env`, con claves sintéticas. Ninguna de las bases existentes se utilizó.

| Base exclusiva | Verificación observada |
| --- | --- |
| `navidad_d46_upgrade` | Reproducción de nueve tablas, tres migraciones registradas y dos usuarios sintéticos. Aplicadas las **24 migraciones pendientes** en orden, incluida la nueva de aprobaciones. El estado final tuvo **39 tablas y 27 entradas de historial**. Ambos usuarios quedaron inactivos y marcados para revisión desde el primer grupo confirmado. Las huellas de sus columnas originales coincidieron después de cada grupo. La tabla de aprobaciones quedó vacía. |
| `navidad_d46_legacy` | Reproducción sintética del default anterior con la migración original ya anotada. Las 23 migraciones restantes, incluida la nueva, dejaron **39 tablas y 27 entradas**. Los dos usuarios quedaron inactivos y sus columnas originales conservaron sus huellas. |
| `navidad_d46_automated` | Base nueva separada para PHPUnit. Se verificó que estaba vacía antes del arranque. La configuración forzó esa base y solo permitió suites seleccionadas. |

El historial de los dos ensayos de actualización coincidió con el manifiesto en orden. Los nombres y hashes de los archivos de migración se verificaron en la copia de Laravel. Pint pasó sobre el backend y la comprobación de sintaxis pasó en los 14 archivos PHP tocados.

## 5. Resultado de PHPUnit y compatibilidad pendiente

Comando en la copia aislada: PHPUnit 12.5.44 con `--stop-on-failure --stop-on-error --fail-on-risky`. Resultado observado: **11 pruebas ejecutadas, 43 aserciones, 1 fallo**. La aprobación individual seguida de una activación separada pasó. La prueba siguiente de la política, `IndividualActivationTest::test_expired_approval_blocks_an_existing_session_and_future_activation`, falló al consultar `/api/me` tras avanzar dos horas el reloj de prueba. Se esperaba HTTP **401** y se recibió **200**.

El fallo no confirma por sí solo si la respuesta se generó con la sesión de la cuenta histórica, con otra identidad retenida por el arnés o con un problema en el control de vigencia. No se completaron las aserciones posteriores de ese caso ni las suites restantes seleccionadas. Por la condición de parada, no se aplicó una corrección ni se ejecutaron pruebas adicionales tras observar el fallo. Tampoco se ha acreditado la compatibilidad completa de autenticación, administración, roles, auditoría y funcionalidades existentes.

## 6. Riesgos y aplicación futura

- Antes de continuar, autorizar el diagnóstico local del fallo. Verificar explícitamente la identidad de la sesión activa antes y después del vencimiento, y el reloj que consume `expires_at`. Si se confirma un defecto de producción, corregirlo localmente y repetir la suite desde una base desechable verificada.
- Completar los casos de expiración, revocación, cambio de identidad o rol, cuenta deshabilitada y cuenta nueva. Verificar también el bootstrap administrativo y la continuidad al expirar una aprobación. La aprobación histórica depende de la clave empleada para las huellas. Rotarla requiere un procedimiento que preserve o reemplace decisiones de manera controlada.
- Antes de una ventana futura, fijar el manifiesto aprobado, conciliar los destinos que tengan la versión previa, verificar respaldo y restauración y acordar el procedimiento de sesiones y aprobaciones. Ejecutar la migración con el acceso de usuarios pausado y conciliar el conjunto exacto de cuentas aprobadas antes de reabrir.
- La identidad de runtime, los permisos por defecto, Data API, Realtime y TLS remoto conservan sus condiciones de D4.5. La prueba local no verifica esos controles.

El clúster local se detuvo tras reconfirmar su identidad. Se conservaron las bases y los registros temporales para el diagnóstico. No se conectó a Supabase ni se modificaron cuentas reales, configuración de producción, archivos `backend/.env`, roles remotos u observador. No hubo commits ni despliegues.

## 7. Cierre local de D4.6.1

**Fecha** · 24 de noviembre de 2026  
**Resultado** · Se validó la corrección que ya estaba presente en `UserActivationApproval.php` e `IndividualActivationTest.php`. Los archivos PHP y las migraciones se conservaron. Se actualizó este informe. El resultado de la sección 5 corresponde al ensayo anterior.

El defecto reproducido está en la persistencia de `expires_at`. Si Eloquent envía un valor sin offset a una columna `timestamptz`, PostgreSQL lo interpreta en la zona de su sesión. Con la aplicación en UTC y PostgreSQL en `America/Mexico_City`, el vencimiento se desplazó 21 600 segundos hacia el futuro. En una variante temporal sin el formato con offset y con la identidad correcta comprobada por cookie, `GET /api/me` devolvió HTTP 200 donde se esperaba 401. El formato existente `Y-m-d H:i:sP` preservó el instante esperado al releerlo.

La prueba también confirmó un problema independiente del arnés. Quitar `Auth::forgetGuards()` entre solicitudes de una misma prueba hizo fallar el cambio entre dos cookies. Con el reinicio de los guards y del estado de prueba, Sanctum resolvió la identidad de cada sesión, y las rutas protegidas aplicaron `auth:sanctum` y `EnsureActiveUser`. Con la corrección, `/api/me` y `/api/campaigns` rechazaron sesiones vencidas, y `/api/campaigns` rechazó sesiones con aprobación revocada o incoherente. Una comprobación adicional confirmó el cierre del guard `web` y el rechazo de la cookie anterior justo en el límite de vencimiento. La variante confirma que el desfase basta para causar el HTTP 200. El registro original no incluye la zona SQL ni la identidad de la respuesta, por lo que no permite atribuir ese intento a una sola causa.

| Verificación | Resultado observado |
| --- | --- |
| Comparación sin offset | 1 prueba, 12 aserciones, 1 fallo esperado por HTTP 200. |
| Comparación sin reinicio del guard | 1 prueba, 9 aserciones, 1 fallo esperado por HTTP 401 al cambiar de cookie. |
| Activación individual | 10 pruebas, 98 aserciones, sin fallos ni pruebas riesgosas. |
| Selección D4.6 de regresión | 96 pruebas, 1 311 aserciones, sin fallos, errores ni pruebas riesgosas. Incluyó autenticación, administración, permisos, auditoría, campañas, inventario, compras, entregas, reportes y pruebas unitarias. |
| Vencimiento exacto y reutilización de la cookie invalidada | 1 prueba temporal, 20 aserciones, sin fallos. |
| Sintaxis PHP | Correcta en el modelo y la prueba de activación individual. |

Se usaron Git, PowerShell, PHP 8.4.27, PHPUnit 12.5.44 y las utilidades PostgreSQL 17.12. El clúster original necesitó reponer directorios auxiliares ausentes y la copia temporal necesitó recuperar archivos de las dependencias instaladas. Una primera corrida que inicializó Laravel dentro del bootstrap de PHPUnit marcó 89 pruebas como riesgosas por los manejadores de errores y excepciones. Tras mover la verificación efectiva de Laravel a un proceso separado, la corrida final quedó limpia.

Se verificaron el clúster `7711428122330037012`, la escucha en `127.0.0.1:56446`, el rol local y la conexión efectiva a `navidad_d46_automated`. Se reutilizaron las 39 tablas y las 27 migraciones ya registradas, con fixtures de prueba transaccionales. Al finalizar quedaron cero usuarios y se conservó el historial de 27 migraciones. El clúster se detuvo. Las pruebas usaron sesiones en memoria de Laravel y datos sintéticos. La continuidad del primer administrador si vence la última aprobación administrativa y los controles de producción de D4.5 siguen pendientes. No se ejecutaron migraciones ni se usaron las bases de otras etapas, Supabase, cuentas reales ni `backend/.env`.
