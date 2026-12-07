# E3.7.1 · Diagnóstico de rendimiento y verificaciones pendientes

**Estado · E3.7 parcialmente aprobada.** Se conserva la referencia de 53 requisitos funcionales verificados y 532 criterios de auditoría. La revisión inicial fue documental. Los resultados de E3.7 permanecen en el informe histórico.

## Infraestructura identificada

El guion histórico lanzó directamente cuatro instancias del servidor embebido de PHP con `php -S` y el enrutador `public/index.php`, en loopback y con puertos 8040 a 8043. Cada instancia atendía una solicitud a la vez. La capacidad nominal era de cuatro solicitudes simultáneas si se distribuían entre los cuatro puertos. Node generó la carga, con sesiones independientes y medición hasta consumir el cuerpo HTTP. El guion fijó APP_DEBUG=false, sesiones y caché en archivos en la fase HTTP y logs de canal single. PostgreSQL 17 usó un clúster desechable en loopback. Se observaron de cero a cuatro conexiones Laravel en 36 muestras, sin esperas de bloqueo capturadas. Las muestras no descartan bloqueos breves.

La auditoría histórica registra Windows, PHP 8.4.27, Ryzen 5 3600 de 12 procesadores lógicos, 17.129.652.224 bytes de RAM, CPU media máxima por escalón de 73,4 % y mínimo de memoria libre observado de 4,44 GB. La CLI disponible durante esta revisión es PHP 8.4.27 ZTS x64 y su lista de módulos incluye PDO PostgreSQL, sin OPcache ni Xdebug cargados. Esto describe la CLI actual. Falta evidencia del estado histórico de esas extensiones, configuración efectiva de PostgreSQL, utilización de disco y desglose de tiempos. Se encontró Apache 2.4.65 en WampServer, pendiente de validar con configuración autónoma, puerto exclusivo y escucha limitada a loopback.

## Línea base histórica

| Sesiones | P95 lectura | Contexto |
| ---: | ---: | --- |
| 1 | 1.412 ms | Primera corrida |
| 10 | 2.325 ms | Primera corrida |
| 25 | 7.998 ms | Primera corrida |
| 50 | 11.813 ms | Corrida posterior |

La planificación registró 1.049 ms en PostgreSQL para el plan histórico. Los cuatro servidores embebidos limitan la concurrencia, pero falta medir cuánto corresponde a espera HTTP, Laravel, consultas y transferencia. La interrupción por límite de 90 s ocurrió en una repetición de regresión que coincidió con carga. Se requiere una reproducción controlada para determinar su causa y verificar la limpieza de temporales.

## Punto de partida documentado

El guion histórico prepara la base mediante artisan migrate. Para continuar se requiere un respaldo sintético compatible preparado para restauración local, o autorización expresa para aplicar las 35 migraciones existentes en un clúster nuevo desechable. Se localizaron dos respaldos temporales de E3.7 fuera del repositorio. El guion generó claves de cifrado y HMAC para cada ensayo y no se verificó su disponibilidad para reutilizar las filas cifradas. Una opción es restaurar solo el esquema del respaldo en un clúster nuevo y regenerar los datos con claves nuevas, previa autorización expresa para crear las tablas de prueba. Quedan pendientes la comparación de servidores, el perfilado por ruta y la optimización guiada por mediciones, las series de carga y resistencia, las interrupciones y reintentos, el ensayo de scripts de demostración, la conciliación y la regresión completa. El saldo histórico fue de 701 unidades físicas, siete reservadas y 694 disponibles. Queda pendiente verificar el saldo final de E3.7.1 tras sus operaciones sintéticas.

## Preparación física

En una sesión autorizada y con datos sintéticos, imprimir la constancia y escanear su QR en papel con la cámara de un teléfono real en un entorno local seguro. Confirmar la lectura y la liberación de la cámara al salir del flujo. Firmar en una pantalla táctil física, verificar el trazo y generar la constancia. Imprimirla y comprobar legibilidad, márgenes y ausencia de recortes. Para el reinicio físico, registrar el estado y los datos del entorno desechable, reiniciar el equipo en una ventana autorizada y verificar recuperación del servicio y conservación de las operaciones confirmadas.

