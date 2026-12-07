<?php

namespace App\Support;

final class PermissionCatalog
{
    public const REQUEST_REJECTION = 'campaign_registrations.rejection.request';

    public const REVIEW_REJECTION = 'campaign_registrations.rejection.review';

    public const PORTAL = ['campaign_registrations.create', 'campaign_registrations.view', self::REQUEST_REJECTION];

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
    ];

    public const ROLE_PERMISSIONS = [
        RoleNames::ADMINISTRATOR => self::ALL,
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
        ],
        RoleNames::DELIVERER => [
            'children.view',
            'deliveries.register',
            'deliveries.receipts.view_own',
            'deliveries.evidence.download_own',
            'deliveries.evidence.upload_own',
        ],
    ];
}
