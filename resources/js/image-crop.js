import Cropper from 'cropperjs';

const OUTPUT_TYPES = {
    'image/jpeg': 'jpg',
    'image/png': 'png',
    'image/webp': 'webp',
};

function outputTypeFor(file) {
    return Object.prototype.hasOwnProperty.call(OUTPUT_TYPES, file.type) ? file.type : 'image/png';
}

function outputNameFor(file, type) {
    const base = (file.name || 'image').replace(/\.[^.]+$/, '') || 'image';

    return base + '-crop.' + OUTPUT_TYPES[type];
}

export function cropImage(file, { aspectRatio, maxDimension = 2400, title = 'Crop image' } = {}) {
    return new Promise((resolve) => {
        if (!file || !Number.isFinite(aspectRatio) || aspectRatio <= 0) {
            resolve(file);

            return;
        }

        const objectUrl = URL.createObjectURL(file);
        const previousFocus = document.activeElement;
        const overlay = document.createElement('div');

        overlay.className = 'fixed inset-0 z-50 flex items-center justify-center bg-gray-900/70 p-4';
        overlay.innerHTML = `
            <div class="flex w-full max-w-2xl flex-col overflow-hidden rounded-lg bg-white shadow-xl" role="dialog" aria-modal="true">
                <div class="flex items-center justify-between gap-3 border-b border-gray-200 px-4 py-3">
                    <p class="text-sm font-semibold text-gray-900" data-crop-title></p>
                    <button type="button" data-crop-cancel aria-label="Cancel cropping"
                            class="rounded p-1 text-xl leading-none text-gray-500 hover:bg-gray-100 hover:text-gray-800 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">&times;</button>
                </div>
                <div class="bg-gray-100 p-3">
                    <div class="crop-host relative mx-auto w-full overflow-hidden rounded border border-gray-200 bg-white" style="height:min(60vh, 480px);">
                        <img data-crop-image alt="" class="block max-w-full">
                    </div>
                    <p class="mt-2 text-xs text-gray-600">Drag to reposition and use the corner handles to zoom. The frame stays locked to the original image shape.</p>
                </div>
                <div class="flex items-center justify-end gap-2 border-t border-gray-200 px-4 py-3">
                    <button type="button" data-crop-cancel
                            class="rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Cancel</button>
                    <button type="button" data-crop-apply
                            class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-500 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 disabled:opacity-50">Use this crop</button>
                </div>
            </div>
        `;

        overlay.querySelector('[data-crop-title]').textContent = title;

        const image = overlay.querySelector('[data-crop-image]');
        const applyButton = overlay.querySelector('[data-crop-apply]');
        const cancelButtons = overlay.querySelectorAll('[data-crop-cancel]');
        const host = overlay.querySelector('.crop-host');
        let cropper = null;
        let closed = false;

        applyButton.disabled = true;

        const cleanup = () => {
            if (closed) return;

            closed = true;
            document.removeEventListener('keydown', onKeyDown);
            cropper?.destroy();
            cropper = null;
            URL.revokeObjectURL(objectUrl);
            overlay.remove();
            document.body.classList.remove('overflow-y-hidden');

            if (previousFocus && typeof previousFocus.focus === 'function') {
                previousFocus.focus();
            }
        };

        const cancel = () => {
            cleanup();
            resolve(null);
        };

        const apply = async () => {
            const selection = cropper?.getCropperSelection();
            const cropperImage = cropper?.getCropperImage();

            if (!selection || !cropperImage) {
                cancel();

                return;
            }

            applyButton.disabled = true;

            try {
                await cropperImage.$ready();

                const [scale] = cropperImage.$getTransform();
                const naturalWidth = scale > 0 ? selection.width / scale : selection.width;
                const cap = Number.isFinite(maxDimension) && maxDimension > 0 ? maxDimension : 2400;
                const width = Math.max(1, Math.min(cap, Math.round(naturalWidth)));
                const canvas = await selection.$toCanvas({ width });
                const type = outputTypeFor(file);
                const blob = await new Promise((done) => canvas.toBlob(done, type, 0.92));

                cleanup();
                resolve(blob ? new File([blob], outputNameFor(file, type), { type }) : file);
            } catch (error) {
                cancel();
            }
        };

        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                cancel();
            }
        };

        cancelButtons.forEach((button) => button.addEventListener('click', cancel));
        applyButton.addEventListener('click', apply);
        overlay.addEventListener('click', (event) => {
            if (event.target === overlay) cancel();
        });
        document.addEventListener('keydown', onKeyDown);
        document.body.classList.add('overflow-y-hidden');

        image.addEventListener('load', () => {
            try {
                cropper = new Cropper(image, { container: host });
                const cropperCanvas = cropper.getCropperCanvas();
                const selection = cropper.getCropperSelection();

                if (cropperCanvas) {
                    cropperCanvas.style.width = '100%';
                    cropperCanvas.style.height = '100%';
                }

                if (selection) {
                    selection.aspectRatio = aspectRatio;
                    selection.initialCoverage = 1;
                }

                applyButton.disabled = false;
                applyButton.focus();
            } catch (error) {
                cleanup();
                resolve(file);
            }
        }, { once: true });

        image.addEventListener('error', cancel, { once: true });
        image.src = objectUrl;
        document.body.appendChild(overlay);
    });
}
