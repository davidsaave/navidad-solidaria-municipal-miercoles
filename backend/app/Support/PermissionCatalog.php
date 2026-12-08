<?php

namespace App\Support;

final class PermissionCatalog
{
    public const REQUEST_REJECTION = 'campaign_registrations.rejection.request';

    public const REVIEW_REJECTION = 'campaign_registrations.rejection.review';

    public const PORTAL = ['campaign_registrations.create', 'campaign_registrations.view', self::REQUEST_REJECTION];

    /** Limita los datos a las organizaciones asociadas a la cuenta (JJVV, jardines u otras). */
    public const SCOPE_ORGANIZATION = 'scope.organization';

    /** Limita la cuenta a su punto de entrega asignado. */
    public const SCOPE_DELIVERY_POINT = 'scope.delivery_point';

    public const SCOPES = [self::SCOPE_ORGANIZATION, self::SCOPE_DELIVERY_POINT];

    /** Únicos permisos que tienen efecto en una cuenta limitada a su punto de entrega. */
    public const DELIVERY_POINT_EFFECTIVE = [
        'deliveries.register',
        'deliveries.receipts.view_own',
        'deliveries.evidence.download_own',
        'deliveries.evidence.upload_own',
    ];

    /**
     * Permisos de un rol que no tendrán efecto por su alcance (CR-03): una cuenta limitada a su
     * punto de entrega solo entrega, y una limitada a su organización solo usa el portal de inscripción.
     */
    public static function ineffectiveFor(array $names): array
    {
        $effective = match (true) {
            in_array(self::SCOPE_DELIVERY_POINT, $names, true) => self::DELIVERY_POINT_EFFECTIVE,
            in_array(self::SCOPE_ORGANIZATION, $names, true) => self::PORTAL,
            default => null,
        };

        return $effective === null ? [] : array_values(array_diff($names, $effective, self::SCOPES));
    }

    public const ALL = [
        self::REQUEST_REJECTION,
        self::REVIEW_REJECTION,
        'users.view',
        'users.create',
        'users.update',
        'users.deactivate',
        'users.assign_roles',
        'permissions.manage',
        'children.view',
        'children.directory.view',
        'children.create',
        'children.update',
        'campaigns.view',
        'campaigns.manage',
        'sectors.view',
        'sectors.manage',
        'delivery_points.view',
        'delivery_points.manage',
        'campaign_registrations.view',
        'campaign_registrations.create',
        'inventory.manage',
        'purchases.manage',
        'deliveries.register',
        'deliveries.receipts.view',
        'deliveries.evidence.download',
        'deliveries.evidence.upload',
        'deliveries.receipts.view_own',
        'deliveries.evidence.download_own',
        'deliveries.evidence.upload_own',
        'reports.view',
        'audit.view',
        'deliveries.void',
        'reports.municipal',
        'toys.catalog.manage',
        'organizations.manage',
        'campaign_registrations.review',
        self::SCOPE_ORGANIZATION,
        self::SCOPE_DELIVERY_POINT,
    ];

    /** Permisos iniciales del rol Supervisor (CR-01); luego se ajustan desde el panel. */
    public const SUPERVISOR_PERMISSIONS = [
        'users.view', 'users.create', 'users.update', 'organizations.manage',
        'children.view', 'children.directory.view', 'children.create', 'children.update',
        'campaigns.view', 'sectors.view', 'delivery_points.view',
        'campaign_registrations.view', 'campaign_registrations.create', 'inventory.manage',
        'deliveries.register', 'deliveries.evidence.upload',
        'deliveries.receipts.view_own', 'deliveries.evidence.download_own', 'deliveries.evidence.upload_own',
        'reports.view', 'audit.view',
    ];

    public const ROLE_PERMISSIONS = [
        RoleNames::ADMINISTRATOR => [
            self::REQUEST_REJECTION, self::REVIEW_REJECTION,
            'users.view', 'users.create', 'users.update', 'users.deactivate', 'users.assign_roles', 'permissions.manage',
            'children.view', 'children.directory.view', 'children.create', 'children.update',
            'campaigns.view', 'campaigns.manage', 'sectors.view', 'sectors.manage',
            'delivery_points.view', 'delivery_points.manage', 'campaign_registrations.view', 'campaign_registrations.create',
            'inventory.manage', 'purchases.manage', 'deliveries.register', 'deliveries.receipts.view',
            'deliveries.evidence.download', 'deliveries.evidence.upload', 'deliveries.receipts.view_own',
            'deliveries.evidence.download_own', 'deliveries.evidence.upload_own', 'reports.view', 'audit.view', 'deliveries.void',
            'reports.municipal', 'toys.catalog.manage', 'organizations.manage', 'campaign_registrations.review',
        ],
        RoleNames::COORDINATOR => [
            'users.view',
            'children.view',
            'children.directory.view',
            'children.create',
            'children.update',
            'campaigns.view',
            'campaigns.manage',
            'sectors.view',
            'sectors.manage',
            'delivery_points.view',
            'delivery_points.manage',
            'campaign_registrations.view',
            'campaign_registrations.create',
            'inventory.manage',
            'purchases.manage',
            'deliveries.register',
            'deliveries.receipts.view',
            'deliveries.evidence.download',
            'reports.view',
            'audit.view',
            'deliveries.void',
        ],
        RoleNames::MANAGER => [
            'children.view',
            'children.directory.view',
            'children.create',
            'children.update',
            'campaigns.view',
            'sectors.view',
            'delivery_points.view',
            'campaign_registrations.view',
            'campaign_registrations.create',
            'inventory.manage',
            'deliveries.register',
            'deliveries.evidence.upload',
            self::SCOPE_ORGANIZATION,
        ],
        RoleNames::DELIVERER => [
            self::SCOPE_DELIVERY_POINT,
            'children.view',
            'deliveries.register',
            'deliveries.receipts.view_own',
            'deliveries.evidence.download_own',
            'deliveries.evidence.upload_own',
        ],
    ];
}
