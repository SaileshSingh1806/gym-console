<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class WorkoutPlanAssignmentArchiver
{
    public function archiveForTenantName(string $tenantName): int
    {
        $tenantId = DB::table('tenants')
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($tenantName))])
            ->value('id');

        if (! $tenantId) {
            return 0;
        }

        $archivedCount = 0;

        DB::transaction(function () use ($tenantId, &$archivedCount): void {
            DB::table('workout_plans')
                ->where('tenant_id', $tenantId)
                ->where('is_template', false)
                ->whereNotNull('member_id')
                ->orderBy('id')
                ->chunkById(200, function ($plans) use (&$archivedCount): void {
                    DB::table('workout_plan_assignment_archives')->insertOrIgnore(
                        $plans->map(static fn ($plan): array => [
                            'workout_plan_id' => $plan->id,
                            'tenant_id' => $plan->tenant_id,
                            'member_id' => $plan->member_id,
                            'archived_at' => now(),
                        ])->all()
                    );

                    DB::table('workout_plans')
                        ->whereIn('id', $plans->pluck('id'))
                        ->update(['member_id' => null, 'updated_at' => now()]);

                    $archivedCount += $plans->count();
                });
        });

        return $archivedCount;
    }

    public function restoreAll(): int
    {
        $restoredCount = 0;

        DB::transaction(function () use (&$restoredCount): void {
            DB::table('workout_plan_assignment_archives')
                ->orderBy('id')
                ->chunkById(200, function ($assignments) use (&$restoredCount): void {
                    foreach ($assignments as $assignment) {
                        $restoredCount += DB::table('workout_plans')
                            ->where('id', $assignment->workout_plan_id)
                            ->where('tenant_id', $assignment->tenant_id)
                            ->whereNull('member_id')
                            ->update(['member_id' => $assignment->member_id, 'updated_at' => now()]);
                    }
                });
        });

        return $restoredCount;
    }
}
