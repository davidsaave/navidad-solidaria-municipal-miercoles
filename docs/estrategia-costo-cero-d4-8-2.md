# D4.8.2 — Estrategia de costo cero

**Fecha** · 25 de noviembre de 2026  
**Estado** · Evaluación documental cerrada. El siguiente ensayo local requiere autorización.

## Alcance y presupuesto

El presupuesto permanente de desarrollo y pruebas es **$0 CLP**. El ensayo real en AWS queda suspendido y la recomendación de D4.8.1 se conserva como referencia para una futura decisión municipal. El proyecto conserva Laravel, React, TypeScript y Bootstrap. Supabase permanece previsto en su plan Free. PostgreSQL local desechable sirve para las pruebas de base de datos y para las demostraciones sin acceso remoto. [Reglas permanentes](../AGENTS.md) · [Evaluación institucional anterior](evaluacion-almacenamiento-inmutable-d4-8-1.md)

El uso futuro de cualquier servicio gratuito exige autorización de acceso cuando corresponda, verificación de sus condiciones sin facturación activada y comprobación de su consumo frente a los límites vigentes. Si el uso o su costo no se pueden verificar, las pruebas permanecen en local. Conservar margen para almacenamiento, egreso, solicitudes y cualquier otra cuota aplicable. Detener las pruebas antes de alcanzar un límite. Una operación con posible cobro exige autorización expresa previa y queda sujeta a la política permanente de AGENTS.md.

## Alternativas gratuitas evaluadas

| Alternativa | Uso apropiado | Limitación |
| --- | --- | --- |
| **Diario local autenticado de D4.7.4 y testigo local separado** | Reusar los servicios actuales y un segundo directorio o volumen existente, excluido de respaldos y restauraciones PostgreSQL. Permite ensayar unicidad, persistencia y conciliación con los componentes reales. | Separar rutas o discos reduce el acoplamiento de las restauraciones del ensayo. Una autoridad común del host puede reemplazar ambos estados. |
| **Segundo clúster PostgreSQL local** | Si se necesita comparar otro mecanismo, probar una inserción única durable y roles distintos con las utilidades ya instaladas. Ambos destinos deben ser desechables y tener identidad verificada. | Dos clústeres locales pueden compartir administración y respaldos. Requiere un testigo externo para detectar retrocesos y un adaptador nuevo si se selecciona para el producto. |
| **Emulador local de reserva y ancla** | Reusar los prototipos sin SDK cloud para ensayar concurrencia, respuestas ambiguas, marcadores de borrado y validación de firma, versión y huella. | Prueba el comportamiento modelado. La retención WORM, la protección de permisos efectivos y la durabilidad de un proveedor requieren evidencia institucional. |
| **Supabase Free** | Mantenerlo como destino previsto y considerar una demostración remota futura solo con autorización y margen de cuota verificado. | La base de aplicación no debe alojar su propio testigo de consumo. Su restauración podría retroceder el estado de aplicación y los consumos a la vez. No se verificaron cuotas ni uso de una cuenta en esta etapa. |

## Arquitectura local recomendada

Reusar el diario existente de D4.7.4 para el registro y utilizar un testigo local separado para validar el diseño del ancla. Los ensayos pueden utilizar PHP Sodium y las herramientas que ya están instaladas. Los nuevos arneses quedarían en directorios temporales, con claves efímeras y datos sintéticos. Deshabilitar cualquier dependencia remota durante las pruebas y verificar el host, puerto, base, rol e identificador del clúster antes de restaurar. Conservar `backend/.env` intacto. [Diario y conciliación de D4.7.4](correcciones-seguridad-d4-7-4.md)

