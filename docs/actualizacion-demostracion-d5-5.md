# D5.5 — Actualización de la demostración local

## Estado del primer intento

La actualización se detuvo según la condición de parada del módulo. Se verificaron **41 tablas y 28 migraciones** antes del intento. El auxiliar alcanzó la comprobación del historial institucional y falló antes de invocar la única migración pendiente o crear cuentas y postulaciones. PostgreSQL, Laravel, React y la instancia desechable quedaron detenidos. Costo adicional de **$0 CLP**.

La copia nueva de Laravel está preparada en el directorio local de ejecución. La copia anterior está en `runtime-before` dentro del directorio de respaldo. El marcador de mantenimiento impide ejecutar `Start.ps1` mientras se completa el diagnóstico. Los tres juegos de credenciales nuevas se prepararon con DPAPI, pero sus cuentas aún no existen en PostgreSQL.

## Respaldo y prueba de restauración

El respaldo se conserva en `%LOCALAPPDATA%\NavidadSolidaria-D5\D55-pre-e968acd6de8d4018913372c35e065986`. Contiene el volcado de PostgreSQL, los siete archivos privados y su manifiesto SHA-256. El volcado omite el contenido transitorio de sesiones y tokens de restablecimiento.

La restauración desechable usó PostgreSQL 17 y una identidad de clúster, rol y base distintos en el puerto 56477. Comparó las 41 tablas, 28 migraciones, 14 huellas de tablas y los siete archivos privados. El diario y la política local de confianza quedaron fuera de la restauración. El testigo monotónico experimental de D5.2 no forma parte del entorno persistente.

## Diagnóstico

El registro de PostgreSQL confirmó `function max(uuid) does not exist`. El auxiliar temporal guardaba el límite superior de los registros originales mediante `max(id)`. La columna `institutional_admin_authorizations.id` es UUID. La consulta se ejecutaba antes de Artisan. La corrección propuesta es obtener ese límite con `ORDER BY id DESC LIMIT 1`, que admite UUID y conserva el criterio de comparación. La reanudación debe verificar nuevamente el inventario y los marcadores antes de aplicar D5.4.

## Archivos y comprobaciones pendientes

Se adaptaron `scripts/demo/Fixture.php`, `Start.ps1`, `Account.ps1`, `Reset.ps1` y `Validate.ps1`. Los cambios de los auxiliares preparan el esquema nuevo, el acceso a las cuentas adicionales y la separación del respaldo histórico. `Stop.ps1` apagó los servicios. `Validate.mjs` se conserva. Las pruebas de arranque posterior, el flujo de funcionarios y las capturas quedan pendientes de reanudación. También quedan pendientes las actualizaciones de README y la guía correspondientes al despliegue efectivo.

No se inició D6.

## D5.5.1 — Corrección y estado del ensayo

El auxiliar original llamó a max(id) sobre institutional_admin_authorizations.id, de tipo UUID. La primera corrección obtuvo el UUID mayor por orden descendente. La comprobación de integridad necesita identificar las filas preexistentes. Un UUID nuevo puede quedar por debajo del límite anterior. Los auxiliares de reanudación capturan los identificadores originales y recalculan las huellas sobre ese mismo conjunto, incluidas las asignaciones de permisos de los usuarios originales. Ambos pasaron php -l.

Se verificó SHA-256 para el volcado y los siete archivos privados del respaldo, además de las seis entradas del manifiesto de seguridad. Se comprobó la identidad en disco del clúster persistente y se encontraron las 14 huellas de referencia. Queda pendiente cotejar esas huellas con la base persistente y confirmar por SQL su identidad y sus recuentos.

El clúster desechable escuchó únicamente en 127.0.0.1:56477. La espera del proceso de arranque quedó bloqueada mientras PostgreSQL seguía activo. Se detuvo esa instancia y se confirmó su apagado. La restauración y la prueba funcional del auxiliar quedaron pendientes. En esta reanudación no se aplicó la migración ni se crearon cuentas o postulaciones. Las pruebas de permisos, interfaz, rechazos, inventario y persistencia siguen pendientes.

El marcador de mantenimiento sigue activo y Start.ps1 continúa bloqueado hasta validar la actualización. Los respaldos y los mecanismos independientes de seguridad se conservaron. No se establecieron conexiones con Supabase. Costo adicional de **$0 CLP**. D6 sigue pendiente.

## D5.5.2 — Resultado del 28 de noviembre de 2026

