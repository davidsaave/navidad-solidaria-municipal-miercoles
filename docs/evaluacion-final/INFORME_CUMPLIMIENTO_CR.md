# Informe de cumplimiento: control de cambios CR-01 a CR-09

Línea base: *Informe de Control de Cambios y Actualización de Requerimientos – Municipalidad de San Joaquín*.
Fecha de verificación: 8 de diciembre de 2026. Rama: `master`.
Las pruebas automáticas se ejecutaron en local, sobre un clúster PostgreSQL 17 desechable (127.0.0.1:55432). El sistema está publicado en **https://navidad-solidaria-municipal.onrender.com**, con las migraciones de los CR aplicadas en Supabase y verificadas en producción (sección 4).

## 1. Resumen

| Código | Requerimiento | Estado | Evidencia principal |
| --- | --- | --- | --- |
| CR-01 | Eliminación del autorregistro público | Cumple | Sin ruta ni endpoint de registro; `users.create` en `routes/api.php:62`; organización obligatoria en `UserController.php` (`organization_id` con `requiredIf`); `DynamicRbacScopeTest`, `AccessControlChangesTest` |
| CR-02 | Cambio obligatorio de contraseña | Cumple | `EnsurePasswordChanged` en `routes/api.php:33`; regla segura en `AuthController.php:103` y `:139-140`; restablecimiento administrativo en `AdminUserManager.php:118`; `AccessControlChangesTest` |
| CR-03 | Roles dinámicos (RBAC) | Cumple | Sin `hasRole('Administrador')` en controladores ni servicios para autorizar acciones; permisos de alcance en `PermissionCatalog.php:14-19`; `User.php:65-125`; `DynamicRbacScopeTest` |
| CR-04 | Identificación RUT o IPE | Cumple | `ChildDocument.php`; migración `2026_12_08_000002`; búsqueda `CampaignRegistrationController.php:296-310`; columna `document_type` en `CampaignReporting.php:42`; `ChildDocumentAndDuplicateTest`, `ReportingTest` |
| CR-05 | Duplicidades justificadas | Cumple | Índice único eliminado (migración `000002`); justificación en `CampaignRegistrationController.php:142-149, 218`; estado `observed` en `CampaignRegistrationService.php:95`; `ChildDocumentAndDuplicateTest` |
| CR-06 | Escaneo de carnet QR/PDF417 | Parcial | Código e integración probados (`IdCardScan.php`, `IdCardScanner.tsx`, `zxingIdCardReader.ts`, `SubsidiaryPickupAndIdScanTest`). QR y PDF417 se leen en todos los navegadores. **Falta la prueba física con la cámara de un teléfono por HTTPS.** |
| CR-07 | Retiro subsidiario sin RUT del tutor | Cumple | Migraciones `000003` y `000006`; `DeliveryService.php` (`subsidiaryFields`, bloqueo para tutor sin RUN); `SubsidiaryPickupAndIdScanTest` |
| CR-08 | Panel analítico y auditoría inmutable | Cumple | Disparador en la migración `000004` (líneas 14-39); `/audit-logs` en `routes/api.php:83-84`; `useAutoRefresh.ts`; `AuditEvents::CRITICAL`; `AuditTrailTest` |
| CR-09 | Proyección de futuras compras | Cumple | `MunicipalProjection.php:27-86`; `routes/api.php:45-46`; `ProjectionPage.tsx`; `HistoricalCampaignSeeder.php`; `MunicipalProjectionTest` |

Resultado de las pruebas: **PHPUnit 197 aprobadas, 0 fallidas (2.706 aserciones)** tras las correcciones de la auditoría (sección 2.1) y **E2E 68 comprobaciones aprobadas, 0 fallidas** (corrida del 8-dic sobre `cc36855`, con las correcciones). Detalle en la sección 5.

## 2. Detalle por CR

Para las pruebas manuales en local: arranca el backend y el frontend contra una base local y usa una cuenta de Administrador de esa base. Las credenciales del Administrador académico están en `backend/storage/app/private/acceso-administrador/credenciales.txt`, fuera de Git; no se copian en este informe. Las cuentas que se crean en los pasos son ficticias.

### CR-01. Eliminación del autorregistro público

