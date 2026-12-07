# Auditoría integral E3.1

## Estado real del proyecto

La auditoría se efectuó en `<carpeta-del-proyecto>`. El inventario actual contiene **33 archivos de migración**. E2.1 documenta **43 tablas**, preservación de los datos históricos y reinicio de la demostración. El cierre E1.3.2 registra **141 pruebas y 1.734 aserciones**. Ambas son evidencias históricas, con enlace al final de este párrafo. El repositorio consultado tiene el árbol sin seguimiento y la rama local carece de commits. No encontré una identificación verificable de E2.2 en la documentación revisada. La demostración puede cargar una copia de la versión preparada fuera del árbol principal, según `scripts/demo/Start.ps1:15–32`. [E2.1](actualizacion-persistente-e2-1.md) · [E1.3.2](validacion-final-e1-3-2.md)

La matriz registra **532 criterios**. **33 cumplen, 294 cumplen parcialmente y 205 están pendientes**. La fracción verificada es **6,2 %**, incluyendo criterios de proceso. El documento municipal original no estaba entre los materiales localizados, de modo que la trazabilidad corresponde al texto de E3. Donde hay cobertura previa y falta repetir el recorrido, la matriz conserva el estado parcial. [Matriz E3.1](matriz-cumplimiento-municipal-e3.md)

## Errores y brechas con impacto operativo

| Hallazgo | Evidencia y alcance | Acción |
| --- | --- | --- |
| Selector de puntos vacío para campaña sin programación | `CampaignPages.tsx:211–217` pide puntos por campaña y sector. `DeliveryPointController.php:19–44` exige una fila de horario para la campaña. El portal vuelve a filtrar por campaña en `RegistrationPortal.tsx:162–199`. E2.1 documentó horarios históricos inicialmente vacíos. El mecanismo está confirmado en código. Falta reproducir con una cuenta y una combinación específica. | Probar puntos activos con y sin horarios, permisos, cambios rápidos de selección y ausencia de programación. Mostrar al operador la causa clara y el paso de programación. Conservar la validación vigente de inscripción. |
| Cero años rechazado y bandas ausentes | `CampaignRegistrationService.php:54–60` aplica mínimo 1 y máximo 10. `CampaignReporting.php:174–178` agrega por edad individual. La referencia usa inicio de campaña con rutas de respaldo que deben compararse en `CampaignRegistration.php:28–33` y en reportes. | Aprobar 0–10, las bandas 0–3, 4–7 y 8–10 y una referencia de campaña consistente. Probar límites, años bisiestos y cambios de campaña. |
| Organización ausente como ámbito independiente | `routes/api.php:66–123` y `CampaignRegistrationController.php:62–93,159–178` representan sector, punto y autor. Las migraciones examinadas no evidencian una entidad de JJVV o jardín infantil. | Confirmar Sector como territorio. Incorporar organizaciones independientes y pertenencias explícitas preservando historia. |
| Revisión por coincidencias y rechazo no cubren el ciclo municipal de observación | `ChildRegistrationService.php:49–160` ofrece coincidencias y revisión. `CampaignRegistrationController.php:97–155` limita candidatos del portal por autor. Las solicitudes de rechazo usan rutas propias. | Mantener búsqueda central para personal municipal autorizado y respuesta genérica fuera de ámbito. Definir bandeja, motivo, trazabilidad y transiciones antes de cambiar estados. |
| Exportación incompleta para informes grandes | `ReportingController.php:17,57–78` aplica 10.000 filas y una selección mayor recibe error de validación. Puede filtrarse por dimensiones permitidas, pero no se acreditó una extracción completa y estable con 13.500 registros. | Reusar el XLSX existente. Probar particiones exhaustivas o exportación paginada por clave estable con una fecha de corte y total conciliado. |
| Arranque bloqueado por estado obsoleto | `Start.ps1:10–12` rechaza cualquier archivo de procesos. `Stop.ps1:6–15` verifica cada identidad y puede interrumpirse antes de limpiar el estado. | Validar primero todos los procesos y puertos, luego actuar sobre los de identidad comprobada. Probar archivos inválidos, PIDs reutilizados y arranque parcial en un clon. |
| QR y conciliación institucional pendientes | La inscripción tiene un código de búsqueda y la entrega usa un endpoint con controles. El reporte agrega inventario y entregas, con módulos de compras históricos todavía presentes en código. No se identificó lector QR ni una rendición con conservación de saldos. | Reusar constancia y búsqueda con identificador opaco. Implementar conciliación con saldo inicial, entradas, traslados internos, entregas, reversiones, saldo final y pendientes. |

