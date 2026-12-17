const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('public/pwa-worker.js', 'utf8');
function worker(fetchImpl, cachedShell = null) {
    const handlers = new Map();
    const cacheReads = [];
    const context = {
        self: { location: { origin: 'https://gym.example' }, addEventListener: (name, fn) => handlers.set(name, fn) },
        caches: { match: async path => { cacheReads.push(path); return cachedShell; } },
        fetch: fetchImpl, URL, Response, Request, AbortController, setTimeout, clearTimeout, console,
    };
    vm.runInNewContext(source, context);
    function dispatch(path, { method = 'GET', mode = 'navigate', destination = 'document' } = {}) {
        let response;
        handlers.get('fetch')({
            request: { url: 'https://gym.example' + path, method, mode, destination },
            respondWith: value => { response = value; },
            waitUntil: () => {},
        });
        return response;
    }
    return { dispatch, cacheReads };
}

test('authenticated navigation stays network-only with no-store', async () => {
    const network = new Response('private page');
    const app = worker(async (_request, options) => {
        assert.equal(options.cache, 'no-store');
        assert.ok(options.signal instanceof AbortSignal);
        return network;
    });
    assert.equal(await app.dispatch('/app/portal'), network);
    assert.deepEqual(app.cacheReads, []);
});

test('offline navigation serves only the public shell with 503 and no-store', async () => {
    const app = worker(async () => { throw new Error('offline'); }, new Response('offline shell'));
    const result = await app.dispatch('/app/portal');
    assert.equal(result.status, 503);
    assert.equal(result.headers.get('Cache-Control'), 'no-store');
    assert.equal(await result.text(), 'offline shell');
    assert.deepEqual(app.cacheReads, ['/pwa/offline.html']);
});

test('an online server error is not disguised as the offline shell', async () => {
    const network = new Response('server error', {status: 500});
    const app = worker(async () => network);
    assert.equal(await app.dispatch('/app/portal'), network);
    assert.deepEqual(app.cacheReads, []);
});

test('private fragments and mutation requests bypass service-worker caching', () => {
    const app = worker(async () => { throw new Error('unexpected fetch'); });
    assert.equal(app.dispatch('/app/portal?tab=diets', {mode: 'cors', destination: ''}), undefined);
    assert.equal(app.dispatch('/app/portal/sessions/1/book', {method: 'POST'}), undefined);
    assert.deepEqual(app.cacheReads, []);
});

test('class live-refresh script parses as JavaScript', () => {
    const template = fs.readFileSync('resources/views/app/portal/sessions.blade.php', 'utf8');
    const script = template.match(/<script>([\s\S]*?)<\/script>/)[1];
    assert.doesNotThrow(() => new vm.Script(script));
});

function portalMethods({ online = true, hidden = false, fetchImpl, fragments = {} }) {
    const template = fs.readFileSync('resources/views/app/portal/index.blade.php', 'utf8');
    const start = template.indexOf('async checkPendingPtSessions()');
    const end = template.indexOf('finishPortalNavigation(name) {', start);
    const code = template.slice(start, end)
        .replace("{{ route('app.portal.pending-pt-sessions') }}", '/pending')
        .replace("@js(route('app.portal'))", "'/app/portal'");
    const context = {navigator: {onLine: online}, document: {hidden, getElementById: id => fragments[id]}, fetch: fetchImpl,
        window: {location: {origin: 'https://gym.example'}}, URL, AbortController, setTimeout, clearTimeout};
    const methods = vm.runInNewContext('({' + code + '})', context);
    return Object.assign(methods, {portalUnavailable: false, portalOffline: !online,
        portalLoaded: {}, portalLoading: {}, portalErrors: {}, portalSlow: {},
        finishPortalNavigation: () => {}, canConfirmPt: true, ptPollInFlight: false});
}

test('offline tabs show an error without sending a request', async () => {
    const portal = portalMethods({online: false, fetchImpl: () => { throw new Error('unexpected fetch'); }});
    await portal.loadPortalScreen('workouts');
    assert.match(portal.portalErrors.workouts, /offline/);
    assert.equal(portal.portalLoading.workouts, undefined);
});

