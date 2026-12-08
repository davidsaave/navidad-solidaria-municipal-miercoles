<?php

namespace App\Support;

/** CR-08: nombres legibles de los eventos de auditoría y cuáles se consideran operaciones críticas. */
final class AuditEvents
{
    public const CRITICAL = [
        'user.created', 'user.deleted', 'user.deactivated', 'user.activated', 'user.roles_changed', 'user.registration_permissions_changed',
        'role.created', 'role.renamed', 'role.deleted', 'role.permissions_changed', 'auth.password_reset', 'auth.password_changed', 'user.password_reset_by_admin',
        'campaign_registration.duplicate_justified', 'child.duplicate_reviewed', 'municipal_review.decided',
        'delivery.subsidiary_pickup', 'delivery.voided', 'delivery.authorization_issued', 'delivery.authorization_documented',
        'registration_rejection.approved',
    ];

    public const LABELS = [
        'auth.login_failed' => 'Inicio de sesión fallido',
        'auth.login_denied_inactive' => 'Inicio de sesión de cuenta inactiva',
        'auth.login_succeeded' => 'Inicio de sesión',
        'auth.logout' => 'Cierre de sesión',
        'auth.password_reset' => 'Restablecimiento de contraseña',
        'auth.password_changed' => 'Cambio de contraseña',
        'user.password_reset_by_admin' => 'Contraseña restablecida por administración',
        'user.created' => 'Creación de usuario',
        'user.updated' => 'Edición de usuario',
        'user.activated' => 'Activación de usuario',
        'user.deactivated' => 'Desactivación de usuario',
        'user.deleted' => 'Eliminación de usuario',
        'user.roles_changed' => 'Cambio de roles de usuario',
        'user.registration_permissions_changed' => 'Cambio de permisos de inscripción',
        'user.delivery_point_changed' => 'Cambio de punto de entrega del usuario',
        'role.created' => 'Creación de rol',
        'role.renamed' => 'Cambio de nombre de rol',
        'role.deleted' => 'Eliminación de rol',
        'role.permissions_changed' => 'Cambio de permisos de rol',
        'campaign.created' => 'Creación de campaña',
        'campaign.updated' => 'Edición de campaña',
        'campaign.status_changed' => 'Cambio de estado de campaña',
        'organization.created' => 'Creación de organización',
        'organization.updated' => 'Edición de organización',
        'organization.membership_granted' => 'Vinculación a organización',
        'organization.membership_revoked' => 'Desvinculación de organización',
        'campaign_registration.created' => 'Inscripción creada',
        'campaign_registration.cancelled' => 'Inscripción anulada',
        'campaign_registration.duplicate_justified' => 'Duplicidad justificada',
        'child.duplicate_reviewed' => 'Revisión de duplicidad',
        'municipal_review.decided' => 'Decisión de validación municipal',
        'registration_rejection.requested' => 'Solicitud de rechazo',
        'registration_rejection.approved' => 'Rechazo aprobado',
        'registration_rejection.denied' => 'Rechazo denegado',
        'inventory.reserved' => 'Reserva de juguete',
        'inventory.reservation_cancelled' => 'Reserva cancelada',
        'delivery.created' => 'Entrega registrada',
        'delivery.subsidiary_pickup' => 'Retiro subsidiario',
        'delivery.voided' => 'Entrega anulada',
        'delivery.authorization_issued' => 'Autorización de retiro emitida',
        'delivery.authorization_documented' => 'Autorización presencial documentada',
        'delivery.authorization_revoked' => 'Autorización de retiro revocada',
        'delivery.void_approval_issued' => 'Aprobación de anulación emitida',
        'report.exported' => 'Exportación de reporte',
        'planning.exported' => 'Exportación de planificación',
        'projection.exported' => 'Exportación de proyección de compras',
    ];

    public static function label(string $event): string
    {
        return self::LABELS[$event] ?? $event;
    }
}
