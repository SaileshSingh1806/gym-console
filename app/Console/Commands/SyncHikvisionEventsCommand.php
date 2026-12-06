<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Services\AccessControl\AccessControlService;
use Illuminate\Console\Command;

class SyncHikvisionEventsCommand extends Command
{
    protected $signature = 'hikvision:sync {--days=1 : Number of days back to fetch from each terminal} {--minutes= : Only fetch scans from the last N minutes (for lightweight scheduled sync)} {--device_id= : Sync only a specific device ID}';

    protected $description = 'Pull access control scan logs from registered Hikvision biometric terminals and mark attendance';

    public function handle(AccessControlService $accessControlService): int
    {
        $days = max(1, min(30, (int) $this->option('days')));
        $minutes = $this->option('minutes') !== null ? max(1, min(1440, (int) $this->option('minutes'))) : null;
        $deviceId = $this->option('device_id');

        $query = Device::withoutGlobalScopes()
            ->whereIn('type', ['hikvision_facial', 'hikvision_turnstile'])
            ->whereNotNull('ip_address')
            ->where('ip_address', '!=', '');

        if ($deviceId) {
            $query->where('id', (int) $deviceId);
        }

        $devices = $query->get();

        if ($devices->isEmpty()) {
            $this->warn('No Hikvision terminals with an IP address found.');

            return self::SUCCESS;
        }

        $from = $minutes !== null ? now()->subMinutes($minutes) : now()->subDays($days - 1)->startOfDay();
        $to = now();
        $hasErrors = false;

        foreach ($devices as $device) {
            $this->line("Syncing [{$device->id}] {$device->name} ({$device->ip_address}:{$device->port})...");
            $result = $accessControlService->syncDeviceEvents($device, $from, $to);

            if (! $result['success']) {
                $this->error("  Failed: {$result['error']}");
                $hasErrors = true;

                continue;
            }

            $this->info(
                "  Fetched {$result['fetched']} | New {$result['synced']} | Granted {$result['granted']} | Unmapped {$result['unmapped']} | Duplicates {$result['skipped_duplicates']}"
            );
        }

        return $hasErrors ? self::FAILURE : self::SUCCESS;
    }
}
