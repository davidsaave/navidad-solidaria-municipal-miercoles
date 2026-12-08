# Manual de usuario

Navidad Solidaria Municipal ayuda a registrar a niñas y niños de 0 a 10 años y a coordinar la entrega municipal de juguetes, desde la postulación hasta el comprobante.

Dirección de producción: https://navidad-solidaria-municipal.onrender.com

Las capturas usan datos ficticios.

## Acceso y roles

Abre la dirección que te indicó la municipalidad e inicia sesión con tu correo y contraseña. El botón con el icono de ojo muestra u oculta la contraseña. Para salir, selecciona **Cerrar sesión** en el encabezado. Usa **¿Olvidaste tu contraseña?** para pedir un enlace. Si no recibes el enlace o la cuenta está desactivada, contacta a la persona administradora. Nunca compartas contraseñas ni enlaces de recuperación.

| Rol | Trabajo habitual |
| --- | --- |
| Administrador | Campañas, territorios, organizaciones, abastecimiento, inscripciones, validación municipal, solicitudes, entregas, usuarios, roles, auditoría y reportes. |
| Supervisor | Rol editable creado para la municipalidad. Por defecto crea y edita cuentas, gestiona organizaciones, inscribe beneficiarios, registra entregas y consulta reportes y auditoría. |
| Encargado | Registra niños y apoderados de su organización, consulta sus inscripciones y solicita un rechazo si detecta un error. |
| Entregador | Consulta y confirma las entregas del punto que tiene asignado. |

Cada perfil ve solo las acciones de su rol. El Encargado usa el portal de postulaciones y el Entregador tiene una vista de entregas. Desde **Roles y permisos** la administración puede crear otros roles sin cambios en el sistema.

En el primer inicio de sesión, y después de que la administración restablezca tu contraseña, el sistema te pide una contraseña nueva antes de continuar (pantalla **Cambia tu contraseña**). Debe tener al menos 12 caracteres, mayúsculas, minúsculas, un número y un símbolo, y ser distinta de la anterior.

![Inicio de sesión](evaluacion-final/evidencias/manual/capturas/01-acceso-inicio-sesion.png)

## Panel administrativo

En el encabezado, usa el botón de menú para contraer la navegación en el computador o abrirla en el celular. La sección actual queda destacada.

- **Inicio.** Selecciona una campaña y revisa sus indicadores. Se actualizan solos cada 30 segundos.
- **Campañas.** Crea el borrador, define fechas y abre la campaña cuando esté lista. Los estados avanzan de borrador a abierta, cerrada y archivada.
- **Territorios y puntos.** Configura sectores y puntos de entrega. En la programación, selecciona la campaña e indica fecha, hora de inicio y hora de término. Si cambias un horario, comunica el cambio a los beneficiarios.
- **Organizaciones.** Registra las juntas de vecinos y otras organizaciones a las que pertenecen los Encargados.

![Inicio del Administrador](evaluacion-final/evidencias/manual/capturas/10-admin-inicio.png)

### Crear una cuenta

1. En **Usuarios**, selecciona **Crear usuario**. Ingresa el nombre completo, el correo y una contraseña inicial de al menos 12 caracteres con letras y números.
2. Selecciona el rol. La lista incluye los roles creados en **Roles y permisos**. Si el rol está limitado a un punto (como Entregador), elige el punto de entrega. Si está limitado a una organización (como Encargado), elige su junta de vecinos u organización. Ambos campos son obligatorios en esos casos.
3. Guarda. La cuenta queda **Habilitado**. Entrega la contraseña inicial por un canal institucional: la persona deberá cambiarla en su primer ingreso.
4. Usa **Desactivar** o **Activar** en el listado para bloquear o devolver el acceso. Desactivar cierra sus sesiones abiertas.
5. Editar un usuario conserva su contraseña. Para recuperar el acceso, abre **Editar** y usa **Restablecer contraseña**: se cierran sus sesiones y la persona debe cambiarla al ingresar.

Para eliminar una cuenta, selecciona la papelera, revisa el nombre y elige **Eliminar usuario**. El historial se conserva. Tu propia cuenta está protegida de esta operación.

![Creación de usuario](evaluacion-final/evidencias/manual/capturas/25-admin-usuarios-crear.png)

## Niños, apoderados e inscripciones

1. Abre **Inscripciones** y elige una campaña abierta, un sector y un punto programado. Revisa la dirección, la fecha y el horario.
2. Ingresa los datos del niño y su fecha de nacimiento. El documento es opcional: elige RUT o IPE (Identificador Provisorio Escolar) y escribe el número. El sistema calcula la edad a la fecha de inicio de la campaña e indica el tramo 0–3, 4–7 u 8–10.
3. Registra al apoderado con su RUT (o marca **No tiene RUN**), indica el parentesco y marca si es principal y si puede retirar.
4. Si el niño ya está inscrito, el sistema lo advierte. Puedes continuar escribiendo una justificación de al menos 15 caracteres: la inscripción queda observada hasta que la municipalidad la apruebe o la rechace. Un niño nunca recibe dos regalos.
5. Confirma y conserva el código con formato NAV-AAAA-NNNNNN.

![Inscripciones](evaluacion-final/evidencias/manual/capturas/14-admin-inscripciones.png)

### Validación municipal

Una inscripción nueva queda **Pendiente de validación**. En **Validación municipal**, el Administrador filtra las inscripciones y abre una revisión individual. Para observar, confirmar una duplicidad o descartar una coincidencia, escribe el motivo. En una observación que pueda leer el Encargado, omite datos de otras personas. El historial registra la decisión y su responsable. Solo después de una validación favorable se puede reservar un juguete.

![Revisión municipal](evaluacion-final/evidencias/manual/capturas/16-admin-validacion-revision.png)

