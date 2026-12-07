# E3.7 · Auditoría de seguridad, rendimiento y recuperación

## Resultado técnico

La referencia funcional sigue siendo 53 de 53 requisitos verificados en desechable. El ensayo progresivo alcanzó 50 sesiones independientes con tráfico válido. El objetivo de p95 de lectura de 2 segundos se superó desde el escalón de 10 sesiones con planificación incluida. La exportación y la rendición de 13.500 registros se generaron dentro de 30 segundos en la primera corrida. Por la degradación observada se detuvo la progresión en 50 sesiones.

El resultado aplica al conjunto de recorridos y al equipo ensayados. La capacidad de producción, la recuperación institucional y las pruebas físicas requieren validaciones propias.

## Entornos y datos

| Ámbito | Identificación y alcance |
| --- | --- |
| Demostración protegida | La configuración de los scripts apunta a 127.0.0.1:56455, base navidad_solidaria_demo y rol navidad_d5_local. Los servicios configurados usan 8015 y 5175. Se revisaron las referencias sin conectarse a la base. |
| Destinos protegidos adicionales | Las instancias preexistentes, la configuración de backend/.env, los destinos remotos y los puertos de ambientes anteriores quedaron fuera del ensayo. |
| Regresión | Clúster nuevo, loopback 56549, e1_disposable, e1_test. Los procesos usaron almacenamiento, claves y configuración temporales. |
| Carga | Clúster nuevo, loopback 56590, e1_disposable, e1_test. Cuatro procesos PHP con puertos 8040 a 8043, origen Sanctum de prueba y sesiones independientes. |
| Restauración | Clúster distinto, loopback 56599, e1_disposable, e1_test. Se verificaron las identidades de origen y destino antes de operar. |
| Navegador | Clúster y perfiles descartables en 56589, API 8039 y frontend 5199. |

Windows, AMD Ryzen 5 3600 de seis núcleos y doce procesadores lógicos, 17.129.652.224 bytes de RAM informados por Node, PHP 8.4.27 y PostgreSQL 17. El generador creó 13.500 beneficiarios y 13.500 inscripciones en la campaña principal, más una inscripción de la campaña de control. Distribuyó edades de 0 a 10 años, sexo informado y sin informar, siete territorios, siete puntos y 21 organizaciones. Usó 53 cuentas sintéticas, incluidas 50 de carga.

La distribución programada contempló 675 inscripciones anuladas, 675 estados duplicado y 675 pendientes de revisión antes de las escrituras de carga. La preparación añadió un vínculo canónico, una coincidencia abierta y una reserva bloqueada. El stock previsto fue 701 unidades físicas y siete reservadas tras una entrega vigente y la reversión de su antecedente. Las dos entregas históricas debían contar con dos comprobantes, dos firmas y dos fotografías.

## Arquitectura y seguridad

La revisión abarcó rutas REST y middleware, Sanctum, roles Spatie, validaciones de Laravel, servicios de inventario y entrega, almacenamiento de evidencias, QR, constancia impresa por navegador y generación XLSX. Se revisó también el flujo React de páginas protegidas, formularios y paginación. Laravel concentra el acceso a PostgreSQL. La interfaz lee páginas de resultados y el libro procesa bloques de 500 registros.

