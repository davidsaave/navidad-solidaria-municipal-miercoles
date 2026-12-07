# Casos representativos de prueba

| Caso | Entrada | Resultado esperado | Resultado observado | Evidencia |
| --- | --- | --- | --- | --- |
| C1 · Esquema y muestra | Base vacía y `Base_de_datos.sql` | 48 tablas, 88 FK y una inscripción enlazada | PostgreSQL informó las cantidades esperadas | [Ejecución SQL](evidencias/sql-ejecucion.png) |
| C2 · Integridad referencial | Punto con sector inexistente | Rechazo por FK | SQLSTATE 23503 | [Ejecución SQL](evidencias/sql-ejecucion.png) |
| C3 · Validación de dominio | Campaña con año 1999 | Rechazo por CHECK | SQLSTATE 23514 | [Ejecución SQL](evidencias/sql-ejecucion.png) |
| C4 · Excel de detalle | Campaña sintética con 13.500 inscripciones | HTTP 200, 13.500 filas y ninguna fórmula | HTTP 200, 13.500 filas y cero fórmulas en las hojas verificadas | [Medición y verificación](evidencias/exportaciones-verificadas.png) |
| C5 · Rendición y conciliación | La misma campaña y su inventario | 15 hojas, 13.500 filas en Beneficiarios y diferencias cero | HTTP 200, 15 hojas, 13.500 filas, 701 físicas, siete reservadas y 694 disponibles | [Medición y verificación](evidencias/exportaciones-verificadas.png) |
| C6 · Resistencia del API | Diez sesiones, consultas de tres perfiles y umbral de 2 GiB | 30 min con respuestas esperadas y detención si falta memoria | 20 min 35 s, 2.940 respuestas esperadas y detención al bajar del umbral | [Carga observada](evidencias/rendimiento-e371.png) |

En E3.8.1 se preservaron los casos C1 a C6 y sus capturas históricas. La verificación actual del ZIP de código añadió una compilación, el listado de rutas y una suite unitaria de nueve pruebas con 30 aserciones. El resultado unitario corresponde a un ensayo separado y no representa una repetición de los seis casos ni de la suite PostgreSQL.
