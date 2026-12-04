<div id="global-image-cropper-overlay"
     onclick="event.stopPropagation()"
     onmousedown="event.stopPropagation()"
     style="display: none;"
     class="fixed inset-0 z-[100000] items-center justify-center bg-slate-950/85 backdrop-blur-md p-3 sm:p-4">
    <div class="bg-surface dark:bg-slate-900 border border-line dark:border-slate-800 rounded-2xl max-w-xl w-full shadow-2xl overflow-hidden flex flex-col max-h-[92vh]">
        <!-- Header -->
        <div class="flex items-center justify-between px-4 sm:px-5 py-3.5 border-b border-line dark:border-slate-800">
            <div>
                <h3 class="text-sm sm:text-base font-semibold text-fg dark:text-white tracking-tight">Crop &amp; Fit Photo</h3>
                <p class="text-xs text-fg-muted dark:text-slate-400">Drag, resize, or zoom to select the exact portion to upload</p>
            </div>
            <button type="button" id="cropper-close-btn" class="p-1.5 rounded-xl text-fg-muted hover:text-fg dark:hover:text-white hover:bg-raised dark:hover:bg-slate-800 transition-colors cursor-pointer" aria-label="Close cropper">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Crop Stage -->
        <div class="relative bg-slate-950 flex items-center justify-center w-full h-[46vh] sm:h-[52vh] min-h-[240px] max-h-[460px] overflow-hidden select-none">
            <img id="global-cropper-image" src="" alt="Crop preview" class="block max-w-full max-h-full">
        </div>

        <!-- Aspect & Transform Controls -->
        <div class="px-4 sm:px-5 py-3 bg-raised dark:bg-slate-950/70 border-t border-line dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-1.5" id="cropper-aspect-buttons">
                <button type="button" data-aspect="6:7" class="crop-aspect-btn px-2.5 py-1 rounded-lg text-xs font-semibold border border-line dark:border-slate-700 text-fg-muted dark:text-slate-300 hover:text-fg dark:hover:text-white transition-colors cursor-pointer">Card (6:7)</button>
                <button type="button" data-aspect="1:1" class="crop-aspect-btn px-2.5 py-1 rounded-lg text-xs font-semibold border border-line dark:border-slate-700 text-fg-muted dark:text-slate-300 hover:text-fg dark:hover:text-white transition-colors cursor-pointer">Square (1:1)</button>
                <button type="button" data-aspect="4:5" class="crop-aspect-btn px-2.5 py-1 rounded-lg text-xs font-semibold border border-line dark:border-slate-700 text-fg-muted dark:text-slate-300 hover:text-fg dark:hover:text-white transition-colors cursor-pointer">Portrait (4:5)</button>
                <button type="button" data-aspect="free" class="crop-aspect-btn px-2.5 py-1 rounded-lg text-xs font-semibold border border-line dark:border-slate-700 text-fg-muted dark:text-slate-300 hover:text-fg dark:hover:text-white transition-colors cursor-pointer">Free</button>
            </div>

            <div class="flex items-center gap-1.5">
                <button type="button" id="cropper-zoom-out" title="Zoom Out" class="p-1.5 rounded-lg bg-surface dark:bg-slate-800 border border-line dark:border-slate-700 text-fg-muted dark:text-slate-300 hover:text-fg dark:hover:text-white cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM13 10H7"/></svg>
                </button>
                <button type="button" id="cropper-zoom-in" title="Zoom In" class="p-1.5 rounded-lg bg-surface dark:bg-slate-800 border border-line dark:border-slate-700 text-fg-muted dark:text-slate-300 hover:text-fg dark:hover:text-white cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v6m3-3H7"/></svg>
                </button>
                <button type="button" id="cropper-rotate-left" title="Rotate Left 90°" class="p-1.5 rounded-lg bg-surface dark:bg-slate-800 border border-line dark:border-slate-700 text-fg-muted dark:text-slate-300 hover:text-fg dark:hover:text-white cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                </button>
                <button type="button" id="cropper-rotate-right" title="Rotate Right 90°" class="p-1.5 rounded-lg bg-surface dark:bg-slate-800 border border-line dark:border-slate-700 text-fg-muted dark:text-slate-300 hover:text-fg dark:hover:text-white cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 10H11a8 8 0 00-8 8v2m18-10l-6 6m6-6l-6-6"/></svg>
                </button>
                <button type="button" id="cropper-reset" class="px-2 py-1 rounded-lg bg-surface dark:bg-slate-800 border border-line dark:border-slate-700 text-xs font-semibold text-fg-muted dark:text-slate-300 hover:text-fg dark:hover:text-white cursor-pointer">Reset</button>
            </div>
        </div>

        <!-- Footer -->
        <div class="px-4 sm:px-5 py-3.5 border-t border-line dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
            <button type="button" id="cropper-use-original-btn" class="px-3 py-2 rounded-xl bg-raised dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-fg-muted dark:text-slate-300 text-xs font-semibold transition-colors cursor-pointer">
                Use Original
            </button>
            <div class="flex items-center gap-2.5 ml-auto">
                <button type="button" id="cropper-cancel-btn" class="px-4 py-2 rounded-xl bg-raised dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-fg-muted dark:text-slate-300 text-xs font-semibold transition-colors cursor-pointer">
                    Cancel
                </button>
                <button type="button" id="cropper-apply-btn" class="px-5 py-2 rounded-xl bg-accent hover:bg-accent text-accent-on text-xs font-semibold transition-all cursor-pointer ops-primary">
                    Crop &amp; Use Photo
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    window.__imageCropperOpen = false;

    let activeCropper = null;
    let activeInput = null;
    let activeFile = null;
    let activeObjectUrl = null;

    const overlay = document.getElementById('global-image-cropper-overlay');
    const imgEl = document.getElementById('global-cropper-image');
    const closeBtn = document.getElementById('cropper-close-btn');
    const cancelBtn = document.getElementById('cropper-cancel-btn');
    const useOriginalBtn = document.getElementById('cropper-use-original-btn');
    const applyBtn = document.getElementById('cropper-apply-btn');
    const aspectButtons = document.querySelectorAll('.crop-aspect-btn');

    function parseAspectRatio(value) {
        if (!value || value === 'free') return NaN;
        if (value === '6:7') return 6 / 7;
        if (value === '1:1') return 1;
        if (value === '4:5') return 4 / 5;
        const num = parseFloat(value);
        return Number.isFinite(num) && num > 0 ? num : NaN;
    }

    function setActiveAspectButton(aspectKey) {
        aspectButtons.forEach((btn) => {
            const isMatch = btn.dataset.aspect === aspectKey;
            btn.classList.toggle('bg-accent', isMatch);
            btn.classList.toggle('text-accent-on', isMatch);
            btn.classList.toggle('border-accent', isMatch);
        });
    }

    function destroyCropper() {
        if (activeCropper) {
            activeCropper.destroy();
            activeCropper = null;
        }
        if (activeObjectUrl) {
            URL.revokeObjectURL(activeObjectUrl);
            activeObjectUrl = null;
        }
        imgEl.removeAttribute('src');
    }

    function closeModal() {
        destroyCropper();
        overlay.style.display = 'none';
        overlay.classList.remove('flex');
        window.__imageCropperOpen = false;
        activeInput = null;
        activeFile = null;
        applyBtn.disabled = false;
        applyBtn.textContent = 'Crop & Use Photo';
    }

    function dispatchWithFile(input, file) {
        try {
            const dt = new DataTransfer();
            dt.items.add(file);
            input.files = dt.files;
        } catch (err) {
            // Older browsers that block programmatic FileList assignment still proceed with original file
        }
        input.dataset.cropBypass = '1';
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function openCropper(input, file) {
        if (typeof Cropper === 'undefined') {
            return false;
        }

        destroyCropper();
        activeInput = input;
        activeFile = file;
        activeObjectUrl = URL.createObjectURL(file);

        const defaultAspectKey = input.dataset.cropAspect || '6:7';
        const initialRatio = parseAspectRatio(defaultAspectKey);
        setActiveAspectButton(defaultAspectKey);

        overlay.classList.add('flex');
        overlay.style.display = 'flex';
        window.__imageCropperOpen = true;

        imgEl.onload = function() {
            if (activeCropper) {
                activeCropper.destroy();
            }
            activeCropper = new Cropper(imgEl, {
                aspectRatio: initialRatio,
                viewMode: 1,
                dragMode: 'move',
                autoCropArea: 0.9,
                restore: false,
                guides: true,
                center: true,
                highlight: false,
                cropBoxMovable: true,
                cropBoxResizable: true,
                toggleDragModeOnDblclick: false,
                responsive: true,
                background: false,
            });
        };
        imgEl.onerror = function() {
            const fallbackInput = activeInput;
            const fallbackFile = activeFile;
            closeModal();
            if (fallbackInput && fallbackFile) {
                dispatchWithFile(fallbackInput, fallbackFile);
            }
        };
        imgEl.src = activeObjectUrl;

        return true;
    }

    window.openImageCropper = function(input) {
        if (!input) return false;
        const file = input._cropSourceFile || (input.files && input.files[0]);
        if (!file) {
            input.click();
            return false;
        }
        return openCropper(input, file);
    };

    aspectButtons.forEach((btn) => {
        btn.addEventListener('click', function() {
            const key = btn.dataset.aspect;
            setActiveAspectButton(key);
            if (activeCropper) {
                activeCropper.setAspectRatio(parseAspectRatio(key));
            }
        });
    });

    document.getElementById('cropper-zoom-in').addEventListener('click', function() {
        if (activeCropper) activeCropper.zoom(0.1);
    });
    document.getElementById('cropper-zoom-out').addEventListener('click', function() {
        if (activeCropper) activeCropper.zoom(-0.1);
    });
    document.getElementById('cropper-rotate-left').addEventListener('click', function() {
        if (activeCropper) activeCropper.rotate(-90);
    });
    document.getElementById('cropper-rotate-right').addEventListener('click', function() {
        if (activeCropper) activeCropper.rotate(90);
    });
    document.getElementById('cropper-reset').addEventListener('click', function() {
        if (activeCropper) activeCropper.reset();
    });

    function handleCancel() {
        const input = activeInput;
        closeModal();
        if (input) {
            input.value = '';
        }
    }

    closeBtn.addEventListener('click', handleCancel);
    cancelBtn.addEventListener('click', handleCancel);

    useOriginalBtn.addEventListener('click', function() {
        const input = activeInput;
        const file = activeFile;
        closeModal();
        if (input && file) {
            dispatchWithFile(input, file);
        }
    });

    applyBtn.addEventListener('click', function() {
        if (!activeCropper || !activeInput || !activeFile) {
            closeModal();
            return;
        }

        const input = activeInput;
        const origFile = activeFile;
        applyBtn.disabled = true;
        applyBtn.textContent = 'Processing...';

        const canvas = activeCropper.getCroppedCanvas({
            maxWidth: 1200,
            maxHeight: 1200,
            imageSmoothingEnabled: true,
            imageSmoothingQuality: 'high',
        });

        if (!canvas) {
            closeModal();
            dispatchWithFile(input, origFile);
            return;
        }

        const baseName = (origFile.name || 'photo').replace(/\.[^/.]+$/, '');
        canvas.toBlob(function(blob) {
            if (!blob) {
                closeModal();
                dispatchWithFile(input, origFile);
                return;
            }
            const croppedFile = new File([blob], baseName + '.jpg', {
                type: 'image/jpeg',
                lastModified: Date.now(),
            });
            closeModal();
            dispatchWithFile(input, croppedFile);
        }, 'image/jpeg', 0.90);
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && window.__imageCropperOpen) {
            e.stopPropagation();
            handleCancel();
        }
    }, true);

    document.addEventListener('change', function(e) {
        const input = e.target;
        if (!input || input.tagName !== 'INPUT' || input.type !== 'file' || input.dataset.crop !== 'true') {
            return;
        }

        if (input.dataset.cropBypass === '1') {
            delete input.dataset.cropBypass;
            return;
        }

        const file = input.files && input.files[0];
        const isImageFile = file && ((file.type && file.type.startsWith('image/')) || /\.(jpe?g|png|webp|gif|bmp)$/i.test(file.name || ''));
        if (!isImageFile) {
            return;
        }

        input._cropSourceFile = file;
        if (openCropper(input, file)) {
            e.stopImmediatePropagation();
        }
    }, true);
})();
</script>
