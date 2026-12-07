# Regresión y validación de Laravel 13.44.1

Se reutilizó el clúster desechable inicializado en E3.8.2. El identificador del clúster, host, puerto, base, rol y conexión efectiva de Laravel se cotejaron antes de las pruebas. Se conservaron los perfiles locales de concurrencia y navegador. Las migraciones existentes permanecieron intactas.

Con estadísticas frías se ejecutaron 156 pruebas y 2.195 aserciones. Falló la generación de rendición de volumen al alcanzar el límite de sentencia de 45 s, SQLSTATE 57014. En la segunda corrida se agregó ANALYZE exclusivamente en el fixture aislado, después de la carga sintética y dentro de su transacción. Se analizaron las 13 relaciones identificadas en los planes. Se conservaron las aserciones, el límite de sentencia y el código del repositorio. Resultado: 156 pruebas y 2.197 aserciones aprobadas. La rendición tardó 2259.8 ms en la corrida local.

El detalle y la hoja Beneficiarios contienen 13.500 filas de datos. La rendición tiene 15 hojas. La verificación independiente de los XLSX confirmó ausencia de fórmulas y diferencias física y reservada en cero. El umbral de 2 GiB se mantuvo. La resistencia de 30 minutos sigue pendiente.

Pint, Oxlint, TypeScript y el build terminaron con código 0. El catálogo de rutas de Laravel contiene 94 entradas API. La suite incluyó seguridad y concurrencia.

Chrome verificó los flujos principales de Administrador, Encargado y Entregador. El recorrido de entrega confirmó firma y fotografía sintética, rechazo HTTP 422 de un segundo envío y conciliación posterior en una unidad física y cero reservadas. El lector QR decodificó una constancia real del sistema mediante vídeo simulado. Los resultados de los recorridos adicionales se distinguen en el inventario, el informe y el resumen de Chrome. La prueba no utilizó una cámara física.

Los avisos de Composer y npm se consultaron de nuevo. Ambos informaron cero avisos al momento de la revisión.
