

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

    if (event.defaultPrevented || form.dataset.noLock !== undefined) {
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