- **Registro** · Mantener un estado independiente del respaldo PostgreSQL, con una reserva durable por UUID e instalación. Verificar operación e integridad del expediente. Los duplicados quedan rechazados antes de escribir, incluso después de restaurar una copia anterior al consumo.
- **Ancla** · Simular un testigo con época, versión monotónica y huella de la política firmada. Los respaldos que se retrocedan para el ensayo quedan fuera del directorio del testigo. Comprobar que se acepta solo la posición vigente y que un testigo ausente, una huella divergente o una versión anterior impiden la recuperación. Este control todavía requiere integración autorizada para aplicarse en el sistema.
- **Custodia** · Separar las claves efímeras de firma de expedientes y de publicación de la política. Mantener las privadas fuera del repositorio, los respaldos y el directorio del ejecutor. Probar solapamiento, retiro de claves y revocación de expedientes por UUID.
- **Conciliación** · Conservar el consumo antes del commit PostgreSQL. Si el proceso se interrumpe, consultar ambos registros en modo de solo lectura y clasificar el resultado como confirmado, reservado sin confirmación o inconsistente. Mantener bloqueado el UUID original ante fallo o incertidumbre. Emitir otro solo después de una nueva revisión y autorización.
- **Recuperación y retroceso** · Probar pérdida de continuidad, expediente firmado, invalidación de sesiones y nuevo ingreso. Restaurar copias anteriores y posteriores, primero con diario y testigo intactos y luego simulando la pérdida conjunta. Si no se puede acreditar la última posición, suspender la recuperación, preservar evidencias y revisar la época de confianza antes de autorizar otra.

D4.7.4 ya aportó evidencia de restauraciones reales en PostgreSQL desechable con el diario intacto. D4.8 y D4.8.1 aportaron simulaciones del ancla, rotación y revocación. D4.8.2 reutiliza esa evidencia para elegir el próximo ensayo. Queda pendiente verificar la integración del testigo y las garantías que sobreviven a un fallo del host o a un retroceso de todos los estados locales. [Diseño D4.8](infraestructura-institucional-d4-8.md) · [Simulaciones D4.8.1](evaluacion-almacenamiento-inmutable-d4-8-1.md)

## Demostración y producción institucional

La **demostración funcional** usa datos sintéticos y puede mostrar los módulos, las reglas de acceso y el ciclo administrativo en local. Debe identificar los controles simulados y dejar operativo el rechazo seguro ante pérdida o divergencia del registro o del ancla. Ni la demostración ni el uso de Supabase Free constituyen una autorización de producción.

La **producción institucional** requiere que la municipalidad proporcione y acredite custodia independiente de claves, un registro de consumo con reserva exclusiva durable, un testigo monotónico fuera del dominio de restauración de la aplicación y un ejecutor restringido con auditoría separada. También debe proporcionar copias recuperables, probar pérdida conjunta y aprobar la seguridad de PostgreSQL, TLS, HTTPS, sesiones y evidencias privadas. Los controles existentes se mantienen como condiciones de salida. Las prestaciones ausentes se registran como pendientes de provisión municipal y quedan fuera del gasto personal. [Requisitos de producción D4.5](requisitos-produccion-d4-5.md)

## Plan actualizado para finalizar

1. Autorizar un ensayo local de costo cero y acordar sus evidencias. Reusar el diario y los prototipos actuales con PostgreSQL desechable y verificar consumo único, conciliación, recuperación, rotación y retrocesos.
2. Con autorización explícita aparte, implementar la integración del testigo cuando haya evidencia suficiente del diseño. Repetir restauraciones y carreras, y ejecutar la regresión de autenticación, permisos, sesiones, activación e interfaz con recursos existentes.
3. Preparar la demostración local con datos sintéticos y una guía reproducible. Mantener Supabase Free como destino previsto. Usarlo solo en un ensayo remoto posteriormente autorizado y con límites verificados. Si eso no es viable, completar la demostración en local.
4. Entregar al propietario el estado funcional, las pruebas y los requisitos aún pendientes de producción. La municipalidad determina cómo proveerlos y autoriza una etapa institucional por separado.

**Costo adicional generado durante D4.8.2: $0 CLP.** Esta etapa consistió en revisar y actualizar documentación. Se reutilizaron herramientas locales existentes. No se ejecutaron pruebas nuevas, se consultaron cuentas ni se provisionaron recursos. No se modificaron código funcional, migraciones, bases de datos o `backend/.env`.
