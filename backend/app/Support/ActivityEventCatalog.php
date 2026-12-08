<?php

namespace App\Support;

use App\Enums\PurchaseStatus;
use App\Services\CampaignReporting;

/** Allowlisted metadata for audit events. Text supplied by a person is never accepted. */
final class ActivityEventCatalog
{
    private const SCHEMAS = [
        'auth.login_failed' => [],
        'auth.login_denied_inactive' => [],
        'auth.login_succeeded' => [],
        'auth.logout' => [],
        'auth.password_reset' => [],
        'auth.password_changed' => [],
        'user.password_reset_by_admin' => [],
        'user.created' => ['roles' => 'string_list', 'active' => 'bool'],
        'user.activation_review_released' => ['approval_id' => 'int'],
        'user.updated' => ['fields' => 'user_fields'],
        'user.activated' => ['approval_id' => 'int'],
        'user.deactivated' => [],
        'user.deleted' => [],
        'user.activation_approved' => ['approval_id' => 'int'],
        'user.activation_revoked' => ['approval_id' => 'int'],
        'user.activation_renewed' => ['approval_id' => 'int', 'previous_approval_id' => 'int', 'reason' => 'renewal_reason'],
        'user.roles_changed' => ['from' => 'string_list', 'to' => 'string_list'],
        'user.registration_permissions_changed' => ['from' => 'string_list', 'to' => 'string_list'],
        'role.permissions_changed' => ['permissions' => 'string_list'],
        'role.created' => ['name' => 'role_name', 'permissions' => 'string_list'],
        'role.renamed' => ['from' => 'role_name', 'name' => 'role_name'],
        'role.deleted' => ['name' => 'role_name'],
        'child.created' => ['rut_provided' => 'bool', 'duplicate_review_required' => 'bool'],
        'child.duplicate_review_required' => ['candidate_count' => 'int'],
        'child.rut_recorded' => [],
        'child.duplicate_reviewed' => ['decision' => 'duplicate_decision'],
        'guardian.created' => ['rut_protected' => 'bool'],
        'supplier.created' => ['rut_protected' => 'bool'],
        'supplier.updated' => ['rut_protected' => 'bool'],
        'supplier.deleted' => [],
        'purchase.created' => [],
        'purchase.updated' => [],
        'purchase.status_changed' => ['from' => 'purchase_status', 'to' => 'purchase_status'],
        'campaign.created' => ['year' => 'int'],
        'campaign.updated' => ['fields' => 'campaign_fields'],
        'campaign.status_changed' => ['from' => 'campaign_status', 'to' => 'campaign_status'],
        'campaign.deleted' => ['year' => 'int'],
        'sector.created' => [],
        'sector.updated' => ['fields' => 'sector_fields'],
        'sector.deleted' => [],
        'organization.created' => ['sector_id' => 'int', 'is_active' => 'bool'],
        'organization.updated' => ['sector_id' => 'int', 'previous_sector_id' => 'int', 'is_active' => 'bool', 'fields' => 'organization_fields'],
        'organization.membership_granted' => ['user_id' => 'int', 'organization_id' => 'int'],
        'organization.membership_revoked' => ['user_id' => 'int', 'organization_id' => 'int'],
        'delivery_point.created' => ['sector_id' => 'int'],
        'delivery_point.updated' => ['fields' => 'delivery_point_fields'],
        'delivery_point.deleted' => [],
        'delivery_point.schedule_changed' => ['campaign_id' => 'int', 'pending_count' => 'int'],
        'child.guardian_linked' => ['guardian_id' => 'int', 'is_primary' => 'bool', 'authorized_to_collect' => 'bool'],
        'child.guardian_link_ended' => ['guardian_id' => 'int'],
        'campaign_registration.created' => ['campaign_id' => 'int', 'child_id' => 'int', 'delivery_point_id' => 'int'],
        'campaign_registration.cancelled' => [],
        'campaign_registration.duplicate_justified' => ['candidate_count' => 'int'],
        'municipal_review.decided' => ['registration_id' => 'int', 'decision' => 'municipal_decision'],
        'registration_rejection.requested' => ['registration_id' => 'int'],
        'registration_rejection.approved' => ['registration_id' => 'int'],
        'registration_rejection.denied' => ['registration_id' => 'int'],
        'user.delivery_point_changed' => ['previous_delivery_point_id' => 'int', 'delivery_point_id' => 'int'],
        'inventory.reserved' => ['quantity' => 'int', 'toy_id' => 'int'],
        'inventory.reservation_cancelled' => ['quantity' => 'int'],
        'delivery.created' => ['registration_id' => 'int', 'item_count' => 'int', 'recipient_type' => 'recipient_type', 'id_scan_format' => 'id_scan_format'],
        'delivery.subsidiary_pickup' => ['registration_id' => 'int', 'organization_id' => 'int'],
        'delivery.voided' => ['approved_by' => 'int'],
        'delivery.authorization_issued' => ['method' => 'authorization_method'],
        'delivery.authorization_documented' => ['method' => 'authorization_method'],
        'delivery.authorization_revoked' => ['method' => 'authorization_method'],
        'delivery.void_approval_issued' => ['operator_id' => 'int'],
        'delivery.photo_uploaded' => ['delivery_id' => 'int'],
        'delivery.receipt_viewed' => ['delivery_id' => 'int'],
        'delivery.signature_downloaded' => ['delivery_id' => 'int'],
        'delivery.photo_downloaded' => ['delivery_id' => 'int'],
        'delivery.evidence_access_denied' => ['operation' => 'evidence_operation'],
        'purchase.receipt_posted' => ['quantity' => 'int', 'purchase_id' => 'int'],
        'planning.exported' => ['row_count' => 'int'],
        'projection.exported' => ['row_count' => 'int'],
        'report.exported' => ['report' => 'report_name', 'format' => 'report_format', 'row_count' => 'int', 'filters' => 'report_filters', 'result' => 'report_result'],
    ];

