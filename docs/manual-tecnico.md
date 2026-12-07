# Manual técnico

## Arquitectura y responsabilidades

![Arquitectura de la aplicación](diagramas/arquitectura-d6.svg)

React 19 y TypeScript implementan la SPA. Bootstrap 5.3 proporciona los componentes visuales y Vite sirve el entorno de desarrollo y genera el build. Laravel 13 expone la API REST JSON. Los controladores validan y autorizan las solicitudes. Los servicios concentran reglas de negocio y Eloquent accede a PostgreSQL. Supabase es el destino remoto previsto y PostgreSQL 17 local sustenta la demostración. El navegador se comunica con Laravel.

| Directorio | Contenido |
| --- | --- |
| frontend/src | Vistas, rutas React, autenticación, portal y cliente API. |
| frontend/tests | Arnés Chrome y escenarios C1–C5, D5.3 y D5.4. |
| backend/routes | Rutas HTTP y definición de consola. |
| backend/app | Controladores, modelos Eloquent, servicios, permisos y comandos. |
| backend/config | Entorno, sesión, conexiones, Sanctum, permisos y archivos. |
| backend/database | Migraciones, seeders y factories. |
| backend/tests | Pruebas unitarias, funcionales y auxiliares de concurrencia. |
| scripts/demo | Preparación, arranque, credenciales DPAPI, respaldo, validación y detención. |

## Sesión, permisos y layout

La SPA obtiene la cookie CSRF y envía credenciales a Laravel. Sanctum habilita la sesión stateful de orígenes configurados. Laravel verifica credenciales, actividad, aprobación individual y vigencia, regenera la sesión y conserva su generación. Al cerrar sesión la invalida. Spatie Permission aplica roles y permisos del guard web. Las rutas y servicios comprueban el acceso, incluso cuando se llama directamente a la API.

React elige el layout con usesRegistrationPortal y los permisos efectivos. El administrador entra al panel general. Una cuenta restringida ve solo las acciones de postulación habilitadas. Las tres capacidades son campaign_registrations.create, campaign_registrations.view y campaign_registrations.rejection.request. La revisión de rechazos exige permiso campaign_registrations.rejection.review y rol Administrador. La consulta y el rechazo del portal aplican alcance del titular. Cambios de acceso relevantes invalidan la elegibilidad o sesión.

## Reglas, seguridad y concurrencia

- Las campañas siguen transiciones de estado. La inscripción exige campaña abierta, sector y punto válidos, edad de 0 a 10 años calculada a la fecha de inicio de la campaña y datos del apoderado. La edad recomendada de los juguetes es una regla aparte: admite de 1 a 10 años o quedar vacía, y un juguete sin edad mínima puede asignarse a niños de cualquier edad, incluidos los menores de un año. El backend normaliza RUT y controla duplicidad. Una solicitud de rechazo exige una inscripción propia elegible sin asignación vigente. Solo una resolución administrativa queda registrada por solicitud, sin ajuste automático de inventario.
- El inventario separa físico, reservado y disponible por juguete y punto. La asignación reserva, la entrega consume y las recepciones parciales agregan solo lo recibido. Los servicios de compra comprueban cantidades, referencias y montos. PostgreSQL refuerza integridad mediante claves, unicidad y restricciones. Transacciones y bloqueos protegen concurrencia en inventario, compras, autorizaciones y entrega.
- Laravel devuelve JSON en rutas API. Los códigos habituales incluyen 401 para autenticación, 403 para permisos, 404 para recursos ausentes, 409 para conflictos, 422 para validación y 429 para límites. Consulta el catálogo por ruta para identificar middleware y controlador.
- Los servicios de protección de RUT, cifrado y evidencia limitan la exposición de datos. Los archivos privados se sirven por flujos autorizados y se respaldan junto con su referencia SQL. ActivityLogger registra eventos operativos y administrativos. Protege claves, archivos y auditoría fuera del navegador.
- La administración institucional verifica destino, expediente firmado y vigencia. La recuperación usa app:admin:recover y la conciliación app:admin:reconcile-authorizations. El diario independiente protege el consumo fuera de PostgreSQL. El testigo monotónico se ensayó separadamente. Su custodia y separación de dominios de restauración en infraestructura real siguen pendientes.

## Modelo de datos

![Diagrama entidad-relación de los flujos principales](diagramas/entidad-relacion-d6.svg)

El diagrama resume relaciones principales. El diccionario recoge las columnas observadas en PostgreSQL y señala las obligatorias con un asterisco. El apéndice de restricciones enumera claves primarias, foráneas, unicidad y comprobaciones del catálogo; los índices y sus predicados deben revisarse en las migraciones.

### Diccionario de las 42 tablas

