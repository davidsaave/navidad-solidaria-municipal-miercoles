# E3.5 · Entregas, firma electrónica y QR

El acta de San Joaquín incorpora lectura QR en el módulo de entrega y en la fase de noviembre. La referencia de E3.4 es 50 de 53 funciones verificadas (94,3 %), 532 criterios de auditoría, 35 migraciones y 151 pruebas PHPUnit con 2.002 aserciones. E3.5 conserva la estructura de datos.

## Flujo de retiro

El Encargado consulta la postulación dentro de su ámbito y abre **Ver constancia de retiro**. La constancia indica campaña, código, beneficiario, territorio, organización si corresponde, punto, dirección, fecha programada, inicio, término e instrucciones. Una inscripción que requiere validación se presenta como informativa. Si faltan datos de programación se muestra **Por definir**. **Imprimir constancia** abre la impresión del navegador, que también permite guardar PDF.

El Entregador pulsa **Escanear QR** en Entregas. El lector solicita video con preferencia por la cámara trasera y muestra una vista previa. La decodificación ocurre en memoria. El lector detiene el video al recibir una lectura con el formato esperado, al cancelar y al desmontarse durante la navegación o el cierre de sesión. El Entregador también puede consultar por código. Las demás opciones autorizadas de búsqueda del portal, incluido RUT, siguen disponibles.

En ambos recorridos de entrega, el funcionario identifica al adulto responsable registrado, coteja su RUT, recoge una firma electrónica simple y puede adjuntar una fotografía. Laravel verifica el receptor registrado y, en la transacción existente, registra entrega, comprobante, movimiento de inventario y auditoría. La interfaz actualiza sus contadores y pendientes y ofrece el enlace al comprobante. La fecha efectiva se muestra en America/Santiago. La reprogramación del punto se aplica a futuras constancias y la hora efectiva del comprobante procede del registro de entrega.

## Formato, API y permisos

| Operación | Contrato |
| --- | --- |
| Obtener constancia | La respuesta autorizada de postulación en el portal incluye **pickup_qr** para las inscripciones validadas vigentes en campaña abierta o cerrada. El portal aplica el ámbito organizacional existente. |
| Consultar por escaneo | **POST /api/deliveries/lookup** con **qr**. Requiere sesión activa, permiso **deliveries.register**, rol Entregador y punto asignado. Comprueba la correspondencia con la campaña cifrada. |
| Consultar manualmente | El mismo endpoint recibe **code** y, donde las reglas anteriores lo requieren, **recipient_rut**. Acepta una sola modalidad por solicitud y conserva el límite de 30 solicitudes por minuto. |
| Confirmar entrega | **POST /api/campaign-registrations/{id}/deliveries**. Usa receptor, RUT, firma y fotografía opcional. La transacción vuelve a controlar usuario, permisos, punto, revisión municipal, identidad, reserva y entrega efectiva previa. |
| Comprobante y evidencia | **GET /api/deliveries/{id}/receipt** y endpoints privados de firma y fotografía. Las reglas de acceso y auditoría existentes se aplican primero. El comprobante incorpora campaña, territorio y organización si existe. |

El prefijo **NSM1.** identifica la versión. Sigue una referencia cifrada y autenticada por Laravel, codificada en base64url canónico. Su texto cifrado representa los identificadores internos de inscripción y campaña. Cada emisión es aleatoria. El contenido carece de RUT, nombres, URL y credenciales de sesión. La referencia sirve para consulta y exige sesión y permisos de punto. El servidor responde con el mismo mensaje de ausencia para códigos de formato reconocible alterados, referencias inexistentes, otra campaña o un punto ajeno. El lector descarta formatos extraños en el navegador y siempre usa el endpoint local fijo.

La firma se recibe por HTTPS en JPEG o PNG, hasta 5 MB y 2.048 × 2.048 píxeles. GD comprueba que la imagen se pueda decodificar y contenga contraste entre el trazo y el fondo. La fotografía complementaria continúa como JPEG, PNG o WebP, hasta 5 MB, con comprobación del formato real y decodificación en GD hasta 24 megapíxeles. Laravel usa almacenamiento privado con nombres generados. La escritura de evidencia y las operaciones de entrega conservan los controles de reversión existentes. Los datos descriptivos de campaña, punto, territorio y organización se consultan en la inscripción. Fecha efectiva, receptor, funcionario, juguetes e identificador se toman del comprobante registrado.

## Dependencias y operación

