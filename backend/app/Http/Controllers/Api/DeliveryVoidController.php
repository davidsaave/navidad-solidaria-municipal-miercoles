<?php

namespace App\Http\Controllers\Api;

use App\Enums\DeliveryStatus;
use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\DeliveryService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

class DeliveryVoidController extends Controller
{
    public function approve(Request $request, Delivery $delivery, ActivityLogger $audit)
    {
        $data = $request->validate([
            'operator_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $approver = $request->user();
        $operator = User::query()->where('is_active', true)->findOrFail($data['operator_id']);
        abort_unless($operator->can('deliveries.register'), 403);
        $this->ensureScope($operator, $delivery);
        if ($operator->is($approver) || $delivery->status !== DeliveryStatus::Delivered) {
            throw ValidationException::withMessages(['approval' => 'La aprobación exige a otro usuario y una entrega vigente.']);
        }
        $expires = now()->addMinutes(5);
        $token = Crypt::encryptString(json_encode([
            'purpose' => 'delivery-void', 'delivery' => $delivery->id, 'approver' => $approver->id,
            'operator' => $operator->id, 'reason' => hash('sha256', trim($data['reason'])), 'expires' => $expires->timestamp,
        ], JSON_THROW_ON_ERROR));
        $audit->record('delivery.void_approval_issued', $approver, $delivery, ['operator_id' => $operator->id]);

        return response()->json(['data' => ['approval' => $token, 'expires_at' => $expires->toISOString()]], 201, ['Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request, Delivery $delivery, DeliveryService $service)
    {
        $this->ensureScope($request->user(), $delivery);
        $data = $request->validate([
            'approval' => ['required', 'string', 'max:2048'], 'reason' => ['required', 'string', 'max:1000'],
        ]);
        try {
            $approval = json_decode(Crypt::decryptString($data['approval']), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            $approval = null;
        }
        if (($approval['purpose'] ?? null) !== 'delivery-void' || $approval['delivery'] !== $delivery->id
            || $approval['operator'] !== $request->user()->id || $approval['expires'] <= now()->timestamp
            || ! hash_equals($approval['reason'], hash('sha256', trim($data['reason'])))) {
            throw ValidationException::withMessages(['approval' => 'La aprobación no corresponde a esta anulación o ha vencido.']);
        }
        $approver = User::query()->where('is_active', true)->findOrFail($approval['approver']);
        abort_unless($approver->can('deliveries.void'), 403);
        $record = $service->void($request->user(), $approver, $delivery, $data['reason']);

        return response()->json(['data' => $record->only(['id', 'status', 'voided_by', 'void_approved_by', 'voided_at'])]);
    }

    private function ensureScope(User $operator, Delivery $delivery): void
    {
        abort_unless($operator->can('deliveries.receipts.view') || (int) $delivery->delivered_by === (int) $operator->id, 404);
    }
}