| Casilla | Estado | Archivos | Prueba | Comprobación manual |
| --- | --- | --- | --- | --- |
| Registro público deshabilitado (frontend y backend) | Cumple | `backend/routes/api.php` (no hay `/register`); `frontend/src/App.tsx` (solo `/login`, `/forgot-password` y `/reset-password` son públicas) | `AccessControlChangesTest::test_cr01_there_is_no_public_self_registration_and_territorial_accounts_need_their_organization` (aprobada) | La pantalla de inicio de sesión no tiene enlace de registro. `POST /api/register` responde 404 (verificado en la prueba). |
| Solo administradores y supervisores crean cuentas | Cumple | `routes/api.php:62` (`can:users.create`); `routes/api.php:73` (`/role-options`); migración `2026_12_08_000005_add_rbac_scope_permissions.php` (rol **Supervisor** con `users.create`, sin `permissions.manage`); `AdminUserManager.php` (solo se conceden roles cuyos permisos se poseen) | `DynamicRbacScopeTest::test_supervisor_role_can_create_territorial_accounts_but_not_administrators` (aprobada) | Como Administrador, crear un usuario con rol Supervisor. Iniciar sesión como Supervisor: puede crear un Encargado, pero al elegir Administrador recibe un error. |
| Cuentas territoriales asociadas a su JJVV | Cumple | `UserController.php` (`organization_id` obligatorio si el rol tiene `scope.organization`); `AdminUserManager.php` (`grantOrganization` exige que el rol tenga ese alcance); `AdminUsersPage.tsx` (campo Organización obligatorio) | `DynamicRbacScopeTest::test_new_organization_type_role_works_without_code_changes`, `UserAdministrationTest::test_manager_can_be_created_with_an_active_organization` (aprobadas) | En **Usuarios**, elegir Encargado: el campo Organización es obligatorio; sin él, el backend responde 422. |

Migraciones: `2026_12_08_000005_add_rbac_scope_permissions.php`.
Observación: el documento habla de "supervisores", rol que no existía. Se creó **Supervisor** como rol editable desde el panel. En bases existentes (Supabase) lo crea la migración `000005`; en una instalación desde cero lo crea `RolePermissionSeeder` con `PermissionCatalog::SUPERVISOR_PERMISSIONS`, solo si no existe, para no deshacer los ajustes hechos en el panel. `Base_de_datos.sql` ya lo incluye.

### CR-02. Cambio obligatorio de contraseña

| Casilla | Estado | Archivos | Prueba | Comprobación manual |
| --- | --- | --- | --- | --- |
| Columna `must_change_password`, activada al crear o restablecer | Cumple | Migración `2026_12_08_000001`; `UserController.php:111` (`mustChangePassword: true` al crear); `UserController.php:143` y `AdminUserManager.php:118` (`resetPassword`, nuevo endpoint `PUT /api/users/{user}/password`, `routes/api.php:64`); `frontend/src/admin/PasswordResetPanel.tsx` | `AccessControlChangesTest::test_new_account_is_blocked_until_it_sets_a_secure_password`, `test_password_reset_by_administration_forces_a_new_change` (aprobadas) | En **Usuarios > Editar**, usar **Restablecer contraseña**. La persona debe cambiarla al volver a ingresar. |
| Contraseña segura en el primer inicio (largo, mayúsculas, minúsculas, número, símbolo, distinta de la anterior) | Cumple | `AuthController.php:139-140` (`min(12)->mixedCase()->numbers()->symbols()`, `different:current_password`); `AuthController.php:103` (misma regla en el restablecimiento por correo); `ChangePasswordPage.tsx` | `AccessControlChangesTest::test_new_account_is_blocked_until_it_sets_a_secure_password`, `AuthTest::test_reset_password_requires_a_secure_password` (aprobadas) | Ingresar con una cuenta nueva: aparece **Cambia tu contraseña**. Probar una sin símbolo o igual a la actual: se rechaza. |
| Bloqueo de frontend y de todos los endpoints salvo cambiar contraseña y cerrar sesión | Cumple | `app/Http/Middleware/EnsurePasswordChanged.php` (solo `api/me`, `api/logout` y `api/password`); `routes/api.php:33`; `frontend/src/auth/ProtectedRoute.tsx` | Mismas pruebas: `/api/campaigns` y `/api/portal/...` responden 403 con `password_change_required` | Con la cuenta pendiente, abrir cualquier ruta: siempre vuelve a la pantalla de cambio. |

Migraciones: `2026_12_08_000001_add_must_change_password_to_users_table.php`.

### CR-03. Roles dinámicos (RBAC)

