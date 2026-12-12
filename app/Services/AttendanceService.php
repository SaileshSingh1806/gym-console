<?php

namespace App\Services;

use App\Models\AccessLog;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Device;
use App\Models\Member;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    public function autoCheckoutStaleCheckins(?int $tenantId = null): int
    {
        $cutoff = now()->subMinutes(60);
        $biometricCutoff = now()->subMinutes(90);

        $query = Attendance::withoutGlobalScopes()
            ->whereNull('check_out')
            ->where(function ($query) use ($cutoff, $biometricCutoff) {
                $query->where(function ($q) use ($cutoff) {
                    $q->whereNull('last_seen_at')->where('check_in', '<=', $cutoff);
                })->orWhere('last_seen_at', '<=', $biometricCutoff);
            });

        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        $records = $query->get();
        $count = 0;

        foreach ($records as $record) {
            $lastActivity = $record->last_seen_at ?? $record->check_in;
            // Conditional update prevents a concurrent scan from being overwritten.
            $count += Attendance::withoutGlobalScopes()->whereKey($record->id)
                ->where('tenant_id', $record->tenant_id)
                ->whereNull('check_out')
                ->where('last_seen_at', $record->last_seen_at)
                ->where('check_in', $record->check_in)
                ->update([
                    'check_out' => $lastActivity->copy()->addMinutes($record->last_seen_at ? 90 : 60),
                    'status' => 'AUTO_CHECKOUT',
                ]);
        }

        return $count;
    }

    public function checkIn(Member $member, string $method = 'manual', ?Device $device = null, ?Carbon $time = null): Attendance
    {
        $time = $time ?? now();
        $today = $time->toDateString();

        $validMethods = ['manual', 'qr', 'biometric', 'facial'];
        $normalizedMethod = in_array(strtolower($method), $validMethods, true) ? strtolower($method) : (str_contains(strtolower($method), 'qr') ? 'qr' : 'manual');

        return DB::transaction(function () use ($member, $normalizedMethod, $device, $time, $today) {
            $existing = Attendance::withoutGlobalScopes()
                ->where('tenant_id', $member->tenant_id)
                ->where('member_id', $member->id)
                ->where('date', $today)
                ->whereNull('check_out')
                ->latest('id')
                ->first();

            if ($existing) {
                $checkInTime = Carbon::parse($existing->check_in);
                // If member checked in more than 60 minutes ago, auto-checkout previous session and allow new check-in!
                if ($checkInTime->diffInMinutes($time) >= 60) {
                    $existing->update([
                        'check_out' => $checkInTime->copy()->addMinutes(60),
                        'status' => 'AUTO_CHECKOUT',
                    ]);
                } else {
                    // Already inside within 60 minutes, return active record
                    return $existing;
                }
            }

            $attendance = Attendance::create([
                'tenant_id' => $member->tenant_id,
                'branch_id' => $member->branch_id,
                'member_id' => $member->id,
                'device_id' => $device?->id,
                'date' => $today,
                'check_in' => $time,
                'method' => $normalizedMethod,
                'status' => 'PRESENT',
            ]);

            ActivityLog::log('member_checkin', "Member {$member->full_name} checked in via {$normalizedMethod}", $attendance);

            return $attendance;
        });
    }

    public function checkOut(Member $member, ?Carbon $time = null): ?Attendance
    {
        $time = $time ?? now();
        $today = $time->toDateString();

        return DB::transaction(function () use ($member, $time, $today) {
            $attendance = Attendance::withoutGlobalScopes()
                ->where('tenant_id', $member->tenant_id)
                ->where('member_id', $member->id)
                ->whereNull('check_out')
                ->latest('id')
                ->first();

            if (! $attendance) {
                $attendance = Attendance::withoutGlobalScopes()
                    ->where('tenant_id', $member->tenant_id)
                    ->where('member_id', $member->id)
                    ->where('date', $today)
                    ->latest('id')
                    ->first();
            }

            if ($attendance) {
                $attendance->update(['check_out' => $time]);
                ActivityLog::log('member_checkout', "Member {$member->full_name} checked out", $attendance);
            }

            return $attendance;
        });
    }

    public function checkOutById(int|Attendance $attendance, ?Carbon $time = null): ?Attendance
    {
        $time = $time ?? now();

        return DB::transaction(function () use ($attendance, $time) {
            $att = $attendance instanceof Attendance
                ? $attendance
                : Attendance::withoutGlobalScopes()->findOrFail($attendance);

            $att->update(['check_out' => $time]);

            ActivityLog::log('member_checkout', "Member {$att->member?->full_name} checked out", $att);

            return $att;
        });
    }

    public function recordBiometricAttendance(Member $member, Device $device, Carbon $eventTime, string $eventType): Attendance
    {
        $method = in_array($device->type, ['hikvision_facial']) ? 'facial' : 'biometric';
        $date = $eventTime->toDateString();

        return DB::transaction(function () use ($member, $device, $eventTime, $eventType, $method, $date): Attendance {
            // Serialize visits for the same member, including the first scan on two devices.
            Member::withoutGlobalScopes()->where('tenant_id', $member->tenant_id)
                ->whereKey($member->id)->lockForUpdate()->firstOrFail();

            $rows = Attendance::withoutGlobalScopes()
                ->where('tenant_id', $member->tenant_id)
                ->where('member_id', $member->id)
                ->where('date', $date)
                ->orderBy('check_in')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $latest = $rows->last();
            if (! $latest) {
                $yesterday = $eventTime->copy()->subDay()->toDateString();
                $prevVisit = Attendance::withoutGlobalScopes()
                    ->where('tenant_id', $member->tenant_id)
                    ->where('member_id', $member->id)
                    ->where('date', $yesterday)
                    ->orderByDesc('check_in')
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                if ($prevVisit) {
                    $prevLastSeen = $prevVisit->last_seen_at ?? $prevVisit->check_in;
                    if ($eventTime->lt($prevLastSeen->copy()->addHours(3))) {
                        $latest = $prevVisit;
                    }
                }
            }
            if ($latest) {
                $lastSeen = $latest->last_seen_at ?? $latest->check_in;
                // Existing rows predate last_seen_at. Recover the previous granted scan
                // when available, without rewriting historical attendance on migration.
                if (! $latest->last_seen_at) {
                    $previous = AccessLog::withoutGlobalScopes()
                        ->where('tenant_id', $member->tenant_id)
                        ->where('member_id', $member->id)
                        ->where('access_status', 'GRANTED')
                        ->where('event_type', 'ENTRY')
                        ->where('event_time', '>=', $latest->check_in)
                        ->where('event_time', '<', $eventTime)
                        ->latest('event_time')->value('event_time');

                    if ($previous) {
                        $lastSeen = Carbon::parse($previous);
                    }
                }

                // Late events must not create a new visit or move the latest activity backwards.
                if ($eventTime->lt($lastSeen)) {
                    $historical = $rows->last(fn ($row) => $row->check_in->lte($eventTime)) ?? $rows->first();
                    if ($eventType === 'ENTRY' && $eventTime->lt($historical->check_in)) {
                        $historical->update(['check_in' => $eventTime, 'device_id' => $device->id, 'method' => $method]);
                    }
                    return $historical;
                }

                if ($eventType === 'EXIT') {
                    $latest->update(['check_out' => $eventTime, 'status' => 'PRESENT']);
                    return $latest;
                }

                if ($eventTime->lt($lastSeen->copy()->addHours(3))) {
                    $updates = ['last_seen_at' => $eventTime];
                    // An identical replay cannot reopen a closed visit.
                    if ($eventTime->gt($lastSeen)) {
                        $updates += ['check_out' => null, 'status' => 'PRESENT'];
                    }
                    $latest->update($updates);
                    return $latest;
                }

                if (! $latest->check_out) {
                    $latest->update([
                        'check_out' => $lastSeen->copy()->addMinutes(90),
                        'status' => 'AUTO_CHECKOUT',
                    ]);
                }
            }

            $attendance = Attendance::create([
                'tenant_id' => $member->tenant_id,
                'branch_id' => $member->branch_id,
                'member_id' => $member->id,
                'device_id' => $device->id,
                'date' => $date,
                'check_in' => $eventTime,
                'last_seen_at' => $eventTime,
                'check_out' => $eventType === 'EXIT' ? $eventTime : null,
                'method' => $method,
                'status' => 'PRESENT',
            ]);

            ActivityLog::log('member_checkin', "Member {$member->full_name} checked in via {$method}", $attendance);

            return $attendance;
        });
    }

    public function getTodaySummary(?int $branchId = null, ?int $tenantId = null): array
    {
        $tenantId = $tenantId ?? TenantContext::tenantId();
        if ($tenantId !== null) {
            $this->autoCheckoutStaleCheckins($tenantId);
        }

        $query = Attendance::where('date', now()->toDateString());

        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        $totalCheckedIn = (clone $query)->distinct()->count('member_id');
        $currentlyInside = (clone $query)->whereNull('check_out')->distinct()->count('member_id');
        $checkedOut = $totalCheckedIn - $currentlyInside;

        return [
            'total_present' => $totalCheckedIn,
            'total_visits' => (clone $query)->count(),
            'currently_inside' => $currentlyInside,
            'checked_out' => $checkedOut,
        ];
    }
}