| Tabla | Columnas y tipo |
| --- | --- |
| `activity_logs` | `id`* · bigint, `actor_user_id` · bigint, `event`* · character varying, `subject_type` · character varying, `subject_id` · bigint, `metadata` · json, `created_at`* · timestamp with time zone |
| `administration_installation` | `singleton`* · boolean, `installation_id`* · uuid, `environment`* · character varying, `state`* · character varying |
| `cache` | `key`* · character varying, `value`* · text, `expiration`* · bigint |
| `cache_locks` | `key`* · character varying, `owner`* · character varying, `expiration`* · bigint |
| `campaign_code_counters` | `campaign_id`* · bigint, `last_number`* · integer, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone |
| `campaign_registrations` | `id`* · bigint, `campaign_id`* · bigint, `child_id`* · bigint, `delivery_point_id`* · bigint, `sequence_number`* · integer, `code`* · character varying, `status`* · character varying, `registered_at`* · timestamp with time zone, `cancelled_at` · timestamp with time zone, `cancellation_reason` · character varying, `created_by` · bigint, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone |
| `campaigns` | `id`* · bigint, `name`* · character varying, `year`* · smallint, `starts_on` · date, `ends_on` · date, `status`* · character varying, `created_by` · bigint, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone, `description` · text |
| `child_guardians` | `id`* · bigint, `child_id`* · bigint, `guardian_id`* · bigint, `relationship`* · character varying, `is_primary`* · boolean, `authorized_to_collect`* · boolean, `ended_at` · timestamp with time zone, `created_by` · bigint, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone |
| `children` | `id`* · bigint, `first_name`* · character varying, `last_name`* · character varying, `second_last_name` · character varying, `birth_date`* · date, `rut_ciphertext` · text, `rut_hmac` · character, `status`* · character varying, `duplicate_review_status`* · character varying, `duplicate_reviewed_by` · bigint, `possible_duplicate_of` · bigint, `duplicate_reviewed_at` · timestamp with time zone, `created_by` · bigint, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone, `sex` · character varying, `address` · character varying, `sector_id` · bigint, `observations` · text |
| `deliveries` | `id`* · bigint, `campaign_registration_id`* · bigint, `child_id`* · bigint, `status`* · character varying, `recipient_type`* · character varying, `receiver_guardian_id` · bigint, `receiver_guardian_link_id` · bigint, `delivery_authorization_id` · bigint, `recipient_name_snapshot`* · character varying, `delivered_by`* · bigint, `delivered_at`* · timestamp with time zone, `voided_by` · bigint, `void_approved_by` · bigint, `voided_at` · timestamp with time zone, `void_reason` · character varying, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone |
| `delivery_authorizations` | `id`* · bigint, `campaign_registration_id`* · bigint, `authorizing_guardian_id`* · bigint, `method`* · character varying, `authorized_person_name`* · character varying, `code_hmac` · character, `authorized_person_rut_ciphertext`* · text, `authorized_person_rut_hmac`* · character, `failed_attempts`* · smallint, `expires_at` · timestamp with time zone, `locked_at` · timestamp with time zone, `consumed_at` · timestamp with time zone, `documented_by` · bigint, `documented_at` · timestamp with time zone, `documentation_reference` · character varying, `issued_by`* · bigint, `revoked_at` · timestamp with time zone, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone |
| `delivery_evidence` | `id`* · bigint, `delivery_id`* · bigint, `storage_key`* · character varying, `sha256`* · character, `mime_type`* · character varying, `size_bytes`* · integer, `uploaded_by`* · bigint, `created_at`* · timestamp with time zone |
| `delivery_items` | `id`* · bigint, `delivery_id`* · bigint, `campaign_registration_id`* · bigint, `toy_assignment_id`* · bigint, `quantity`* · integer, `toy_name_snapshot`* · character varying, `toy_sku_snapshot`* · character varying, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone |
| `delivery_points` | `id`* · bigint, `sector_id`* · bigint, `code`* · character varying, `name`* · character varying, `address` · character varying, `is_active`* · boolean, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone |
| `delivery_receipts` | `id`* · bigint, `delivery_id`* · bigint, `receipt_uuid`* · uuid, `registration_code_snapshot`* · character varying, `child_name_snapshot`* · character varying, `recipient_name_snapshot`* · character varying, `recipient_type`* · character varying, `staff_name_snapshot`* · character varying, `delivered_at`* · timestamp with time zone, `items_snapshot`* · jsonb, `signature_storage_key` · text, `signature_mime_type` · character varying, `signature_sha256` · character, `created_by`* · bigint, `created_at`* · timestamp with time zone |
| `failed_jobs` | `id`* · bigint, `uuid`* · character varying, `connection`* · text, `queue`* · text, `payload`* · text, `exception`* · text, `failed_at`* · timestamp without time zone |
| `guardians` | `id`* · bigint, `first_name`* · character varying, `last_name`* · character varying, `second_last_name` · character varying, `rut_ciphertext`* · text, `rut_hmac`* · character, `phone_ciphertext` · text, `email_ciphertext` · text, `is_active`* · boolean, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone |
| `institutional_admin_authorizations` | `id`* · uuid, `user_id`* · bigint, `operation`* · character varying, `key_id`* · character varying, `identity_reference`* · character varying, `reason`* · character varying, `payload_sha256`* · character, `issued_at`* · timestamp with time zone, `authorization_expires_at`* · timestamp with time zone, `consumed_at`* · timestamp with time zone |
| `inventory_balances` | `id`* · bigint, `toy_id`* · bigint, `delivery_point_id`* · bigint, `on_hand_quantity`* · bigint, `reserved_quantity`* · bigint, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone, `minimum_quantity`* · integer |
| `inventory_movements` | `id`* · bigint, `inventory_balance_id`* · bigint, `movement_type`* · character varying, `on_hand_delta`* · bigint, `reserved_delta`* · bigint, `on_hand_after`* · bigint, `reserved_after`* · bigint, `purchase_receipt_item_id` · bigint, `toy_assignment_id` · bigint, `delivery_id` · bigint, `reversal_of_movement_id` · bigint, `idempotency_key`* · uuid, `reason` · character varying, `created_by`* · bigint, `occurred_at`* · timestamp with time zone |
| `job_batches` | `id`* · character varying, `name`* · character varying, `total_jobs`* · integer, `pending_jobs`* · integer, `failed_jobs`* · integer, `failed_job_ids`* · text, `options` · text, `cancelled_at` · integer, `created_at`* · integer, `finished_at` · integer |
| `jobs` | `id`* · bigint, `queue`* · character varying, `payload`* · text, `attempts`* · smallint, `reserved_at` · integer, `available_at`* · integer, `created_at`* · integer |
| `migrations` | `id`* · integer, `migration`* · character varying, `batch`* · integer |
| `model_has_permissions` | `permission_id`* · bigint, `model_type`* · character varying, `model_id`* · bigint |
| `model_has_roles` | `role_id`* · bigint, `model_type`* · character varying, `model_id`* · bigint |
| `password_reset_tokens` | `email`* · character varying, `token`* · character varying, `created_at` · timestamp without time zone |
| `permissions` | `id`* · bigint, `name`* · character varying, `guard_name`* · character varying, `created_at` · timestamp without time zone, `updated_at` · timestamp without time zone |
| `purchase_items` | `id`* · bigint, `purchase_id`* · bigint, `toy_id`* · bigint, `ordered_quantity`* · integer, `received_quantity`* · integer, `unit_net_price_clp`* · bigint, `vat_rate_basis_points`* · smallint, `unit_vat_clp`* · bigint, `unit_total_clp`* · bigint, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone, `price_basis`* · character varying |
| `purchase_receipt_items` | `id`* · bigint, `purchase_receipt_id`* · bigint, `purchase_item_id`* · bigint, `purchase_id`* · bigint, `quantity`* · integer, `posted_at` · timestamp with time zone, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone |
| `purchase_receipts` | `id`* · bigint, `purchase_id`* · bigint, `delivery_point_id`* · bigint, `received_by`* · bigint, `document_reference` · character varying, `received_at`* · timestamp with time zone, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone |
| `purchases` | `id`* · bigint, `campaign_id`* · bigint, `supplier_id`* · bigint, `created_by`* · bigint, `document_reference` · character varying, `ordered_on` · date, `status`* · character varying, `notes` · text, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone |
| `registration_rejection_requests` | `id`* · bigint, `campaign_registration_id`* · bigint, `requester_id`* · bigint, `reason`* · text, `status`* · character varying, `requested_at`* · timestamp with time zone, `reviewer_id` · bigint, `resolved_at` · timestamp with time zone, `justification` · text |
| `role_has_permissions` | `permission_id`* · bigint, `role_id`* · bigint |
| `roles` | `id`* · bigint, `name`* · character varying, `guard_name`* · character varying, `created_at` · timestamp without time zone, `updated_at` · timestamp without time zone |
| `sectors` | `id`* · bigint, `code`* · character varying, `name`* · character varying, `is_active`* · boolean, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone |
| `sessions` | `id`* · character varying, `user_id` · bigint, `ip_address` · character varying, `user_agent` · text, `payload`* · text, `last_activity`* · integer |
| `suppliers` | `id`* · bigint, `legal_name`* · character varying, `rut_ciphertext` · text, `rut_hmac` · character, `contact_email_ciphertext` · text, `contact_phone_ciphertext` · text, `is_active`* · boolean, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone |
| `toy_assignments` | `id`* · bigint, `campaign_registration_id`* · bigint, `delivery_point_id`* · bigint, `inventory_balance_id`* · bigint, `quantity`* · integer, `status`* · character varying, `assigned_by`* · bigint, `cancelled_by` · bigint, `reserved_at`* · timestamp with time zone, `cancelled_at` · timestamp with time zone, `cancellation_reason` · character varying, `delivered_at` · timestamp with time zone, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone |
| `toy_categories` | `id`* · bigint, `parent_id` · bigint, `name`* · character varying, `description` · character varying, `is_active`* · boolean, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone |
| `toys` | `id`* · bigint, `toy_category_id`* · bigint, `sku`* · character varying, `name`* · character varying, `description` · character varying, `recommended_age_min` · smallint, `recommended_age_max` · smallint, `is_active`* · boolean, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone, `recommended_sex`* · character varying, `unit_cost` · numeric, `photo_path` · character varying |
| `user_activation_approvals` | `id`* · bigint, `user_id`* · bigint, `approved_by` · bigint, `identity_fingerprint`* · character, `reference`* · character varying, `expires_at`* · timestamp with time zone, `revoked_at` · timestamp with time zone, `created_at` · timestamp with time zone, `updated_at` · timestamp with time zone, `institutional_authorization_id` · uuid |
| `users` | `id`* · bigint, `name`* · character varying, `email`* · character varying, `email_verified_at` · timestamp without time zone, `password`* · character varying, `remember_token` · character varying, `created_at` · timestamp without time zone, `updated_at` · timestamp without time zone, `is_active`* · boolean, `activation_review_required`* · boolean, `session_generation`* · bigint |

### Restricciones del esquema

#### activity_logs

- `activity_logs_actor_user_id_foreign` `FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL`
- `activity_logs_pkey` `PRIMARY KEY (id)`

#### administration_installation

- `administration_installation_installation_id_unique` `UNIQUE (installation_id)`
- `administration_installation_pkey` `PRIMARY KEY (singleton)`
- `administration_installation_state_check` `CHECK ((singleton AND ((state)::text = ANY ((ARRAY['initial'::character varying, 'established'::character varying])::text[]))))`

#### cache

- `cache_pkey` `PRIMARY KEY (key)`

#### cache_locks

- `cache_locks_pkey` `PRIMARY KEY (key)`

#### campaign_code_counters

- `campaign_code_counter_number_check` `CHECK ((last_number >= 0))`
- `campaign_code_counters_campaign_id_foreign` `FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE`
- `campaign_code_counters_pkey` `PRIMARY KEY (campaign_id)`

#### campaign_registrations

