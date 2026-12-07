# E3.3 · Registro, validación municipal y duplicados

El alcance se cotejó con el documento municipal original identificado en E3.2 y con la [matriz de cumplimiento](matriz-cumplimiento-municipal-e3.md). La base de comparación fue E3.2, con 144 pruebas, 1.791 aserciones y 33 de 53 requisitos municipales verificados. E3.3 se ejecutó en PostgreSQL desechable. La demostración conserva su versión y esquema anteriores.

## Registro y edad

- El Administrador y el Encargado pueden registrar sexo `F` o `M`, o dejarlo sin informar. Los datos históricos quedan intactos. Las categorías nuevas se muestran como Femenino, Masculino y Sin informar. Cualquier ampliación institucional de categorías debe acordarse antes de usarla para planificación.
- El territorio, la organización, la campaña y el punto se comprueban en Laravel. El Encargado registra en sus organizaciones autorizadas y consulta solo su ámbito. La jornada y el horario siguen sujetos a la programación válida del punto de retiro.
- La edad se obtiene de la fecha de nacimiento y la referencia de campaña. La nueva inscripción guarda la fecha de referencia, que usa el inicio de campaña o la fecha civil de inscripción en America/Santiago si falta el inicio. El sistema acepta de cero a diez años cumplidos, divide en 0–3, 4–7 y 8–10 y rechaza nacimientos posteriores a la referencia. Para nacimientos del 29 de febrero, el cálculo compara mes y día; en año no bisiesto suma el año el 1 de marzo. Las inscripciones históricas conservan su referencia implícita de campaña o fecha civil de registro.
- Los formularios muestran una vista previa de edad. Laravel calcula la edad efectiva y conserva la fecha de referencia para que los cambios posteriores de campaña no alteren un registro nuevo. El panel agrupa por rango y sexo. Los informes CSV y XLSX de inscripciones usan el rango de la misma referencia, el sexo y la validación municipal. Conservan la proyección sin nombres, RUT ni códigos de inscripción.
- El RUT del menor sigue siendo opcional. El del adulto es obligatorio. El sistema usa la normalización, el dígito verificador, el cifrado y el HMAC existentes. La validación matemática del RUT acredita su consistencia formal. La comprobación de identidad corresponde al proceso municipal. Un adulto responsable puede estar vinculado a varios beneficiarios cuando coinciden el RUT y los nombres informados. El vínculo nuevo mantiene los datos de contacto ya guardados y las autorizaciones de vínculos vigentes.

## Revisión municipal y permisos

La vista **Validación municipal** requiere el rol Administrador, una sesión activa y el permiso de lectura municipal de inscripciones. Permite buscar por nombre o código y filtrar por campaña, territorio, organización y resultado de revisión. El detalle presenta coincidencias autorizadas e historial con funcionario, fecha y motivo. Las decisiones para observar, confirmar duplicidad o descartar una coincidencia exigen motivo. Al Encargado se le muestra el estado y la observación asociada a su inscripción autorizada. El campo de observación indica al funcionario que omita datos de otras personas.

| Revisión municipal | Efecto |
| --- | --- |
| Pendiente de validación | Estado inicial de inscripciones nuevas. Bloquea reserva y entrega. |
| Validado | Permite operar si tampoco hay coincidencias abiertas, duplicidad confirmada, anulación o entrega efectiva previa. |
| Observado | Bloquea reserva y entrega. Las reservas existentes se conservan hasta una decisión autorizada. |
| Duplicado confirmado | Bloquea la inscripción y vincula la identidad confirmada con su registro principal. |
| Histórico sin decisión municipal | Identificado por valor nulo. Conserva continuidad bajo controles de identidad, coincidencias y operación. |

`GET /api/municipal-reviews` lista y filtra inscripciones. `GET /api/municipal-reviews/{registration}` consulta una revisión individual. `POST /api/municipal-reviews/{registration}/decisions` registra la decisión individual. Los endpoints del Portal conservan el alcance de E3.2. Las solicitudes de rechazo permanecen en su flujo separado.

