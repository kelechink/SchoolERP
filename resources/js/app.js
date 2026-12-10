import '@fontsource-variable/inter';
import './bootstrap';
import OfflineQueue from './offline-queue';

// Alpine.js is bundled and started by Livewire; do not import it again here.
window.OfflineQueue = OfflineQueue;

// Keep the register and score grid usable without a connection.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}

// Guided tours load only on pages that have one.
if (window.FigureToursData) {
    import('./tours').then((m) => m.boot());
}

// Bus maps (Leaflet) load only on the pages that show one.
window.loadBusMap = () => import('./bus-map').then((m) => m.default);

// Small behaviours declared in markup, so pages need no inline event
// handlers (the content security policy does not allow them):
//   data-confirm="Question?"  on a form or button: ask before submitting
//   data-autosubmit           on a select or input: submit its form on change
//   data-prompt="Question" data-prompt-into="field"  on a form: ask, put the answer in a field
//   data-select-on-click      on an input: select its text when clicked
//   data-submit-closest       on a link inside a form: submit that form
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
        return;
    }
    if (form.dataset.prompt) {
        const answer = window.prompt(form.dataset.prompt);
        if (!answer) {
            event.preventDefault();
            return;
        }
        form.elements[form.dataset.promptInto].value = answer;
    }
}, true);
document.addEventListener('click', (event) => {
    const button = event.target.closest('button[data-confirm], input[type=submit][data-confirm], a[data-confirm]');
    if (button && !window.confirm(button.dataset.confirm)) {
        event.preventDefault();
        event.stopImmediatePropagation();
        return;
    }
    const link = event.target.closest('[data-submit-closest]');
    if (link) {
        event.preventDefault();
        link.closest('form')?.requestSubmit();
    }
    const select = event.target.closest('[data-select-on-click]');
    if (select) {
        select.select();
    }
}, true);
document.addEventListener('change', (event) => {
    if (event.target.matches('[data-autosubmit]')) {
        event.target.form?.requestSubmit();
    }
});