- `campaign_registration_cancel_check` `CHECK (((((status)::text = 'anulado'::text) AND (cancelled_at IS NOT NULL) AND (cancellation_reason IS NOT NULL) AND (length(btrim((cancellation_reason)::text)) > 0)) OR (((status)::text <> 'anulado'::text) AND (cancelled_at IS NULL) AND (cancellation_reason IS NULL))))`
- `campaign_registration_sequence_check` `CHECK ((sequence_number > 0))`
- `campaign_registrations_campaign_id_child_id_unique` `UNIQUE (campaign_id, child_id)`
- `campaign_registrations_campaign_id_foreign` `FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE RESTRICT`
- `campaign_registrations_campaign_id_sequence_number_unique` `UNIQUE (campaign_id, sequence_number)`
- `campaign_registrations_child_id_foreign` `FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE RESTRICT`
- `campaign_registrations_code_unique` `UNIQUE (code)`
- `campaign_registrations_created_by_foreign` `FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT`
- `campaign_registrations_delivery_point_id_foreign` `FOREIGN KEY (delivery_point_id) REFERENCES delivery_points(id) ON DELETE RESTRICT`
- `campaign_registrations_id_child_id_unique` `UNIQUE (id, child_id)`
- `campaign_registrations_id_delivery_point_id_unique` `UNIQUE (id, delivery_point_id)`
- `campaign_registrations_pkey` `PRIMARY KEY (id)`
- `campaign_registrations_status_check` `CHECK (((status)::text = ANY ((ARRAY['registrado'::character varying, 'juguete_asignado'::character varying, 'entregado'::character varying, 'anulado'::character varying])::text[])))`

#### campaigns

- `campaigns_created_by_foreign` `FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT`
- `campaigns_dates_check` `CHECK (((starts_on IS NULL) OR (ends_on IS NULL) OR (ends_on >= starts_on)))`
- `campaigns_pkey` `PRIMARY KEY (id)`
- `campaigns_status_check` `CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'open'::character varying, 'closed'::character varying, 'archived'::character varying])::text[])))`
- `campaigns_year_check` `CHECK (((year >= 2000) AND (year <= 9999)))`
- `campaigns_year_unique` `UNIQUE (year)`

#### child_guardians

- `child_guardians_child_id_foreign` `FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE RESTRICT`
- `child_guardians_created_by_foreign` `FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT`
- `child_guardians_guardian_id_foreign` `FOREIGN KEY (guardian_id) REFERENCES guardians(id) ON DELETE RESTRICT`
- `child_guardians_id_child_id_guardian_id_unique` `UNIQUE (id, child_id, guardian_id)`
- `child_guardians_pkey` `PRIMARY KEY (id)`

#### children

- `children_created_by_foreign` `FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT`
- `children_duplicate_review_status_check` `CHECK (((duplicate_review_status)::text = ANY ((ARRAY['no_aplica'::character varying, 'pendiente'::character varying, 'no_duplicado'::character varying, 'duplicado_confirmado'::character varying])::text[])))`
- `children_duplicate_reviewed_by_foreign` `FOREIGN KEY (duplicate_reviewed_by) REFERENCES users(id) ON DELETE RESTRICT`
- `children_id_birth_date_unique` `UNIQUE (id, birth_date)`
- `children_pkey` `PRIMARY KEY (id)`
- `children_possible_duplicate_of_foreign` `FOREIGN KEY (possible_duplicate_of) REFERENCES children(id) ON DELETE RESTRICT`
- `children_rut_hmac_check` `CHECK (((rut_hmac IS NULL) OR (rut_hmac ~ '^[0-9a-f]{64}

Consulta [seguridad y mantenimiento](manual-seguridad-mantenimiento.md) y el [informe de entrega](entrega-final-d6.md).
::text)))`
- `children_rut_pair_check` `CHECK (((rut_ciphertext IS NULL) = (rut_hmac IS NULL)))`
- `children_sector_id_foreign` `FOREIGN KEY (sector_id) REFERENCES sectors(id) ON DELETE RESTRICT`
- `children_status_check` `CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'archived'::character varying])::text[])))`

#### deliveries

- `deliveries_authorization_registration_fk` `FOREIGN KEY (delivery_authorization_id, campaign_registration_id) REFERENCES delivery_authorizations(id, campaign_registration_id) ON DELETE RESTRICT`
- `deliveries_campaign_registration_id_foreign` `FOREIGN KEY (campaign_registration_id) REFERENCES campaign_registrations(id) ON DELETE RESTRICT`
- `deliveries_delivered_by_foreign` `FOREIGN KEY (delivered_by) REFERENCES users(id) ON DELETE RESTRICT`
- `deliveries_delivery_authorization_id_foreign` `FOREIGN KEY (delivery_authorization_id) REFERENCES delivery_authorizations(id) ON DELETE RESTRICT`
- `deliveries_delivery_authorization_id_unique` `UNIQUE (delivery_authorization_id)`
- `deliveries_guardian_link_fk` `FOREIGN KEY (receiver_guardian_link_id, child_id, receiver_guardian_id) REFERENCES child_guardians(id, child_id, guardian_id) ON DELETE RESTRICT`
- `deliveries_id_campaign_registration_id_unique` `UNIQUE (id, campaign_registration_id)`
- `deliveries_pkey` `PRIMARY KEY (id)`
- `deliveries_receiver_guardian_id_foreign` `FOREIGN KEY (receiver_guardian_id) REFERENCES guardians(id) ON DELETE RESTRICT`
- `deliveries_recipient_fields_check` `CHECK (((((recipient_type)::text = 'apoderado'::text) AND (receiver_guardian_id IS NOT NULL) AND (receiver_guardian_link_id IS NOT NULL) AND (delivery_authorization_id IS NULL)) OR (((recipient_type)::text = 'tercero_autorizado'::text) AND (receiver_guardian_id IS NULL) AND (receiver_guardian_link_id IS NULL) AND (delivery_authorization_id IS NOT NULL))))`
- `deliveries_recipient_type_check` `CHECK (((recipient_type)::text = ANY ((ARRAY['apoderado'::character varying, 'tercero_autorizado'::character varying])::text[])))`
- `deliveries_registration_child_fk` `FOREIGN KEY (campaign_registration_id, child_id) REFERENCES campaign_registrations(id, child_id) ON DELETE RESTRICT`
- `deliveries_status_check` `CHECK (((status)::text = ANY ((ARRAY['entregada'::character varying, 'anulada'::character varying])::text[])))`
- `deliveries_void_approved_by_foreign` `FOREIGN KEY (void_approved_by) REFERENCES users(id) ON DELETE RESTRICT`
- `deliveries_void_fields_check` `CHECK (((((status)::text = 'entregada'::text) AND (voided_at IS NULL) AND (voided_by IS NULL) AND (void_approved_by IS NULL) AND (void_reason IS NULL)) OR (((status)::text = 'anulada'::text) AND (voided_at IS NOT NULL) AND (voided_by IS NOT NULL) AND (void_approved_by IS NOT NULL) AND (void_reason IS NOT NULL) AND (length(btrim((void_reason)::text)) > 0) AND (voided_by <> void_approved_by))))`
- `deliveries_voided_by_foreign` `FOREIGN KEY (voided_by) REFERENCES users(id) ON DELETE RESTRICT`
- `delivery_recipient_snapshot_check` `CHECK (((recipient_name_snapshot IS NOT NULL) AND (length(btrim((recipient_name_snapshot)::text)) > 0)))`

#### delivery_authorizations

- `delivery_authorization_attempts_check` `CHECK (((failed_attempts >= 0) AND (failed_attempts <= 5)))`
- `delivery_authorizations_authorizing_guardian_id_foreign` `FOREIGN KEY (authorizing_guardian_id) REFERENCES guardians(id) ON DELETE RESTRICT`
- `delivery_authorizations_campaign_registration_id_foreign` `FOREIGN KEY (campaign_registration_id) REFERENCES campaign_registrations(id) ON DELETE RESTRICT`
- `delivery_authorizations_code_hmac_unique` `UNIQUE (code_hmac)`
- `delivery_authorizations_documented_by_foreign` `FOREIGN KEY (documented_by) REFERENCES users(id) ON DELETE RESTRICT`
- `delivery_authorizations_id_campaign_registration_id_unique` `UNIQUE (id, campaign_registration_id)`
- `delivery_authorizations_issued_by_foreign` `FOREIGN KEY (issued_by) REFERENCES users(id) ON DELETE RESTRICT`
- `delivery_authorizations_method_check` `CHECK (((method)::text = ANY ((ARRAY['codigo_unico'::character varying, 'presencial'::character varying])::text[])))`
- `delivery_authorizations_method_fields_check` `CHECK (((length(btrim((authorized_person_name)::text)) > 0) AND ((((method)::text = 'codigo_unico'::text) AND (expires_at IS NOT NULL) AND (documented_by IS NULL) AND (documented_at IS NULL) AND (((revoked_at IS NULL) AND (consumed_at IS NULL) AND (locked_at IS NULL) AND (code_hmac IS NOT NULL)) OR (((revoked_at IS NOT NULL) OR (consumed_at IS NOT NULL) OR (locked_at IS NOT NULL)) AND (code_hmac IS NULL)))) OR (((method)::text = 'presencial'::text) AND (code_hmac IS NULL) AND (expires_at IS NULL) AND (documented_by IS NOT NULL) AND (documented_at IS NOT NULL) AND (documentation_reference IS NOT NULL) AND (length(btrim((documentation_reference)::text)) > 0))) AND ((code_hmac IS NULL) OR (code_hmac ~ '^[0-9a-f]{64}

Consulta [seguridad y mantenimiento](manual-seguridad-mantenimiento.md) y el [informe de entrega](entrega-final-d6.md).
::text))))`
- `delivery_authorizations_person_rut_check` `CHECK (((authorized_person_rut_ciphertext IS NOT NULL) AND (authorized_person_rut_hmac ~ '^[0-9a-f]{64}

Consulta [seguridad y mantenimiento](manual-seguridad-mantenimiento.md) y el [informe de entrega](entrega-final-d6.md).
::text)))`
- `delivery_authorizations_pkey` `PRIMARY KEY (id)`

