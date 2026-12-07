# E1.3.2 — Validación técnica final

## Actualización automática del Entregador

Chrome DevTools Protocol registró solicitudes y respuestas de la API con marcas de tiempo, método, ruta y estado. El análisis de solapamiento consideró las solicitudes de aplicación sin incluir las comprobaciones CORS OPTIONS. Las dos rutas consultadas se miden de forma independiente.

| Fase | Duración | Resultado |
| --- | --- | --- |
| Entregas visible | 47,4 s | Cuatro GET por ruta. Los tres intervalos consecutivos fueron de 14.992 a 15.011 ms. |
| Historial después de abandonar Entregas | 46,5 s | Cero consultas a la cola y al resumen. |
| Después del HTTP 204 del cierre de sesión | 46,5 s | Cero solicitudes de aplicación a la API. |
| Entregas en una nueva sesión | 47,4 s | Tres GET por ruta, separados por 15.000 a 15.010 ms. |

En ambas sesiones se observó como máximo un GET activo por ruta. En una prueba separada se retuvo cada consulta mediante CDP y el navegador la marcó como cancelada tanto al salir de Entregas como al cerrar sesión. [Registro de red](evidencias/e1-3-2/red-chrome.json) · [Cancelación de cola](evidencias/e1-3-2/e132-cancelacion.json) · [Cancelación de resumen](evidencias/e1-3-2/e132-cancelacion-resumen.json)

## Concurrencia en puntos de entrega

Dos sesiones HTTP independientes, coordinadas en procesos PHP distintos, enviaron el mismo nombre y sector. Se usaron campañas distintas para evitar que el bloqueo de programación serializara ambas solicitudes antes de llegar al INSERT. La barrera temporal en el evento de creación del modelo esperó a que ambas solicitudes superaran la validación de Laravel. La barrera existió únicamente en el entorno desechable.

Una solicitud recibió HTTP 201 y la otra HTTP 422 con «Ya existe un punto de entrega con este nombre en el sector seleccionado.». PostgreSQL registró un solo punto, una programación y un registro de auditoría para la operación. La restricción de unicidad seguía activa y validada. [Evidencia HTTP](evidencias/e1-3-2/race.json) · [Verificación SQL](evidencias/e1-3-2/race-sql.txt)

## Firma electrónica en un dispositivo físico

E1.3.1 verificó con Chrome la firma con ratón y con toque emulado en teléfono y tablet. La comprobación física queda pendiente. [Informe E1.3.1](correcciones-e1-3-1.md)

1. En un Android conectado por USB y ya autorizado para depuración, usa ADB si ya está disponible en el equipo. Ejecuta `adb reverse tcp:5189 tcp:5189` y `adb reverse tcp:8029 tcp:8029`. Abre http://127.0.0.1:5189/login en Chrome desde el dispositivo. Para otros dispositivos, usa un acceso local que ya esté autorizado. Mantén la demostración en loopback y el firewall intacto.
2. Usa una cuenta sintética de Entregador y un beneficiario sintético elegible. Si hace falta preparar una reserva, usa los perfiles sintéticos descritos en el informe E1.3.
3. Firma con el dedo. Verifica que el trazo siga el dedo, que la página permanezca en su lugar al dibujar y que **Limpiar firma** borre el trazo y deshabilite la confirmación. Firma otra vez, confirma y abre el comprobante para verificar la firma.
4. Si usaste ADB, retira ambos reenvíos con `adb reverse --remove tcp:5189` y `adb reverse --remove tcp:8029`. [Acceso a cuentas sintéticas](programacion-entregas-e1-3.md#acceso-a-la-demostración-desechable)

## Regresión y entrega

PHPUnit pasó con **141 pruebas y 1.734 aserciones**, igual que E1.3.1. Laravel Pint, Oxlint, TypeScript y el build de React finalizaron sin errores. La prueba concurrente y PHPUnit usaron bases desechables locales cuyo host, base y directorio se verificaron antes de ejecutar. [Salida de PHPUnit](evidencias/e1-3-2/phpunit.out)

E1.3.1 se conserva como versión funcional. Los cambios de E1.3.2 corresponden al informe y sus evidencias. El SHA-256 del ZIP existente coincide con su archivo de verificación: 852ADFCACC52AE27E77DAB3901947F382957B48305CACA65C139DC86F6A9FD95. La [demostración desechable](http://127.0.0.1:5189/login) respondió HTTP 200. La base persistente y backend/.env quedaron intactos. Costo adicional de **$0 CLP**.
