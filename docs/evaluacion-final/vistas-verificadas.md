# Vistas verificadas por perfil

Abra cada vista con el perfil indicado. Los procedimientos de inscripción, validación, abastecimiento, rendición y entrega se describen en el apartado 4.5 del borrador.

## administrador

| Vista | Ruta | Evidencia |
| --- | --- | --- |
| Hola, E37 operador 0 | / | [Captura](evidencias/pantallas/administrador-inicio.png) |
| Dashboard administrativo | /dashboard | [Captura](evidencias/pantallas/administrador-dashboard.png) |
| EstadÃ­sticas por campaÃ±a | /statistics | [Captura](evidencias/pantallas/administrador-statistics.png) |
| Reportes | /reports | [Captura](evidencias/pantallas/administrador-reports.png) |
| Roles y permisos | /admin/roles | [Captura](evidencias/pantallas/administrador-admin-roles.png) |
| CampaÃ±as | /campaigns | [Captura](evidencias/pantallas/administrador-campaigns.png) |
| Organizaciones participantes | /organizations | [Captura](evidencias/pantallas/administrador-organizations.png) |
| Territorios y puntos de entrega | /locations | [Captura](evidencias/pantallas/administrador-locations.png) |
| Inscripciones | /registrations | [Captura](evidencias/pantallas/administrador-registrations.png) |
| ValidaciÃ³n municipal | /admin/validacion | [Captura](evidencias/pantallas/administrador-admin-validacion.png) |
| Solicitudes | /admin/solicitudes-rechazo | [Captura](evidencias/pantallas/administrador-admin-solicitudes-rechazo.png) |
| Abastecimiento | /toys | [Captura](evidencias/pantallas/administrador-toys.png) |
| AsignaciÃ³n de juguetes | /toy-assignments | [Captura](evidencias/pantallas/administrador-toy-assignments.png) |
| Entregas | /deliveries | [Captura](evidencias/pantallas/administrador-deliveries.png) |
| Entregas completadas | /delivery-history | [Captura](evidencias/pantallas/administrador-delivery-history.png) |

| Planificación de regalos | /planning | [Captura](evidencias/pantallas/administrador-planning.png) |
| Rendición municipal | /accountability | [Captura](evidencias/pantallas/administrador-accountability.png) |
|  | /admin/audit | [Captura](evidencias/pantallas/administrador-admin-audit.png) |

## encargado

| Vista | Ruta | Evidencia |
| --- | --- | --- |
| Hola, E37 operador 1 | /portal | [Captura](evidencias/pantallas/encargado-portal.png) |
| Nueva postulaciÃ³n | /portal/nueva | [Captura](evidencias/pantallas/encargado-portal-nueva.png) |
| Consultar postulaciÃ³n | /portal/consulta | [Captura](evidencias/pantallas/encargado-portal-consulta.png) |
| Solicitar rechazo | /portal/rechazo | [Captura](evidencias/pantallas/encargado-portal-rechazo.png) |

## entregador

| Vista | Ruta | Evidencia |
| --- | --- | --- |
| Entregas | /deliveries | [Captura](evidencias/pantallas/entregador-deliveries.png) |
| Entregas completadas | /delivery-history | [Captura](evidencias/pantallas/entregador-delivery-history.png) |

Las capturas documentan el acceso a 24 vistas. La captación de acciones dentro de cada vista y las rutas de usuarios y auditoría quedan pendientes.

## Procedimientos por vista

### Administrador

| Vista | Procedimiento |
| --- | --- |
| Inicio | Inicie sesión y confirme el nombre del perfil. Abra el menú y seleccione el módulo que necesita. |
| Dashboard administrativo | Seleccione la campaña. Revise las tarjetas de demanda, entregas y existencias. Cambie los filtros para examinar un grupo concreto. |
| Estadísticas por campaña | Seleccione la campaña y filtre por territorio, organización o datos demográficos. Revise los totales y sus agrupaciones. |
| Reportes | Seleccione el tipo de reporte y la campaña. Aplique los filtros, elija el formato disponible y revise el número de filas en el archivo descargado. |
| Roles y permisos | Seleccione el rol. Revise los permisos y confirme la autorización institucional antes de guardar cualquier ajuste. |
| Campañas | Abra la campaña o cree un borrador. Revise las fechas antes de guardar. Use la acción de estado correspondiente cuando se cumplan sus condiciones. |
| Organizaciones participantes | Consulte el listado por territorio. Abra la ficha de la organización y confirme su tipo, sector y estado antes de guardar. |
| Territorios y puntos de entrega | Seleccione el sector y el punto. Abra Programación y revise la campaña, la fecha y el horario antes de confirmar. |
| Inscripciones | Seleccione la campaña. Busque por código o use los filtros. Abra la ficha del registro y compruebe su estado y punto. |
| Validación municipal | Filtre las inscripciones que requieren atención. Revise los datos y las coincidencias que muestra la ficha. Registre la decisión y su fundamento cuando corresponda. |
| Solicitudes | Abra una solicitud pendiente y examine la inscripción y el motivo presentado. Registre la decisión que corresponda y compruebe el nuevo estado. |
| Abastecimiento | Consulte el juguete por SKU. Use Agregar, Reponer o Distribuir según el caso. Revise el saldo resultante y el punto de destino. |
| Asignación de juguetes | Abra la inscripción y seleccione un juguete con existencias disponibles en su punto. Confirme la reserva y revise que la inscripción aparezca en el estado correspondiente. |
| Entregas | Busque la inscripción y revise su autorización, el punto y el juguete reservado. Siga el formulario de confirmación y compruebe el resultado en el historial. |
| Entregas completadas | Filtre o busque la operación. Revise el comprobante, la hora registrada y la evidencia disponible para el perfil. |

| Planificación municipal | Seleccione campaña y filtros. Compare las reservas útiles, existencias y demanda pendiente. Genere el reporte de planificación para conservar los valores filtrados. |
| Rendición municipal | Seleccione la campaña y revise las alertas y saldos. Genere la rendición y coteje los totales de Beneficiarios, Inventario y Conciliación. |
| Conexión | Abra la vista de conexión para revisar el estado de comunicación con el servicio de Laravel. |

### Encargado

| Vista | Procedimiento |
| --- | --- |
| Portal | Inicie sesión y revise las acciones disponibles para su perfil. Seleccione Nueva postulación, Consultar o Solicitar rechazo. |
| Nueva postulación | Complete los datos del beneficiario, avance a los datos de contacto y seleccione campaña y punto. Revise el resumen antes de confirmar y guarde el código. |
| Consultar postulación | Use un criterio admitido y busque el registro. Revise el estado y los datos de retiro que muestra la ficha. |
| Solicitar rechazo | Localice una postulación propia elegible. Registre el motivo, confirme la solicitud y vuelva a consultar su estado después de la revisión municipal. |

### Entregador

| Vista | Procedimiento |
| --- | --- |
| Entregas | Confirme el punto de entrega. Busque por código o seleccione una entrega pendiente. Verifique al receptor y registre la firma antes de confirmar el retiro. |
| Entregas completadas | Busque la entrega por código o use los filtros disponibles. Compruebe el estado y abra el comprobante si el perfil tiene acceso. |
