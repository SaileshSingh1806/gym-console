@if($isMember)
<x-app-layout header="My Diet Plan">
    <div class="max-w-4xl mx-auto space-y-4 pb-24">
        <a href="{{ route('app.portal', ['tab' => 'diets']) }}" class="inline-flex items-center gap-2 text-sm font-medium text-fg-muted">← Back to Nutrition</a>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-xl sm:text-2xl font-semibold text-fg break-words">{{ $plan->title }}</h1>
                <p class="mt-1 text-sm text-fg-muted">Diet plan · {{ $plan->plan_date->format('d M Y') }}</p>
            </div>
            <a href="{{ route('custom-diets.pdf',$plan->id) }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg px-4 text-sm font-semibold" style="background:#F5A524;color:#16130B">
                <svg aria-hidden="true" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m-5-5 5 5 5-5M4 17v4h16v-4"/></svg> Download PDF
            </a>
        </div>
        <section id="diet-viewer" class="overflow-hidden rounded-xl border border-line bg-surface" data-pdf-url="{{ route('custom-diets.pdf',$plan->id, false) }}">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line p-3 text-sm">
                <div class="flex items-center gap-1">
                    <button type="button" id="diet-prev" disabled aria-label="Previous page" class="min-h-11 min-w-11 rounded-lg border border-line text-fg disabled:opacity-40">‹</button>
                    <span id="diet-page" class="px-2 text-fg-muted tabular-nums" aria-live="polite">Page —</span>
                    <button type="button" id="diet-next" disabled aria-label="Next page" class="min-h-11 min-w-11 rounded-lg border border-line text-fg disabled:opacity-40">›</button>
                </div>
                <div class="flex items-center gap-1">
                    <button type="button" id="diet-minus" disabled aria-label="Zoom out" class="min-h-11 min-w-11 rounded-lg border border-line text-fg disabled:opacity-40">−</button>
                    <button type="button" id="diet-fit" disabled class="min-h-11 px-3 rounded-lg border border-line text-fg disabled:opacity-40">Fit</button>
                    <button type="button" id="diet-plus" disabled aria-label="Zoom in" class="min-h-11 min-w-11 rounded-lg border border-line text-fg disabled:opacity-40">+</button>
                </div>
            </div>
            <p id="diet-status" role="status" class="px-4 py-3 text-sm text-fg-muted">Loading your diet plan…</p>
            <div id="diet-stage" class="overflow-auto p-2 sm:p-4" style="background:#202124;max-height:72vh;min-height:240px">
                <canvas id="diet-canvas" hidden class="block mx-auto bg-white shadow-sm" aria-label="Diet plan page"></canvas>
            </div>
            <noscript><p class="p-4 text-sm text-fg-muted">Enable JavaScript to preview your plan, or use Download PDF.</p></noscript>
        </section>
    </div>
    <script type="module">
        const root = document.getElementById('diet-viewer');
        const stage = document.getElementById('diet-stage');
        const canvas = document.getElementById('diet-canvas');
        const status = document.getElementById('diet-status');
        const label = document.getElementById('diet-page');
        const controls = Object.fromEntries(['prev','next','minus','fit','plus'].map(key => [key,document.getElementById('diet-'+key)]));
        let pdf, pageNumber = 1, zoom = 1, busy = false;
        function updateControls() {
            controls.prev.disabled = busy || !pdf || pageNumber <= 1;
            controls.next.disabled = busy || !pdf || pageNumber >= pdf.numPages;
            controls.minus.disabled = busy || !pdf || zoom <= 0.75;
            controls.plus.disabled = busy || !pdf || zoom >= 2.5;
            controls.fit.disabled = busy || !pdf;
        }
        async function render() {
            if (busy || !pdf) return;
            busy = true;
            updateControls();
            status.hidden = false;
            status.textContent = 'Preparing page…';
            try {
                const page = await pdf.getPage(pageNumber);
                const natural = page.getViewport({scale:1});
                const width = Math.max(200, stage.clientWidth - 32);
                const viewport = page.getViewport({scale:width / natural.width * zoom});
                const ratio = Math.min(window.devicePixelRatio || 1, 2, Math.sqrt(8000000 / (viewport.width * viewport.height)));
                canvas.width = Math.max(1, Math.floor(viewport.width * ratio));
                canvas.height = Math.max(1, Math.floor(viewport.height * ratio));
                canvas.style.width = viewport.width + 'px';
                canvas.style.height = viewport.height + 'px';
                await page.render({canvas, viewport, transform:[ratio,0,0,ratio,0,0]}).promise;
                canvas.hidden = false;
                label.textContent = 'Page ' + pageNumber + ' of ' + pdf.numPages;
                status.hidden = true;
                stage.scrollTop = 0;
            } catch (error) {
                canvas.hidden = true;
                status.textContent = 'This page could not be displayed. Try another page or download the PDF.';
            } finally {
                busy = false;
                updateControls();
            }
        }
        controls.prev.onclick = () => { if (!busy && pageNumber > 1) { pageNumber--; render(); } };
        controls.next.onclick = () => { if (!busy && pdf && pageNumber < pdf.numPages) { pageNumber++; render(); } };
        controls.minus.onclick = () => { if (!busy) { zoom = Math.max(.75, zoom-.25); render(); } };
        controls.plus.onclick = () => { if (!busy) { zoom = Math.min(2.5, zoom+.25); render(); } };
        controls.fit.onclick = () => { if (!busy) { zoom=1; render(); } };
        try {
            const base = {{ \Illuminate\Support\Js::from(asset('build/pdfjs-5.4.624')) }};
            const pdfjs = await import(base + '/pdf.mjs');
            pdfjs.GlobalWorkerOptions.workerSrc = base + '/pdf.worker.mjs';
            pdf = await pdfjs.getDocument({url:root.dataset.pdfUrl, isEvalSupported:false, enableXfa:false,
                cMapUrl:base+'/cmaps/', cMapPacked:true, standardFontDataUrl:base+'/standard_fonts/', wasmUrl:base+'/wasm/'}).promise;
            await render();
        } catch (error) {
            status.textContent = 'Preview unavailable. You can still download your diet plan using the button above.';
            updateControls();
        }
    </script>
</x-app-layout>
@else
<x-app-layout header="Diet Document"><div class="max-w-3xl mx-auto space-y-4 pb-24"><a href="{{ $isMember?route('app.portal', ['tab' => 'diets']):route('custom-diets.index') }}" class="text-sm text-fg-muted">← Back</a><h1 class="text-2xl font-semibold text-fg">{{ $plan->title }}</h1><p class="text-sm text-fg-muted">{{ $plan->member->full_name }} · {{ $plan->plan_date->format('d M Y') }}</p><div class="border border-line rounded-lg bg-surface p-5 space-y-3"><p class="text-sm text-fg">Branded PDF document</p><a href="{{ route('custom-diets.pdf',$plan->id) }}" class="inline-block rounded-lg px-4 py-3 font-semibold text-sm" style="background:#F5A524;color:#16130B">Download PDF</a>@if(!$isMember && (auth()->user()->role==='trainer'||auth()->user()->hasPermission('diets.edit')))<form method="POST" action="{{ route('custom-diets.upload.publish',$plan->id) }}">@csrf<input type="hidden" name="publish" value="{{ $plan->published_at?0:1 }}"><button class="border border-line rounded-lg px-4 py-2 text-sm text-fg">{{ $plan->published_at?'Unpublish':'Publish to member' }}</button></form>@endif</div></div></x-app-layout>
@endif