| Casilla | Estado | Archivos | Prueba | Comprobación manual |
| --- | --- | --- | --- | --- |
| Sin restricciones rígidas por nombre de rol; uso de permisos | Cumple | Se reemplazaron las comprobaciones fijas de rol del backend (39 líneas con `hasRole` de Administrador, Encargado, Entregador o Coordinador) por permisos (`reports.municipal`, `toys.catalog.manage`, `organizations.manage`, `campaign_registrations.review`, `campaign_registrations.rejection.review`, `users.update`, `users.deactivate`, `permissions.manage`) en 11 controladores, 4 servicios, el modelo `User` y `AppServiceProvider`. El alcance usa `scope.organization` y `scope.delivery_point` (`PermissionCatalog.php:14-19`, `User.php:65-125`, `AppServiceProvider.php`). En el frontend se eliminaron las comparaciones `roles.includes('Administrador'/'Entregador')` (`App.tsx`, `DeliveriesPage.tsx`, `ReportsHub.tsx`, `OperationalStockPage.tsx`, `CampaignPages.tsx`, `registrationActions.ts`, `AdminUsersPage.tsx`) | `DynamicRbacScopeTest::test_base_roles_carry_scope_permissions_instead_of_hard_coded_names`, `test_municipal_reports_depend_on_permission_not_role_name` (aprobadas) | `grep -rn "hasRole(RoleNames::ADMINISTRATOR" backend/app` solo muestra la protección del último Administrador activo. |
| Crear roles desde el panel | Cumple | `RoleController.php:48` (`store`); `frontend/src/admin/RolesPage.tsx` | `AccessControlChangesTest::test_administrator_can_create_assign_rename_and_delete_a_dynamic_role` (aprobada) | **Roles y permisos > Crear rol**. |
| Asignar y modificar permisos de cada rol | Cumple | `RoleController.php:81` (`syncPermissions`). Ahora los cambios también afectan a los roles con alcance: el portal usa los permisos que realmente tiene el rol (`User::operationalPermissions`) | `DynamicRbacScopeTest::test_permission_changes_in_the_panel_take_effect_for_scoped_roles` (aprobada) | Quitar `campaign_registrations.create` al Encargado: deja de ver **Nueva postulación** y el endpoint responde 403. |
| Incorporar jardines u otras organizaciones sin tocar código | Cumple | Organización de tipo `jardin_infantil` y rol creado en el panel con `scope.organization` | `DynamicRbacScopeTest::test_new_organization_type_role_works_without_code_changes` (aprobada) | Crear el rol "Educadora de jardín" con `scope.organization` y crear una cuenta asociada a un jardín. |

Migraciones: `2026_12_08_000005_add_rbac_scope_permissions.php`.
Excepciones declaradas: se conserva `RoleNames::ADMINISTRATOR` para impedir quitar o desactivar al último Administrador activo (integridad, no autorización), y `RoleNames::COORDINATOR` para el rol histórico no asignable. Los nombres de los roles base se usan como texto descriptivo en `AdminUsersPage.tsx`.

### CR-04. Identificación flexible: RUT o IPE

| Casilla | Estado | Archivos | Prueba | Comprobación manual |
| --- | --- | --- | --- | --- |
| Selector RUT o IPE | Cumple | `frontend/src/campaign/ChildDocumentFields.tsx`, `childDocument.ts`, `RegistrationPortal.tsx`, `CampaignPages.tsx` | `ChildDocumentAndDuplicateTest::test_child_can_be_identified_with_rut_or_ipe_and_each_document_is_validated` (aprobada) | **Inscripciones**: elegir IPE o RUT en el documento del niño. |
| Validación matemática del RUT | Cumple | `backend/app/Support/ChildDocument.php` y `RutProtectionService.php` | Misma prueba | Un RUT con dígito verificador incorrecto se rechaza. |
| Validación alfanumérica del IPE | Cumple | `RutProtectionService.php` (`canonicalizeIpe`: de 5 a 20 letras o números, con al menos un número); `ChildDocument.php` limita el largo a 20 | Misma prueba | Un IPE con símbolos se rechaza. |
| Base de datos, búsquedas, formularios, reportes y exportaciones | Cumple | Migración `000002` (`children.document_type`, HMAC con prefijo por tipo); búsqueda `child_rut`/`child_ipe` (`CampaignRegistrationController.php:296-310`); columna **Tipo de documento** en el reporte y la exportación de inscripciones (`CampaignReporting.php:42`, sin exponer el número); advertencia de identidad en la rendición (`MunicipalAccountability.php:42`) | `ReportingTest` (columnas del reporte), `ChildDocumentAndDuplicateTest` (aprobadas) | **Consultar postulación** por IPE; **Reportes > Reportes y exportación > Inscripciones**: columna Tipo de documento. |