test('tab load deduplicates concurrent fetches and retains loaded content', async () => {
    let calls = 0;
    let resolveFetch;
    let mounts = 0;
    let html;
    const fragment = { set innerHTML(value) { mounts++; html = value; } };
    const portal = portalMethods({fragments: {'portal-fragment-workouts': fragment},
        fetchImpl: () => { calls++; return new Promise(resolve => { resolveFetch = resolve; }); }});
    const first = portal.loadPortalScreen('workouts');
    await portal.loadPortalScreen('workouts');
    resolveFetch(new Response('<div>Workout</div>', {headers: {'X-Portal-Screen': 'workouts'}}));
    await first;
    await portal.loadPortalScreen('workouts');
    assert.equal(calls, 1);
    assert.equal(portal.portalLoaded.workouts, true);
    assert.equal(portal.portalLoading.workouts, false);
    assert.equal(html, '<div>Workout</div>');
    assert.equal(mounts, 1);
    // A second screen request must not remount the already interactive DOM.
    fragment.expandedWorkout = true;
    fragment.selectedExercise = 'Squat';
    await portal.loadPortalScreen('workouts');
    assert.equal(mounts, 1);
    assert.equal(fragment.expandedWorkout, true);
    assert.equal(fragment.selectedExercise, 'Squat');
});

