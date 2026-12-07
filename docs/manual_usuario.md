# Manual de usuario: campañas e inscripciones (C1)

## Acceso

Inicia sesión con tu cuenta municipal. Las opciones visibles dependen de tus permisos. Laravel valida los permisos en cada solicitud; que una opción no aparezca en el menú no sustituye esa autorización.

## Campañas

En **Campañas** puedes buscar por nombre. Administrador y Coordinador pueden crear una campaña en estado borrador, editar sus datos y avanzar por las transiciones permitidas: borrador → abierta → cerrada → archivada. Para abrirla se requieren fechas válidas. Una campaña con inscripciones u operaciones relacionadas no se puede eliminar.

El Encargado puede consultar campañas según su permiso, pero no administrarlas. El Entregador no tiene permiso C1 para estas operaciones.

## Sectores y puntos de entrega

En **Sectores y puntos de entrega**, los usuarios autorizados pueden registrar o editar sectores y puntos, y activar/desactivar los existentes. Cada punto pertenece a un sector. No se puede inscribir en un punto inactivo ni usar un sector inactivo. No se puede eliminar un sector o punto que tenga registros relacionados.

Administrador y Coordinador administran esta configuración. El Encargado puede consultar las opciones autorizadas para la inscripción.

## Inscribir a un niño

1. Abre **Inscripciones** y elige la campaña abierta y el punto de entrega.
2. Ingresa los datos del niño, su fecha de nacimiento, sector y los demás campos disponibles. El RUT del niño es opcional.
3. Ingresa nombre, RUT chileno obligatorio y datos de contacto del apoderado; selecciona el parentesco y define si es apoderado principal y puede retirar.
4. Revisa las coincidencias que muestre la búsqueda de posibles duplicados.
5. Si aparecen candidatos, decide si corresponde continuar como nuevo registro. La aplicación no fusiona ni elimina niños automáticamente.
6. Confirma la inscripción. El backend valida RUT, edad calculada a la fecha de referencia de la campaña, campaña/punto/sector activos y duplicidad antes de guardar.
7. Conserva el código mostrado, con formato `NAV-AAAA-NNNNNN`, para consultar la inscripción.

Si falta un dato obligatorio o no pasa una validación, corrige el formulario según el mensaje recibido. No intentes estimar ni enviar la edad: la edad se calcula en backend. Un niño puede tener RUT opcional; el RUT del apoderado es obligatorio y se protege en la base de datos.

El Encargado puede inscribir si su rol mantiene `campaign_registrations.create`. El Entregador no puede crear inscripciones. Los datos de niños y apoderados son privados; no los compartas fuera de los fines de la campaña.

## Consultar registros

La lista permite buscar y filtrar inscripciones conforme a los permisos de la cuenta. La búsqueda por código identifica la inscripción. El código puede prepararse para una representación QR futura, pero el escaneo y el flujo de entrega todavía no son parte de esta etapa.

## Alcance actual

Esta guía cubre campañas, sectores, puntos e inscripción inicial. Inventario, compras, asignación de juguetes, autorización de terceros y entrega de juguetes se desarrollarán en etapas posteriores. Los plazos de conservación de evidencias y datos deben ser definidos por la municipalidad.
