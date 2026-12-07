# Estabilidad de la selección de rendición con estadísticas frías

En la regresión previa se canceló una consulta de selección de identificadores que llevaba al menos 238 s activa en PostgreSQL. No se observó espera de bloqueo en el muestreo. El caso generaba 13.500 inscripciones dentro de una transacción sobre una base recién restaurada.

En E3.8 se obtuvo EXPLAIN sin ejecutar la consulta lenta antes y después de actualizar las estadísticas del fixture. El plan de Beneficiarios pasó de estimar 6 filas a 13.500. El de Pendientes pasó de 2 a 3.375 filas estimadas. En Beneficiarios, el plan pasó de 13 a 9 nodos Nested Loop e incorporó dos Merge Join. Son estimaciones y formas del plan, no mediciones de la duración de cada nodo.

La intervención se limitó a ANALYZE en las tablas implicadas después de la carga masiva, en una copia desechable del fixture. No se cambiaron los criterios, las aserciones ni el límite de 90 segundos de la rendición. Con el código real se aprobaron 156 pruebas y 2.197 aserciones en 79,124 s. La rendición de volumen tardó 1.704 ms en ese escenario. El resultado permite usar el análisis de estadísticas como preparación explícita tras cargas masivas. La ejecución sobre un esquema sin estadísticas puede seguir seleccionando un plan inadecuado.

Se adjuntan cuatro planes JSON anonimizados por el propio formato de parámetros del SQL. La operación ANALYZE en la demostración persistente se reserva para una ventana autorizada, después de revisar el plan y el impacto.