## Coincidencias, identidad y concurrencia

- El RUT se compara por HMAC. Un intento de registrar un RUT de un ámbito ajeno devuelve una respuesta genérica y no genera una segunda inscripción. Un Encargado puede reutilizar un registro exacto previamente autorizado en su ámbito cuando coinciden los datos presentados y la campaña es distinta.
- Las coincidencias por nombre normalizado y fecha de nacimiento se buscan en la base central. Un mismo nombre o fecha de nacimiento no basta para confirmar identidad. Para el Encargado, una coincidencia probable queda registrada con aviso genérico. El Administrador puede descartar la coincidencia o confirmar una vinculación. Ambos registros conservan sus identificadores. Se comprueban las coincidencias abiertas tanto en el registro nuevo como en la persona candidata.
- El servicio revalida dentro de las transacciones de reserva y entrega. Una inscripción nueva admite una sola unidad reservada. Una observación posterior a la reserva mantiene intactas las existencias y bloquea la entrega. La reversión de una entrega válida sigue el procedimiento autorizado.
- PostgreSQL mantiene `campaign_effective_awards` con clave primaria de campaña e identidad. Un disparador registra la entrega efectiva y retira su referencia al revertirla. La vinculación de un duplicado que ya tiene una entrega efectiva se bloquea, y el operador debe conservar el registro principal con entrega o usar la reversión autorizada si corresponde. El esquema histórico permite una auditoría de esos casos previa a cualquier instalación.
- El bloqueo transaccional compartido coordina altas, decisiones municipales, reservas, confirmaciones y reversiones. Las pruebas cubrieron carreras de registro, inventario y entrega. Queda medir las esperas con 13.500 beneficiarios en E3.7.

## Migración y continuidad

`2026_12_01_000002_add_municipal_registration_review.php` incorpora las tablas `municipal_registration_matches`, `municipal_registration_decisions` y `campaign_effective_awards`. Agrega `children.municipal_canonical_id` y `campaign_registrations.age_reference_on` y `validation_status`. La identidad apunta a otro registro de la misma tabla y el sistema impide cadenas o enlaces a sí mismo. Las decisiones y la coincidencia referencian una inscripción. La unicidad de la entrega se protege por campaña e identidad. El ensayo desechable comprobó **48 tablas y 35 migraciones**.

Para la transición institucional, obtener un respaldo recuperable y probar la actualización en una copia aislada. Verificar el catálogo y las adscripciones autorizadas de E3.2 de forma independiente. Preservar IDs, cuentas, archivos y estados operativos. Las inscripciones históricas conservan revisión desconocida y no reciben una validación automática. La tabla de entregas efectivas se construye como una proyección de entregas existentes. Antes del corte, revisar los registros históricos con reserva, coincidencias o entrega asociada, priorizar las revisiones según la campaña y acordar las reglas de continuidad con el Administrador municipal. El indicador histórico se mantiene aparte del indicador de registros validados. Si se confirma un duplicado con stock reservado, la operación utiliza el procedimiento autorizado de liberación o reversión.

## Pruebas y resultados

