

import Alpine from 'alpinejs';
import { cropImage } from './image-crop';
import { devicePreview } from './preview';

window.Alpine = Alpine;
window.cropImage = cropImage;
window.devicePreview = devicePreview;

Alpine.start();

// Prevent double submits and give instant feedback on server-rendered forms.
document.addEventListener('submit', (event) => {
    const form = event.target;

    if (event.defaultPrevented) {
        return;
    }

    // Destructive actions confirm in the shared dialog instead of a browser popup.
    if (form.hasAttribute('data-confirm') && form.dataset.confirmed === undefined) {
        event.preventDefault();

        const detail = {
            message: form.dataset.confirm,
            handled: false,
            confirm: () => {
                form.dataset.confirmed = '1';
                form.requestSubmit();
            },
        };

        window.dispatchEvent(new CustomEvent('confirm-dialog:open', { detail }));

        // Layouts without the dialog (guest, editor) keep a working confirmation.
        if (!detail.handled && window.confirm(detail.message)) {
            detail.confirm();
        }

        return;
    }

    if (form.dataset.noLock !== undefined) {
        return;
    }

    const button = form.querySelector(
        'button[type="submit"]:not([disabled]), input[type="submit"]:not([disabled])'
    );

    if (!button) {
        return;
    }

    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    button.textContent = 'Working…';
});