Migraciones: `2026_12_08_000002_add_child_documents_and_duplicate_justification.php`.

### CR-05. Duplicidades justificadas

| Casilla | Estado | Archivos | Prueba | Comprobación manual |
| --- | --- | --- | --- | --- |
| Eliminar el bloqueo automático y la restricción UNIQUE | Cumple | Migración `000002`: `DROP INDEX children_rut_hmac_unique` e índice no único `children_document_hmac_index` | `ChildDocumentAndDuplicateTest::test_registered_child_needs_a_justification_and_stays_observed_until_the_municipality_reviews_it` (aprobada) | Inscribir dos veces al mismo niño. |
| Advertencia si el menor ya está registrado | Cumple | `CampaignRegistrationController.php:218`; aviso en `CampaignPages.tsx` y `RegistrationPortal.tsx` | Misma prueba | Aparece la advertencia y el campo de justificación. |
| Justificación obligatoria | Cumple | `CampaignRegistrationController.php:143` (mínimo 15 caracteres); CHECK `registration_duplicate_justification_check` | Misma prueba | Sin justificación no se puede continuar. |
| Estado "observado" | Cumple | `CampaignRegistrationService.php:95` (`validation_status = observed`) | Misma prueba | La inscripción aparece como Observada. |
| Revisión municipal (aprobar o rechazar) | Cumple | `MunicipalReviewController.php:87`, protegido por `campaign_registrations.review`; `MunicipalReviewPage.tsx` | `ChildDocumentAndDuplicateTest::test_municipality_can_validate_a_justified_registration_that_turns_out_to_be_another_child` (aprobada) | **Validación municipal > Revisar**. |
| Bloqueo de entregas duplicadas | Cumple | Tabla `campaign_effective_awards` y validación en `DeliveryService.php` | `SubsidiaryPickupAndIdScanTest` (la segunda entrega responde 422), `PostgresConcurrencyTest` (aprobadas) | Intentar entregar dos veces: se rechaza. |

Migraciones: `2026_12_08_000002_add_child_documents_and_duplicate_justification.php`.

### CR-06. Escaneo de carnet QR/PDF417

| Casilla | Estado | Archivos | Prueba | Comprobación manual |
| --- | --- | --- | --- | --- |
| Escanear la cédula del adulto responsable | Cumple (código) | `frontend/src/delivery/IdCardScanner.tsx`, botón **Escanear cédula** en `DeliveriesPage.tsx:302` | `SubsidiaryPickupAndIdScanTest::test_the_scanned_id_card_must_match_the_guardian_and_is_kept_as_evidence` (aprobada) | **Entregas > Confirmar entrega > Escanear cédula**. |
| QR (cédula nueva) y PDF417 (antigua), extrayendo el RUN | Cumple | `backend/app/Support/IdCardScan.php:16-52`; `frontend/src/delivery/idCard.ts` | `test_the_run_is_read_from_the_qr_and_the_pdf417_of_the_id_card` (aprobada) | — |
| Resultado como evidencia de la entrega | Cumple | Migración `000003` (`id_scan_format`, `id_scan_sha256`, `id_scanned_at`); comprobante | Misma prueba | El comprobante muestra el formato escaneado. |
| Cámara del teléfono (HTTPS, cámara trasera, vista móvil) e ingreso manual | **Parcial** | `IdCardScanner.tsx` (`facingMode: environment`): usa `BarcodeDetector` cuando el navegador lee PDF417 (Chrome en Android) y, si no, `zxing-wasm` (`zxingIdCardReader.ts`), que lee QR y PDF417 en Safari de iPhone, Chrome de escritorio y Firefox. El `.wasm` se sirve desde la propia aplicación. Campo RUN manual y lector USB | Lectura de PDF417 y QR generados verificada con `zxing-wasm` en Node; sin prueba física | **Pendiente:** probar con la cámara de un teléfono (Android y iPhone) por HTTPS. |

Migraciones: `2026_12_08_000003_add_subsidiary_pickup_and_id_scan_to_deliveries.php`.

