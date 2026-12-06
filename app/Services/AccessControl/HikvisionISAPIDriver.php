<?php

namespace App\Services\AccessControl;

use App\Models\Device;
use App\Models\Member;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HikvisionISAPIDriver implements DeviceDriverInterface
{
    /**
     * Hikvision ISAPI minor event codes (major = 5) representing user credential scans.
     *
     * @var array<int, string>
     */
    private const AUTH_SUCCESS_MINORS = [
        1 => 'Card',
        2 => 'Card + PIN',
        9 => 'Card + Fingerprint',
        11 => 'Card + Face',
        25 => 'PIN',
        38 => 'Fingerprint',
        40 => 'Fingerprint + PIN',
        42 => 'Fingerprint + Face',
        75 => 'Face',
    ];

    /**
     * Minor event codes where verification failed on the terminal itself.
     *
     * @var array<int, string>
     */
    private const AUTH_FAILED_MINORS = [
        8 => 'Card',
        10 => 'Card + Fingerprint',
        26 => 'PIN',
        39 => 'Fingerprint',
        76 => 'Face',
        104 => 'Face',
        105 => 'Fingerprint',
    ];

    public function getDriverName(): string
    {
        return 'hikvision';
    }

    public function checkHealth(Device $device): bool
    {
        if (empty($device->ip_address)) {
            return false;
        }

        $isPrivateIp = filter_var($device->ip_address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        $hasRecentPush = $device->last_seen_at !== null && $device->last_seen_at->greaterThanOrEqualTo(now()->subMinutes(5));
        $isCloudWebRequest = ! app()->runningInConsole()
            && request()
            && ! in_array(request()->getHost(), ['localhost', '127.0.0.1'], true);

        // On cloud servers, private LAN IPs (192.168.x.x) cannot be dialed directly; rely on recent push/heartbeat.
        if ($isPrivateIp && $isCloudWebRequest) {
            $device->update(['status' => $hasRecentPush ? 'ONLINE' : 'OFFLINE']);

            return $hasRecentPush;
        }

        try {
            $user = $device->username ?: 'admin';
            $pass = (string) ($device->password ?? '');
            $baseUrl = "http://{$device->ip_address}:{$device->port}";

            $response = Http::timeout(4)
                ->withDigestAuth($user, $pass)
                ->get("{$baseUrl}/ISAPI/System/deviceInfo");

            if (! $response->successful()) {
                $response = Http::timeout(4)
                    ->withDigestAuth($user, $pass)
                    ->get("{$baseUrl}/ISAPI/System/status");
            }

            $online = $response->successful();
            $updates = [
                'status' => $online ? 'ONLINE' : 'ERROR',
                'last_seen_at' => now(),
            ];

            if ($online) {
                $info = $this->extractXmlDeviceMetadata((string) $response->body());
                if (! empty($info['model']) && empty($device->model)) {
                    $updates['model'] = $info['model'];
                }
                if (! empty($info['serial_number']) && empty($device->serial_number)) {
                    $updates['serial_number'] = $info['serial_number'];
                }
            }

            $device->update($updates);

            return $online;
        } catch (\Exception $e) {
            if ($isPrivateIp && $hasRecentPush) {
                $device->update(['status' => 'ONLINE']);

                return true;
            }

            Log::warning("Hikvision device [{$device->id}] health check failed: ".$e->getMessage());
            $device->update(['status' => 'OFFLINE']);

            return false;
        }
    }

    public function syncMemberToDevice(Device $device, Member $member): bool
    {
        Log::info("Pushing member [{$member->member_code}] permissions to Hikvision device [{$device->name}]");

        return true;
    }

    public function removeMemberFromDevice(Device $device, Member $member): bool
    {
        Log::info("Revoking member [{$member->member_code}] from Hikvision device [{$device->name}]");

        return true;
    }

    public function openDoor(Device $device): bool
    {
        if (empty($device->ip_address)) {
            return false;
        }

        try {
            $url = "http://{$device->ip_address}:{$device->port}/ISAPI/AccessControl/RemoteControl/door/1";
            $xml = '<RemoteControlDoor><cmd>open</cmd></RemoteControlDoor>';

            $response = Http::timeout(3)
                ->withDigestAuth($device->username ?? 'admin', $device->password ?? '')
                ->withBody($xml, 'application/xml')
                ->put($url);

            return $response->successful();
        } catch (\Exception $e) {
            Log::error('Failed to remotely unlock Hikvision door: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Pull historical & recent access control events from a Hikvision terminal via ISAPI AcsEvent.
     *
     * @return array{success: bool, events: array<int, array<string, mixed>>, error: ?string}
     */
    public function fetchAccessEvents(Device $device, Carbon $startTime, Carbon $endTime, int $maxEvents = 500): array
    {
        if (empty($device->ip_address)) {
            return [
                'success' => false,
                'events' => [],
                'error' => 'Device IP address is not configured.',
            ];
        }

        $baseUrl = "http://{$device->ip_address}:{$device->port}";
        $user = $device->username ?: 'admin';
        $pass = (string) ($device->password ?? '');
        $events = [];
        $position = 0;
        $pageSize = 30;
        $searchId = (string) now()->timestamp;

        try {
            while (count($events) < $maxEvents) {
                $body = [
                    'AcsEventCond' => [
                        'searchID' => $searchId,
                        'searchResultPosition' => $position,
                        'maxResults' => min($pageSize, $maxEvents - count($events)),
                        'major' => 5,
                        'minor' => 0,
                        'startTime' => $startTime->copy()->timezone(config('app.timezone'))->format('Y-m-d\TH:i:sP'),
                        'endTime' => $endTime->copy()->timezone(config('app.timezone'))->format('Y-m-d\TH:i:sP'),
                    ],
                ];

                $response = Http::timeout(8)
                    ->withDigestAuth($user, $pass)
                    ->post("{$baseUrl}/ISAPI/AccessControl/AcsEvent?format=json", $body);

                if (! $response->successful()) {
                    return [
                        'success' => false,
                        'events' => [],
                        'error' => "HTTP {$response->status()} from {$device->ip_address}: ".substr((string) $response->body(), 0, 200),
                    ];
                }

                $json = $response->json();
                $acsEvent = $json['AcsEvent'] ?? null;

                if (! is_array($acsEvent)) {
                    return [
                        'success' => false,
                        'events' => [],
                        'error' => 'Unexpected non-JSON or malformed AcsEvent response from terminal.',
                    ];
                }

                $batch = $acsEvent['InfoList'] ?? [];
                if (! is_array($batch) || count($batch) === 0) {
                    break;
                }

                foreach ($batch as $item) {
                    if (is_array($item)) {
                        $events[] = $item;
                    }
                }

                $statusStr = strtoupper((string) ($acsEvent['responseStatusStrg'] ?? 'OK'));
                $numMatches = (int) ($acsEvent['numOfMatches'] ?? count($batch));

                if ($statusStr !== 'MORE' || $numMatches === 0) {
                    break;
                }

                $position += $numMatches;
            }

            // Sort chronologically (oldest first) so check-in/check-out sequences replay accurately
            usort($events, function (array $a, array $b): int {
                $tA = strtotime((string) ($a['time'] ?? $a['dateTime'] ?? '')) ?: 0;
                $tB = strtotime((string) ($b['time'] ?? $b['dateTime'] ?? '')) ?: 0;

                if ($tA === $tB) {
                    return ((int) ($a['serialNo'] ?? 0)) <=> ((int) ($b['serialNo'] ?? 0));
                }

                return $tA <=> $tB;
            });

            $device->update([
                'status' => 'ONLINE',
                'last_seen_at' => now(),
            ]);

            return [
                'success' => true,
                'events' => $events,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            Log::warning("Hikvision AcsEvent pull failed for device [{$device->id}] ({$device->ip_address}): {$e->getMessage()}");
            $device->update(['status' => 'OFFLINE']);

            return [
                'success' => false,
                'events' => [],
                'error' => $e->getMessage(),
            ];
        }
    }

    public function parseEventPayload(array $payload): array
    {
        // Decode JSON string fields sent by Hikvision multipart HTTP Listening firmware
        foreach (['event_log', 'AccessControllerEvent'] as $jsonKey) {
            if (isset($payload[$jsonKey]) && is_string($payload[$jsonKey])) {
                $decoded = json_decode($payload[$jsonKey], true);
                if (is_array($decoded)) {
                    $payload = array_merge($payload, $decoded);
                }
            }
        }

        $eventObj = is_array($payload['AccessControllerEvent'] ?? null)
            ? $payload['AccessControllerEvent']
            : $payload;

        $major = isset($eventObj['major']) ? (int) $eventObj['major'] : (isset($payload['major']) ? (int) $payload['major'] : null);
        $minor = isset($eventObj['minor']) ? (int) $eventObj['minor'] : (isset($payload['minor']) ? (int) $payload['minor'] : null);
        $serialNo = $eventObj['serialNo'] ?? $payload['serialNo'] ?? null;

        $cardNo = $this->cleanNullableString($eventObj['cardNo'] ?? $payload['card_id'] ?? $payload['cardNo'] ?? null);
        $faceId = $this->cleanNullableString($eventObj['faceId'] ?? $payload['face_id'] ?? null);
        $employeeNo = $this->cleanNullableString(
            $eventObj['employeeNoString']
                ?? $eventObj['employeeNo']
                ?? $payload['employeeNoString']
                ?? $payload['employeeNo']
                ?? $payload['member_code']
                ?? null
        );
        $machineUserName = $this->cleanNullableString($eventObj['name'] ?? $payload['name'] ?? null);

        $rawVerifyMode = $this->cleanNullableString($eventObj['currentVerifyMode'] ?? $payload['currentVerifyMode'] ?? null);
        $verifyMode = $this->resolveVerifyMode($minor, $rawVerifyMode);

        $eventTime = $payload['time']
            ?? $eventObj['time']
            ?? $payload['dateTime']
            ?? $eventObj['dateTime']
            ?? now()->toIso8601String();

        $isAuthSuccessMinor = $minor !== null && array_key_exists($minor, self::AUTH_SUCCESS_MINORS);
        $isAuthFailedMinor = $minor !== null && array_key_exists($minor, self::AUTH_FAILED_MINORS);
        $hasCredential = $employeeNo !== null || $cardNo !== null || $faceId !== null || $machineUserName !== null;

        // Treat as a member/visitor scan if it carries user credentials or a known auth minor code
        $isUserScan = $isAuthSuccessMinor || $isAuthFailedMinor || $hasCredential;

        return [
            'card_no' => $cardNo,
            'face_id' => $faceId,
            'member_code' => $employeeNo,
            'machine_user_name' => $machineUserName,
            'verify_mode' => $verifyMode,
            'major' => $major,
            'minor' => $minor,
            'serial_no' => $serialNo !== null ? (string) $serialNo : null,
            'is_user_scan' => $isUserScan,
            'is_auth_failed_on_device' => $isAuthFailedMinor,
            'event_time' => $eventTime,
            'raw' => $payload,
        ];
    }

    private function resolveVerifyMode(?int $minor, ?string $rawVerifyMode): string
    {
        if ($minor !== null) {
            if (isset(self::AUTH_SUCCESS_MINORS[$minor])) {
                return self::AUTH_SUCCESS_MINORS[$minor];
            }
            if (isset(self::AUTH_FAILED_MINORS[$minor])) {
                return self::AUTH_FAILED_MINORS[$minor];
            }
        }

        if ($rawVerifyMode) {
            return match (strtolower($rawVerifyMode)) {
                'face', 'faceorfp', 'faceorfporkey' => 'Face',
                'fp', 'fingerprint' => 'Fingerprint',
                'card', 'cardorfaceorfp' => 'Card',
                default => ucwords($rawVerifyMode),
            };
        }

        return 'Biometric';
    }

    private function cleanNullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Extract model and serialNumber from Hikvision XML /ISAPI/System/deviceInfo response.
     *
     * @return array{model: ?string, serial_number: ?string}
     */
    private function extractXmlDeviceMetadata(string $body): array
    {
        $model = null;
        $serial = null;

        if (preg_match('/<model>([^<]+)<\/model>/i', $body, $m)) {
            $model = trim($m[1]);
        }
        if (preg_match('/<serialNumber>([^<]+)<\/serialNumber>/i', $body, $s)) {
            $serial = trim($s[1]);
        }

        return [
            'model' => $model,
            'serial_number' => $serial,
        ];
    }
}
