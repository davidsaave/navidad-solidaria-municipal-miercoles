# Manual de usuario

Navidad Solidaria Municipal ayuda a registrar a niñas y niños de 1 a 10 años y coordinar la entrega municipal de juguetes, desde la postulación hasta el comprobante.

## Acceso y roles

Abre la dirección que te indicó la municipalidad e inicia sesión con tu correo y contraseña. El botón con el icono de ojo muestra u oculta la contraseña. Para salir, selecciona **Cerrar sesión** en el encabezado. Usa **¿Olvidaste tu contraseña?** para pedir un enlace. En la demostración no se envían correos reales. Si no recibes el enlace o la cuenta está vencida o desactivada, contacta a la persona administradora. Nunca compartas contraseñas ni enlaces de recuperación.

| Rol | Trabajo habitual |
| --- | --- |
| Administrador | Campañas, abastecimiento, inscripciones, solicitudes, entregas, usuarios, auditoría y reportes. |
| Encargado | Registra niños y apoderados, consulta sus inscripciones y solicita revisión si detecta un error. |
| Entregador | Consulta y confirma entregas del punto que tiene asignado. |

Cada perfil accede a las acciones del rol y a los permisos autorizados. El Encargado usa el portal de postulaciones y el Entregador tiene una vista de entregas.

![Inicio de sesión rediseñado](capturas/d6-1/despues-acceso-escritorio.png)

## Panel administrativo

En el encabezado, usa el botón de menú para contraer la navegación en el computador o abrirla en el celular. La sección actual queda destacada.

- **Dashboard.** Selecciona una campaña y revisa sus indicadores de cobertura, avance y operación.
- **Usuarios y roles.** Una cuenta autorizada puede crear usuarios, asignar un punto al Entregador y gestionar activación y revocación. Revisa la identidad, el acceso mínimo necesario y su vigencia antes de confirmar. Las operaciones administrativas quedan registradas.
- **Campañas.** Crea y revisa el borrador, define fechas y abre la campaña cuando esté lista. Las transiciones permitidas avanzan de borrador a abierta, cerrada y archivada.
- **Sectores y puntos.** Configura el sector y la dirección. En Programación, selecciona la campaña e indica fecha, hora de inicio y hora de término. Al editar un horario, revisa la cantidad de inscripciones pendientes y comunica el cambio a los beneficiarios.

![Panel administrativo con datos sintéticos](capturas/d6-1/despues-panel-escritorio.png)

### Crear y habilitar una cuenta

1. En **Usuarios**, selecciona **Crear usuario**. Ingresa el nombre completo, el correo, la contraseña inicial y su confirmación. Usa al menos 12 caracteres con letras y números. Puedes usar una frase con espacios de hasta 72 bytes. El icono de ojo cambia la visibilidad del campo.
2. Selecciona Administrador, Encargado o Entregador. Si eliges Entregador, selecciona el punto de entrega obligatorio.
3. Selecciona **Crear usuario** en el formulario. La confirmación indica si la cuenta quedó pendiente de aprobación. Selecciona **Revisar aprobación**, verifica identidad, rol y permisos, indica la vigencia y selecciona **Registrar aprobación**.
4. Selecciona **Activar** en el listado. Comprueba que el estado indique **Habilitado**. Entrega la contraseña inicial mediante un canal institucional autorizado.
5. Editar un usuario conserva su contraseña. Para recuperar el acceso, usa el flujo institucional de restablecimiento. Los cambios de identidad o permisos pueden exigir una nueva aprobación.

![Formulario de creación con las credenciales en blanco](capturas/d6-2/creacion-escritorio.png)

### Eliminar una cuenta

Desde **Usuarios**, selecciona la papelera de la cuenta, revisa el nombre y elige **Eliminar usuario**. Si cambias de decisión, selecciona **Cancelar**. El acceso y las sesiones de esa cuenta se invalidan y el historial permanece disponible. La propia cuenta se protege de esta operación.

## Niños, apoderados e inscripciones

1. Abre **Inscripciones** y elige una campaña abierta, un sector y un punto programado. Revisa la dirección, fecha y horario que muestra el sistema.
2. Ingresa los datos solicitados del niño y su fecha de nacimiento. El RUT del niño es opcional. El sistema calcula la edad a la fecha de referencia de la campaña.
3. Registra al apoderado con su RUT, indica el parentesco y marca si es principal y si puede retirar. Revisa los posibles duplicados antes de continuar. El sistema no fusiona registros automáticamente.
4. Confirma y conserva el código con formato NAV-AAAA-NNNNNN. Consulta la inscripción por código. En el portal puedes descargar una constancia de texto con el código, el estado y la información de retiro. Puedes imprimirla desde el visor de texto.

## Abastecimiento

1. En **Abastecimiento**, selecciona **Agregar juguete**. Completa nombre, SKU y cantidad entera positiva. El ingreso queda registrado en **Bodega central**. La confirmación muestra el nombre y la cantidad, y el listado abre la página donde quedó el juguete.
2. Si el SKU ya existe, elige **Reponer** y confirma la cantidad. El nombre del registro existente se conserva.
3. En **Distribuir**, selecciona un punto activo e indica la cantidad que sale de la bodega central. El movimiento de salida y el de entrada comparten una referencia.
4. El estado **Disponible** indica que hay unidades sin reservar. **Sin stock** indica que la cantidad disponible es cero. Los juguetes agotados siguen en el listado.

## Asignación y entrega

