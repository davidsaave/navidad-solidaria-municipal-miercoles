# E1.3 — Programación y actualización de entregas

## Diagnóstico y comportamiento

En E1.2 la lista pedía datos al montar la vista o cuando cambiaba su revisión local. Una reserva creada desde otra sesión no cambiaba esa revisión. La comparación con el código respaldado confirmó el problema de actualización. Además, elegir un punto durante el registro sólo define dónde se retira. La inscripción requiere una reserva y un apoderado autorizado antes de poder confirmar la entrega.

La vista consulta cada 15 segundos mientras está visible, al recuperar el foco y al volver a mostrarse. También ofrece **Actualizar lista**. Laravel conserva el filtro territorial y las condiciones de elegibilidad. La consulta por código permite ver las inscripciones del punto que esperan asignación, sin habilitar la entrega.

## Programación y retiro

La tabla delivery_schedules guarda un horario por campaña y punto, con claves foráneas y restricción de orden horario. No se rellenan horarios históricos. La fecha y hora se tratan como horario mural de America/Santiago. Se guardan con la fecha real de la entrega en un registro distinto. Laravel valida la compatibilidad con las fechas de la campaña y React muestra día, mes y año y horario de 24 horas.

En **Sectores y puntos**, selecciona la campaña e ingresa fecha, inicio y término. Para reprogramar un punto, revisa el número de inscripciones pendientes y comunica el cambio a sus beneficiarios. La API verifica el impacto al guardar y registra el cambio en auditoría. Las fechas reales y los comprobantes emitidos se conservan. La programación informa el retiro y permite una entrega excepcional fuera del horario.

El Encargado selecciona un punto programado de la campaña y del sector, revisa fecha, dirección y horario y obtiene una constancia imprimible o descargable. En **Consultar estado** puede recuperar esos datos para sus propias postulaciones. En el Entregador la pantalla principal muestra el punto, sus horarios y el avance. La confirmación conserva la firma electrónica simple y la foto opcional, y actualiza inventario y reserva mediante la transacción existente.

## Validación

- PostgreSQL desechable. PHPUnit pasó 141 pruebas y 1.734 aserciones, incluida la suite de concurrencia. Se aplicó la migración E1.3 autorizada únicamente a las dos bases nuevas de prueba y demostración.
- Pint, Oxlint, TypeScript y build de React aprobaron.
- Chrome aprobó 3 sesiones independientes a 1440 × 900, 768 × 1024 y 390 × 844. El ensayo creó un punto programado, distribuyó stock, registró y reservó, observó la actualización de la cola sin recargar y comprobó el bloqueo de otro punto. La confirmación HTTP envió una firma PNG generada en Chrome, sin foto. También verificó entrega completada, duplicado rechazado, saldo y conservación de la hora del comprobante al reprogramar. El gesto táctil y la carga de foto desde el navegador quedan fuera de este ensayo.

Capturas sintéticas. [Punto programado](capturas/e1-3/punto-programado-escritorio.png) · [Constancia en tablet](capturas/e1-3/constancia-tablet.png) · [Pendiente en móvil](capturas/e1-3/pendiente-actualizado-movil.png) · [Completada en móvil](capturas/e1-3/entrega-completada-movil.png)

## Archivos y entrega

- Backend de programación, inscripción y entrega en CampaignController, DeliveryPointController, CampaignRegistrationController, DeliveryWorkflowController, DeliverySchedule, DeliveryPoint, CampaignRegistration, CampaignRegistrationService, ActivityEventCatalog y routes/api.php.
- Migración 2026_11_29_000004_create_delivery_schedules.php, pruebas CampaignManagementTest y DeliveryWorkflowIntegrationTest.
- Frontend de campañas, portal, retiro y entregas en CampaignPages, RegistrationPortal, PickupDetails, pickup, DeliveriesPage, deliveryUi e inventoryApi. Prueba de sesiones independientes en frontend/tests/e13-browser.mjs.
- [Manual](manual-usuario.md), [arquitectura y diagrama de relaciones](arquitectura.md), capturas e índice del README.

La demostración desechable se sirve en http://127.0.0.1:5189/login. La base persistente queda fuera de E1.3 hasta que se apruebe expresamente el plan de actualización. El ZIP y su verificador se encuentran en entrega-e1.3. Los paquetes previos se conservan. Costo adicional de **$0 CLP**.

## Acceso a la demostración desechable

Abre la aplicación en el puerto 5189. En PowerShell, usa este auxiliar local para listar las tres cuentas sintéticas y copiar la contraseña de una de ellas directamente al portapapeles.

~~~powershell
$cuenta = Join-Path $env:TEMP 'navidad-e13-verified-c47ee22dd081476694095e9e7ee6fe9c/Cuenta.ps1'
& $cuenta
& $cuenta -Rol Entregador -Campo Password
~~~

En la repetición del ensayo se observó que un punto con un nombre ya usado en el mismo sector devuelve HTTP 500 por la restricción de unicidad. Los horarios inválidos se rechazan con validación de campo.
