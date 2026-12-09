<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\DietPlan;
use App\Models\Member;
use App\Models\Scopes\BranchScope;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Services\NutritionAccess;
use App\Models\GymServiceBooking;

class NutritionLibraryController extends Controller
{
    private function tenant(Request $request): int
    {
        $id = TenantContext::tenantId();
        abort_unless($id && $request->user()->isGymOwner()
            && (int) $request->user()->tenant_id === (int) $id
            && strtoupper((string) $request->user()->status) === 'ACTIVE', 403);
        return $id;
    }

    public function index(Request $request)
    {
        $id = $this->tenant($request);
        $templates = DietPlan::where('tenant_id', $id)->where('is_template', true)
            ->whereNull('member_id')->whereHas('meals')->orderBy('title')->get(['id', 'title']);
        $members = Member::withoutGlobalScope(BranchScope::class)->where('tenant_id', $id)
            ->where('status', 'ACTIVE')->orderBy('first_name')->get();
        $slots = DB::table('nutrition_library_slots')->where('tenant_id', $id)->get()
            ->keyBy(fn ($slot) => $slot->goal.':'.$slot->preference);
        $grants = DB::table('nutrition_entitlements')->where('tenant_id', $id)->get()->keyBy('member_id');
        $bookings = GymServiceBooking::where('tenant_id', $id)->whereIn('member_id', $members->pluck('id'))
            ->whereIn('status', ['active', 'completed'])->where('amount_paid', '>', 0)->with('service')->latest('booking_date')->get();
        return view('app.diets.library', compact('templates', 'members', 'slots', 'grants', 'bookings'));
    }

    public function publish(Request $request)
    {
        $id = $this->tenant($request);
        $data = $request->validate([
            'goal' => 'required|in:weight_loss,weight_gain,muscle_gain',
            'preference' => 'required|in:veg,nonveg',
            'diet_plan_id' => 'nullable|integer',
            'pdf' => 'nullable|file|mimes:pdf|max:20480',
            'title' => 'required_with:pdf|nullable|string|max:160',
            'action' => 'required|in:template,pdf,unpublish',
        ]);
        $key = ['tenant_id' => $id, 'goal' => $data['goal'], 'preference' => $data['preference']];
        $path = null;
        $values = null;
        if ($data['action'] === 'template') {
            $plan = DietPlan::where('tenant_id', $id)->where('is_template', true)->whereNull('member_id')
                ->whereHas('meals')->findOrFail($data['diet_plan_id'] ?? 0);
            $values = ['diet_plan_id' => $plan->id, 'pdf_path' => null, 'title' => null];
        } elseif ($data['action'] === 'pdf') {
            $file = $request->file('pdf');
            abort_unless($file && file_get_contents($file->getRealPath(), false, null, 0, 5) === '%PDF-', 422, 'Invalid PDF.');
            $path = $file->store('nutrition-library/'.$id, 'local');
            abort_unless($path, 500, 'Could not save PDF.');
            $values = ['diet_plan_id' => null, 'pdf_path' => $path, 'title' => $data['title']];
        }
        try {
            $oldPath = DB::transaction(function () use ($id, $key, $values) {
                DB::table('tenants')->where('id', $id)->lockForUpdate()->first();
                $old = DB::table('nutrition_library_slots')->where($key)->first();
                if ($values === null) {
                    DB::table('nutrition_library_slots')->where($key)->delete();
                } else {
                    DB::table('nutrition_library_slots')->updateOrInsert($key, $values);
                }
                return $old?->pdf_path;
            });
        } catch (\Throwable $error) {
            if ($path) Storage::disk('local')->delete($path);
            throw $error;
        }
        if ($oldPath && str_starts_with($oldPath, 'nutrition-library/'.$id.'/')) {
            Storage::disk('local')->delete($oldPath);
        }
        return back()->with('success', 'Diet library updated.');
    }

    private function publishedPdf(Request $request, int $slotId)
    {
        $id = TenantContext::tenantId();
        abort_unless($id, 403);
        if ($request->user()->isGymOwner()) {
            $this->tenant($request);
        } else {
            $member = NutritionAccess::linkedMember($request->user(), $id);
            abort_unless($member && $member->isMembershipActive(), 403);
        }
        $slot = DB::table('nutrition_library_slots')->where('tenant_id', $id)->where('id', $slotId)->whereNotNull('pdf_path')->first();
        abort_unless($slot && str_starts_with($slot->pdf_path, 'nutrition-library/'.$id.'/')
            && Storage::disk('local')->exists($slot->pdf_path), 404);
        return $slot;
    }

    public function document(Request $request, int $slotId)
    {
        $slot = $this->publishedPdf($request, $slotId);
        return response()->view('app.custom-diets.viewer', [
            'viewerTitle' => $slot->title,
            'viewerSubtitle' => 'General nutrition guide',
            'viewerBack' => $request->user()->isGymOwner() ? route('nutrition-library.index') : route('app.portal', ['tab' => 'diets', 'nutrition' => 'library']),
            'viewerDownload' => route('nutrition-library.pdf', $slot->id, false),
            'viewerInline' => route('nutrition-library.pdf', ['slotId' => $slot->id, 'inline' => 1], false),
        ])->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function pdf(Request $request, int $slotId)
    {
        $slot = $this->publishedPdf($request, $slotId);
        $headers = ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff'];
        $disk = Storage::disk('local');
        return $request->boolean('inline')
            ? $disk->response($slot->pdf_path, 'nutrition-guide.pdf', $headers, 'inline')
            : $disk->download($slot->pdf_path, 'nutrition-guide.pdf', $headers);
    }

    public function grant(Request $request)
    {
        $id = $this->tenant($request);
        $data = $request->validate([
            'member_id' => 'required|integer',
            'source' => 'required|in:paid,complimentary,revoke',
            'gym_service_booking_id' => 'required_if:source,paid|nullable|integer',
            'ends_on' => 'required_unless:source,revoke|nullable|date_format:Y-m-d|after_or_equal:today',
        ]);
        $member = Member::withoutGlobalScope(BranchScope::class)->where('tenant_id', $id)->findOrFail($data['member_id']);
        $key = ['tenant_id' => $id, 'member_id' => $member->id];
        if ($data['source'] === 'revoke') {
            DB::table('nutrition_entitlements')->where($key)->delete();
        } else {
            $bookingId = null;
            if ($data['source'] === 'paid') {
                $booking = GymServiceBooking::where('tenant_id', $id)->where('member_id', $member->id)
                    ->whereIn('status', ['active', 'completed'])->where('amount_paid', '>', 0)->findOrFail($data['gym_service_booking_id']);
                $bookingId = $booking->id;
            }
            DB::table('nutrition_entitlements')->updateOrInsert($key, [
                'gym_service_booking_id' => $bookingId,
                'source' => $data['source'], 'ends_on' => $data['ends_on'],
                'granted_by' => $request->user()->id, 'updated_at' => now(),
            ]);
        }
        return back()->with('success', 'Nutrition access updated.');
    }
}