#### delivery_evidence

- `delivery_evidence_delivery_id_foreign` `FOREIGN KEY (delivery_id) REFERENCES deliveries(id) ON DELETE RESTRICT`
- `delivery_evidence_image_mime_check` `CHECK (((mime_type)::text = ANY ((ARRAY['image/jpeg'::character varying, 'image/png'::character varying, 'image/webp'::character varying])::text[])))`
- `delivery_evidence_pkey` `PRIMARY KEY (id)`
- `delivery_evidence_sha256_check` `CHECK ((sha256 ~ '^[0-9a-f]{64}

Consulta [seguridad y mantenimiento](manual-seguridad-mantenimiento.md) y el [informe de entrega](entrega-final-d6.md).
::text))`
- `delivery_evidence_size_check` `CHECK ((size_bytes > 0))`
- `delivery_evidence_storage_key_unique` `UNIQUE (storage_key)`
- `delivery_evidence_uploaded_by_foreign` `FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE RESTRICT`

#### delivery_items

- `delivery_item_quantity_check` `CHECK ((quantity > 0))`
- `delivery_items_assignment_registration_fk` `FOREIGN KEY (toy_assignment_id, campaign_registration_id) REFERENCES toy_assignments(id, campaign_registration_id) ON DELETE RESTRICT`
- `delivery_items_delivery_id_toy_assignment_id_unique` `UNIQUE (delivery_id, toy_assignment_id)`
- `delivery_items_delivery_registration_fk` `FOREIGN KEY (delivery_id, campaign_registration_id) REFERENCES deliveries(id, campaign_registration_id) ON DELETE RESTRICT`
- `delivery_items_pkey` `PRIMARY KEY (id)`

#### delivery_points

- `delivery_points_code_unique` `UNIQUE (code)`
- `delivery_points_id_sector_id_unique` `UNIQUE (id, sector_id)`
- `delivery_points_pkey` `PRIMARY KEY (id)`
- `delivery_points_sector_id_foreign` `FOREIGN KEY (sector_id) REFERENCES sectors(id) ON DELETE RESTRICT`
- `delivery_points_sector_id_name_unique` `UNIQUE (sector_id, name)`

#### delivery_receipts

- `delivery_receipts_created_by_foreign` `FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT`
- `delivery_receipts_delivery_id_foreign` `FOREIGN KEY (delivery_id) REFERENCES deliveries(id) ON DELETE RESTRICT`
- `delivery_receipts_delivery_id_unique` `UNIQUE (delivery_id)`
- `delivery_receipts_pkey` `PRIMARY KEY (id)`
- `delivery_receipts_receipt_uuid_unique` `UNIQUE (receipt_uuid)`
- `delivery_receipts_recipient_type_check` `CHECK (((recipient_type)::text = ANY ((ARRAY['apoderado'::character varying, 'tercero_autorizado'::character varying])::text[])))`
- `delivery_receipts_sha256_check` `CHECK ((signature_sha256 ~ '^[0-9a-f]{64}

Consulta [seguridad y mantenimiento](manual-seguridad-mantenimiento.md) y el [informe de entrega](entrega-final-d6.md).
::text))`
- `delivery_receipts_signature_bundle_check` `CHECK ((num_nonnulls(signature_storage_key, signature_mime_type, signature_sha256) = ANY (ARRAY[0, 3])))`
- `delivery_receipts_signature_mime_check` `CHECK (((signature_mime_type)::text = ANY ((ARRAY['image/png'::character varying, 'image/jpeg'::character varying])::text[])))`
- `delivery_receipts_snapshot_check` `CHECK (((jsonb_typeof(items_snapshot) = 'array'::text) AND (jsonb_array_length(items_snapshot) > 0)))`

#### failed_jobs

- `failed_jobs_pkey` `PRIMARY KEY (id)`
- `failed_jobs_uuid_unique` `UNIQUE (uuid)`

#### guardians

- `guardians_pkey` `PRIMARY KEY (id)`
- `guardians_rut_hmac_check` `CHECK ((rut_hmac ~ '^[0-9a-f]{64}

Consulta [seguridad y mantenimiento](manual-seguridad-mantenimiento.md) y el [informe de entrega](entrega-final-d6.md).
::text))`
- `guardians_rut_hmac_unique` `UNIQUE (rut_hmac)`

#### institutional_admin_authorizations

- `institutional_admin_authorizations_pkey` `PRIMARY KEY (id)`
- `institutional_admin_authorizations_user_id_foreign` `FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`

#### inventory_balances

- `inventory_balance_quantities_check` `CHECK (((on_hand_quantity >= 0) AND (reserved_quantity >= 0) AND (reserved_quantity <= on_hand_quantity)))`
- `inventory_balances_delivery_point_id_foreign` `FOREIGN KEY (delivery_point_id) REFERENCES delivery_points(id) ON DELETE RESTRICT`
- `inventory_balances_id_delivery_point_id_unique` `UNIQUE (id, delivery_point_id)`
- `inventory_balances_pkey` `PRIMARY KEY (id)`
- `inventory_balances_toy_id_delivery_point_id_unique` `UNIQUE (toy_id, delivery_point_id)`
- `inventory_balances_toy_id_foreign` `FOREIGN KEY (toy_id) REFERENCES toys(id) ON DELETE RESTRICT`
- `inventory_minimum_check` `CHECK ((minimum_quantity >= 0))`

#### inventory_movements

- `inventory_movements_after_check` `CHECK ((reserved_after <= on_hand_after))`
- `inventory_movements_created_by_foreign` `FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT`
- `inventory_movements_delivery_id_foreign` `FOREIGN KEY (delivery_id) REFERENCES deliveries(id) ON DELETE RESTRICT`
- `inventory_movements_delta_check` `CHECK (((on_hand_delta <> 0) OR (reserved_delta <> 0)))`
- `inventory_movements_idempotency_key_unique` `UNIQUE (idempotency_key)`
- `inventory_movements_inventory_balance_id_foreign` `FOREIGN KEY (inventory_balance_id) REFERENCES inventory_balances(id) ON DELETE RESTRICT`
- `inventory_movements_movement_type_check` `CHECK (((movement_type)::text = ANY ((ARRAY['recepcion'::character varying, 'reserva'::character varying, 'liberacion_reserva'::character varying, 'entrega'::character varying, 'reversion_entrega'::character varying, 'ajuste'::character varying])::text[])))`
- `inventory_movements_pkey` `PRIMARY KEY (id)`
- `inventory_movements_purchase_receipt_item_id_foreign` `FOREIGN KEY (purchase_receipt_item_id) REFERENCES purchase_receipt_items(id) ON DELETE RESTRICT`
- `inventory_movements_purchase_receipt_item_id_unique` `UNIQUE (purchase_receipt_item_id)`
- `inventory_movements_reason_check` `CHECK ((((movement_type)::text <> ALL ((ARRAY['ajuste'::character varying, 'reversion_entrega'::character varying])::text[])) OR ((reason IS NOT NULL) AND (length(btrim((reason)::text)) > 0))))`
- `inventory_movements_reversal_of_movement_id_foreign` `FOREIGN KEY (reversal_of_movement_id) REFERENCES inventory_movements(id) ON DELETE RESTRICT`
- `inventory_movements_reversal_of_movement_id_unique` `UNIQUE (reversal_of_movement_id)`
- `inventory_movements_reversal_source_fk` `FOREIGN KEY (reversal_of_movement_id, inventory_balance_id, toy_assignment_id, delivery_id) REFERENCES inventory_movements(id, inventory_balance_id, toy_assignment_id, delivery_id) ON DELETE RESTRICT`
- `inventory_movements_reversal_source_unique` `UNIQUE (id, inventory_balance_id, toy_assignment_id, delivery_id)`
- `inventory_movements_source_check` `CHECK (((((movement_type)::text = 'recepcion'::text) AND (purchase_receipt_item_id IS NOT NULL) AND (toy_assignment_id IS NULL) AND (delivery_id IS NULL) AND (reversal_of_movement_id IS NULL)) OR (((movement_type)::text = ANY ((ARRAY['reserva'::character varying, 'liberacion_reserva'::character varying])::text[])) AND (toy_assignment_id IS NOT NULL) AND (purchase_receipt_item_id IS NULL) AND (delivery_id IS NULL) AND (reversal_of_movement_id IS NULL)) OR (((movement_type)::text = 'entrega'::text) AND (toy_assignment_id IS NOT NULL) AND (delivery_id IS NOT NULL) AND (purchase_receipt_item_id IS NULL) AND (reversal_of_movement_id IS NULL)) OR (((movement_type)::text = 'reversion_entrega'::text) AND (reversal_of_movement_id IS NOT NULL) AND (toy_assignment_id IS NOT NULL) AND (delivery_id IS NOT NULL) AND (purchase_receipt_item_id IS NULL)) OR (((movement_type)::text = 'ajuste'::text) AND (purchase_receipt_item_id IS NULL) AND (toy_assignment_id IS NULL) AND (delivery_id IS NULL) AND (reversal_of_movement_id IS NULL))))`
- `inventory_movements_toy_assignment_id_foreign` `FOREIGN KEY (toy_assignment_id) REFERENCES toy_assignments(id) ON DELETE RESTRICT`