El marco de revisión fue OWASP Top 10 2025 y ASVS 5.0. Se revisaron controles y pruebas del proyecto por riesgo, con énfasis en autorización por punto y organización, conservación de sesión, CSRF, CORS, consultas parametrizadas, almacenamiento privado y fallos de transacción. [OWASP Top 10](https://top10.owasp.org/) · [OWASP ASVS](https://owasp.org/projects/ASVS)

| Nivel | Hallazgo y tratamiento |
| --- | --- |
| Medio · cadena de suministro | Composer detectó cinco avisos sin severidad declarada por su fuente en http-kernel, mailer y routing. Se actualizaron esos tres a 8.1.12 junto a http-foundation, requerido por http-kernel. El segundo composer audit informó cero avisos. npm audit informó cero avisos en su consulta. |
| Medio · capacidad | El tiempo de respuesta subió con sesiones simultáneas. El servidor embebido en Windows procesó la carga mediante cuatro procesos, con planificación agregada entre las lecturas. No se deduce capacidad de Render de este ensayo. |
| Bajo · rendimiento del portal | La búsqueda hacía consultas por fila para coincidencias, observaciones y organización. Se agrupó la coincidencia para los IDs ya autorizados, se cargó la organización conjuntamente y se proyectó la observación con una subconsulta. Se conservaron el límite de resultados y la restricción de organización. |
| Informativo · dependencias de frontend | Los paquetes cliente de Supabase permanecen en el manifiesto y no se localizaron llamadas a createClient en frontend/src. Se conserva el inventario de paquetes en este módulo. |
| Medio · recuperación institucional | Una restauración conjunta de base, diario de seguridad y testigo puede deshacer el estado de consumo. Las copias dentro de un solo dominio de restauración no resuelven esa limitación. |
| Medio · interrupción abrupta | La regresión verifica compensaciones por errores en aplicación. La interrupción dura de un proceso PHP durante escritura privada o exportación requiere una prueba e inventario de temporales propios. |

Avisos corregidos. [CVE-2026-133743](https://symfony.com/cve-2026-133743) · [CVE-2026-133751](https://symfony.com/cve-2026-133751) · [CVE-2026-133755](https://symfony.com/cve-2026-133755) · [CVE-2026-133746](https://symfony.com/cve-2026-133746) · [CVE-2026-133754](https://symfony.com/cve-2026-133754)

Los controles de datos personales revisados incluyen cifrado y HMAC de RUT, omisión de valores sensibles en modelos serializados, alcance del Encargado en búsquedas y almacenamiento privado de firmas y fotografías. La comprobación matemática de RUT se mantiene separada de la identidad personal. La auditoría de QR incluye formato versionado, autenticación criptográfica y restricción por punto. Para una futura rotación de clave, ensayar la lectura de constancias aún vigentes durante la transición y retirar la clave anterior según la vigencia acordada. GD es requisito para firmas y fotografías y se conserva el máximo de 24 megapíxeles.

## Carga, consultas y recuperación

Las dos corridas usaron sesiones separadas, lotes de inicio de sesión para respetar el límite por IP y las rutas de planificación, opciones del portal y pendientes de entrega. Las mediciones incluyen la latencia completa HTTP y la lectura del cuerpo. Parte de la segunda corrida coincidió con la regresión y Chrome. La diferencia entre corridas carece de un control suficiente para atribuirla al parche.

| Operación | Sesiones | Solicitudes | Req./s | Media ms | p50 ms | p95 ms | p99 ms | Máx. ms | HTTP 200 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| login | 25 | 25 | 3,33 | 3.540 | 3.534 | 4.675 | 4.850 | 4.850 | 25 |
| lectura | 1 | 3 | 0,80 | 1.245 | 1.174 | 1.412 | 1.412 | 1.412 | 3 |
| lectura | 10 | 30 | 4,48 | 1.888 | 1.916 | 2.325 | 2.382 | 2.382 | 30 |
| lectura | 25 | 75 | 3,49 | 5.218 | 5.751 | 7.998 | 8.168 | 8.168 | 75 |
| validación | 8 | 8 | 6,65 | 887 | 662 | 1.201 | 1.201 | 1.201 | 8 |
| detalle con lecturas | 1 | 1 | 0,26 | 3.846 | 3.846 | 3.846 | 3.846 | 3.846 | 1 |
| lecturas con detalle | 10 | 10 | 2,60 | 1.576 | 1.090 | 2.861 | 2.861 | 2.861 | 10 |
| rendición | 1 | 1 | 0,05 | 19.725 | 19.725 | 19.725 | 19.725 | 19.725 | 1 |
| login | 25 | 25 | 3,95 | 2.935 | 2.912 | 3.800 | 3.996 | 3.996 | 25 |
| lectura | 50 | 150 | 4,41 | 8.922 | 10.105 | 11.813 | 11.938 | 11.951 | 150 |
| sostenida | 10 | 250 | 4,43 | 1.591 | 1.562 | 2.058 | 2.314 | 2.353 | 250 |

La corrida posterior a los parches registró 578 operaciones medidas con HTTP 200. Hubo de 0 a 4 conexiones Laravel visibles al muestrear PostgreSQL cada tres segundos, con 36 muestras. El muestreo no capturó esperas de bloqueo. No excluye esperas breves entre muestras. El pico de los promedios de CPU por escalón fue de 73,4 % para el equipo. La menor memoria libre observada en sus extremos fue de 4,44 GB. La fase sostenida ejecutó 250 lecturas durante aproximadamente 56 segundos. No se hizo una jornada de resistencia prolongada ni se midió un pico de RAM individual por proceso.

El plan de planificación sobre 13.500 inscripciones registró 1.049 ms de ejecución en PostgreSQL. La consulta de página por ID y campaña también quedó guardada con buffers. En el portal, una búsqueda con un resultado ejecutó 10 consultas y una con 30 resultados ejecutó nueve. La medición incluye el funcionamiento de Laravel con el usuario sintético y un conjunto de relaciones de prueba. Los tiempos indican que la agregación y la cola HTTP merecen mediciones por ruta en un servidor representativo. La prueba anterior había observado 2,73 s para el detalle y 16,36 s para la rendición. Después de los parches se observaron 3,85 s y 19,72 s, respectivamente. El lector ZIP de .NET verificó 13.500 filas, los IDs del detalle en orden y las 15 hojas de rendición.

### Recuperación y conciliación

El respaldo de PostgreSQL más la copia de evidencias tardó 363 ms. El volcado comprimido pesó 483.313 bytes. La restauración de datos y archivos en el clúster independiente tardó 1.190 ms. Tras identificar una transacción de inventario activa y sin confirmar, se interrumpió PostgreSQL de ese destino. El reinicio tardó 2.980 ms y la transacción quedó revertida. La comparación incluyó 48 tablas, 13.500 menores sintéticos, sus inscripciones, 53 cuentas y roles, movimientos, dos entregas, dos comprobantes, dos fotografías y las huellas de cuatro PNG privados.

Laravel leyó la base restaurada con las claves sintéticas del ensayo y verificó el HMAC del RUT descifrado y las huellas referenciadas por los comprobantes y las fotografías. La rendición posterior registró 12.150 inscripciones en demanda preliminar, 10.806 validadas, 675 observadas y 667 pendientes de validación. Estos resultados coinciden con la distribución programada, las ocho decisiones de carga, la reserva bloqueada y la coincidencia abierta. Se comprobó una entrega vigente y una anulada. El inventario quedó en 701 físicas, siete reservadas y 694 disponibles, con cero saldos incompatibles y diferencias de conciliación de cero. No se generaron movimientos de ajuste para cuadrar la prueba.

La restauración cubre el corte tomado en el ensayo. Como hipótesis para discutir con la institución, medir un RTO de 15 minutos en un ejercicio de extremo a extremo y elegir el RPO según la ventana de respaldo y los períodos críticos. La medición local de segundos carece de las dependencias operativas de un incidente real.

### Regresión y navegador

La primera suite aprobó 156 pruebas y 2.197 aserciones. Una repetición mientras corría la carga excedió el límite de 90 segundos en la rendición de volumen. Se eliminó una segunda evaluación redundante del ámbito en la hoja de pendientes. La repetición final, sin carga HTTP en paralelo, aprobó **156 pruebas y 2.197 aserciones** en 68,50 s, con 96 MiB de pico PHP. Incluyó exportación detallada, rendición y regresión de concurrencia. La rendición de 13.500 filas de ese fixture de regresión tardó 6.643,8 ms. La comparación entre ambos entornos carece de un control suficiente para aislar el efecto de cada cambio. [Resultado de la regresión](evidencias/e3-7/regresion.json)

Chrome aprobó el recorrido local con los tres roles en 1440 × 900, 768 × 1024 y 390 × 844. Incluyó impresión a PDF, QR por cámara simulada, alternativa manual, teclado en Entregas, limpieza de cámara, firma con mouse y tacto emulado, y confirmación. Pint, Oxlint, TypeScript y el build pasaron. El JS principal de la compilación fue de 505.405 bytes. El lector QR y planificación se cargan por bloques separados. Una búsqueda de marcadores específicos de claves de servicio y claves privadas en los siete assets compilados devolvió cero coincidencias. La inspección por patrones tiene alcance limitado a esos marcadores.

[Guion reproducible](evidencias/e3-7/repetir-carga-recuperacion.ps1) · [Métricas de carga](evidencias/e3-7/carga.json) · [Conciliación restaurada](evidencias/e3-7/conciliacion-restaurada.json) · [Plan de planificación](evidencias/e3-7/plan-planificacion.json) · [Rendición sintética](evidencias/e3-7/rendicion-e37.xlsx)

## Limitaciones y preparación remota

La regresión de concurrencia cubrió bloqueos de registro, inventario y entregas, reserva de la última unidad, actualización de existencias y snapshot de reportes. Las ocho escrituras HTTP de carga fueron decisiones sobre inscripciones distintas. Los choques HTTP de alta, revisión y anulación no forman parte de esa cifra. Las jornadas completas de registro y entrega bajo carga sostenida, la comparación exhaustiva de planes y las interrupciones duras de Laravel, frontend y confirmación con evidencia siguen pendientes. La evaluación de pantalla y cámara física y una revisión integral de contraste también quedan pendientes.

La lectura de Start.ps1, Stop.ps1 y Common.ps1 confirmó el control de puerto e identidad de proceso y clúster en el código. La prueba de reinicio no ejecuta esos scripts contra la demostración. Queda pendiente ensayar una copia configurable de ellos con casos de estado obsoleto, puerto ocupado e inicio parcial, y la comprobación tras el reinicio completo del computador.

Para un futuro alojamiento, preparar una imagen reproducible con PHP, GD, ZIP, XMLWriter, Sodium y PDO PostgreSQL, Composer por lock y Node para compilar React. Medir capacidad del PHP de servidor y conexiones, habilitar HTTPS y cookies seguras, proteger los orígenes de Sanctum, aislar claves y asegurar persistencia privada de evidencias. Dimensionar RAM, espacio temporal y plazos de PHP y proxy con pruebas de plan real. Medir latencia por ruta, errores 4xx/5xx, espera de conexiones, edad de respaldos y diferencias de inventario. El almacenamiento temporal de Render es efímero. Los objetivos de RPO y RTO deberán acordarse y medirse con un respaldo coordinado y dominios de confianza independientes. [Servicios web en Render](https://render.com/docs/web-services) · [Almacenamiento](https://render.com/docs/disks)

## Archivos afectados y propuesta E3.8

Se modificaron backend/composer.lock, backend/app/Http/Controllers/Api/CampaignRegistrationController.php y backend/app/Services/MunicipalAccountability.php. La documentación actualizada comprende este informe, la matriz municipal y las evidencias sintéticas adjuntas.

E3.8 puede consolidar manuales y evidencias, definir cómo cerrar las limitaciones de rendimiento y recuperación, y preparar una transición desde una copia restaurada de la versión compatible. Antes de una actualización de la demostración se requiere aprobar el inventario de cambios, respaldos, conservación de IDs, criterios de aceptación y procedimiento de reversión.

