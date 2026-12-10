import './bootstrap';
import OfflineQueue from './offline-queue';

// Alpine.js is bundled and started by Livewire; do not import it again here.
window.OfflineQueue = OfflineQueue;

// Keep the register and score grid usable without a connection.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}
