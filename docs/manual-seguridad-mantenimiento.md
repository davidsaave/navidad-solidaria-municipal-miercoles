# Manual de seguridad y mantenimiento

## Acceso y auditoría

Crea cuentas individuales, concede el permiso mínimo y verifica el acceso efectivo. Registra la aprobación individual, su referencia, alcance y vencimiento. Ante cambio de funciones, baja o incidente, revoca accesos y verifica que se bloquee la sesión según la generación vigente. Separa otorgamiento de permisos, activación y recuperación. Revisa periódicamente autorizaciones próximas a vencer y actividad administrativa. Los registros incluyen eventos de acceso, operación y decisiones de rechazo. Restringe su lectura y conservación.

## Continuidad y recuperación excepcional

Mantén cobertura administrativa y revisa la continuidad antes de desactivar, revocar o reducir un acceso. Si se pierde el acceso administrativo, el procedimiento exige autorización institucional independiente, destino acreditado, expediente individual firmado y operación interactiva. La custodia debe separar la clave firmante de las cuentas operativas y del entorno restaurable. La aplicación verifica el expediente y registra el consumo en un diario independiente. El comando app:admin:reconcile-authorizations comprueba la correspondencia del diario con el estado SQL. Ante una discrepancia conserva evidencia y aplica el procedimiento institucional antes de reintentar. Consulta la [recuperación institucional](implementacion-recuperacion-d4-7-2.md).

## Respaldos y restauración

- Respalda PostgreSQL y los archivos privados con manifiestos SHA-256. Incluye la política de retención aprobada y verifica que un respaldo pueda restaurarse. Protege claves y manifiestos con custodia y acceso acordes al contenido.
- Detén escrituras según la ventana operativa. Identifica el destino, restaura primero en una instancia aislada y coteja schema, historial de migraciones, huellas y archivos asociados. Conserva la copia original. Separa datos transitorios que no deban revivir.
- Mantén el diario y el testigo de confianza en dominios independientes de restauración. **Restaurar PostgreSQL, diario y testigo al mismo punto anterior puede borrar la evidencia observable del consumo y reabrir una autorización ya utilizada.** Comprueba la posición del testigo y concilia antes de habilitar operaciones administrativas.
- La demostración protege el clúster, sus archivos, el diario y una política de confianza en el equipo local. El testigo monotónico se ensayó aparte con datos sintéticos. La infraestructura institucional debe acreditar la separación y la recuperación real.

## Datos y operación

Mantén el RUT y los campos protegidos dentro del flujo de Laravel. Controla respaldos, exportaciones, comprobantes y evidencias privadas. Revisa permisos de almacenamiento y disponibilidad. Conserva las claves de cifrado necesarias para restaurar los datos y gestiona rotación con un procedimiento aprobado. Evita registrar cuerpos sensibles, enlaces de recuperación y credenciales.

Antes de actualizar dependencias revisa avisos y archivos de bloqueo, prueba con una base desechable, verifica el respaldo y aplica únicamente cambios aprobados. En un incidente conserva evidencias y horas, limita accesos afectados, revisa auditoría y cambios de cuenta, concilia diario y PostgreSQL si corresponde, y registra la resolución. Comprueba periódicamente vencimientos, capacidad de disco, antigüedad de respaldos, restauración aislada, acceso a archivos privados y controles de continuidad.

## Requisitos pendientes para producción

- Actualización autorizada de Supabase y verificación de RLS, roles, permisos, privilegios, Data API y Realtime para el esquema efectivamente expuesto.
- Validación de TLS hacia PostgreSQL y HTTPS en frontend y Laravel. Verificación de dominios, cookies, sesiones, protección de secretos y correo institucional.
- Servidores institucionales, custodia independiente de claves, registro y testigo con dominios de restauración independientes, respaldos y retención institucionales.
- Ensayo de recuperación en infraestructura real, validación de accesos, evidencia de restauración y autorización formal. La demostración local tiene alcance sintético y costo adicional de $0 CLP.

Consulta [infraestructura institucional](infraestructura-institucional-d4-8.md), [requisitos de producción](requisitos-produccion-d4-5.md) y [ensayo del testigo](cierre-demostracion-d5-2.md).

## Controles E1

El punto asignado al Entregador se valida en Laravel para consultar inscripciones, confirmar, listar entregas y acceder a comprobantes y evidencias. Una cuenta histórica sin punto requiere una asignación explícita y auditada. Para comprobar el aislamiento, usa al menos dos puntos y valida accesos cruzados a través de rutas HTTP. Una firma electrónica simple documenta la recepción del apoderado registrado. Las evidencias permanecen en almacenamiento privado. Las tablas comerciales y las autorizaciones previas se conservan para trazabilidad histórica.

## Exportación municipal E3.6

Las descargas globales requieren Administrador activo y permisos de recurso. Los archivos temporales se mantienen fuera de la raíz pública y se sirven en la solicitud autenticada. Se conserva el texto con tipo explícito de Excel y se excluyen datos identificatorios y evidencias. El bloqueo local y el límite de frecuencia restringen generación simultánea por instancia. [Controles E3.6](reportes-excel-rendicion-e3-6.md)
