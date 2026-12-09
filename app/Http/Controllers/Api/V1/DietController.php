<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DietPlanResource;
use App\Models\DietPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DietController extends Controller
{
    private function visible(Request $request)
    {
        $user = $request->user();
        abort_unless($user->tenant_id && strtoupper((string) $user->status) === 'ACTIVE'
            && $user->hasFeature('diet_nutrition'), 403);
        $query = DietPlan::where('tenant_id', $user->tenant_id)->with(['trainer', 'meals']);
        if ($user->isMember()) {
            $member = \App\Services\NutritionAccess::linkedMember($user, (int) $user->tenant_id);
            abort_unless($member && ! $member->hasExpiredMembership(), 403);
            $query->where(function ($q) use ($member, $user) {
                $q->where(fn ($own) => $own->where('member_id', $member->id)->where('is_template', false));
                if ($member->isMembershipActive()) {
                    $q->orWhere(fn ($library) => $library->where('is_template', true)->whereNull('member_id')
                        ->whereIn('id', \Illuminate\Support\Facades\DB::table('nutrition_library_slots')
                            ->where('tenant_id', $user->tenant_id)->whereNotNull('diet_plan_id')->select('diet_plan_id')));
                }
            });
        }
        return $query;
    }

    public function index(Request $request): JsonResponse
    {
        $query = $this->visible($request);
        if (! $request->user()->isMember() && $request->member_id) {
            $query->where('member_id', $request->member_id);
        }
        return response()->json(['success' => true, 'data' => DietPlanResource::collection($query->latest()->get())]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['success' => true, 'data' => new DietPlanResource($this->visible($request)->findOrFail($id))]);
    }
}
