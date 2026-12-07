# E1.3.1 — Correcciones y validación de entregas

## Puntos de entrega

El error HTTP 500 se producía al guardar un mismo nombre dentro del sector. PostgreSQL rechazaba la escritura con la restricción delivery_points_sector_id_name_unique y la excepción llegaba sin traducción al controlador. Laravel ahora valida el par antes de guardar, omite el propio registro al editar y compara el sector efectivo aunque el nombre no cambie. Si dos escrituras superan la comprobación previa, la restricción sigue actuando y el controlador convierte esa colisión en HTTP 422. React presenta «Ya existe un punto de entrega con este nombre en el sector seleccionado.» y conserva los campos porque sólo limpia el formulario al guardar con éxito.

## Firma y actualización

El lienzo sigue el puntero primario, escala según su tamaño visible y cancela el trazo al perder la captura. Conserva touch-action none y rechaza enviar un lienzo sin tinta. El comprobante permite abrir la firma mediante el endpoint privado, con la autorización existente. La actualización mantiene la cola anterior durante la consulta, cancela peticiones al salir y descarta respuestas canceladas para impedir que una respuesta obsoleta sustituya la lista. El formulario conserva su estado local cuando la cola cambia.

## Verificación

- PHPUnit completo en PostgreSQL desechable aprobó 141 pruebas y 1.734 aserciones, incluida la suite de concurrencia. Pint, Oxlint, TypeScript y el build pasaron.
- Chrome verificó HTTP 422 al duplicar en alta y edición, edición con nombre intacto y dos solicitudes HTTP simultáneas con resultados 201 y 422. El servidor HTTP de la demostración puede serializar peticiones. El ensayo no fuerza que ambas escrituras superen la comprobación previa en PostgreSQL.
- Firma con ratón en 1440 × 900, toque emulado en 768 × 1024 y 390 × 844. Se comprobó el trazo, la ausencia de desplazamiento durante el toque, Limpiar firma, el botón deshabilitado con el lienzo vacío, persistencia de firma y foto seleccionada durante 16 segundos, confirmación y vista privada en el comprobante.
- El caso Chrome observó al nuevo beneficiario sin recargar, verificó el filtro por punto y comprobó un único registro y un solo descuento. La retirada de listeners y la cancelación al desmontar se revisaron en el código. Queda pendiente una medición de red específica después de cerrar sesión.
- La firma táctil se validó en emulación. Queda pendiente la comprobación en dispositivos físicos.

[Comprobante con firma sintética](capturas/e1-3-1/firma-comprobante-movil.png)

## Archivos y acceso

Se modificaron backend/app/Http/Controllers/Api/DeliveryPointController.php, frontend/src/delivery/DeliveriesPage.tsx, frontend/src/inventory/inventoryApi.ts y frontend/tests/e131-browser.mjs. Se actualizaron el manual, su PDF, el README y este informe.

La demostración desechable está disponible en http://127.0.0.1:5189/login. El procedimiento para usar las cuentas sintéticas está en el [informe E1.3](programacion-entregas-e1-3.md). Se conservaron la base persistente y los paquetes previos. Costo adicional de **$0 CLP**.

