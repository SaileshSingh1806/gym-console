<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\Scopes\BranchScope;
use App\Models\WorkoutPlan;
use App\Services\GeneralWorkoutLibrary;
use App\Services\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MemberWorkoutLogController extends Controller
{
    private function member(Request $request): Member
    {
        $user = $request->user();
        $tenant = TenantContext::getTenant();
        abort_unless($tenant && $user && $user->isMember()
            && (int) $user->tenant_id === (int) $tenant->id && $user->status === 'ACTIVE', 403);

        $members = Member::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $tenant->id)->where('user_id', $user->id)->limit(2)->get();
        abort_unless($members->count() === 1 && $members->first()->isMembershipActive(), 403);

        return $members->first();
    }

    private function logs(Member $member): Builder
    {
        return DB::table('member_workout_logs')->where('tenant_id', $member->tenant_id)
            ->where('member_id', $member->id);
    }

    private function today(): string
    {
        return now(TenantContext::getTenant()->timezone ?: config('app.timezone'))->toDateString();
    }

    private function plan(Member $member, int $planId): WorkoutPlan
    {
        $assigned = $member->workoutPlans()
            ->where('tenant_id', $member->tenant_id)
            ->where('is_template', false)
            ->where(fn ($query) => $query->whereNull('start_date')->orWhereDate('start_date', '<=', $this->today()))
            ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $this->today()));
        if ((clone $assigned)->exists()) {
            return $assigned->with('exercises')->findOrFail($planId);
        }

        $plan = GeneralWorkoutLibrary::plans((int) $member->tenant_id, (int) $member->id)->firstWhere('id', $planId);
        abort_unless($plan, 404);

        return $plan;
    }

    private function json(array $payload): JsonResponse
    {
        return response()->json($payload)->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request): JsonResponse
    {
        $member = $this->member($request);
        $data = $request->validate([
            'mode' => ['nullable', 'in:today,history,previous'],
            'plan_id' => ['required_if:mode,previous', 'nullable', 'integer'],
            'exercise_id' => ['required_if:mode,previous', 'nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        $today = $this->today();
        $query = $this->logs($member);
        $mode = $data['mode'] ?? 'today';

        if ($mode === 'history') {
            $history = $query->orderByDesc('logged_on')->orderByDesc('id')->simplePaginate(30);

            return $this->json(['logs' => $history->items(), 'has_more' => $history->hasMorePages()]);
        }

        if ($mode === 'previous') {
            $plan = $this->plan($member, (int) $data['plan_id']);
            abort_unless($plan->exercises->contains('id', (int) $data['exercise_id']), 404);
            $previous = $query->where('plan_id', $plan->id)
                ->where('exercise_id', (int) $data['exercise_id'])->where('logged_on', '<', $today);
            $date = (clone $previous)->max('logged_on');

            return $this->json(['date' => $date, 'logs' => $date ? $previous->where('logged_on', $date)->orderBy('set_number')->get() : []]);
        }

        return $this->json(['date' => $today, 'logs' => $query->where('logged_on', $today)->orderBy('id')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $member = $this->member($request);
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
            'exercise_id' => ['required', 'integer'],
            'logged_on' => ['required', 'date_format:Y-m-d'],
            'set_number' => ['required', 'integer', 'min:1', 'max:30'],
            'reps' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:86400'],
            'weight_kg' => ['nullable', 'numeric', 'min:0', 'max:1000', 'decimal:0,2'],
        ]);
        $today = $this->today();
        if ($data['logged_on'] !== $today) {
            throw ValidationException::withMessages(['logged_on' => 'The workout date has changed. Reload your workout before saving.']);
        }

        $plan = $this->plan($member, (int) $data['plan_id']);
        $exercise = $plan->exercises->firstWhere('id', (int) $data['exercise_id']);
        abort_unless($exercise, 404);
        $timed = $exercise->tracking_type === 'time';

        if ((int) $data['set_number'] > max(1, min(30, (int) $exercise->sets))) {
            throw ValidationException::withMessages(['set_number' => 'Choose a set within your workout plan.']);
        }
        if ($timed && empty($data['duration_seconds'])) {
            throw ValidationException::withMessages(['duration_seconds' => 'Enter the actual duration.']);
        }
        if (! $timed && empty($data['reps'])) {
            throw ValidationException::withMessages(['reps' => 'Enter your actual repetitions.']);
        }

        $key = [
            'tenant_id' => $member->tenant_id,
            'member_id' => $member->id,
            'logged_on' => $today,
            'plan_id' => $plan->id,
            'exercise_id' => $exercise->id,
            'set_number' => (int) $data['set_number'],
        ];
        $values = [
            'plan_title' => $plan->title,
            'exercise_name' => $exercise->exercise_name,
            'training_day' => $exercise->day ?: 'monday',
            'tracking_type' => $timed ? 'time' : 'reps',
            'reps' => $timed ? null : (int) $data['reps'],
            'duration_seconds' => $timed ? (int) $data['duration_seconds'] : null,
            'weight_kg' => $data['weight_kg'] ?? null,
            'updated_at' => now(),
        ];

        DB::table('member_workout_logs')->upsert([$key + $values + ['created_at' => now()]], array_keys($key), array_keys($values));

        return $this->json(['log' => $this->logs($member)->where($key)->first()]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $member = $this->member($request);
        $deleted = $this->logs($member)->where('id', $id)->where('logged_on', $this->today())->delete();
        abort_unless($deleted, 404);

        return $this->json(['deleted' => true]);
    }
}