## Verificaciones de la revisión inicial

Este informe registra la revisión de AGENTS.md, la matriz, la auditoría histórica y el guion de carga. La matriz enlaza este diagnóstico. Se verificaron versiones y módulos de la CLI y la presencia de binarios locales. Esa revisión se limitó a comprobaciones documentales y de binarios.

## Restauración y regeneración autorizadas

El respaldo seleccionado fue `navidad-e37-load-85fe9c81-3cc8-4e3e-8f49-d4836e016c18/campaign.pgdump` en el directorio temporal de Windows. Mide 483.313 bytes y su huella SHA-256 es `BCDDEFC54431C2045310BAB3AD9217EB936FCC542BCE11E6CA7EDAF210F8D06C`. La tabla de contenidos identifica un archivo PostgreSQL 17.12 del 1 de diciembre de 2026. Se verificó que `pg_restore` pudiera leer el archivo completo y se inspeccionaron las definiciones y el cuerpo de las dos funciones del esquema.

La restauración se hizo en una transacción en un clúster PostgreSQL 17.12 nuevo, en `127.0.0.1:55471/e371_disposable`, con autenticación SCRAM y opciones `--schema-only --no-owner --no-privileges`. Se verificaron 48 tablas, 187 índices, 88 claves foráneas y dos funciones. Las tablas de beneficiarios y migraciones estaban vacías inmediatamente después de la restauración. La tabla de contenidos y el SQL inspeccionado incluyeron 93 restricciones no referenciales y dos disparadores. Los 35 nombres de la entrada de metadatos de migraciones coincidieron exactamente con los 35 archivos del proyecto. Se dejó vacío el registro de migraciones de la base de carga.

Se regeneraron los datos en una transacción, con un guion temporal derivado del fixture sintético local, nombres numerados y edades generadas entre uno y diez años para los registros masivos. Laravel verificó la configuración efectiva, el usuario, la base, el puerto y el directorio del clúster antes de escribir. Las claves se generaron para este ensayo y la configuración, las sesiones, los archivos de evidencia y la caché se aislaron en almacenamiento temporal. La regeneración incluyó un receptor sintético, una coincidencia abierta, registros con estado duplicado, un duplicado confirmado, reservas, una entrega vigente y una anulada. La campaña secundaria incluyó una inscripción adicional de un beneficiario de la campaña principal. Se regeneraron las identidades y credenciales de ensayo.

| Verificación independiente en PostgreSQL | Resultado |
| --- | ---: |
| Beneficiarios | 13.500 |
| Inscripciones de la campaña principal | 13.500 |
| Territorios / organizaciones / puntos | 7 / 21 / 7 |
| Campañas / usuarios | 2 / 53 |
| Entregas y anulaciones | 2 |
| Inventario físico / reservado / disponible | 701 / 7 / 694 |

Apache aislado validó su configuración y el arranque HTTP con PHP 8.4.27, GD y `pdo_pgsql`. Las cuatro instancias de `php -S` confirmaron la misma versión y extensiones. Los cinco procesos verificaron el destino PostgreSQL a través de Laravel.

El inventario de objetos coincide por nombre y tipo entre el archivo y el esquema extraído de la base restaurada. Incluye 63 restricciones `CHECK`, 48 claves primarias, 45 restricciones únicas, 88 claves foráneas, 36 secuencias, 94 índices explícitos, dos funciones y dos disparadores. PostgreSQL volvió a representar conversiones de tipo y paréntesis en 25 definiciones, por lo que el SQL extraído presenta diferencias textuales. En la base de carga se verificaron el descifrado y HMAC del receptor sintético y las huellas SHA-256 de firmas y fotografías. Laravel generó y resolvió el contenido del QR, rechazó una versión truncada y la biblioteca del frontend lo convirtió a PNG.