#### job_batches

- `job_batches_pkey` `PRIMARY KEY (id)`

#### jobs

- `jobs_pkey` `PRIMARY KEY (id)`

#### migrations

- `migrations_pkey` `PRIMARY KEY (id)`

#### model_has_permissions

- `model_has_permissions_permission_id_foreign` `FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE`
- `model_has_permissions_pkey` `PRIMARY KEY (permission_id, model_id, model_type)`

#### model_has_roles

- `model_has_roles_pkey` `PRIMARY KEY (role_id, model_id, model_type)`
- `model_has_roles_role_id_foreign` `FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE`

#### password_reset_tokens

- `password_reset_tokens_pkey` `PRIMARY KEY (email)`

#### permissions

- `permissions_name_guard_name_unique` `UNIQUE (name, guard_name)`
- `permissions_pkey` `PRIMARY KEY (id)`

#### purchase_items

- `purchase_item_money_check` `CHECK ((((unit_net_price_clp >= 0) AND (unit_net_price_clp <= '900000000000000'::bigint)) AND (vat_rate_basis_points = 1900) AND ((unit_vat_clp >= 0) AND (unit_vat_clp <= '171000000000000'::bigint)) AND ((unit_total_clp >= 0) AND (unit_total_clp <= '1071000000000000'::bigint)) AND (unit_total_clp = (unit_net_price_clp + unit_vat_clp))))`
- `purchase_item_quantities_check` `CHECK (((ordered_quantity > 0) AND ((received_quantity >= 0) AND (received_quantity <= ordered_quantity))))`
- `purchase_item_vat_check` `CHECK (((((price_basis)::text = 'net'::text) AND ((unit_vat_clp)::numeric = round((((unit_net_price_clp)::numeric * (vat_rate_basis_points)::numeric) / (10000)::numeric)))) OR (((price_basis)::text = 'gross'::text) AND ((unit_net_price_clp)::numeric = round((((unit_total_clp)::numeric * (10000)::numeric) / ((10000 + vat_rate_basis_points))::numeric))))))`
- `purchase_items_id_purchase_id_unique` `UNIQUE (id, purchase_id)`
- `purchase_items_pkey` `PRIMARY KEY (id)`
- `purchase_items_price_basis_check` `CHECK (((price_basis)::text = ANY ((ARRAY['net'::character varying, 'gross'::character varying])::text[])))`
- `purchase_items_purchase_id_foreign` `FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE RESTRICT`
- `purchase_items_purchase_id_toy_id_unique` `UNIQUE (purchase_id, toy_id)`
- `purchase_items_toy_id_foreign` `FOREIGN KEY (toy_id) REFERENCES toys(id) ON DELETE RESTRICT`

#### purchase_receipt_items

- `purchase_receipt_item_quantity_check` `CHECK ((quantity > 0))`
- `purchase_receipt_items_item_purchase_fk` `FOREIGN KEY (purchase_item_id, purchase_id) REFERENCES purchase_items(id, purchase_id) ON DELETE RESTRICT`
- `purchase_receipt_items_pkey` `PRIMARY KEY (id)`
- `purchase_receipt_items_purchase_receipt_id_purchase_item_id_uni` `UNIQUE (purchase_receipt_id, purchase_item_id)`
- `purchase_receipt_items_receipt_purchase_fk` `FOREIGN KEY (purchase_receipt_id, purchase_id) REFERENCES purchase_receipts(id, purchase_id) ON DELETE RESTRICT`

#### purchase_receipts

- `purchase_receipts_delivery_point_id_foreign` `FOREIGN KEY (delivery_point_id) REFERENCES delivery_points(id) ON DELETE RESTRICT`
- `purchase_receipts_id_purchase_id_unique` `UNIQUE (id, purchase_id)`
- `purchase_receipts_pkey` `PRIMARY KEY (id)`
- `purchase_receipts_purchase_id_foreign` `FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE RESTRICT`
- `purchase_receipts_received_by_foreign` `FOREIGN KEY (received_by) REFERENCES users(id) ON DELETE RESTRICT`

#### purchases

- `purchases_campaign_id_foreign` `FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE RESTRICT`
- `purchases_created_by_foreign` `FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT`
- `purchases_pkey` `PRIMARY KEY (id)`
- `purchases_status_check` `CHECK (((status)::text = ANY ((ARRAY['borrador'::character varying, 'ordenada'::character varying, 'recepcion_parcial'::character varying, 'recibida'::character varying, 'anulada'::character varying])::text[])))`
- `purchases_supplier_id_foreign` `FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT`

#### registration_rejection_requests

- `registration_rejection_requests_campaign_registration_id_foreig` `FOREIGN KEY (campaign_registration_id) REFERENCES campaign_registrations(id) ON DELETE RESTRICT`
- `registration_rejection_requests_pkey` `PRIMARY KEY (id)`
- `registration_rejection_requests_requester_id_foreign` `FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE RESTRICT`
- `registration_rejection_requests_reviewer_id_foreign` `FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE RESTRICT`
- `rejection_decision_integrity` `CHECK (((((status)::text = 'pendiente'::text) AND (reviewer_id IS NULL) AND (resolved_at IS NULL) AND (justification IS NULL)) OR (((status)::text = ANY ((ARRAY['aprobada'::character varying, 'denegada'::character varying])::text[])) AND (reviewer_id IS NOT NULL) AND (reviewer_id <> requester_id) AND (resolved_at IS NOT NULL) AND (resolved_at >= requested_at) AND (justification IS NOT NULL) AND (btrim(justification) <> ''::text))))`
- `rejection_reason_present` `CHECK ((btrim(reason) <> ''::text))`

#### role_has_permissions

- `role_has_permissions_permission_id_foreign` `FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE`
- `role_has_permissions_pkey` `PRIMARY KEY (permission_id, role_id)`
- `role_has_permissions_role_id_foreign` `FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE`

#### roles

- `roles_name_guard_name_unique` `UNIQUE (name, guard_name)`
- `roles_pkey` `PRIMARY KEY (id)`

#### sectors

- `sectors_code_unique` `UNIQUE (code)`
- `sectors_name_unique` `UNIQUE (name)`
- `sectors_pkey` `PRIMARY KEY (id)`

#### sessions

- `sessions_pkey` `PRIMARY KEY (id)`

#### suppliers

- `suppliers_pkey` `PRIMARY KEY (id)`
- `suppliers_rut_hmac_check` `CHECK (((rut_hmac IS NULL) OR (rut_hmac ~ '^[0-9a-f]{64}

Consulta [seguridad y mantenimiento](manual-seguridad-mantenimiento.md) y el [informe de entrega](entrega-final-d6.md).
::text)))`
- `suppliers_rut_hmac_unique` `UNIQUE (rut_hmac)`
- `suppliers_rut_pair_check` `CHECK (((rut_ciphertext IS NULL) = (rut_hmac IS NULL)))`

