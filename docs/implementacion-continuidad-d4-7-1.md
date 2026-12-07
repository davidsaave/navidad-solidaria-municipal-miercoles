# D4.7.1 — Alertas anticipadas y renovación individual

**Actualización D4.7.3.** Los recuentos de este informe corresponden al ensayo de su etapa. El inventario local vigente es de 41 tablas y 28 migraciones, con 25 pendientes desde la base sintética de tres entradas. La validación integral documenta dos bloqueos para producción. [Resultados D4.7.3](validacion-integral-d4-7-3.md)

**Fecha** · 24 de noviembre de 2026  
**Estado** · Implementación local validada

## Funcionalidades y estado de continuidad

- En **Administración → Usuarios**, el panel muestra el número de administradores elegibles, advierte cuando queda uno y proyecta cuándo la cobertura llegará a cero. Para las aprobaciones administrativas históricas, muestra el vencimiento de las decisiones coherentes y sin revocar. Los vencimientos simultáneos se agrupan por día UTC entre administradores actualmente elegibles.
- `ADMIN_APPROVAL_ALERT_DAYS` admite una lista de días positivos separados por comas. El valor inicial es `30,15,7,1`. La API normaliza el orden y elimina umbrales repetidos. Devuelve un solo aviso por aprobación, correspondiente al umbral más cercano que se cumple. Los límites se calculan desde el instante actual en UTC. El panel consulta los avisos al abrirse, al actualizarlos y después de cambios de cuenta o renovación. Esta consulta carece de efectos en las cuentas y de envíos externos.
- Un administrador elegible puede renovar la aprobación vigente de otro administrador histórico habilitado. El ID de la ruta identifica la cuenta y el ID de aprobación vincula la solicitud con la decisión que el revisor vio. La solicitud exige un motivo de catálogo y un vencimiento con offset explícito, posterior al vigente. Las opciones son revisión de continuidad, prórroga de la asignación y escalonamiento.
- Tras adquirir el bloqueo compartido del rol Administrador y bloquear las cuentas, el servicio vuelve a comprobar actor, rol, permiso, titular, huella y vigencia. Cierra la decisión anterior e inserta la nueva con el aprobador, fecha de emisión y vencimiento. El historial conserva la fecha original de vencimiento y el expediente. El evento `user.activation_renewed` vincula ambos IDs, el motivo, el actor y la cuenta. La auditoría y la renovación se confirman en la misma transacción.
- La elegibilidad termina en el instante exacto del vencimiento. Las cuentas desactivadas, vencidas, revocadas o con una huella incoherente quedan fuera de la renovación continua. Para una histórica inelegible sigue aplicando el flujo ordinario de nueva aprobación y activación separada. Las alertas requieren una sesión administrativa elegible, por lo que el caso de cero administradores requiere resolver la recuperación en D4.7.2.

## Endpoints y permisos

Ambos endpoints se ejecutan con `auth:sanctum`, middleware `active`, permiso existente `users.deactivate` y rol Administrador del guard `web`. La página de Usuarios requiere además `users.view`.

| Endpoint | Comportamiento |
| --- | --- |
| `GET /api/administration/continuity` | Devuelve cuentas por ID, vencimientos, cobertura y agregados de simultaneidad. Usa `Cache-Control: no-store`. Excluye nombres, correos, huellas y referencias del expediente. |
| `POST /api/users/{user}/activation-approval/renewal` | Recibe `approval_id`, `reason` y `expires_at` con offset. Devuelve HTTP 201 con el ID nuevo, la emisión y el vencimiento en UTC. Una decisión que cambió desde la consulta devuelve 409. Una autorrenovación, una cuenta no renovable o un dato inválido se rechazan. |

## Archivos modificados