## Resultados de la primera comparación

Se realizaron tres oleadas por escalón y servidor, con el mismo conjunto sintético, rutas y sesiones. La configuración A usó cuatro instancias PHP y la B un Apache aislado con cuatro hilos. Ambos ejecutaron la versión de Laravel presente en Documents, que ya contenía la agregación con `GROUPING SETS`. Se reporta la mediana de los tres p95 por escalón.

| Sesiones | PHP p95 ms | Apache p95 ms | Lecturas por servidor |
| ---: | ---: | ---: | ---: |
| 1 | 627 | 608 | 3 |
| 10 | 1.801 | 1.957 | 30 |
| 25 | 3.734 | 3.568 | 75 |
| 50 | 6.702 | 6.722 | 150 |

Las 258 lecturas de cada servidor respondieron HTTP 200. Ambos cumplieron el objetivo de p95 de 2 s hasta 10 sesiones y lo superaron con 25 y 50. En planificación a 50 sesiones, la mediana por oleada en PHP fue de 672 a 734 ms dentro del proceso y de 3.951 a 4.368 ms hasta recibir cabeceras. En Apache fue de 645 a 741 ms dentro del proceso y de 3.236 a 3.936 ms hasta cabeceras. La diferencia incluye espera previa al procesamiento PHP y transporte. La transferencia del cuerpo tuvo medianas menores de 5 ms en esas oleadas.

La reproducción aislada de la consulta de planificación midió 745,228 ms en el plan anterior y 178,881 ms con la agregación actual. Las dos versiones devolvieron la misma instantánea, salvo la hora de generación, para cuatro combinaciones de filtros y tres repeticiones. El subplan de agregación pasó de 611,878 a 45,316 ms. El reemplazo de la expansión de cada fila en siete agrupaciones por `GROUPING SETS` redujo el costo de esa parte. El procesamiento de la cohorte y la espera HTTP siguieron contribuyendo a la latencia.

La exportación de detalle tardó 4.154 ms y la rendición 10.126 ms, cada una con 24 lecturas simultáneas que respondieron HTTP 200. Se contaron 13.500 filas de datos y 15 hojas de rendición en los archivos ZIP de Excel. Dos rendiciones simultáneas produjeron HTTP 200 y 422 según el control de exportación en curso. Durante la regresión aislada se observó por separado una consulta de la hoja de beneficiarios activa durante al menos 115 s, sin espera de bloqueo registrada. Esa corrida terminó con HTTP 422 en la prueba de volumen. La aplicación tiene un límite de generación del libro, además del control de exportaciones simultáneas.

Se detuvo y levantó Laravel mientras el frontend seguía respondiendo. La sesión autenticada volvió a consultar HTTP 200 tras el reinicio. Se detuvo el frontend, se comprobó que la API seguía respondiendo y se levantó de nuevo el frontend con HTTP 200. Tras ocho decisiones de validación exitosas se volvieron a observar 701 unidades físicas, siete reservadas y 694 disponibles, con cero saldos inválidos. La primera resistencia se detuvo a los 1,79 s, tras 10 lecturas correctas. Había 1.221.189.632 bytes de memoria libre frente a un mínimo de 2 GiB en el guion.

## Corrección temporal y regresión

La consulta lenta de la rendición se identificó por la proyección de la hoja de beneficiarios. La implementación consultaba la cohorte de planificación dentro de cada página de 500 registros. La variante experimental calculó una vez por hoja los identificadores ordenados de la cohorte, leyó esos identificadores en lotes de 500 y consultó solo sus filas para el Excel. También eliminó de las dos hojas el enlace a un identificador de entrega que su salida no usa. La variante se probó desde una copia temporal de `MunicipalAccountability.php` con las mismas reglas, límites de generación, permisos y orden de exportación.

