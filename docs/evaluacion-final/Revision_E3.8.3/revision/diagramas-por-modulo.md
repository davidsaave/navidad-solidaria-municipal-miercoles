# Diagramas por mÃ³dulo

Las flechas unen la tabla que guarda la clave forÃ¡nea con la tabla referenciada. Las relaciones que atraviesan mÃ³dulos se incluyen en cada mÃ³dulo de origen.

## Acceso y auditorÃ­a

```mermaid
flowchart LR
  user_activation_approvals -->|approved_by| users
  activity_logs -->|actor_user_id| users
  institutional_admin_authorizations -->|user_id| users
  model_has_permissions -->|permission_id| permissions
  model_has_roles -->|role_id| roles
  role_has_permissions -->|permission_id| permissions
  role_has_permissions -->|role_id| roles
  user_activation_approvals -->|institutional_authorization_id| institutional_admin_authorizations
  user_activation_approvals -->|user_id| users
  users -->|delivery_point_id| delivery_points
```

## Territorios e inscripciones

```mermaid
flowchart LR
  campaign_code_counters -->|campaign_id| campaigns
  campaign_registrations -->|campaign_id| campaigns
  campaign_registrations -->|child_id| children
  campaign_registrations -->|created_by| users
  campaign_registrations -->|delivery_point_id| delivery_points
  campaign_registrations -->|organization_id| organizations
  campaigns -->|created_by| users
  child_guardians -->|child_id| children
  child_guardians -->|created_by| users
  child_guardians -->|guardian_id| guardians
  children -->|created_by| users
  children -->|duplicate_reviewed_by| users
  children -->|municipal_canonical_id| children
  children -->|possible_duplicate_of| children
  children -->|sector_id| sectors
  delivery_points -->|sector_id| sectors
  delivery_schedules -->|campaign_id| campaigns
  delivery_schedules -->|delivery_point_id| delivery_points
  municipal_registration_decisions -->|actor_id| users
  municipal_registration_decisions -->|campaign_registration_id| campaign_registrations
  municipal_registration_decisions -->|municipal_registration_match_id| municipal_registration_matches
  municipal_registration_matches -->|campaign_registration_id| campaign_registrations
  municipal_registration_matches -->|candidate_child_id| children
  organization_memberships -->|granted_by| users
  organization_memberships -->|organization_id| organizations
  organization_memberships -->|revoked_by| users
  organization_memberships -->|user_id| users
  organizations -->|sector_id| sectors
  registration_rejection_requests -->|campaign_registration_id| campaign_registrations
  registration_rejection_requests -->|requester_id| users
  registration_rejection_requests -->|reviewer_id| users
```

## Compras e inventario

```mermaid
flowchart LR
  inventory_balances -->|delivery_point_id| delivery_points
  inventory_balances -->|toy_id| toys
  inventory_movements -->|created_by| users
  inventory_movements -->|delivery_id| deliveries
  inventory_movements -->|inventory_balance_id| inventory_balances
  inventory_movements -->|purchase_receipt_item_id| purchase_receipt_items
  inventory_movements -->|reversal_of_movement_id| inventory_movements
  inventory_movements -->|reversal_of_movement_id + inventory_balance_id + toy_assignment_id + delivery_id| inventory_movements
  inventory_movements -->|toy_assignment_id| toy_assignments
  purchase_items -->|purchase_id| purchases
  purchase_items -->|toy_id| toys
  purchase_receipt_items -->|purchase_item_id + purchase_id| purchase_items
  purchase_receipt_items -->|purchase_receipt_id + purchase_id| purchase_receipts
  purchase_receipts -->|delivery_point_id| delivery_points
  purchase_receipts -->|purchase_id| purchases
  purchase_receipts -->|received_by| users
  purchases -->|campaign_id| campaigns
  purchases -->|created_by| users
  purchases -->|supplier_id| suppliers
  toy_assignments -->|assigned_by| users
  toy_assignments -->|inventory_balance_id + delivery_point_id| inventory_balances
  toy_assignments -->|cancelled_by| users
  toy_assignments -->|campaign_registration_id + delivery_point_id| campaign_registrations
  toy_categories -->|parent_id| toy_categories
  toys -->|toy_category_id| toy_categories
```

## Entregas y comprobantes

```mermaid
flowchart LR
  campaign_effective_awards -->|campaign_id| campaigns
  campaign_effective_awards -->|child_id| children
  campaign_effective_awards -->|delivery_id| deliveries
  deliveries -->|delivery_authorization_id + campaign_registration_id| delivery_authorizations
  deliveries -->|campaign_registration_id| campaign_registrations
  deliveries -->|delivered_by| users
  deliveries -->|delivery_authorization_id| delivery_authorizations
  deliveries -->|receiver_guardian_link_id + child_id + receiver_guardian_id| child_guardians
  deliveries -->|receiver_guardian_id| guardians
  deliveries -->|campaign_registration_id + child_id| campaign_registrations
  deliveries -->|void_approved_by| users
  deliveries -->|voided_by| users
  delivery_authorizations -->|authorizing_guardian_id| guardians
  delivery_authorizations -->|campaign_registration_id| campaign_registrations
  delivery_authorizations -->|documented_by| users
  delivery_authorizations -->|issued_by| users
  delivery_evidence -->|delivery_id| deliveries
  delivery_evidence -->|uploaded_by| users
  delivery_items -->|toy_assignment_id + campaign_registration_id| toy_assignments
  delivery_items -->|delivery_id + campaign_registration_id| deliveries
  delivery_receipts -->|created_by| users
  delivery_receipts -->|delivery_id| deliveries
```

## Soporte de Laravel

- cache
- cache_locks
- failed_jobs
- job_batches
- jobs
- migrations
