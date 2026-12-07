# Demostración local D5

D5 utiliza datos sintéticos y herramientas instaladas en el equipo. El costo adicional fue **$0 CLP**. La demostración local no constituye autorización para producción institucional.

## Entorno

La copia de trabajo está en `<carpeta-del-proyecto>`. Los datos persistentes, el respaldo base y los registros operativos están en `%LOCALAPPDATA%\NavidadSolidaria-D5`, con acceso limitado a la cuenta de Windows que los creó. PostgreSQL 17 escucha en `127.0.0.1:56455` y usa exclusivamente `navidad_solidaria_demo` con el rol local `navidad_d5_local`. Los auxiliares verifican el identificador de clúster, el directorio de datos, el servidor, el puerto, la base y el rol. Laravel se ejecuta desde una copia local sin `.env` con variables de proceso y configuración aislada. El archivo `backend/.env` original se conservó intacto. El frontend escucha en `127.0.0.1:5175` y Laravel en `127.0.0.1:8015`.

Las validaciones con cambios en datos usan una restauración desechable con identidad diferente, base `navidad_d5_validation` y puerto `56456`. Los puertos de esa API y frontend son `8016` y `5176`. No se contactó Supabase ni se usaron las bases protegidas.

## Inicio y cuentas

Desde la copia de Documents, ejecuta los siguientes comandos en PowerShell.

```powershell
Set-Location '<carpeta-del-proyecto>'
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\demo\Start.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\demo\Account.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\demo\Account.ps1 -Account 1 -Field Password
```

