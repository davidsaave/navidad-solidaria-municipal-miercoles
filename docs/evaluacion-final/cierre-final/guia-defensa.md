# Guía de defensa — Navidad Solidaria Municipal

Documento de apoyo para el equipo. No forma parte del ZIP de entrega.

## 1. Mensaje central (1 minuto)

El sistema administra una campaña municipal de juguetes para niños de 1 a 10 años, desde la inscripción hasta la entrega con firma. React consume una API REST en Laravel; los datos viven en PostgreSQL (Supabase) y solo el backend se conecta a la base. Cada acción se autoriza por rol y queda auditada.

## 2. Arquitectura en una frase por capa

| Capa | Qué decir |
| --- | --- |
| React 19 + Bootstrap | Interfaz por rol, sin credenciales; usa cookies de sesión de Sanctum en un solo origen. |
| Laravel 13 | Validación con Form Requests, permisos con Spatie, transacciones en operaciones que tocan varias tablas. |
| PostgreSQL (Supabase) | 48 tablas, 88 claves foráneas y restricciones CHECK; TLS `verify-full` con la CA del proveedor. |
| Storage privado | Firmas y fotografías se descargan solo a través de Laravel, nunca con URL pública. |

## 3. Demostración sugerida (8 minutos)

1. **Administrador:** Inicio con los seis indicadores → Campañas → Territorios y puntos → Inscripciones → Validación municipal → Abastecimiento → Asignaciones.
2. **Usuarios:** crear un Encargado con organización; mostrar que puede iniciar sesión de inmediato.
3. **Encargado:** nueva postulación con datos sintéticos, código y constancia.
4. **Entregador:** buscar el código o leer el QR, seleccionar al receptor, firmar y confirmar.
5. **Reportes:** pestañas Estadísticas, Planificación, Rendición y Exportación a Excel.
6. **Control de acceso:** desactivar al Entregador y mostrar el rechazo del inicio de sesión; reactivarlo.

## 4. Preguntas probables y respuestas

**¿Por qué el sistema era lento y qué hicieron?**
Se midió antes de cambiar. La base está en Virginia (us-east-1) y cada viaje de red cuesta unos 140 ms. El controlador PDO hacía tres viajes por consulta por las sentencias preparadas, cada solicitud abría una conexión TLS nueva y las sesiones y la caché estaban en la base remota (el inicio de sesión ejecutaba 34 consultas). Se desactivó la preparación en el servidor, se habilitó la conexión persistente y se movieron sesiones y caché a archivos. Resultado: Inscripciones pasó de 25,1 s a 5,7 s y el inicio de sesión de 15,5 s a 2,9 s, con la misma base. En producción se recomienda Render en Virginia.

**¿Desactivaron alguna seguridad para ganar velocidad?**
No. TLS, CSRF, autenticación, permisos y RLS siguen activos. La caché de catálogos del navegador se invalida tras cualquier cambio y no guarda permisos.

**¿Cómo se crean y controlan las cuentas?**
Solo el Administrador crea cuentas con uno de tres roles. La cuenta queda habilitada al guardar. El Encargado puede quedar asociado a una organización y el Entregador a un punto. El Administrador desactiva o reactiva cuentas, no puede cambiar el estado de la suya y no se puede dejar al sistema sin un Administrador activo. Desactivar invalida las sesiones abiertas.

**¿Cómo protegen los datos de menores?**
Las respuestas JSON exponen solo los campos necesarios, los RUT se comparan con HMAC, las evidencias son privadas y los datos de demostración son sintéticos.

**¿Qué pasa si dos entregadores entregan el mismo regalo a la vez?**
La entrega y el descuento de inventario se hacen en una transacción con bloqueo; las pruebas de concurrencia en PostgreSQL verifican que solo una entrega se confirma.

**¿Cómo probaron el sistema?**
162 pruebas automatizadas con 2.275 aserciones en una base PostgreSQL desechable, incluidas pruebas de concurrencia, y un recorrido automatizado en Chrome con 60 comprobaciones en escritorio y móvil.

## 5. Límites que conviene reconocer

- La resistencia de 30 minutos y la meta de latencia con 50 sesiones quedaron pendientes.
- La entrega real en Supabase Storage no se repitió sin autorización.
- El plan gratuito de Render suspende el servicio inactivo; la primera carga puede tardar.
