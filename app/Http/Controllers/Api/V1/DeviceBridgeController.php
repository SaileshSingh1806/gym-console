<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DeviceAccessCommand;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceBridgeController extends Controller
{
    private function authenticateBridge(Request $request): ?Tenant
    {
        $secret = trim((string) ($request->header('X-Bridge-Secret') ?? ''));
        if (strlen($secret) < 20) {
            return null;
        }

        $tenant = Tenant::where('settings->mac_bridge_secret', $secret)->first();
        if (! $tenant) {
            return null;
        }

        $stored = (string) ($tenant->settings['mac_bridge_secret'] ?? '');

        return $stored !== '' && hash_equals($stored, $secret) ? $tenant : null;
    }

    public function pendingCommands(Request $request): JsonResponse
    {
        $tenant = $this->authenticateBridge($request);
        if (! $tenant) {
            return response()->json(['success' => false, 'message' => 'Unauthorized bridge secret.'], 401);
        }

        $commands = DeviceAccessCommand::withoutGlobalScopes()
            ->with(['device', 'member', 'trainer'])
            ->where('tenant_id', $tenant->id)
            ->where('status', 'pending')
            ->where('attempts', '<', 5)
            ->orderBy('id')
            ->limit(25)
            ->get();

        $payload = [];
        foreach ($commands as $cmd) {
            $device = $cmd->device;
            if (! $device || empty($device->ip_address)) {
                $cmd->update([
                    'status' => 'failed',
                    'last_error' => 'Device IP address is missing.',
                    'attempts' => $cmd->attempts + 1,
                ]);
                continue;
            }

            $cmd->update([
                'attempts' => $cmd->attempts + 1,
                'dispatched_at' => now(),
            ]);

            $payload[] = [
                'id' => $cmd->id,
                'device_id' => $device->id,
                'device_name' => $device->name,
                'ip_address' => $device->ip_address,
                'port' => (int) ($device->port ?: 80),
                'username' => $device->username ?: 'admin',
                'password' => (string) ($device->password ?? ''),
                'employee_no' => $cmd->employee_no,
                'member_name' => $cmd->member?->full_name ?? $cmd->trainer?->full_name ?? 'User',
                'action' => $cmd->action,
            ];
        }

        return response()->json([
            'success' => true,
            'commands' => $payload,
        ]);
    }

    public function ackCommand(Request $request, int $id): JsonResponse
    {
        $tenant = $this->authenticateBridge($request);
        if (! $tenant) {
            return response()->json(['success' => false, 'message' => 'Unauthorized bridge secret.'], 401);
        }

        $validated = $request->validate([
            'status' => 'required|in:completed,failed',
            'error' => 'nullable|string|max:1000',
        ]);

        $cmd = DeviceAccessCommand::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->findOrFail($id);

        if ($validated['status'] === 'completed') {
            $cmd->update([
                'status' => 'completed',
                'completed_at' => now(),
                'last_error' => null,
            ]);
        } else {
            $cmd->update([
                'status' => $cmd->attempts >= 5 ? 'failed' : 'pending',
                'last_error' => $validated['error'] ?? 'Device communication failed.',
            ]);
        }

        return response()->json(['success' => true]);
    }

    public function pushStaffPunches(Request $request, \App\Services\StaffAttendanceService $service): JsonResponse
    {
        $tenant = $this->authenticateBridge($request);
        if (! $tenant) {
            return response()->json(['success' => false, 'message' => 'Unauthorized bridge secret.'], 401);
        }

        $validated = $request->validate([
            'punches' => 'required|array|min:1|max:500',
            'punches.*.machine_user_id' => 'required|string|max:64',
            'punches.*.machine_user_name' => 'nullable|string|max:120',
            'punches.*.punch_time' => 'required|date',
            'punches.*.device_id' => 'nullable|integer',
            'punches.*.transaction_id' => 'nullable|string|max:20',
            'punches.*.device_serial' => 'nullable|string|max:120',
            'punches.*.device_uid' => 'nullable|string|max:120',
            'punches.*.attend_stat' => 'nullable|string|max:64',
            'punches.*.verification_mode' => 'nullable|string|max:64',
        ]);

        $inserted = 0;
        $duplicates = 0;

        foreach ($validated['punches'] as $row) {
            $res = $service->ingestPunch(
                $tenant->id,
                $row['machine_user_id'],
                \Carbon\Carbon::parse($row['punch_time']),
                $row['machine_user_name'] ?? null,
                $row['device_id'] ?? null,
                null,
                'z305_bridge',
                $row
            );

            if ($res['inserted']) {
                $inserted++;
            } elseif ($res['duplicate']) {
                $duplicates++;
            }
        }

        return response()->json([
            'success' => true,
            'inserted' => $inserted,
            'duplicates' => $duplicates,
        ]);
    }
}
