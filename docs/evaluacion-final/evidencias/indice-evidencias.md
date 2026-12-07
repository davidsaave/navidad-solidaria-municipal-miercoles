# Evidencias de sistema

| Caso | Resultado |
| --- | --- |
| Ejecución de DDL y DML sintético | 48 tablas, 88 claves foráneas, 63 CHECK y una inscripción vinculada |
| Rechazo de clave foránea inválida | SQLSTATE 23503 |
| Rechazo de año fuera de rango | SQLSTATE 23514 |
| Exportación definitiva de detalle | HTTP 200, 1,65 s y 13.500 filas |
| Rendición definitiva | HTTP 200, 3,36 s, 15 hojas y 13.500 filas en Beneficiarios |
| Conciliación independiente en el Excel | 701 físicas, siete reservadas y 694 disponibles. Diferencias física y de reserva en cero |
| Lectura sin fórmulas en las hojas de volumen | Cero nodos de fórmula en las 17 hojas XML analizadas de las dos exportaciones |
| Chrome DevTools | 24 vistas confirmadas por ruta, encabezado y respuesta. Dos rutas administrativas agotaron el tiempo de espera |
| Recuperación de Laravel y frontend | Reinicio aislado y respuesta HTTP 200 en E3.7.1 |

Las capturas corresponden a pantallas verificadas con datos sintéticos. La cobertura de una pantalla equivale al acceso a esa vista y deja pendientes las capturas de sus acciones internas.

## Verificaciones posteriores

| Caso | Resultado |
| --- | --- |
| PHPUnit del código incorporado | 156 pruebas y 2.197 aserciones con estadísticas actualizadas en el fixture |
| Comparación Apache de cuatro y seis hilos | p95 mediano de 2.382 y 2.160 ms respectivamente a 50 sesiones |
| Resistencia moderada | 20 min 35 s, diez sesiones, 2.940 respuestas esperadas y detención por memoria |
| Scripts de demostración | Inicio, detención, reinicio, puertos, estados, duplicados e inicio parcial comprobados sobre copias |
| Verificación estática | Pint, Oxlint, TypeScript y build completados |
