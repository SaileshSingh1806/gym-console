<div x-show="['workouts','diets'].includes(tab)" x-cloak class="member-screen member-screen-train space-y-4">
    <h1 class="text-2xl font-semibold member-text-fg">Train</h1>
    <nav aria-label="Training sections" class="member-segment grid {{ $canBookSessions ? 'grid-cols-3' : 'grid-cols-2' }} gap-1 rounded-xl border member-border-line member-bg-surface p-1">
        <button type="button" @click="setPortalTab('workouts')" :class="tab === 'workouts' ? 'member-bg-brand member-text-on-brand' : 'member-text-muted'" :aria-pressed="tab === 'workouts'" class="min-h-11 rounded-lg text-sm font-semibold">Workout</button>
        <button type="button" @click="setPortalTab('diets')" :class="tab === 'diets' ? 'member-bg-brand member-text-on-brand' : 'member-text-muted'" :aria-pressed="tab === 'diets'" class="min-h-11 rounded-lg text-sm font-semibold">Diet</button>
        @if($canBookSessions)
            <a href="{{ route('app.portal.sessions') }}" class="min-h-11 rounded-lg flex items-center justify-center member-text-muted text-sm font-semibold">Classes</a>
        @endif
    </nav>
    @if($tab === 'workouts')
        @include('app.portal.partials.train-workout')
    @else
        @include('app.portal.partials.train-nutrition')
    @endif
</div>
