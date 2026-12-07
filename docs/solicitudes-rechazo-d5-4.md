# D5.4 — Solicitudes de rechazo

Trabajo local en Documents con costo adicional de **$0 CLP**. La migración se ensayó exclusivamente en PostgreSQL 17 desechable. [Portal D5.3](portal-postulaciones-d5-3.md)

## Tabla y migración

`2026_11_26_000001_create_registration_rejection_requests.php` crea `registration_rejection_requests`.

| Campos | Uso |
| --- | --- |
| `id`, `campaign_registration_id` | Identificador y referencia a la inscripción. |
| `requester_id`, `reason`, `requested_at` | Funcionario, motivo cifrado y fecha de solicitud. |
| `status` | `pendiente`, `aprobada` o `denegada`. |
| `reviewer_id`, `resolved_at`, `justification` | Revisor, fecha y justificación cifrada. |

Las claves foráneas restringen el borrado de las referencias. Las restricciones vinculan el estado con los datos de resolución e impiden que el solicitante se revise a sí mismo. El índice único parcial permite una sola solicitud pendiente por inscripción, y los índices de historial y cola cubren las consultas por inscripción, usuario y estado. Un disparador impide el borrado y la modificación de solicitudes resueltas, y preserva los datos originales al decidir. La reversión de la migración se detiene si existe historial.

La migración registra dos permisos nuevos y los incorpora al rol Administrador existente. El editor individual de postulaciones permite conceder el permiso de solicitud. La revisión exige también el rol Administrador y elegibilidad vigente.

Inventario verificado en PostgreSQL desechable: **42 tablas y 29 migraciones**. La restauración sintética de D5 pasó de 41/28 a 42/29. Conservó los recuentos de cuentas, inscripciones, asignaciones y movimientos. Los dos permisos nuevos quedaron asociados al rol Administrador.

## Matriz del portal

| Registrar | Consultar | Solicitar rechazo | Acciones disponibles |
| --- | --- | --- | --- |
| No | No | No | Inicio sin acciones de postulación. |
| Sí | No | No | Nueva postulación. |
| No | Sí | No | Consultar postulación. |
| Sí | Sí | No | Nueva postulación y Consultar postulación. |
| No | No | Sí | Solicitar rechazo y consultar Mis solicitudes. |
| Sí | No | Sí | Nueva postulación y Solicitar rechazo. |
| No | Sí | Sí | Consultar postulación y Solicitar rechazo. |
| Sí | Sí | Sí | Las tres acciones. |

El portal exige que todos los permisos efectivos de la cuenta pertenezcan a ese conjunto. El administrador conserva el layout general y accede a Solicitudes de rechazo desde el menú lateral si tiene autorización. Los perfiles mixtos conservan sus otros módulos.

## Flujo y controles de seguridad

- El funcionario busca una inscripción propia por código. La identificación devuelve código y campaña. El motivo y la confirmación son obligatorios. La sección Mis solicitudes expone los estados propios. La búsqueda general del portal incorpora el estado de la solicitud cuando existe.
- La inscripción debe estar registrada y sin asignación vigente. Las inscripciones asignadas, entregadas y anuladas quedan excluidas de nuevas solicitudes.
- El servicio bloquea al actor y la inscripción al enviar. Para resolver vuelve a comprobar la sesión, elegibilidad, permisos y rol del administrador bajo bloqueo, y obtiene la solicitud pendiente después del bloqueo de la inscripción. El mismo bloqueo de inscripción se usa para asignar juguetes.
- Si la inscripción deja de cumplir los requisitos, el administrador puede denegar y cerrar la solicitud. Una aprobación queda bloqueada. Aprobar o denegar registra la decisión administrativa. La inscripción, el inventario y las reservas conservan su estado.
- La auditoría registra el actor, la solicitud y el identificador de inscripción. Los motivos y justificaciones cifrados quedan en la tabla de solicitudes para la revisión autorizada.
- Laravel protege los endpoints. React retira las acciones al actualizarse los permisos de una sesión existente.

## Pruebas

- PHPUnit en PostgreSQL 17 aprobó **131 pruebas y 1.819 aserciones**. Los casos nuevos comprobaron propiedad, motivo y justificación, rechazo de asignadas, entregadas y anuladas, asignación posterior al envío, imposibilidad de resolver una solicitud propia, alcance de revisión, conservación de inscripción e inventario, cifrado, auditoría e inmutabilidad del historial.
- La prueba de procesos paralelos confirmó exactamente una solicitud y un conflicto. La carrera entre aprobación y denegación confirmó una sola decisión y un conflicto. La inscripción siguió registrada y el inventario se mantuvo intacto.
- Chrome C1–C5 y el ensayo D5.4 finalizaron con código 0. El ensayo nuevo verificó ocho combinaciones, escritorio y móvil, rutas directas, envío, aprobación, denegación, seguimiento propio y revocación durante la misma sesión. El administrador abrió su dashboard y usó la nueva sección dentro de su menú general.
- Pint, Oxlint, TypeScript y build de React finalizaron con código 0. Oxlint se comprobó directamente en el repositorio final.
- Los puertos de prueba quedaron libres y el cotejo de solo lectura conservó la fotografía de la demostración persistente. Las pruebas con escrituras usaron bases desechables.

## Capturas

- [Portal con las tres acciones en escritorio](capturas/d5-4/portal-escritorio.png)
- [Solicitud y consulta propia en móvil](capturas/d5-4/portal-rechazo-movil.png)
- [Cola en el panel administrativo](capturas/d5-4/revision-administrativa-escritorio.png)
- [Historial en el panel administrativo](capturas/d5-4/historial-administrativo-escritorio.png)

## Archivos afectados

- Migración y modelo. `2026_11_26_000001_create_registration_rejection_requests.php`, `RegistrationRejectionRequest.php` y `CampaignRegistration.php`.
- API y seguridad. `RegistrationRejectionController.php`, `RegistrationRejectionService.php`, `CampaignRegistrationController.php`, `UserController.php`, `AdminUserManager.php`, `User.php`, `PermissionCatalog.php`, `ActivityEventCatalog.php` y `routes/api.php`.
- Interfaz. `rejectionRequests.tsx`, `RegistrationPortal.tsx`, `registrationActions.ts` y `App.tsx`.
- Documentación. Este informe, las cuatro capturas sintéticas y el enlace desde D5.3.
- Ensayos. `RegistrationRejectionTest.php`, `d54-rejection-concurrency.php`, `browser-harness.mjs` y `d54-browser.mjs`.

## Alcance pendiente

La base persistente sigue en 41 tablas y 28 migraciones. La actualización requiere autorización adicional y el ajuste coordinado de las comprobaciones de esquema en los auxiliares D5, antes de iniciar con el backend actualizado. La anulación definitiva y la delegación territorial siguen sujetas a las reglas vigentes. D6 permanece pendiente de autorización.
