# Estabilidad de la selección de rendición con estadísticas frías

En la regresión previa se canceló una consulta de selección de identificadores que llevaba al menos 238 s activa en PostgreSQL. No se observó espera de bloqueo en el muestreo. El caso generaba 13.500 inscripciones dentro de una transacción sobre una base recién restaurada.

En E3.8 se obtuvo EXPLAIN sin ejecutar la consulta lenta antes y después de actualizar las estadísticas del fixture. El plan de Beneficiarios pasó de estimar 6 filas a 13.500. El de Pendientes pasó de 2 a 3.375 filas estimadas. En Beneficiarios, el plan pasó de 13 a 9 nodos Nested Loop e incorporó dos Merge Join. Son estimaciones y formas del plan, no mediciones de la duración de cada nodo.

La intervención se limitó a ANALYZE en las tablas implicadas después de la carga masiva, en una copia desechable del fixture. No se cambiaron los criterios, las aserciones ni el límite de 90 segundos de la rendición. Con el código real se aprobaron 156 pruebas y 2.197 aserciones en 79,124 s. La rendición de volumen tardó 1.704 ms en ese escenario. El resultado permite usar el análisis de estadísticas como preparación explícita tras cargas masivas. La ejecución sobre un esquema sin estadísticas puede seguir seleccionando un plan inadecuado.

Se adjuntan cuatro planes JSON anonimizados por el propio formato de parámetros del SQL. La operación ANALYZE en la demostración persistente se reserva para una ventana autorizada, después de revisar el plan y el impacto.

## Cotejo de esta revisión

Los cuatro JSON adjuntos se inspeccionaron localmente y sus estimaciones raíz coinciden con los valores indicados. El puerto 55471 de la instancia histórica desechable no respondió a `pg_isready` en esta revisión. Se conserva el resultado del ensayo anterior y queda pendiente repetir la comparación con una instancia desechable autorizada. Para replicar, registrar el plan sin ejecución de la consulta con estadísticas frías, aplicar `ANALYZE` a las tablas usadas después de cargar el conjunto sintético y volver a obtener el plan. Ejecutar la suite y la exportación con un límite de consulta acotado en la sesión de prueba. Comparar filas, conciliación y duración.

## Procedimiento de repetición sobre una instancia desechable

1. Confirmar por separado la identidad efectiva del servidor y de Laravel, la base sintética y el esquema. Preparar el fixture de 13.500 inscripciones y evitar cualquier conexión a la demostración persistente.
2. Obtener en la misma sesión el plan de las consultas de selección de Beneficiarios y Pendientes con EXPLAIN (FORMAT JSON), sin ejecutar el plan frío. Mantener idénticos los parámetros, los filtros y los datos en las dos mediciones.
3. Después de la carga o restauración, ejecutar ANALYZE sobre las relaciones involucradas. Los cuatro planes revisados nombran campaign_effective_awards, campaign_registrations, campaigns, children, deliveries, delivery_items, delivery_points, inventory_balances, municipal_registration_matches, organizations, sectors, toy_assignments y toys. En el ensayo con el fixture transaccional, actualizar las estadísticas en la sesión que conserva acceso a sus datos.
4. Repetir EXPLAIN y comparar Plan Rows, tipos de nodo y claves del plan. Ejecutar la exportación con el límite existente de 90 s y un límite de sentencia acotado en la sesión de prueba. Comprobar las filas, hojas y totales de conciliación.
5. Registrar duración, errores y memoria disponible. Registrar como inconclusa cualquier resistencia interrumpida por el umbral de seguridad.

El cotejo E3.8.1 confirmó que los cuatro planes hacen referencia al mismo conjunto de 13 tablas. En ambas selecciones los Nested Loop pasaron de 13 a 9. El registro histórico documenta la cancelación a los 238 s y un HTTP 500 en esa corrida. E3.8.1 verificó la consistencia documental del procedimiento y los planes. La nueva ejecución SQL queda pendiente de una instancia desechable disponible.

## Repetición E3.8.2

En el clúster nuevo se aplicó un límite de sentencia de 45 s. El caso de rendición con estadísticas frías volvió a alcanzar el límite. Con ANALYZE después de la carga dentro de la transacción de prueba, la suite aprobó 156 pruebas y 2.197 aserciones y la rendición de 15 hojas se generó en 2.216,6 ms. Las estimaciones de los cuatro planes adjuntos corresponden a E3.8 y se conservaron como contexto histórico.

## Repetición E3.8.3

Con Laravel 13.44.1, la corrida fría volvió a alcanzar el límite de sentencia de 45 s. Al aplicar ANALYZE dentro del fixture sintético, la suite aprobó 156 pruebas y 2.197 aserciones. La rendición de 15 hojas tardó 2259.8 ms. La preparación estadística solo se aplicó al entorno desechable y quedó fuera del código fuente entregado.