#### toy_assignments

- `toy_assignment_cancel_check` `CHECK (((((status)::text = 'cancelado'::text) AND (cancelled_at IS NOT NULL) AND (cancelled_by IS NOT NULL) AND (cancellation_reason IS NOT NULL) AND (length(btrim((cancellation_reason)::text)) > 0)) OR (((status)::text <> 'cancelado'::text) AND (cancelled_at IS NULL) AND (cancelled_by IS NULL) AND (cancellation_reason IS NULL))))`
- `toy_assignment_quantity_check` `CHECK ((quantity > 0))`
- `toy_assignments_assigned_by_foreign` `FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE RESTRICT`
- `toy_assignments_balance_point_fk` `FOREIGN KEY (inventory_balance_id, delivery_point_id) REFERENCES inventory_balances(id, delivery_point_id) ON DELETE RESTRICT`
- `toy_assignments_cancelled_by_foreign` `FOREIGN KEY (cancelled_by) REFERENCES users(id) ON DELETE RESTRICT`
- `toy_assignments_id_campaign_registration_id_unique` `UNIQUE (id, campaign_registration_id)`
- `toy_assignments_pkey` `PRIMARY KEY (id)`
- `toy_assignments_registration_point_fk` `FOREIGN KEY (campaign_registration_id, delivery_point_id) REFERENCES campaign_registrations(id, delivery_point_id) ON DELETE RESTRICT`
- `toy_assignments_status_check` `CHECK (((status)::text = ANY ((ARRAY['reservado'::character varying, 'entregado'::character varying, 'cancelado'::character varying])::text[])))`

#### toy_categories

- `toy_categories_parent_id_foreign` `FOREIGN KEY (parent_id) REFERENCES toy_categories(id) ON DELETE RESTRICT`
- `toy_categories_parent_id_name_unique` `UNIQUE (parent_id, name)`
- `toy_categories_pkey` `PRIMARY KEY (id)`

#### toys

- `toy_age_range_check` `CHECK ((((recommended_age_min IS NULL) OR ((recommended_age_min >= 1) AND (recommended_age_min <= 10))) AND ((recommended_age_max IS NULL) OR ((recommended_age_max >= 1) AND (recommended_age_max <= 10))) AND ((recommended_age_min IS NULL) OR (recommended_age_max IS NULL) OR (recommended_age_max >= recommended_age_min))))`
- `toys_pkey` `PRIMARY KEY (id)`
- `toys_recommended_sex_check` `CHECK (((recommended_sex)::text = ANY ((ARRAY['unisex'::character varying, 'F'::character varying, 'M'::character varying])::text[])))`
- `toys_sku_unique` `UNIQUE (sku)`
- `toys_toy_category_id_foreign` `FOREIGN KEY (toy_category_id) REFERENCES toy_categories(id) ON DELETE RESTRICT`
- `toys_unit_cost_check` `CHECK ((unit_cost >= (0)::numeric))`

#### user_activation_approvals

- `1` `FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE RESTRICT`
- `user_activation_approval_approver_check` `CHECK (((approved_by IS NULL) <> (institutional_authorization_id IS NULL)))`
- `user_activation_approvals_institutional_authorization_id_foreig` `FOREIGN KEY (institutional_authorization_id) REFERENCES institutional_admin_authorizations(id) ON DELETE RESTRICT`
- `user_activation_approvals_institutional_authorization_id_unique` `UNIQUE (institutional_authorization_id)`
- `user_activation_approvals_pkey` `PRIMARY KEY (id)`
- `user_activation_approvals_user_id_foreign` `FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`

#### users

- `users_email_unique` `UNIQUE (email)`
- `users_pkey` `PRIMARY KEY (id)`

### Inventario de 29 migraciones

- `0001_01_01_000000_create_users_table.php`
- `0001_01_01_000001_create_cache_table.php`
- `0001_01_01_000002_create_jobs_table.php`
- `2026_11_19_000001_add_is_active_to_users_table.php`
- `2026_11_19_000002_create_activity_logs_table.php`
- `2026_11_19_044007_create_permission_tables.php`
- `2026_11_19_050001_create_campaigns_table.php`
- `2026_11_19_050002_create_sectors_and_delivery_points_tables.php`
- `2026_11_19_050003_create_guardians_and_children_tables.php`
- `2026_11_19_050004_create_child_guardians_table.php`
- `2026_11_19_050005_create_campaign_registrations_tables.php`
- `2026_11_19_050006_create_toy_categories_and_toys_tables.php`
- `2026_11_19_050007_create_inventory_balances_table.php`
- `2026_11_19_050008_create_suppliers_and_purchases_tables.php`
- `2026_11_19_050009_create_purchase_items_table.php`
- `2026_11_19_050010_create_purchase_receipts_tables.php`
- `2026_11_19_050011_create_toy_assignments_table.php`
- `2026_11_19_050012_create_delivery_authorizations_table.php`
- `2026_11_19_050013_create_deliveries_tables.php`
- `2026_11_19_050014_create_inventory_movements_table.php`
- `2026_11_19_050015_create_delivery_receipts_and_evidence_tables.php`
- `2026_11_19_050016_add_business_integrity_constraints.php`
- `2026_11_20_000001_add_c1_campaign_and_child_details.php`
- `2026_11_22_000001_add_inventory_catalog_fields.php`
- `2026_11_22_000002_support_exact_gross_purchase_prices.php`
- `2026_11_22_000003_allow_unsigned_delivery_receipts.php`
- `2026_11_23_000001_create_user_activation_approvals_table.php`
- `2026_11_24_000001_add_institutional_administration.php`
- `2026_11_26_000001_create_registration_rejection_requests.php`

### Catálogo de 109 rutas HTTP de la aplicación

