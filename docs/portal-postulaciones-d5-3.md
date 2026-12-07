# D5.3 — Portal de postulaciones y permisos individuales

Trabajo local en la copia de Documents. Costo adicional de **$0 CLP**. D5.2 quedó cerrado antes de este módulo. [Cierre D5.2](cierre-demostracion-d5-2.md)

## Interfaz y flujos

React elige el layout al leer los permisos efectivos de Sanctum. La vista simplificada requiere al menos un permiso de postulación y que todos los permisos estén en ese conjunto. La cuenta administradora usa siempre el layout general. Los demás perfiles con permisos generales conservan su navegación y módulos autorizados. Una cuenta sin permisos conserva la página general sin acciones operativas. El usuario no elige el layout mediante la URL.

- **Nueva postulación.** El funcionario completa los datos del niño o niña, los del apoderado, la campaña y el lugar de entrega, y revisa antes de confirmar. Laravel aplica la validación existente de RUT, edad, coincidencias, campaña activa y coherencia del sector con el punto de entrega. El portal devuelve el código de inscripción.
- **Consultar postulación.** La búsqueda admite código, RUT del niño o niña, RUT del apoderado o nombre. Usa coincidencias de RUT mediante el HMAC existente. La respuesta incluye nombre, código, campaña, sector, punto y estado de la inscripción, con hasta 30 resultados por búsqueda.
- **Permisos individuales.** El administrador puede crear una cuenta sin rol general y configurar cada permiso en Usuarios. Las casillas muestran una vista previa que incluye los permisos heredados del rol actual. La operación usa el bloqueo existente, exige un administrador elegible, y excluye la autoasignación y las cuentas administradoras como destino. Los cambios quedan en auditoría. Para cuentas sujetas a aprobación individual se aplica el procedimiento de revisión existente.

## Matriz de permisos

| Registrar | Consultar | Solicitar rechazo | Experiencia |
| --- | --- | --- | --- |
| No | No | No | Inicio sin acciones de postulación. |
| Sí | No | No | Nueva postulación. |
| No | Sí | No | Consultar postulación. |
| Sí | Sí | No | Nueva postulación y Consultar postulación. |
| No | No | Sí | Pendiente de modelo y autorización. |
| Sí | No | Sí | Pendiente de modelo y autorización. |
| No | Sí | Sí | Pendiente de modelo y autorización. |
| Sí | Sí | Sí | Pendiente de modelo y autorización. |

Los permisos disponibles son `campaign_registrations.create` y `campaign_registrations.view`. Se reutilizaron las filas de Spatie Permission y su relación individual. El permiso de revisión y resolución de solicitudes de rechazo pertenece a la propuesta de revisión administrativa.

## Autorización y alcance

El alta y la búsqueda tienen rutas propias, autenticación activa y permisos en Laravel. El registro reutiliza los servicios de dominio y su transacción. Los permisos individuales del portal no abren la vista general de inscripciones ni la administración general de niños, los reportes o inventario. La vista general conserva el acceso del administrador y de los perfiles con permiso heredado de inscripciones y facultades adicionales. Un rol limitado a postulaciones tampoco habilita el acceso general.

La búsqueda limita las filas a postulaciones creadas por el usuario conectado. Un funcionario con solo consulta puede consultar registros propios de una etapa anterior, pero no recibe acceso a postulaciones de otras personas. Si una coincidencia corresponde a otro funcionario, el alta remite el caso a revisión sin devolver sus datos. El catálogo del alta muestra campañas abiertas y territorio activo, de acuerdo con las reglas vigentes de la campaña. El esquema actual carece de asignaciones por usuario a campaña, sector o punto de entrega. Para delegar una cartera o imponer límites territoriales por funcionario se requiere aprobar un modelo de asignación adicional.

Cada solicitud usa la autorización efectiva de Laravel. React vuelve a consultar la sesión al recuperar foco y periódicamente, y retira las acciones cuando cambia el permiso.

## Propuesta pendiente de aprobación

Crear una entidad de solicitudes de rechazo vinculada a la inscripción y al funcionario solicitante, con motivo, fecha, estado de revisión, revisor, decisión, fecha de resolución y justificación. Una restricción de unicidad parcial impediría dos solicitudes pendientes para la misma inscripción, y la resolución se ejecutaría bajo bloqueo y auditoría. Los motivos y justificaciones quedarían en el registro de acceso restringido. La auditoría general registraría identificadores y transición.

El permiso para presentar solicitudes limitaría el acceso a la postulación autorizada y al seguimiento de solicitudes propias. Un administrador elegible con permiso independiente podría revisar y resolver, sin revisar su propia solicitud. Aprobar o denegar la solicitud cambiaría únicamente el estado de la solicitud. El estado de la inscripción y el inventario seguirían el procedimiento de anulación existente, si se autoriza una acción posterior. El alcance inicial propuesto admite solicitudes para inscripciones registradas sin juguete asignado. Antes de ampliar ese alcance se requiere una decisión expresa para juguetes asignados, entregas realizadas y cualquier reversión de inventario. No se crearon tablas, estados definitivos, permisos nuevos ni migraciones para rechazo.

## Validación

- PostgreSQL 17. PHPUnit aprobó **129 pruebas y 1.771 aserciones**, incluida la prueba nueva de consulta por propietario, permisos efectivos heredados o individuales, RUT y accesos denegados.
- Chrome C1–C5 finalizaron con código 0.
- Chrome D5.3 comprobó las cuatro combinaciones habilitadas, la navegación por teclado, el alta móvil, la búsqueda, los accesos directos denegados, la vista del perfil mixto y el dashboard y editor del administrador. Se usaron anchos de 390, 768 y 1440 píxeles. Al retirar el permiso de registro con la sesión abierta, la API respondió 403, la tarjeta desapareció y la ruta directa quedó bloqueada.
- Pint, Oxlint, TypeScript y build de React finalizaron con código 0. La corrida de Oxlint directamente sobre el repositorio final salió sin advertencias.
- El cotejo de solo lectura devolvió la misma fotografía de D5 que al cierre anterior. Se verificó que los puertos de ensayo quedaron libres.

## Capturas

- [Portal en escritorio](capturas/d5-3/portal-escritorio.png)
- [Portal en móvil](capturas/d5-3/portal-movil.png)
- [Dashboard y menú administrativo en escritorio](capturas/d5-3/administrador-escritorio.png)

## Archivos afectados

- Backend. `routes/api.php`,  `AppServiceProvider.php`, `User.php`, `CampaignRegistrationController.php`, `UserController.php`, `UserResource.php`, `AuthenticatedUserResource.php`, `AdminUserManager.php`, `ChildRegistrationService.php`, `GuardianRegistrationService.php`, `ChildGuardianService.php`, `CampaignRegistrationService.php` y `ActivityEventCatalog.php`.
- Frontend. `App.tsx`, `AuthContext.tsx`, `authContextValue.ts`, `AdminUsersPage.tsx`, `RegistrationPortal.tsx` y `registrationActions.ts`.
- Pruebas. `CampaignManagementTest.php`, `browser-harness.mjs` y `d53-browser.mjs`.
- Documentación. Este informe y las capturas sintéticas.

La base persistente, `backend/.env` y las bases protegidas se conservaron. Los ensayos utilizaron clústeres locales desechables. No se conectó Supabase, no hubo despliegue y D6 quedó sin iniciar.


La implementación local de las solicitudes de rechazo se documenta en [D5.4](solicitudes-rechazo-d5-4.md).