La actualización aplicó exclusivamente la migración 2026_11_26_000001_create_registration_rejection_requests. La comprobación previa verificó por SQL el clúster PostgreSQL 17, 127.0.0.1:56455, la base navidad_solidaria_demo y el directorio privado de datos. Se cotejaron las 14 huellas de las tablas con el respaldo en la restauración desechable y en la base persistente. Se verificaron los siete archivos privados, el volcado y las seis entradas del manifiesto de seguridad. Se conservó el diario y la política local de confianza. El testigo monotónico experimental estaba separado de la demostración. Se conservó el respaldo original y se generó una copia posterior para validación. No fue necesario restaurar la base persistente.

El bloqueo de arranque provino de Start-Process -Wait, que también esperaba al servidor PostgreSQL hijo. Common.ps1 espera hasta 30 segundos por pg_ctl, conserva su manejador para leer el código de salida, consulta pg_isready y comprueba PID, puerto, directorio e identidad SQL. La validación funcional del auxiliar en PostgreSQL 17 excluyó un UUID nuevo y detectó la modificación y la eliminación del UUID original. PHPUnit requirió los orígenes locales de sus pruebas y guardas de identidad ajustadas exclusivamente en la copia desechable. Las pruebas Chrome usaron sesiones PostgreSQL y comprobación de disponibilidad mediante la ruta de CSRF.

Quedaron 42 tablas, 29 migraciones y 11 cuentas de demostración. Se conservaron las contraseñas y registros de las ocho cuentas originales. Las demás filas preexistentes de usuarios también se conservaron. Se incorporaron dos postulaciones sintéticas y tres funcionarios. El inventario conserva 110 unidades físicas, 30 reservadas y 80 disponibles. Permanecen 70 asignaciones, 40 entregas efectivas y una anulada. Las diferencias de IVA son cero.

| Cuentas disponibles | Acceso |
| --- | --- |
| d5-1@example.test y d5-2@example.test | Administrador |
| d5-3@example.test y d5-4@example.test | Coordinador |
| d5-5@example.test y d5-6@example.test | Encargado |
| d5-7@example.test y d5-8@example.test | Entregador |
| d55-registro@example.test | Registro de postulaciones |
| d55-consulta@example.test | Consulta de postulaciones propias |
| d55-integral@example.test | Registro, consulta propia y solicitud de rechazo |

### Verificaciones

- PHPUnit en PostgreSQL 17 aprobó 131 pruebas y 1.819 aserciones.
- Pint, Oxlint, TypeScript y el build de React aprobaron.
- Chrome C1–C5, D5.3 y D5.4 aprobaron. El administrador completó 51 comprobaciones en 24 vistas y los tres funcionarios completaron 7 comprobaciones visuales, a 1440 × 1000 y 390 × 844.
- El recorrido de las ocho cuentas originales aprobó 130 comprobaciones HTTP. El recorrido de D5.5 aprobó 82 comprobaciones de permisos, registro, consulta propia, denegación de accesos administrativos, aprobación y denegación de rechazos y revocación. La huella de inventario coincidió antes y después.
- El arnés corrigió la serialización de las cuentas DPAPI y separó la navegación de inicio de sesión de cada funcionario. También acotó las peticiones del portal a 20 segundos, tras observar una espera superior a cinco segundos al crear el usuario sintético de prueba. Las verificaciones visuales y HTTP se repitieron por separado sobre copias nuevas después de esas correcciones.
- Las pruebas que modifican datos se ejecutaron en instalaciones desechables. La aplicación de la migración y la creación de los datos sintéticos se realizaron en la demostración persistente.

### Archivos y puesta en marcha

Se corrigieron los auxiliares privados resume-d55.php y resume.php. En el proyecto se actualizaron AGENTS.md, scripts/demo/Common.ps1, scripts/demo/Account.ps1, scripts/demo/Validate.ps1, scripts/demo/Validate.mjs, README.md y la guía de demostración. Account.ps1 obtiene las 11 cuentas desde las listas protegidas de Windows una vez retirado el marcador. El historial de las etapas anteriores se conserva arriba.

Se retiró el marcador tras aprobar las comprobaciones. Dos ciclos con Start.ps1 -NoBrowser y Stop.ps1 confirmaron HTTP 200 en el login de http://127.0.0.1:5175, los mismos agregados después del reinicio y la liberación de los puertos. Account.ps1 listó las once cuentas. Los inicios de sesión se comprobaron con las mismas credenciales en la restauración desechable. Los servicios quedaron detenidos al finalizar.

Desde la copia de Documents, ejecuta:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\demo\Start.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\demo\Account.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\demo\Stop.ps1
```

Costo adicional de **$0 CLP**. Se mantuvieron el aislamiento local y los controles de seguridad. D6 sigue pendiente de autorización.
