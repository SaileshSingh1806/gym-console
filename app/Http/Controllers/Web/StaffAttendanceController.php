<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\StaffAttendanceLog;
use App\Models\Trainer;
use App\Models\User;
use App\Services\StaffAttendanceMonthlyReport;
use App\Services\StaffAttendanceService;
use App\Services\TenantContext;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffAttendanceController extends Controller
{
    public function __construct(
        protected StaffAttendanceService $staffAttendanceService
    ) {}

    public function index(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        if (empty($tenant->settings['mac_bridge_secret'])) {
            $settings = $tenant->settings ?? [];
            $settings['mac_bridge_secret'] = Str::random(40);
            $tenant->update(['settings' => $settings]);
        }

        $selectedDate = $request->filled('date') ? Carbon::parse($request->input('date'))->toDateString() : now()->toDateString();
        $prevDate = Carbon::parse($selectedDate)->subDay()->toDateString();
        $nextDate = Carbon::parse($selectedDate)->addDay()->toDateString();
        $personFilter = $request->input('person', 'all');

        $windowLogs = StaffAttendanceLog::where('tenant_id', $tenant->id)
            ->with(['user', 'trainer', 'device'])
            ->whereBetween('punch_date', [$prevDate, $nextDate])
            ->orderBy('punch_time')
            ->get();

        $personKey = function (StaffAttendanceLog $log): string {
            if ($log->trainer_id) {
                return 'trainer_' . $log->trainer_id;
            }
            if ($log->user_id) {
                return 'user_' . $log->user_id;
            }

            return 'unmapped_' . $log->machine_user_id;
        };

        $prevByPerson = $windowLogs->filter(fn ($l) => $l->punch_date->toDateString() === $prevDate)->groupBy($personKey);
        $nextByPerson = $windowLogs->filter(fn ($l) => $l->punch_date->toDateString() === $nextDate)->groupBy($personKey);
        $grouped = $windowLogs->filter(fn ($l) => $l->punch_date->toDateString() === $selectedDate)->groupBy($personKey);

        $dailyRows = $grouped->map(function ($punches, $key) use ($prevByPerson, $nextByPerson, $selectedDate) {
            /** @var StaffAttendanceLog $first */
            $first = $punches->first();
            $isNightShift = (bool) ($first->trainer?->is_night_shift ?? $first->user?->is_night_shift ?? false);
            $shiftHours = $first->trainer?->shift_hours ?? $first->user?->shift_hours ?? null;
            $shiftHours = $shiftHours !== null ? (float) $shiftHours : null;

            $paired = StaffAttendanceService::pairDailyShifts(
                $punches,
                $isNightShift ? $prevByPerson->get($key) : null,
                $isNightShift ? $nextByPerson->get($key) : null,
                $isNightShift,
                $selectedDate
            );

            if ($paired['punch_count'] === 0) {
                return null;
            }

            $hasActiveShift = $selectedDate >= now()->toDateString()
                && collect($paired['shifts'])->contains(fn ($s) => empty($s['out']));
            $targetEval = StaffAttendanceService::evaluateShiftTarget($paired['total_minutes'], $shiftHours, $hasActiveShift);

            $name = $first->trainer?->full_name
                ?? $first->user?->name
                ?? ($first->machine_user_name ?: ('Machine ID #' . $first->machine_user_id));

            $roleLabel = $first->trainer
                ? 'Trainer'
                : ($first->user ? ucfirst(str_replace('_', ' ', (string) $first->user->role)) : 'Unmapped');

            $target = $first->trainer_id
                ? ('trainer:' . $first->trainer_id)
                : ($first->user_id ? ('user:' . $first->user_id) : null);

            return [
                'key' => $key,
                'target' => $target,
                'is_night_shift' => $isNightShift,
                'shift_hours' => $shiftHours,
                'has_active_shift' => $hasActiveShift,
                'target_eval' => $targetEval,
                'name' => $name,
                'role' => $roleLabel,
                'machine_user_id' => $first->machine_user_id,
                'is_mapped' => (bool) ($first->trainer_id || $first->user_id),
                'punches' => $paired['effective_punches'],
                'shifts' => $paired['shifts'],
                'total_minutes' => $paired['total_minutes'],
                'formatted_total' => $paired['formatted_total'],
                'punch_count' => $paired['punch_count'],
            ];
        })->filter()->when($personFilter !== 'all', function ($rows) use ($personFilter) {
            if ($personFilter === 'trainers') {
                return $rows->filter(fn ($r) => $r['role'] === 'Trainer');
            }
            if ($personFilter === 'staff') {
                return $rows->filter(fn ($r) => $r['is_mapped'] && $r['role'] !== 'Trainer');
            }
            if ($personFilter === 'unmapped') {
                return $rows->filter(fn ($r) => ! $r['is_mapped']);
            }

            return $rows;
        })->sortBy('name')->values();

        // Recent unmapped machine IDs across all dates
        $unmappedMachines = StaffAttendanceLog::where('tenant_id', $tenant->id)
            ->whereNull('user_id')
            ->whereNull('trainer_id')
            ->selectRaw('machine_user_id, MAX(machine_user_name) as machine_user_name, MAX(punch_time) as last_punch, COUNT(*) as total_punches')
            ->groupBy('machine_user_id')
            ->orderByDesc('last_punch')
            ->get();

        $trainers = Trainer::where('tenant_id', $tenant->id)->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'phone', 'attendance_machine_id', 'user_id']);
        $staffUsers = User::where('tenant_id', $tenant->id)
            ->whereNotIn('role', ['member', 'super_admin'])
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'phone', 'attendance_machine_id']);

        $bridgeSecret = $tenant->settings['mac_bridge_secret'] ?? '';

        return view('app.staff-attendance.index', compact(
            'tenant',
            'selectedDate',
            'personFilter',
            'dailyRows',
            'unmappedMachines',
            'trainers',
            'staffUsers',
            'bridgeSecret'
        ));
    }

    public function monthly(Request $request, StaffAttendanceMonthlyReport $report): View|StreamedResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $validated = $request->validate([
            'period' => ['nullable', 'regex:/^20(?:2[0-9]|3[0-5])-(0[1-9]|1[0-2])$/D'],
            'type' => 'nullable|in:all,trainers,staff',
            'search' => 'nullable|string|max:100',
            'person' => ['nullable', 'regex:/^(trainer|user):[0-9]+$/D'],
            'export' => 'nullable|in:csv',
        ]);

        $period = $validated['period'] ?? now()->format('Y-m');
        $month = Carbon::parse($period.'-01')->startOfMonth();
        $type = $validated['type'] ?? 'all';
        $search = trim($validated['search'] ?? '');
        $person = $validated['person'] ?? null;

        $roster = $report->roster($tenant, $month)
            ->filter(fn ($row) => $type === 'all' || ($type === 'trainers' ? $row['role'] === 'Trainer' : $row['role'] !== 'Trainer'))
            ->filter(fn ($row) => $search === '' || mb_stripos($row['name'], $search) !== false)
            ->values();

        if ($person !== null) {
            abort_unless($roster->contains('key', $person), 404);
        }

        $selected = null;
        $rows = $roster->map(function ($row) use ($report, $tenant, $month, $person, &$selected) {
            $attendance = $report->person($tenant, $row['trainer'], $row['user'], $month);
            $result = [
                'key' => $row['key'],
                'name' => $row['name'],
                'role' => $row['role'],
                'summary' => $attendance['summary'],
            ];
            if ($row['key'] === $person) {
                $selected = $result + ['days' => $attendance['days']];
            }

            return $result;
        });

        if (($validated['export'] ?? null) === 'csv') {
            return response()->streamDownload(function () use ($rows) {
                $stream = fopen('php://output', 'w');
                fwrite($stream, "\xEF\xBB\xBF");
                fputcsv($stream, ['Employee', 'Role', 'Present (punch days)', 'Required hours', 'Worked hours', 'Gross short hours', 'Gross overtime', 'Net short hours', 'Net overtime', 'Paid leave days', 'Unpaid leave days', 'Half days', 'Weekly offs', 'Missing OUT days', 'No punch days', 'In progress days', 'Off/leave worked hours', 'Through date'], ',', '"', '');
                foreach ($rows as $row) {
                    $s = $row['summary'];
                    fputcsv($stream, [
                        self::csvText($row['name']), self::csvText($row['role']), $s['present_days'],
                        $s['required'] ?? '', $s['worked'], $s['short'] ?? '', $s['overtime'] ?? '',
                        $s['net_short'] ?? '', $s['net_overtime'] ?? '', $s['paid_leaves'], $s['unpaid_leaves'],
                        $s['half_days'], $s['weekly_offs'], $s['missing_out'], $s['no_punch'],
                        $s['in_progress'], $s['off_work'], $s['period_through'] ?? '',
                    ], ',', '"', '');
                }
                fclose($stream);
            }, "staff-attendance-{$period}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('app.staff-attendance.monthly', compact('rows', 'selected', 'period', 'month', 'type', 'search'));
    }

    private static function csvText(string $value): string
    {
        // Protect Excel and other spreadsheets from formula injection in employee names.
        return preg_match('/^[\s]*[=+@-]|^[\t\r\n]/u', $value) ? "'".$value : $value;
    }

    public function mapMachineId(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'machine_user_id' => 'required|string|max:64',
            'target' => 'required|string', // trainer:<id> or user:<id>
        ]);

        [$type, $id] = array_pad(explode(':', $validated['target'], 2), 2, null);
        if (! in_array($type, ['trainer', 'user'], true) || ! is_numeric($id)) {
            return back()->with('error', 'Select a valid trainer or staff member to map.');
        }

        $trainerId = $type === 'trainer' ? (int) $id : null;
        $userId = $type === 'user' ? (int) $id : null;

        $updated = $this->staffAttendanceService->mapMachineId(
            $tenant->id,
            $validated['machine_user_id'],
            $trainerId,
            $userId
        );

        ActivityLog::log('staff_attendance_mapped', "Mapped Z305 Machine ID '{$validated['machine_user_id']}' ({$updated} historical punches linked)");

        return back()->with('success', "Mapped Machine ID {$validated['machine_user_id']} and updated {$updated} punch log(s).");
    }

    public function storeManualPunch(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'target' => 'required|string',
            'punch_date' => 'required|date',
            'punch_time' => 'required|date_format:H:i',
        ]);

        [$type, $id] = array_pad(explode(':', $validated['target'], 2), 2, null);
        if (! in_array($type, ['trainer', 'user'], true) || ! is_numeric($id)) {
            return back()->with('error', 'Select a valid trainer or staff member.');
        }

        $machineId = null;
        $name = null;
        $branchId = null;
        $trainerId = null;
        $userId = null;

        if ($type === 'trainer') {
            $trainer = Trainer::where('tenant_id', $tenant->id)->findOrFail((int) $id);
            $trainerId = $trainer->id;
            $userId = $trainer->user_id;
            $branchId = $trainer->branch_id;
            $name = $trainer->full_name;
            $machineId = $trainer->attendance_machine_id ?: ('T-' . $trainer->id);
            if (! $trainer->attendance_machine_id) {
                $trainer->update(['attendance_machine_id' => $machineId]);
            }
        } else {
            $user = User::where('tenant_id', $tenant->id)->findOrFail((int) $id);
            $userId = $user->id;
            $name = $user->name;
            $machineId = $user->attendance_machine_id ?: ('U-' . $user->id);
            if (! $user->attendance_machine_id) {
                $user->update(['attendance_machine_id' => $machineId]);
            }
        }

        $dt = Carbon::parse($validated['punch_date'] . ' ' . $validated['punch_time']);
        $res = $this->staffAttendanceService->ingestPunch(
            $tenant->id,
            $machineId,
            $dt,
            $name,
            null,
            $branchId,
            'manual'
        );

        if ($res['duplicate']) {
            return back()->with('error', 'A punch already exists within 2 minutes of that time.');
        }

        if ($res['log'] && (! $res['log']->trainer_id || ! $res['log']->user_id)) {
            $res['log']->update([
                'trainer_id' => $res['log']->trainer_id ?? $trainerId,
                'user_id' => $res['log']->user_id ?? $userId,
            ]);
        }

        return back()->with('success', "Recorded punch for {$name} at {$dt->format('h:i A')}.");
    }

    public function importCsv(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:5120',
        ]);

        $lines = file($request->file('file')->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (! $lines) {
            return back()->with('error', 'Uploaded file is empty.');
        }

        $inserted = 0;
        $duplicates = 0;
        foreach ($lines as $idx => $line) {
            $cols = str_getcsv($line);
            if (count($cols) < 2) {
                continue;
            }
            if ($idx === 0 && ! is_numeric(trim($cols[0])) && stripos($cols[0], 'id') !== false) {
                continue; // skip header row
            }

            $machineId = trim((string) $cols[0]);
            // Support either (id, datetime, [name]) or (id, name, datetime)
            $timeRaw = trim((string) ($cols[1] ?? ''));
            $name = isset($cols[2]) ? trim((string) $cols[2]) : null;
            try {
                $dt = Carbon::parse($timeRaw);
            } catch (\Throwable $e) {
                if (isset($cols[2])) {
                    try {
                        $dt = Carbon::parse(trim((string) $cols[2]));
                        $name = $timeRaw;
                    } catch (\Throwable $e2) {
                        continue;
                    }
                } else {
                    continue;
                }
            }

            $res = $this->staffAttendanceService->ingestPunch(
                $tenant->id,
                $machineId,
                $dt,
                $name,
                null,
                null,
                'csv_import'
            );
            if ($res['inserted']) {
                $inserted++;
            } elseif ($res['duplicate']) {
                $duplicates++;
            }
        }

        return back()->with('success', "Imported {$inserted} punch(es) ({$duplicates} duplicates skipped).");
    }

    public function toggleNightShift(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'target' => 'required|string',
        ]);

        [$type, $id] = array_pad(explode(':', $validated['target'], 2), 2, null);
        if (! in_array($type, ['trainer', 'user'], true) || ! is_numeric($id)) {
            return back()->with('error', 'Select a valid trainer or staff member.');
        }

        if ($type === 'trainer') {
            $trainer = Trainer::where('tenant_id', $tenant->id)->findOrFail((int) $id);
            $next = ! (bool) $trainer->is_night_shift;
            $trainer->update(['is_night_shift' => $next]);
            if ($trainer->user_id) {
                User::where('tenant_id', $tenant->id)->whereKey($trainer->user_id)->update(['is_night_shift' => $next]);
            }
            $name = $trainer->full_name;
        } else {
            $user = User::where('tenant_id', $tenant->id)->findOrFail((int) $id);
            $next = ! (bool) $user->is_night_shift;
            $user->update(['is_night_shift' => $next]);
            Trainer::where('tenant_id', $tenant->id)->where('user_id', $user->id)->update(['is_night_shift' => $next]);
            $name = $user->name;
        }

        return back()->with('success', $next
            ? "Night Shift enabled for {$name} (overnight 10 PM → 7 AM pairing active)."
            : "Night Shift disabled for {$name} (standard same-day / split-shift pairing active).");
    }

    public function updateShiftHours(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'target' => 'required|string',
            'shift_hours' => 'nullable|numeric|min:0.5|max:24',
        ]);

        [$type, $id] = array_pad(explode(':', $validated['target'], 2), 2, null);
        if (! in_array($type, ['trainer', 'user'], true) || ! is_numeric($id)) {
            return back()->with('error', 'Select a valid trainer or staff member.');
        }

        $hours = isset($validated['shift_hours']) && $validated['shift_hours'] !== ''
            ? round((float) $validated['shift_hours'], 2)
            : null;

        if ($type === 'trainer') {
            $trainer = Trainer::where('tenant_id', $tenant->id)->findOrFail((int) $id);
            $trainer->update(['shift_hours' => $hours]);
            if ($trainer->user_id) {
                User::where('tenant_id', $tenant->id)->whereKey($trainer->user_id)->update(['shift_hours' => $hours]);
            }
            $name = $trainer->full_name;
        } else {
            $user = User::where('tenant_id', $tenant->id)->findOrFail((int) $id);
            $user->update(['shift_hours' => $hours]);
            Trainer::where('tenant_id', $tenant->id)->where('user_id', $user->id)->update(['shift_hours' => $hours]);
            $name = $user->name;
        }

        return back()->with('success', $hours
            ? "Daily shift target set to {$hours}h for {$name}."
            : "Daily shift target cleared for {$name}.");
    }
}