### CR-07. Retiro subsidiario sin RUT del tutor

| Casilla | Estado | Archivos | Prueba | Comprobación manual |
| --- | --- | --- | --- | --- |
| Opción "Retiro subsidiario" | Cumple | `DeliveryRecipientType::Subsidiary`; `DeliveriesPage.tsx` (botón **Retiro subsidiario (junta de vecinos)**) | `SubsidiaryPickupAndIdScanTest::test_subsidiary_pickup_requires_justification_a_valid_junta_and_the_representative_signature` (aprobada) | **Entregas**. |
| Entrega cuando el tutor no posee RUN | Cumple | Nueva migración `2026_12_08_000006_allow_guardians_without_run.php` (`guardians.without_run`, RUT opcional con CHECK de coherencia); casilla **No tiene RUN** en `CampaignPages.tsx` y `RegistrationPortal.tsx`; `GuardianRegistrationService.php` (`createWithoutRun`); `DeliveryService.php` (un tutor sin RUN solo puede retirar por esta vía) | `test_a_guardian_without_run_can_register_and_the_child_is_delivered_through_subsidiary_pickup` (aprobada) | Inscribir marcando **No tiene RUN**; en Entregas el apoderado aparece deshabilitado con el aviso "sin RUN: usar retiro subsidiario". |
| Justificación obligatoria | Cumple | Validación de `subsidiary_justification` (mínimo 15) y CHECK en la migración `000003` | Prueba de retiro subsidiario | — |
| Firma electrónica del representante de la JJVV (imagen) | Cumple | Firma dibujada guardada en almacenamiento privado; `representative_signed_at` | Misma prueba | El comprobante enlaza la firma. |
| Identidad del representante, fecha y hora | Cumple | `representative_name`, RUT cifrado y HMAC, `representative_organization_id` (JJVV activa del territorio), `representative_signed_at` | Misma prueba (verifica que el RUT no se guarda en claro) | El comprobante muestra representante, junta y fecha. |

Migraciones: `000003` y `000006`.

### CR-08. Panel analítico y auditoría inmutable

| Casilla | Estado | Archivos | Prueba | Comprobación manual |
| --- | --- | --- | --- | --- |
| Actualización automática de estadísticas | Cumple | `frontend/src/lib/useAutoRefresh.ts` (30 s), usado en `HomeDashboard.tsx:33`, `MunicipalPlanningPage.tsx:144` y `AuditPage.tsx:29` | E2E (pantallas cargan sin estado vacío) | Dejar **Inicio** abierto y registrar una inscripción en otra ventana. |
| Sección de auditoría | Cumple | `frontend/src/admin/AuditPage.tsx`; `routes/api.php:83-84` | `AuditTrailTest::test_audit_page_lists_critical_operations_with_labels_and_only_for_authorized_roles` (aprobada) | **Auditoría**. |
| Registros no modificables ni eliminables | Cumple | No hay endpoints de edición ni borrado; función `protect_activity_logs` y disparadores `activity_logs_immutable` y `activity_logs_no_truncate` (migración `000004`, líneas 14-39) | `AuditTrailTest::test_audit_records_cannot_be_changed_or_deleted` (aprobada) | En psql, `UPDATE activity_logs ...` falla. |
| Operaciones críticas registradas | Cumple | `AuditEvents::CRITICAL`: creación de usuarios, cambios de roles y permisos, duplicidades, retiro subsidiario, cambio de contraseña (`auth.password_changed`) y restablecimiento administrativo (`user.password_reset_by_admin`) | `AuditTrailTest`, `AccessControlChangesTest::test_password_reset_by_administration_forces_a_new_change` (aprobadas) | Marcar **Solo operaciones críticas**. |
| Gráficos territoriales y exportaciones existentes | Cumple | Sin cambios funcionales en `CampaignReporting`, `MunicipalPlanning` ni `MunicipalAccountability` | `ReportingTest` (incluye la rendición municipal), `MunicipalPlanningTest` (aprobadas) | **Reportes**. |

Migraciones: `2026_12_08_000004_make_activity_logs_immutable.php`.

### CR-09. Proyección de futuras compras