El navegador abre [la demostración local](http://127.0.0.1:5175). `-NoBrowser` inicia los mismos servicios sin abrir Chrome. El inicio normal comprueba el esquema y la disponibilidad local. Las migraciones, la carga inicial y las restauraciones se ejecutan mediante auxiliares separados.

Hay dos cuentas sintéticas por rol en orden de Administrador, Coordinador, Encargado y Entregador. La primera cuenta fue aprovisionada con expediente firmado y las siete restantes recibieron aprobación individual y activación separada. Las credenciales aleatorias se guardaron con DPAPI para el usuario actual de Windows. `Account.ps1` lista los correos y copia el campo solicitado. Para obtener la contraseña, desactiva historial y sincronización del portapapeles, escribe `COPIAR` y pégala directamente en el formulario local. El auxiliar borra ese valor del portapapeles a los 30 segundos si sigue allí. Las aprobaciones tienen vencimiento y se aplica la política de acceso habitual.

## Datos y recorrido

| Área | Datos iniciales |
| --- | --- |
| Cobertura | 2 campañas, 4 sectores y 6 puntos de entrega |
| Beneficiarios | 100 niños, 80 apoderados y 100 inscripciones |
| Abastecimiento | 6 categorías, 20 juguetes, 4 proveedores y 6 compras, incluidas 3 parciales |
| Inventario | 150 unidades recibidas, 110 físicas, 30 reservadas y 80 disponibles. 6 juguetes agotados y 4 con stock bajo |
| Operación | 70 asignaciones, 40 entregas efectivas, 1 anulada, 41 comprobantes y 6 autorizaciones a terceros |

Entra como administrador y revisa el dashboard y la campaña abierta. En Niños y apoderados registra un hogar sintético y luego inscríbelo en un sector y punto de entrega de esa campaña. En Inventario toma nota del saldo y asigna un juguete disponible. La reserva incrementa el stock reservado y reduce el disponible sin cambiar el físico. Completa la entrega con el apoderado, abre el comprobante y comprueba que el stock físico y la reserva disminuyeron. Consulta Estadísticas, descarga CSV y XLSX desde Reportes y cierra sesión antes de revisar los permisos con otro rol.

## Detención, respaldo y restablecimiento

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\demo\Stop.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\demo\Reset.ps1
```

El apagado valida la identidad de los procesos registrados y conserva los datos. Cierra la ventana de Chrome de la demostración al terminar. `Reset.ps1` exige escribir `RESTABLECER D5`; verifica el respaldo, reemplaza los datos de demostración y conserva las credenciales protegidas y el diario de consumo fuera del respaldo. El respaldo omite sesiones y solicitudes de restablecimiento de contraseña. Después de restablecer puede iniciarse la aplicación con `Start.ps1`. El restablecimiento de la base persistente no se ejecutó durante la validación.

`Initialize.ps1` prepara un entorno nuevo y se detiene si el directorio ya existe. `Baseline.ps1` captura el primer respaldo verificado con la aplicación detenida y se detiene si ya existe. `Validate.ps1` y `Validate.mjs` ejecutan las comprobaciones en una restauración desechable. `Common.ps1` encapsula la configuración e identidad y `Fixture.php` utiliza los mecanismos de firma, aprobación y servicios de dominio del proyecto para la preparación.

## Resultados

- Inventario comprobado en dos arranques de la demostración con 41 tablas y 28 migraciones. Los agregados se conservaron después del apagado y arranque.
- Verificación de los datos iniciales con ocho aprobaciones, 572 entradas de auditoría y cero diferencias de IVA.
- PHP, PowerShell y JavaScript aprobaron sus comprobaciones de sintaxis. Oxlint finalizó correctamente.

## Validación final del 26 de noviembre de 2026

- Dos ciclos con `Start.ps1 -NoBrowser` y `Stop.ps1` confirmaron la identidad de PostgreSQL y Laravel, 41 tablas y el historial de 28 migraciones. Conservaron los mismos agregados y liberaron los tres puertos al detenerse.
- Se verificaron 150 unidades recibidas, 110 físicas, 30 reservadas y 80 disponibles, ocho aprobaciones, 572 entradas de auditoría, tres compras parciales y cero diferencias en la suma del importe neto y el IVA por unidad.
- El recorrido HTTP pasó 115 comprobaciones en PostgreSQL desechable. Incluyó acceso de las ocho cuentas, permisos de los cuatro roles, inscripción, reserva, entrega, comprobante, saldos, dashboard y exportaciones CSV y XLSX.
- Chrome comprobó el login en escritorio y 23 vistas en 1440×1000 y 390×844. Pasaron 49 comprobaciones de pantalla, consola y red. El auxiliar se ajustó para reconocer el encabezado «Actividad administrativa».
- El primer intento de PHPUnit omitió una biblioteca al copiar el backend. Tras ajustar la copia, PHPUnit ejecutó 128 pruebas con SQLite en memoria y registró 118 errores y 11 pruebas marcadas como riesgosas. Las pruebas de base de datos encontraron SQL de PostgreSQL en la migración que actualiza `purchase_item_vat_check`. Queda pendiente la regresión completa de PHPUnit en PostgreSQL.
- El arranque se verificó con `-NoBrowser`. Chrome se verificó mediante el auxiliar de validación. El restablecimiento sobre la base persistente quedó sin ejecutar. La validación usó una restauración desechable y dejó los servicios detenidos. Costo adicional de **$0 CLP**.


Consulta el [informe de cierre D5.1](validacion-final-demostracion-d5-1.md) para revisar la regresión PostgreSQL, el arranque y el restablecimiento desechable.


El [informe de cierre D5.2](cierre-demostracion-d5-2.md) documenta la corrección de C2, la diferencia de PHPUnit y la prueba desechable del testigo monotónico.

## Actualización D5.5

D5.5 quedó validado con 42 tablas, 29 migraciones y 11 cuentas. El marcador de mantenimiento se retiró. Usa los comandos de inicio y detención de esta guía para el entorno local.

Las tres cuentas adicionales son d55-registro@example.test para registrar, d55-consulta@example.test para consultar sus propias postulaciones y d55-integral@example.test para registrar, consultar y solicitar rechazos. Los administradores conservan el menú completo y resuelven los rechazos desde su sección administrativa. La resolución conserva el estado de la postulación y el inventario. Para ejercicios que crean o modifican datos, ejecuta Validate.ps1. Reset.ps1 protege la base actualizada del restablecimiento con el respaldo histórico. Consulta el [informe de D5.5](actualizacion-demostracion-d5-5.md) para ver los resultados y el estado de mantenimiento.
