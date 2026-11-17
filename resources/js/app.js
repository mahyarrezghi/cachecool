

import Alpine from 'alpinejs';

window.Alpine = Alpine;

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
