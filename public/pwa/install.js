(() => {
    const root = document.querySelector('[data-gdh-pwa]');
    if (!root) return;
    const install = root.querySelector('[data-install]');
    const status = root.querySelector('[data-status]');
    const update = root.querySelector('[data-update]');
    const connection = root.querySelector('[data-connection]');
    let promptEvent = null;
    let waitingWorker = null;
    const standalone = () => matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    const showStatus = message => { status.textContent = message; status.hidden = !message; };
    const memberAndroid = root.dataset.role === 'member' && /Android/i.test(navigator.userAgent);
    const manifest = document.querySelector('link[rel="manifest"]')?.href;
    const label = install.textContent;
    let installed = false;
    let revision = 0;
    const refresh = () => {
        const confirmed = installed || standalone();
        install.hidden = confirmed && !memberAndroid;
        install.disabled = confirmed;
        install.textContent = confirmed && memberAndroid ? 'Installed' : label;
        connection.hidden = navigator.onLine;
    };
    const checkInstallation = async () => {
        const current = ++revision;
        refresh();
        if (!memberAndroid || standalone() || !manifest || !navigator.getInstalledRelatedApps) return;
        try {
            const apps = await navigator.getInstalledRelatedApps();
            if (current !== revision) return;
            const expected = new URL(manifest);
            installed = apps.some(app => {
                if (app.platform !== 'webapp' || !app.url) return false;
                const url = new URL(app.url, manifest);
                // The query string only versions branding. The path identifies the gym and role.
                return url.origin === expected.origin && url.pathname === expected.pathname;
            });
            if (installed) promptEvent = null;
            refresh();
        } catch {
            // Keep the normal browser install flow when detection is unavailable.
        }
    };
    checkInstallation();
    window.addEventListener('pageshow', event => { if (event.persisted) checkInstallation(); });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) checkInstallation();
    });
    window.addEventListener('online', refresh);
    window.addEventListener('offline', refresh);
    window.addEventListener('beforeinstallprompt', event => {
        event.preventDefault();
        revision++;
        installed = false;
        promptEvent = event; refresh();
    });
    window.addEventListener('appinstalled', () => {
        revision++;
        promptEvent = null;
        installed = true;
        refresh();
        showStatus(memberAndroid ? '' : 'App installed.');
    });
    install.addEventListener('click', async () => {
        if (promptEvent) {
            const event = promptEvent; promptEvent = null;
            try { await event.prompt(); await event.userChoice; } catch (_) { showStatus('Use your browser menu to install this app.'); }
        } else if (/iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)) {
            showStatus('In Safari, tap Share, then Add to Home Screen.');
        } else {
            showStatus('Install prompt is not ready. Open this page in Chrome or Edge, refresh once, and use Install app in the browser menu.');
        }
    });
    if (!('serviceWorker' in navigator) || !window.isSecureContext) return;
    const offerUpdate = worker => { waitingWorker = worker; update.hidden = false; };
    let reloadOnChange = false;
    navigator.serviceWorker.addEventListener('controllerchange', () => { if (reloadOnChange) location.reload(); });
    update.addEventListener('click', () => {
        if (!waitingWorker) return;
        reloadOnChange = true; waitingWorker.postMessage('SKIP_WAITING');
    });
    navigator.serviceWorker.register('/pwa-worker.js', {scope: '/app/', updateViaCache: 'none'}).then(reg => {
        if (reg.waiting) offerUpdate(reg.waiting);
        reg.addEventListener('updatefound', () => {
            const worker = reg.installing;
            if (worker) worker.addEventListener('statechange', () => {
                if (worker.state === 'installed' && navigator.serviceWorker.controller) offerUpdate(worker);
            });
        });
    }).catch(() => { showStatus('Installation support is unavailable in this browser.'); });
})();
