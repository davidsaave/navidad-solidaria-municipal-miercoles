# E6 — Almacenamiento privado de evidencias

Proyecto académico TIHI43 **navidad solidaria**, referencia `tsomaylcaqawyoyvpnuh`, plan **Free**, presupuesto adicional **$0 CLP**. Consulta documental y comprobaciones locales del 6 de diciembre de 2026.

## Estado del proyecto y del bucket

El conector confirmó la referencia, el nombre y el plan Free. El catálogo de Storage mostró **0 buckets, 0 objetos** y 0 políticas de objetos o buckets al inicio. Free incluye 1 GB de archivos, 5 GB de transferencia ordinaria y 5 GB de transferencia cacheada. La demostración usa dos imágenes sintéticas pequeñas y descargas privadas. [Plan de Supabase](https://supabase.com/pricing) · [Changelog de Supabase](https://supabase.com/changelog.md)

Configuración prevista para `evidencias-entregas`: bucket privado, límite de 5.242.880 bytes por objeto (5 MiB), MIME `image/jpeg`, `image/png` y `image/webp`. La firma conserva en Laravel sus requisitos más estrictos de PNG o JPEG, dimensiones y trazo visible. Las fotografías conservan la validación de contenido y dimensiones. Los objetos se administran a través de la API de Storage, incluida la creación del bucket. [Buckets privados](https://supabase.com/docs/guides/storage/buckets/fundamentals) · [Límites de archivo](https://supabase.com/docs/guides/storage/uploads/file-limits) · [Catálogo de Storage](https://supabase.com/docs/guides/storage/schema/design)

**Estado remoto:** la creación del bucket y las pruebas de persistencia reales quedan pendientes de una credencial de Storage de servidor del proyecto autorizado. El conector disponible puede consultar el catálogo y no administra el bucket. Todavía hay **0 archivos almacenados** por E6. La credencial debe quedar en un archivo local protegido fuera de Git y nunca en React.

## Credencial de E6.1

Laravel usa una **Secret key** de Supabase con prefijo `sb_secret_` como `SUPABASE_STORAGE_KEY`. La integración también admite el JWT heredado `service_role`. Una clave publicable por sí sola carece de los permisos para crear el bucket. Se comprobaron las entradas del almacén DPAPI de E5.3, los nombres de credenciales en Windows Credential Manager y las variables locales. No se encontró una credencial de Storage disponible.

En el panel del proyecto `tsomaylcaqawyoyvpnuh`, abrir **Settings → API Keys → Secret keys** y copiar una clave de servidor del proyecto. Si se crea una clave para la demo, identificarla como `e6-storage-academico`. Ejecutar `Guardar-Storage-E6.ps1` desde PowerShell con el mismo usuario de Windows y pegar la clave en el indicador oculto. El guion se encuentra en `backend/storage/app/private/e53-8b03b18fc03e4163b393e1e73b412935` y guarda `supabase-storage-e6.dpapi` en esa misma carpeta protegida y excluida de Git. La sintaxis y el cifrado y descifrado DPAPI se verificaron en memoria con un valor desechable. La clave del proyecto se descifrará solo en memoria y se pasará al proceso de Laravel. [Claves de Supabase](https://supabase.com/docs/guides/getting-started/api-keys)
## Integración y consistencia

Laravel usa el cliente HTTP que ya está instalado para escribir en Storage con `x-upsert=false` y transmitir descargas autenticadas. Conserva las comprobaciones por rol y punto de entrega, así como la auditoría. El cliente HTTP restringe el host a HTTPS de Supabase, evita redirecciones y limita los tiempos de espera. Los endpoints de entrega, las respuestas y la interfaz React conservan su contrato. Se mantienen las columnas de referencia. El prefijo `supabase/` identifica referencias nuevas en Storage y las referencias locales anteriores continúan consultándose en el disco privado local.

Las fotos y firmas nuevas tienen claves únicas por intento. Una carga fallida devuelve un error antes de comprometer la evidencia. Si la foto falla después de preparar la entrega dentro de la transacción, PostgreSQL revierte la entrega, el movimiento y los descuentos. La compensación elimina únicamente objetos sin referencia confirmada en entregas o evidencias; si la base o el proveedor no permiten confirmar la operación, se conserva el objeto para revisión. Una respuesta perdida del proveedor puede dejar un objeto huérfano sin referencia, lo que evita comprometer un comprobante inválido.

Los comprobantes se reconstruyen desde PostgreSQL y obtienen las imágenes por Laravel. Las constancias QR se imprimen desde el navegador. Las exportaciones requieren disco temporal escribible para cada solicitud. El diario del alta firmada permanece en el entorno local protegido que ejecutó el alta E5.3. El servicio web usa las aprobaciones y los registros ya guardados en PostgreSQL para autenticar las cuentas. No se requieren cambios al esquema PostgreSQL ni al proceso de autenticación para servir evidencias.

## Data API

La lectura del catálogo no pudo confirmar el interruptor global de PostgREST. Una solicitud sin clave devolvió HTTP 401 en /rest/v1/ y HTTP 400 en /storage/v1/bucket. Estas respuestas confirman que los endpoints respondieron sin permitir acceso y no identifican el estado del interruptor. `/rest/v1/` y `/storage/v1/` son servicios distintos. Laravel usa PostgreSQL directo y la API de Storage, de modo que la aplicación no requiere acceso a tablas por Data API. Para completar la comprobación manual, abrir el proyecto **navidad solidaria** en el panel de Supabase, comprobar la referencia `tsomaylcaqawyoyvpnuh`, entrar en **Integrations → Data API → Overview**, inspeccionar **Enable Data API** y apagar ese interruptor si está activo y se confirma que nadie depende de PostgREST. Volver a comprobar una lectura autenticada de Storage con Laravel. [Desactivar Data API](https://supabase.com/docs/guides/api/securing-your-api#disable-the-data-api)

## Verificaciones ejecutadas

- La primera corrida contra la base desechable usada anteriormente encontró registros sintéticos históricos que cambiaban el conteo inicial de inventario. Se mantuvieron esos registros. La regresión final en el clúster desechable identificado y la base `e1_disposable`, con cero campañas y saldos iniciales, aprobó **21 pruebas y 410 aserciones**.
- La regresión cubrió carga de dos imágenes, descarga sin copia local con Storage simulado, comprobante, rechazo por rol, duplicados y reversión de entrega e inventario al fallar la carga de la foto. El clúster terminó detenido.
- **Pint, Oxlint, TypeScript y build** aprobaron. Vite informó un fragmento principal de 505,40 kB minificado. **Composer audit y npm audit** terminaron con código 0 y cero avisos.
- Quedan pendientes la entrega ficticia en Supabase, la descarga posterior al reinicio real de Laravel y el consumo del bucket. Estas comprobaciones se harán sobre una reserva autorizada de E5.3 al disponer del acceso a Storage.

## Render y E7

Usar `DELIVERY_EVIDENCE_DRIVER=supabase`, `SUPABASE_STORAGE_URL` con el origen HTTPS del proyecto y `SUPABASE_STORAGE_KEY` como secreto del servicio. Si ya existe una credencial de alcance limitado con sus políticas de Storage, usar la clave publicable como cabecera de ingreso y el JWT de ese rol como `SUPABASE_STORAGE_TOKEN`, ambos solo en el backend. Una clave secreta de proyecto concede acceso amplio a Storage. Mantenerla exclusivamente en Laravel y reservarla para esta demo sintética si la credencial limitada no está disponible. El bucket queda fijado en el backend. En desarrollo y pruebas, `DELIVERY_EVIDENCE_DRIVER=local`.

Conservar los parámetros PostgreSQL de E5.3, el rol dedicado, `DB_SSLMODE=verify-full`, `PGSSLROOTCERT`, las claves Laravel/HMAC del entorno académico y cookies seguras en un único origen HTTPS. E7 requiere autorización para preparar y publicar el repositorio privado, y una revisión de los archivos incluidos para excluir credenciales, bases locales, respaldos, evidencias de laboratorio y configuraciones privadas. El bloqueo de credencial de E6 y la prueba de persistencia deben resolverse antes de publicar la demostración en Render.

### Archivos de esta etapa

- `backend/app/Services/DeliveryEvidenceStorage.php` implementa lectura, escritura y compensación.
- `backend/app/Services/DeliveryEvidenceService.php`, `backend/app/Services/DeliveryService.php` y `backend/app/Http/Controllers/Api/DeliveryEvidenceController.php` usan la integración privada.
- `backend/config/filesystems.php` y `deploy/produccion.env.example` definen la configuración sin secretos.
- `backend/tests/Feature/DeliveryWorkflowIntegrationTest.php` incluye la regresión de lectura remota simulada y reversión.
- `docs/almacenamiento-privado-e6.md` registra alcance, estado y verificaciones.

El archivo `backend/.env` se conservó. E7 queda a la espera de autorización.
