<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Models\Member;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class HikvisionMismatchReportCommand extends Command
{
    protected $signature = 'hikvision:mismatch-report {--device_id= : Check a specific device ID} {--tenant_id= : Filter by tenant ID}';

    protected $description = 'Compare enrolled Hikvision terminal user IDs against CRM member codes and list mismatches';

    public function handle(): int
    {
        $query = Device::withoutGlobalScopes()
            ->whereIn('type', ['hikvision_facial', 'hikvision_turnstile'])
            ->whereNotNull('ip_address')
            ->where('ip_address', '!=', '');

        if ($this->option('device_id')) {
            $query->where('id', (int) $this->option('device_id'));
        }
        if ($this->option('tenant_id')) {
            $query->where('tenant_id', (int) $this->option('tenant_id'));
        }

        $devices = $query->get();

        if ($devices->isEmpty()) {
            $this->warn('No Hikvision terminals with an IP address found.');

            return self::SUCCESS;
        }

        $normalize = static fn (string $value): string => preg_replace('/\s+/', ' ', strtolower(trim($value)));

        foreach ($devices as $device) {
            $this->info("=== [{$device->id}] {$device->name} ({$device->ip_address}:{$device->port}) ===");

            $members = Member::withoutGlobalScopes()
                ->where('tenant_id', $device->tenant_id)
                ->get(['id', 'member_code', 'first_name', 'last_name', 'phone', 'status', 'metadata']);

            $byCode = [];
            $byBiometricId = [];
            $byName = [];

            foreach ($members as $member) {
                $code = strtoupper(trim((string) $member->member_code));
                $fullName = trim("{$member->first_name} {$member->last_name}");
                $bioId = is_array($member->metadata) ? trim((string) ($member->metadata['biometric_id'] ?? '')) : '';

                if ($code !== '') {
                    $byCode[$code] = $member;
                }
                if ($bioId !== '') {
                    $byBiometricId[strtoupper($bioId)] = $member;
                }
                $normName = $normalize($fullName);
                if ($normName !== '') {
                    $byName[$normName][] = $member;
                }
            }

            $users = $this->fetchMachineUsers($device);
            if ($users === null) {
                continue;
            }

            $matched = 0;
            $mismatches = [];

            foreach ($users as $bu) {
                $empNo = trim((string) ($bu['employeeNo'] ?? ''));
                $empUpper = strtoupper($empNo);
                $machineName = trim((string) ($bu['name'] ?? ''));

                if ($empUpper !== '' && (isset($byCode[$empUpper]) || isset($byBiometricId[$empUpper]))) {
                    $matched++;

                    continue;
                }

                $normBioName = $normalize($machineName);
                $candidates = $byName[$normBioName] ?? [];
                if (empty($candidates) && $normBioName !== '') {
                    foreach ($byName as $crmNorm => $list) {
                        if (str_contains($crmNorm, $normBioName) || str_contains($normBioName, $crmNorm)) {
                            foreach ($list as $item) {
                                $candidates[] = $item;
                            }
                        }
                    }
                }

                $crmSuggestion = ! empty($candidates)
                    ? implode(' / ', array_map(fn (Member $m) => "{$m->member_code} ({$m->full_name}, {$m->status})", $candidates))
                    : 'Not found in CRM';

                $mismatches[] = [
                    $empNo ?: '—',
                    $machineName ?: '—',
                    $crmSuggestion,
                ];
            }

            $this->line('Enrolled on terminal: '.count($users)." | Exact ID matches: {$matched} | Mismatches: ".count($mismatches));

            if (! empty($mismatches)) {
                $this->table(['Current Machine ID', 'Machine Name', 'Recommended CRM Member Code'], $mismatches);
            }
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    private function fetchMachineUsers(Device $device): ?array
    {
        $baseUrl = "http://{$device->ip_address}:{$device->port}";
        $user = $device->username ?: 'admin';
        $pass = (string) ($device->password ?? '');
        $all = [];
        $position = 0;

        try {
            while (true) {
                $resp = Http::timeout(8)
                    ->withDigestAuth($user, $pass)
                    ->post("{$baseUrl}/ISAPI/AccessControl/UserInfo/Search?format=json", [
                        'UserInfoSearchCond' => [
                            'searchID' => '1',
                            'searchResultPosition' => $position,
                            'maxResults' => 30,
                        ],
                    ]);

                if (! $resp->successful()) {
                    $this->error("  HTTP {$resp->status()} from {$device->ip_address}");

                    return null;
                }

                $json = $resp->json();
                $info = $json['UserInfoSearch'] ?? [];
                $list = $info['UserInfo'] ?? [];

                foreach ($list as $item) {
                    if (is_array($item)) {
                        $all[] = $item;
                    }
                }

                $statusStr = strtoupper((string) ($info['responseStatusStrg'] ?? 'OK'));
                $numMatches = (int) ($info['numOfMatches'] ?? count($list));
                if ($statusStr !== 'MORE' || $numMatches === 0 || count($all) > 3000) {
                    break;
                }

                $position += $numMatches;
            }
        } catch (\Throwable $e) {
            $this->error("  Connection error for {$device->ip_address}: {$e->getMessage()}");

            return null;
        }

        return $all;
    }
}