1. En **Asignación**, la persona administradora selecciona la inscripción y un juguete disponible en su punto. La operación reserva las unidades.
2. En **Entregas pendientes**, selecciona **Confirmar entrega** o localiza el código en **Consultar inscripción**. El Entregador ve el punto asignado, su programación y los totales. La lista se actualiza en segundo plano y también puedes usar **Actualizar lista**. Una inscripción sin reserva aparece en la consulta por código como pendiente de asignación.
3. Verifica al apoderado registrado y su RUT. Pídele que dibuje su firma electrónica simple con mouse, pantalla táctil o lápiz. Usa **Limpiar firma** para repetirla. Adjunta una fotografía si corresponde.
4. Confirma. El sistema consume la reserva, descuenta las unidades y mueve la operación a **Entregas completadas**. La hora real de la entrega aparece en **Entregas completadas** y en el comprobante. El comprobante y sus evidencias son de acceso privado.
5. Si hubo un error, la anulación sigue el flujo administrativo de aprobación y reversión. La solicitud de corrección de una inscripción se gestiona en **Solicitudes**.

## Estadísticas y reportes

Selecciona campaña y filtros. En **Reportes** usa la exportación CSV o XLSX disponible para la vista. Guarda el archivo en una ubicación municipal autorizada y comparte solo lo necesario.

## Portal simplificado de funcionarios

| Acción visible | Cómo usarla |
| --- | --- |
| Nueva postulación | Selecciona campaña y punto, completa los datos y confirma. Guarda el código. |
| Consultar estado | Busca por los criterios disponibles. El portal limita la consulta a tus propias postulaciones. |
| Solicitar rechazo | Localiza una postulación propia elegible, registra el motivo y envía la solicitud. Debe estar registrada, sin asignación vigente. |
| Consultar resultado | Revisa el estado de la solicitud en el portal. El administrador decide si aprueba o deniega y registra la justificación. |

La decisión administrativa queda registrada sin modificar automáticamente la inscripción ni el inventario.

![Acciones del portal en móvil con datos sintéticos](capturas/d6-1/despues-funcionario-3-movil.png)

![Cola administrativa con datos sintéticos](capturas/d6-1/despues-resolucion-escritorio.png)

Para practicar, usa la [guía de demostración](demostracion-local-d5.md).


Consulta el [procedimiento de programación y reprogramación](programacion-entregas-e1-3.md).

En el comprobante, selecciona **Ver firma** si tienes permiso para revisar evidencia. En teléfono o tablet, dibuja con un dedo dentro del recuadro. Mantén el dedo dentro del área para controlar el trazo. Consulta las [correcciones de entrega](correcciones-e1-3-1.md).


## Validación municipal y edad en E3.3

El registro nuevo queda **Pendiente de validación**. La edad de referencia acepta 0–10 años cumplidos. El sistema indica el rango 0–3, 4–7 u 8–10. En el campo Sexo, selecciona Femenino, Masculino o Sin informar según los datos disponibles. La fecha y horario de retiro dependen del punto programado.

En **Validación municipal**, el Administrador filtra las inscripciones y abre una revisión individual. Para observar, confirmar duplicidad o descartar una coincidencia, escribe el motivo. En una observación que pueda leer el Encargado, omite datos de otras personas. El historial registra la decisión y su responsable.

El Encargado ve el resultado y las observaciones en **Consultar inscripción**. Si el sistema avisa de una coincidencia, deja el registro en revisión municipal y conserva su código. Después de una validación favorable y sin bloqueos, el Administrador puede reservar un juguete. Si se observa una inscripción ya reservada, el Entregador debe esperar la resolución. La reserva se conserva. [Informe de E3.3](registro-validacion-duplicados-e3-3.md)


## Planificación municipal E3.4

En el perfil Administrador, abre **Planificación de regalos** y selecciona la campaña. Elige el territorio u organización y aplica los filtros. En **Más filtros** puedes limitar el periodo de registro o entrega y seleccionar sexo, edad, punto o estado. **Consultar inscripciones del filtro** abre la revisión municipal con esa selección.

La matriz muestra, en este orden, la demanda preliminar, la validada y la cantidad por revisar. Usa la demanda validada para preparar cantidades confirmadas. El resumen de existencias muestra el stock actual y el déficit estimado. Revisa también la cobertura por punto y la advertencia sobre clasificación de juguetes. **Exportar planificación XLSX** genera los totales y subtotales de la selección. [Definiciones y pruebas](gestion-planificacion-municipal-e3-4.md)

## Escaneo QR y constancia de retiro E3.5

En **Consultar postulación**, abre **Ver constancia de retiro** y elige **Imprimir constancia**. La validación municipal se indica en el documento. Una inscripción pendiente puede tener una constancia informativa.

En **Entregas**, pulsa **Escanear QR**, permite el acceso a la cámara y apunta al QR. Si necesitas salir del lector, elige **Cancelar escaneo**. Puedes usar el código de inscripción desde **Consultar inscripción**. Identifica al adulto responsable registrado, verifica el RUT con la documentación presentada y pide la firma. Al confirmar, abre **Ver comprobante** si tienes el permiso correspondiente. [Guía de pruebas físicas](entregas-firma-qr-e3-5.md#verificación-física-pendiente)

## Rendición municipal E3.6

Selecciona **Rendición municipal** desde el perfil Administrador. Elige campaña y aplica los filtros. Revisa los indicadores y advertencias antes de seleccionar **Exportar rendición XLSX**. Las hojas de inventario y conciliación muestran diferencias y saldos sin historial. La exportación no cierra la campaña. Para detalle superior a 10.000 filas, usa **Exportar Excel** desde **Reportes**. [Informe E3.6](reportes-excel-rendicion-e3-6.md)