| Método | Ruta | Acción | Middleware |
| --- | --- | --- | --- |
| GET / HEAD | `/api/administration/continuity` | AdministrativeContinuityController@index | api, Authenticate:sanctum, EnsureActiveUser, Authorize:users.deactivate |
| GET / HEAD | `/api/audit-logs` | ActivityLogController@index | api, Authenticate:sanctum, EnsureActiveUser, Authorize:audit.view |
| GET / HEAD | `/api/campaign-registrations` | CampaignRegistrationController@index | api, Authenticate:sanctum, EnsureActiveUser, Authorize:registrations.general.view |
| POST | `/api/campaign-registrations` | CampaignRegistrationController@store | api, Authenticate:sanctum, EnsureActiveUser, Authorize:registrations.general.create |
| GET / HEAD | `/api/campaign-registrations/code/{code}` | CampaignRegistrationController@showByCode | api, Authenticate:sanctum, EnsureActiveUser, Authorize:registrations.general.view |
| GET / HEAD | `/api/campaign-registrations/{campaignRegistration}` | CampaignRegistrationController@show | api, Authenticate:sanctum, EnsureActiveUser, Authorize:registrations.general.view |
| GET / HEAD | `/api/campaign-registrations/{registration}/assignment-options` | ToyAssignmentController@options | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage, Authorize:registrations.general.view |
| GET / HEAD | `/api/campaign-registrations/{registration}/assignments` | ToyAssignmentController@index | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage, Authorize:registrations.general.view |
| POST | `/api/campaign-registrations/{registration}/assignments` | ToyAssignmentController@store | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage, Authorize:registrations.general.view |
| POST | `/api/campaign-registrations/{registration}/assignments/{assignment}/cancel` | ToyAssignmentController@cancel | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage, Authorize:registrations.general.view |
| POST | `/api/campaign-registrations/{registration}/deliveries` | DeliveryWorkflowController@store | api, Authenticate:sanctum, EnsureActiveUser, ThrottleRequests:30,1, Authorize:deliveries.register |
| GET / HEAD | `/api/campaign-registrations/{registration}/delivery-authorizations` | DeliveryWorkflowController@authorizations | api, Authenticate:sanctum, EnsureActiveUser, Authorize:deliveries.register, Authorize:registrations.general.view |
| POST | `/api/campaign-registrations/{registration}/delivery-authorizations` | DeliveryWorkflowController@authorizeThirdParty | api, Authenticate:sanctum, EnsureActiveUser, Authorize:deliveries.register, Authorize:registrations.general.view |
| POST | `/api/campaign-registrations/{registration}/delivery-authorizations/{authorization}/revoke` | DeliveryWorkflowController@revoke | api, Authenticate:sanctum, EnsureActiveUser, Authorize:deliveries.register, Authorize:registrations.general.view |
| GET / HEAD | `/api/campaigns` | CampaignController@index | api, Authenticate:sanctum, EnsureActiveUser, Authorize:campaigns.view |
| POST | `/api/campaigns` | CampaignController@store | api, Authenticate:sanctum, EnsureActiveUser, Authorize:campaigns.manage |
| GET / HEAD | `/api/campaigns/{campaign}` | CampaignController@show | api, Authenticate:sanctum, EnsureActiveUser, Authorize:campaigns.view |
| PATCH | `/api/campaigns/{campaign}` | CampaignController@update | api, Authenticate:sanctum, EnsureActiveUser, Authorize:campaigns.manage |
| DELETE | `/api/campaigns/{campaign}` | CampaignController@destroy | api, Authenticate:sanctum, EnsureActiveUser, Authorize:campaigns.manage |
| GET / HEAD | `/api/campaigns/{campaign}/purchase-costs` | PurchaseController@summary | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| PATCH | `/api/campaigns/{campaign}/status` | CampaignController@updateStatus | api, Authenticate:sanctum, EnsureActiveUser, Authorize:campaigns.manage |
| GET / HEAD | `/api/children` | ChildController@index | api, Authenticate:sanctum, EnsureActiveUser, Authorize:children.directory.view |
| POST | `/api/children/possible-duplicates` | ChildController@potentialDuplicates | api, Authenticate:sanctum, EnsureActiveUser, Authorize:children.create |
| GET / HEAD | `/api/children/{child}` | ChildController@show | api, Authenticate:sanctum, EnsureActiveUser, Authorize:children.directory.view |
| GET / HEAD | `/api/dashboard` | ReportingController@dashboard | api, Authenticate:sanctum, EnsureActiveUser, Authorize:reports.view |
| GET / HEAD | `/api/deliveries` | DeliveryWorkflowController@history | api, Authenticate:sanctum, EnsureActiveUser, Authorize:deliveries.register |
| POST | `/api/deliveries/lookup` | DeliveryWorkflowController@lookup | api, Authenticate:sanctum, EnsureActiveUser, ThrottleRequests:30,1, Authorize:deliveries.register |
| GET / HEAD | `/api/deliveries/pending` | DeliveryWorkflowController@pending | api, Authenticate:sanctum, EnsureActiveUser, Authorize:deliveries.register, Authorize:registrations.general.view |
| GET / HEAD | `/api/deliveries/{delivery}/evidence` | DeliveryEvidenceController@photos | api, Authenticate:sanctum, EnsureActiveUser |
| POST | `/api/deliveries/{delivery}/evidence` | DeliveryEvidenceController@uploadPhoto | api, Authenticate:sanctum, EnsureActiveUser |
| GET / HEAD | `/api/deliveries/{delivery}/receipt` | DeliveryEvidenceController@receipt | api, Authenticate:sanctum, EnsureActiveUser |
| GET / HEAD | `/api/deliveries/{delivery}/receipt/signature` | DeliveryEvidenceController@signature | api, Authenticate:sanctum, EnsureActiveUser |
| POST | `/api/deliveries/{delivery}/void` | DeliveryVoidController@store | api, Authenticate:sanctum, EnsureActiveUser, Authorize:deliveries.register |
| POST | `/api/deliveries/{delivery}/void-approval` | DeliveryVoidController@approve | api, Authenticate:sanctum, EnsureActiveUser, Authorize:deliveries.register, Authorize:audit.view |
| GET / HEAD | `/api/delivery-evidence/{evidence}/download` | DeliveryEvidenceController@downloadPhoto | api, Authenticate:sanctum, EnsureActiveUser |
| GET / HEAD | `/api/delivery-points` | DeliveryPointController@index | api, Authenticate:sanctum, EnsureActiveUser, Authorize:delivery_points.view |
| POST | `/api/delivery-points` | DeliveryPointController@store | api, Authenticate:sanctum, EnsureActiveUser, Authorize:delivery_points.manage |
| GET / HEAD | `/api/delivery-points/{deliveryPoint}` | DeliveryPointController@show | api, Authenticate:sanctum, EnsureActiveUser, Authorize:delivery_points.view |
| PATCH | `/api/delivery-points/{deliveryPoint}` | DeliveryPointController@update | api, Authenticate:sanctum, EnsureActiveUser, Authorize:delivery_points.manage |
| DELETE | `/api/delivery-points/{deliveryPoint}` | DeliveryPointController@destroy | api, Authenticate:sanctum, EnsureActiveUser, Authorize:delivery_points.manage |
| POST | `/api/forgot-password` | AuthController@forgotPassword | api, ThrottleRequests:password-reset-request |
| GET / HEAD | `/api/inventory/alerts` | InventoryController@alerts | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| GET / HEAD | `/api/inventory/balances` | InventoryController@balances | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| PUT | `/api/inventory/minimum` | InventoryController@setMinimum | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| GET / HEAD | `/api/inventory/movements` | InventoryController@movements | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| POST | `/api/inventory/movements` | InventoryController@storeMovement | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| POST | `/api/login` | AuthController@login | api, ThrottleRequests:login |
| POST | `/api/logout` | AuthController@logout | api, Authenticate:sanctum, EnsureActiveUser |
| GET / HEAD | `/api/me` | AuthController@me | api, Authenticate:sanctum, EnsureActiveUser |
| GET / HEAD | `/api/permissions` | PermissionController@index | api, Authenticate:sanctum, EnsureActiveUser, Authorize:permissions.manage |
| GET / HEAD | `/api/portal/registration-options` | CampaignRegistrationController@portalOptions | api, Authenticate:sanctum, EnsureActiveUser, Authorize:campaign_registrations.create |
| POST | `/api/portal/registration-search` | CampaignRegistrationController@portalSearch | api, Authenticate:sanctum, EnsureActiveUser, ThrottleRequests:30,1, Authorize:campaign_registrations.view |
| POST | `/api/portal/registrations` | CampaignRegistrationController@store | api, Authenticate:sanctum, EnsureActiveUser, ThrottleRequests:30,1, Authorize:campaign_registrations.create |
| GET / HEAD | `/api/portal/rejections` | RegistrationRejectionController@own | api, Authenticate:sanctum, EnsureActiveUser, Authorize:campaign_registrations.rejection.request |
| POST | `/api/portal/rejections` | RegistrationRejectionController@store | api, Authenticate:sanctum, EnsureActiveUser, ThrottleRequests:30,1, Authorize:campaign_registrations.rejection.request |
| POST | `/api/portal/rejections/lookup` | RegistrationRejectionController@lookup | api, Authenticate:sanctum, EnsureActiveUser, ThrottleRequests:30,1, Authorize:campaign_registrations.rejection.request |
| GET / HEAD | `/api/purchases` | PurchaseController@index | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| POST | `/api/purchases` | PurchaseController@store | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| POST | `/api/purchases/quote` | PurchaseController@quote | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| GET / HEAD | `/api/purchases/{purchase}` | PurchaseController@show | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| PATCH | `/api/purchases/{purchase}` | PurchaseController@update | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| GET / HEAD | `/api/purchases/{purchase}/items` | PurchaseController@items | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| PUT | `/api/purchases/{purchase}/items` | PurchaseController@replaceItems | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| GET / HEAD | `/api/purchases/{purchase}/receipts` | PurchaseController@receipts | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| POST | `/api/purchases/{purchase}/receipts` | PurchaseController@storeReceipt | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| GET / HEAD | `/api/purchases/{purchase}/receipts/{receipt}` | PurchaseController@receipt | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| PATCH | `/api/purchases/{purchase}/status` | PurchaseController@status | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| GET / HEAD | `/api/registration-rejections` | RegistrationRejectionController@reviewQueue | api, Authenticate:sanctum, EnsureActiveUser, Authorize:campaign_registrations.rejection.review |
| POST | `/api/registration-rejections/{rejection}/decision` | RegistrationRejectionController@resolve | api, Authenticate:sanctum, EnsureActiveUser, Authorize:campaign_registrations.rejection.review |
| GET / HEAD | `/api/reports` | ReportingController@catalog | api, Authenticate:sanctum, EnsureActiveUser, Authorize:reports.view |
| GET / HEAD | `/api/reports/{report}` | ReportingController@index | api, Authenticate:sanctum, EnsureActiveUser, Authorize:reports.view |
| POST | `/api/reports/{report}/export` | ReportingController@export | api, Authenticate:sanctum, EnsureActiveUser, ThrottleRequests:10,1, Authorize:reports.view |
| POST | `/api/reset-password` | AuthController@resetPassword | api, ThrottleRequests:password-reset-submit |
| GET / HEAD | `/api/roles` | RoleController@index | api, Authenticate:sanctum, EnsureActiveUser, Authorize:permissions.manage |
| PUT | `/api/roles/{role}/permissions` | RoleController@syncPermissions | api, Authenticate:sanctum, EnsureActiveUser, Authorize:permissions.manage |
| GET / HEAD | `/api/sectors` | SectorController@index | api, Authenticate:sanctum, EnsureActiveUser, Authorize:sectors.view |
| POST | `/api/sectors` | SectorController@store | api, Authenticate:sanctum, EnsureActiveUser, Authorize:sectors.manage |
| GET / HEAD | `/api/sectors/{sector}` | SectorController@show | api, Authenticate:sanctum, EnsureActiveUser, Authorize:sectors.view |
| PATCH | `/api/sectors/{sector}` | SectorController@update | api, Authenticate:sanctum, EnsureActiveUser, Authorize:sectors.manage |
| DELETE | `/api/sectors/{sector}` | SectorController@destroy | api, Authenticate:sanctum, EnsureActiveUser, Authorize:sectors.manage |
| GET / HEAD | `/api/suppliers` | SupplierController@index | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| POST | `/api/suppliers` | SupplierController@store | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| GET / HEAD | `/api/suppliers/{supplier}` | SupplierController@show | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| PUT / PATCH | `/api/suppliers/{supplier}` | SupplierController@update | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| DELETE | `/api/suppliers/{supplier}` | SupplierController@destroy | api, Authenticate:sanctum, EnsureActiveUser, Authorize:purchases.manage |
| GET / HEAD | `/api/toy-categories` | ToyCatalogController@categories | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| POST | `/api/toy-categories` | ToyCatalogController@storeCategory | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| GET / HEAD | `/api/toy-categories/{category}` | ToyCatalogController@category | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| PATCH | `/api/toy-categories/{category}` | ToyCatalogController@updateCategory | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| DELETE | `/api/toy-categories/{category}` | ToyCatalogController@deleteCategory | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| GET / HEAD | `/api/toys` | ToyCatalogController@toys | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| POST | `/api/toys` | ToyCatalogController@storeToy | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| GET / HEAD | `/api/toys/{toy}` | ToyCatalogController@toy | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| PATCH | `/api/toys/{toy}` | ToyCatalogController@updateToy | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| DELETE | `/api/toys/{toy}` | ToyCatalogController@deleteToy | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| GET / HEAD | `/api/toys/{toy}/photo` | ToyCatalogController@photo | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| POST | `/api/toys/{toy}/photo` | ToyCatalogController@storePhoto | api, Authenticate:sanctum, EnsureActiveUser, Authorize:inventory.manage |
| GET / HEAD | `/api/users` | UserController@index | api, Authenticate:sanctum, EnsureActiveUser, Authorize:users.view |
| POST | `/api/users` | UserController@store | api, Authenticate:sanctum, EnsureActiveUser, Authorize:users.create |
| GET / HEAD | `/api/users/{user}` | UserController@show | api, Authenticate:sanctum, EnsureActiveUser, Authorize:users.view |
| PATCH | `/api/users/{user}` | UserController@update | api, Authenticate:sanctum, EnsureActiveUser, Authorize:users.update |
| PUT | `/api/users/{user}/activation-approval` | UserController@approveActivation | api, Authenticate:sanctum, EnsureActiveUser, Authorize:users.deactivate |
| DELETE | `/api/users/{user}/activation-approval` | UserController@revokeActivation | api, Authenticate:sanctum, EnsureActiveUser, Authorize:users.deactivate |
| POST | `/api/users/{user}/activation-approval/renewal` | AdministrativeContinuityController@renew | api, Authenticate:sanctum, EnsureActiveUser, Authorize:users.deactivate |
| PUT | `/api/users/{user}/registration-permissions` | UserController@syncRegistrationPermissions | api, Authenticate:sanctum, EnsureActiveUser, Authorize:permissions.manage |
| PUT | `/api/users/{user}/roles` | UserController@syncRoles | api, Authenticate:sanctum, EnsureActiveUser, Authorize:users.assign_roles |
| PATCH | `/api/users/{user}/status` | UserController@updateStatus | api, Authenticate:sanctum, EnsureActiveUser, Authorize:users.deactivate |
| GET / HEAD | `/sanctum/csrf-cookie` | Laravel\Sanctum\Http\Controllers\CsrfCookieController@show | web |
| GET / HEAD | `/up` | Illuminate\Foundation\Http\HealthCheck |  |