| Casilla | Estado | Archivos | Prueba | Comprobación manual |
| --- | --- | --- | --- | --- |
| Datos históricos de campañas anteriores | Cumple | Se reutiliza el modelo `campaigns` (por año). `database/seeders/HistoricalCampaignSeeder.php` crea campañas sintéticas 2021–2023 **solo para bases locales** | `MunicipalProjectionTest::test_synthetic_history_seeder_feeds_the_projection` (aprobada) | `php artisan db:seed --class=HistoricalCampaignSeeder` en una base local. |
| Tasa real de entrega (entregados / inscritos) | Cumple | `MunicipalProjection.php:37, 59` (`delivery_rate`, con entregas efectivas de `campaign_effective_awards`) | `test_projection_uses_history_real_delivery_rates_and_growth` (aprobada) | — |
| Proyección de regalos | Cumple | `MunicipalProjection.php:27-64` (crecimiento observado o manual y margen) | Misma prueba y `test_history_and_growth_can_be_chosen_and_are_validated` (aprobadas) | **Reportes > Proyección de compras**. |
| Clasificación por territorio, edad y sexo | Cumple | `MunicipalProjection.php:47-86` | Misma prueba | — |
| Gráficos y reportes exportables | Cumple | `frontend/src/reporting/ProjectionPage.tsx`; `POST /api/municipal-projection/export` (xlsx, auditado como `projection.exported`) | `test_projection_exports_a_tender_workbook_and_is_audited` (aprobada) | **Exportar** en la pestaña. |

Sin migraciones propias.

## 2.1 Correcciones posteriores a la auditoría (8-dic-2026)

Una auditoría de solo lectura sobre `a6b7a70` encontró seis problemas. Quedaron corregidos así:

| CR | Problema | Corrección | Prueba |
| --- | --- | --- | --- |
| CR-05 | Un duplicado con el **mismo documento** podía marcarse como "distinto", validarse y recibir un segundo regalo | `MunicipalRegistrationReview::decide()` rechaza "distinto" cuando ambos registros tienen el mismo documento, y `blockReason()` también busca entregas efectivas por documento en la campaña | `ChildDocumentAndDuplicateTest::test_same_document_cannot_be_declared_distinct_nor_receive_a_second_gift` |
| CR-01 | El Supervisor no podía crear un Encargado desde la interfaz (403 en `GET /api/organizations`, que exigía `sectors.manage`) | La ruta sale del grupo `sectors.manage`; el controlador sigue exigiendo `organizations.manage`, que el Supervisor tiene | `DynamicRbacScopeTest::test_supervisor_can_list_organizations_to_create_territorial_accounts` |
| CR-01 | Una cuenta territorial podía quedar sin organización al cambiarle el rol o quitarle la última | `PUT /api/users/{id}/roles` exige `organization_id` al pasar a un rol territorial sin organización y la asocia en la misma transacción; quitar la última organización de una cuenta territorial activa responde 422. El formulario pide la organización al cambiar el rol | `DynamicRbacScopeTest::test_territorial_account_cannot_be_left_without_organization` |
| CR-03 | Los permisos de un rol con alcance que no tienen efecto se guardaban sin aviso, y la pantalla de roles no mostraba los alcances ni cinco permisos | `PermissionCatalog::ineffectiveFor()`; la API devuelve `ineffective_permissions` y **Roles y permisos** muestra el aviso. La pantalla ahora incluye los alcances, `organizations.manage`, `campaign_registrations.review`, `reports.municipal`, `toys.catalog.manage` y `deliveries.void` | `DynamicRbacScopeTest::test_roles_report_permissions_without_effect_because_of_their_scope` |
| CR-08 | El rol de la aplicación podía activar `nsm.audit_maintenance` y alterar la auditoría, y podía borrar el actor de un registro | Migración `2026_12_08_000007`: el mantenimiento solo vale para el dueño de la tabla, y el actor solo queda en NULL si su usuario ya no existe. En Supabase además se quita `UPDATE`, `DELETE` y `TRUNCATE` al rol `nsm_academica_runtime` | `AuditTrailTest::test_actor_cannot_be_erased_while_the_user_exists`, `test_maintenance_mode_does_not_work_for_a_role_that_does_not_own_the_table` |
| — | Anular entregas dependía de `audit.view`, que tiene el Supervisor | Permiso nuevo `deliveries.void` (Administrador y Coordinador) para solicitar y aprobar anulaciones | `AuditTrailTest::test_voiding_deliveries_needs_its_own_permission_not_audit_access` |

Se ajustaron dos pruebas anteriores que dejaban una cuenta territorial sin organización (`AccessControlChangesTest` y `MunicipalOrganizationTest`).