    public static function sanitize(string $event, array $metadata): array
    {
        $schema = self::SCHEMAS[$event] ?? [];
        $safe = [];

        foreach ($schema as $key => $type) {
            if (! array_key_exists($key, $metadata)) {
                continue;
            }

            $value = $metadata[$key];
            $sanitized = match ($type) {
                'bool' => is_bool($value) ? $value : null,
                'int' => is_int($value) && $value >= 0 ? $value : null,
                'string_list' => self::safeStringList($value),
                'role_name' => is_string($value) && preg_match('/\A[\pL\pN][\pL\pN ._-]{2,59}\z/u', $value) ? $value : null,
                'user_fields' => self::safeUserFields($value),
                'renewal_reason' => in_array($value, ['continuity_review', 'assignment_extended', 'expiry_alignment'], true) ? $value : null,
                'campaign_fields' => self::safeFields($value, ['name', 'description', 'year', 'starts_on', 'ends_on']),
                'sector_fields' => self::safeFields($value, ['code', 'name', 'is_active']),
                'organization_fields' => self::safeFields($value, ['sector_id', 'name', 'type', 'is_active']),
                'delivery_point_fields' => self::safeFields($value, ['sector_id', 'code', 'name', 'address', 'is_active']),
                'campaign_status' => in_array($value, ['draft', 'open', 'closed', 'archived'], true) ? $value : null,
                'purchase_status' => is_string($value) ? PurchaseStatus::tryFrom($value)?->value : null,
                'report_name' => is_string($value) && (isset(CampaignReporting::LABELS[$value]) || $value === 'accountability') ? $value : null,
                'report_filters' => is_array($value) ? array_filter($value, static fn ($item, $key) => in_array($key, [
                    'campaign_id', 'year', 'sector_id', 'organization_id', 'organization_type', 'point_id', 'sex', 'age_group',
                    'status', 'validation_status', 'registration_from', 'registration_to', 'delivery_from', 'delivery_to', 'from', 'to',
                ], true) && (is_int($item) || (is_string($item) && preg_match('/\A[a-zA-Z0-9_-]{1,32}\z/', $item))), ARRAY_FILTER_USE_BOTH) : null,
                'report_result' => in_array($value, ['generated', 'failed'], true) ? $value : null,
                'report_format' => in_array($value, ['csv', 'xlsx'], true) ? $value : null,
                'duplicate_decision' => in_array($value, ['no_duplicado', 'duplicado_confirmado'], true) ? $value : null,
                'authorization_method' => in_array($value, ['codigo_unico', 'presencial'], true) ? $value : null,
                'recipient_type' => in_array($value, ['apoderado', 'tercero_autorizado', 'retiro_subsidiario'], true) ? $value : null,
                'municipal_decision' => in_array($value, ['validated', 'observed', 'distinct', 'duplicate'], true) ? $value : null,
                'id_scan_format' => in_array($value, ['qr', 'pdf417'], true) ? $value : null,
                'evidence_operation' => in_array($value, ['view', 'download', 'upload'], true) ? $value : null,
                default => null,
            };

            if ($sanitized !== null) {
                $safe[$key] = $sanitized;
            }
        }

        return $safe;
    }

    private static function safeStringList(mixed $value): ?array
    {
        if (! is_array($value) || count($value) > 100) {
            return null;
        }

        $items = [];
        foreach ($value as $item) {
            // Se admiten espacios porque los roles creados desde el panel pueden tenerlos.
            if (! is_string($item) || ! preg_match('/^[\pL\pN _.-]{1,100}$/u', $item)) {
                return null;
            }
            $items[] = $item;
        }

        return array_values($items);
    }

    private static function safeUserFields(mixed $value): ?array
    {
        if (! is_array($value) || count($value) > 10) {
            return null;
        }

        foreach ($value as $field) {
            if (! is_string($field) || ! in_array($field, ['name', 'email'], true)) {
                return null;
            }
        }

        return array_values($value);
    }

    private static function safeFields(mixed $value, array $allowed): ?array
    {
        if (! is_array($value) || count($value) > count($allowed)) {
            return null;
        }

        foreach ($value as $field) {
            if (! is_string($field) || ! in_array($field, $allowed, true)) {
                return null;
            }
        }

        return array_values($value);
    }
}