La primera regresión ejecutó 156 pruebas y obtuvo un error en un caso que interpreta el contenido de una sesión en base64 como JSON. El proceso de prueba había heredado el cifrado de sesión del entorno de carga. La repetición usó el formato que espera el perfil histórico de PHPUnit y conservó los parámetros del proceso HTTP de carga. Con el servicio original, esa repetición ejecutó 156 pruebas en 289,84 s y registró un fallo en la rendición de volumen, que respondió HTTP 422. La consulta activa de rendición cruzó el límite histórico de 90 s sin bloqueos observados. La variante temporal aprobó **156 pruebas y 2.197 aserciones** en 73,33 s con 96 MiB de memoria máxima de PHP. La prueba de rendición de 13.500 inscripciones generó su archivo en **1.984,8 ms**, con cero archivos de preparación al finalizar la suite. Ambas corridas usaron bases vacías independientes restauradas desde el mismo esquema. El perfil de regresión mantuvo las transacciones de PHPUnit e impidió la llamada automática a `migrate:fresh`. TypeScript, oxlint y la compilación aislada de Vite también terminaron correctamente. Vite emitió un aviso por el tamaño del archivo principal de 505,43 kB minificado.

La conciliación del resumen del Excel muestra diferencia física, diferencia reservada, diferencia por subtotales territoriales y saldos inconsistentes en cero. La hoja contiene 701 unidades físicas, siete reservadas y 694 disponibles.

## Compatibilidad con los scripts de demostración

Se comprobó la sintaxis de los ocho archivos PowerShell y de `Validate.mjs`. El auxiliar original de demostración enumera esquemas de hasta 33 migraciones y su modo de inicialización llama a `migrate`. En una copia temporal se adaptaron identidad y conteo, se deshabilitó la inicialización y se ejecutó únicamente el modo `schema`. La validación devolvió **48 tablas y 35 migraciones verificadas**. La reconstrucción del registro usó solo los 35 metadatos cotejados y se limitó a la base desechable de ese ensayo. Los flujos de inicialización, restauración completa, restablecimiento y demostración persistente siguen fuera de este ensayo.

## Comparación perfilada

Las tres configuraciones usaron la misma base después de las ocho validaciones y conservaron las rutas, el número de sesiones y las tres oleadas. La configuración C utilizó Apache aislado con cuatro hilos, OPcache y la variante temporal de rendición. Las lecturas de estas oleadas no ejecutan la generación del Excel.

| Sesiones | A PHP p95 ms | B Apache p95 ms | C Apache con OPcache p95 ms | HTTP 200 A / B / C |
| ---: | ---: | ---: | ---: | ---: |
| 1 | 611 | 546 | 292 | 3 / 3 / 3 |
| 10 | 1486 | 1438 | 597 | 30 / 30 / 30 |
| 25 | 3107 | 3266 | 1225 | 75 / 75 / 75 |
| 50 | 6289 | 6512 | 2330 | 150 / 150 / 150 |

En la primera oleada de 50 sesiones, planificación registró estas medianas en milisegundos.

| Configuración | PHP hasta cabeceras | PostgreSQL observado por Laravel | Autenticación | Autorización de middleware | Serialización JSON | Espera y transporte previos a PHP |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| B | 695,7 | 267,9 | 0,70 | 21,99 | 3,78 | 2.400,2 |
| C | 309,7 | 270,8 | 0,11 | 14,34 | 0,42 | 821,2 |

La espera es una estimación obtenida al restar el tiempo PHP del tiempo hasta cabeceras e incluye costos del cliente y del transporte. Las mediciones internas pueden solaparse. La autorización instrumentada cubre los middleware y la serialización cubre la fábrica de respuestas JSON.

## Estado de cierre

El segundo ensayo de resistencia registró 0.61 s de 1.800 s, 10 solicitudes, 0 respuestas inesperadas y un mínimo de 2090209280 bytes libres en las muestras. Motivo registrado por el guion · límite de seguridad de recursos.