## 3. Tareas adicionales

| Tarea | Estado | Documento |
| --- | --- | --- |
| `Base_de_datos.sql` completo y actualizado | Cumple | `docs/evaluacion-final/cierre-final/Base_de_datos.sql` (copia versionada) y `entrega-final/EntregaFinal_Saavedra_Castro_TIHI43/01_Sistema/Base_de_datos.sql`. Generado con `scripts/docs/Build-BaseDatosSql.ps1` desde las migraciones `000001` a `000007`; contiene 48 tablas, 42 migraciones registradas, 5 roles (incluido Supervisor) y 38 permisos (incluido `deliveries.void`). |
| Modelo relacional actualizado | Cumple | `docs/evaluacion-final/cierre-final/Modelo_de_datos.pdf`, `docs/evaluacion-final/evidencias/modelo/` (8 diagramas, 48 tablas, 419 columnas, 89 FK) |
| Informe final y manual de usuario | Cumple | `entrega-final/.../02_Informe_Final/Informe_Final.docx` y `.pdf` (72 páginas; nueva sección 5.3 con la Tabla 6 de CR-01 a CR-09, manual por rol y cifras de pruebas actualizadas); `docs/manual-usuario.md` (sección "Cambios CR-01 a CR-09" y retiro subsidiario paso a paso) |
| Pruebas y evidencias | Cumple | `docs/evaluacion-final/evidencias/cr/phpunit-resultado.txt`, `docs/evaluacion-final/evidencias/cr/e2e-resultado.txt`, capturas E2E en `docs/evaluacion-final/evidencias/e2e/capturas/` (incluye `05-cambio-obligatorio-contrasena.png`, `11b-roles-permisos-*.png`, `11c-auditoria-*.png`, `15b-reportes-proyeccion-*.png`) y capturas de consola P1–P8 en `docs/evaluacion-final/evidencias/informe/pruebas/` |
| Plan de mantenimiento | Cumple | `docs/plan-mantenimiento.md` |
| Despliegue en la nube | Cumple | Render con la base en Supabase. Ver sección 4. |
| Repositorio GitHub | Cumple | Ver sección 4. |
| Material de defensa | Cumple | `docs/evaluacion-final/cierre-final/guion-defensa-cr.md` (guion y demostración por CR) |

## 4. Despliegue y repositorio

- **Render:** el servicio está publicado en https://navidad-solidaria-municipal.onrender.com (8 de diciembre de 2026), construido con el `Dockerfile` del repositorio. La ruta `/up` responde 200.
- **Supabase:** como el rol de la aplicación (`nsm_academica_runtime`) no puede alterar tablas, el equipo ejecutó en el SQL Editor, con el rol `postgres` y en este orden, tres scripts:
  1. `deploy/supabase-migraciones-cr01-cr09.sql` (migraciones `000001` a `000004`).
  2. `deploy/supabase-migraciones-cr03-cr07-complemento.sql` (migraciones `000005` y `000006`).
  3. `deploy/supabase-migraciones-anulaciones-auditoria.sql` (migración `000007`: permiso `deliveries.void` y auditoría endurecida).

  Los dos primeros se probaron antes en local partiendo del estado anterior a los CR y dejaron el mismo esquema que las migraciones de Laravel. Cada script corre en una sola transacción.
- **Verificación en producción (8-dic-2026):** con la cuenta de Administrador se comprobó que existen el rol Supervisor, los permisos de alcance, los permisos nuevos y `deliveries.void`. Se creó una cuenta ficticia de Entregador (`@example.test`): al iniciar sesión el sistema exigió cambiar la contraseña, bloqueó los demás endpoints hasta hacerlo, rechazó una contraseña sin símbolo y otra igual a la temporal, y registró `user.created` y `auth.password_changed` en la auditoría (CR-02). Al terminar, la cuenta quedó desactivada.
- **GitHub:** el repositorio `https://github.com/davidsaave/navidad-solidaria-municipal-miercoles` existe y es el remoto `origin` de esta carpeta. `master` está publicado en GitHub. Los commits no mencionan herramientas de IA.

## 5. Resultado completo de las pruebas

