# Inventario de acciones por perfil

El inventario registra etiquetas de botones observados en Chrome. Un control visible o condicionado a permisos no equivale a una acción ejecutada. Los formularios y estados que solo aparecen tras completar un flujo requieren capturas adicionales.

## administrador

| Ruta | Acciones observadas |
| --- | --- |
| /admin/audit | Anterior, Siguiente |
| /dashboard | Aplicar filtros, Exportar planificación XLSX, Limpiar filtros |
| /statistics | Aplicar filtros, Exportar planificación XLSX, Limpiar filtros |
| /planning | Aplicar filtros, Exportar planificación XLSX, Limpiar filtros |
| /accountability | Aplicar filtros, Exportar rendición XLSX, Limpiar filtros |
| /reports | Aplicar filtros |
| /campaigns | Editar, Finalizar, Guardar, Nueva campaña |
| /organizations | Editar, Guardar organización |
| /locations | Guardar punto, Guardar sector |
| /registrations | Buscar posibles duplicados, Confirmar inscripción |
| /admin/validacion | Anterior, Buscar, Revisar, Siguiente |
| /admin/solicitudes-rechazo | Aceptadas, Pendientes, Rechazadas |
| /toys | Agregar juguete, Distribuir, Reponer |
| /toy-assignments | Anterior, Seleccionar, Siguiente |
| /deliveries | Actualizar lista, Consultar inscripción |
| /delivery-history | Gestionar |
| /admin/users | Buscar por nombre o correo, Crear usuario, Editar, Activar o desactivar, Abrir confirmación de eliminación, Paginar, Revisar continuidad administrativa |

## encargado

| Ruta | Acciones observadas |
| --- | --- |
| /portal/nueva | Continuar |
| /portal/consulta | Buscar |
| /portal/rechazo | Buscar postulación |

## entregador

| Ruta | Acciones observadas |
| --- | --- |
| /deliveries | Actualizar lista, Consultar inscripción, Escanear QR |
| /delivery-history | Gestionar |

## Capturas de acciones

- /admin/users · Vista inicial · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-users.png)
- /admin/users · crear · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-users-crear.png)
- /admin/users · editar · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-users-editar.png)
- /admin/users · eliminar-dialogo · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-users-eliminar-dialogo.png)
- /admin/audit · Vista inicial · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-audit.png)
- /admin/audit · anterior · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-audit-anterior.png)
- /admin/audit · siguiente · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-audit-siguiente.png)
- /admin/solicitudes-rechazo · aceptadas · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-solicitudes-rechazo-aceptadas.png)
- /admin/solicitudes-rechazo · pendientes · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-solicitudes-rechazo-pendientes.png)
- /admin/solicitudes-rechazo · rechazadas · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-solicitudes-rechazo-rechazadas.png)
- /admin/validacion · abrir-revision · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-validacion-abrir-revision.png)
- /campaigns · editar-campana · Proyecto principal. [Captura](evidencias/acciones/administrador-campaigns-editar-campana.png)
- /campaigns · nueva-campana · Proyecto principal. [Captura](evidencias/acciones/administrador-campaigns-nueva-campana.png)
- /toy-assignments · seleccionar-inscripcion · Proyecto principal. [Captura](evidencias/acciones/administrador-toy-assignments-seleccionar-inscripcion.png)
- /toys · agregar-juguete · Proyecto principal. [Captura](evidencias/acciones/administrador-toys-agregar-juguete.png)
- /toys · distribuir · Proyecto principal. [Captura](evidencias/acciones/administrador-toys-distribuir.png)
- /toys · reponer · Proyecto principal. [Captura](evidencias/acciones/administrador-toys-reponer.png)
- /deliveries · actualizar-lista · Proyecto principal. [Captura](evidencias/acciones/entregador-deliveries-actualizar-lista.png)
- /deliveries · consultar-inscripcion · Proyecto principal. [Captura](evidencias/acciones/entregador-deliveries-consultar-inscripcion.png)
- /delivery-history · gestionar · Proyecto principal. [Captura](evidencias/acciones/entregador-delivery-history-gestionar.png)

Auditoría presenta el actor y el total a partir de los campos que devuelve la API. Chrome verificó la primera página y el desplazamiento en ambos sentidos en el frontend corregido. Las capturas de formularios muestran su apertura. Las mutaciones y los estados posteriores requieren su propia evidencia.
