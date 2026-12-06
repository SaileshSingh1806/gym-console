<?php

namespace App\Services\AccessControl;

use App\Models\AccessLog;
use App\Models\Device;
use App\Models\Member;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AccessControlService
{
    public function __construct(
        protected AttendanceService $attendanceService
    ) {}

    public function getDriver(Device $device): DeviceDriverInterface
    {
        return match ($device->type) {
            'hikvision_facial', 'hikvision_turnstile' => new HikvisionISAPIDriver,
            'essl_desktop' => new EsslDesktopDriver,
            'zkteco_biometric' => new ZktecoDriver,
            default => new GenericDeviceDriver,
        };
    }

    /**
     * Pull historical/recent access logs from a Hikvision terminal and ingest new scans.
     *
     * @return array{success: bool, fetched: int, synced: int, granted: int, denied: int, unmapped: int, skipped_duplicates: int, error: ?string}
     */
    public function syncDeviceEvents(Device $device, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $driver = $this->getDriver($device);
        if (! method_exists($driver, 'fetchAccessEvents')) {
            return [
                'success' => false,
                'fetched' => 0,
                'synced' => 0,
                'granted' => 0,
                'denied' => 0,
                'unmapped' => 0,
                'skipped_duplicates' => 0,
                'error' => 'Selected device protocol does not support direct event pulling.',
            ];
        }

        $startTime = ($from ?? now()->startOfDay())->copy();
        $endTime = ($to ?? now())->copy();
        $pull = $driver->fetchAccessEvents($device, $startTime, $endTime);

        if (! $pull['success']) {
            return [
                'success' => false,
                'fetched' => 0,
                'synced' => 0,
                'granted' => 0,
                'denied' => 0,
                'unmapped' => 0,
                'skipped_duplicates' => 0,
                'error' => $pull['error'],
            ];
        }

        $stats = [
            'success' => true,
            'fetched' => count($pull['events']),
            'synced' => 0,
            'granted' => 0,
            'denied' => 0,
            'unmapped' => 0,
            'skipped_duplicates' => 0,
            'error' => null,
        ];

        foreach ($pull['events'] as $rawEvent) {
            $parsed = $driver->parseEventPayload($rawEvent);

            if (($parsed['is_user_scan'] ?? true) === false) {
                continue;
            }

            $eventTime = Carbon::parse($parsed['event_time'])->timezone(config('app.timezone'));

            if ($this->isDuplicateEvent($device, $eventTime, $parsed)) {
                $stats['skipped_duplicates']++;

                continue;
            }

            $result = $this->processParsedEvent($device, $driver, $parsed, $eventTime, unlockDoor: false);
            $stats['synced']++;

            if ($result['granted']) {
                $stats['granted']++;
            } else {
                $stats['denied']++;
                if (($result['access_status'] ?? null) === 'DENIED_UNRECOGNIZED') {
                    $stats['unmapped']++;
                }
            }
        }

        return $stats;
    }

    /**
     * Ingest a real-time webhook or push event from any registered biometric device.
     *
     * @return array<string, mixed>
     */
    public function processDeviceEvent(Device $device, array $payload, bool $unlockDoor = true): array
    {
        $driver = $this->getDriver($device);
        $parsed = $driver->parseEventPayload($payload);

        if (($parsed['is_user_scan'] ?? true) === false) {
            return ['granted' => false, 'skipped' => true, 'reason' => 'Ignored non-credential door status event'];
        }

        $eventTime = isset($parsed['event_time'])
            ? Carbon::parse($parsed['event_time'])->timezone(config('app.timezone'))
            : now();

        $ignoreBefore = is_array($device->configuration) ? ($device->configuration['ignore_before'] ?? null) : null;
        if (! empty($ignoreBefore) && $eventTime->lt(Carbon::parse($ignoreBefore, config('app.timezone')))) {
            return ['granted' => false, 'skipped' => true, 'reason' => 'Ignored historical event prior to cutoff'];
        }

        if ($this->isDuplicateEvent($device, $eventTime, $parsed)) {
            return ['granted' => false, 'duplicate' => true, 'reason' => 'Event already logged'];
        }

        return $this->processParsedEvent($device, $driver, $parsed, $eventTime, $unlockDoor);
    }

    /**
     * Map a machine employee credential from an unmapped access log onto an existing member
     * and backfill recent unmapped scans from that credential.
     *
     * @return array{updated_logs: int, marked_attendance: int}
     */
    public function linkLogToMember(AccessLog $log, Member $member): array
    {
        $metadata = is_array($log->metadata) ? $log->metadata : [];
        $machineEmpNo = $metadata['machine_employee_no'] ?? $log->card_or_face_id ?? null;

        return DB::transaction(function () use ($log, $member, $machineEmpNo): array {
            if ($machineEmpNo) {
                $memberMeta = is_array($member->metadata) ? $member->metadata : [];
                $memberMeta['biometric_id'] = (string) $machineEmpNo;
                $member->update(['metadata' => $memberMeta]);
            }

            $matchingLogs = AccessLog::withoutGlobalScopes()
                ->where('tenant_id', $log->tenant_id)
                ->whereNull('member_id')
                ->when($machineEmpNo, function ($q) use ($machineEmpNo) {
                    $q->where(function ($sub) use ($machineEmpNo) {
                        $sub->where('card_or_face_id', $machineEmpNo)
                            ->orWhere('metadata->machine_employee_no', (string) $machineEmpNo);
                    });
                }, function ($q) use ($log) {
                    $q->where('id', $log->id);
                })
                ->orderBy('event_time')
                ->get();

            $updatedLogs = 0;
            $markedAttendance = 0;

            foreach ($matchingLogs as $targetLog) {
                $decision = $this->evaluateMemberAccess($member, $targetLog->device);
                $meta = is_array($targetLog->metadata) ? $targetLog->metadata : [];
                $meta['mapped_by_user_id'] = auth()->id();

                if ($decision['allowed'] && $targetLog->device) {
                    $eventType = $targetLog->device->direction === 'out' ? 'EXIT' : 'ENTRY';
                    $targetLog->update([
                        'member_id' => $member->id,
                        'event_type' => $eventType,
                        'access_status' => 'GRANTED',
                        'metadata' => $meta,
                    ]);

                    $this->attendanceService->recordBiometricAttendance(
                        $member,
                        $targetLog->device,
                        Carbon::parse($targetLog->event_time)->timezone(config('app.timezone')),
                        $eventType
                    );
                    $markedAttendance++;
                } else {
                    $targetLog->update([
                        'member_id' => $member->id,
                        'event_type' => 'DENIED',
                        'access_status' => $decision['status'],
                        'metadata' => array_merge($meta, ['reason' => $decision['reason']]),
                    ]);
                }

                $updatedLogs++;
            }

            return [
                'updated_logs' => $updatedLogs,
                'marked_attendance' => $markedAttendance,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return array<string, mixed>
     */
    private function processParsedEvent(
        Device $device,
        DeviceDriverInterface $driver,
        array $parsed,
        Carbon $eventTime,
        bool $unlockDoor
    ): array {
        $memberCode = $parsed['member_code'] ?? null;
        $cardNo = $parsed['card_no'] ?? null;

        $member = ($parsed['is_auth_failed_on_device'] ?? false)
            ? null
            : $this->findMatchingMember((int) $device->tenant_id, $memberCode, $cardNo);

        return DB::transaction(function () use ($device, $member, $eventTime, $parsed, $driver, $unlockDoor): array {
            if (! $member) {
                $reason = ($parsed['is_auth_failed_on_device'] ?? false)
                    ? 'Biometric verification failed at terminal'
                    : 'Unrecognized member credential';

                $log = $this->recordAccessLog(
                    device: $device,
                    member: null,
                    eventType: 'DENIED',
                    accessStatus: 'DENIED_UNRECOGNIZED',
                    eventTime: $eventTime,
                    parsed: $parsed,
                    extraMetadata: ['reason' => $reason]
                );

                return [
                    'granted' => false,
                    'access_status' => 'DENIED_UNRECOGNIZED',
                    'reason' => $reason,
                    'log_id' => $log->id,
                ];
            }

            $decision = $this->evaluateMemberAccess($member, $device);
            if (! $decision['allowed']) {
                $this->recordAccessLog(
                    device: $device,
                    member: $member,
                    eventType: 'DENIED',
                    accessStatus: $decision['status'],
                    eventTime: $eventTime,
                    parsed: $parsed,
                    extraMetadata: ['reason' => $decision['reason']]
                );

                return [
                    'granted' => false,
                    'access_status' => $decision['status'],
                    'reason' => $decision['reason'],
                    'member' => $member->full_name,
                ];
            }

            $eventType = $device->direction === 'out' ? 'EXIT' : 'ENTRY';

            $log = $this->recordAccessLog(
                device: $device,
                member: $member,
                eventType: $eventType,
                accessStatus: 'GRANTED',
                eventTime: $eventTime,
                parsed: $parsed
            );

            $attendance = $this->attendanceService->recordBiometricAttendance($member, $device, $eventTime, $eventType);

            if ($unlockDoor && $device->type === 'hikvision_turnstile') {
                $driver->openDoor($device);
            }

            return [
                'granted' => true,
                'access_status' => 'GRANTED',
                'member' => $member->full_name,
                'event_type' => $eventType,
                'log_id' => $log->id,
                'attendance_id' => $attendance->id,
            ];
        });
    }

    private function findMatchingMember(int $tenantId, ?string $memberCode, ?string $cardNo): ?Member
    {
        if ($memberCode) {
            $trimmed = trim($memberCode);
            $upper = strtoupper($trimmed);
            $digits = preg_replace('/\D+/', '', $trimmed) ?: '';

            $member = Member::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where(function ($q) use ($trimmed, $upper, $digits) {
                    $q->where('member_code', $trimmed)
                        ->orWhere('member_code', $upper)
                        ->orWhere('metadata->biometric_id', $trimmed)
                        ->orWhere('phone', $trimmed);

                    if (strlen($digits) >= 10) {
                        $q->orWhere('phone', 'like', '%'.substr($digits, -10));
                    }
                })
                ->first();

            if ($member) {
                return $member;
            }
        }

        if ($cardNo) {
            return Member::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where(function ($q) use ($cardNo) {
                    $q->where('qr_code_token', $cardNo)
                        ->orWhere('member_code', $cardNo)
                        ->orWhere('metadata->card_number', $cardNo)
                        ->orWhere('metadata->biometric_id', $cardNo);
                })
                ->first();
        }

        return null;
    }

    /**
     * @return array{allowed: bool, status: string, reason: ?string}
     */
    private function evaluateMemberAccess(Member $member, ?Device $device): array
    {
        if ($device && $member->branch_id !== $device->branch_id) {
            return [
                'allowed' => false,
                'status' => 'DENIED_WRONG_BRANCH',
                'reason' => 'Member not enrolled in this branch',
            ];
        }

        if ($member->status !== 'ACTIVE') {
            $statusMap = [
                'SUSPENDED' => 'DENIED_SUSPENDED',
                'EXPIRED' => 'DENIED_EXPIRED',
            ];

            return [
                'allowed' => false,
                'status' => $statusMap[$member->status] ?? 'DENIED_INACTIVE',
                'reason' => "Member status is {$member->status}",
            ];
        }

        if (! $member->isMembershipActive()) {
            return [
                'allowed' => false,
                'status' => 'DENIED_EXPIRED',
                'reason' => 'No active membership plan found',
            ];
        }

        return [
            'allowed' => true,
            'status' => 'GRANTED',
            'reason' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    private function isDuplicateEvent(Device $device, Carbon $eventTime, array $parsed): bool
    {
        $serialNo = $parsed['serial_no'] ?? null;

        if ($serialNo) {
            $existsBySerial = AccessLog::withoutGlobalScopes()
                ->where('device_id', $device->id)
                ->where('metadata->serial_no', (string) $serialNo)
                ->exists();

            if ($existsBySerial) {
                return true;
            }
        }

        $credential = $parsed['member_code'] ?? $parsed['card_no'] ?? $parsed['face_id'] ?? null;
        if (! $credential) {
            return false;
        }

        return AccessLog::withoutGlobalScopes()
            ->where('device_id', $device->id)
            ->whereBetween('event_time', [$eventTime->copy()->subSeconds(2), $eventTime->copy()->addSeconds(2)])
            ->where('card_or_face_id', (string) $credential)
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @param  array<string, mixed>  $extraMetadata
     */
    private function recordAccessLog(
        Device $device,
        ?Member $member,
        string $eventType,
        string $accessStatus,
        Carbon $eventTime,
        array $parsed,
        array $extraMetadata = []
    ): AccessLog {
        $credential = $parsed['member_code'] ?? $parsed['card_no'] ?? $parsed['face_id'] ?? null;
        $rawJson = json_encode($parsed['raw'] ?? []) ?: '';

        $metadata = array_filter(array_merge([
            'machine_employee_no' => $parsed['member_code'] ?? null,
            'machine_user_name' => $parsed['machine_user_name'] ?? null,
            'verify_mode' => $parsed['verify_mode'] ?? null,
            'serial_no' => $parsed['serial_no'] ?? null,
            'major' => $parsed['major'] ?? null,
            'minor' => $parsed['minor'] ?? null,
        ], $extraMetadata), fn ($value) => $value !== null && $value !== '');

        return AccessLog::create([
            'tenant_id' => $device->tenant_id,
            'branch_id' => $device->branch_id,
            'device_id' => $device->id,
            'member_id' => $member?->id,
            'event_type' => $eventType,
            'access_status' => $accessStatus,
            'event_time' => $eventTime,
            'card_or_face_id' => $credential ? mb_substr((string) $credential, 0, 250) : null,
            'raw_event_payload' => mb_substr($rawJson, 0, 250),
            'metadata' => $metadata,
        ]);
    }
}