## Qué conservar y qué comprobar en la siguiente validación

- Conservar Sanctum, CSRF, permisos Spatie, activación individual, retirada con conservación del historial, controles para el último administrador y continuidad administrativa. Repetir pruebas por rol y por recurso con cuentas sintéticas.
- Conservar el abastecimiento de tres campos, la bodega central, el movimiento auditado y la protección de reservas. Conservar la separación de existencias compartidas y demanda por campaña. Verificar dobles envíos y la reversión autorizada.
- Conservar la identificación del adulto por RUT, firma, foto opcional, comprobante privado y protección por punto. La transacción en `DeliveryService.php:54–127` bloquea inscripción, asignaciones y saldos. La unicidad por inscripción necesita complementarse con la identidad de beneficiario cuando existen registros distintos sin RUT. La prueba concurrente por código histórico cubre otro flujo; se necesita una carrera entre confirmaciones del flujo activo.
- Conservar código y constancia de retiro. La programación usa `America/Santiago`. Los filtros y agrupaciones temporales del reporte usan UTC, por lo que requieren una prueba de frontera civil local.
- Conservar el generador XLSX y sus permisos. Revisar también los valores textuales en exportaciones, información mínima y evidencia de cada descarga. Una conciliación por campaña debe separar transferencias internas de entradas y salidas efectivas.
- Mantener firmas y fotos con acceso privado. Verificar retención, restauración de base y archivos, claves de cifrado, control de accesos y completitud de auditoría antes de un piloto institucional.

## Verificaciones ejecutadas

| Verificación | Resultado |
| --- | --- |
| HTTP en la demo existente | `GET /login` en 5175 y `GET /up` en 8015 devolvieron 200. `GET /api/me`, `/api/portal/registration-options`, `/api/deliveries/pending`, `/api/dashboard` y `/api/reports` devolvieron 401 sin sesión, con encabezado JSON. |
| Laravel Pint | `php vendor/bin/pint --test` aprobó. |
| Oxlint | `node node_modules/oxlint/bin/oxlint` salió con 0. |
| TypeScript | `tsc --noEmit --incremental false` salió con 0 para `tsconfig.app.json` y `tsconfig.node.json`. |
| Vite | `vite build --configLoader runner --outDir <temporal>` compiló 2.212 módulos en 1,56 s. |
| PHPUnit unitario | `php vendor/bin/phpunit --configuration phpunit.pgsql.xml --no-coverage --do-not-cache-result tests/Unit` aprobó 9 pruebas y 30 aserciones. Un intento inicial sin el XML falló por falta de clave de aplicación sintética y acceso al caché; la ejecución corregida utilizó la configuración del proyecto sin caché. |

Pendientes: HTTP autenticado, Chrome DevTools en tres perfiles y tres tamaños, accesibilidad completa, PostgreSQL de integración, las carreras de negocio, rendimiento con 13.500 inscripciones, reinicio probado con datos sintéticos y dispositivos físicos para firma y cámara. Para las verificaciones con escritura se debe comprobar la conexión efectiva y la identidad de un clúster desechable, incluida la base, el directorio, el puerto y el identificador. Esta etapa no verificó nuevamente el catálogo de la demo. La autorización de migraciones de E1 es específica de ese alcance.

## Propuesta consolidada y orden de ejecución