## Abastecimiento

1. En **Abastecimiento**, selecciona **Agregar juguete**. Completa nombre, SKU y una cantidad entera positiva. El ingreso queda en **Bodega central**.
2. Si el SKU ya existe, elige **Reponer** y confirma la cantidad.
3. En **Distribuir**, selecciona un punto activo e indica la cantidad que sale de la bodega central.
4. **Disponible** indica que hay unidades sin reservar y **Sin stock** que no quedan. Los juguetes agotados siguen en el listado.

![Abastecimiento](evaluacion-final/evidencias/manual/capturas/18-admin-abastecimiento.png)

## Asignación y entrega

1. En **Asignación**, el Administrador selecciona la inscripción validada y un juguete disponible en su punto. La operación reserva las unidades.
2. En **Entregas**, selecciona **Confirmar entrega**, escribe el código y elige **Consultar inscripción**, o pulsa **Escanear QR** y apunta a la constancia del apoderado. La lista se actualiza sola y también puedes usar **Actualizar lista**.
3. Verifica la identidad del apoderado. Con **Escanear cédula** la cámara trasera lee el QR de la cédula nueva o el PDF417 de la antigua y completa el RUN; si la cámara no está disponible, escríbelo a mano.
4. Pide la firma con el dedo, el mouse o un lápiz dentro del recuadro. Usa **Limpiar firma** para repetirla. Adjunta una fotografía si corresponde.
5. Confirma. El sistema descuenta las unidades y mueve la operación a **Entregas completadas**. El comprobante muestra la hora real de la entrega; selecciona **Ver firma** si tienes permiso para revisar la evidencia.
6. Si hubo un error, la anulación requiere el permiso de anulación y la aprobación de una segunda persona.

![Registro de entrega](evaluacion-final/evidencias/manual/capturas/42-entregador-registrar-entrega.png)

### Retiro subsidiario (sin RUN del apoderado)

1. En **Entregas**, busca la inscripción por código o QR.
2. Elige **Retiro subsidiario (junta de vecinos)**.
3. Escribe por qué el apoderado no puede retirar (por ejemplo, no tiene RUN).
4. Selecciona la junta de vecinos y escribe el nombre y RUN del representante, o escanea su cédula.
5. Pide al representante que firme y confirma. El comprobante indica el tipo de retiro, el representante, la fecha y hora y la justificación.

## Portal del Encargado

| Acción | Cómo usarla |
| --- | --- |
| Nueva postulación | Selecciona campaña y punto, completa los datos por pasos y confirma. Guarda el código. |
| Consultar postulación | Busca por código o documento. Solo ves las postulaciones de tu organización. Desde aquí abres **Ver constancia de retiro** para imprimirla. |
| Solicitar rechazo | Localiza una postulación propia sin asignación vigente, registra el motivo y envía la solicitud. |
| Consultar resultado | Revisa el estado de la solicitud. El Administrador la aprueba o la deniega en **Solicitudes** con una justificación. |

![Portal del Encargado](evaluacion-final/evidencias/manual/capturas/30-encargado-inicio.png)

## Reportes, planificación y auditoría

- **Reportes > Estadísticas.** Indicadores por campaña que se actualizan cada 30 segundos. Exporta a CSV o XLSX con **Exportar Excel**.
- **Planificación de regalos.** Elige campaña, territorio u organización y filtros de sexo, edad, punto o estado. La matriz muestra la demanda preliminar, la validada y la cantidad por revisar, con el stock actual y el déficit estimado.
- **Rendición municipal.** Revisa los indicadores y advertencias y exporta la rendición XLSX. La exportación no cierra la campaña.
- **Proyección de compras.** Estima los regalos necesarios para la próxima campaña según la tasa real de entrega de campañas anteriores, por territorio, edad y sexo. Puedes ajustar el crecimiento y el margen y exportar a Excel.
- **Auditoría.** Consulta los eventos con filtros y la opción **Solo operaciones críticas**. Nadie puede editar ni borrar estos registros.

Guarda los archivos exportados en una ubicación municipal autorizada y comparte solo lo necesario.

![Planificación de regalos](evaluacion-final/evidencias/manual/capturas/23-admin-reportes-planificacion.png)

## Resumen de los cambios CR-01 a CR-09

Estas funciones responden al Informe de Control de Cambios de la Municipalidad de San Joaquín.

| Código | Qué cambia para ti | Dónde |
| --- | --- | --- |
| CR-01 | No hay registro público. Solo la administración y los roles con permiso (por ejemplo, Supervisor) crean cuentas. Las de Encargado quedan asociadas a su organización. | **Usuarios** |
| CR-02 | En el primer ingreso, o tras un restablecimiento, debes crear una contraseña segura antes de continuar. | **Cambia tu contraseña** |
| CR-03 | La administración crea roles y elige sus permisos. Los permisos de alcance limitan la cuenta a su organización o a su punto de entrega. | **Roles y permisos** |
| CR-04 | El documento del niño puede ser RUT (con dígito verificador) o IPE. Puedes buscar por cualquiera de los dos. | **Inscripciones**, portal |
| CR-05 | Una inscripción repetida exige justificación y queda observada hasta la decisión municipal. | **Inscripciones**, **Validación municipal** |
| CR-06 | **Escanear cédula** lee el QR o el PDF417 de la cédula y completa el RUN. | **Entregas** |
| CR-07 | Retiro subsidiario por un representante de la junta de vecinos cuando el apoderado no tiene RUN. | **Entregas**, **Inscripciones** |
| CR-08 | Estadísticas y auditoría se actualizan solas; la auditoría no se puede modificar. | **Inicio**, **Reportes**, **Auditoría** |
| CR-09 | Proyección de compras para la próxima campaña. | **Reportes** |