test('lazy portal fragments are not bound to a reactive HTML renderer', () => {
    const template = fs.readFileSync('resources/views/app/portal/index.blade.php', 'utf8');
    assert.ok(template.includes('id="portal-fragment-{{ $screenTab }}"'));
    assert.doesNotMatch(template, /x-html="portalHtml/);
    assert.doesNotMatch(template, /portalHtml\[/);
});

test('PT polling skips hidden and offline screens', async () => {
    const fetchImpl = () => { throw new Error('unexpected fetch'); };
    const hidden = portalMethods({hidden: true, fetchImpl});
    const offline = portalMethods({online: false, fetchImpl});
    await hidden.checkPendingPtSessions();
    await offline.checkPendingPtSessions();
    assert.equal(hidden.ptPollInFlight, false);
    assert.equal(offline.ptPollInFlight, false);
});

function workoutTracker(fetchImpl, online = true) {
    const template = fs.readFileSync('resources/views/app/portal/partials/train-workout.blade.php', 'utf8');
    const source = template.match(/x-data="(\{[\s\S]*?\})" class="space-y-4"/)[1]
        .replace('@js($canTrackWorkouts ?? false)', 'true')
        .replace("@js(route('app.portal.workout-logs.index'))", "'/app/portal/workout-logs'");
    return vm.runInNewContext('(' + source + ')', {
        navigator: {onLine: online}, window: {location: {origin: 'https://gym.example'}},
        document: {querySelector: () => ({content: 'csrf-test'})},
        fetch: fetchImpl, URL, AbortController, setTimeout, clearTimeout,
    });
}

test('workout tracker loads persisted sets and sends only actual set data', async () => {
    const log = {id: 9, plan_id: -103, exercise_id: -103000, set_number: 1, reps: 10, weight_kg: '12.50'};
    const tracker = workoutTracker(async (url, options) => {
        assert.equal(options.cache, 'no-store');
        if (options.method === 'GET') return Response.json({date: '2026-12-17', logs: []});
        if (options.method === 'POST') {
            assert.equal(options.headers['X-CSRF-TOKEN'], 'csrf-test');
            assert.deepEqual(JSON.parse(options.body), {plan_id: -103, exercise_id: -103000,
                set_number: 1, logged_on: '2026-12-17', reps: '10', duration_seconds: null, weight_kg: '12.5'});
            return Response.json({log});
        }
        assert.equal(url.pathname, '/app/portal/workout-logs/9');
        return Response.json({deleted: true});
    });
    await tracker.loadWorkoutLogs();
    const draft = {reps: '10', duration_seconds: '', weight_kg: '12.5'};
    assert.equal(await tracker.writeWorkoutSet(-103, -103000, 1, draft), true);
    assert.equal(tracker.workoutSetCount(-103, -103000, 2), 1);
    assert.equal(await tracker.writeWorkoutSet(-103, -103000, 1, draft), true);
    assert.equal(tracker.trackerLogs.length, 1);
    assert.equal(await tracker.removeWorkoutSet(tracker.trackerLogs[0]), true);
    assert.equal(tracker.trackerLogs.length, 0);
});

test('failed or offline workout requests never create fake completed sets', async () => {
    const tracker = workoutTracker(async (_url, options) => options.method === 'GET'
        ? Response.json({date: '2026-12-17', logs: []})
        : Response.json({errors: {reps: ['Enter your actual repetitions.']}}, {status: 422}));
    await tracker.loadWorkoutLogs();
    assert.equal(await tracker.writeWorkoutSet(1, 2, 1, {reps: '', duration_seconds: '', weight_kg: ''}), false);
    assert.equal(tracker.trackerLogs.length, 0);
    assert.match(tracker.trackerError, /actual repetitions/);
    let calls = 0;
    const offline = workoutTracker(async () => { calls++; }, false);
    await offline.loadWorkoutLogs();
    assert.equal(calls, 0);
    assert.equal(offline.trackerReady, false);
    assert.match(offline.trackerError, /offline/);
});

test('workout history groups sets by date, plan and exercise', () => {
    const tracker = workoutTracker(async () => Response.json({}));
    const row = {logged_on: '2026-12-17', plan_id: 1, exercise_id: 2, exercise_name: 'Squat', plan_title: 'Strength'};
    tracker.historyRows = [
        {...row, set_number: 2}, {...row, set_number: 1},
        {...row, exercise_id: 3, set_number: 1},
        {...row, logged_on: '2026-12-16', set_number: 1},
    ];
    assert.equal(tracker.historyGroups.length, 3);
    assert.equal(tracker.historyGroups[0].sets.length, 2);
    assert.equal(tracker.historyGroups[0].sets[0].set_number, 1);
    assert.equal(tracker.historyGroups[0].title, 'Squat');
});

function planExerciseState(exerciseId, shared, logs, { canSave = true } = {}) {
    const template = fs.readFileSync('resources/views/app/portal/partials/workout-plans.blade.php', 'utf8');
    const source = template.match(/<article x-data="(\{[\s\S]*?\})"/)[1]
        .replaceAll('{{ Js::from($ex->exercise_name) }}', "'Squat'")
        .replaceAll('{{ max(1, min(30, (int) $ex->sets)) }}', '3')
        .replaceAll('{{ (int) $plan->id }}', '1')
        .replaceAll('{{ $exId }}', String(exerciseId))
        .replaceAll('{{ max(0, (int) $ex->rest_seconds) }}', '45')
        .replaceAll('{{ Js::from($day) }}', "'monday'");
    const state = vm.runInNewContext('(' + source + ')');
    Object.defineProperty(state, 'activeLogExerciseId', {
        get: () => shared.active, set: value => { shared.active = value; },
    });
    return Object.assign(state, {
        tab: 'workouts', workoutView: 'plans', selectedWorkoutId: 1, workoutDay: 'monday',
        workoutSet: (_plan, exercise, set) => logs.find(row => row.exercise === exercise && row.set === set),
        trackerRequest: async () => ({logs: [], date: null}),
        writeWorkoutSet: async (_plan, exercise, set, draft) => {
            if (!canSave) return false;
            logs.push({exercise, set, reps: draft.reps});
            return true;
        },
        startRest: () => { shared.rests++; },
    });
}

test('only one exercise log opens and it defaults to the first unsaved set', async () => {
    const shared = {active: null, rests: 0};
    const logs = [{exercise: 10, set: 1, reps: 12}];
    const first = planExerciseState(10, shared, logs);
    const second = planExerciseState(20, shared, logs);
    await first.openSetLog();
    assert.equal(first.logOpen, true);
    assert.equal(first.selectedSet, 2);
    assert.equal(first.drafts[1].reps, 12);
    first.drafts[2].reps = 10;
    await first.saveSet(2);
    assert.equal(first.selectedSet, 3);
    assert.equal(shared.rests, 1);
    await second.openSetLog();
    assert.equal(first.logOpen, false);
    assert.equal(second.logOpen, true);
    assert.equal(second.selectedSet, 1);
    await second.openSetLog();
    assert.equal(second.logOpen, false);
});

test('failed set saves retain the selected set without starting rest', async () => {
    const shared = {active: null, rests: 0};
    const state = planExerciseState(10, shared, [], {canSave: false});
    await state.openSetLog();
    await state.saveSet(1);
    assert.equal(state.selectedSet, 1);
    assert.equal(shared.rests, 0);
    assert.equal(state.logOpen, true);
});

test('daily exercise list is visible without a View Workout toggle and uses a single set form', () => {
    const template = fs.readFileSync('resources/views/app/portal/partials/workout-plans.blade.php', 'utf8');
    assert.doesNotMatch(template, /showWorkout|Hide Workout|View Workout/);
    assert.match(template, /x-show="activeDayMeta.count > 0"[^>]*aria-label="Daily exercises"/);
    assert.equal((template.match(/@submit.prevent="saveSet\(selectedSet\)"/g) || []).length, 1);
    assert.match(template, /loading="lazy" decoding="async" fetchpriority="low"/);
});