- **qrcode 1.5.4, MIT**. Generación local de la imagen PNG. [Repositorio y licencia](https://github.com/soldair/node-qrcode/blob/master/license)
- **qr-scanner 1.4.2, MIT**. Lectura local y decodificador alternativo en un worker del propio build. [Repositorio y licencia](https://github.com/nimiq/qr-scanner/blob/master/LICENSE)
- **GD de PHP**. Habilitar en el runtime de Laravel con soporte para JPEG, PNG y WebP antes de activar E3.5. Para las pruebas locales de Windows se activa solo en el proceso con **php -d extension=gd**.

La cámara requiere un contexto seguro y permiso del usuario. Localhost y loopback sirven para ensayos en el mismo equipo. La dirección HTTP privada de un computador abierta desde otro dispositivo no equivale a localhost. Para un ensayo físico autorizado usar un sitio institucional de prueba con HTTPS o una instalación HTTPS local de confianza. Chrome, Edge, Firefox y Safari deben disponer de acceso a cámara y permisos del sistema operativo. El lector incluye una alternativa a BarcodeDetector. [Documentación de acceso a cámara](https://developer.mozilla.org/en-US/docs/Web/API/MediaDevices/getUserMedia)

Para un futuro despliegue en Render configurar la URL pública de la API en HTTPS, los orígenes precisos de CORS y Sanctum, cookies seguras y el proxy confiable de Laravel. Mantener la aplicación en una página de nivel superior con acceso a cámara para su propio origen. Si se usa una política de permisos, permitir la cámara al propio origen. Servir los archivos JavaScript y el worker desde el mismo frontend y habilitar GD y almacenamiento privado en el backend. Preservar las claves de la instalación mediante el mecanismo habitual de secretos y considerar las constancias vigentes al rotarlas. [TLS de Render](https://render.com/docs/tls) · [Política de permisos de cámara](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Permissions-Policy/camera)

## Verificación física pendiente

1. En un entorno de prueba HTTPS autorizado, genera la constancia de una inscripción sintética validada y conserva una copia en pantalla y otra impresa al tamaño previsto.
2. En Android y iOS, inicia sesión como Entregador del punto. Abre el lector, concede permiso y escanea las dos copias con la cámara trasera. Repite con otro punto, con permiso rechazado y por búsqueda manual.
3. En un dispositivo táctil, firma con el dedo dentro del recuadro y comprueba la conservación del trazo durante la actualización. Limpia y repite con lápiz si el dispositivo lo admite. Confirma una sola entrega y compara pendientes, completadas, comprobante y reserva.
4. Anota dispositivo, navegador, fecha y resultado. Usa solo una inscripción sintética y evita adjuntar nombres, credenciales, firmas o fotos reales al informe.

## Pruebas y cumplimiento

| Verificación | Resultado observado |
| --- | --- |
| PHPUnit sobre PostgreSQL 17 desechable | **153 pruebas y 2.106 aserciones**. Se compararon consulta QR y manual, versión, formato, alteración, referencia inexistente, campaña, usuario inactivo, punto ajeno, revisión, duplicidad, anulación, reserva, entrega repetida y privacidad. Se rechazaron firmas vacías y archivos sin contenido de imagen. |
| Concurrencia PostgreSQL | Dos procesos y dos Entregadores compitieron con una referencia QR y una consulta manual por la misma inscripción. Una entrega se registró, la otra se rechazó y cada saldo se descontó una sola vez. También pasaron las carreras y reversiones anteriores de la suite. |
| Constancia en Chrome 158 mediante DevTools | El Encargado autenticado generó la constancia. Chrome produjo un PDF de una página con la imagen de 600 × 600 píxeles. El QR de la vista previa se convirtió en una fuente local de cámara simulada y se leyó con el worker alternativo. |
| Entregador en Chrome | Permiso rechazado, cámara ausente, cancelación, liberación al leer, navegar y cerrar sesión, búsqueda manual de una entrega previa, firma con mouse y tacto emulado, limpieza, conservación durante la actualización, confirmación sin fotografía y actualización de pendientes y completadas. |
| Roles y resoluciones | Administrador, Encargado y Entregador autenticados a 1.440 × 900, 768 × 1.024 y 390 × 844. |
| Pint, Oxlint, TypeScript y build de React | Pasaron. Vite avisó que el bloque principal supera 500 kB minificados. El generador y el lector se cargan por separado. |

Los datos, perfiles de Chrome, archivos privados y bases usados en las verificaciones fueron sintéticos y desechables. Se verificaron la configuración efectiva de Laravel y la identidad del servidor PostgreSQL antes de aplicar el esquema existente. Los primeros ensayos permitieron corregir la configuración de Sodium del proceso y de sus trabajadores, el montaje de la vista de impresión y la emulación de BarcodeDetector. El ensayo con teléfono, papel impreso, pantalla táctil y lápiz físicos sigue pendiente.

**M40 queda verificado en entorno desechable.** El avance es **51 de 53 funciones (96,2 %)**. Las verificaciones de la demostración persistente y de producción corresponden a sus respectivos despliegues autorizados. M52 y M53 continúan en la propuesta E3.6. [Matriz municipal](matriz-cumplimiento-municipal-e3.md#verificación-funcional-e35)

## Archivos afectados

- Laravel, **app/Support/PickupQr.php**, **app/Rules/HasVisibleSignature.php**, **bootstrap/app.php**, los controladores **CampaignRegistrationController**, **DeliveryWorkflowController** y **DeliveryEvidenceController**, y **app/Services/DeliveryService.php** y **app/Services/DeliveryEvidenceService.php**.
- React, **src/campaign/PickupCertificate.tsx**, **src/campaign/pickup.ts**, **src/campaign/qrcode.d.ts**, **src/campaign/RegistrationPortal.tsx**, **src/delivery/PickupQrScanner.tsx**, **src/delivery/DeliveriesPage.tsx**, **src/App.css**, **package.json** y **package-lock.json**.
- Pruebas, **tests/Feature/DeliveryWorkflowIntegrationTest.php**, **tests/Feature/PostgresConcurrencyTest.php** y **tests/Support/postgres_concurrency_worker.php**.
- Documentación, este informe, **manual-usuario.md**, **manual-tecnico.md**, **arquitectura.md** y **matriz-cumplimiento-municipal-e3.md**.

## Propuesta E3.6

Completar M52 con exportaciones XLSX detalladas que superen 10.000 registros, preserven filtros y permisos, eviten fórmulas inyectadas y mantengan memoria acotada. Probar integridad y rendimiento con una campaña sintética de al menos 13.500 inscripciones. Para M53, conciliar inscripciones elegibles, asignaciones, existencias, entrega efectiva y anulaciones, con agrupaciones por campaña, territorio y organización, y trazabilidad hasta los movimientos autorizados. Validar el contenido de los informes con referentes municipales antes de acreditar la rendición.
