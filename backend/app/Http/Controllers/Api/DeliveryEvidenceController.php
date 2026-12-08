<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\DeliveryEvidence;
use App\Services\DeliveryEvidenceService;
use Illuminate\Http\Request;
use Psr\Http\Message\StreamInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DeliveryEvidenceController extends Controller
{
    public function __construct(private readonly DeliveryEvidenceService $evidence) {}

    public function receipt(Delivery $delivery, Request $request)
    {
        $receipt = $this->evidence->receipt($request->user(), $delivery);

        $registration = $delivery->registration->loadMissing(['campaign', 'organization', 'deliveryPoint.sector']);

        return response()->json(['data' => $receipt->toArray() + [
            'campaign' => $registration->campaign->name,
            'organization' => $registration->organization?->name,
            'sector' => $registration->deliveryPoint->sector->name,
            'delivery_point' => $registration->deliveryPoint->only(['id', 'name']),
            'delivery_status' => $delivery->status,
            'id_scan' => $delivery->id_scan_format ? ['format' => $delivery->id_scan_format, 'scanned_at' => $delivery->id_scanned_at] : null,
            'subsidiary' => $delivery->subsidiary_justification === null ? null : [
                'justification' => $delivery->subsidiary_justification,
                'representative_name' => $delivery->representative_name,
                'organization' => $delivery->representativeOrganization?->name,
                'signed_at' => $delivery->representative_signed_at,
            ],
        ]], 200, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function photos(Delivery $delivery, Request $request)
    {
        return response()->json($this->evidence->photos($request->user(), $delivery), headers: ['Cache-Control' => 'private, no-store']);
    }

    public function signature(Delivery $delivery, Request $request): StreamedResponse
    {
        [$stream, $mime] = $this->evidence->signature($request->user(), $delivery);

        return $this->privateDownload($stream, $mime, 'delivery-signature-'.$delivery->id);
    }

    public function uploadPhoto(Delivery $delivery, Request $request)
    {
        $validated = $request->validate(['photo' => ['required', 'file', 'image', 'mimes:jpeg,png,webp', 'max:5120']]);
        $evidence = $this->evidence->uploadPhoto($request->user(), $delivery, $validated['photo']);

        return response()->json(['data' => ['id' => $evidence->id]], 201);
    }

    public function downloadPhoto(DeliveryEvidence $evidence, Request $request): StreamedResponse
    {
        [$stream, $mime] = $this->evidence->photo($request->user(), $evidence);

        return $this->privateDownload($stream, $mime, 'delivery-photo-'.$evidence->id);
    }

    private function privateDownload(StreamInterface $stream, string $mime, string $filename): StreamedResponse
    {
        return response()->streamDownload(
            function () use ($stream): void {
                try {
                    while (! $stream->eof()) {
                        echo $stream->read(8192);
                    }
                } finally {
                    $stream->close();
                }
            },
            $filename,
            ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'],
        );
    }
}