| Archivo | Propósito |
| --- | --- |
| `backend/config/administrative_continuity.php` | Umbrales configurables. |
| `backend/app/Services/AdministrativeContinuity.php` | Cálculo de alertas y cobertura. |
| `backend/app/Http/Controllers/Api/AdministrativeContinuityController.php` | Autorización, validación y respuestas JSON. |
| `backend/app/Services/AdminUserManager.php` | Renovación individual con bloqueos, historial y auditoría. |
| `backend/app/Models/User.php` | Comprobaciones compartidas de coherencia y vigencia con un instante de referencia opcional. |
| `backend/app/Support/ActivityEventCatalog.php` | Evento y metadatos permitidos. |
| `backend/routes/api.php` | Rutas protegidas. |
| `backend/tests/Feature/AdministrativeContinuityTest.php` | Cobertura de alertas, vigencia, autorización, historial y auditoría. |
| `frontend/src/admin/AdministrativeContinuityPanel.tsx` | Panel Bootstrap y formulario con confirmación, estados de carga y prevención de envíos simultáneos. |
| `frontend/src/admin/AdminUsersPage.tsx` | Integración y visibilidad por rol y permiso. |
| `docs/implementacion-continuidad-d4-7-1.md` | Este informe. |

Se reutilizaron las tablas de aprobaciones y auditoría. El inventario conserva **39 tablas y 27 migraciones**.

## Pruebas y resultados de navegador

| Verificación | Resultado |
| --- | --- |
| PHPUnit 12.5.44, suite D4.7.1 | 6 pruebas y 72 aserciones. Se verificaron los cuatro umbrales, configuración y deduplicación, administrador único, proyección a cero, vencimientos simultáneos y exactos, protección de endpoints, renovación válida y rechazada, historial y auditoría. Las fechas se ensayaron con sesiones SQL de Ciudad de México y Katmandú. |
| PHPUnit, regresión seleccionada D4.6 | 96 pruebas y 1 311 aserciones. Incluyó autenticación y activación individual. Ambas corridas finales finalizaron sin fallos, errores ni pruebas riesgosas. |
| Concurrencia en PostgreSQL | Dos procesos independientes quedaron comprobablemente en espera sobre el bloqueo del rol. Al liberarlo hubo una renovación exitosa, un conflicto por versión anterior, dos decisiones conservadas y un evento de auditoría. El lanzador fue temporal y la suite del repositorio conserva además la prueba de solicitud obsoleta. |
| Pint | Aprobado sobre los ocho archivos PHP de la etapa. |
| Lint y build | `npm run lint` pasó con Oxlint, el linter configurado por el proyecto. ESLint quedó pendiente porque no está instalado. `npm run build` completó TypeScript y Vite. |
| Chrome 158, escritorio 1440 × 1000 y móvil 390 × 844 | Se verificaron el panel, las alertas, la cancelación sin renovar, la confirmación, una única respuesta HTTP 201, la actualización posterior y la ausencia del panel para un Coordinador. La comprobación móvil confirmó que la página no desbordaba el ancho visible. |

Las primeras corridas de pruebas reprodujeron una sesión heredada entre identidades simuladas y un request sin sesión stateful. El arnés nuevo se ajustó para limpiar los guards y la sesión e indicar el origen SPA. En Chrome, el servidor temporal devolvió HTTP 500 en CSRF porque faltaba el directorio efectivo de sesiones de la copia. Se repuso ese directorio y el ensayo completo pasó.

Las pruebas usaron la base sintética `navidad_d46_automated` en PostgreSQL 17.12. Se verificaron host, puerto, rol, escucha solo en loopback e identificador del clúster `7711428122330037012` antes de usarla. Se reutilizó el esquema registrado y se retiraron los fixtures. Los servidores de navegador y el clúster se detuvieron al completar las verificaciones.

## Riesgos pendientes

- El comando existente `app:admin:create-first` determina si puede crear una cuenta activa según si hay algún administrador elegible. Puede admitir una instalación usada después del vencimiento del último administrador. El comando queda pendiente de restringir a un arranque inicial acreditado en D4.7.2.
- Las alertas existen dentro de la aplicación. Su consulta depende de que un administrador conserve acceso y revise el panel. La cobertura proyectada se basa en elegibilidad, sin señal de disponibilidad real de las credenciales. La recuperación excepcional y el tratamiento operativo de cero administradores quedan pendientes.
- La renovación continua preserva el acceso vigente. La invalidación persistente de sesiones anteriores a una recuperación y la respuesta ante compromiso del último administrador se mantienen como decisiones de D4.7.2.

La etapa se limitó a la copia de Documents y al clúster local autorizado. No se ejecutaron migraciones ni se usaron Supabase, cuentas reales, bases protegidas, `backend/.env` ni servicios de notificación.