| Verificación | Resultado |
| --- | --- |
| Suite completa PHPUnit | **148 pruebas y 1.900 aserciones**. Se añadieron tres escenarios municipales y una carrera de inscripción a las pruebas E3.2. |
| Fechas y registro | Recién nacido, límites 3, 4, 7, 8 y 10, rechazo de 11 y nacimiento posterior al corte. Se probó el 29 de febrero. |
| Coincidencias y privacidad | Nombres y fechas coincidentes, personas distintas con el mismo adulto, revisiones justificadas y cruce entre JJVV y jardín infantil en distintos territorios. Se comprobó que la respuesta externa no incluye datos de candidatos. |
| Protección de operación | La reserva exige validación; la observación posterior conserva el saldo reservado y bloquea la entrega. PostgreSQL rechaza otra entrega por la misma identidad aunque se intente insertar por otra inscripción. |
| Migración sobre datos previos | Ocho filas sintéticas conservaron sus huellas y la inscripción histórica conservó validación nula. La entrega previa quedó representada en la proyección de entregas efectivas. |
| Chrome DevTools | Los tres roles en 1440×900, 768×1024 y 390×844. Se completó una inscripción de Encargado, se validó desde la bandeja del Administrador y se revisó el acceso operativo del Entregador. |
| Pint, Oxlint, TypeScript y build | Pasaron. Vite compiló 2.219 módulos y reportó un bloque principal de 503,02 kB minificado. |
| Demostración persistente | La página devolvió HTTP 200 y la API de la versión persistente respondió durante el cierre. |

Se verificó en pruebas la identidad efectiva de Laravel y PostgreSQL antes de usar los entornos locales. La primera reconstrucción de la suite expuso que la operación de limpieza de Laravel conserva las funciones PostgreSQL. La migración utiliza `CREATE OR REPLACE FUNCTION` y la suite completa se repitió. Se ejecutó PHPUnit con Sodium, el almacenamiento de Laravel en un directorio temporal y una base desechable propia. Chrome usó otra base lógica del clúster, con cuentas sintéticas y sesiones aisladas.

## Archivos modificados

- `backend/app/Http/Controllers/Api/CampaignRegistrationController.php`
- `backend/app/Http/Controllers/Api/DeliveryWorkflowController.php`
- `backend/app/Http/Controllers/Api/MunicipalReviewController.php`
- `backend/app/Http/Controllers/Api/ToyAssignmentController.php`
- `backend/app/Models/CampaignRegistration.php`
- `backend/app/Services/CampaignRegistrationService.php`
- `backend/app/Services/CampaignReporting.php`
- `backend/app/Services/ChildRegistrationService.php`
- `backend/app/Services/DeliveryService.php`
- `backend/app/Services/GuardianRegistrationService.php`
- `backend/app/Services/InventoryService.php`
- `backend/app/Services/MunicipalRegistrationReview.php`
- `backend/database/migrations/2026_12_01_000002_add_municipal_registration_review.php`
- `backend/routes/api.php`
- `backend/tests/Feature/CampaignManagementTest.php`
- `backend/tests/Feature/DeliveryWorkflowIntegrationTest.php`
- `backend/tests/Feature/MunicipalOrganizationTest.php`
- `backend/tests/Feature/MunicipalRegistrationReviewTest.php`
- `backend/tests/Feature/PostgresConcurrencyTest.php`
- `backend/tests/Feature/ReportingTest.php`
- `backend/tests/Support/postgres_concurrency_worker.php`
- `frontend/src/App.tsx`
- `frontend/src/campaign/campaignAge.ts`
- `frontend/src/campaign/CampaignPages.tsx`
- `frontend/src/campaign/MunicipalReviewPage.tsx`
- `frontend/src/campaign/municipalValidation.ts`
- `frontend/src/campaign/RegistrationPortal.tsx`
- `frontend/src/delivery/DeliveriesPage.tsx`
- `frontend/src/reporting/ReportingPages.tsx`
- `docs/arquitectura.md`
- `docs/manual-tecnico.md`
- `docs/manual-usuario.md`
- `docs/matriz-cumplimiento-municipal-e3.md`
- `docs/registro-validacion-duplicados-e3-3.md`

## Propuesta E3.4

Agrupar demanda por campaña, territorio, organización, sexo y banda. Acordar cómo reportar la demanda preliminar, validada, observada y duplicada y cómo contar inscripciones históricas sin decisión municipal. Conciliar demanda validada con reservas, stock compartido y entregas efectivas. Mantener separados los movimientos de inventario y los indicadores de licitación. Las fases posteriores cubren QR, rendición, exportaciones completas de gran volumen, pruebas de carga y actualización autorizada de la demostración.
