<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\DietPlan;
use App\Models\Member;
use App\Models\Scopes\BranchScope;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NutritionLibraryController extends Controller
{
    private function tenant(Request $request): int
    {
        $id = TenantContext::tenantId();
        abort_unless($id && $request->user()->isGymOwner()
            && (int) $request->user()->tenant_id === (int) $id, 403);
        return $id;
    }

    public function index(Request $request)
    {
        $id = $this->tenant($request);
        $templates = DietPlan::where('tenant_id', $id)->where('is_template', true)
            ->whereNull('member_id')->orderBy('title')->get(['id', 'title']);
        $members = Member::withoutGlobalScope(BranchScope::class)->where('tenant_id', $id)
            ->where('status', 'ACTIVE')->orderBy('first_name')->get();
        $slots = DB::table('nutrition_library_slots')->where('tenant_id', $id)->get()
            ->keyBy(fn ($slot) => $slot->goal.':'.$slot->preference);
        $grants = DB::table('nutrition_entitlements')->where('tenant_id', $id)->get()->keyBy('member_id');
        return view('app.diets.library', compact('templates', 'members', 'slots', 'grants'));
    }

    public function publish(Request $request)
    {
        $id = $this->tenant($request);
        $data = $request->validate([
            'goal' => 'required|in:weight_loss,weight_gain,muscle_gain',
            'preference' => 'required|in:veg,nonveg',
            'diet_plan_id' => 'nullable|integer',
        ]);
        $key = ['tenant_id' => $id, 'goal' => $data['goal'], 'preference' => $data['preference']];
        if (empty($data['diet_plan_id'])) {
            DB::table('nutrition_library_slots')->where($key)->delete();
        } else {
            $plan = DietPlan::where('tenant_id', $id)->where('is_template', true)->whereNull('member_id')
                ->whereHas('meals')->findOrFail($data['diet_plan_id']);
            DB::table('nutrition_library_slots')->updateOrInsert($key, ['diet_plan_id' => $plan->id]);
        }
        return back()->with('success', 'Diet library updated.');
    }

    public function grant(Request $request)
    {
        $id = $this->tenant($request);
        $data = $request->validate([
            'member_id' => 'required|integer',
            'source' => 'required|in:paid,complimentary,revoke',
            'ends_on' => 'required_unless:source,revoke|nullable|date_format:Y-m-d|after_or_equal:today',
        ]);
        $member = Member::withoutGlobalScope(BranchScope::class)->where('tenant_id', $id)->findOrFail($data['member_id']);
        $key = ['tenant_id' => $id, 'member_id' => $member->id];
        if ($data['source'] === 'revoke') {
            DB::table('nutrition_entitlements')->where($key)->delete();
        } else {
            DB::table('nutrition_entitlements')->updateOrInsert($key, [
                'source' => $data['source'], 'ends_on' => $data['ends_on'],
                'granted_by' => $request->user()->id, 'updated_at' => now(),
            ]);
        }
        return back()->with('success', 'Nutrition access updated.');
    }
}