| Batería | Comando | Resultado observado (8-dic-2026) |
| --- | --- | --- |
| PHPUnit (backend) | `scripts/test/Run-DisposableTests.ps1` | **197 aprobadas, 0 fallidas, 2.706 aserciones** (8-dic, tras las correcciones de la auditoría) |
| E2E (Chrome, escritorio y móvil) | `scripts/test/Run-E2E.ps1` | **68 aprobadas, 0 fallidas** (8-dic, sobre `cc36855`) |
| Estilo PHP | `php vendor/bin/pint --test` | Correcto |
| Tipos y lint del frontend | `npx tsc -b`, `npx oxlint` | Sin errores |
| SQL para Supabase | Prueba local de ambos scripts | Código 0; esquema equivalente |
| Resistencia en local (50 sesiones, 30 min) | `scripts/test/resistencia.mjs` contra 8 procesos PHP y PostgreSQL local, con 200 inscripciones ficticias | **50/50 sesiones abiertas, 0 perdidas; 15.894 peticiones, 0 errores (todas 200); mediana 139 ms, p95 248 ms, máximo 944 ms** (8-dic). Detalle en `evidencias/rendimiento/resistencia-local-50-sesiones-30-min-20261208-1625.json` |

Pruebas nuevas o ampliadas en esta etapa: `DynamicRbacScopeTest` (5 pruebas), `AccessControlChangesTest::test_password_reset_by_administration_forces_a_new_change`, `AuthTest::test_reset_password_requires_a_secure_password`, `SubsidiaryPickupAndIdScanTest::test_a_guardian_without_run_can_register_and_the_child_is_delivered_through_subsidiary_pickup`, y ajustes en `UserAdministrationTest`, `RegistrationRejectionTest` y `ReportingTest` por las nuevas reglas.

## 6. Pendientes y riesgos

1. **Despliegue y migraciones:** hechos y verificados (sección 4). En futuras migraciones, después de aplicar el SQL hay que reiniciar el backend o ejecutar `php artisan permission:cache-reset`.
2. **Push:** hecho. Las correcciones de la sección 2.1 están en `master` y en GitHub.
3. **Consulta sin cabecera JSON:** `GET /api/me` sin `Accept: application/json` responde 500 en lugar de 401, porque Laravel intenta redirigir a una ruta `login` que no existe. La aplicación React siempre envía esa cabecera, así que no afecta el uso normal.
4. **CR-06 con un dispositivo físico:** falta comprobar la lectura de una cédula real (QR de la cédula nueva y PDF417 de la antigua) con la cámara de un teléfono, por HTTPS. La lectura solo se verificó con códigos generados; desde la incorporación de `zxing-wasm`, el PDF417 también se lee en iPhone.
5. **Prueba de resistencia:** la prueba de 30 minutos con 50 sesiones simultáneas se ejecutó en local y aprobó sin errores (sección 5): demuestra que la aplicación y la base de datos sostienen esa carga. Falta repetirla contra el despliegue en Render, porque la prueba local no incluye la red, el plan gratuito de Render ni Supabase en Virginia. Se ejecuta con `scripts/test/Run-Resistencia.ps1`, que pide la contraseña sin mostrarla.
6. **Validación con la Municipalidad:** el sistema no se ha validado con la Municipalidad de San Joaquín ni con usuarios reales. Los CR se comprobaron con pruebas automáticas y recorridos del equipo.
7. **Datos de las evidencias:** todas las evidencias académicas usan datos sintéticos. Ningún nombre, RUT, IPE, teléfono ni dirección corresponde a personas reales. La carga de demostración en Supabase (200 inscripciones, 75 entregas, capturas en `evidencias/demo-supabase/`) también es ficticia.
8. **Datos históricos de CR-09:** son sintéticos. Para una licitación real hay que cargar las campañas reales de años anteriores.
9. **Prueba de volumen** `ReportingTest::test_detailed_xlsx_exports_all_volume_boundaries_in_stable_order`: roza el límite de 60 s por consulta. El 8-dic falló algunas veces por tiempo límite, también sin los cambios de ese día, y aprobó en las corridas posteriores, incluida la final de 197 pruebas. Depende de la carga del equipo: si falla, repetirla con el equipo libre antes de concluir que hay un error.
10. **Riesgo de seguridad conocido:** la `APP_KEY` académica (bóveda DPAPI) quedó pendiente de rotación después de la defensa, por decisión del equipo.
11. **ZIP de entrega:** `Navidad-Solidaria-Municipal.zip` se genera desde un commit, así que hay que regenerarlo después del commit final, junto con `EntregaFinal_Saavedra_Castro_TIHI43.zip`, y subirlo al AAI.
