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
- /admin/users · Formulario de alta visible en el listado. [Captura](evidencias/acciones/administrador-admin-users.png)
- /admin/users · Formulario de edición al fondo de la confirmación de baja. Ambas etiquetas tenían la misma imagen.
- /admin/users · eliminar-dialogo · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-users-eliminar-dialogo.png)
- /admin/audit · Vista inicial · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-audit.png)
- /admin/audit · anterior · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-audit-anterior.png)
- /admin/audit · siguiente · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-audit-siguiente.png)
- /admin/solicitudes-rechazo · aceptadas · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-solicitudes-rechazo-aceptadas.png)
- /admin/solicitudes-rechazo · pendientes · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-solicitudes-rechazo-pendientes.png)
- /admin/solicitudes-rechazo · rechazadas · Proyecto principal. [Captura](evidencias/acciones/administrador-admin-solicitudes-rechazo-rechazadas.png)
- /admin/validacion · Bandeja con acceso a revisión. Falta documentar la decisión. [Captura](evidencias/acciones/administrador-admin-validacion-abrir-revision.png)
- /campaigns · editar-campana · Proyecto principal. [Captura](evidencias/acciones/administrador-campaigns-editar-campana.png)
- /campaigns · nueva-campana · Proyecto principal. [Captura](evidencias/acciones/administrador-campaigns-nueva-campana.png)
- /toy-assignments · Lista con selector de inscripción. Falta documentar la reserva confirmada. [Captura](evidencias/acciones/administrador-toy-assignments-seleccionar-inscripcion.png)
- /toys · agregar-juguete · Proyecto principal. [Captura](evidencias/acciones/administrador-toys-agregar-juguete.png)
- /toys · distribuir · Proyecto principal. [Captura](evidencias/acciones/administrador-toys-distribuir.png)
- /toys · reponer · Proyecto principal. [Captura](evidencias/acciones/administrador-toys-reponer.png)
- /deliveries · Actualizar lista comparte imagen con Consultar inscripción. Falta una evidencia independiente.
- /deliveries · consultar-inscripcion · Proyecto principal. [Captura](evidencias/acciones/entregador-deliveries-consultar-inscripcion.png)
- /delivery-history · gestionar · Proyecto principal. [Captura](evidencias/acciones/entregador-delivery-history-gestionar.png)

Auditoría presenta el actor y el total a partir de los campos que devuelve la API. Chrome verificó la primera página y el desplazamiento en ambos sentidos en el frontend corregido. Las capturas de formularios muestran su apertura. Las mutaciones y los estados posteriores requieren su propia evidencia.


## Acciones condicionadas y cobertura del borrador

Las 20 figuras del manual muestran 15 estados del Administrador, tres del Encargado y dos del Entregador. Algunas corresponden a formularios abiertos o bandejas con controles. El resultado de ejecutar una acción requiere evidencia propia.

| Perfil | Módulo | Acciones internas que requieren capturas adicionales |
| --- | --- | --- |
| Administrador | Sesión y roles | Iniciar y cerrar sesión, recuperar o cambiar contraseña, consultar y guardar permisos cuando el rol lo habilita |
| Administrador | Usuarios y continuidad | Buscar, paginar, confirmar alta, confirmar edición, activar, desactivar, cancelar o confirmar baja, revisar aprobación, aprobar activación, actualizar alertas, iniciar y confirmar renovación |
| Administrador | Panel, estadísticas, planificación y rendición | Aplicar y limpiar filtros con sus resultados, descargar planificación y rendición, revisar totales |
| Administrador | Campañas y territorios | Guardar alta o edición, finalizar campaña, crear sector y punto, confirmar organización y gestionar accesos de miembros según permisos |
| Administrador | Inscripciones y revisión | Buscar coincidencias, confirmar inscripción, buscar y paginar bandeja, abrir detalle, resolver validación o duplicado, aceptar o rechazar solicitud |
| Administrador | Abastecimiento y asignación | Confirmar alta, reposición, distribución y reserva, comprobar saldos y cambios de estado |
| Administrador | Entregas e historial | Consultar, actualizar, gestionar y revisar comprobantes si se dispone del permiso |
| Encargado | Portal | Completar los pasos de datos, confirmar postulación, mostrar código y constancia, ejecutar consulta por criterio, enviar rechazo y seguir su resolución |
| Entregador | Entregas e historial | Ejecutar búsqueda con resultado, revisar receptor, escanear QR, firmar, confirmar entrega y verificar comprobante e historial |

El inventario combina controles observados en Chrome y revisión de rutas y permisos del código de la copia académica. La disponibilidad puede variar con la asignación, los permisos y el estado del registro.

## Cobertura añadida en E3.8.1

El manual incluye 26 figuras de interfaz, con 21 del Administrador, tres del Encargado y dos del Entregador. Se añadieron seis vistas administrativas históricas de Territorios y puntos, Organizaciones, Planificación, Rendición, Reportes y Roles. Se amplió la secuencia de uso de los tres perfiles con revisión del código de Documents.

| Perfil | Resultados confirmados pendientes de capturar |
| --- | --- |
| Administrador | Alta, edición, cambio de estado y baja de usuario. Guardado y cierre de campaña. Creación y edición de sector, organización, punto y horario. Validación y resolución de duplicados y solicitudes. Persistencia de alta de juguete, reposición, distribución y reserva. Aplicación de filtros y descargas por separado. |
| Encargado | Pasos de responsable y selección de organización y punto. Revisión completa y confirmación de postulación con código. Consulta con resultados, visualización de observaciones cuando estén disponibles, constancia y resultado de solicitud. |
| Entregador | Búsqueda con coincidencia, lectura QR, selección del adulto responsable, trazo de firma, fotografía opcional, confirmación, estado completado y apertura del comprobante. |

Las aperturas y vistas históricas disponibles se mantienen vinculadas a sus capturas. La validación de flujos completos requiere una instancia desechable con datos sintéticos.