E3.7 permanece parcialmente aprobada. La corrección de rendición y la configuración de Apache se ensayaron de forma desechable. En ese cierre inicial quedaron pendientes la resistencia de 30 minutos y el objetivo de p95 de 2 s con 50 sesiones. La validación institucional con cámara, papel y pantalla táctil y el reinicio físico quedan fuera de este cierre técnico. La incorporación posterior de la corrección se documenta a continuación.

Archivos actualizados · `docs/optimizacion-cierre-e3-7-1.md` y `docs/matriz-cumplimiento-municipal-e3.md`. El guion de regeneración, la variante del servicio, los resultados de carga, los planes y la evidencia de regresión quedaron en el directorio temporal del ensayo. El guion de regeneración recibe la raíz temporal como argumento, valida el destino y utiliza una sola transacción. El respaldo se puede verificar con la huella incluida en este informe.

## Incorporación al proyecto principal

Se incorporó la corrección de `backend/app/Services/MunicipalAccountability.php`. El cotejo con la versión temporal mostró tres cambios relacionados. Se retiró el enlace de entrega que las dos hojas no consumen, se conservó la misma selección de planificación para Beneficiarios y Entregas pendientes y se leyó esa selección ordenada en lotes de 500. Los permisos, filtros, orden, campos visibles, auditoría y protección contra fórmulas se mantuvieron. El cambio prescinde de migraciones y mantiene los 15 nombres de hojas.

En el conjunto de carga regenerado, el detalle y la rendición del código principal respondieron 200 en 1.652,2 y 3.361,6 ms, respectivamente, con una sesión HTTP. El ZIP de cada archivo contiene 13.500 filas de datos y las hojas revisadas no contienen nodos de fórmula. La rendición contiene 15 hojas. Conciliación independiente del resumen del libro · 701 unidades físicas, 7 reservadas, 694 disponibles y diferencias física, reservada y territorial de cero, con cero saldos inconsistentes.

La primera suite del código incorporado conservó los 156 casos. Una consulta de selección de identificadores del fixture sin estadísticas actualizadas llevaba 238 s y se canceló en la base desechable. La corrida terminó con un fallo de volumen por HTTP 500 a partir de esa cancelación. Una variante temporal de materialización tampoco resolvió la regresión con estadísticas frías y quedó descartada.

Se repitió la suite ejecutando `ANALYZE` sobre las tablas relevantes después de la carga masiva del fixture en una copia aislada de la prueba. Las reglas, casos, aserciones y límite de la rendición se conservaron. Sobre el código definitivo se aprobaron **156 pruebas y 2.197 aserciones** en 70,751 s, con 94 MiB de pico de PHP. El Excel de volumen se generó en **1.755,5 ms** en esa corrida. Los tiempos de 6,86 s de E3.6 y 1,98 s de la variante temporal corresponden a ensayos anteriores. El resultado HTTP de 3,36 s corresponde al conjunto regenerado y no al fixture de PHPUnit.

Pint completo, Oxlint, TypeScript y el build de React terminaron correctamente. Vite avisó que el archivo principal minificado supera los 500 kB. Chrome DevTools registró 24 vistas de los tres perfiles, con 18 de Administrador, cuatro de Encargado y dos de Entregador. Las auditorías de Composer y npm no devolvieron resultados utilizables por problemas de acceso a los servicios de avisos.

En las copias aisladas de `Start.ps1` y `Stop.ps1` se comprobó el inicio y la detención, la detección de un puerto ocupado, la recuperación del estado obsoleto, el rechazo de un inicio duplicado y la identificación de ambos PID temporales. Se reinició la copia y se conservaron las 35 entradas de migraciones. La falla inducida al lanzar el frontend hizo que Start ejecutara Stop y liberara el backend, los puertos y el estado temporal. El script emitió un aviso de extensión sodium ya cargada.

## Comprobación adicional y resistencia del código principal