| Fase | Propuesta | Decisión o autorización |
| --- | --- | --- |
| E3.2 | Reproducir el selector con fixtures verificadas. Confirmar Sector como Territorio. Mantener Punto como ubicación física. Modelar organización tipada y adscripciones vigentes. Usar vínculos nuevos opcionales en transición y auditar las asignaciones confirmadas. | Aprobar equivalencia y cardinalidades de adscripción, ámbito del Encargado, condición municipal y municipales/JJVV mediante asociaciones con tres roles. Entregar el catálogo oficial de territorios, organizaciones y puntos cuando esté disponible. |
| E3.3 | Unificar referencia de edad y bandas. Preservar RUT adulto obligatorio. Extender revisión de coincidencias sin RUT con confidencialidad, motivo e historial. Validar un regalo efectivo por beneficiario y campaña bajo concurrencia. | Autorizar 0–10 y fecha de corte. Decidir obligatoriedad/excepciones de RUT infantil y ciclo observado/validado, incluyendo actores y motivos. Aprobar el tratamiento de identidad canónica sin fusiones automáticas. |
| E3.4 | Completar filtros, dashboard y matriz de demanda preliminar y validada por sexo y banda. Conciliar existencias compartidas y demanda. | Aprobar definiciones de demanda, reserva y pendiente, periodos de campaña independientes si se requieren, tratamiento del sexo faltante y eventual clasificación de juguetes por grupo. Confirmar reversión permitida y responsable. |
| E3.5 | Generar QR opaco y leer por cámara o código manual; aplicar campaña, punto y validación de adulto y recepción. | Acordar si se reutiliza el código actual tras validar sus propiedades o se agrega un identificador dedicado. Cualquier dependencia nueva necesita aprobación. |
| E3.6 | Reusar XLSX y definir conciliación por campaña y exportación completa por encima de 10.000 filas. | Entregar el formato institucional si existe; definir saldo de apertura, fecha de corte, mínimos de datos y responsables de exportación. |
| E3.7 | Ejecutar suite y navegadores con datos sintéticos, incluidas carreras, volumen, restauración y reinicio desechable. | Autorizar explícitamente ejecución de migraciones en clúster desechable verificado y cualquier prueba física coordinada. |
| E3.8 | Actualizar documentación, diagramas y entrega ZIP con SHA-256, preservando exclusiones. | Aprobar cierre y criterios pendientes antes de emitir el artefacto final. |

**Migraciones propuestas para autorización.** Organizaciones separadas de puntos, pertenencias de usuarios con vigencias y relación de inscripción a organización conservando su procedencia. Evaluar la relación de campañas con organizaciones y territorios participantes. Un historial de observación y resolución municipal puede requerir persistencia nueva. Ventanas de fechas, validación de identidad fuerte, tramo congelado, asociación de juguetes por grupo, QR dedicado e índices adicionales dependen de las decisiones funcionales y de las pruebas. Incorporar columnas inicialmente opcionales, registrar las adscripciones verificadas en un proceso autorizado y agregar restricciones cuando la cobertura y las relaciones estén comprobadas. Evitar completar por inferencia los vínculos y horarios históricos.

## Preparación futura para Render

La aplicación separa React, Laravel y PostgreSQL. Preparar un Dockerfile reproducible con versiones fijadas, PHP con extensiones PostgreSQL y ZIP según las verificaciones del runtime, servidor enlazado al puerto de Render y capacidad de ejecutar un chequeo de salud. Configurar acceso mínimo al repositorio GitHub privado y construir con exclusión de `.env`, entregas privadas y evidencias personales. Considerar un único origen HTTPS para SPA y API, y validar proxies confiables, cookies Secure/HttpOnly, CSRF, CORS y dominios stateful. Activar sesiones persistentes compartidas antes de usar múltiples instancias. [Docker en Render](https://render.com/docs/docker) · [Comprobaciones de salud](https://render.com/docs/health-checks)

Render documenta que el sistema de archivos ordinario es efímero. La evidencia local requiere almacenamiento privado persistente antes de operar. Evaluar Storage privado detrás de Laravel con permisos de recurso, comprobación de integridad, limpieza compensatoria y restauración coordinada. Para PostgreSQL remoto, elegir conexión directa o pooler de sesión según conectividad y comprobar TLS con identidad verificada, roles de mínimo privilegio y separación del rol migrador. Custodiar claves y respaldos fuera del runtime, medir objetivos de restauración y validar el presupuesto institucional antes de un piloto. [Persistencia de Render](https://render.com/docs/disks) · [Conexión PostgreSQL de Supabase](https://supabase.com/docs/guides/database/connecting-to-postgres) · [SSL PostgreSQL](https://supabase.com/docs/guides/platform/ssl-enforcement)

## Archivos afectados

- `docs/matriz-cumplimiento-municipal-e3.md` registra los criterios, las fichas de evidencia y el estado.
- `docs/auditoria-integral-e3.md` registra el estado real, los hallazgos, las verificaciones y la propuesta consolidada.

E3.1 se limita a diagnóstico y documentación. El resto de documentación, los diagramas, el ZIP y SHA-256 corresponden a las fases posteriores. El paso siguiente es autorizar E3.2 y las decisiones consolidadas que se quieran resolver en el mismo acto.
