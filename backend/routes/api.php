<?php

use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\Api\AdministrativeContinuityController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CampaignController;
use App\Http\Controllers\Api\CampaignRegistrationController;
use App\Http\Controllers\Api\ChildController;
use App\Http\Controllers\Api\DeliveryEvidenceController;
use App\Http\Controllers\Api\DeliveryPointController;
use App\Http\Controllers\Api\DeliveryVoidController;
use App\Http\Controllers\Api\DeliveryWorkflowController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\MunicipalAccountabilityController;
use App\Http\Controllers\Api\MunicipalPlanningController;
use App\Http\Controllers\Api\MunicipalProjectionController;
use App\Http\Controllers\Api\MunicipalReviewController;
use App\Http\Controllers\Api\OrganizationController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\RegistrationRejectionController;
use App\Http\Controllers\Api\ReportingController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SectorController;
use App\Http\Controllers\Api\ToyAssignmentController;
use App\Http\Controllers\Api\ToyCatalogController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:login')->post('/login', [AuthController::class, 'login']);
Route::middleware('throttle:password-reset-request')->post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::middleware('throttle:password-reset-submit')->post('/reset-password', [AuthController::class, 'resetPassword']);

Route::middleware(['auth:sanctum', 'active', 'password.changed'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::middleware('throttle:password-change')->put('/password', [AuthController::class, 'changePassword']);

    Route::middleware('can:reports.view')->group(function (): void {
        Route::get('/dashboard', [ReportingController::class, 'dashboard']);
        Route::get('/dashboard/summary', [ReportingController::class, 'summary']);
        Route::get('/municipal-accountability', [MunicipalAccountabilityController::class, 'index'])->middleware('throttle:30,1');
        Route::post('/municipal-accountability/export', [MunicipalAccountabilityController::class, 'export'])->middleware('throttle:10,1');
        Route::get('/municipal-planning', [MunicipalPlanningController::class, 'index']);
        Route::post('/municipal-planning/export', [MunicipalPlanningController::class, 'export'])->middleware('throttle:10,1');
        Route::get('/municipal-projection', [MunicipalProjectionController::class, 'index'])->middleware('throttle:30,1');
        Route::post('/municipal-projection/export', [MunicipalProjectionController::class, 'export'])->middleware('throttle:10,1');
        Route::get('/reports', [ReportingController::class, 'catalog']);
        Route::get('/reports/{report}', [ReportingController::class, 'index']);
        Route::post('/reports/{report}/export', [ReportingController::class, 'export'])->middleware('throttle:10,1');
    });

    Route::middleware('can:users.deactivate')->group(function (): void {
        Route::get('/administration/continuity', [AdministrativeContinuityController::class, 'index']);
        Route::post('/users/{user}/activation-approval/renewal', [AdministrativeContinuityController::class, 'renew']);
    });

    Route::middleware('can:users.view')->group(function (): void {
        Route::get('/users', [UserController::class, 'index']);
        Route::get('/users/{user}', [UserController::class, 'show']);
    });

    Route::middleware('can:users.create')->post('/users', [UserController::class, 'store']);
    Route::middleware('can:users.update')->patch('/users/{user}', [UserController::class, 'update']);
    Route::middleware('can:users.update')->put('/users/{user}/password', [UserController::class, 'resetPassword']);
    Route::middleware('can:users.update')->put('/users/{user}/delivery-point', [UserController::class, 'assignDeliveryPoint']);
    Route::middleware('can:users.deactivate')->patch('/users/{user}/status', [UserController::class, 'updateStatus']);
    Route::middleware('can:users.deactivate')->delete('/users/{user}', [UserController::class, 'destroy']);
    Route::middleware('can:users.deactivate')->put('/users/{user}/activation-approval', [UserController::class, 'approveActivation']);
    Route::middleware('can:users.deactivate')->delete('/users/{user}/activation-approval', [UserController::class, 'revokeActivation']);
    Route::middleware('can:users.assign_roles')->put('/users/{user}/roles', [UserController::class, 'syncRoles']);

    // Quien crea cuentas (por ejemplo, un Supervisor) necesita conocer los roles y su alcance.
    Route::middleware('can:users.create')->get('/role-options', [RoleController::class, 'options']);
    Route::middleware('can:permissions.manage')->group(function (): void {
        Route::get('/roles', [RoleController::class, 'index']);
        Route::post('/roles', [RoleController::class, 'store']);
        Route::patch('/roles/{role}', [RoleController::class, 'update']);
        Route::delete('/roles/{role}', [RoleController::class, 'destroy']);
        Route::put('/roles/{role}/permissions', [RoleController::class, 'syncPermissions']);
        Route::get('/permissions', [PermissionController::class, 'index']);
    });

    Route::middleware('can:audit.view')->get('/audit-logs', [ActivityLogController::class, 'index']);
    Route::middleware('can:audit.view')->get('/audit-logs/events', [ActivityLogController::class, 'events']);

    Route::middleware('can:campaigns.view')->group(function (): void {
        Route::get('/campaigns', [CampaignController::class, 'index']);
        Route::get('/campaigns/{campaign}', [CampaignController::class, 'show']);
    });
    Route::middleware('can:campaigns.manage')->group(function (): void {
        Route::post('/campaigns', [CampaignController::class, 'store']);
        Route::patch('/campaigns/{campaign}', [CampaignController::class, 'update']);
        Route::patch('/campaigns/{campaign}/status', [CampaignController::class, 'updateStatus']);
        Route::delete('/campaigns/{campaign}', [CampaignController::class, 'destroy']);
    });

    Route::middleware('can:sectors.view')->group(function (): void {
        Route::get('/sectors', [SectorController::class, 'index']);
        Route::get('/sectors/{sector}', [SectorController::class, 'show']);
    });
    Route::middleware('can:users.update')->group(function (): void {
        Route::get('/users/{user}/organizations', [OrganizationController::class, 'memberships']);
        Route::put('/users/{user}/organizations/{organization}', [OrganizationController::class, 'assign']);
        Route::delete('/users/{user}/organizations/{organization}', [OrganizationController::class, 'revoke']);
    });
    // La lista la usan también quienes crean cuentas territoriales; el controlador exige organizations.manage.
    Route::get('/organizations', [OrganizationController::class, 'index']);
    Route::middleware('can:sectors.manage')->group(function (): void {
        Route::post('/organizations', [OrganizationController::class, 'store']);
        Route::patch('/organizations/{organization}', [OrganizationController::class, 'update']);
        Route::post('/sectors', [SectorController::class, 'store']);
        Route::patch('/sectors/{sector}', [SectorController::class, 'update']);
        Route::delete('/sectors/{sector}', [SectorController::class, 'destroy']);
    });

    Route::middleware('can:delivery_points.view')->group(function (): void {
        Route::get('/delivery-points', [DeliveryPointController::class, 'index']);
        Route::get('/delivery-points/{deliveryPoint}', [DeliveryPointController::class, 'show']);
    });
    Route::middleware('can:delivery_points.manage')->group(function (): void {
        Route::post('/delivery-points', [DeliveryPointController::class, 'store']);
        Route::get('/delivery-points/{deliveryPoint}/campaigns/{campaign}/schedule-impact', [DeliveryPointController::class, 'scheduleImpact']);
        Route::patch('/delivery-points/{deliveryPoint}', [DeliveryPointController::class, 'update']);
        Route::delete('/delivery-points/{deliveryPoint}', [DeliveryPointController::class, 'destroy']);
    });

    Route::middleware('can:children.directory.view')->group(function (): void {
        Route::get('/children', [ChildController::class, 'index']);
        Route::get('/children/{child}', [ChildController::class, 'show']);
    });
    Route::middleware('can:children.create')->post('/children/possible-duplicates', [ChildController::class, 'potentialDuplicates']);

    Route::middleware('can:registrations.general.view')->group(function (): void {
        Route::get('/campaign-registrations', [CampaignRegistrationController::class, 'index']);
        Route::get('/campaign-registrations/code/{code}', [CampaignRegistrationController::class, 'showByCode']);
        Route::get('/campaign-registrations/{campaignRegistration}', [CampaignRegistrationController::class, 'show'])->whereNumber('campaignRegistration');
    });
    Route::middleware('can:registrations.general.create')->post('/campaign-registrations', [CampaignRegistrationController::class, 'store']);
    Route::middleware(['can:registrations.general.create', 'can:inventory.manage'])
        ->get('/campaign-registrations/available-toys', [CampaignRegistrationController::class, 'availableToys']);

    Route::middleware('can:registrations.general.view')->group(function (): void {
        Route::get('/municipal-reviews', [MunicipalReviewController::class, 'index']);
        Route::get('/municipal-reviews/{registration}', [MunicipalReviewController::class, 'show']);
        Route::post('/municipal-reviews/{registration}/decisions', [MunicipalReviewController::class, 'store']);
    });

    Route::middleware('can:campaign_registrations.rejection.review')->group(function (): void {
        Route::get('/registration-rejections', [RegistrationRejectionController::class, 'reviewQueue']);
        Route::post('/registration-rejections/{rejection}/decision', [RegistrationRejectionController::class, 'resolve'])->whereNumber('rejection');
    });
    Route::prefix('portal')->name('portal.')->middleware('can:portal.access')->group(function (): void {
        Route::middleware('can:campaign_registrations.rejection.request')->group(function (): void {
            Route::get('/rejections', [RegistrationRejectionController::class, 'own']);
            Route::post('/rejections/lookup', [RegistrationRejectionController::class, 'lookup'])->middleware('throttle:30,1');
            Route::post('/rejections', [RegistrationRejectionController::class, 'store'])->middleware('throttle:30,1');
        });
        Route::get('/registration-options', [CampaignRegistrationController::class, 'portalOptions'])->middleware('can:campaign_registrations.create');
        Route::get('/registration-toys', [CampaignRegistrationController::class, 'portalAvailableToys'])->middleware('can:campaign_registrations.create');
        Route::post('/registrations', [CampaignRegistrationController::class, 'store'])->name('registration.store')->middleware(['can:campaign_registrations.create', 'throttle:30,1']);
        Route::post('/registration-search', [CampaignRegistrationController::class, 'portalSearch'])->middleware(['can:campaign_registrations.view', 'throttle:30,1']);
    });

    Route::middleware('can:inventory.manage')->group(function (): void {
        Route::get('/toys', [ToyCatalogController::class, 'operationalStock']);
        Route::post('/toys', [ToyCatalogController::class, 'createWithStock']);
        Route::post('/toys/{toy}/replenishments', [ToyCatalogController::class, 'replenish'])->whereNumber('toy');
        Route::post('/toys/{toy}/distributions', [ToyCatalogController::class, 'distribute'])->whereNumber('toy');
        Route::get('/toys/{toy}', [ToyCatalogController::class, 'toy'])->whereNumber('toy');
        Route::get('/inventory/balances', [InventoryController::class, 'balances']);
        Route::get('/inventory/movements', [InventoryController::class, 'movements']);
        Route::get('/inventory/alerts', [InventoryController::class, 'alerts']);
    });

    Route::pattern('registration', '[0-9]+');
    Route::pattern('delivery', '[0-9]+');
    Route::middleware(['can:inventory.manage', 'can:registrations.general.view'])->group(function (): void {
        Route::get('/campaign-registrations/{registration}/assignment-options', [ToyAssignmentController::class, 'options']);
        Route::get('/campaign-registrations/{registration}/assignments', [ToyAssignmentController::class, 'index']);
        Route::post('/campaign-registrations/{registration}/assignments', [ToyAssignmentController::class, 'store']);
        Route::post('/campaign-registrations/{registration}/assignments/{assignment}/cancel', [ToyAssignmentController::class, 'cancel'])->whereNumber('assignment');
    });
    Route::middleware('can:deliveries.register')->group(function (): void {
        Route::get('/deliveries', [DeliveryWorkflowController::class, 'history']);
        Route::post('/deliveries/lookup', [DeliveryWorkflowController::class, 'lookup'])->middleware('throttle:30,1');
        Route::post('/campaign-registrations/{registration}/deliveries', [DeliveryWorkflowController::class, 'store'])->middleware('throttle:30,1');
        Route::post('/deliveries/{delivery}/void', [DeliveryVoidController::class, 'store'])->middleware('can:deliveries.void');
        Route::post('/deliveries/{delivery}/void-approval', [DeliveryVoidController::class, 'approve'])->middleware('can:deliveries.void');
        Route::get('/deliveries/pending', [DeliveryWorkflowController::class, 'pending']);
        Route::get('/deliveries/summary', [DeliveryWorkflowController::class, 'summary']);
    });
    Route::get('/deliveries/{delivery}/receipt', [DeliveryEvidenceController::class, 'receipt']);
    Route::get('/deliveries/{delivery}/evidence', [DeliveryEvidenceController::class, 'photos']);
    Route::get('/deliveries/{delivery}/receipt/signature', [DeliveryEvidenceController::class, 'signature']);
    Route::post('/deliveries/{delivery}/evidence', [DeliveryEvidenceController::class, 'uploadPhoto']);
    Route::get('/delivery-evidence/{evidence}/download', [DeliveryEvidenceController::class, 'downloadPhoto']);
});
