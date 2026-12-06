<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Services\AccessControl\AccessControlService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceWebhookController extends Controller
{
    public function __construct(
        protected AccessControlService $accessControlService
    ) {}

    public function handleEvent(Request $request): JsonResponse
    {
        $payload = $request->all();

        foreach (['event_log', 'AccessControllerEvent'] as $jsonKey) {
            if (isset($payload[$jsonKey]) && is_string($payload[$jsonKey])) {
                $decoded = json_decode($payload[$jsonKey], true);
                if (is_array($decoded)) {
                    $payload = array_merge($payload, $decoded);
                }
            }
        }

        $secret = $request->header('X-Device-Secret')
            ?? $request->query('device_secret')
            ?? ($payload['device_secret'] ?? null);

        $identifier = $request->header('X-Device-Serial')
            ?? ($payload['serial_number'] ?? null)
            ?? ($payload['macAddress'] ?? null)
            ?? ($payload['ipAddress'] ?? null)
            ?? ($payload['AccessControllerEvent']['serialNo'] ?? null);

        $device = null;

        if ($secret) {
            $device = Device::withoutGlobalScopes()->where('device_secret', $secret)->first();
        } elseif ($identifier) {
            $device = Device::withoutGlobalScopes()->where(function ($q) use ($identifier) {
                $q->where('serial_number', $identifier)
                    ->orWhere('ip_address', $identifier);
            })->first();
        }

        if (! $device) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized device or unknown device identifier. Pass X-Device-Secret header or ?device_secret= query parameter.',
            ], 401);
        }

        if ($device->tenant) {
            TenantContext::setTenant($device->tenant);
        }
        if ($device->branch) {
            TenantContext::setBranch($device->branch);
        }

        $device->update([
            'status' => 'ONLINE',
            'last_seen_at' => now(),
        ]);

        if (! empty($payload['bridge_heartbeat'])) {
            return response()->json([
                'success' => true,
                'result' => [
                    'heartbeat' => true,
                    'status' => 'ONLINE',
                ],
            ]);
        }

        $result = $this->accessControlService->processDeviceEvent($device, $payload);

        return response()->json([
            'success' => true,
            'result' => $result,
        ]);
    }
}