### Servicios de dominio presentes

- `ActivityLogger`
- `AdministrativeContinuity`
- `AdminUserManager`
- `CampaignRegistrationService`
- `CampaignReporting`
- `ChildGuardianService`
- `ChildRegistrationService`
- `DeliveryAuthorizationService`
- `DeliveryEvidenceService`
- `DeliveryService`
- `GuardianRegistrationService`
- `InstitutionalAdministration`
- `InstitutionalAuthorization`
- `InstitutionalConsumptionJournal`
- `InventoryService`
- `PurchaseManagementService`
- `PurchasePricingService`
- `PurchaseReceivingService`
- `RegistrationRejectionService`
- `ReportExport`
- `RutProtectionService`
- `SensitiveDataEncryptionService`
- `SupplierRegistrationService`

Consulta [seguridad y mantenimiento](manual-seguridad-mantenimiento.md) y el [informe de entrega](entrega-final-d6.md).

## Cambios del esquema y la API de E1

El inventario técnico precedente documenta la entrega D6. E1 añade dos migraciones. La primera permite toys.toy_category_id nulo, representa Bodega central mediante inventory_balances.delivery_point_id nulo y protege su unicidad por juguete y la ausencia de reservas centrales. La segunda añade users.delivery_point_id como relación opcional en el esquema y obligatoria en el alta de Entregador. Las relaciones de los datos históricos se conservan.

POST /api/toys crea juguete e inventario en una transacción. POST /api/toys/{toy}/replenishments repone en Bodega central. POST /api/toys/{toy}/distributions bloquea saldos y registra ambos movimientos con una referencia compartida. PUT /api/users/{user}/delivery-point modifica la asignación mediante una operación administrativa auditada. Entregas comprueba el punto en Laravel y vuelve a validar la asignación dentro de la transacción de confirmación.


## Validación municipal y entrega efectiva en E3.3

La migración E3.3 añade referencia de edad y revisión a `campaign_registrations`, una referencia canónica a `children` y las tablas `municipal_registration_matches`, `municipal_registration_decisions` y `campaign_effective_awards`. La clave `(campaign_id, child_id)` protege la entrega efectiva por identidad. El disparador en `deliveries` sincroniza la protección cuando se confirma o se revierte una entrega. Las revisiones históricas quedan nulas. Los procesos desechables verifican identidad de aplicación y PostgreSQL, y aíslan almacenamiento y sesiones. [Migración, API y transición](registro-validacion-duplicados-e3-3.md)


## Planificación y conciliación E3.4

`GET /api/municipal-planning` y `POST /api/municipal-planning/export` requieren Administrador, `reports.view` y `campaigns.view`. El listado existente usa `GET /api/municipal-reviews?planning=1` con los mismos filtros y su permiso municipal. PostgreSQL agrega las inscripciones, coincidencias, reservas, entregas efectivas y existencias en una sola sentencia por fotografía. La exportación reutiliza `ReportExport` y registra el evento `planning.exported`. E3.4 utiliza el esquema de 35 migraciones. [Indicadores y ejecución de pruebas](gestion-planificacion-municipal-e3-4.md)

## Constancia, consulta QR y firma E3.5

La vista previa y el lector usan bibliotecas del propio build. **POST /api/deliveries/lookup** acepta una referencia **NSM1** cifrada o la búsqueda manual. Laravel aplica autenticación, permiso y ámbito de entrega antes de resolver y consultar la inscripción. Se reutiliza la confirmación de entrega y se exige GD para validar el trazo de la firma. El esquema de 35 migraciones conserva su inventario. [Formato, HTTPS y pruebas](entregas-firma-qr-e3-5.md)

## Exportación y rendición E3.6

Las rutas de rendición reutilizan los filtros de planificación. La generación XLSX usa bloques por ID, XMLWriter, ZipArchive e instantánea de lectura en PostgreSQL. Habilitar ext-zip en el runtime y conservar GD para E3.5. [Contrato y fórmulas](reportes-excel-rendicion-e3-6.md)