La comparación adicional usó el código incorporado, las mismas rutas de lectura y tres oleadas de 50 sesiones por configuración. Se cambió únicamente el número de hilos del Apache aislado. PHP 8.4.27 ejecutó OPcache en ambas series.

| Apache con OPcache | p95 de las tres oleadas (ms) | Mediana (ms) |
| --- | --- | ---: |
| Cuatro hilos | 2545 / 2382 / 2291 | 2382 |
| Seis hilos | 2359 / 2160 / 1913 | 2160 |

La mediana de seis hilos quedó sobre los 2.000 ms, aunque una oleada individual quedó bajo ese valor. El objetivo reproducible con 50 sesiones sigue pendiente.

**Resistencia parcial.** Se ejecutaron diez sesiones autenticadas con la mezcla de lecturas de los tres roles, con una pausa de 3,5 s entre oleadas. Apache operó con cuatro hilos y OPcache. La resistencia registró 1235.44 s, 2940 solicitudes y 0 respuestas inesperadas. El guion terminó con este motivo · límite de seguridad de recursos.

La memoria libre observada en los muestreos estuvo entre 2056650752 y 3998920704 bytes. Después de detener el Apache temporal y PostgreSQL había 2083422208 bytes libres. El umbral permaneció en 2 GiB.

| Componente | Conjunto de trabajo observado durante la resistencia |
| --- | --- |
| Apache, PHP integrado y Apache ajeno a la prueba incluidos | 166.6–168 MiB; 166.8 → 168 MiB |
| PostgreSQL, agregado por nombre | 189.9–206.5 MiB; 189.9 → 199 MiB |
| PHP CLI | sin procesos observados |
| Node, generador de carga incluido | 60–70.2 MiB; 69.5 → 65.8 MiB |
| Chrome, únicamente instancias ajenas a la resistencia | 5087.1–6699.9 MiB; 5087.1 → 5911.1 MiB |
| Codex | 174.5–189.5 MiB; 188.8 → 174.7 MiB |
| VS Code | 2034.3–2232.1 MiB; 2231.7 → 2038.4 MiB |
| PowerShell | 175.8–176.6 MiB; 176.5 → 176.1 MiB |

El muestreo previo de Chrome y del frontend se hizo como ensayo aparte. El PHP de prueba ocupó de 50,7 a 59,2 MiB. El proceso del frontend pasó de 144,5 a 123,5 MiB entre las muestras. El generador ocupó entre 36,8 y 62,0 MiB y el proceso principal de Chrome de prueba ocupó 162,8 MiB al capturar las pantallas. El conjunto de trabajo total de Chrome pasó de 5.540 a 5.956 MiB al abrir el perfil de prueba, junto con procesos ajenos. Los valores por nombre pueden incluir páginas compartidas y procesos ajenos. Por ello se contrastan con la memoria libre del sistema.

Los tres intentos se detuvieron al caer la memoria libre bajo 2 GiB. En el intento definitivo, Apache mantuvo cuatro procesos agregados y su conjunto de trabajo pasó de 166,8 a 168,0 MiB. PostgreSQL mantuvo 13 procesos agregados y pasó de 189,9 a 199,0 MiB. Chrome ajeno a la resistencia creció de 31 a 39 procesos y de 5.087,1 a 5.911,1 MiB. El grupo de procesos incluye instancias ajenas al ensayo y la memoria total no se explica únicamente por el conjunto de trabajo de cada grupo. La serie señala una limitación de memoria compartida y no muestra acumulación de procesos del ensayo ni evidencia de fuga en el intervalo observado.

E3.7 conserva la aprobación parcial. Para una futura E3.8 se propone validar el flujo con cámara, impresión, pantalla táctil y reinicio físico, acordar la actualización de la demostración persistente y definir el perfil de carga que debe alcanzar 2 s con 50 sesiones. La propuesta mantiene las optimizaciones, los controles y la evidencia local como punto de partida.
