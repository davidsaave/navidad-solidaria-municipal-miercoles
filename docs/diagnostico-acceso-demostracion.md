# Diagnóstico de acceso en la demostración local

## Causa confirmada

El frontend de http://127.0.0.1:5189 sirve solicitudes a Laravel en 127.0.0.1:8029. Una consulta de solo lectura desde ese mismo proceso confirmó PostgreSQL en 127.0.0.1:56549, base e13_demo, clúster 7713973193694312852 y directorio navidad-e13-verified-c47ee22dd081476694095e9e7ee6fe9c/data bajo TEMP. El correo admin@ejemplo.cl está ausente de users, incluidas las filas retiradas lógicamente. La búsqueda autenticada en la API también devolvió cero coincidencias.

La cuenta existe en navidad_solidaria_demo, la demostración persistente asociada al frontend 5175 y a PostgreSQL 56455. Su clúster estaba detenido y se inspeccionó una copia temporal de los archivos actuales con transacciones de solo lectura. No se restauraron respaldos ni se inició el clúster original.

| Origen | Estado observado |
| --- | --- |
| Demostración 5189, e13_demo | Cuenta ausente. |
| Demostración persistente, navidad_solidaria_demo | Administrador, activa, sin eliminación lógica, con aprobación individual vigente hasta el 23 de febrero de 2027 a las 07:06:44 UTC, sin revocación. Laravel indicó que la cuenta es elegible para iniciar sesión. |
| Respaldo base D5 | Cuenta ausente. |
| Respaldos previos a D5.5 y E1.1 | Cuenta registrada como Coordinador, activa y sin aprobación individual requerida en esas instantáneas. |

La demostración de E1.3/E1.3.1 se preparó como un entorno nuevo con datos sintéticos. El archivo PG_VERSION del clúster que sirve 5189 data del 30 de noviembre de 2026 a las 08:35:43, según el reloj local del equipo. E1.3.2 usó ese mismo entorno para la observación de Chrome y un clúster separado para PHPUnit y concurrencia. No se encontró evidencia de una reconstrucción de la base de 5189 durante E1.3.2 ni de que ese entorno haya contenido la cuenta. [Preparación E1.3](programacion-entregas-e1-3.md) · [Validación E1.3.2](validacion-final-e1-3-2.md)

## Autenticación y prueba HTTP

Laravel valida los campos, normaliza el correo, excluye registros retirados y comprueba la contraseña mediante su proveedor de autenticación. Después comprueba el estado y la elegibilidad de la cuenta. El mensaje genérico y el HTTP 422 pueden corresponder tanto a una cuenta ausente como a una contraseña incorrecta o a una cuenta sin elegibilidad. En 5189, la ausencia de la fila basta para explicar el fallo. La cuenta persistente tiene una contraseña almacenada con bcrypt. No se ensayó su contraseña ni se inició sesión con esa cuenta.

En PostgreSQL desechable, el flujo con una cuenta sintética de rol Encargado dio estos resultados.

| Operación | Resultado |
| --- | --- |
| Alta desde la API de administración | HTTP 201, cuenta pendiente. |
| Login antes de la aprobación | HTTP 422. |
| Aprobación individual | HTTP 201. |
| Login con aprobación y antes de la activación | HTTP 422. |
| Activación explícita | HTTP 200. |
| Login y cierre | HTTP 200 y 204. |
| Consulta de sesión después del cierre | HTTP 401. |
| Login después de detener e iniciar Laravel con el mismo PostgreSQL | HTTP 200 para el mismo ID. |

Se comprobó con Hash::check que la credencial sintética coincidía con la representación almacenada y que la aprobación seguía vigente después del reinicio. No se identificó un defecto de autenticación o persistencia que requiriera cambiar código.

## Conservación de los datos de pruebas manuales

Para conservar altas y registros, usa la demostración persistente y reiníciala con Start.ps1 y Stop.ps1. Esos scripts reutilizan el directorio de datos. Para conservar en forma estable un entorno con E1.3, aprovisiona una demostración dedicada con un directorio fijo y un lanzador que reutilice el clúster. Reserva Initialize o Reset para una reprovisión deliberada y respaldada. [Guía de instalación y demostración](guia-instalacion.md)

No se modificaron la cuenta, el código funcional, la base persistente ni backend/.env. Tampoco se realizaron conexiones a Supabase. Costo adicional de $0 CLP.
